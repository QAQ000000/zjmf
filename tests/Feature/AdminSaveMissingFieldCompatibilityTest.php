<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminSaveMissingFieldCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access',
            'products', 'promo_code', 'plugin', 'ticket_department', 'ticket_department_admin',
            'ticket_department_upstream', 'customfields', 'admin_log', 'activity_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'name' => 'Super admin', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        $this->withoutMiddleware(\App\Http\Middleware\PreventBrowserRequestForgery::class);
    }

    public function test_payment_plugin_configuration_can_omit_optional_fields(): void
    {
        config(['zjmf.paths.plugins' => base_path('tests/Fixtures/plugins')]);
        require_once base_path('tests/Fixtures/plugins/gateways/codex_lifecycle/CodexLifecyclePlugin.php');
        DB::table('plugin')->insert(['id' => 91, 'name' => 'CodexLifecycle', 'module' => 'gateways', 'status' => 1, 'config' => '{}']);

        $response = $this->postJson('/admin/pl_setting_post', [
            'id' => 91, 'module' => 'gateways', 'config' => ['sample_setting' => 'new value'],
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('new value', json_decode(DB::table('plugin')->where('id', 91)->value('config'), true)['sample_setting']);
    }

    public function test_promo_code_update_tolerates_omitted_optional_fields(): void
    {
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture product', 'type' => 'other']);
        DB::table('promo_code')->insert([
            'id' => 21, 'code' => 'FIXTURE1', 'type' => 'fixed', 'value' => '5.00',
            'cycles' => '', 'appliesto' => '11', 'requires' => '', 'requires_exist' => 0,
            'start_time' => time() - 60, 'expiration_time' => time() + 3600,
            'max_times' => 0, 'used' => 0, 'lifelong' => 0, 'one_time' => 0,
            'only_new_client' => 0, 'only_old_client' => 0, 'once_per_client' => 0, 'recurfor' => 0,
            'upgrades' => 0, 'upgrade_config' => '', 'notes' => '',
        ]);

        $response = $this->postJson('/admin/save_promo_code', [
            'id' => 21, 'code' => 'FIXTURE2', 'type' => 'fixed', 'value' => '6.00',
            'appliesto' => [12], 'start_time' => time() - 60, 'expiration_time' => time() + 3600,
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('promo_code', ['id' => 21, 'code' => 'FIXTURE2', 'appliesto' => '']);
    }

    public function test_ticket_department_update_tolerates_omitted_custom_fields_and_description(): void
    {
        DB::table('ticket_department')->insert(['id' => 31, 'name' => 'Support', 'email' => 'support@example.test', 'description' => '']);

        $response = $this->postJson('/admin/save_ticket_department', [
            'id' => 31, 'name' => 'Support desk', 'email' => 'support@example.test',
        ]);

        $response->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('ticket_department', ['id' => 31, 'name' => 'Support desk']);
    }
}
