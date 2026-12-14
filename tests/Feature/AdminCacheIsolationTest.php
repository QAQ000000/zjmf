<?php

namespace Tests\Feature;

use App\Http\Middleware\Check;
use App\Jobs\InvoicePaidJob;
use App\Services\System\RuntimeStatus;
use App\Services\System\RuntimeStatusMenu;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Tests\Support\ProductEditDatabase;

final class AdminCacheIsolationTest extends TestCase
{
    use ProductEditDatabase;

    private ?Process $redis = null;

    private ?string $directory = null;

    public static function refreshRoutes(): array
    {
        return [
            'legacy' => ['/admin/clear_cache'],
            'runtime status' => ['/admin/system/refresh-site-cache'],
        ];
    }

    #[DataProvider('refreshRoutes')]
    public function test_admin_cache_clear_evicts_read_caches_and_preserves_live_state_on_the_same_redis_connection(string $route): void
    {
        $this->startRedis();
        $this->createTables();

        $this->assertSame('Before cache clear', configuration('company_name'));
        // An external SQL writer does not trigger Laravel's query listener.
        DB::connection()->getPdo()->exec("update configuration set value = 'After cache clear' where setting = 'company_name'");
        $this->app->instance('request', Request::create('/up'));
        $this->assertSame('Before cache clear', configuration('company_name'));

        $jwt = createJwt(['id' => 7, 'username' => 'fixture-client']);
        $originalLock = Cache::lock('zjmf:paid-renewal:12', 60);
        $this->assertTrue($originalLock->get());
        $passwordChangedAt = time() - 10;
        Cache::put('client_user_update_pass_7', $passwordChangedAt, 60);
        Cache::put('admin_user_login_error_num_fixture', 2, 60);
        Cache::put('unrelated-application-data', 'retain', 60);
        Cache::store('other-app')->put('cmf_options_site_info', 'retain', 60);

        $queue = Queue::connection('redis');
        $queue->push(new InvoicePaidJob(['invoiceid' => 12]), '', 'billing');

        $keys = [
            'cmf_options_site_info',
            'cmf_options_cdn_settings',
            'shd_all_products_list',
            'shd_all_products_info',
            'shd_all_products_detail_12',
            'admin_menus_1',
        ];
        foreach ($keys as $key) {
            Cache::forever($key, 'stale');
        }
        Cache::tags('admin_menus')->forever('admin_menus_without_store_1', 'stale');

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $adminSessionId = $this->app['session']->driver()->getId();
        $otherSessionId = str_repeat('s', 40);
        $sessionStorage = $this->app['session']->driver()->getHandler();
        $this->assertTrue($sessionStorage->write($otherSessionId, 'fixture-session'));

        $this->withCookie(config('session.cookie'), $adminSessionId)
            ->withCredentials()
            ->postJson($route)
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertSessionHas('ADMIN_ID', 1);

        $this->assertSame('After cache clear', configuration('company_name'));
        $this->assertSame('fixture-session', $sessionStorage->read($otherSessionId));
        $token = app(Check::class)->checkToken(Request::create('/openapi/user', server: [
            'HTTP_AUTHORIZATION' => 'Bearer '.$jwt,
        ]));
        $this->assertSame(1001, $token['status']);
        $this->assertSame(7, $token['id']);
        $this->assertSame($passwordChangedAt, (int) Cache::get('client_user_update_pass_7'));
        $this->assertSame(2, (int) Cache::get('admin_user_login_error_num_fixture'));
        $this->assertFalse(Cache::lock('zjmf:paid-renewal:12', 60)->get());
        $this->assertTrue($originalLock->release());
        $this->assertSame(1, $queue->size('billing'));
        $job = $queue->pop('billing');
        $this->assertSame(InvoicePaidJob::class, $job->payload()['displayName']);
        $job->delete();

        $this->assertSame('retain', Cache::get('unrelated-application-data'));
        $this->assertSame('retain', Cache::store('other-app')->get('cmf_options_site_info'));
        $this->assertNull(Cache::tags('admin_menus')->get('admin_menus_without_store_1'));
        foreach ($keys as $key) {
            $this->assertNull(Cache::get($key), $key);
        }
    }

