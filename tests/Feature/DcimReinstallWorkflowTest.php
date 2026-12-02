<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Http\Middleware\RequireContactPermission;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Host;
use App\Services\PluginManager;
use Firebase\JWT\JWT;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class DcimReinstallWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'contacts', 'customfields', 'customfieldsvalues',
            'dcim_buy_record', 'dcim_servers', 'host', 'host_config_options', 'plugin', 'product_config_groups',
            'product_config_links', 'product_config_options', 'product_config_options_links', 'product_config_options_sub',
            'products', 'role_user', 'servers', 'user', 'user_token',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'dcim-reinstall'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'owner@example.invalid']);
        DB::table('contacts')->insert([
            ['id' => 14, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 15, 'uid' => 7, 'status' => 1, 'permissions' => 'manageproducts'],
        ]);
        DB::table('products')->insert([
            'id' => 21, 'name' => 'E4 fixture', 'type' => 'dcimcloud', 'api_type' => 'normal', 'server_group' => 5,
            'password' => '{"show":false}',
        ]);
        DB::table('servers')->insert([
            'id' => 6, 'gid' => 5, 'server_type' => 'dcimcloud', 'hostname' => 'module.example.invalid',
            'password' => aesPasswordEncode('fixture-server-password'),
        ]);
        DB::table('dcim_servers')->insert(['serverid' => 6, 'auth' => '{"reinstall":"on"}', 'reinstall_times' => 1]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 21, 'serverid' => 6, 'dcimid' => 91,
            'domainstatus' => 'Active', 'os' => 'Previous OS', 'password' => cmf_encrypt('fixture-host-password'),
        ]);
        DB::table('product_config_groups')->insert(['id' => 24]);
        DB::table('product_config_links')->insert(['pid' => 21, 'gid' => 24]);
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 24, 'option_type' => 5, 'option_name' => 'os|OS']);
        DB::table('product_config_options_sub')->insert([
            'id' => 32, 'config_id' => 31, 'option_name' => '92|linux^Fixture Linux',
        ]);
        DB::table('product_config_options')->insert(['id' => 34, 'gid' => 24, 'option_type' => 13, 'option_name' => 'system_disk_size|System disk']);
        DB::table('product_config_options_sub')->insert(['id' => 35, 'config_id' => 34, 'option_name' => 'lin:40,win:65,7|Disk']);
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => 34, 'optionid' => 35]);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([])->byDefault();
    }

    public static function clientRoutes(): iterable
    {
        yield 'Home' => ['POST', '/provision/default', ['id' => 41, 'func' => 'reinstall', 'os' => 32]];
        yield 'OpenAPI' => ['PUT', '/openapi/hosts/41/module/reinstall', ['os_id' => 32]];
    }

    #[DataProvider('clientRoutes')]
    public function test_cloud_request_forwards_format_and_commits_before_after_hook(string $method, string $route, array $payload): void
    {
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->once()->with('/clouds/91/reinstall', [
            'os' => '92', 'port' => 2222, 'format_data_disk' => 1, 'system_disk_size' => [65, 40],
        ], 20, 'PUT')->andReturn(['status' => 'success', 'data' => ['user' => 'fixture-user', 'password' => 'new-fixture-password']]);
        app(PluginManager::class)->shouldReceive('hook')->once()->with('after_module_reinstall', \Mockery::type('array'))
            ->andReturnUsing(function (): never {
                $this->assertSame(0, DB::transactionLevel());
                $this->assertReinstalled();
                throw new \RuntimeException('fixture hook failure');
            });

        $this->json($method, $route, $payload + ['port' => 2222, 'format_data_disk' => 1], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertReinstalled();
        $this->json($method, $route, $payload, $this->identity())->assertOk()->assertJsonPath('status', 406);
    }

    public function test_explicit_format_flag_reaches_the_cloud_module_independent_of_request_globals(): void
    {
        $request = LegacyRequest::createFrom(Request::create('/provision/default', 'POST', ['format_data_disk' => 0]));
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->once()->andReturnUsing(function (...$args): array {
            $this->assertSame(['/clouds/91/reinstall', [
                'os' => '92', 'format_data_disk' => 1, 'system_disk_size' => [65, 40],
            ], 20, 'PUT'], $args);

            return ['status' => 'success'];
        });

        $this->assertSame(200, (new Host())->reinstall(41, 32, 0, 0, 1)['status']);
    }

    #[DataProvider('clientRoutes')]
    public function test_transfer_during_before_hook_rejects_with_zero_module_calls(string $method, string $route, array $payload): void
    {
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');
        app(PluginManager::class)->shouldReceive('hook')->once()->with('before_module_reinstall', \Mockery::type('array'))
            ->andReturnUsing(static function (): array {
                DB::table('host')->where('id', 41)->update(['uid' => 8]);

                return [];
            });

        $this->json($method, $route, $payload, $this->identity())->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 8, 'os' => 'Previous OS', 'reinstall_info' => '']);
        $this->assertDatabaseMissing('host_config_options', ['relid' => 41, 'configid' => 31]);
    }

    #[DataProvider('clientRoutes')]
    public function test_contact_without_management_permission_has_no_module_calls(string $method, string $route, array $payload): void
    {
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');

        $this->json($method, $route, $payload, $this->identity(14))->assertOk()->assertJsonPath('status', 403);
        $this->assertDatabaseHas('host', ['id' => 41, 'uid' => 7, 'os' => 'Previous OS', 'reinstall_info' => '']);
    }

    public function test_dedicated_reinstall_requires_management_permission_in_the_controller(): void
    {
        $this->physical('rent');
        $this->withoutMiddleware(RequireContactPermission::class);
        $this->partialMock(Dcim::class)->shouldNotReceive('post');

        $openApiPayload = ['os_id' => 32, 'dcim' => ['password' => 'SyntheticPass1!', 'port' => 22]];
        foreach (['openapi', 'v1'] as $prefix) {
            $this->putJson('/'.$prefix.'/hosts/41/module/reinstall', $openApiPayload, $this->identity(14))
                ->assertOk()->assertJsonPath('status', 403);
        }
        $this->postJson('/dcim/reinstall', ['id' => 41, 'os' => 32, 'password' => 'SyntheticPass1!'], $this->identity(14))
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Previous OS', 'reinstall_info' => '']);
    }

    public function test_module_reinstall_options_require_products_permission(): void
    {
        foreach (['openapi', 'v1'] as $prefix) {
            $this->getJson('/'.$prefix.'/hosts/41/module/reinstall', $this->identity(14))
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.os.0.os_id', 32);
            $this->getJson('/'.$prefix.'/hosts/41/module/reinstall', $this->identity(15))
                ->assertOk()->assertJsonPath('status', 403);
        }
    }

    public function test_management_permission_allows_an_owned_cloud_host_reinstall(): void
    {
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->once()->andReturn(['status' => 'success']);

        $this->putJson('/v1/hosts/41/module/reinstall', ['os_id' => 32], $this->identity(15))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Fixture Linux']);
    }

    public function test_direct_host_service_blocks_contacts_without_management_permission(): void
    {
        $request = Request::create('/');
        $request->attributes->set('uid', 7);
        $request->attributes->set('contactid', 14);
        $this->app->instance('request', $request);
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');

        $this->expectException(HttpResponseException::class);
        (new Host())->reinstall(41, 32);
    }

    public function test_dedicated_reinstall_confirmation_does_not_use_the_quota(): void
    {
        $this->physical('rent');
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()->withArgs(static fn ($action, $data) =>
            $action === 'reinstallSystem' && $data['check_disk_size'] === 1 && $data['confirm'] === 0)
            ->andReturn(['status' => 'confirm', 'msg' => 'fixture confirmation']);

        $this->postJson('/dcim/reinstall', [
            'id' => 41, 'os' => 32, 'password' => 'SyntheticPass1!', 'action' => 0, 'port' => 2222, 'check_disk_size' => 1,
        ], $this->identity())->assertOk()->assertJsonPath('status', 400)->assertJsonPath('confirm', true);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Previous OS', 'reinstall_info' => '']);
        $this->assertDatabaseMissing('host_config_options', ['relid' => 41, 'configid' => 31]);
    }

    public function test_dedicated_reinstall_writes_os_credentials_and_one_allowance_on_acceptance(): void
    {
        $this->physical('rent');
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()->withArgs(static fn ($action, $data) =>
            $action === 'reinstallSystem' && $data['id'] === 91 && $data['mos'] === '92'
            && $data['format_data_disk'] === 1 && $data['check_disk_size'] === 0 && $data['confirm'] === 1)
            ->andReturn(['status' => 'success', 'username' => 'remote-login']);

        $this->postJson('/dcim/reinstall', [
            'id' => 41, 'os' => 32, 'password' => 'SyntheticPass1!', 'action' => 0, 'port' => 2222, 'confirm' => 1, 'format_data_disk' => 1,
        ], $this->identity())->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Fixture Linux', 'os_url' => 'linux', 'username' => 'remote-login', 'port' => 2222]);
        $host = DB::table('host')->where('id', 41)->first();
        $this->assertSame('SyntheticPass1!', cmf_decrypt($host->password));
        $this->assertSame(['num' => 1, 'date' => date('Y-m-d')], json_decode($host->reinstall_info, true));
        $this->assertDatabaseHas('host_config_options', ['relid' => 41, 'configid' => 31, 'optionid' => 32]);
    }

    public function test_bms_updates_the_login_and_os_only_after_acceptance(): void
    {
        $this->physical('bms');
        DB::table('product_config_options_sub')->where('id', 32)->update(['option_name' => '92|win^Windows Server']);
        $this->partialMock(Dcim::class)->shouldReceive('bmsCurl')->once()->with('/bms/source/91/reinstall', [
            'os_id' => '92', 'password' => 'fixture-host-password',
        ])->andReturn(['code' => '200']);

        $this->postJson('/provision/default', ['id' => 41, 'func' => 'reinstall', 'os' => 32], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Windows Server', 'os_url' => 'win', 'username' => 'administrator']);
        $this->assertSame(['num' => 1, 'date' => date('Y-m-d')], json_decode(DB::table('host')->where('id', 41)->value('reinstall_info'), true));
        $this->assertDatabaseHas('host_config_options', ['relid' => 41, 'configid' => 31, 'optionid' => 32]);
    }

    public static function cancelledTasks(): iterable
    {
        yield 'reinstall' => [0, 0];
        yield 'password reset' => [2, 1];
    }

    #[DataProvider('cancelledTasks')]
    public function test_only_a_cancelled_reinstall_releases_an_allowance(int $task, int $remainingUse): void
    {
        $this->physical('rent');
        DB::table('host')->where('id', 41)->update(['reinstall_info' => json_encode(['num' => 1, 'date' => date('Y-m-d')])]);
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()->with('cancellReinstallByServer', ['id' => 91])
            ->andReturn(['status' => 'success', 'task_type' => $task]);

        $this->postJson('/dcim/cancel_task', ['id' => 41], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('task_type', $task);
        $this->assertSame($remainingUse, json_decode(DB::table('host')->where('id', 41)->value('reinstall_info'), true)['num']);
    }

    public function test_throwing_before_hook_preserves_the_allowance_and_sends_no_request(): void
    {
        $this->partialMock(DcimCloud::class)->shouldNotReceive('curl');
        app(PluginManager::class)->shouldReceive('hook')->once()->with('before_module_reinstall', \Mockery::type('array'))
            ->andThrow(new \RuntimeException('fixture before hook failure'));

        $this->postJson('/provision/default', ['id' => 41, 'func' => 'reinstall', 'os' => 32], $this->identity())
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '当前操作被HOOK代码中断');
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Previous OS', 'reinstall_info' => '']);
        $this->assertDatabaseMissing('host_config_options', ['relid' => 41, 'configid' => 31]);
    }

    public function test_admin_provision_route_preserves_jsonrule_and_does_not_use_the_client_allowance(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'last_login_time' => time()]);
        $this->partialMock(DcimCloud::class)->shouldReceive('curl')->once()->with('/clouds/91/reinstall', [
            'os' => '92', 'format_data_disk' => 1, 'system_disk_size' => [65, 40],
        ], 20, 'PUT')->andReturn(['status' => 'success']);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/provision/default', ['id' => 41, 'func' => 'reinstall', 'os' => 32, 'format_data_disk' => 1])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
        $this->assertDatabaseHas('host', ['id' => 41, 'os' => 'Fixture Linux', 'os_url' => 'linux', 'reinstall_info' => '']);
        $this->assertDatabaseHas('host_config_options', ['relid' => 41, 'configid' => 31, 'optionid' => 32]);
    }

    private function physical(string $mode): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'dcim', 'config_option1' => $mode]);
        DB::table('servers')->where('id', 6)->update(['server_type' => 'dcim']);
    }

    private function assertReinstalled(): void
    {
        $host = DB::table('host')->where('id', 41)->first();
        $this->assertSame('Fixture Linux', $host->os);
        $this->assertSame('linux', $host->os_url);
        $this->assertSame('fixture-user', $host->username);
        $this->assertSame('new-fixture-password', cmf_decrypt($host->password));
        $this->assertSame(2222, $host->port);
        $this->assertSame(['num' => 1, 'date' => date('Y-m-d')], json_decode($host->reinstall_info, true));
        $this->assertDatabaseHas('host_config_options', ['relid' => 41, 'configid' => 31, 'optionid' => 32]);
    }

    private function identity(int $contactId = 0): array
    {
        $key = str_repeat('dcim-reinstall-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'contactid' => $contactId, 'is_api' => 1, 'username' => 'fixture-owner']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 60);

        return ['Authorization' => 'Bearer '.$token];
    }
}
