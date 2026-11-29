<?php

namespace Tests\Feature;

use App\Models\Host as HostModel;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Provision;
use App\Services\PluginManager;
use app\admin\command\Cron;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpstreamProvisioningStateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-upstream-user']);
        DB::table('products')->insert(['id' => 3, 'name' => 'Synthetic product', 'type' => 'dcim', 'config_option1' => 'rent']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic owner']);
        DB::table('host')->insert([
            'id' => 42, 'productid' => 3, 'uid' => 7, 'serverid' => 6, 'dcimid' => 92,
            'domainstatus' => 'Pending', 'domain' => 'previous.example.test',
            'stream_info' => json_encode(['token' => 'synthetic-callback-token'], JSON_THROW_ON_ERROR),
        ]);

        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
        $notifications = Mockery::mock(ClientNotifications::class);
        $notifications->shouldReceive('smsRecipient')->andReturn(false);
        $this->app->instance(ClientNotifications::class, $notifications);
    }

    public function test_valid_create_activates_once_and_duplicates_keep_current_data(): void
    {
        $this->postJson('/api/host/sync', $this->creationNotice('new.example.test'))->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/api/host/sync', $this->creationNotice('stale.example.test'))->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active', 'domain' => 'new.example.test']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 42, 'status' => 1]);
        $this->assertDatabaseCount('run_maping', 1);
    }

    public function test_create_rechecks_pending_state_at_the_write_boundary(): void
    {
        $switched = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$switched): void {
            if (!$switched && str_starts_with($sql, 'update "host"') && str_contains($sql, '"stream_info"')) {
                $switched = true;
                DB::table('host')->where('id', 42)->update(['domainstatus' => 'Suspended']);
            }
        });

        $this->postJson('/api/host/sync', $this->creationNotice('stale.example.test'))->assertOk()->assertJsonPath('status', 200);

        $this->assertTrue($switched);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Suspended', 'domain' => 'previous.example.test']);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public function test_cron_updates_the_retry_record_by_its_own_id_and_attempt_number(): void
    {
        foreach ([[9, 42, 2], [42, 9, 3], [18, 42, 5]] as [$id, $host, $attempts]) {
            DB::table('zjmf_pushhost')->insert([
                'id' => $id, 'host_id' => $host, 'num' => $attempts,
                'url' => 'https://callback.example.invalid/'.$id, 'post_data' => '{"id":'.$host.'}',
            ]);
        }
        $http = Mockery::mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->with('https://callback.example.invalid/9', ['id' => 42], 30, 'POST', [])->once()
            ->andReturn(['status' => 200]);
        $http->shouldReceive('request')->with('https://callback.example.invalid/42', ['id' => 9], 30, 'POST', [])->once()
            ->andReturn(null);
        $this->app->instance(LegacyHttpClient::class, $http);

        (new Cron())->hostInfo();

        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 9, 'num' => 3, 'status' => 1]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 42, 'num' => 4, 'status' => 0]);
        $this->assertDatabaseHas('zjmf_pushhost', ['id' => 18, 'num' => 5, 'status' => 0]);
    }

    #[DataProvider('unsuspendReplies')]
    public function test_cloud_unsuspend_requires_a_recognized_recovery_state(array $data, int $expected): void
    {
        DB::table('products')->where('id', 3)->update(['type' => 'dcimcloud']);
        $cloud = Mockery::mock(DcimCloud::class)->makePartial();
        $cloud->shouldReceive('setUrl')->with(6)->once();
        $cloud->shouldReceive('curl')->with('/clouds/92/unsuspend')->once()->andReturn(['status' => 'error']);
        $cloud->shouldReceive('curl')->with('/clouds/92', [], 20, 'GET')->once()->andReturn(['status' => 'success', 'data' => $data]);

        $this->assertSame($expected, $cloud->unsuspend(42)['status']);
    }

    public static function unsuspendReplies(): array
    {
        return [
            'missing' => [[], 400],
            'unknown' => [['status' => 'unknown'], 400],
            'suspend-task' => [['status' => 'task', 'task' => 'suspend'], 400],
            'on' => [['status' => 'on'], 200],
            'accepted-unsuspend-task' => [['status' => 'task', 'task' => 'unsuspend'], 200],
        ];
    }

    public function test_physical_sync_preserves_suspended_state_and_handles_missing_optional_details(): void
    {
        DB::table('host')->where('id', 42)->update(['domainstatus' => 'Suspended']);
        $hostModel = Mockery::mock(HostModel::class);
        $hostModel->shouldReceive('getProvisionParams')->with(42)->once()->andReturn(['configoptions' => ['bwt' => 4]]);
        $this->app->instance(HostModel::class, $hostModel);
        $dcim = Mockery::mock(Dcim::class)->makePartial();
        $dcim->shouldReceive('setUrl')->with(6)->once();
        $dcim->shouldReceive('post')->with('ipmiSync', Mockery::on(static fn ($data) => $data['domainstatus'] === 'Suspended'))->once()
            ->andReturn(['status' => 'success', 'password' => 'synthetic', 'zhuip' => '192.0.2.5', 'wltag' => 'updated.example.test']);

        $this->assertSame(200, $dcim->sync(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Suspended', 'dedicatedip' => '192.0.2.5', 'domain' => 'updated.example.test']);
    }

    public function test_physical_reinstall_supplies_confirmation_defaults_and_returns_the_challenge(): void
    {
        DB::table('product_config_links')->insert(['pid' => 3, 'gid' => 4]);
        DB::table('product_config_options')->insert(['id' => 18, 'gid' => 4, 'option_type' => 5]);
        DB::table('product_config_options_sub')->insert(['id' => 19, 'config_id' => 18, 'option_name' => 'ubuntu|Ubuntu']);
        $dcim = Mockery::mock(Dcim::class)->makePartial();
        $dcim->is_admin = true;
        $dcim->shouldReceive('setUrl')->with(6)->once();
        $dcim->shouldReceive('post')->with('reinstallSystem', Mockery::on(static fn ($data) =>
            $data['check_disk_size'] === 0 && $data['disk'] === 0 && $data['part_type'] === 0 && $data['mos'] === 'ubuntu'))->once()
            ->andReturn(['status' => 'confirm', 'msg' => 'Confirm the disk change']);

        $result = $dcim->reinstall(42, ['rootpass' => 'SyntheticPassword1!', 'mos' => 19]);

        $this->assertSame(['status' => 400, 'msg' => 'Confirm the disk change', 'confirm' => true], $result);
        $this->assertDatabaseHas('host', ['id' => 42, 'os' => '']);
    }

    public function test_provision_ticket_methods_ignore_unimplemented_module_callbacks(): void
    {
        $provision = new class extends Provision
        {
            public function getParams($hostid = 0)
            {
                return ['module_type' => 'synthetic_module_without_ticket_callbacks'];
            }

            public function checkAndRequire($module = '')
            {
                return true;
            }
        };

        $this->assertNull($provision->createTicket(42, []));
        $this->assertNull($provision->replyTicket(42, []));
    }

    private function creationNotice(string $domain): array
    {
        return ['id' => '42', 'host_id' => 92, 'type' => 'create', 'domainstatus' => 'Active', 'domain' => $domain]
            + createSign(['id' => '42'], 'synthetic-callback-token');
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'productid', 'serverid', 'port', 'dcimid', 'regdate', 'nextduedate', 'create_time', 'dcim_os', 'dcim_area',
                'bwlimit', 'bwusage', 'lastupdate', 'show_last_act_message'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['stream_info', 'domainstatus', 'domain', 'username', 'password', 'os', 'os_url', 'suspendreason',
                'assignedips', 'dedicatedip', 'reinstall_info'] as $name) {
                $table->string($name)->default('');
            }
            $table->string('billingcycle')->default('monthly');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            foreach (['api_type', 'type', 'pay_type', 'name', 'host', 'config_option1', 'upstream_price_type', 'upstream_price_value'] as $name) {
                $table->string($name)->default('');
            }
            $table->string('password')->default('{"show":0}');
            foreach (['welcome_email', 'server_group', 'zjmf_api_id'] as $name) {
                $table->integer($name)->default(0);
            }
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('email')->default('');
        });
        foreach (['servers', 'server_groups'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('name')->default('');
            });
        }
        Schema::create('dcim_servers', function (Blueprint $table): void {
            $table->integer('serverid');
            $table->string('auth')->default('');
            $table->integer('reinstall_times')->default(0);
            $table->string('os')->default('');
        });
        Schema::create('zjmf_pushhost', function (Blueprint $table): void {
            $table->id();
            $table->integer('host_id');
            $table->integer('num');
            $table->integer('time')->default(0);
            $table->integer('status')->default(0);
            $table->string('post_data');
            $table->string('url');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'last_execute_time', 'create_time'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $name) {
                $table->string($name)->default('');
            }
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
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('gid');
            $table->integer('option_type');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->id();
            $table->integer('config_id');
            $table->string('option_name');
        });
    }
}
