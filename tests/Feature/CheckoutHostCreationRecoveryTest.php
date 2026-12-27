<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Services\Cart\CheckoutCompletion;
use App\Services\Cron\CronTaskContext;
use App\Services\Cron\HostInventory;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\CheckoutHostCreation;
use Tests\Support\ProductEditDatabase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CheckoutHostCreationRecoveryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Queue::fake();
        $this->createCheckoutTables();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client', 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-checkout-client'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '1'],
            ['setting' => 'domain', 'value' => 'http://127.0.0.1:1'],
            ['setting' => 'curlTime', 'value' => '1'],
        ]);
        Schema::table('host', function (Blueprint $table): void {
            foreach (['dcimid', 'port'] as $field) $table->integer($field)->default(0);
            foreach (['dedicatedip', 'username', 'assignedips', 'stream_info', 'os_url'] as $field) $table->text($field)->default('');
        });
        $this->createProductEditTables(['user', 'role_user', 'user_token', 'option', 'auth_rule', 'auth_access', 'admin_log']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Synthetic admin', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        Schema::table('products', fn (Blueprint $table) => $table->integer('welcome_email')->default(0));
        Schema::table('clients', fn (Blueprint $table) => $table->string('email')->default(''));
        Schema::create('zjmf_pushhost', function (Blueprint $table): void {
            $table->id();
            foreach (['host_id', 'num', 'status'] as $field) $table->integer($field)->default(0);
            $table->string('url')->default(''); $table->text('post_data')->default('');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id','host_id','from_type','active_type','status','create_time','last_execute_time'] as $field) $table->integer($field)->default(0);
            foreach (['user','description','active_user','active_type_param'] as $field) $table->text($field)->nullable();
        });
        foreach (['000001_create_failed_jobs_table','000002_create_laravel_jobs_table','000009_create_paid_invoice_dispatches_table'] as $migration) {
            (require database_path('migrations/2026_11_28_'.$migration.'.php'))->up();
        }
        (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();

    }

    public function test_order_commit_alone_leaves_a_recoverable_task_without_running_completion(): void
    {
        $this->seedCart();
        $order = app(\App\Services\Cart\CheckoutOrderWriter::class)->persist(
            7, 5, '', '', true, [[
                'qty' => 1, 'product_config' => [], 'customfields' => [], 'host' => 'fixture.invalid',
                'password' => '', 'productid' => 11, 'uid' => 7, 'billingcycle' => 'monthly', 'domainstatus' => 'Pending',
            ]], [], [], false, false, '', null, ['invoice' => '%d %d'], 'failed', static fn ($name) => $name
        );
        $this->assertSame(0, DB::transactionLevel());
        $task = DB::table('run_maping')->sole();
        $this->assertSame($order['order_id'], CheckoutHostCreation::orderId(json_decode($task->active_type_param, true)));
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () use (&$calls): array {
            $calls++;
            return ['status' => 200, 'msg' => 'synthetic allocation'];
        });
        $this->repeatTask($task->id, 200);
        $this->assertTrue((new \app\queue\job\AutoCreate())->handle($order['create_after_order'][0]));
        $this->assertSame(1, $calls);
    }

    public function test_cron_dispatches_lost_checkout_via_async_and_late_original_message_is_harmless(): void
    {
        require_once __DIR__.'/../Fixtures/checkout_recovery_cron_transport.php';
        DB::table('configuration')->where('setting', 'shd_allow_auto_create_queue')->update(['value' => '0']);
        $original = $this->seedTrackedHost();
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () use (&$calls): array {
            $calls++;
            return ['status' => 200, 'msg' => 'synthetic allocation'];
        });
        $sent = [];
        $this->app->instance('test.checkout.cron.transport', function ($batch) use (&$sent) {
            $sent[] = $batch;
            return ['status' => 200];
        });
        $cron = new \app\admin\command\Cron();
        DB::table('run_maping')->update(['last_execute_time' => time() - 301]);
        $cron->fiveMinuteCronJob([]);
        $cron->fiveMinuteCronJob([]);
        $this->assertSame([[['url' => 'async_create', 'data' => $original]]], $sent);
        $worker = new \app\queue\job\AutoCreate();
        $this->assertTrue($worker->handle($sent[0][0]['data']));
        $this->assertTrue($worker->handle($original));
        $this->assertSame(1, $calls);
        $this->assertSame(1, DB::table('run_maping')->sole()->status);
        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => 'Active']);
    }

    public function test_recovery_excludes_unsafe_states_and_changed_orders_or_bindings(): void
    {
        $this->seedTrackedHost();
        $recovery = app(\App\Services\Cron\CheckoutCreationRecovery::class);
        $params = json_decode(DB::table('run_maping')->sole()->active_type_param, true);
        $stale = time() - 301;
        foreach (['started', 'unknown', 'finance_retry', 'completed'] as $state) {
            DB::table('run_maping')->update(['last_execute_time' => $stale,
                'active_type_param' => json_encode(array_replace($params, ['state' => $state]))]);
            $recovery->run();
        }
        DB::table('run_maping')->update(['active_type_param' => json_encode($params)]);
        foreach ([
            ['orders', 'status', 'Cancelled'], ['orders', 'status', 'Fraud'], ['orders', 'uid', 8],
            ['orders', 'status', 'Suspend'], ['orders', 'status', 'Terminated'], ['orders', 'delete_time', 1],
            ['clients', 'id', 8],
            ['host', 'uid', 8], ['host', 'orderid', 82], ['host', 'productid', 12],
            ['host', 'domainstatus', 'Suspended'], ['host', 'dcimid', 901],
            ['products', 'api_type', 'zjmf_api'], ['products', 'zjmf_api_id', 9], ['products', 'upstream_pid', 99],
            ['run_maping', 'status', 1], ['run_maping', 'active_type', 5], ['run_maping', 'from_type', 400],
        ] as [$table, $column, $value]) {
            $before = DB::table($table)->value($column);
            DB::table($table)->update([$column => $value]);
            $recovery->run();
            $this->assertSame($stale, DB::table('run_maping')->value('last_execute_time'), "$table.$column");
            DB::table($table)->update([$column => $before]);
        }
        Queue::assertNothingPushed();
        $recovery->run();
        Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, 1);
    }

    public static function faultModes(): array { return [['queue'], ['async']]; }

    private function inject(string $mode): void
    {
        if ($mode === 'queue') {
            Queue::shouldReceive('push')->once()->withArgs(function ($job, $payload, $queue) {
                $this->assertSame(\App\Jobs\LegacyThinkJob::class, $job);
                $this->assertSame(\app\queue\job\AutoCreate::class, $payload['job']);
                $this->assertSame('default', $queue);
                $this->assertDatabaseCount('orders', 1);
                $this->assertSame(0, DB::transactionLevel());
                return true;
            })->andThrow(new \RuntimeException('synthetic auto-create queue push failure'));
        } else {
            DB::table('configuration')->where('setting', 'shd_allow_auto_create_queue')->update(['value' => '0']);
            Log::spy();
        }
    }

    private function assertDispatchFailure(string $mode, bool $tracked): void
    {
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        $this->assertDatabaseCount('paid_invoice_effects', 0);
        $this->assertDatabaseCount('run_maping', $tracked ? 1 : 0);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('host', ['domainstatus' => 'Pending', 'dcimid' => 0]);
        if ($mode === 'async') {
            Log::shouldHaveReceived('warning')->once()->with('Legacy async dispatch failed', ['http_code' => 0, 'curl_errno' => 7]);
        }
    }

    private function cron(): void
    {
        require_once __DIR__.'/../Fixtures/checkout_recovery_cron_transport.php';
        (new HostInventory(new CronTaskContext(static fn () => null)))->hostInfo();
    }

    #[DataProvider('faultModes')]
    public function test_fault_real_checkout_normal_product_recovers_through_admin_task(string $mode): void
    {
        $this->seedCart();
        DB::table('products')->where('id', 11)->update(['auto_setup' => 'order', 'api_type' => 'normal']);
        $this->inject($mode);
        $request = Request::create('/cart/settle', 'POST', ['pos' => [0], 'checkout' => 1]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
        $this->app->instance('request', $request);
        $data = (new CartController())->settle(new ThinkRequest())->getData(true);
        $this->assertSame(1001, $data['status'], $data['msg'] ?? '');
        $this->assertDispatchFailure($mode, true);
        $host = DB::table('host')->sole();
        $this->assertSame((int) DB::table('orders')->sole()->id, (int) $host->orderid);
        DB::table('host')->update(['regdate' => time() - 301]);
        $this->app->instance('test.checkout.cron.transport', function () { $this->fail('Normal host must not be included in resource retry'); });
        $this->cron();
        $this->assertDatabaseHas('host', ['id' => $host->id, 'domainstatus' => 'Pending']);
        $task = DB::table('run_maping')->sole();
        $params = json_decode($task->active_type_param, true);
        $this->assertSame('waiting', $params['state']);
        $this->assertSame((int) $host->orderid, $params['checkout_order_id']);
        $this->assertSame((int) $host->id, $params[0]);
        $this->assertSame(0, $task->status);
        $this->assertStringContainsString($mode === 'queue' ? '入队失败' : '未收到派发确认', $task->description);
        $created = 0;
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () use (&$created): array {
            $created++;
            return ['status' => 200, 'msg' => 'synthetic allocation'];
        });
        $this->repeatTask($task->id, 200);
        $this->assertSame(1, $created);
        $this->assertDatabaseHas('host', ['id' => $host->id, 'domainstatus' => 'Active']);
        $this->assertDatabaseHas('run_maping', ['id' => $task->id, 'status' => 1]);
        // A late queue delivery after the administrator's recovery must be a no-op.
        $this->assertTrue((new \app\queue\job\AutoCreate())->handle(['hid' => $host->id, 'ip' => '', 'checkout_order_id' => $host->orderid]));
        $this->assertSame(1, $created);
        $this->assertDatabaseCount('run_maping', 1);
    }

    private function repeatTask(int $id, int $status): void
    {
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/run_map/repeat_task', ['rm_id' => $id])
            ->assertOk()->assertJsonPath('status', $status);
    }

    public static function uncertainResults(): array
    {
        return [['exception'], ['failure']];
    }

    #[DataProvider('uncertainResults')]
    public function test_unknown_module_outcome_blocks_queue_and_admin_replay(string $mode): void
    {
        $payload = $this->seedTrackedHost();
        $created = 0;
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () use (&$created, $mode): array {
            $created++;
            if ($mode === 'exception') {
                throw new \RuntimeException('synthetic reply lost');
            }
            return ['status' => 400, 'msg' => 'synthetic ambiguous failure'];
        });
        $consumer = new \app\queue\job\AutoCreate();
        $this->assertFalse($consumer->handle($payload));
        $task = DB::table('run_maping')->sole();
        $this->assertSame('unknown', json_decode($task->active_type_param, true)['state']);
        $this->assertSame(0, $task->status);
        $this->assertFalse($consumer->handle($payload));
        $this->repeatTask($task->id, 400);
        $this->assertSame(1, $created);
        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => 'Pending']);
        $this->assertDatabaseCount('run_maping', 1);
    }

    public function test_started_task_cannot_be_reclaimed_after_worker_loss(): void
    {
        $payload = $this->seedTrackedHost();
        $task = DB::table('run_maping')->sole();
        $params = json_decode($task->active_type_param, true);
        $params['state'] = 'started';
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () {
            $this->fail('Unknown running state must not repeat the module call');
        });
        foreach ([json_encode($params), str_replace('":', '": ', json_encode($params)),
            json_encode(array_reverse($params, true), JSON_PRETTY_PRINT)] as $encoded) {
            DB::table('run_maping')->where('id', $task->id)->update(['active_type_param' => $encoded]);
            $this->assertFalse((new \app\queue\job\AutoCreate())->handle($payload));
            $this->repeatTask($task->id, 400);
            $this->assertDatabaseCount('run_maping', 1);
            $this->assertSame($encoded, DB::table('run_maping')->value('active_type_param'));
        }
        $this->assertDatabaseHas('run_maping', ['id' => $task->id, 'status' => 0]);
    }

    public function test_recovery_finds_formatted_json_without_overwriting_legacy_records(): void
    {
        $this->seedTrackedHost();
        $task = DB::table('run_maping')->sole();
        $encoded = json_encode(array_reverse(json_decode($task->active_type_param, true), true), JSON_PRETTY_PRINT);
        DB::table('run_maping')->update(['active_type_param' => $encoded, 'last_execute_time' => time() - 310]);
        $map = new \App\Services\Logic\RunMap();
        $this->assertTrue($map->saveMap(['host_id' => 51, 'description' => 'legacy', 'active_type_param' => [51, '']], 0, 300, 1));
        DB::table('run_maping')->where('id', '<>', $task->id)->update(['active_type_param' => '{broken', 'last_execute_time' => 1]);
        $this->assertDatabaseCount('run_maping', 2);
        $this->assertSame($encoded, $map->checkoutCreation(51, 81)->active_type_param);
        $recovery = app(\App\Services\Cron\CheckoutCreationRecovery::class);
        $recovery->run();
        $recovery->run();
        Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, 1);
        $this->assertTrue(app(CheckoutHostCreation::class)->recordActivation((array) DB::table('host')->sole()));
        $this->assertDatabaseHas('run_maping', ['id' => $task->id, 'status' => 1]);
        $this->assertDatabaseHas('run_maping', ['active_type_param' => '{broken', 'status' => 0]);
    }

    public function test_cancelled_order_cannot_be_created_by_late_delivery_or_admin_retry(): void
    {
        $payload = $this->seedTrackedHost();
        DB::table('orders')->where('id', 81)->update(['status' => 'Cancelled']);
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () {
            $this->fail('Cancelled order must not provision');
        });
        $this->assertFalse((new \app\queue\job\AutoCreate())->handle($payload));
        $this->repeatTask(DB::table('run_maping')->sole()->id, 400);
    }

    private function seedTrackedHost(): array
    {
        DB::table('products')->insert(['id' => 11, 'api_type' => 'normal', 'type' => 'other', 'auto_setup' => 'order']);
        DB::table('orders')->insert(['id' => 81, 'uid' => 7, 'status' => 'Pending']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'orderid' => 81,
            'billingcycle' => 'free', 'domainstatus' => 'Pending', 'regdate' => time()]);
        return app(CheckoutHostCreation::class)->prepare(51, 81, '192.0.2.51');
    }

    #[DataProvider('faultModes')]
    public function test_fault_resource_checkout_completion_cron_recovers_once(string $mode): void
    {
        require_once __DIR__.'/../Fixtures/host-resource-driver.php';
        $this->app->instance('test.resourceCurl', static fn () => ['status' => 400, 'msg' => 'synthetic unavailable header']);
        DB::table('products')->insert(['id' => 11, 'api_type' => 'resource', 'type' => 'other', 'auto_setup' => 'order']);
        $this->inject($mode);
        DB::transaction(function () {
            DB::table('orders')->insert(['id' => 81, 'uid' => 7, 'status' => 'Pending']);
            DB::table('host')->insert(['id' => 51, 'uid' => 7, 'orderid' => 81, 'productid' => 11,
                'billingcycle' => 'free', 'domainstatus' => 'Pending', 'regdate' => time()]);
            (new CheckoutCompletion())->run(['order_id' => 81, 'invoice_id' => 0, 'hosts' => [['hid' => 51, 'billingcycle' => 'free']],
                'create_after_order' => [51], 'create_after_payment' => []], 0, [], true);
        });
        $this->assertDispatchFailure($mode, false);
        $created = 0;
        app(HostDriverDispatcher::class)->register('resource', ['create'], function ($action, $host) use (&$created): array {
            $this->assertSame('create', $action);
            $this->assertSame(51, (int) $host['id']);
            $created++;
            return ['status' => 200, 'msg' => 'synthetic allocation', 'hostid' => 901, 'domainstatus' => 'Active'];
        });
        $tasks = [];
        $this->app->instance('test.checkout.cron.transport', function ($batch) use (&$tasks) {
            foreach ($batch as $task) {
                $this->assertSame('async_create', $task['url']);
                $this->assertTrue($task['data']['pending_resource_retry']);
                $tasks[] = $task['data'];
            }
            return ['status' => 200];
        });
        $this->cron();
        $this->assertSame([], $tasks);
        DB::table('host')->where('id', 51)->update(['regdate' => time() - 301]);
        $this->cron();
        $this->cron();
        $this->assertCount(2, $tasks);
        // Deliver both captured callbacks through the actual AutoCreate consumer.
        foreach ($tasks as $task) $this->assertTrue((new \app\queue\job\AutoCreate())->handle($task));
        $this->assertSame(1, $created);
        $this->assertDatabaseHas('host', ['id' => 51, 'orderid' => 81, 'dcimid' => 901, 'domainstatus' => 'Active']);
        $this->assertDatabaseCount('run_maping', 1);
        $this->cron();
        $this->assertCount(2, $tasks);

    }

    public static function malformedTaskParameters(): array
    {
        return [[null], [''], ['null'], ['"legacy"'], ['123'], ['true'], ['{broken'], ['[]']];
    }

    #[DataProvider('malformedTaskParameters')]
    public function test_non_array_legacy_parameters_are_rejected_without_driver_call(?string $parameters): void
    {
        DB::table('run_maping')->insert([
            'id' => 91, 'host_id' => 51, 'user_id' => 7, 'active_type' => 1,
            'status' => 0, 'active_type_param' => $parameters,
        ]);
        app(HostDriverDispatcher::class)->register('normal', ['create'], function () {
            $this->fail('Invalid task must not create an instance');
        });
        $this->repeatTask(91, 400);
        $this->assertDatabaseHas('run_maping', ['id' => 91, 'status' => 0]);
    }

    private function seedCart(): void
    {
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Synthetic checkout product', 'qty' => 100,
            'pay_type' => json_encode(['pay_type' => 'free', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"test","rule":[]}', 'password' => '{"show":0}',
            'auto_setup' => 'order', 'api_type' => 'normal',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 10, 'msetupfee' => 2,
        ]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [[
            'pid' => 11, 'qty' => 1, 'billingcycle' => 'free', 'configoptions' => [], 'customfield' => [],
        ]]])]);
    }

    private function createCheckoutTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(0);
            foreach (['username', 'defaultgateway', 'phonenumber'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('default')->default(0);
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('uid');
            $table->text('cart_data');
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['is_truename', 'is_bind_phone', 'clientscount', 'upstream_pid', 'zjmf_api_id',
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'groupid', 'upstream_price_value',
                'upper_reaches_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'auto_setup', 'type'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(0);
            $table->decimal('msetupfee', 10, 2)->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder')->default(0);
        });
        Schema::create('api_user_product', function (Blueprint $table): void {
            foreach (['uid', 'pid', 'ontrial', 'qty'] as $field) {
                $table->integer($field);
            }
        });
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        Schema::create('plugin', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['name', 'title', 'module'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('server_groups', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('mode')->default(1);
        });
        Schema::create('servers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('disabled')->default(0);
            $table->integer('max_accounts')->default(0);
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            $table->string('hostname');
            $table->integer('is_resource')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'serverid', 'regdate', 'nextduedate', 'nextinvoicedate',
                'create_time', 'dcim_os', 'percent_value', 'flag', 'promoid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os',
                'password', 'domain', 'flag_cycle'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('binding_api_type')->default('');
            foreach (['binding_zjmf_api_id', 'binding_upstream_pid', 'binding_upper_reaches_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('order')->default(0);
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'products', 'user'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoiceid', 'create_time', 'update_time', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ordernum', 'status', 'payment', 'notes'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'rel_id', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'description', 'description2', 'payment'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field)->default('');
            }
        });
    }
}
