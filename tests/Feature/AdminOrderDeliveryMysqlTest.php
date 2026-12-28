<?php

namespace App\Services\Orders {
    function captureAdminDelivery(): void
    {
        function asyncCurlMulti(array $requests): void
        {
            app('test.admin.delivery')($requests);
        }
    }
}

namespace Tests\Feature {
    use App\Jobs\InvoicePaidJob;
    use app\queue\job\AutoCreate;
    use App\Services\Cart\CheckoutOrderWriter;
    use App\Services\Logic\CheckoutHostCreation;
    use App\Services\Logic\ClientNotifications;
    use App\Services\Logic\Email;
    use App\Services\Logic\Host;
    use App\Services\Logic\HostDriverDispatcher;
    use App\Services\Logic\Invoices;
    use App\Services\Orders\AdminOrderCreation;
    use App\Services\Products\StockAvailability;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Queue;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use RuntimeException;
    use Tests\Support\ProductEditDatabase;
    use Tests\TestCase;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    final class AdminOrderDeliveryMysqlTest extends TestCase
    {
        use ProductEditDatabase;

        private const PAID = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1];

        private const FREE = ['pid' => 12, 'billingcycle' => 'free', 'qty' => 2];

        private const IP = '192.0.2.71';

        private array $requests = [];

        private array $created = [];

        protected function setUp(): void
        {
            parent::setUp();
            if (getenv('ZJMF_TEST_MYSQL') !== '1') {
                $this->markTestSkipped('Run with scripts/test-mysql57.sh');
            }
            $this->assertIsolatedTestDatabase();
            $this->assertSame('mysql', DB::connection()->getDriverName());
            $this->createProductEditTables([
                'configuration', 'clients', 'currencies', 'plugin', 'products', 'pricing', 'user', 'user_products',
                'user_product_bates', 'customfields', 'customfieldsvalues', 'product_config_links', 'product_config_options',
                'product_config_groups', 'product_config_options_sub', 'host_config_options', 'menu_active', 'credit',
                'orders', 'invoices', 'invoice_items', 'host', 'run_maping', 'activity_log', 'admin_log', 'activity_log_home',
                'server_groups', 'servers', 'dcim_buy_record', 'zjmf_pushhost', 'hook', 'hook_plugin',
            ]);
            (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
            (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
            foreach (['shd_allow_email_send_queue', 'shd_allow_auto_create_queue', 'shd_process_paid_invoice'] as $setting) {
                updateConfiguration($setting, '1');
            }
            config(['message_template_type' => [
                ['id' => 1, 'name' => 'invoice_payment_confirmation'],
                ['id' => 2, 'name' => 'default_product_welcome'],
            ]]);
            $this->app->instance('request', Request::create('/admin/order/create', 'POST', [], [], [], ['REMOTE_ADDR' => self::IP]));
            \App\Services\Orders\captureAdminDelivery();
            $this->app->instance('test.admin.delivery', function (array $requests): void {
                $this->requests[] = [DB::transactionLevel(), $requests];
            });
            Queue::fake();
            $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
            app(HostDriverDispatcher::class)->register('normal', ['create'], function ($action, $host, $admin) {
                $this->created[$host['id']][] = $admin;

                return ['status' => 200, 'msg' => 'fixture'];
            });
            DB::table('clients')->insert(['id' => 7, 'username' => 'Buyer', 'currency' => 1, 'credit' => 20]);
            DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
            DB::table('plugin')->insert(['name' => 'FixturePay', 'status' => 1, 'module' => 'gateways']);
            foreach ([11 => '{"pay_type":"recurring","pay_monthly_cycle":1}', 12 => '{"pay_type":"free"}'] as $id => $type) {
                DB::table('products')->insert([
                    'id' => $id, 'name' => 'Plan '.$id, 'api_type' => 'normal', 'type' => 'other', 'auto_setup' => 'payment',
                    'pay_type' => $type, 'host' => '{}', 'password' => '{}', 'stock_control' => 1, 'qty' => 5,
                ]);
            }
            DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '12.34', 'msetupfee' => 0]);
        }

        private function order(array $lines, array $options = [], int $expected = 200): array
        {
            $result = app(AdminOrderCreation::class)->create($options + [
                'uid' => 7, 'payment' => 'FixturePay', 'status' => 'Pending', 'admingenerateinvoice' => 1,
                'ops' => $lines, 'ip' => '203.0.113.9', 'is_admin' => false,
            ], static fn (int $uid) => $uid === 7, static fn () => null)->getData(true);
            $this->assertSame($expected, $result['status'], $result['msg']);

            return $result;
        }

        public static function payments(): array
        {
            return ['ordinary' => [false], 'credit' => [true]];
        }

