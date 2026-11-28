<?php

namespace App\Http\Controllers\Admin {
    final class OptionalOsOrderEffects
    {
        public static array $requests = [];
        public static array $logs = [];

        public static function install(): void
        {
            // Install only inside isolated test processes, after discovery.
            function active_log(...$arguments): void
            {
                OptionalOsOrderEffects::$logs[] = $arguments;
            }

            function check_type_is_use(...$arguments): bool
            {
                return false;
            }

            function asyncCurlMulti(array $requests, $timeout = 5): array
            {
                OptionalOsOrderEffects::$requests = $requests;
                return [];
            }
        }
    }
}

namespace Tests\Feature {
    use App\Http\Controllers\Admin\OptionalOsOrderEffects;
    use App\Http\Controllers\Admin\OrderController;
    use Illuminate\Database\Schema\Blueprint;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Queue;
    use Illuminate\Support\Facades\Schema;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use Tests\TestCase;
    use think\Request as ThinkRequest;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    class AdminOrderOptionalOsCompatibilityTest extends TestCase
    {
        private OrderController $controller;

        protected function setUp(): void
        {
            parent::setUp();
            $this->assertSame('sqlite', config('database.default'));
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));
            $this->assertSame('array', config('cache.default'));
            $this->assertSame('array', config('session.driver'));
            $this->assertSame('array', config('mail.default'));
            OptionalOsOrderEffects::install();
            OptionalOsOrderEffects::$requests = OptionalOsOrderEffects::$logs = [];
            Queue::fake();
            $this->createTables();
            DB::table('user')->insert(['id' => 1]);
            session(['ADMIN_ID' => 1]);
            DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => 0, 'groupid' => 0]);
            DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
            DB::table('plugin')->insert([
                'id' => 1, 'name' => 'SyntheticOptionalOs', 'title' => 'Synthetic gateway',
                'status' => 1, 'module' => 'gateways',
            ]);
            DB::table('server_groups')->insert(['id' => 1, 'mode' => 1]);
            DB::table('servers')->insert(['id' => 1, 'gid' => 1, 'disabled' => 0, 'max_accounts' => 100]);
            $this->controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($this->controller, new ThinkRequest());
            $this->controller->lang = get_system_langs();
        }

        public static function orders(): array
        {
            return [
                'free without an OS' => ['free', false],
                'paid without an OS' => ['monthly', false],
                'free with an OS mapping' => ['free', true],
                'paid with an OS mapping' => ['monthly', true],
            ];
        }

        #[DataProvider('orders')]
        public function test_real_save_creates_an_order_and_host_with_optional_os(string $cycle, bool $hasOs): void
        {
            $this->seedProduct($cycle);
            $item = ['pid' => 11, 'billingcycle' => $cycle, 'qty' => 1];
            if ($hasOs) {
                $item['os'] = [93 => 'Debian 12'];
            }
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => '', 'use_credit' => 0, 'adminorderconf' => 0,
                'admingenerateinvoice' => $cycle === 'free' ? 0 : 1,
                'adminsendinvoice' => 0, 'ops' => [$item],
            ]));

            $result = $this->controller->save()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $this->assertSame(1, DB::table('orders')->count());
            $this->assertSame(1, DB::table('host')->count());
            $order = DB::table('orders')->first();
            $host = DB::table('host')->first();
            $this->assertSame((int) $order->id, (int) $result['data']['orderid']);
            $this->assertSame((int) $order->id, (int) $host->orderid);
            $this->assertSame(7, (int) $host->uid);
            $this->assertSame(11, (int) $host->productid);
            $this->assertSame($cycle, $host->billingcycle);
            $this->assertSame($hasOs ? 93 : 0, (int) $host->dcim_os);
            $this->assertSame($hasOs ? 'Debian 12' : '', $host->os);
            $this->assertCount(2, OptionalOsOrderEffects::$logs);
            if ($cycle === 'free') {
                $this->assertSame(0, (int) $order->invoiceid);
                $this->assertSame(0, DB::table('invoices')->count());
                $this->assertEquals(0, $host->firstpaymentamount);
                $this->assertEquals(0, $host->amount);
                $this->assertSame([], OptionalOsOrderEffects::$requests);
            } else {
                $this->assertSame(1, DB::table('invoices')->count());
                $invoice = DB::table('invoices')->first();
                $this->assertSame((int) $invoice->id, (int) $order->invoiceid);
                $this->assertSame('Unpaid', $invoice->status);
                $this->assertEquals(110, $invoice->total);
                $this->assertEquals(110, $host->firstpaymentamount);
                $this->assertEquals(100, $host->amount);
                $this->assertEquals(110, DB::table('invoice_items')->sum('amount'));
                $this->assertSame(['async', 'async'], array_column(OptionalOsOrderEffects::$requests, 'url'));
            }
            Queue::assertNothingPushed();
        }

        public static function balanceOrders(): array
        {
            return [
                'full credit' => [125, 110, 15, 'Paid'],
                'partial credit' => [20, 20, 0, 'Unpaid'],
            ];
        }

        #[DataProvider('balanceOrders')]
        public function test_order_invoice_and_ledger_agree_after_applying_credit(int $balance, int $used, int $remaining, string $status): void
        {
            $this->prepareBalanceOrder($balance);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $invoice = DB::table('invoices')->sole();
            $credit = DB::table('credit')->sole();
            $this->assertSame($status, $invoice->status);
            $this->assertSame($status === 'Paid' ? 'Paid' : '', $invoice->payment_status);
            $this->assertEquals(110 - $used, $invoice->total);
            $this->assertEquals($used, $invoice->credit);
            $this->assertEquals($used, $credit->amount);
            $this->assertEquals($invoice->id, $credit->relid);
            $this->assertEquals($remaining, DB::table('clients')->where('id', 7)->value('credit'));
            if ($status === 'Paid') {
                Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, 1);
            } else {
                Queue::assertNothingPushed();
            }
        }

        public function test_balance_debit_failure_rolls_back_the_whole_order(): void
        {
            $this->prepareBalanceOrder(125);
            DB::unprepared('CREATE TRIGGER reject_order_debit BEFORE UPDATE OF credit ON clients BEGIN SELECT RAISE(IGNORE); END');

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('余额不足', $result['msg']);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
            $this->assertEquals(125, DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame([], OptionalOsOrderEffects::$requests);
            Queue::assertNothingPushed();
        }

        public function test_activating_an_order_checks_all_instance_ownership_before_leaving_changes(): void
        {
            $this->seedProduct('monthly');
            foreach ([41, 42] as $orderId) {
                DB::table('orders')->insert(['id' => $orderId, 'uid' => 7, 'create_time' => 1, 'update_time' => 0, 'invoiceid' => 0, 'amount' => 100, 'status' => 'Pending']);
                DB::table('host')->insert(['id' => $orderId, 'orderid' => $orderId, 'uid' => 7, 'productid' => 11, 'username' => 'old', 'serverid' => 1]);
            }
            $owned = ['id' => 41, 'username' => 'new', 'password' => 'synthetic', 'server' => 2];
            $other = ['id' => 42, 'username' => 'new', 'password' => 'synthetic', 'server' => 2, 'runcreate' => true];
            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned, $other],
            ]));

            $this->assertSame(400, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('orders')->find(41)->status);
            $this->assertSame(['old', 'old'], DB::table('host')->orderBy('id')->pluck('username')->all());
            $this->assertSame([], OptionalOsOrderEffects::$logs);

            $this->app->instance('request', Request::create('/admin/orders/active', 'POST', [
                'id' => 41, 'status' => 'Pending', 'host' => [$owned],
            ]));

            $this->assertSame(200, $this->controller->active()->getData(true)['status']);
            $this->assertSame('Active', DB::table('orders')->find(41)->status);
            $this->assertSame('new', DB::table('host')->find(41)->username);
            $this->assertEquals(2, DB::table('host')->find(41)->serverid);
            $this->assertSame('old', DB::table('host')->find(42)->username);
            Queue::assertNothingPushed();
        }

        public function test_stock_is_reserved_by_quantity_and_returned_once_between_cancel_and_delete(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 3]);
            $this->prepareStockOrder([2]);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            $this->assertSame(2, DB::table('host')->count());
            $id = $created['data']['orderid'];
            $invoiceId = DB::table('orders')->find($id)->invoiceid;
            $this->app->instance('request', Request::create('/admin/order/cancel', 'GET', ['ids' => $id]));

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame('Cancelled', DB::table('invoices')->find($invoiceId)->status);
            $this->assertSame(['Cancelled', 'Cancelled'], DB::table('host')->orderBy('id')->pluck('domainstatus')->all());
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$id]]));

            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(3, DB::table('products')->find(11)->qty);
            $this->assertSame(0, DB::table('host')->count());
            $this->assertGreaterThan(0, DB::table('orders')->find($id)->delete_time);
            $this->assertGreaterThan(0, DB::table('invoices')->find($invoiceId)->delete_time);
            $this->assertSame(0, DB::table('invoice_items')->where('delete_time', 0)->count());
        }

        public function test_a_second_line_for_the_same_product_cannot_oversell_or_leave_partial_rows(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 1]);
            $this->prepareStockOrder([1, 1]);

            $result = $this->controller->save()->getData(true);

            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('库存不足', $result['msg']);
            $this->assertSame(1, DB::table('products')->find(11)->qty);
            foreach (['orders', 'host', 'invoices', 'invoice_items'] as $table) {
                $this->assertSame(0, DB::table($table)->count(), $table);
            }
        }

        public static function closedOrderStatuses(): array
        {
            return [['Cancelled'], ['Deleted'], ['Fraud']];
        }

        #[DataProvider('closedOrderStatuses')]
        public function test_creating_and_removing_a_closed_order_does_not_change_stock(string $status): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 0]);
            $this->prepareStockOrder([1], $status);

            $created = $this->controller->save()->getData(true);

            $this->assertSame(200, $created['status'], $created['msg'] ?? '');
            $this->assertSame($status, DB::table('host')->sole()->domainstatus);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));
            $this->assertSame(200, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(0, DB::table('products')->find(11)->qty);
        }

        public function test_cancellation_closes_instances_and_releases_stock_after_manual_order_status_change(): void
        {
            $this->seedProduct('monthly');
            DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 2]);
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $orderId = $created['data']['orderid'];

            $this->app->instance('request', Request::create('/admin/orders/change_status', 'POST', ['id' => $orderId, 'status' => 'Cancelled']));
            $this->assertSame(200, $this->controller->changeStatus()->getData(true)['status']);
            $this->assertSame('Pending', DB::table('host')->sole()->domainstatus);
            $this->assertSame(1, DB::table('products')->find(11)->qty);

            $this->app->instance('request', Request::create('/admin/order/cancel', 'GET', ['ids' => $orderId]));
            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame('Cancelled', DB::table('host')->sole()->domainstatus);
            $this->assertSame('Cancelled', DB::table('invoices')->sole()->status);
            $this->assertSame(2, DB::table('products')->find(11)->qty);

            $this->assertSame(200, $this->controller->cancel()->getData(true)['status']);
            $this->assertSame(2, DB::table('products')->find(11)->qty);
        }

        public function test_deleting_a_paid_order_retains_the_bill_and_original_ledger_reference(): void
        {
            $this->prepareBalanceOrder(125);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $invoice = DB::table('invoices')->sole();
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$created['data']['orderid']]]));

            $result = $this->controller->delete()->getData(true);

            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            $archived = DB::table('invoices')->find($invoice->id);
            $this->assertSame('Paid', $archived->status);
            $this->assertGreaterThan(0, $archived->delete_time);
            $this->assertEquals($invoice->id, DB::table('credit')->sole()->relid);
            $this->assertEquals(15, DB::table('clients')->find(7)->credit);
            $this->assertSame(0, DB::table('host')->count());
        }

        public function test_deleting_one_of_two_orders_cannot_archive_their_shared_invoice(): void
        {
            $this->seedProduct('monthly');
            $this->prepareStockOrder([1]);
            $created = $this->controller->save()->getData(true);
            $this->assertSame(200, $created['status']);
            $order = DB::table('orders')->sole();
            DB::table('orders')->insert([
                'id' => 99, 'uid' => $order->uid, 'invoiceid' => $order->invoiceid, 'status' => 'Pending',
                'create_time' => time(), 'update_time' => 0, 'amount' => 50,
            ]);
            $this->app->instance('request', Request::create('/admin/orders/delete', 'DELETE', ['ids' => [$order->id]]));

            $this->assertSame(400, $this->controller->delete()->getData(true)['status']);
            $this->assertSame(2, DB::table('orders')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('invoices')->where('delete_time', 0)->count());
            $this->assertSame(1, DB::table('host')->count());
        }

        private function prepareStockOrder(array $quantities, string $status = 'Pending'): void
        {
            $items = array_map(static fn (int $quantity): array => ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => $quantity], $quantities);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => $status, 'promo_code' => '',
                'use_credit' => 0, 'admingenerateinvoice' => 1, 'ops' => $items,
            ]));
        }

        private function prepareBalanceOrder(int $balance): void
        {
            $this->seedProduct('monthly');
            DB::table('clients')->where('id', 7)->update(['credit' => $balance]);
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [
                'uid' => 7, 'payment' => 'SyntheticOptionalOs', 'status' => 'Pending',
                'promo_code' => '', 'use_credit' => 1, 'admingenerateinvoice' => 1,
                'ops' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]],
            ]));
        }

        private function seedProduct(string $cycle): void
        {
            DB::table('products')->insert([
                'id' => 11, 'name' => 'Synthetic optional OS service',
                'pay_type' => json_encode([
                    'pay_type' => $cycle === 'free' ? 'free' : 'recurring',
                    'pay_ontrial_status' => 0, 'pay_monthly_cycle' => 1,
                    'pay_ontrial_cycle_type' => 'day',
                ]),
                'host' => json_encode(['rule' => [], 'prefix' => 'synthetic', 'show' => 0]),
                'password' => '{}', 'type' => 'other', 'server_group' => 1,
            ]);
            DB::table('pricing')->insert([
                'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 100, 'msetupfee' => 10,
            ]);
        }

        private function createTables(): void
        {
            Schema::create('user', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                    $table->integer($column)->default(0);
                }
            });
            Schema::create('configuration', function (Blueprint $table) {
                $table->string('setting');
                $table->text('value');
            });
            Schema::create('clients', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('currency');
                $table->integer('groupid');
                $table->decimal('credit');
            });
            Schema::create('currencies', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('default');
            });
            Schema::create('plugin', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                    $table->text($column)->default('');
                }
                $table->integer('status');
                $table->integer('order')->default(0);
            });
            Schema::create('products', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'type', 'auto_setup'] as $column) {
                    $table->text($column)->default('');
                }
                foreach (['server_group', 'upstream_pid', 'zjmf_api_id', 'stock_control', 'qty', 'upstream_version'] as $column) {
                    $table->integer($column)->default(0);
                }
            });
            Schema::create('pricing', function (Blueprint $table) {
                $table->string('type');
                $table->integer('relid');
                $table->integer('currency');
                $table->decimal('monthly')->default(-1);
                $table->decimal('msetupfee')->default(0);
            });
            Schema::create('server_groups', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('mode');
            });
            Schema::create('servers', function (Blueprint $table) {
                $table->integer('id')->primary();
                foreach (['gid', 'disabled', 'max_accounts'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('host', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'productid', 'serverid', 'regdate', 'create_time', 'orderid', 'dcim_os', 'nextduedate', 'nextinvoicedate', 'promoid', 'flag'] as $column) {
                    $table->integer($column)->default(0);
                }
                foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os', 'domain', 'username', 'password', 'flag_cycle'] as $column) {
                    $table->text($column)->default('');
                }
                $table->decimal('firstpaymentamount')->default(0);
                $table->decimal('amount')->default(0);
            });
            Schema::create('api_user_product', function (Blueprint $table) {
                foreach (['uid', 'pid', 'ontrial', 'qty'] as $column) {
                    $table->integer($column);
                }
            });
            Schema::create('customfields', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('relid');
                $table->string('type');
                $table->integer('sortorder')->default(0);
            });
            Schema::create('product_config_links', function (Blueprint $table) {
                $table->integer('pid');
                $table->integer('gid');
            });
            Schema::create('product_config_options', function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->integer('gid');
                $table->integer('order')->default(0);
            });
            Schema::create('user_product_bates', function (Blueprint $table) {
                foreach (['type', 'products', 'user'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('bates');
            });
            Schema::create('user_products', function (Blueprint $table) {
                $table->integer('gid');
                $table->integer('pid');
            });
            Schema::create('orders', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'create_time', 'update_time', 'invoiceid'] as $column) {
                    $table->integer($column);
                }
                foreach (['ordernum', 'status', 'payment', 'promo_code', 'promo_type'] as $column) {
                    $table->text($column)->default('');
                }
                $table->decimal('amount');
                $table->decimal('promo_value')->default(0);
            });
            Schema::create('invoices', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                $table->integer('update_time')->default(0);
                foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $column) {
                    $table->integer($column);
                }
                foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $column) {
                    $table->decimal($column)->default(0);
                }
                foreach (['status', 'payment_status', 'payment', 'notes', 'type', 'url'] as $column) {
                    $table->text($column)->default('');
                }
            });
            Schema::create('credit', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $column) {
                    $table->integer($column);
                }
                $table->decimal('amount');
                $table->decimal('balance');
                $table->text('description');
                $table->text('notes');
            });
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('delete_time')->default(0);
                foreach (['uid', 'due_time', 'invoice_id', 'rel_id'] as $column) {
                    $table->integer($column);
                }
                foreach (['type', 'description', 'description2', 'payment'] as $column) {
                    $table->text($column);
                }
                $table->decimal('amount');
            });
            Schema::create('menu_active', function (Blueprint $table) {
                $table->string('type');
                $table->integer('menuid');
            });
            Schema::create('customfieldsvalues', function (Blueprint $table) {
                $table->integer('fieldid');
                $table->integer('relid');
            });
            Schema::create('host_config_options', function (Blueprint $table) {
                $table->integer('relid');
            });
        }
    }
}
