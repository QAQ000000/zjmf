<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\DcimCreationAllocation;
use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimCreationBindingTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'dcim_servers', 'host', 'host_config_options', 'products', 'product_config_options', 'plugin',
            'product_config_options_sub', 'product_config_links', 'product_config_groups', 'servers', 'server_groups', 'role', 'role_user', 'user', 'user_token', 'zjmf_pushhost',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        DB::statement('CREATE VIEW shd_product_config_links AS SELECT * FROM product_config_links');
        DB::statement('CREATE VIEW shd_product_config_groups AS SELECT * FROM product_config_groups');
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        (require database_path('migrations/2026_11_28_000007_track_dcim_creation_allocations.php'))->up();
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'owner@example.invalid', 'username' => 'Owner']);
    }

    public static function bmsDetails(): iterable
    {
        yield 'read rejected' => [['code' => 404, 'msg' => 'not ready']];
        yield 'float_ip is not an array' => [['code' => 200, 'data' => [
            'ip' => '192.0.2.70', 'name' => 'pending-bms', 'username' => 'bms-user', 'password' => 'fixture',
            'float_ip' => 'invalid IP list',
        ]]];
    }

    #[DataProvider('bmsDetails')]
    public function test_bms_records_its_id_before_details_and_retry_only_reads(array $firstDetail): void
    {
        $this->seedInstance('dcim', 'bms');
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source', \Mockery::type('array'))
            ->andReturn(['code' => 200, 'data' => 501, 'msg' => 'created']);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source/501', [], 'GET', 20)
            ->andReturnUsing(function () use ($firstDetail): array {
                $this->assertDatabaseHas('host', ['id' => 41, 'serverid' => 81, 'dcimid' => 501, 'domainstatus' => 'Pending']);

                return $firstDetail;
            });
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source/501', [], 'GET', 20)
            ->andReturn(['code' => '200', 'data' => [
                'ip' => '192.0.2.70', 'name' => 'ready-bms', 'username' => 'bms-user', 'password' => 'fixture',
                'float_ip' => [['ipaddress' => '192.0.2.71']],
            ]]);

        $host = new Host();
        $this->assertTrue($host->createFinal(41)['retryable']);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 501, 'domainstatus' => 'Pending', 'dedicatedip' => '']);
        $this->assertSame(200, $host->createFinal(41)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 41, 'serverid' => 81, 'dcimid' => 501, 'domainstatus' => 'Active',
            'dedicatedip' => '192.0.2.70', 'assignedips' => '192.0.2.71',
        ]);
    }

    public function test_rental_persists_an_accepted_id_with_bad_inline_details_and_only_reads_to_recover(): void
    {
        $this->seedInstance('dcim', 'rent');
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('post')->once()->ordered()->with('ipmiCreate', \Mockery::type('array'), 180)
            ->andReturn(['status' => 'success', 'data' => ['id' => 501, 'ips' => ['invalid', 'type']]]);
        $dcim->shouldReceive('post')->once()->ordered()->with('serverDetailed', ['id' => 501, 'hostid' => 41], 10)
            ->andReturn(['status' => 'error', 'msg' => 'not ready']);
        $dcim->shouldReceive('post')->once()->ordered()->with('serverDetailed', ['id' => 501, 'hostid' => 41], 10)
            ->andReturn(['status' => 'success', 'server' => [
                'zhuip' => '192.0.2.80', 'ips' => "192.0.2.80\r\n192.0.2.81",
                'osusername' => 'rent-user', 'ospassword' => 'fixture', 'limit_traffic' => 300, 'ippassword' => 'panel-fixture',
            ]]);

        $this->assertTrue($dcim->createAccount(41)['retryable']);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 501, 'domainstatus' => 'Pending']);
        $this->assertTrue($dcim->createAccount(41)['retryable']);
        $this->assertSame(200, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 41, 'dcimid' => 501, 'domainstatus' => 'Active', 'username' => 'rent-user',
            'dedicatedip' => '192.0.2.80', 'assignedips' => '192.0.2.81',
        ]);
        $this->assertDatabaseHas('customfieldsvalues', ['relid' => 41, 'value' => 'panel-fixture']);
    }

    public static function rentalPayloadOptions(): iterable
    {
        yield 'asymmetric bandwidth and multiple IP groups' => ['11,22', '3_2,4_5', '11', '22', [2 => '3', 5 => '4']];
        yield 'no change' => ['NO_CHANGE', 'NO_CHANGE', 'NO_CHANGE', 'NO_CHANGE', 'NO_CHANGE'];
    }

    #[DataProvider('rentalPayloadOptions')]
    public function test_rental_creation_sends_the_existing_provisioning_payload(
        string $bandwidth,
        string $ips,
        string $inbound,
        string $outbound,
        array|string $ipPayload,
    ): void {
        $this->seedInstance('dcim', 'rent');
        $this->replaceOption('bw', $bandwidth);
        $this->replaceOption('ip_num', $ips);
        DB::table('configuration')->insert(['setting' => 'system_token', 'value' => 'fixture-system-token']);
        DB::table('dcim_servers')->where('serverid', 81)->update(['auth' => '{"enable_ip_custom":"on"}', 'ip_customid' => 9]);

        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('post')->once()->withArgs(function (string $action, array $data, int $timeout) use ($inbound, $outbound, $ipPayload): bool {
            $this->assertEquals([
                'hostid' => 41, 'server_group' => '3', 'os' => '19', 'user_id' => '7', 'remote_user_id' => 7,
                'token' => 'fixture-system-token', 'ip_customid' => 9, 'ip_num' => $ipPayload,
                'in_bw' => $inbound, 'out_bw' => $outbound, 'limit_traffic' => '300',
            ], $data);

            return $action === 'ipmiCreate' && $timeout === 180;
        })->andReturn(['status' => 'success', 'data' => [
            'id' => 501, 'zhuip' => '', 'ips' => '', 'username' => 'rent-user', 'password' => 'fixture',
            'limit_traffic' => 307200, 'decimal' => 1024,
        ]]);

        $this->assertSame(200, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 501, 'dedicatedip' => '', 'assignedips' => '', 'bwlimit' => 300]);
    }

    public function test_bms_creation_keeps_defaults_and_optional_payload_fields(): void
    {
        $this->seedInstance('dcim', 'bms');
        $this->replaceOption('system_disk_size', '0');
        $this->replaceOption('data_disk_size', '23');
        $this->replaceOption('ceph_id', '9');

        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source', [
            'name' => 'test-instance', 'type' => 2, 'size' => 50, 'name3' => 'owner@example.invalid',
            'group_id' => 3, 'lc_id' => 1, 'os_id' => 19, 'password' => 'synthetic-instance-credential',
            'ip_num' => 2, 'ip_group_id' => '2', 'data_size' => 23, 'ceph_id' => 9, 'backup_num' => 2, 'snap_num' => 2,
        ])->andReturn(['code' => 200, 'data' => 501]);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source/501', [], 'GET', 20)
            ->andReturn(['code' => 200, 'data' => ['name' => 'ready', 'username' => 'root', 'password' => 'fixture', 'float_ip' => []]]);

        $this->assertSame(200, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 501, 'dedicatedip' => '', 'assignedips' => '']);
    }

    public function test_bms_allocation_arriving_after_admin_server_change_does_not_touch_the_new_binding(): void
    {
        $this->seedInstance('dcim', 'bms');
        DB::table('user')->insert(['id' => 1, 'user_login' => 'e2-admin', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('bmsCurl')->once()->with('/bms/source', \Mockery::type('array'))
            ->andReturnUsing(function (): array {
                $this->asAdmin()->postJson('/admin/clients_services/info', $this->serverChangePayload())
                    ->assertOk()->assertJsonPath('status', 200);

                return ['code' => 200, 'data' => 501];
            });

        $this->assertSame(409, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('host', ['id' => 41, 'serverid' => 82, 'dcimid' => 0, 'domainstatus' => 'Pending']);
        $this->assertDatabaseHas('dcim_creation_allocations', ['host_id' => 41, 'server_id' => 81, 'remote_id' => 501]);
        $this->assertSame(409, $dcim->createAccount(41)['status']);
    }

    public function test_cloud_detail_from_old_server_preserves_allocation_without_activating_new_endpoint(): void
    {
        $this->seedInstance('dcimcloud', '');
        DB::table('user')->insert(['id' => 1, 'user_login' => 'e2-admin', 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $cloud = $this->partialMock(DcimCloud::class);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/user', \Mockery::type('array'))->andReturn(['status' => 'success']);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/user/check', \Mockery::type('array'))->andReturn(['data' => ['id' => 91]]);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/clouds', \Mockery::type('array'))
            ->andReturn(['status' => 'success', 'data' => ['id' => 501]]);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/clouds/501', [], 20, 'GET')
            ->andReturnUsing(function (): array {
                $this->assertDatabaseHas('host', ['id' => 41, 'serverid' => 81, 'dcimid' => 501, 'domainstatus' => 'Pending']);
                $this->asAdmin()->postJson('/admin/clients_services/info', array_replace($this->serverChangePayload(), [
                    'dcimid' => 501, 'username' => 'old-preferred-name', 'dedicatedip' => '192.0.2.80',
                ]))->assertOk()->assertJsonPath('status', 200);

                return ['status' => 'success', 'data' => [
                    'hostname' => 'old-cloud', 'osuser' => 'old-user', 'rootpassword' => 'old-credential',
                    'mainip' => '192.0.2.70', 'ip' => [], 'ipv6' => [],
                ]];
            });

        $this->assertSame(409, $cloud->createAccount(41)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 41, 'serverid' => 82, 'dcimid' => 0, 'domainstatus' => 'Pending', 'username' => '', 'dedicatedip' => '',
        ]);
        $this->assertDatabaseHas('dcim_creation_allocations', ['host_id' => 41, 'server_id' => 81, 'remote_id' => 501]);
        $this->assertSame(409, $cloud->createAccount(41)['status']);
    }

    public function test_receipt_survives_a_failed_host_write_and_can_be_attached_on_retry(): void
    {
        $this->seedInstance('dcim', 'bms');
        DB::unprepared("CREATE TRIGGER fail_dcim_attachment BEFORE UPDATE OF dcimid ON host
            WHEN NEW.dcimid = 501 BEGIN SELECT RAISE(ABORT, 'fixture attach failure'); END");
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source', \Mockery::type('array'))
            ->andReturn(['code' => 200, 'data' => 501]);
        $dcim->shouldReceive('bmsCurl')->once()->ordered()->with('/bms/source/501', [], 'GET', 20)
            ->andReturn(['code' => 200, 'data' => [
                'ip' => '192.0.2.70', 'name' => 'ready-bms', 'username' => 'bms-user', 'password' => 'fixture',
            ]]);

        $this->assertSame(409, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('dcim_creation_allocations', ['host_id' => 41, 'server_id' => 81, 'remote_id' => 501]);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 0, 'domainstatus' => 'Pending']);

        DB::unprepared('DROP TRIGGER fail_dcim_attachment');
        $this->assertSame(200, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 501, 'domainstatus' => 'Active']);
        $this->assertDatabaseMissing('dcim_creation_allocations', ['host_id' => 41]);
    }

    public static function unknownBmsOutcomes(): iterable
    {
        yield 'missing allocation ID' => [['code' => 200, 'data' => ['unexpected' => 501]]];
        yield 'timeout disguised as status 400' => [['code' => 400, 'status' => 400, 'msg' => 'CURL ERROR:Operation timed out']];
    }

    #[DataProvider('unknownBmsOutcomes')]
    public function test_ambiguous_creation_acknowledgement_keeps_the_attempt_for_review(array $response): void
    {
        $this->seedInstance('dcim', 'bms');
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldReceive('bmsCurl')->once()->with('/bms/source', \Mockery::type('array'))
            ->andReturn($response);

        $this->assertSame(409, $dcim->createAccount(41)['status']);
        $this->assertSame(409, $dcim->createAccount(41)['status']);
        $this->assertDatabaseHas('dcim_creation_allocations', ['host_id' => 41, 'server_id' => 81, 'remote_id' => 0]);
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 0, 'domainstatus' => 'Pending']);
    }

    public function test_assign_checks_a_physical_instance_after_catalogue_rebind(): void
    {
        $this->seedInstance('dcim', 'rent');
        DB::table('products')->insert(['id' => 21, 'api_type' => 'zjmf_api', 'type' => 'other', 'zjmf_api_id' => 93]);
        DB::table('host')->insert([
            'id' => 42, 'uid' => 7, 'productid' => 21, 'serverid' => 81, 'dcimid' => 501, 'domain' => 'already-allocated',
            'binding_api_type' => 'normal', 'binding_product_type' => 'dcim', 'binding_config_option1' => 'rent',
        ]);
        $dcim = $this->partialMock(Dcim::class);
        $dcim->shouldNotReceive('post');

        $result = $dcim->assignServer(41, 501);
        $this->assertSame(400, $result['status']);
        $this->assertStringContainsString('already-allocated', $result['msg']);
        $this->assertDatabaseHas('host', ['id' => 41, 'serverid' => 81, 'dcimid' => 0]);
    }

    public function test_unique_conflict_during_reservation_returns_false(): void
    {
        $this->seedInstance('dcim', 'bms');
        $allocation = new DcimCreationAllocation(41, HostUpstreamBinding::forHost(41));
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fixture_allocation_conflict BEFORE INSERT ON dcim_creation_allocations
            BEGIN
                SELECT RAISE(ABORT, 'UNIQUE constraint failed: dcim_creation_allocations.host_id');
            END
            SQL);

        $this->assertFalse($allocation->reserve());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('host', ['id' => 41, 'dcimid' => 0, 'domainstatus' => 'Pending']);
    }

    private function seedInstance(string $type, string $variant): void
    {
        DB::table('products')->insert([
            'id' => 20, 'type' => $type, 'api_type' => 'normal', 'config_option1' => $variant,
            'server_group' => 3, 'pay_type' => '{}', 'name' => 'Fixture product',
        ]);
        foreach ([81, 82] as $id) {
            DB::table('servers')->insert([
                'id' => $id, 'server_type' => $type, 'hostname' => $type.$id.'.example.invalid',
                'password' => aesPasswordEncode('synthetic-endpoint-credential'),
            ]);
            DB::table('dcim_servers')->insert(['serverid' => $id, 'auth' => '{}']);
        }
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 20, 'serverid' => 81, 'domainstatus' => 'Pending',
            'domain' => 'test-instance', 'password' => cmf_encrypt('synthetic-instance-credential'),
            'billingcycle' => 'monthly', 'dedicatedip' => '', 'regdate' => 1700000000, 'create_time' => 1700000000, 'stream_info' => '{}',
        ]);
        $options = [
            'server_group' => '3', 'os' => '19', 'ip_group' => '2', 'ip_num' => '2', 'bw' => '100', 'bwt' => '300',
            'system_disk_size' => '50', 'group_id' => '3', 'data_disk_size' => '0', 'ceph_id' => '0',
            'area' => '1', 'node' => '1', 'cpu' => '2', 'memory' => '2048', 'node_group' => '3', 'node_priority' => '0',
            'network_type' => 'normal', 'flow_limit' => '300', 'traffic_bill_type' => 'month', 'type' => 'kvm',
        ];
        DB::table('product_config_groups')->insert(['id' => 31, 'name' => 'Fixture options']);
        DB::table('product_config_links')->insert(['gid' => 31, 'pid' => 20]);
        foreach ($options as $key => $value) {
            $configId = DB::table('product_config_options')->insertGetId(['gid' => 31, 'option_name' => $key, 'option_type' => 1]);
            $subId = DB::table('product_config_options_sub')->insertGetId(['config_id' => $configId, 'option_name' => $value]);
            DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $configId, 'optionid' => $subId]);
        }
    }

    private function asAdmin(): self
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }

    private function replaceOption(string $name, string $value): void
    {
        $optionId = DB::table('product_config_options')->where('option_name', $name)->value('id');
        DB::table('product_config_options_sub')->where('config_id', $optionId)->update(['option_name' => $value]);
    }

    private function serverChangePayload(): array
    {
        return [
            'hostid' => 41, 'productid' => 20, 'serverid' => 82, 'dcimid' => 0, 'domainstatus' => 'Pending',
            'regdate' => 1700000000, 'firstpaymentamount' => 0, 'amount' => 0, 'nextduedate' => 1800000000,
            'billingcycle' => 'monthly', 'payment' => 'fixture', 'domain' => 'test-instance', 'password' => '',
            'auto_terminate_end_cycle' => 'false', 'termination_date' => 0, 'customfield' => [],
            'configoption' => DB::table('host_config_options')->where('relid', 41)->pluck('optionid', 'configid')->all(),
        ];
    }
}
