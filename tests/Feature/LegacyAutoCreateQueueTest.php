<?php

namespace Tests\Feature;

use app\queue\job\AutoCreate;
use App\Http\LegacyRequest;
use App\Jobs\LegacyThinkJob;
use App\Models\Host as HostModel;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Host;
use App\Services\Logic\Provision;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class LegacyAutoCreateQueueTest extends TestCase
{
    private const QUEUE = 'autoCreate';
    private const HOST_ID = 42;
    private const CLIENT_IP = '192.0.2.42';

    private AutoCreateHostProbe $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config([
            'database.connections.sqlite.prefix' => 'shd_',
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'sqlite',
            'queue.connections.database.table' => 'laravel_jobs',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => 'sqlite',
        ]);
        DB::purge('sqlite');
        $this->app->forgetInstance('queue.failer');

        foreach (['2026_11_28_000001_create_failed_jobs_table.php', '2026_11_28_000002_create_laravel_jobs_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->createProvisioningTables();

        $request = AutoCreateQueueRequest::createFrom(Request::create('https://queue-fixture.example.invalid/billing'));
        $this->app->instance('request', $request);
        $this->host = new AutoCreateHostProbe();
        $this->app->instance(Host::class, $this->host);
    }

    public function test_worker_retries_unchanged_payload_on_the_original_queue_until_failed_jobs(): void
    {
        $this->host->throws = true;
        $original = $this->enqueue();

        $this->runWorker();

        $retry = DB::table('laravel_jobs')->sole();
        $this->assertSame(self::QUEUE, $retry->queue);
        $this->assertSame($original, $retry->payload);
        $this->assertSame(1, $retry->attempts);
        $this->assertNull($retry->reserved_at);
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(0, DB::table('run_maping')->count());

        $this->runWorker();

        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame('database', $failed->connection);
        $this->assertSame(self::QUEUE, $failed->queue);
        $this->assertSame($original, $failed->payload);
        $this->assertSame(json_decode($original, true, 512, JSON_THROW_ON_ERROR)['uuid'], $failed->uuid);
        $this->assertStringContainsString('Synthetic provisioning exception', $failed->exception);
        $this->assertSame([$this->expectedCall(), $this->expectedCall()], $this->host->calls);
        $this->assertSame(0, DB::table('run_maping')->count());
    }

    public function test_worker_consumes_a_successfully_retried_job_once(): void
    {
        $this->host->throws = true;
        $this->enqueue();
        $this->runWorker();
        $this->host->throws = false;

        $this->runWorker();
        $this->runWorker();

        $this->assertSame([$this->expectedCall(), $this->expectedCall()], $this->host->calls);
        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertRunMap(1, 300, '的产品成功');
    }

    #[DataProvider('invalidLegacyClasses')]
    public function test_unrunnable_legacy_jobs_leave_a_failed_job_record(string $job, string $message): void
    {
        Queue::push(LegacyThinkJob::class, ['job' => $job, 'data' => []], self::QUEUE);

        $this->runWorker();

        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertStringContainsString($message, DB::table('failed_jobs')->sole()->exception);
    }

    public static function invalidLegacyClasses(): array
    {
        return [
            'missing class' => ['MissingLegacyQueueFixture', 'Legacy queue class not found'],
            'unresolvable class' => [UnresolvableQueueFixture::class, 'Cannot resolve legacy queue class'],
            'missing methods' => [\stdClass::class, 'Legacy queue class has no callable fire or handle method'],
        ];
    }

    public function test_legacy_handle_is_retried_and_deleted_only_after_it_succeeds(): void
    {
        $fixture = new LegacyHandleQueueFixture();
        $this->app->instance(LegacyHandleQueueFixture::class, $fixture);
        Queue::push(LegacyThinkJob::class, ['job' => LegacyHandleQueueFixture::class, 'data' => ['id' => 9]], self::QUEUE);

        $this->runWorker();
        $this->assertSame(1, DB::table('laravel_jobs')->sole()->attempts);
        $this->assertDatabaseEmpty('failed_jobs');

        $fixture->throws = false;
        $this->runWorker();
        $this->assertSame([['id' => 9], ['id' => 9]], $fixture->calls);
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertDatabaseEmpty('failed_jobs');
    }

    public function test_a_normal_business_rejection_is_logged_and_consumed_without_a_retry(): void
    {
        DB::table('products')->where('id', 5)->update(['api_type' => 'zjmf_api']);
        $this->host->result = ['status' => 406, 'msg' => 'Synthetic business rejection'];
        $this->enqueue(isAdmin: false);

        $this->runWorker();
        $this->runWorker();

        $this->assertSame([$this->expectedCall(false)], $this->host->calls);
        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertRunMap(0, 400, 'Synthetic business rejection');
    }

    #[DataProvider('cloudInitialStates')]
    public function test_worker_resumes_cloud_details_for_the_persisted_allocation(string $initialState): void
    {
        $this->cloudTables();
        DB::table('host')->where('id', self::HOST_ID)->update(['domainstatus' => $initialState, 'serverid' => 6]);
        DB::table('products')->where('id', 5)->update(['type' => 'dcimcloud', 'server_group' => 5]);
        $this->app->instance(Host::class, new Host());
        $provision = new class extends Provision
        {
            public function getParams($hostid = 0)
            {
                return [];
            }
        };
        $this->app->instance(Provision::class, $provision);
        $notifications = Mockery::mock(ClientNotifications::class);
        $notifications->shouldReceive('smsRecipient')->andReturn(false);
        $this->app->instance(ClientNotifications::class, $notifications);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);

        $model = Mockery::mock(HostModel::class);
        $model->shouldReceive('getProvisionParams')->with(self::HOST_ID)->times(3)->andReturnUsing(function () {
            return (array) DB::table('host')->where('id', self::HOST_ID)->first() + [
                'type' => 'dcimcloud', 'user_info' => ['email' => 'cloud@example.test', 'username' => 'Cloud owner', 'phonenumber' => ''],
                'configoptions' => array_fill_keys(['area', 'node', 'os', 'cpu', 'memory', 'node_group', 'ip_group', 'node_priority',
                    'system_disk_size', 'data_disk_size', 'network_type', 'bw', 'ip_num', 'flow_limit', 'traffic_bill_type', 'type'], 0),
                'customfields' => [],
            ];
        });
        $this->app->instance(HostModel::class, $model);

        $cloud = Mockery::mock(DcimCloud::class)->makePartial();
        $cloud->shouldReceive('setUrl')->with(6)->twice();
        $cloud->shouldReceive('curl')->with('/user', Mockery::type('array'))->once()->andReturn(['status' => 'success']);
        $cloud->shouldReceive('curl')->with('/user/check', Mockery::type('array'))->once()->andReturn(['data' => ['id' => 71]]);
        $cloud->shouldReceive('curl')->with('/clouds', Mockery::type('array'))->once()->andReturn(['status' => 'success', 'data' => ['id' => 525]]);
        $cloud->shouldReceive('curl')->with('/clouds/525', [], 20, 'GET')->once()->andReturnUsing(function () {
            $this->assertDatabaseHas('host', ['id' => self::HOST_ID, 'dcimid' => 525, 'domainstatus' => 'Pending']);
            return ['status' => 'success', 'data' => ['hostname' => 'incomplete']];
        });
        $cloud->shouldReceive('curl')->with('/clouds/525', [], 20, 'GET')->once()->andReturn([
            'status' => 'success', 'data' => ['hostname' => 'allocated.example.test', 'osuser' => 'root', 'rootpassword' => 'synthetic',
                'mainip' => '192.0.2.50', 'ip' => [['ipaddress' => '192.0.2.50'], ['ipaddress' => '192.0.2.51']], 'ipv6' => null],
        ]);
        $this->app->instance(DcimCloud::class, $cloud);

        $original = $this->enqueue();
        $this->runWorker();

        $this->assertDatabaseHas('host', ['id' => self::HOST_ID, 'dcimid' => 525, 'domainstatus' => 'Pending', 'username' => '']);
        $this->assertSame($original, DB::table('laravel_jobs')->sole()->payload);
        $this->assertDatabaseCount('run_maping', 0);

        $this->runWorker();

        $this->assertDatabaseHas('host', ['id' => self::HOST_ID, 'dcimid' => 525, 'domainstatus' => 'Active',
            'domain' => 'allocated.example.test', 'assignedips' => '192.0.2.51']);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertRunMap(1, 300, '的产品成功');
        $this->assertSame(400, $cloud->createAccount(self::HOST_ID)['status']);
    }

    public static function cloudInitialStates(): array
    {
        return ['pending' => ['Pending'], 'pre-activated' => ['Active']];
    }

    private function cloudTables(): void
    {
        (require database_path('migrations/2026_11_28_000007_track_dcim_creation_allocations.php'))->up();
        Schema::table('host', function (Blueprint $table): void {
            foreach (['serverid', 'port', 'bwlimit'] as $name) {
                $table->integer($name)->default(0);
            }
            $table->string('os_url')->default('');
        });
        foreach (['server_groups', 'servers'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->default('');
            });
        }
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-create-user']);
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->id();
            foreach (['qty', 'configid', 'optionid', 'relid'] as $name) {
                $table->integer($name);
            }
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->id();
            $table->string('option_name');
            $table->integer('option_type');
            $table->integer('upgrade');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->id();
            $table->integer('config_id');
            $table->string('option_name');
        });
        Schema::create('zjmf_pushhost', function (Blueprint $table): void {
            $table->id();
            $table->integer('host_id');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['user', 'usertype', 'description', 'ipaddr', 'port'] as $name) {
                $table->string($name)->default('');
            }
        });
    }

    public function test_real_host_guard_is_released_after_each_failed_attempt(): void
    {
        $this->app->instance(Host::class, new Host());
        $attemptsWithGuard = [];
        $guard = 'HOST_DEFAULT_ACTION_CREATE_'.self::HOST_ID;
        DB::connection()->beforeExecuting(function (string $sql) use (&$attemptsWithGuard, $guard): void {
            if (str_contains($sql, 'host_password')) {
                $attemptsWithGuard[] = !$this->lockCanBeAcquired($guard);
                throw new RuntimeException('Synthetic provisioning parameter failure');
            }
        });

        $this->enqueue();
        // Provision currently uses a legacy dynamic model property.
        $previousReporting = error_reporting(E_ALL & ~E_DEPRECATED);
        try {
            $this->runWorker();
            $this->assertTrue($this->lockCanBeAcquired($guard));
            $this->assertSame(1, DB::table('laravel_jobs')->sole()->attempts);
            $this->runWorker();
        } finally {
            error_reporting($previousReporting);
        }

        $this->assertSame([true, true], $attemptsWithGuard);
        $this->assertTrue($this->lockCanBeAcquired($guard));
        $this->assertSame(0, DB::table('laravel_jobs')->count());
        $this->assertSame(0, DB::table('run_maping')->count());
        $this->assertStringContainsString('Synthetic provisioning parameter failure', DB::table('failed_jobs')->sole()->exception);
    }

    private function lockCanBeAcquired(string $key): bool
    {
        $lock = Cache::lock($key, 300);
        if (!$lock->get()) {
            return false;
        }
        $lock->release();

        return true;
    }

    private function enqueue(bool $isAdmin = true): string
    {
        AutoCreate::push(['hid' => self::HOST_ID, 'ip' => self::CLIENT_IP, 'is_admin' => $isAdmin], self::QUEUE);

        $queued = DB::table('laravel_jobs')->sole();
        $payload = json_decode($queued->payload, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(self::QUEUE, $queued->queue);
        $this->assertSame(LegacyThinkJob::class, $payload['job']);
        $this->assertSame([
            'job' => AutoCreate::class,
            'data' => [
                'hid' => self::HOST_ID, 'ip' => self::CLIENT_IP, 'is_admin' => $isAdmin,
                'queue_req' => ['domain' => 'https://queue-fixture.example.invalid', 'rootUrl' => '/billing'],
            ],
        ], $payload['data']);
        $this->assertSame(0, $queued->attempts);

        return $queued->payload;
    }

    private function runWorker(): void
    {
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => self::QUEUE, '--once' => true,
            '--tries' => 2, '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertExitCode(0);
    }

    private function expectedCall(bool $isAdmin = true): array
    {
        return [self::HOST_ID, self::CLIENT_IP, $isAdmin, 'https://queue-fixture.example.invalid', '/billing', 1];
    }

    private function assertRunMap(int $status, int $origin, string $description): void
    {
        $map = DB::table('run_maping')->sole();
        $this->assertSame($status, $map->status);
        $this->assertSame($origin, $map->from_type);
        $this->assertSame(1, $map->active_type);
        $this->assertSame(self::HOST_ID, $map->host_id);
        $this->assertSame([self::HOST_ID, self::CLIENT_IP], json_decode($map->active_type_param, true, 512, JSON_THROW_ON_ERROR));
        $this->assertStringContainsString($description, $map->description);
    }

    private function createProvisioningTables(): void
    {
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('uid');
            $table->unsignedInteger('productid');
            foreach (['orderid', 'regdate', 'dcimid', 'nextduedate', 'create_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['domainstatus', 'billingcycle', 'dedicatedip', 'domain', 'username', 'password', 'os', 'assignedips', 'stream_info'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            foreach (['server_group', 'welcome_email', 'zjmf_api_id', 'upstream_pid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'pay_type', 'name', 'api_type'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('email')->default('');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'last_execute_time', 'create_time'] as $field) {
                $table->integer($field);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $field) {
                $table->string($field);
            }
        });
        DB::table('host')->insert(['id' => self::HOST_ID, 'uid' => 7, 'productid' => 5]);
        DB::table('products')->insert(['id' => 5, 'api_type' => 'normal']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client']);
    }
}

class AutoCreateQueueRequest extends LegacyRequest
{
    public string $queue_rootUrl = '/billing';
    public ?string $queue_domain = null;
}

class AutoCreateHostProbe extends Host
{
    public array $calls = [];
    public bool $throws = false;
    public array $result = ['status' => 200];

    public function createFinal($id, $ip = '')
    {
        $this->calls[] = [$id, $ip, $this->is_admin, getDomain(), getRootUrl(), DB::table('laravel_jobs')->count()];
        if ($this->throws) {
            throw new RuntimeException('Synthetic provisioning exception');
        }

        return $this->result;
    }
}

abstract class UnresolvableQueueFixture
{
}

class LegacyHandleQueueFixture
{
    public bool $throws = true;
    public array $calls = [];

    public function handle(array $data): void
    {
        $this->calls[] = $data;
        if ($this->throws) {
            throw new RuntimeException('Synthetic handle failure');
        }
    }
}
