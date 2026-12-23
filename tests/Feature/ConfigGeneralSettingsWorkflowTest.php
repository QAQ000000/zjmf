<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ConfigGeneralSettingsWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'admin_log', 'activity_log', 'clients']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'settings-fixture', 'user_status' => 1]);
        foreach ([
            'cookie_clientarea_nmae' => 'settings-fixture',
            'company_name' => 'Original company',
            'second_verify_admin' => '0',
            'second_verify_home' => '0',
            'allow_custom_clients_id' => '0',
            'custom_clients_id_start' => '0',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        $controller = (new \ReflectionClass(ConfigGeneralController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->lang = ['ConfigGen_admin_postGeneral' => 'Settings changed: %s'];
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_grouped_reads_and_writes_keep_response_identity_and_audit_content(): void
    {
        $this->postJson('/admin/config_general/newGeneral', ['company_name' => 'Desk & Company'])
            ->assertOk()->assertJsonPath('status', 200)
            // jsonrule preserves the legacy sub_strs() result for this absolute test URL.
            ->assertJsonPath('identify', 'http:')->assertJsonPath('action', 'postNewGeneral');
        $this->assertDatabaseHas('configuration', ['setting' => 'company_name', 'value' => 'Desk &amp; Company']);
        $this->getJson('/admin/config_general/general')->assertOk()
            ->assertJsonPath('data.config_value.company_name', 'Desk & Company')
            ->assertJsonPath('identify', 'http:')->assertJsonPath('action', 'getGeneral');
        $this->postJson('/admin/config_general/getConfig', ['param' => ['company_name']])
            ->assertOk()->assertJsonPath('data.company_name', 'Desk &amp; Company');
        $description = DB::table('activity_log')->value('description');
        $this->assertStringContainsString('Settings changed:', $description);
        $this->assertStringContainsString('Original company', $description);
        $this->assertStringContainsString('Desk &amp; Company', $description);
    }

    public function test_homepage_seo_settings_round_trip_on_existing_installations(): void
    {
        $seo = ['seo_title' => '云 & 主机', 'seo_desc' => '查看 "云" & 托管', 'seo_keywords' => '云,主机'];
        $read = ['param' => ['company_name', ...array_keys($seo)]];
        $empty = array_fill_keys(array_keys($seo), '');
        $this->postJson('/admin/config_general/getConfig', $read)->assertOk()
            ->assertJson(['data' => ['company_name' => 'Original company'] + $empty]);

        $this->postJson('/admin/config_general/newGeneral', $seo)->assertOk()->assertJsonPath('status', 200);
        $values = $this->postJson('/admin/config_general/getConfig', $read)->assertOk()
            ->assertJson(['data' => ['company_name' => 'Original company'] + $seo])->json('data');
        $this->postJson('/admin/config_general/newGeneral', $values)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('configuration', ['setting' => 'seo_title', 'value' => '云 &amp; 主机']);
        $this->assertDatabaseCount('activity_log', 1);
        $this->getJson('/admin/config_general/general')->assertOk()
            ->assertJsonPath('data.config_value.seo_desc', $seo['seo_desc']);

        $this->postJson('/admin/config_general/newGeneral', $empty)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/config_general/getConfig', $read)->assertOk()->assertJson(['data' => $empty]);
    }

    public function test_invalid_seo_values_do_not_partially_update_general_settings(): void
    {
        foreach (['seo_title', 'seo_desc', 'seo_keywords'] as $key) {
            $this->postJson('/admin/config_general/newGeneral', ['company_name' => 'Changed', $key => ['bad']])
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertDatabaseHas('configuration', ['setting' => 'company_name', 'value' => 'Original company']);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_shared_writer_checks_the_original_second_verification_permission_before_writes(): void
    {
        $controller = new class extends ConfigGeneralController
        {
            public array $permissionRequests = [];

            public function __construct()
            {
                $this->request = new \think\Request();
            }

            protected function checkAccess($userId, ?string $action = null)
            {
                $this->permissionRequests[] = [$userId, $action];
                return false;
            }
        };
        $this->app->instance(ConfigGeneralController::class, $controller);
        $this->postJson('/admin/config_general/newGeneral', [
            'company_name' => 'Must not save', 'second_verify_home' => 1,
        ])->assertOk()->assertJsonPath('status', 401)
            ->assertJsonPath('msg', '您没有修改二次验证设置的权限');
        $this->assertSame([[1, 'postSecondVerify']], $controller->permissionRequests);
        $this->assertDatabaseHas('configuration', ['setting' => 'company_name', 'value' => 'Original company']);
        $this->assertDatabaseHas('configuration', ['setting' => 'second_verify_home', 'value' => '0']);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_post_update_rejection_rolls_back_earlier_values_and_cached_reads(): void
    {
        DB::table('clients')->insert(['id' => 9, 'username' => 'Existing fixture']);
        $this->getJson('/admin/config_general/general')->assertOk()
            ->assertJsonPath('data.config_value.company_name', 'Original company');
        $this->postJson('/admin/config_general/newGeneral', [
            'company_name' => 'Must roll back', 'allow_custom_clients_id' => 1, 'custom_clients_id_start' => 5,
        ])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '自增ID需大于当前用户最大ID:9');
        $this->assertDatabaseHas('configuration', ['setting' => 'company_name', 'value' => 'Original company']);
        $this->assertDatabaseHas('configuration', ['setting' => 'allow_custom_clients_id', 'value' => '0']);
        $this->assertDatabaseEmpty('activity_log');
        $this->postJson('/admin/config_general/getConfig', ['param' => ['company_name', 'custom_clients_id_start']])
            ->assertOk()->assertJsonPath('data.company_name', 'Original company')
            ->assertJsonPath('data.custom_clients_id_start', '0');
    }
}