        #[DataProvider('payments')]
        public function test_only_paid_invoice_delivers_both_free_hosts_once(bool $credit): void
        {
            $this->mock(Email::class)->shouldReceive('sendEmailBaseFinal')->twice()->andReturn(['status' => 'success']);
            $this->order($credit ? [self::FREE, self::PAID] : [self::PAID, self::FREE], ['use_credit' => (int) $credit]);
            $invoice = DB::table('invoices')->sole();
            $this->assertSame('12.34', DB::table('orders')->sole()->amount);
            $this->assertSame('12.34', $invoice->subtotal);
            $this->assertSame('12.34', DB::table('invoice_items')->sum('amount'));
            $this->assertSame($credit ? '0.00' : '12.34', $invoice->total);
            $freeIds = DB::table('host')->where('billingcycle', 'free')->pluck('id')->all();
            $this->assertCount(2, $freeIds);
            $this->assertEqualsCanonicalizing($freeIds, DB::table('invoice_items')->where('type', 'host')
                ->where('invoice_id', $invoice->id)->where('uid', 7)->where('amount', 0)->pluck('rel_id')->all());
            $this->assertDatabaseEmpty('run_maping');
            $this->assertSame(['async', 'async'], array_column($this->requests[0][1], 'url'));
            $paidId = DB::table('host')->where('billingcycle', 'monthly')->sole()->id;
            $this->assertSame([$paidId, $paidId], array_column(array_column($this->requests[0][1], 'data'), 'relid'));
            $this->assertSame(3, DB::table('host')->where('domainstatus', 'Pending')->count());
            $logic = new Invoices;
            if ($credit) {
                $this->assertSame('Paid', $invoice->status);
                $this->assertSame('7.66', DB::table('clients')->sole()->credit);
                $this->assertSame('12.34', DB::table('credit')->sole()->amount);
            } else {
                $this->assertSame('Unpaid', $invoice->status);
                $this->assertFalse($logic->processPaidInvoiceFinal($invoice->id));
                Queue::assertNotPushed(InvoicePaidJob::class);
                DB::table('invoices')->update(['status' => 'Paid', 'paid_time' => time()]);
                $this->assertTrue($logic->processPaidInvoice($invoice->id));
            }
            $this->assertSame([], $this->created);
            Queue::assertPushed(InvoicePaidJob::class, 1);
            $job = Queue::pushed(InvoicePaidJob::class)->sole();
            $job->handle();
            $job->handle();
            $dispatch = DB::table('paid_invoice_dispatches')->sole();
            $this->assertSame('completed', $dispatch->status);
            $this->assertTrue($logic->processPaidInvoiceFinal($invoice->id, true, $dispatch->paid_time, $dispatch->id));
            $this->assertEqualsCanonicalizing(DB::table('host')->pluck('id')->all(), array_keys($this->created));
            $this->assertSame([1, 1, 1], array_values(array_map('count', $this->created)));
            $this->assertSame(3, DB::table('host')->where('domainstatus', 'Active')->count());
            $this->assertSame(3, DB::table('paid_invoice_effects')->where('action', 'create')->where('status', 'completed')->count());
            $this->assertSame(1, DB::table('paid_invoice_effects')->where('action', 'host_dates')->count());
        }

        public static function immediateOrders(): array
        {
            return ['order' => [self::PAID], 'invoice-less payment' => [self::FREE]];
        }

        #[DataProvider('immediateOrders')]
        public function test_committed_tasks_keep_admin_origin_on_recovery_and_ignore_late_delivery(array $line): void
        {
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
            DB::transaction(function () use ($line): void {
                $this->order([$line]);
                $this->assertDatabaseCount('run_maping', $line['qty']);
                $this->assertSame([], $this->requests);
            });
            $this->assertDatabaseCount('invoices', $line === self::PAID ? 1 : 0);
            $this->assertDatabaseCount('invoice_items', $line === self::PAID ? 1 : 0);
            [$level, $requests] = $this->requests[0];
            $this->assertSame(0, $level);
            $this->assertSame($line === self::PAID ? ['async', 'async', 'async_create'] : ['async_create', 'async_create'], array_column($requests, 'url'));
            $consumer = new AutoCreate;
            foreach (array_slice($requests, -$line['qty']) as $request) {
                $payload = $request['data'];
                $id = $payload['hid'];
                $this->assertTrue($payload['is_admin']);
                $this->assertSame(self::IP, $payload['ip']);
                $this->assertSame(DB::table('orders')->sole()->id, $payload['checkout_order_id']);
                $task = DB::table('run_maping')->where('host_id', $id)->sole();
                $this->assertSame('waiting', json_decode($task->active_type_param, true)['state']);
                DB::table('run_maping')->where('id', $task->id)->update(['last_execute_time' => time() - 301]);
                $recovered = app(CheckoutHostCreation::class)->claimWaiting($task, time() - 300);
                $this->assertEquals($payload, $recovered);
                $this->assertTrue($consumer->handle($recovered));
                $this->assertTrue($consumer->handle($payload));
                $this->assertSame([true], $this->created[$id]);
                $this->assertDatabaseHas('run_maping', ['id' => $task->id, 'status' => 1]);
                $this->assertDatabaseHas('host', ['id' => $id, 'domainstatus' => 'Active']);
            }
        }

