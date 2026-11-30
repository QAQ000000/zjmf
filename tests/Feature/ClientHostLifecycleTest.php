<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostLifecycleTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'hook_plugin', 'plugin', 'products', 'host',
            'servers', 'dcim_servers', 'accounts', 'credit', 'invoice_items', 'invoices', 'currencies', 'activity_log']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'lifecycle_fixture']);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'owner@example.invalid']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert(['id' => 21, 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent']);
        DB::table('servers')->insert(['id' => 6, 'server_type' => 'dcim', 'hostname' => 'module.example.invalid', 'password' => aesPasswordEncode('fixture')]);
        DB::table('dcim_servers')->insert(['serverid' => 6, 'auth' => '{"reinstall":"on"}', 'reinstall_times' => 1]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 21, 'serverid' => 6, 'dcimid' => 91, 'domainstatus' => 'Active']);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([])->byDefault();
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public function test_reinstall_options_keep_the_existing_system_catalog_and_expose_dedicated_controls(): void
    {
        $controller = \Mockery::mock(\App\Http\Controllers\OpenApi\HostController::class);
        $controller->shouldReceive('getReinstall')->once()->andReturnUsing(function () {
            $this->assertSame(41, request()->input('id'));

            return response()->json(['status' => 200, 'data' => ['os' => [['os_id' => 32, 'name' => 'Debian 12', 'group_name' => 'Linux']]]]);
        });
        $this->app->instance(\App\Http\Controllers\OpenApi\HostController::class, $controller);
        $this->getJson('/v1/client/hosts/41/reinstall/options?id=99')->assertOk()->assertJsonPath('data.dedicated', true)
            ->assertJsonPath('data.os.0.os_id', 32);
    }

    public function test_service_billing_cannot_include_another_host_invoice_or_another_customers_credit(): void
    {
        DB::table('plugin')->insert(['name' => 'fixture', 'title' => 'Fixture Pay', 'module' => 'gateways', 'status' => 1]);
        DB::table('invoices')->insert([['id' => 10, 'uid' => 7], ['id' => 20, 'uid' => 8]]);
        DB::table('invoice_items')->insert([
            ['id' => 1, 'invoice_id' => 10, 'uid' => 7, 'rel_id' => 41, 'type' => 'renew', 'amount' => '12.50'],
            ['id' => 2, 'invoice_id' => 10, 'uid' => 7, 'rel_id' => 42, 'type' => 'host', 'amount' => '99.50'],
            ['id' => 3, 'invoice_id' => 20, 'uid' => 8, 'rel_id' => 41, 'type' => 'host', 'amount' => '888.00'],
        ]);
        DB::table('accounts')->insert(['id' => 1, 'uid' => 7, 'invoice_id' => 10, 'pay_time' => 100, 'gateway' => 'fixture', 'trans_id' => 'safe']);
        DB::table('credit')->insert([
            ['id' => 1, 'uid' => 7, 'relid' => 10, 'description' => 'Credit Applied to Invoice #10', 'create_time' => 101],
            ['id' => 2, 'uid' => 8, 'relid' => 10, 'description' => 'Credit Applied to Invoice #10', 'create_time' => 102],
        ]);
        $result = $this->getJson('/v1/client/hosts/41/billing?uid=8')->assertOk()->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.list.0.gateway', '余额支付')->assertJsonPath('data.list.1.gateway', 'Fixture Pay')->json('data.list');
        $this->assertSame(['12.5', '12.5'], array_column($result, 'amount_in'));
        $this->assertSame([1, 1], array_column($result, 'item_id'));
        $this->getJson('/v1/client/hosts/99/billing?id=41')->assertNotFound();
    }

    public function test_status_is_real_provider_progress_and_rechecks_ownership_after_provider_returns(): void
    {
        $calls = 0;
        $this->partialMock(Dcim::class)->shouldReceive('post')->twice()->with('getReinstallStatus', ['id' => 91, 'hostid' => 41])
            ->andReturnUsing(function () use (&$calls) {
                if (++$calls === 2) {
                    DB::table('host')->where('id', 41)->update(['uid' => 8]);
                }

                return ['status' => 'success', 'data' => ['task_type' => 0, 'progress' => 45, 'step' => 'Installing', 'disk_info' => '["disk0"]']];
            });
        $this->getJson('/v1/client/hosts/41/reinstall/status?id=99')->assertOk()->assertJsonPath('data.pending', true)
            ->assertJsonPath('data.can_cancel', true)->assertJsonPath('data.task.progress', 45);
        $this->getJson('/v1/client/hosts/41/reinstall/status')->assertNotFound()->assertJsonMissingPath('data.task');
    }

    public function test_cancel_preserves_original_quota_refund_and_route_identity(): void
    {
        DB::table('host')->where('id', 41)->update(['reinstall_info' => json_encode(['num' => 1, 'date' => date('Y-m-d')])]);
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()->with('cancellReinstallByServer', ['id' => 91])
            ->andReturn(['status' => 'success', 'task_type' => 0]);
        $this->postJson('/v1/client/hosts/41/reinstall/cancel', ['id' => 99, 'uid' => 8])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(0, json_decode(DB::table('host')->where('id', 41)->value('reinstall_info'), true)['num']);
        $this->postJson('/v1/client/hosts/99/reinstall/cancel', ['id' => 41])->assertNotFound();
    }

    public function test_resume_preserves_partition_structure_without_undefined_parameters_or_input_identity(): void
    {
        $this->partialMock(Dcim::class)->shouldReceive('post')->once()
            ->with('unsuspendReloadByServer', ['id' => 91, 'hostid' => 41, 'disk_part' => ['disk' => 0, 'part' => [1, 2]]])
            ->andReturn(['status' => 'success']);
        $this->postJson('/v1/client/hosts/41/reinstall/resume', ['id' => 99, 'disk_part' => ['disk' => 0, 'part' => [1, 2]]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/v1/client/hosts/41/reinstall/resume', ['disk_part' => true])->assertOk()->assertJsonPath('status', 400);
    }

    public function test_contact_management_and_billing_permissions_and_secondary_verification_are_enforced(): void
    {
        $this->partialMock(Dcim::class)->shouldNotReceive('post');
        DB::table('contacts')->insert(['id' => 14, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Contact', 'contactid' => 14]));
        $this->postJson('/v1/client/hosts/41/reinstall/cancel')->assertOk()->assertJsonPath('status', 403);
        $this->getJson('/v1/client/hosts/41/billing')->assertOk()->assertJsonPath('status', 403);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'second_verify_home', 'value' => 1], ['setting' => 'second_verify_action_home', 'value' => 'reinstall'],
        ]);
        $this->postJson('/v1/client/hosts/41/reinstall/cancel')->assertOk()->assertJsonPath('status', 400)->assertJsonPath('data.second_verify', true);
        Cache::put('verification_successowner@example.invalid', true, 60);
        DB::table('dcim_servers')->update(['auth' => '{}']);
        $this->postJson('/v1/client/hosts/41/reinstall/cancel')->assertOk()->assertJsonPath('status', 403);
    }
}
