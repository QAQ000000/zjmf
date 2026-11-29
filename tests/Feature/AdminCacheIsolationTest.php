<?php

namespace Tests\Feature;

use App\Http\Middleware\Check;
use App\Jobs\InvoicePaidJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AdminCacheIsolationTest extends TestCase
{
    private ?Process $redis = null;

    private ?string $directory = null;

    public function test_admin_cache_clear_evicts_read_caches_and_preserves_live_state_on_the_same_redis_connection(): void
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
            'init_hook_plugins',
            'init_hook_plugins_system_hook_plugins',
            'admin_menus_1',
        ];
        foreach ($keys as $key) {
            Cache::forever($key, 'stale');
        }
        Cache::tags('init_hook_plugins')->forever('plugin-discovery', 'stale');

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $adminSessionId = $this->app['session']->driver()->getId();
        $otherSessionId = str_repeat('s', 40);
        $sessionStorage = $this->app['session']->driver()->getHandler();
        $this->assertTrue($sessionStorage->write($otherSessionId, 'fixture-session'));

        $this->withCookie(config('session.cookie'), $adminSessionId)
            ->withCredentials()
            ->postJson('/admin/clear_cache')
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
        $this->assertFalse(Cache::lock('zjmf:paid-renewal:12', 60)->get());
        $this->assertTrue($originalLock->release());
        $this->assertSame(1, $queue->size('billing'));
        $job = $queue->pop('billing');
        $this->assertSame(InvoicePaidJob::class, $job->payload()['displayName']);
        $job->delete();

        $this->assertSame('retain', Cache::get('unrelated-application-data'));
        $this->assertSame('retain', Cache::store('other-app')->get('cmf_options_site_info'));
        $this->assertNull(Cache::tags('init_hook_plugins')->get('plugin-discovery'));
        foreach ($keys as $key) {
            $this->assertNull(Cache::get($key), $key);
        }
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