        public function test_resource_pool_and_non_pending_hosts_do_not_get_checkout_tasks(): void
        {
            DB::table('products')->where('id', 12)->update(['api_type' => 'resource']);
            $this->order([self::FREE]);
            $this->assertCount(2, $this->requests[0][1]);
            foreach ($this->requests[0][1] as $request) {
                $this->assertSame('async_create', $request['url']);
                $this->assertSame(self::IP, $request['data']['ip']);
                $this->assertTrue($request['data']['is_admin']);
                $this->assertArrayNotHasKey('checkout_order_id', $request['data']);
            }
            DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
            $this->order([self::PAID], ['status' => 'Active']);
            $this->assertSame(['async', 'async'], array_column($this->requests[1][1], 'url'));
            $this->assertDatabaseEmpty('run_maping');
        }

        public function test_automatic_redelivery_cannot_authorize_a_supplier_retry(): void
        {
            DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'auto_setup' => 'order']);
            $calls = 0;
            app(HostDriverDispatcher::class)->register('zjmf_api', ['create'], static function () use (&$calls) {
                $calls++;

                return ['status' => 400, 'msg' => 'fixture'];
            });
            $this->order([self::PAID]);
            $payload = $this->requests[0][1][2]['data'];
            $consumer = new AutoCreate;
            $this->assertFalse($consumer->handle($payload));
            $task = DB::table('run_maping')->sole();
            $this->assertSame('finance_retry', json_decode($task->active_type_param, true)['state']);
            $this->assertFalse($consumer->handle($payload));
            $this->assertSame(1, $calls);
            $admin = new Host;
            $admin->is_admin = true;
            $admin->createForCheckout($payload['hid'], $payload['ip'], $payload['checkout_order_id']);
            $this->assertSame(2, $calls);
        }

        private function supplierStock(array $options = []): void
        {
            DB::table('products')->where('id', 11)->update($options + [
                'api_type' => 'zjmf_api', 'auto_setup' => '', 'upstream_stock_control' => 1, 'upstream_qty' => 1,
            ]);
        }

        public function test_failed_task_registration_rolls_back_both_limits_and_credit(): void
        {
            $this->supplierStock(['auto_setup' => 'order']);
            $this->rejectDatabaseWrite('reject_task', 'INSERT', 'run_maping', 'fixture');
            $result = $this->order([self::PAID], ['use_credit' => 1], 400);
            $this->assertStringContainsString('开通任务保存失败', $result['msg']);
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 5, 'upstream_qty' => 1]);
            $this->assertSame('20.00', DB::table('clients')->sole()->credit);
            foreach (['orders', 'host', 'invoices', 'invoice_items', 'credit', 'run_maping', 'paid_invoice_dispatches'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
            $this->assertSame([], $this->requests);
            Queue::assertNothingPushed();
        }

        public function test_admin_reserves_hidden_supplier_stock_once_per_unit_even_across_lines(): void
        {
            $this->supplierStock(['hidden' => 1, 'upstream_qty' => 2]);
            $this->assertFalse(StockAvailability::reserve((array) DB::table('products')->find(11), 1));
            $this->order([self::PAID, self::PAID]);
            $this->order([self::PAID], expected: 400);
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 3, 'upstream_qty' => 0]);
            $this->assertDatabaseCount('orders', 1);
            $this->assertDatabaseCount('host', 2);

            $this->supplierStock(['stock_control' => 0]);
            $this->order([self::PAID]);
            $this->order([self::PAID], expected: 400);
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 3, 'upstream_qty' => 0]);
            $this->assertDatabaseCount('orders', 2);
        }

        public function test_admin_takes_last_supplier_unit_while_checkout_holds_an_older_snapshot(): void
        {
            $this->supplierStock();
            config(['database.connections.admin_writer' => config('database.connections.mysql')]);
            $this->assertNotSame(DB::selectOne('SELECT CONNECTION_ID() id')->id,
                DB::connection('admin_writer')->selectOne('SELECT CONNECTION_ID() id')->id);

            // Both writers have an open transaction before the storefront's conditional decrement.
            DB::connection()->beforeExecuting(function (string $sql): void {
                if (! str_starts_with($sql, 'update `products`')) {
                    return;
                }
                $this->assertSame(1, DB::transactionLevel());
                DB::setDefaultConnection('admin_writer');
                try {
                    $this->order([self::PAID]);
                } finally {
                    DB::setDefaultConnection('mysql');
                    DB::purge('admin_writer');
                }
            });
            try {
                (new CheckoutOrderWriter)->persist(
                    8, '12.34', 'FixturePay', 'FixturePay', true, [[
                        'productid' => 11, 'uid' => 8, 'qty' => 1, 'billingcycle' => 'monthly',
                        'host' => 'fixture.invalid', 'password' => '', 'product_config' => [], 'customfields' => [],
                    ]], [], [], false, false, null, null, ['invoice' => '%d %d'], 'invoice failed',
                    static fn () => 'sold out',
                );
                $this->fail('Checkout unexpectedly committed');
            } catch (RuntimeException $error) {
                $this->assertSame('sold out', $error->getMessage());
            }
            $this->assertSame(0, DB::transactionLevel());
            foreach (['orders', 'invoices', 'invoice_items', 'host'] as $table) {
                $this->assertSame(7, DB::table($table)->sole()->uid);
            }
            $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 4, 'upstream_qty' => 0]);
        }
    }
}
