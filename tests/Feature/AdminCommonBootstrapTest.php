<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class AdminCommonBootstrapTest extends TestCase
{
    use ProductEditDatabase;

    #[DataProvider('requests')]
    public function test_real_common_route_bootstraps_an_active_admin_without_upgrading_templates(string $method, int $id): void
    {
        $this->createProductEditTables(['user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access', 'plugin', 'configuration']);
        DB::table('configuration')->insert([
            ['setting' => 'sms_operator', 'value' => 'MissingSmsFixture'],
            ['setting' => 'company_name', 'value' => 'Isolated Cloud'],
            ['setting' => 'upgrade_send_template_version', 'value' => '1'],
        ]);
        DB::table('user')->insert([
            'id' => $id, 'user_login' => 'fixture-admin', 'user_status' => 1,
            'last_login_time' => time(), 'last_act_time' => 42, 'is_sale' => 0, 'sale_is_use' => 0,
        ]);
        DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $id === 1 ? 1 : 3]);
        DB::table('role')->insert(['id' => 3, 'name' => 'Restricted admin', 'auth_role' => '']);

        $before = DB::table('configuration')->orderBy('setting')->get()->all();
        $this->withSession(['ADMIN_ID' => $id])->json($method, '/admin/common')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.admin', 'fixture-admin')
            ->assertJsonPath('data.company_name', 'Isolated Cloud')
            ->assertJsonPath('data.rule', [])
            ->assertJsonPath('data.second_verify_action_admin', []);

        $this->assertEquals($before, DB::table('configuration')->orderBy('setting')->get()->all());
        $this->assertDatabaseHas('user', ['id' => $id, 'last_act_time' => 42]);
    }

    public static function requests(): iterable
    {
        yield 'restricted admin GET' => ['GET', 9];
        yield 'restricted admin POST compatibility' => ['POST', 9];
        yield 'super admin POST compatibility' => ['POST', 1];
    }

    public function test_explicit_template_refresh_keeps_email_templates_when_an_sms_plugin_is_unavailable(): void
    {
        $this->createProductEditTables(['configuration', 'email_templates']);
        DB::table('configuration')->insert([
            ['setting' => 'sms_operator', 'value' => 'MissingSmsFixture'],
            ['setting' => 'update_last_version', 'value' => '3.5.8'],
        ]);

        $this->artisan('zjmf:refresh-notification-templates')
            ->expectsOutput('Configured SMS plugin is unavailable.')->assertFailed();
        $this->assertDatabaseHas('email_templates', ['name_en' => 'Resume_Use']);

        DB::table('configuration')->where('setting', 'sms_operator')->update(['value' => '']);
        $this->artisan('zjmf:refresh-notification-templates')->assertSuccessful();
        $this->assertDatabaseCount('email_templates', 1);
    }
}