    public function test_runtime_status_distinguishes_redis_availability_and_restricted_info(): void
    {
        $this->startRedis();
        $status = app(RuntimeStatus::class);
        $redis = $status->read()['redis'];
        $this->assertSame('connected', $redis['status']);
        $this->assertGreaterThan(0, $redis['used_bytes']);
        $this->assertSame(0, $redis['limit_bytes']);

        $client = Redis::connection('test-isolation')->client();
        $this->assertContains($client->rawCommand('ACL', 'SETUSER', 'runtime-probe', 'on', '>fixture-probe', '+ping', '+select'), [true, 'OK']);
        config([
            'cache.stores.redis.connection' => 'restricted-probe',
            'database.redis.restricted-probe' => array_replace(config('database.redis.test-isolation'), [
                'username' => 'runtime-probe', 'password' => 'fixture-probe',
            ]),
        ]);
        $redis = $status->read()['redis'];
        $this->assertSame('connected', $redis['status']);
        $this->assertNull($redis['used_bytes'] ?? null);
        $this->assertNull($redis['limit_bytes'] ?? null);

        config(['database.redis.restricted-probe.host' => $this->directory.'/absent.sock']);
        $this->assertSame(['status' => 'unreachable'], $status->read()['redis']);
        config(['cache.default' => 'file']);
        $this->assertSame(['status' => 'unused'], $status->read()['redis']);
    }

