<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PublicController;
use App\Jobs\LegacyThinkJob;
use App\Services\Bots\BotNotifications;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Host;
use App\Services\Logic\HostDriverDispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\PendingResourceRetryInput;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PendingResourceRetryTest extends TestCase
{
    use ProductEditDatabase;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/../Fixtures/pending_resource_retry_effects.php';
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['host', 'products', 'clients', 'configuration', 'run_maping']);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->insert(['id' => 3, 'name' => 'Retry fixture', 'type' => 'other', 'api_type' => 'resource']);
        DB::table('clients')->insert(['id' => 7, 'email' => 'retry@example.invalid']);
        DB::table('host')->insert(['id' => 42, 'uid' => 7, 'productid' => 3, 'domainstatus' => 'Pending', 'dcimid' => 0]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'retry-fixture-cookie'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '0'],
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->mock(BotNotifications::class)->shouldNotReceive('hostChanged', 'hostCreateFailed');
        foreach (['resource', 'normal'] as $driver) {
            app(HostDriverDispatcher::class)->register($driver, ['create'], function ($action, $host) use ($driver): array {
                $lock = Cache::lock('HOST_DEFAULT_ACTION_CREATE_42', 300);
                $this->assertFalse($lock->get());
                $this->calls[] = [$action, $host['id'], $driver];

                return ['status' => 406, 'msg' => 'Synthetic provisioning retry', 'retryable' => true];
            });
        }
    }

    public static function changedCandidates(): array
    {
        return [
            'allocated during probes' => [['dcimid' => 70], []],
            'no longer pending' => [['domainstatus' => 'Active'], []],
            'different driver' => [[], ['api_type' => 'normal']],
            'snapshot no longer matches product' => [['binding_api_type' => 'resource'], ['resource_pid' => 91]],
        ];
    }

    #[DataProvider('changedCandidates')]
    public function test_retry_rechecks_current_binding_under_the_existing_lock(array $hostChanges, array $productChanges): void
    {
        DB::table('host')->where('id', 42)->update($hostChanges ?: ['dcimid' => 0]);
        DB::table('products')->where('id', 3)->update($productChanges ?: ['api_type' => 'resource']);
        $host = new Host();
        $host->pendingResourceRetry = true;

        $this->assertTrue($host->createFinal(42)['skipped']);
        $this->assertSame([], $this->calls);
        $this->assertLockReleased();
        $this->assertDatabaseEmpty('run_maping');
    }

    public function test_deleted_candidate_is_skipped_and_the_lock_is_released(): void
    {
        DB::table('host')->where('id', 42)->delete();
        $host = new Host();
        $host->pendingResourceRetry = true;

        $this->assertTrue($host->createFinal(42)['skipped']);
        $this->assertSame([], $this->calls);
        $this->assertLockReleased();
    }

    public function test_valid_pending_retry_runs_the_driver_while_manual_create_keeps_its_old_scope(): void
    {
        $host = new Host();
        $host->pendingResourceRetry = true;
        $this->assertTrue($host->create(42)['retryable']);
        $this->assertLockReleased();
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Suspended', 'dcimid' => 70]);
        DB::table('products')->where('id', 3)->update(['api_type' => 'normal']);
        $this->assertTrue((new Host())->createFinal(42)['retryable']);
        $this->assertSame([['create', 42, 'resource'], ['create', 42, 'normal']], $this->calls);
        $this->assertLockReleased();
    }

    public function test_async_receiver_preserves_the_restrictive_marker_and_skips_without_run_map(): void
    {
        DB::table('host')->where('id', 42)->update(['dcimid' => 70]);

        $this->receiveRetry();

        $this->assertSame([], $this->calls);
        $this->assertDatabaseEmpty('run_maping');
        $this->assertLockReleased();
    }

    public function test_duplicate_retries_do_not_create_an_already_allocated_instance_again(): void
    {
        $this->mock(BotNotifications::class)->shouldReceive('hostChanged')->once();
        app(HostDriverDispatcher::class)->register('resource', ['create'], function (): array {
            $this->calls[] = ['create', 42, 'resource'];

            return ['status' => 200, 'msg' => 'Synthetic allocation', 'hostid' => 70, 'domainstatus' => 'Active'];
        });
        $host = new Host();
        $host->pendingResourceRetry = true;

        $this->assertSame(200, $host->createFinal(42)['status']);
        $this->assertTrue($host->createFinal(42)['skipped']);
        $this->assertSame([['create', 42, 'resource']], $this->calls);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 70, 'domainstatus' => 'Active']);
        $this->assertLockReleased();
    }

    public function test_real_database_worker_preserves_the_retry_marker_and_rechecks_before_dispatch(): void
    {
        foreach (['2026_11_28_000001_create_failed_jobs_table.php', '2026_11_28_000002_create_laravel_jobs_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        config([
            'queue.default' => 'database', 'queue.connections.database.connection' => 'mysql',
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.failed.driver' => 'database-uuids', 'queue.failed.database' => 'mysql',
        ]);
        updateConfiguration('shd_allow_auto_create_queue', '1');

        $this->receiveRetry();
        $payload = json_decode(DB::table('laravel_jobs')->sole()->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(LegacyThinkJob::class, $payload['job']);
        $this->assertTrue($payload['data']['data']['pending_resource_retry']);
        DB::table('host')->where('id', 42)->update(['dcimid' => 70]);
        $this->assertDatabaseEmpty('run_maping');
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'default', '--once' => true,
            '--tries' => 1, '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertExitCode(0);

        $this->assertSame([], $this->calls);
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertDatabaseEmpty('failed_jobs');
        $this->assertDatabaseEmpty('run_maping');
        $this->assertLockReleased();
    }

    private function receiveRetry(): void
    {
        $payload = [['url' => 'async_create', 'data' => [
            'hid' => 42, 'is_admin' => false, 'ip' => '', 'pending_resource_retry' => true,
        ]]];
        $cacheKey = md5(json_encode($payload));
        Cache::put($cacheKey, 'synthetic-retry-token', 60);
        PendingResourceRetryInput::$body = json_encode($payload + [
            'token' => 'synthetic-retry-token', 'sign' => legacyAsyncPayloadSign($payload),
        ], JSON_THROW_ON_ERROR);
        $controller = (new \ReflectionClass(PublicController::class))->newInstanceWithoutConstructor();
        $this->app->instance(PublicController::class, $controller);
        $this->postJson('/admin/async_create', json_decode(PendingResourceRetryInput::$body, true))->assertOk();
        $this->assertFalse(Cache::has($cacheKey));
    }

    private function assertLockReleased(): void
    {
        $lock = Cache::lock('HOST_DEFAULT_ACTION_CREATE_42', 300);
        $this->assertTrue($lock->get());
        $lock->release();
    }
}
