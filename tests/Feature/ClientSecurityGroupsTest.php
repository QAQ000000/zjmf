<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientSecurityGroupsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['user', 'configuration', 'clients', 'contacts', 'products', 'host', 'zjmf_finance_api']);
        (require database_path('migrations/2026_12_26_000001_create_client_security_groups.php'))->up();
        DB::table('host')->insert(['id' => 12, 'uid' => 9, 'productid' => 21, 'domainstatus' => 'Active', 'dcimid' => 82]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'module-panel-test']);
        DB::table('clients')->insert([['id' => 7, 'status' => 1], ['id' => 9, 'status' => 1]]);
        DB::table('products')->insert(['id' => 21, 'api_type' => 'zjmf_api', 'type' => 'dcimcloud', 'zjmf_api_id' => 1]);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active', 'dcimid' => 81]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-session', 60);
    }

    private function token(int $uid, int $contact = 0): string
    {
        $key = str_repeat('client-panel-test', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => $contact, 'username' => 'fixture'],
            'nbf' => time() - 1, 'ip' => '127.0.0.1'], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return $token;
    }

    private const BASE = '/hosts/11/security-groups';

    private const RULE = ['direction' => 'in', 'protocol' => 'tcp', 'port' => '443', 'ip' => '192.0.2.0/24'];

    private const GROUP = ['name' => 'web', 'rules' => [self::RULE]];

    private function auth(int $uid = 7, int $contact = 0): array
    {
        return ['Authorization' => 'Bearer '.$this->token($uid, $contact)];
    }

    private function panel(): array
    {
        return $this->getJson(self::BASE, $this->auth())->assertOk()->assertJsonPath('status', 200)->json('data');
    }

    private function create(): array
    {
        $id = $this->postJson(self::BASE.'/create', self::GROUP, $this->auth())->assertOk()->assertJsonPath('status', 200)->json('data.id');

        return ['group_id' => $id, 'revision' => 1, 'context' => $this->panel()['context']];
    }

    private function send(string $action, array $payload, int $status): void
    {
        $this->postJson(self::BASE.'/'.$action, $payload, $this->auth())->assertOk()->assertJsonPath('status', $status)->assertDontSee('private-detail');
    }

    public function test_library_is_private_and_legacy_panel_actions_do_not_reach_supplier(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $group = $this->create();
        $other = '/hosts/12/security-groups';
        $this->getJson(self::BASE.'?uid=7', $this->auth(9))->assertJsonPath('status', 400);
        $this->getJson($other, $this->auth(9))->assertJsonPath('data.groups', []);
        foreach (['save', 'delete', 'apply', 'unlink'] as $action) {
            $this->postJson($other.'/'.$action, $group + self::GROUP + ['uid' => 7], $this->auth(9))->assertJsonPath('status', 400);
        }
        $this->postJson($other.'/create', self::GROUP + ['uid' => 7], $this->auth(9))->assertJsonPath('status', 200);
        $this->assertCount(1, $this->panel()['groups']);
        $this->get('/provision/custom/content?id=11&key=security_groups&jwt='.$this->token(7))->assertContent('');
        $this->get('/openapi/hosts/11/module/custom?key=security_groups', $this->auth())->assertContent('illegal parameter');
        $this->postJson('/zjmf_api/provision/custom/content', ['id' => 11, 'key' => 'security_group'], $this->auth())->assertJsonPath('status', 400);
        foreach (['createSecurityGroup', 'showSecurityRules', 'delSecurityRule', 'linkSecurityGroup'] as $func) {
            $this->postJson('/provision/custom/11', compact('func'), $this->auth())->assertJsonPath('status', 406);
            $this->postJson('/provision/button', compact('func') + ['id' => 11], $this->auth())->assertJsonPath('status', 406);
        }
    }

    public function test_read_only_contact_and_inactive_host_cannot_publish(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('contacts')->insert(['id' => 5, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $group = $this->create();
        $this->getJson(self::BASE, $this->auth(7, 5))->assertJsonPath('data.can_manage', false);
        $this->postJson(self::BASE.'/apply', $group + ['contactid' => 0], $this->auth(7, 5))->assertJsonPath('status', 403);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended']);
        $this->send('apply', $group, 400);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active', 'dcimid' => 83]);
        $this->send('apply', $group, 400);
        DB::table('products')->update(['api_type' => 'normal']);
        $this->getJson(self::BASE, $this->auth())->assertJsonPath('status', 400);
    }

    public function test_invalid_or_stale_rules_and_empty_publish_are_rejected(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        foreach ([['port' => '23-22'], ['port' => '65536'], ['ip' => '192.0.2.1/24'], ['ip' => '0.0.0.0/8'], ['host_id' => 82], ['protocol' => 'bad']] as $bad) {
            $this->send('create', ['rules' => [$bad + self::RULE]] + self::GROUP, 400);
        }
        $group = $this->create();
        $this->send('save', $group + ['rules' => []] + self::GROUP, 200);
        $this->send('save', $group + self::GROUP, 400);
        $this->send('apply', ['revision' => 2] + $group, 400);
        $this->send('delete', ['revision' => 2] + $group, 200);
        $this->assertSame([], $this->panel()['groups']);
    }

    public function test_confirmed_steps_resume_after_rejection_and_keep_original_until_new_link_succeeds(): void
    {
        $group = $this->create() + ['host_id' => 82, 'supplier_id' => 2, 'remote_id' => 999];
        $http = $this->mock(LegacyHttpClient::class);
        $request = static function (string $suffix, string $method, array $result) use ($http) {
            $http->shouldReceive('request')->once()->ordered()->withArgs(static function ($url, $data, $timeout, $verb) use ($suffix, $method) {
                if ($verb !== $method || $url !== 'https://provider.example.invalid/console/v1/security_group'.$suffix) {
                    return false;
                }
                if ($suffix === '') {
                    return $data['host_id'] == 81 && $data['auto_create_rule'] === 0 && $data['source_security_group_id'] > 0 && str_starts_with($data['name'], 'sg-');
                }

                return str_ends_with($suffix, '/rule') ? $data['host_id'] == 81 && $data['protocol'] === 'tcp' && ! isset($data['remote_id']) : $data === [];
            })->andReturn($result);
        };
        $ok = ['status' => 200];
        $request('', 'POST', $ok + ['data' => ['id' => 51]]);
        $request('/51/rule', 'POST', ['status' => 400, 'msg' => 'private-detail']);
        $request('/51/rule', 'POST', $ok + ['data' => ['id' => 61]]);
        $request('/51/host/81', 'POST', $ok);
        $request('', 'POST', $ok + ['data' => ['id' => 52]]);
        $request('/52/rule', 'POST', $ok + ['data' => ['id' => 62]]);
        $request('/52/host/81', 'POST', $ok);
        $request('/52/host/81', 'DELETE', $ok);
        foreach ([202, 400, 202, 200] as $status) {
            $this->send('apply', $group, $status);
        }
        $this->send('delete', $group, 400);
        $this->send('apply', $group, 400);
        $this->send('save', $group + ['rules' => [['port' => '22'] + self::RULE]] + self::GROUP, 200);
        $new = ['revision' => 2, 'context' => $this->panel()['context']] + $group;
        $this->send('apply', $new, 202);
        $this->send('apply', $new, 202);
        $this->assertSame('443', $this->panel()['current']['rules'][0]['port']);
        $this->send('apply', $new, 200);
        $this->assertSame('22', $this->panel()['current']['rules'][0]['port']);
        $new['context'] = $this->panel()['context'];
        $this->send('apply', $new, 200);
        $this->send('unlink', $new, 200);
        $this->assertNull($this->panel()['current']);
        $this->send('unlink', $new, 400);
        $this->send('delete', $new, 200);
    }

    public function test_confirmed_release_archives_only_the_exact_binding_and_preserves_uncertain_operations(): void
    {
        $this->createProductEditTables(['dcim_buy_record', 'activity_log']);
        DB::table('host')->insert(['id' => 13, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active', 'dcimid' => 83]);
        $group = $this->create();
        $otherGroup = $this->create();
        DB::table('client_security_groups')->insert(array_map(static fn ($n) => [
            'uid' => 7, 'name' => 'fixture-'.$n, 'rules' => '[]',
        ], range(1, 48)));
        $this->send('create', self::GROUP, 400);
        $base = ['host_id' => 13, 'uid' => 7, 'supplier_id' => 1, 'remote_host_id' => 83,
            'linked' => true, 'remote_name' => 'group', 'rules' => '[]', 'remote_rule_ids' => '[]'];
        $deployments = DB::table('client_security_deployments');
        $released = $deployments->insertGetId($base + ['group_id' => $group['group_id'], 'revision' => 1]);
        foreach ([['host_id' => 11, 'remote_host_id' => 81], ['state' => 'unknown'], ['state' => 'sending'], ['supplier_id' => 2]] as $i => $other) {
            $deployments->insert($other + $base + ['group_id' => $otherGroup['group_id'], 'revision' => $i + 2]);
        }
        $responses = [
            ['status' => 202, 'pending' => true, 'data' => ['cancel_request_id' => 1]],
            ['status' => 200, 'completed' => true, 'data' => ['domainstatus' => 'Deleted']],
        ];
        app(\App\Services\Logic\HostDriverDispatcher::class)->register('zjmf_api', ['terminate'], static function () use (&$responses) {
            return array_shift($responses);
        });
        $service = new \App\Services\Logic\Host();
        $service->is_admin = true;
        $this->assertSame(202, $service->terminate(13)['status']);
        $this->assertSame(5, (clone $deployments)->where('linked', true)->count());
        $this->send('delete', $group, 400);
        $this->assertSame(200, $service->terminate(13)['status']);
        $this->assertDatabaseHas('client_security_deployments', ['id' => $released, 'linked' => false]);
        $this->assertSame(4, (clone $deployments)->where('linked', true)->count());
        $this->send('delete', $otherGroup, 400);
        $this->send('delete', $group, 200);
        $this->send('create', self::GROUP, 200);
        $this->assertDatabaseCount('client_security_groups', 50);
        $this->assertDatabaseHas('client_security_deployments', ['id' => $released, 'linked' => false]);
    }

    public function test_supplier_snapshot_and_duplicate_host_guard(): void
    {
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        DB::table('products')->where('id', 21)->update(['api_type' => 'normal', 'zjmf_api_id' => 2]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data) => str_starts_with($url, 'https://provider.example.invalid/') && $data['host_id'] == 81)
            ->andReturn(['status' => 200, 'data' => ['id' => 99]]);
        $group = $this->create();
        DB::table('host')->where('id', 12)->update(['dcimid' => 81]);
        $this->send('apply', $group, 400);
        DB::table('host')->where('id', 12)->update(['dcimid' => 82]);
        $this->send('apply', $group, 202);
    }

    public function test_duplicate_remote_id_cannot_reuse_another_clients_group(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->twice()->andReturn(['status' => 200, 'data' => ['id' => 9]]);
        $this->send('apply', $this->create(), 202);
        $other = '/hosts/12/security-groups';
        $id = $this->postJson($other.'/create', self::GROUP, $this->auth(9))->json('data.id');
        $context = $this->getJson($other, $this->auth(9))->json('data.context');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->postJson($other.'/apply', ['group_id' => $id, 'revision' => 1, 'context' => $context], $this->auth(9))->assertJsonPath('status', 400);
        }
        $this->assertDatabaseHas('client_security_deployments', ['uid' => 7, 'remote_id' => 9, 'state' => 'ready']);
        $this->assertDatabaseHas('client_security_deployments', ['uid' => 9, 'remote_id' => null, 'state' => 'unknown']);
    }

    public function test_failed_link_writeback_blocks_replay_without_claiming_success(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->times(3)->andReturn(
            ['status' => 200, 'data' => ['id' => 5]], ['status' => 200, 'data' => ['id' => 6]], ['status' => 200]
        );
        $group = $this->create();
        $this->send('apply', $group, 202);
        $this->send('apply', $group, 202);
        $this->rejectDatabaseWrite('reject_link', 'UPDATE', 'client_security_deployments', 'fixture', 'NEW.linked = 1');
        $this->send('apply', $group, 400);
        $this->send('apply', $group, 400);
        $this->assertNull($this->panel()['current']);
        $this->assertTrue($this->panel()['blocked']);
    }

    public function test_binding_change_during_request_does_not_write_the_result_to_replacement_host(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturnUsing(static function () {
            DB::table('host')->where('id', 11)->update(['dcimid' => 83]);

            return ['status' => 200, 'data' => ['id' => 77]];
        });
        $this->send('apply', $this->create(), 400);
        $this->assertDatabaseHas('client_security_deployments', ['remote_host_id' => 81, 'state' => 'unknown']);
        $this->assertNull($this->panel()['current']);
        $this->assertFalse($this->panel()['blocked']);
    }

    public static function ambiguous(): iterable
    {
        yield [null];
        yield [['status' => 409, 'msg' => 'remote failure', 'manual_reconcile' => true, 'retryable' => false]];
        yield [['status' => 400, 'msg' => 'remote failure', 'transport_error' => true]];
        yield [['status' => 200, 'data' => []]];
        yield [['status' => 400, 'msg' => 'CURL ERROR:timeout']];
        yield [['status' => 400, 'http_code' => 502, 'content' => 'private-detail']];
        yield [['status' => 200, 'uncertain' => true, 'data' => ['id' => 31]]];
    }

    #[DataProvider('ambiguous')]
    public function test_uncertain_write_blocks_replay(mixed $result): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn($result);
        $group = $this->create();
        $this->send('apply', $group, 400);
        $this->send('apply', $group, 400);
        $this->send('delete', $group, 400);
        $this->assertTrue($this->panel()['blocked']);
        $this->assertNull($this->panel()['current']);
    }
}
