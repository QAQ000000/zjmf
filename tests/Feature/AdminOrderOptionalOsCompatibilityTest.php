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
                foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os', 'domain', 'password', 'flag_cycle'] as $column) {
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
                foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $column) {
                    $table->integer($column);
                }
                foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $column) {
                    $table->decimal($column)->default(0);
                }
                foreach (['status', 'payment', 'notes', 'type', 'url'] as $column) {
                    $table->text($column)->default('');
                }
            });
            Schema::create('invoice_items', function (Blueprint $table) {
                $table->increments('id');
                foreach (['uid', 'due_time', 'invoice_id', 'rel_id'] as $column) {
                    $table->integer($column);
                }
                foreach (['type', 'description', 'description2', 'payment'] as $column) {
                    $table->text($column);
                }
                $table->decimal('amount');
            });
        }
    }
}
