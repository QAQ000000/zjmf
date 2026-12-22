<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\Credentials\CredentialCipher;
use Firebase\JWT\JWT;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiHostModuleProjectionTest extends TestCase
{
    use ProductEditDatabase;

    private const ROUTE = '/openapi/hosts/11/module';

    private const JWT_KEY = 'isolated-openapi-host-module-fixture-key';

    private string $originalPassword;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'clients', 'configuration', 'contacts', 'customfields', 'customfieldsvalues', 'dcim_servers',
            'host', 'host_config_options', 'orders', 'product_config_options', 'product_config_options_sub',
            'product_groups', 'products', 'servers', 'upper_reaches_res', 'zjmf_finance_api',
        ]);
        config(['zjmf.jwt_key' => self::JWT_KEY]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'host-module-fixture-cookie']);
        DB::table('clients')->insert([['id' => 7, 'status' => 1], ['id' => 8, 'status' => 1]]);
        DB::table('contacts')->insert([
            ['id' => 70, 'uid' => 7, 'status' => 1, 'permissions' => 'emails'],
            ['id' => 71, 'uid' => 7, 'status' => 1, 'permissions' => 'emails,products'],
            ['id' => 72, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 73, 'uid' => 8, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('products')->insert(['id' => 21, 'api_type' => 'normal', 'type' => 'other', 'name' => 'Module fixture']);
        $this->originalPassword = cmf_encrypt('original password');
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'domainstatus' => 'Active',
            'dcimid' => 81, 'dedicatedip' => '', 'password' => $this->originalPassword,
        ]);
    }

    public function test_custom_module_preserves_expiry_and_hides_token_decoding_errors(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $invalid = 'Token verification fails, the user does not exist';
        $module = new \App\Services\Products\OpenApi\HostModule(new \think\Request());
        foreach ([
            'invalid.token.fixture' => $invalid,
            JWT::encode(['exp' => time() + 600], str_repeat('x', 32), 'HS256') => $invalid,
            JWT::encode(['exp' => time() - 600], self::JWT_KEY, 'HS256') => 'Login expired',
        ] as $token => $message) {
            Cache::put('client_user_login_token_'.$token, 7);
            request()->headers->set('Authorization', 'Bearer '.$token);
            $response = $module->custom();
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame($message, $response->getContent());
        }
    }

    public function test_denied_contact_or_account_has_no_upstream_call_or_write(): void
    {
        $this->useZjmf();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        foreach ([[7, 70], [7, 72], [7, 73], [7, 99], [8, 0]] as [$uid, $contactId]) {
            $this->getJson(self::ROUTE.'?nat=1', $this->identity($uid, $contactId))
                ->assertOk()->assertJsonPath('status', $contactId === 0 ? 404 : 403)->assertJsonMissingPath('data');
        }
        $this->assertSame([], $writes);
    }

    public function test_route_id_selects_the_host_and_ssl_keeps_its_business_response(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('products')->where('id', 21)->update(['type' => 'ssl']);
        DB::table('host')->insert(['id' => 12, 'uid' => 7, 'productid' => 21]);

        $this->getJson(self::ROUTE.'?id=999', $this->identity())
            ->assertOk()->assertExactJson(['status' => 400, 'data' => 'The host has no server module interface']);
        $this->getJson('/openapi/hosts/999/module?id=12', $this->identity())
            ->assertOk()->assertJsonPath('status', 404)->assertJsonMissingPath('data');
    }

    public function test_dcimcloud_uses_module_details_and_keeps_nat_sections(): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'dcimcloud']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson(self::ROUTE, $this->identity(7, 71))->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.function', 'on')
            ->assertJsonPath('data.0.name', '开机')
            ->assertJsonFragment(['type' => 'default', 'function' => 'repassword', 'name' => '重置密码'])
            ->assertJsonFragment(['type' => 'custom', 'function' => 'setting', 'name' => '设置'])
            ->assertJsonFragment(['type' => 'default', 'function' => 'status', 'name' => '服务器电源状态']);
        $this->getJson(self::ROUTE.'?nat=1', $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.module_button.control.0.func', 'on')
            ->assertJsonPath('data.module_power_status', true)
            ->assertJsonPath('data.reinstall_random_port', false)
            ->assertJsonPath('data.reinstall_format_data_disk', false)
            ->assertJsonPath('data.dcimcloud', ['nat_acl' => '', 'nat_web' => '']);
    }

    public function test_bms_uses_module_buttons_without_a_dedicated_auth_map(): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'dcim', 'config_option1' => 'bms']);

        $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.function', 'on')
            ->assertJsonPath('data.0.name', '开机')
            ->assertJsonFragment(['type' => 'default', 'function' => 'vnc', 'name' => 'VNC'])
            ->assertJsonFragment(['type' => 'default', 'function' => 'status', 'name' => '服务器电源状态']);
    }

    public function test_dedicated_capabilities_skip_off_flags_and_invalid_saved_auth(): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'dcim']);
        DB::table('host')->where('id', 11)->update(['serverid' => 31, 'dcim_area' => 7]);
        DB::table('servers')->insert(['id' => 31]);
        DB::table('dcim_servers')->insert([
            'serverid' => 31, 'auth' => '{"on":"on","off":"on","reinstall":"off","novnc":"on","traffic":"on"}',
            'area' => '[]',
        ]);

        $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.function', 'on')
            ->assertJsonPath('data.1.function', 'off')
            ->assertJsonPath('data.2.function', 'vnc')
            ->assertJsonPath('data.3.function', 'module_chart')
            ->assertJsonPath('data.4.function', 'status');
        DB::table('dcim_servers')->where('serverid', 31)->update(['auth' => '{"on":"on","off":"off"}']);
        $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.function', 'on')->assertJsonPath('data.1.function', 'status');
        DB::table('dcim_servers')->where('serverid', 31)->update(['auth' => 'invalid', 'area' => 'false']);
        $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.function', 'status');
    }

    public static function whmcsTypes(): array
    {
        return ['generic' => ['other', false], 'dedicated' => ['dcim', true]];
    }

    #[DataProvider('whmcsTypes')]
    public function test_whmcs_uses_its_driver_capabilities_without_local_server_fallback(string $type, bool $status): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'whmcs', 'type' => $type]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $response = $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200);
        $expected = ['on', 'off', 'reboot', 'vnc', 'repassword'];
        if ($status) {
            $expected[] = 'status';
        }
        $this->assertSame($expected, array_column($response->json('data'), 'function'));
    }

    public function test_zjmf_normal_list_ignores_bad_elements_and_keeps_guarded_credential_backfill(): void
    {
        $this->useZjmf();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $params, $timeout, $method) =>
                str_starts_with($url, 'https://module-supplier.example.invalid/') && str_ends_with($url, '/host/header')
                && $params === ['host_id' => 81] && $method === 'GET')
            ->andReturn(['status' => '200', 'data' => [
                'host_data' => ['dedicatedip' => '192.0.2.81', 'password' => 'supplier fixture password'],
                'module_button' => ['control' => ['invalid', ['func' => 'crack_pass', 'name' => 'Reset', 'type' => 'default']]],
                'module_client_area' => ['invalid', ['key' => 'usage', 'name' => 'Usage']],
                'module_chart' => [['title' => 'CPU']],
                'module_power_status' => true,
            ]]);

        $this->getJson(self::ROUTE, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0', ['name' => 'Reset', 'type' => 'default', 'function' => 'repassword'])
            ->assertJsonPath('data.1', ['type' => 'custom', 'function' => 'usage', 'name' => 'Usage'])
            ->assertJsonPath('data.2.function', 'module_chart')
            ->assertJsonPath('data.3.function', 'status');
        $this->assertDatabaseHas('host', ['id' => 11, 'dedicatedip' => '192.0.2.81']);
        $storedPassword = DB::table('host')->where('id', 11)->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($storedPassword));
        $this->assertSame('supplier fixture password', CredentialCipher::decrypt($storedPassword, 'host'));
    }

    public function test_zjmf_nat_returns_sections_and_leaves_incomplete_connection_unchanged(): void
    {
        $this->useZjmf();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $params) =>
                str_starts_with($url, 'https://module-supplier.example.invalid/') && str_ends_with($url, '/host/header')
                && $params === ['host_id' => 81, 'nat' => true])
            ->andReturn(['status' => 200, 'data' => [
                'host_data' => ['dedicatedip' => '192.0.2.81'],
                'dcimcloud' => ['nat_acl' => ['invalid'], 'nat_web' => 'nat.example.invalid'],
                'module_client_main_area' => '<p>Fixture panel</p>',
                'module_power_status' => true,
            ]]);

        $this->getJson(self::ROUTE.'?nat=1', $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.serverid', 1)
            ->assertJsonPath('data.dcimcloud', ['nat_acl' => '', 'nat_web' => 'nat.example.invalid'])
            ->assertJsonPath('data.module_client_main_area', '<p>Fixture panel</p>')
            ->assertJsonPath('data.module_power_status', true);
        $this->assertDatabaseHas('host', ['id' => 11, 'dedicatedip' => '', 'password' => $this->originalPassword]);
    }

    public function test_transfer_while_waiting_for_upstream_discards_payload_and_skips_backfill(): void
    {
        $this->useZjmf();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturnUsing(static function () {
            DB::table('host')->where('id', 11)->update(['uid' => 8]);

            return ['status' => 200, 'data' => [
                'host_data' => ['dedicatedip' => '192.0.2.81', 'password' => 'supplier fixture password'],
                'module_power_status' => true,
            ]];
        });

        $this->getJson(self::ROUTE.'?nat=1', $this->identity())->assertOk()
            ->assertJsonPath('status', 404)->assertJsonMissingPath('data');
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 8, 'dedicatedip' => '', 'password' => $this->originalPassword]);
    }

    public function test_zjmf_nat_returns_backfilled_credentials_once_and_preserves_the_snapshot(): void
    {
        $this->useZjmf();
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->twice()->andReturn(
            ['status' => 200, 'data' => ['host_data' => [
                'dedicatedip' => '192.0.2.81', 'assignedips' => ['192.0.2.82'], 'password' => 'fixture password',
                'domain' => 'first.example.invalid', 'username' => 'first-user', 'port' => '2200',
            ]]],
            ['status' => 200, 'data' => ['host_data' => [
                'dedicatedip' => '192.0.2.99', 'assignedips' => ['192.0.2.100'], 'password' => 'different fixture password',
                'domain' => 'second.example.invalid', 'username' => 'second-user', 'port' => '2201',
            ]]],
        );

        $route = self::ROUTE.'?nat=1';
        $this->getJson($route, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.host_data.serverid', 1)
            ->assertJsonPath('data.host_data.dedicatedip', '192.0.2.81')
            ->assertJsonPath('data.host_data.assignedips', ['192.0.2.82'])
            ->assertJsonPath('data.host_data.password', 'fixture password')
            ->assertJsonPath('data.host_data.username', 'first-user')
            ->assertJsonPath('data.host_data.port', 2200)
            ->assertJsonPath('data.host_data.ip_num', 1);
        $storedPassword = DB::table('host')->where('id', 11)->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($storedPassword));
        $this->assertSame('fixture password', CredentialCipher::decrypt($storedPassword, 'host'));
        $this->getJson($route, $this->identity())->assertOk()->assertJsonPath('status', 200)
            ->assertExactJson(['status' => 200, 'data' => [
                'host_data' => ['serverid' => 1], 'module_button' => ['control' => [], 'console' => []],
                'module_client_area' => [], 'module_chart' => [], 'module_client_main_area' => [],
                'dcimcloud' => ['nat_acl' => '', 'nat_web' => ''], 'module_power_status' => false,
                'reinstall_random_port' => false, 'reinstall_format_data_disk' => false,
            ]]);
        $this->assertDatabaseHas('host', [
            'id' => 11, 'dedicatedip' => '192.0.2.81', 'assignedips' => '192.0.2.82',
            'domain' => 'first.example.invalid', 'username' => 'first-user', 'port' => 2200,
            'password' => $storedPassword,
        ]);
    }

    private function useZjmf(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://module-supplier.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
    }

    private function identity(int $uid = 7, int $contactId = 0): array
    {
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => $contactId, 'username' => 'fixture']], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
