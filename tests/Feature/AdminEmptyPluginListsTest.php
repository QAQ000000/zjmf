<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigMessageController;
use App\Http\Controllers\Admin\OauthController;
use App\Services\Security\AlternativeLoginPolicy;
use App\Services\Security\LoginPlugins;
use App\Services\System\DriverLifecycleData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AdminEmptyPluginListsTest extends TestCase
{
    private string $pluginRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->pluginRoot = sys_get_temp_dir().'/zjmf-empty-plugins-'.bin2hex(random_bytes(6));
        mkdir($this->pluginRoot);
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        foreach (['sms_operator', 'sms_operator_global', 'shd_allow_sms_send', 'shd_allow_sms_send_global'] as $setting) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => '']);
        }
        foreach ([ConfigMessageController::class, OauthController::class] as $class) {
            $controller = $class === OauthController::class
                ? new class extends OauthController {
                    public string $domain = 'https://example.invalid';

                    public function __construct() {}
                }
                : (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->pluginRoot)) {
            (new Filesystem())->deleteDirectory($this->pluginRoot);
        }
        parent::tearDown();
    }

    public static function unavailableSmsOperators(): array
    {
        return [
            'no domestic operator' => [0, []],
            'no international operator' => [1, []],
            'only international plugin for domestic settings' => [0, [['name' => 'global']]],
            'only domestic plugin for international settings' => [1, [['name' => 'cn']]],
        ];
    }

    #[DataProvider('unavailableSmsOperators')]
    public function test_sms_settings_return_arrays_when_no_operator_supports_the_region(int $region, array $types): void
    {
        $this->mockSmsDiscovery($types ? [$this->smsPlugin($types)] : []);

        $response = $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/config_message/set_sms?range_type='.$region)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('sms_setting.allowedSmsOperator', [])
            ->assertJsonPath('templates', [])->assertJsonPath('select_temp', []);

        $this->assertSame($region, $response->json('range_type'));
        $this->assertSame(0, DB::table('message_template')->count());
        $this->assertSame(0, DB::table('message_template_link')->count());
    }

    public function test_sms_settings_keep_operator_selection_templates_and_decoding(): void
    {
        $this->mockSmsDiscovery([$this->smsPlugin([['name' => 'cn'], ['name' => 'global']])]);
        DB::table('message_template')->insert([
            'id' => 11, 'sms_operator' => 'syntheticsms', 'range_type' => 0, 'title' => 'Code &amp; notice',
        ]);
        DB::table('message_template_link')->insert([
            'sms_operator' => 'syntheticsms', 'range_type' => 0, 'type' => 1, 'sms_temp_id' => 11,
        ]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/config_message/set_sms?range_type=0')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('sms_setting.allowedSmsOperator', [['label' => 'syntheticsms', 'value' => 'Synthetic SMS']])
            ->assertJsonPath('templates', [['id' => 11, 'temp' => 'Code & notice']])
            ->assertJsonPath('select_temp.0.type', 'generated_invoice')
            ->assertJsonPath('select_temp.0.sms_temp_id', 11);
        $this->assertSame(1, DB::table('message_template')->count());
    }

    public function test_sms_assignments_round_trip_legacy_ids_and_log_inserts_and_updates(): void
    {
        $this->mockSmsDiscovery([$this->smsPlugin([['name' => 'global']])]);
        $this->app->make(ConfigMessageController::class)->lang = [
            'ConfigMessage_admin_SetSmsTemplatePost' => 'Assignment %d changed to %d from %s',
            'ConfigMessage_admin_SetSmsTemplateadd' => 'Assignment %d added',
        ];
        foreach ([11, 12] as $id) {
            DB::table('message_template')->insert([
                'id' => $id, 'sms_operator' => 'syntheticsms', 'range_type' => 1, 'title' => 'Template '.$id,
            ]);
        }
        DB::table('message_template_link')->insert([
            'sms_operator' => 'syntheticsms', 'range_type' => 1, 'type' => 28, 'sms_temp_id' => 11,
        ]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/config_message/set_sms_post', [
            'range_type' => 1, 'sms_operator_global' => 'SyntheticSMS', 'shd_allow_sms_send_global' => 1,
            'uncertify_reminder' => [12, 1], 'binding_remind' => [11, 0], 'send_code' => [0, 1],
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('message_template_link', ['type' => 28, 'sms_temp_id' => 12, 'is_use' => 1]);
        $this->assertDatabaseHas('message_template_link', ['type' => 39, 'sms_temp_id' => 11, 'is_use' => 0]);
        $this->assertDatabaseMissing('message_template_link', ['type' => 8]);
        $this->assertSame(2, DB::table('activity_log')->where('description', 'like', '%Assignment%')->count());

        $response = $this->getJson('/admin/config_message/set_sms?range_type=1')
            ->assertOk()->assertJsonPath('sms_setting.sms_operator_global', 'syntheticsms')
            ->assertJsonPath('sms_setting.shd_allow_sms_send_global', 1);
        $this->assertEquals([
            'uncertify_reminder' => 12, 'binding_remind' => 11,
        ], array_column($response->json('select_temp'), 'sms_temp_id', 'type'));
    }

    public function test_oauth_list_is_a_successful_empty_array_when_no_plugin_directories_exist(): void
    {
        $this->setOauthModule('synthetic_missing_oauth');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
    }

    public function test_oauth_list_is_empty_when_all_discovered_plugins_are_unavailable(): void
    {
        $module = 'synthetic_filtered_oauth';
        mkdir($this->pluginRoot.'/'.$module.'/MissingPlugin', 0700, true);
        $this->setOauthModule($module);
        DB::table('plugin')->insert(['name' => 'MissingPlugin', 'title' => 'Unavailable plugin', 'module' => $module]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
        $this->assertSame(1, DB::table('plugin')->count());
    }

    public function test_oauth_configuration_exposes_passkey_without_installed_plugins(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth/config')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.dirName', 'passkey')->assertJsonPath('data.0.builtin', true);
    }

    public function test_oauth_configuration_remains_a_json_list_after_skipping_an_unavailable_plugin(): void
    {
        class_alias(EmptyListOauthFixture::class, 'oauth\\synthetic_oauth\\SyntheticOauth');
        DB::table('plugin')->insert([
            ['name' => 'MissingPlugin', 'title' => 'Unavailable', 'module' => 'oauth', 'config' => '{}'],
            ['name' => 'SyntheticOauth', 'title' => 'Synthetic OAuth', 'module' => 'oauth', 'config' => '{"app_id":"synthetic-id"}'],
        ]);
        $this->app->make(OauthController::class)->domain = 'https://example.invalid';

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth/config')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.dirName', 'passkey')
            ->assertJsonPath('data.0.dirName', 'SyntheticOauth')
            ->assertJsonPath('data.0.config.0.value', 'synthetic-id')
            ->assertJsonPath('data.0.callback_url', '回调地址：https://example.invalid/oauth/callback/SyntheticOauth');
        $this->assertSame(2, DB::table('plugin')->count());
    }

    public function test_plugin_list_routes_still_require_an_admin_session(): void
    {
        foreach (['/admin/config_message/set_sms', '/admin/oauth', '/admin/oauth/config'] as $url) {
            $this->getJson($url.'?admin_id=1&uid=1')->assertOk()->assertJsonPath('status', 405);
        }
    }

    public function test_builtin_passkey_saves_independent_runtime_policy_switches(): void
    {
        $policy = app(AlternativeLoginPolicy::class);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/oauth')
            ->assertJsonFragment(['dirName' => 'passkey', 'status' => 0]);
        foreach ([[1, 0], [0, 1]] as [$client, $admin]) {
            $this->postJson('/admin/oauth/config_post', ['dirName' => 'passkey', 'app' => [
                'client_passkey_login' => $client, 'admin_passkey_login' => $admin,
            ]])->assertJsonPath('status', 200);
            $this->assertSame((bool) $client, $policy->enabled('client', 'passkey'));
            $this->assertSame((bool) $admin, $policy->enabled('admin', 'passkey'));
        }
        $this->postJson('/admin/oauth/config_post', ['dirName' => 'passkey', 'app' => [
            'client_passkey_login' => 1, 'admin_passkey_login' => 2,
        ]])->assertJsonPath('status', 400);
        $this->assertFalse($policy->enabled('client', 'passkey'));
        $this->assertTrue($policy->enabled('admin', 'passkey'));
        $this->assertDatabaseCount('plugin', 0);
    }

    public function test_oauth_admin_login_is_opt_in_and_requires_an_active_configured_driver(): void
    {
        $plugins = app(LoginPlugins::class);
        $credentials = ['appid' => 'example-app', 'appSecret' => 'example-secret'];
        DB::table('plugin')->insert(['module' => 'oauth', 'name' => 'weixin', 'title' => '微信',
            'config' => json_encode($credentials)]);
        $this->assertSame([], $plugins->adminProviders());
        $payload = ['dirName' => 'weixin', 'admin_login_enabled' => 1, 'app' => ['appid' => 'example-app']];
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/oauth/config_post', $payload)->assertJsonPath('status', 400);
        $this->assertSame($credentials, json_decode(DB::table('plugin')->value('config'), true));
        $payload['app'] = $credentials;
        $this->postJson('/admin/oauth/config_post', $payload)->assertJsonPath('status', 200);
        $this->assertSame(['weixin'], $plugins->adminProviders());
        $this->assertSame($credentials, $plugins->credentials('weixin'));
        $this->getJson('/admin/oauth')->assertJsonMissingPath('data.0.config')->assertDontSee('example-secret');
        $this->postJson('/admin/oauth/suspend', ['dirName' => 'weixin'])->assertJsonPath('status', 200);
        $this->assertSame([], $plugins->adminProviders());
        $this->postJson('/admin/oauth/suspend', ['dirName' => 'weixin'])->assertJsonPath('status', 200);
        $payload['admin_login_enabled'] = 0;
        $this->postJson('/admin/oauth/config_post', $payload)->assertJsonPath('status', 200);
        $this->assertSame([], $plugins->adminProviders());
        $this->assertSame($credentials, json_decode(DB::table('plugin')->value('config'), true));
    }

    public function test_retired_oauth_providers_stay_unavailable_with_old_files_and_settings(): void
    {
        foreach (['qq', 'weibo'] as $provider) {
            mkdir($this->pluginRoot.'/oauth/'.$provider, 0700, true);
            class_alias(EmptyListOauthFixture::class, "oauth\\{$provider}\\{$provider}");
            DB::table('plugin')->insert([
                'name' => $provider, 'title' => $provider, 'module' => 'oauth', 'status' => 1,
                'config' => '{"client_id":"fixture","client_secret":"fixture","_admin_login_enabled":1}',
            ]);
        }

        app(DriverLifecycleData::class)->ensure();
        DB::table('plugin')->whereIn('name', ['qq', 'weibo'])->update(['status' => 1]);

        $this->withSession(['ADMIN_ID' => 1]);
        foreach (['/admin/oauth', '/admin/oauth/config'] as $url) {
            $this->getJson($url)->assertJsonPath('status', 200)
                ->assertJsonMissing(['dirName' => 'qq'])->assertJsonMissing(['dirName' => 'weibo']);
        }
        foreach (['qq', 'weibo'] as $provider) {
            foreach (['active', 'suspend', 'config_post'] as $action) {
                $this->postJson('/admin/oauth/'.$action, ['dirName' => $provider])->assertJsonPath('status', 400);
            }
        }
        $this->assertSame([], app(LoginPlugins::class)->adminProviders());
        $this->assertDatabaseCount('plugin', 2);
    }

    public function test_oauth_settings_require_the_existing_admin_permissions(): void
    {
        Schema::create('role', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('status');
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->integer('role_id');
            $table->integer('user_id');
        });
        Schema::create('auth_access', function (Blueprint $table) {
            $table->integer('role_id');
            $table->integer('rule_id');
        });
        Schema::create('auth_rule', function (Blueprint $table) {
            $table->integer('id');
            $table->string('name');
            $table->string('app');
            $table->string('type');
            $table->integer('status');
        });
        DB::table('user')->insert(['id' => 2]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 2, 'user_id' => 2]);
        DB::table('auth_rule')->insert(['id' => 1, 'status' => 1, 'app' => 'admin',
            'type' => 'admin_url', 'name' => 'app\\admin\\controller\\oauthcontroller::listing']);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 1]);
        $this->withSession(['ADMIN_ID' => 2])->getJson('/admin/oauth')->assertJsonPath('status', 200);
        $this->getJson('/admin/oauth/config?admin_id=1')->assertJsonPath('status', 401);
        $this->postJson('/admin/oauth/config_post', ['dirName' => 'passkey', 'admin_id' => 1, 'app' => [
            'client_passkey_login' => 1, 'admin_passkey_login' => 1,
        ]])->assertJsonPath('status', 401);
        $this->assertFalse(app(AlternativeLoginPolicy::class)->enabled('admin', 'passkey'));
    }

    private function setOauthModule(string $module): void
    {
        (new \ReflectionProperty(OauthController::class, 'modules'))
            ->setValue($this->app->make(OauthController::class), $module);
    }

    private function mockSmsDiscovery(array $plugins): void
    {
        // Only plugin discovery is replaced: real region filtering, queries,
        // middleware and response helpers run without SDKs or update requests.
        Mockery::mock('overload:app\\admin\\model\\PluginModel')
            ->shouldReceive('getList')->once()->with('sms')->andReturn($plugins);
    }

    private function smsPlugin(array $types): array
    {
        return ['name' => 'SyntheticSms', 'title' => 'Synthetic SMS', 'status' => 1, 'sms_type' => $types];
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->string('user_login')->default('fixture-admin');
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('message_template', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sms_operator');
            $table->integer('range_type');
            $table->string('title');
        });
        Schema::create('message_template_link', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('is_use')->default(0);
            $table->string('sms_operator');
            $table->integer('range_type');
            $table->integer('type');
            $table->integer('sms_temp_id');
        });
        Schema::create('activity_log', function (Blueprint $table) {
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->string('sessionid');
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'title', 'module', 'config'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('order')->default(0);
            $table->integer('status')->default(1);
        });
    }
}

class EmptyListOauthFixture
{
    public function config(): array
    {
        return [['name' => 'app_id', 'type' => 'text', 'desc' => 'Synthetic application ID']];
    }
}