    public function test_runtime_status_reads_database_queue_states_without_reserving_jobs(): void
    {
        $this->assertIsolatedTestDatabase();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => config('database.default'),
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.connections.database.queue' => 'main',
        ]);
        $migration = require base_path('database/migrations/2026_11_28_000002_create_laravel_jobs_table.php');
        $migration->up();
        $this->freezeTime();
        $queue = Queue::connection('database');
        $job = new InvoicePaidJob(['invoiceid' => 12]);
        $queue->later(20, $job, '', 'billing');
        $queue->push($job, '', 'billing');
        $queue->push($job, '', 'main');
        $this->assertNotNull($queue->pop('main'));
        $this->travel(150)->seconds();
        $queue->later(60, $job, '', 'billing');
        $queue->push($job, '', 'default');
        $queue->push($job, '', 'untracked');
        $before = DB::table('laravel_jobs')->orderBy('id')->get()->all();

        $status = app(RuntimeStatus::class)->read()['queue'];
        $this->assertSame('database', $status['driver']);
        $this->assertTrue($status['available']);
        $rows = array_column($status['queues'], null, 'name');
        $this->assertSame([
            'main', 'default', 'billing', 'provision', 'mail', 'sms', 'SendActivationMarketing', 'bots', 'autoCreate',
            'sendActivationMailBase', 'sendActivationMail',
        ], array_column($status['queues'], 'name'));
        $this->assertQueueRow($rows['default'], 'default', 1, 0, 0, 0);
        $this->assertQueueRow($rows['main'], 'main', 0, 0, 1, null);
        $this->assertQueueRow($rows['billing'], 'billing', 2, 1, 0, 150);
        $this->assertQueueRow($rows['bots'], 'bots', 0, 0, 0, null);
        $this->assertEquals($before, DB::table('laravel_jobs')->orderBy('id')->get()->all());

        Schema::drop('laravel_jobs');
        $status = app(RuntimeStatus::class)->read();
        $this->assertSame(['driver' => 'database', 'available' => false, 'queues' => []], $status['queue']);
        $this->assertArrayHasKey('operations', $status);
    }

    public function test_runtime_status_reads_redis_queue_states_without_migrating_jobs(): void
    {
        $this->startRedis();
        config(['queue.default' => 'redis', 'queue.connections.redis.queue' => 'billing']);
        $this->freezeTime();
        $queue = Queue::connection('redis');
        $job = new InvoicePaidJob(['invoiceid' => 12]);
        $queue->push($job, '', 'billing');
        $queue->push($job, '', 'billing');
        $this->assertNotNull($queue->pop('billing'));
        $queue->later(20, $job, '', 'billing');
        $queue->pushRaw('{"uuid":"legacy-ready","attempts":0}', 'bots');
        $this->travel(150)->seconds();
        $queue->later(60, $job, '', 'billing');
        $redis = Redis::connection('test-isolation');
        $keys = ['queues:billing', 'queues:billing:delayed', 'queues:billing:reserved', 'queues:billing:notify'];
        $before = array_map(fn (string $key) => $redis->dump($key), $keys);

        $status = app(RuntimeStatus::class)->read()['queue'];
        $this->assertSame('redis', $status['driver']);
        $this->assertTrue($status['available']);
        $names = array_column($status['queues'], 'name');
        $this->assertSame(1, count(array_keys($names, 'billing', true)));
        $rows = array_column($status['queues'], null, 'name');
        $this->assertQueueRow($rows['billing'], 'billing', 1, 2, 1, 150);
        $this->assertQueueRow($rows['bots'], 'bots', 1, 0, 0, null);
        $this->assertSame($before, array_map(fn (string $key) => $redis->dump($key), $keys));

        config(['database.redis.test-isolation.host' => $this->directory.'/absent.sock']);
        $status = app(RuntimeStatus::class)->read();
        $this->assertSame(['driver' => 'redis', 'available' => false, 'queues' => []], $status['queue']);
        $this->assertArrayHasKey('operations', $status);
    }

    private function assertQueueRow(array $row, string $name, int $pending, int $delayed, int $reserved, ?int $oldest): void
    {
        $this->assertSame([
            'name' => $name,
            'pending' => $pending,
            'delayed' => $delayed,
            'reserved' => $reserved,
            'oldest_wait_seconds' => $oldest,
        ], $row);
    }

    public function test_status_and_refresh_require_separate_admin_permissions(): void
    {
        $this->createTables();
        $this->createProductEditTables(['auth_rule', 'auth_access', 'role']);
        DB::table('user')->insert(['id' => 2, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role')->insert(['id' => 2, 'name' => 'Status reader', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        $system = DB::table('auth_rule')->insertGetId([
            'name' => 'system', 'app' => 'admin', 'type' => 'admin_url', 'status' => 1, 'is_display' => 1,
        ]);
        $view = DB::table('auth_rule')->insertGetId([
            'name' => RuntimeStatusMenu::VIEW, 'app' => 'admin', 'type' => 'admin_url',
            'status' => 1, 'is_display' => 1, 'pid' => $system, 'url' => '/runtime-status',
        ]);
        $refresh = DB::table('auth_rule')->insertGetId([
            'name' => RuntimeStatusMenu::REFRESH, 'app' => 'admin', 'type' => 'admin_url',
            'status' => 1, 'is_display' => 0, 'pid' => $view,
        ]);
        $this->getJson('/admin/system/runtime-status')->assertJsonPath('status', 405);
        $this->postJson('/admin/system/refresh-site-cache')->assertJsonPath('status', 405);

        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => '2']);
        $menu = app(\app\admin\model\AdminUserModel::class);
        $this->assertSame([], $menu->get_rule(2));
        $this->getJson('/admin/system/runtime-status')->assertJsonPath('status', 401);
        $this->postJson('/admin/system/refresh-site-cache')->assertJsonPath('status', 401);

        DB::table('auth_access')->insert([
            ['role_id' => 2, 'rule_id' => $system, 'rule_name' => 'system'],
            ['role_id' => 2, 'rule_id' => $view, 'rule_name' => RuntimeStatusMenu::VIEW],
        ]);
        $this->assertSame('/runtime-status', $menu->get_rule(2)[0]['list'][0]['url'] ?? null);
        $this->getJson('/admin/system/runtime-status')->assertJsonPath('status', 200)
            ->assertJsonPath('data.can_refresh', false)
            ->assertJsonPath('data.queue', ['driver' => 'sync', 'available' => false, 'queues' => []]);
        $this->postJson('/admin/system/refresh-site-cache')->assertJsonPath('status', 401);

        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $refresh, 'rule_name' => RuntimeStatusMenu::REFRESH]);
        $this->getJson('/admin/system/runtime-status')->assertJsonPath('data.can_refresh', true);
        $this->postJson('/admin/system/refresh-site-cache')->assertJsonPath('status', 200);
    }

    public function test_runtime_status_counts_stalled_dispatches_and_todays_failed_steps(): void
    {
        $status = app(RuntimeStatus::class);
        $this->assertSame([
            'stalled_queued' => null, 'failed_fulfillment' => null, 'failed_daily_steps' => null,
        ], $status->read()['operations']);

        $this->createTables();
        Schema::create('paid_invoice_dispatches', function (Blueprint $table): void {
            $table->string('status');
            $table->unsignedInteger('next_dispatch_at');
        });
        DB::table('paid_invoice_dispatches')->insert([
            ['status' => 'queued', 'next_dispatch_at' => now()->subHour()->timestamp],
            ['status' => 'queued', 'next_dispatch_at' => now()->addMinute()->timestamp],
            ['status' => 'pending', 'next_dispatch_at' => now()->subHour()->timestamp],
            ['status' => 'failed', 'next_dispatch_at' => now()->subHour()->timestamp],
        ]);
        DB::table('configuration')->insert(['setting' => 'cron_daily_step_state', 'value' => json_encode([
            'date' => now(config('app.timezone'))->toDateString(),
            'steps' => ['invoice' => 'failed', 'ticket' => 'succeeded', 'host' => 'failed'],
        ], JSON_THROW_ON_ERROR)]);

        $this->assertSame([
            'stalled_queued' => 1, 'failed_fulfillment' => 1, 'failed_daily_steps' => 2,
        ], $status->read()['operations']);
    }

    protected function tearDown(): void
    {
        try {
            $this->redis?->stop(1);
            if ($this->directory !== null) {
                rmdir($this->directory);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function startRedis(): void
    {
        $executable = getenv('ZJMF_TEST_REDIS_SERVER') ?: (new ExecutableFinder())->find('redis-server');
        if (!$executable || !class_exists(\Redis::class)) {
            $this->markTestSkipped('Set ZJMF_TEST_REDIS_SERVER to run with a disposable Redis server and phpredis.');
        }

        $this->directory = sys_get_temp_dir().'/zjmf-redis-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $socket = $this->directory.'/redis.sock';
        $this->redis = new Process([
            $executable, '--port', '0', '--unixsocket', $socket, '--unixsocketperm', '700', '--dir', $this->directory,
            '--save', '', '--appendonly', 'no',
        ]);
        $this->redis->start();
        $deadline = microtime(true) + 5;
        do {
            clearstatcache(true, $socket);
            if (file_exists($socket)) {
                break;
            }
            usleep(10_000);
        } while ($this->redis->isRunning() && microtime(true) < $deadline);
        $this->assertSame('socket', file_exists($socket) ? filetype($socket) : null, $this->redis->getErrorOutput());

        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'cache.default' => 'redis',
            'cache.stores.redis.connection' => 'test-isolation',
            'cache.stores.redis.lock_connection' => 'test-isolation',
            'cache.stores.other-app' => ['driver' => 'redis', 'connection' => 'test-isolation', 'prefix' => 'other_'],
            'database.redis.client' => 'phpredis',
            'database.redis.test-isolation' => ['host' => $socket, 'port' => 0, 'database' => 0],
            'queue.connections.redis.connection' => 'test-isolation',
            'session.driver' => 'redis',
            'session.connection' => 'test-isolation',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture-redis-auth'],
            ['setting' => 'company_name', 'value' => 'Before cache clear'],
        ]);
        Schema::create('options', function (Blueprint $table): void {
            $table->string('option_name');
            $table->text('option_value');
        });
        DB::table('options')->insert(['option_name' => 'site_info', 'option_value' => '{}']);
        Schema::create('products', fn (Blueprint $table) => $table->id());
        DB::table('products')->insert(['id' => 12]);

        Schema::create('user', function (Blueprint $table): void {
            $table->id();
            $table->integer('user_status');
            $table->integer('last_login_time');
            foreach (['last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        Schema::create('role_user', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        Schema::create('user_token', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
    }
}
