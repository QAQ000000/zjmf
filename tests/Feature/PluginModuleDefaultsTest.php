<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PluginController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\PluginDefaults\Calls;
use Tests\TestCase;
use think\Request as ThinkRequest;

class PluginModuleDefaultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Check isolation before creating tables or sending lifecycle requests.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        require_once __DIR__.'/../Fixtures/plugin_defaults.php';
        Calls::reset();
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-defaults-admin']);
        foreach ([
            'sms_operator' => 'codexdefaultssms',
            'sms_operator_global' => 'codexdefaultssms',
            'email_operator' => 'codexdefaultsmail',
            'cookie_clientarea_nmae' => 'synthetic-plugin-defaults',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        // Use the real middleware, actions, plugin model and helpers. Only omit
        // unrelated admin constructor hooks; every POST still needs ADMIN_ID.
        $controller = (new \ReflectionClass(PluginController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $controller->lang = [
            'Plugin_admin_plToggle_open' => 'Enabled plugin %s',
            'Plugin_admin_plToggle_close' => 'Disabled plugin %s',
        ];
        $this->app->instance(PluginController::class, $controller);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        Calls::reset();
        parent::tearDown();
    }

    public static function gatewayActions(): array
    {
        return [
            'disable replaces the selected gateway' => ['pl_toggle'],
            'uninstall remembers the gateway name before deletion' => ['pl_uninstall'],
        ];
    }

    #[DataProvider('gatewayActions')]
    public function test_gateway_default_is_a_plugin_id_and_replaces_only_matching_clients(string $action): void
    {
        $this->seedPlugin('gateways', 'Codexdefaultsgateway', 10);
        $this->seedPlugin('gateways', 'Codexdefaultsgatewaynext', 20);
        $this->seedClients('Codexdefaultsgateway');
        $payload = ['id' => 10, 'default' => '20'];
        if ($action === 'pl_toggle') {
            $payload['disable'] = 'disable';
        }

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/'.$action, $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame([
            101 => 'Codexdefaultsgatewaynext', 102 => 'Codexdefaultsgatewaynext',
            103 => 'UnrelatedGateway', 104 => '',
        ], $this->clientDefaults());
        $this->assertSame(1, DB::table('plugin')->where('id', 20)->value('status'));
        if ($action === 'pl_toggle') {
            $this->assertSame(0, DB::table('plugin')->where('id', 10)->value('status'));
            $this->assertSame(0, DB::table('hook_plugin')->where('plugin', 'Codexdefaultsgateway')->value('status'));
            $this->assertSame([], Calls::$uninstalls);
        } else {
            $this->assertFalse(DB::table('plugin')->where('id', 10)->exists());
            $this->assertFalse(DB::table('hook_plugin')->where('plugin', 'Codexdefaultsgateway')->exists());
            $this->assertFalse(DB::table('nav')->where('plugin', 'Codexdefaultsgateway')->exists());
            $this->assertSame(['gateways'], Calls::$uninstalls);
        }
    }

    public static function nonPaymentModules(): array
    {
        return [
            'addons does not send a replacement default' => ['addons', 'Codexdefaultsaddon', null],
            'SMS replacement is a name' => ['sms', 'Codexdefaultssms', 'CodexDefaultsNextSms'],
            'mail replacement is a name' => ['mail', 'Codexdefaultsmail', 'CodexDefaultsNextMail'],
        ];
    }

    #[DataProvider('nonPaymentModules')]
    public function test_disabling_other_modules_preserves_gateway_defaults_and_uses_string_operator_names(
        string $module, string $name, ?string $replacement
    ): void {
        $this->seedPlugin($module, $name, 10);
        if ($replacement !== null) {
            $this->seedPlugin($module, $replacement, 20);
        }
        // A matching name detects accidental cross-module gateway updates.
        $this->seedClients($name);
        $before = $this->clientDefaults();
        $payload = ['id' => 10, 'disable' => 'disable'];
        if ($replacement !== null) {
            $payload['default'] = $replacement;
        }

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_toggle', $payload)
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame($before, $this->clientDefaults());
        $this->assertSame(0, DB::table('plugin')->where('id', 10)->value('status'));
        $this->assertSame(0, DB::table('hook_plugin')->where('plugin', $name)->value('status'));
        $this->assertSame($module === 'sms' ? strtolower($replacement) : 'codexdefaultssms', $this->setting('sms_operator'));
        $this->assertSame($module === 'sms' ? strtolower($replacement) : 'codexdefaultssms', $this->setting('sms_operator_global'));
        $this->assertSame($module === 'mail' ? strtolower($replacement) : 'codexdefaultsmail', $this->setting('email_operator'));
    }

    public static function smsTemplateDeletion(): array
    {
        return [
            'delete every domestic and global template' => [true],
            'retain templates when deletion is not selected' => [false],
        ];
    }

    #[DataProvider('smsTemplateDeletion')]
    public function test_sms_uninstall_saves_the_named_default_and_deletes_each_selected_template(bool $delete): void
    {
        $this->seedPlugin('sms', 'Codexdefaultssms', 10);
        $this->seedPlugin('sms', 'CodexDefaultsNextSms', 20);
        $this->seedClients('Codexdefaultssms');
        $before = $this->clientDefaults();
        foreach ([[1, 'cn-one', 0], [2, 'global-one', 1], [3, 'cn-two', 0]] as [$id, $templateId, $range]) {
            DB::table('message_template')->insert([
                'id' => $id, 'sms_operator' => 'codexdefaultssms',
                'template_id' => $templateId, 'range_type' => $range,
            ]);
            DB::table('message_template_link')->insert(['id' => $id, 'sms_temp_id' => $id, 'sms_operator' => 'codexdefaultssms']);
        }
        DB::table('message_template')->insert([
            'id' => 9, 'sms_operator' => 'unrelatedsms', 'template_id' => 'untouched', 'range_type' => 0,
        ]);
        DB::table('message_template_link')->insert(['id' => 9, 'sms_temp_id' => 9, 'sms_operator' => 'unrelatedsms']);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_uninstall', [
            'id' => 10, 'module' => 'sms', 'sms_default_send_name' => 'CodexDefaultsNextSms',
            'sms_delete_template' => $delete ? '1' : '0',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('codexdefaultsnextsms', $this->setting('sms_operator'));
        $this->assertFalse(DB::table('configuration')->where('setting', 'smg_operator')->exists());
        $this->assertSame($before, $this->clientDefaults());
        $this->assertFalse(DB::table('plugin')->where('id', 10)->exists());
        $this->assertTrue(DB::table('plugin')->where('id', 20)->exists());
        $this->assertSame(['sms'], Calls::$uninstalls);
        $this->assertSame($delete ? 0 : 3, DB::table('message_template')->where('sms_operator', 'codexdefaultssms')->count());
        $this->assertSame($delete ? 0 : 3, DB::table('message_template_link')->where('sms_operator', 'codexdefaultssms')->count());
        $this->assertTrue(DB::table('message_template')->where('id', 9)->exists());
        $this->assertTrue(DB::table('message_template_link')->where('id', 9)->exists());
        $expectedCalls = $delete ? [
            ['cn', ['config' => ['synthetic_token' => 'fixture-only'], 'template_id' => 'cn-one']],
            ['global', ['config' => ['synthetic_token' => 'fixture-only'], 'template_id' => 'global-one']],
            ['cn', ['config' => ['synthetic_token' => 'fixture-only'], 'template_id' => 'cn-two']],
        ] : [];
        $this->assertEqualsCanonicalizing($expectedCalls, Calls::$templates);
    }

    public function test_mail_uninstall_saves_the_named_default_without_changing_gateway_defaults(): void
    {
        $this->seedPlugin('mail', 'Codexdefaultsmail', 10);
        $this->seedPlugin('mail', 'CodexDefaultsNextMail', 20);
        $this->seedClients('Codexdefaultsmail');
        $before = $this->clientDefaults();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_uninstall', [
            'id' => 10, 'module' => 'mail', 'mail_default_send_name' => 'CodexDefaultsNextMail',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('codexdefaultsnextmail', $this->setting('email_operator'));
        $this->assertSame($before, $this->clientDefaults());
        $this->assertFalse(DB::table('plugin')->where('id', 10)->exists());
        $this->assertSame(['mail'], Calls::$uninstalls);
    }

    public function test_actual_aliyun_mail_plugin_can_install_disable_enable_and_uninstall_with_a_named_default(): void
    {
        // Alimail's inspected install()/uninstall() only return true. Its SDK is
        // used exclusively by send(), which this lifecycle never calls.
        $this->assertSame(public_path('plugins'), config('zjmf.paths.plugins'));
        $this->seedPlugin('mail', 'Smtp', 20);
        $this->seedClients('Alimail');
        $before = $this->clientDefaults();
        $defaultConfig = [
            'accessKeyId' => '', 'accessKeySecret' => '', 'accountName' => '', 'fromAlias' => '',
        ];

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_install', [
            'name' => 'Alimail', 'module' => 'mail', 'mail_default_send' => '1',
        ])->assertOk()->assertJsonPath('status', 200);
        $plugin = DB::table('plugin')->where('name', 'Alimail')->sole();
        $this->assertSame('阿里云', $plugin->title);
        $this->assertSame('mail', $plugin->module);
        $this->assertSame(1, $plugin->status);
        $this->assertSame($defaultConfig, json_decode($plugin->config, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('alimail', $this->setting('email_operator'));
        $this->assertSame($before, $this->clientDefaults());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_toggle', [
            'id' => $plugin->id, 'disable' => 'disable', 'default' => 'Smtp',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(0, DB::table('plugin')->where('id', $plugin->id)->value('status'));
        $this->assertSame('smtp', $this->setting('email_operator'));
        $this->assertSame($before, $this->clientDefaults());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_toggle', [
            'id' => $plugin->id, 'enable' => 'enable',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(1, DB::table('plugin')->where('id', $plugin->id)->value('status'));
        $this->assertSame('smtp', $this->setting('email_operator'));

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_uninstall', [
            'id' => $plugin->id, 'module' => 'mail', 'mail_default_send_name' => 'Smtp',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertFalse(DB::table('plugin')->where('id', $plugin->id)->exists());
        $this->assertFalse(DB::table('hook_plugin')->where('plugin', 'Alimail')->exists());
        $this->assertSame('smtp', $this->setting('email_operator'));
        $this->assertSame(1, DB::table('plugin')->where('id', 20)->value('status'));
        $this->assertSame($before, $this->clientDefaults());
    }

    private function seedPlugin(string $module, string $name, int $id): void
    {
        DB::table('plugin')->insert([
            'id' => $id, 'module' => $module, 'name' => $name, 'title' => 'Synthetic '.$module.' plugin',
            'config' => json_encode(['synthetic_token' => 'fixture-only']),
        ]);
        DB::table('hook_plugin')->insert(['plugin' => $name, 'module' => $module, 'hook' => 'synthetic_defaults_hook']);
        DB::table('nav')->insert(['plugin' => $name]);
    }

    private function seedClients(string $source): void
    {
        foreach ([101 => $source, 102 => $source, 103 => 'UnrelatedGateway', 104 => ''] as $id => $defaultgateway) {
            DB::table('clients')->insert(compact('id', 'defaultgateway'));
        }
    }

    private function clientDefaults(): array
    {
        return DB::table('clients')->orderBy('id')->pluck('defaultgateway', 'id')->all();
    }

    private function setting(string $name): mixed
    {
        return DB::table('configuration')->where('setting', $name)->value('value');
    }

    private function createTables(): void
    {
        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            foreach (['name', 'module', 'title', 'url', 'author_url', 'author', 'version', 'description', 'hooks'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('order')->default(0);
            $table->integer('has_admin')->default(0);
            $table->text('config')->default('{}');
        });
        Schema::create('hook', function (Blueprint $table) {
            $table->increments('id');
            $table->string('hook');
        });
        Schema::create('hook_plugin', function (Blueprint $table) {
            $table->increments('id');
            $table->string('hook');
            $table->string('plugin');
            $table->string('module')->default('addons');
            $table->integer('status')->default(1);
            $table->integer('list_order')->default(10000);
        });
        Schema::create('nav', function (Blueprint $table) {
            $table->increments('id');
            $table->string('plugin');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('username')->default('synthetic-client');
            $table->string('defaultgateway')->default('');
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting')->unique();
            $table->text('value')->default('');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('options', function (Blueprint $table) {
            $table->increments('id');
            $table->string('option_name');
            $table->text('option_value');
        });
        Schema::create('message_template', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('sms_operator');
            $table->string('template_id');
            $table->integer('range_type');
        });
        Schema::create('message_template_link', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('sms_temp_id');
            $table->string('sms_operator');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login')->default('synthetic-admin');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['user', 'usertype', 'description', 'ipaddr'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['uid', 'create_time', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid')->default('');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }
}
