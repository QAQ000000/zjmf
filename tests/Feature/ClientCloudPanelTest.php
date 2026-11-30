<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientCloudPanelTest extends TestCase
{
    use ProductEditDatabase;

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin', 'products', 'host', 'servers',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'customfields', 'customfieldsvalues', 'activity_log', 'zjmf_finance_api']);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'cloud-panel-fixture']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1]);
        DB::table('products')->insert(['id' => 21, 'type' => 'dcimcloud', 'api_type' => 'normal']);
        DB::table('servers')->insert(['id' => 6, 'server_type' => 'dcimcloud', 'hostname' => 'provider.example.invalid', 'password' => aesPasswordEncode('fixture')]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 21, 'serverid' => 6, 'dcimid' => 91, 'domainstatus' => 'Active']);
        foreach (['snap_num', 'backup_num', 'nat_acl_limit', 'nat_web_limit'] as $index => $name) {
            DB::table('product_config_options')->insert(['id' => $index + 1, 'option_name' => $name, 'option_type' => 4]);
            DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $index + 1, 'qty' => 3]);
        }
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([])->byDefault();
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
        $this->provider();
    }

    public function test_all_five_panels_are_native_json_with_one_cloud_detail_read_and_no_credentials(): void
    {
        foreach (['snapshot', 'security_groups', 'setting', 'nat_acl', 'nat_web'] as $section) {
            $this->calls = [];
            $response = $this->getJson('/v1/client/hosts/41/cloud/'.$section.'?uid=8&id=99')->assertOk()->assertJsonPath('status', 200);
            $response->assertJsonCount(5, 'data.sections')->assertDontSee('PRIVATE PROVIDER SECRET')->assertDontSee('private_node');
            $this->assertCount(1, array_filter($this->calls, static fn ($call) => $call[0] === '/clouds/91'));
        }
        $this->getJson('/v1/client/hosts/41/cloud/snapshot')->assertJsonPath('data.list.0.id', 71)
            ->assertJsonMissingPath('data.list.0.real_file')->assertJsonMissingPath('data.list.0.user_id');
        $this->getJson('/v1/client/hosts/41/cloud/setting')->assertJsonPath('data.iso', 101)->assertJsonPath('data.iso2.0.id', 101);
    }

    public function test_snapshot_disk_and_record_ids_are_validated_and_only_safe_fields_reach_the_mature_action(): void
    {
        $this->postJson('/v1/client/hosts/41/cloud/actions/createSnap', ['id' => 999, 'name' => 'Foreign'])->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/deleteSnap', ['id' => 72])->assertOk()->assertJsonPath('status', 400);
        $this->assertCount(0, array_filter($this->calls, static fn ($call) => $call[2] !== 'GET'));
        $this->postJson('/v1/client/hosts/41/cloud/actions/createSnap', ['id' => 61, 'name' => 'New snapshot', 'uid' => 8, 'func' => 'remoteInfo', 'serverid' => 99])
            ->assertOk()->assertJsonPath('status', 200);
        $write = array_values(array_filter($this->calls, static fn ($call) => $call[2] !== 'GET'));
        $this->assertSame([['/disks/61/snapshots', ['type' => 'snap', 'name' => 'New snapshot'], 'POST']], $write);
    }

    public function test_security_group_and_rule_ids_must_belong_to_this_cloud_account(): void
    {
        $this->getJson('/v1/client/hosts/41/cloud/security-groups/999/rules')->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/linkSecurityGroup', ['id' => 999])->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/delSecurityRule', ['id' => 999, 'group' => 81])->assertForbidden();
        $this->getJson('/v1/client/hosts/41/cloud/security-groups/81/rules')->assertOk()
            ->assertJsonPath('data.list.0.id', 82)->assertJsonMissingPath('data.list.0.user_id');
        $this->postJson('/v1/client/hosts/41/cloud/actions/delSecurityRule', ['id' => 82, 'group' => 81])->assertOk()->assertJsonPath('status', 200);
        $writes = array_values(array_filter($this->calls, static fn ($call) => $call[2] !== 'GET'));
        $this->assertSame([['/security_group_rules/82', [], 'DELETE']], $writes);
    }

    public function test_iso_and_nat_records_are_owned_and_provider_failures_do_not_claim_success(): void
    {
        $this->postJson('/v1/client/hosts/41/cloud/actions/mountIso', ['id' => 999])->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/delNatAcl', ['id' => 999])->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/delNatWeb', ['id' => 999])->assertForbidden();
        $this->postJson('/v1/client/hosts/41/cloud/actions/mountIso', ['id' => 101])->assertOk()->assertJsonPath('status', 200);
        $this->provider(static fn () => ['status' => 'error', 'msg' => 'PRIVATE PROVIDER SECRET']);
        $this->getJson('/v1/client/hosts/41/cloud/nat_web')->assertOk()->assertJsonPath('status', 400)->assertDontSee('PRIVATE PROVIDER SECRET');
    }

    public function test_contact_read_write_boundaries_and_unknown_functions_make_no_provider_mutations(): void
    {
        DB::table('contacts')->insert(['id' => 14, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 14]));
        $this->getJson('/v1/client/hosts/41/cloud/security_groups')->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/v1/client/hosts/41/cloud/actions/exitRescue')->assertOk()->assertJsonPath('status', 403);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
        $this->postJson('/v1/client/hosts/41/cloud/actions/remoteInfo')->assertNotFound();
        $this->getJson('/v1/client/hosts/99/cloud/snapshot?id=41')->assertNotFound();
        $this->assertCount(0, array_filter($this->calls, static fn ($call) => $call[2] !== 'GET'));
    }

    public function test_every_published_write_action_runs_the_existing_fixed_provider_operation(): void
    {
        $actions = [
            ['createBackup', ['id' => 61, 'name' => 'Backup'], '/disks/61/snapshots', 'POST'],
            ['deleteSnap', ['id' => 71], '/snapshots/71', 'DELETE'],
            ['restoreSnap', ['id' => 71], '/snapshots/71/restore?hostid=91', 'POST'],
            ['deleteBackup', ['id' => 72], '/snapshots/72', 'DELETE'],
            ['restoreBackup', ['id' => 72], '/snapshots/72/restore?hostid=91', 'POST'],
            ['unmountIso', ['id' => 101], '/clouds/91/iso', 'DELETE'],
            ['setBootOrder', ['id' => 'cdn'], '/clouds/91', 'PUT'],
            ['createSecurityGroup', ['name' => 'Firewall'], '/security_groups', 'POST'],
            ['delSecurityGroup', ['id' => 81], '/security_groups/81', 'DELETE'],
            ['linkSecurityGroup', ['id' => 81], '/security_groups/81/links', 'POST'],
            ['createSecurityRule', ['id' => 81, 'protocol' => 'tcp', 'direction' => 'in', 'action' => 'accept'], '/security_groups/81/rules', 'POST'],
            ['addNatAcl', ['name' => 'SSH', 'int_port' => 22, 'protocol' => 1], '/clouds/91/nat_acl', 'POST'],
            ['delNatAcl', ['id' => 111], '/nat_acl/111?hostid=91', 'DELETE'],
            ['addNatWeb', ['domain' => 'app.example.test', 'int_port' => 8080, 'ext_port' => 80], '/clouds/91/nat_web', 'POST'],
            ['delNatWeb', ['id' => 121], '/nat_web/121?hostid=91', 'DELETE'],
            ['exitRescue', [], '/clouds/91/rescue', 'DELETE'],
        ];
        foreach ($actions as [$action, $body, $path, $method]) {
            $this->calls = [];
            $this->postJson('/v1/client/hosts/41/cloud/actions/'.$action, $body)->assertOk()->assertJsonPath('status', 200);
            $writes = array_values(array_filter($this->calls, static fn ($call) => $call[2] !== 'GET'));
            $this->assertCount(1, $writes, $action);
            $this->assertSame([$path, $method], [$writes[0][0], $writes[0][2]], $action);
        }
        $this->provider(fn ($path, $data, $method) => $method === 'GET' ? $this->response($path) : ['status' => 'error', 'msg' => 'PRIVATE PROVIDER SECRET']);
        $this->postJson('/v1/client/hosts/41/cloud/actions/setBootOrder', ['id' => 'cdn'])
            ->assertOk()->assertJsonPath('status', 400)->assertDontSee('PRIVATE PROVIDER SECRET');
    }

    public function test_transfer_during_provider_read_returns_no_panel_data_or_subsequent_mutation(): void
    {
        $this->provider(function ($path) {
            DB::table('host')->where('id', 41)->update(['uid' => 8]);

            return $this->response($path);
        });
        $this->postJson('/v1/client/hosts/41/cloud/actions/deleteSnap', ['id' => 71])->assertNotFound()->assertJsonMissingPath('data');
        $this->assertCount(1, $this->calls);
        $this->assertSame('GET', $this->calls[0][2]);
    }

    public function test_upstream_json_uses_the_immutable_binding_and_revalidates_after_the_response(): void
    {
        DB::table('host')->where('id', 41)->update(HostUpstreamBinding::snapshot(['api_type' => 'zjmf_api', 'type' => 'dcimcloud', 'zjmf_api_id' => 5]) + ['dcimid' => 501]);
        DB::table('products')->where('id', 21)->update(['api_type' => 'normal', 'type' => 'other', 'zjmf_api_id' => 99]);
        DB::table('zjmf_finance_api')->insert(['id' => 5, 'hostname' => 'https://cloud-provider.example.invalid', 'username' => 'fixture', 'password' => aesPasswordEncode('fixture')]);
        Cache::put('zjmf_finance_jwt_5', 'fixture-provider-token', 600);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->withArgs(static fn ($url, $body, $timeout, $method) => str_contains($url, 'cloud-provider.example.invalid') && str_ends_with($url, '/v1/client/hosts/501/cloud/nat_web') && $method === 'GET')
            ->andReturnUsing(function () {
                DB::table('host')->where('id', 41)->update(['uid' => 8]);

                return ['status' => 200, 'data' => ['list' => [['id' => 111, 'domain' => 'private.example.test']], 'sections' => ['nat_web'], 'actions' => ['addNatWeb']]];
            });
        $this->getJson('/v1/client/hosts/41/cloud/nat_web')->assertNotFound()->assertDontSee('private.example.test');
    }

    public function test_the_legacy_snapshot_v10_envelope_and_page_size_remain_unchanged(): void
    {
        $data = app(DcimCloud::class)->moduleClientAreaDetail(41, 'snapshot', '', true);
        $this->assertSame(['status', 'msg', 'data'], array_keys($data));
        $this->assertSame(['list', 'disk', 'support_snap', 'support_backup', 'host_type', 'backup_num', 'snap_num'], array_keys($data['data']));
        $request = array_values(array_filter($this->calls, static fn ($call) => $call[0] === '/clouds/91/snapshots'))[0];
        $this->assertSame(['per_page' => 100], $request[1]);
        $this->assertSame('', app(DcimCloud::class)->moduleClientAreaDetail(41, 'snapshot'));
    }

    private function provider(?\Closure $custom = null): void
    {
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->andReturnUsing(function ($path, $data = [], $timeout = 30, $method = 'POST') use ($custom) {
            $this->calls[] = [$path, $data, $method];

            return $custom ? $custom($path, $data, $method) : ($method === 'GET' ? $this->response($path) : ['status' => 'success']);
        });
    }

    private function response(string $path): array
    {
        $data = match ($path) {
            '/clouds/91' => ['type' => 'host', 'user_id' => 901, 'node_id' => 'private_node', 'password' => 'PRIVATE PROVIDER SECRET',
                'disk' => [['id' => 61, 'name' => 'System', 'size' => 40, 'password' => 'PRIVATE PROVIDER SECRET']], 'iso' => 101, 'bootorder' => 'cdn', 'security' => 81],
            '/clouds/91/snapshots' => ['data' => [['id' => 71, 'name' => 'Snapshot', 'type' => 'snap', 'user_id' => 901, 'real_file' => 'PRIVATE PROVIDER SECRET'], ['id' => 72, 'name' => 'Backup', 'type' => 'backup']]],
            '/security_groups' => ['data' => [['id' => 81, 'name' => 'Default', 'description' => '', 'user_id' => 901]]],
            '/security_group_rule_protocols' => [['name' => 'TCP', 'value' => 'tcp', 'port' => '']],
            '/security_groups/81/rules' => ['data' => [['id' => 82, 'protocol' => 'tcp', 'port' => '22', 'lock' => 0, 'user_id' => 901]]],
            '/node_isos' => [['info' => [['id' => 101, 'name' => 'Debian ISO']]]],
            '/clouds/91/nat_acl' => ['data' => [['id' => 111, 'name' => 'SSH', 'int_port' => 22, 'ext_port' => 2200, 'protocol' => 1]], 'nat_host_ip' => '192.0.2.1'],
            '/clouds/91/nat_web' => ['data' => [['id' => 121, 'domain' => 'app.example.test', 'int_port' => 8080, 'ext_port' => 80]], 'nat_host_ip' => '192.0.2.1'],
            default => throw new \RuntimeException('Unexpected fixture path: '.$path),
        };

        return ['status' => 'success', 'data' => $data];
    }
}
