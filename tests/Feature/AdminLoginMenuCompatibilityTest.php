<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AdminLoginMenuCompatibilityTest extends TestCase
{
    private const PASSWORD = 'Synthetic-admin-password-2026';

    private array $settings = [
        'update_last_version' => '3.5.8',
        'certification_compatible_old' => '1',
        'updatebates' => '1',
        'updatepromobates' => '1',
        'change_product_cycle_to_recurring' => '1',
        'second_verify_action_admin' => 'login',
        'domain' => 'https://admin.example.test',
    ];

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        DB::connection()->setTablePrefix('shd_');
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();
        config(['database.authcode' => 'synthetic-admin-authcode']);
        $_SERVER['HTTP_HOST'] = 'synthetic.idcsmart.com';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.9';
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';

        foreach ([233, 241, 261, 266, 278, 288, 296, 306, 320, 323, 324, 330, 334] as $version) {
            $this->settings['update_version_'.$version] = '1';
        }
    }

    public function test_admin_created_by_cli_receives_seeded_menus_from_a_fresh_schema(): void
    {
        $this->createSchema('options', withMenuMetadata: false);
        $this->seedMenuRules(withMenuMetadata: false);
        $this->assertFalse(Schema::hasColumn('auth_rule', 'order'));
        $this->assertFalse(Schema::hasColumn('auth_rule', 'language_map'));
        DB::table('configuration')->insert(['setting' => 'system_install_last', 'value' => '1']);
        DB::table('menus')->insert(['id' => 53, 'name' => '默认导航', 'type' => 1]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 53]);

        $this->installFreshAdmin();
        $this->assertTrue(Schema::hasColumn('auth_rule', 'order'));
        $this->assertTrue(Schema::hasColumn('auth_rule', 'language_map'));
        $this->assertDatabaseMissing('configuration', ['setting' => 'system_install_last']);
        $this->assertDatabaseHas('menus', ['id' => 53, 'name' => '默认导航', 'type' => 1]);
        $this->assertDatabaseHas('menu_active', ['type' => 'client', 'menuid' => 53]);
        $this->assertDatabaseHas('role_user', ['role_id' => 1, 'user_id' => 1]);
        $this->assertDatabaseHas('role', ['id' => 1, 'auth_role' => '10,11,12,13,20,21']);

        $login = $this->login('fresh-admin');
        $this->assertSame([10, 11, 20, 21], $this->ruleIds($login->json('data.rule')));
        $login->assertJsonPath('data.rule.0.url', '/customer-list')
            ->assertJsonPath('data.rule.0.list.0.title', '客户列表');

        $navigation = $this->getJson('/admin/system/systemauthrulelanguage?languagesys=EN');
        $navigation->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.list.0.title', '客户列表');
        $this->assertSame([10, 11, 20, 21], $this->ruleIds($navigation->json('data')));
    }

    public function test_migrated_database_keeps_assigned_menus_and_button_permissions(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        DB::table('auth_rule')->where('id', 10)->update(['order' => 5]);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->assertDatabaseHas('auth_rule', ['id' => 10, 'order' => 5]);
        $this->assertDatabaseHas('auth_rule', ['id' => 11, 'language_map' => '{"EN":"Customers"}']);

        $restricted = $this->login('old-support');
        $this->assertSame([10, 11], $this->ruleIds($restricted->json('data.rule')));
        $restricted->assertJsonPath('data.rule.0.list.0.title', 'Customers');

        $this->app['session.store']->flush();
        $super = $this->login('old-admin');
        $this->assertSame([20, 21, 10, 11], $this->ruleIds($super->json('data.rule')));
        $this->getJson('/admin/system/systemauthrulelanguage?languagesys=CN')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.1.list.0.title', '客户列表');

        $permissions = $this->getJson('/admin/rbac/3')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('user.0.user_login', 'old-support');

        $this->assertEqualsCanonicalizing([10, 11, 12], $permissions->json('auth_select'));
        $this->assertEqualsCanonicalizing([10, 11, 12, 13, 20, 21], $this->ruleIds($permissions->json('auths'), 'sublevel'));
        $this->assertDatabaseHas('role', ['id' => 3, 'auth_role' => '10,11,12']);
        $this->assertSame([10, 11, 12], DB::table('auth_access')->where('role_id', 3)
            ->orderBy('rule_id')->pluck('rule_id')->all());
    }

    public function test_login_and_login_page_work_with_pending_historical_updates(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->seedPluginRules();
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('message');
        });
        $pending = ['update_version_320', 'update_version_323', 'update_version_330'];
        DB::table('configuration')->whereIn('setting', $pending)->delete();

        $login = $this->withHeader('Host', 'request-host.example.test')->login('old-support');
        $this->assertSame([10, 11], $this->ruleIds($login->json('data.rule')));
        $this->getJson('/admin/login_page')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.second_verify_action_admin', ['login']);
        $this->assertFalse(DB::table('configuration')->whereIn('setting', $pending)->exists());
        $this->assertDatabaseHas('role', ['id' => 3, 'auth_role' => '10,11,12']);
        $this->assertSame(['https://previous.example.test/plugins', 'https://previous.example.test/plugins'],
            DB::table('auth_rule')->whereIn('id', [2041, 2042])->orderBy('id')->pluck('url')->all());
    }

    public static function historicalDiscountStates(): array
    {
        return [
            'conversion pending' => [false, 20, 15],
            'old combined conversion already ran' => [true, 80, 85],
        ];
    }

    #[DataProvider('historicalDiscountStates')]
    public function test_explicit_maintenance_keeps_old_grants_and_applies_pending_pricing_conversion_once(
        bool $discountConverted,
        int $discount,
        int $promotion
    ): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->seedPluginRules();
        DB::table('configuration')->where('setting', 'updatebates')->update(['value' => $discountConverted ? '1' : '0']);
        DB::table('configuration')->where('setting', 'updatepromobates')->delete();
        Schema::create('user_product_bates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('type');
            $table->integer('bates');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('value');
        });
        DB::table('user_product_bates')->insert([
            ['id' => 1, 'type' => 1, 'bates' => $discount],
            ['id' => 2, 'type' => 2, 'bates' => 25],
        ]);
        DB::table('promo_code')->insert([
            ['id' => 1, 'type' => 'percent', 'value' => $promotion],
            ['id' => 2, 'type' => 'fixed', 'value' => 30],
        ]);
        DB::table('menus')->insert([
            ['id' => 17, 'name' => '自定义导航', 'type' => 1],
            ['id' => 53, 'name' => '默认导航', 'type' => 1],
        ]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 17]);
        $originalGrants = DB::table('auth_access')->orderBy('rule_id')->get()->all();

        for ($run = 0; $run < 2; $run++) {
            $exitCode = Artisan::call('zjmf:apply-legacy-login-updates');
            $this->assertSame(0, $exitCode, Artisan::output());
            $this->assertSame([80, 25], DB::table('user_product_bates')->orderBy('id')->pluck('bates')->all());
            $this->assertSame([85, 30], DB::table('promo_code')->orderBy('id')->pluck('value')->all());
            $this->assertDatabaseHas('configuration', ['setting' => 'updatebates', 'value' => '1']);
            $this->assertDatabaseHas('configuration', ['setting' => 'updatepromobates', 'value' => '1']);
            $this->assertSame(['https://admin.example.test/admin/plugins', 'https://admin.example.test/admin/plugins'],
                DB::table('auth_rule')->whereIn('id', [2041, 2042])->orderBy('id')->pluck('url')->all());
            $this->assertSame([17, 53], DB::table('menus')->orderBy('id')->pluck('id')->all());
            $this->assertDatabaseHas('menu_active', ['type' => 'client', 'menuid' => 17]);
            $this->assertEquals($originalGrants, DB::table('auth_access')->orderBy('rule_id')->get()->all());
        }

        $this->assertSame([10, 11], $this->ruleIds($this->login('old-support')->json('data.rule')));
    }

    private function login(string $username): TestResponse
    {
        $response = $this->postJson('/admin/login', [
            'username' => $username, 'password' => self::PASSWORD, 'captcha' => '',
        ]);
        $response->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.user.user_login', $username);
        $id = DB::table('user')->where('user_login', $username)->value('id');
        $this->assertSame($id, session('ADMIN_ID'));
        $this->assertDatabaseHas('user_token', ['user_id' => $id, 'token' => session('token')]);

        return $response;
    }

    private function installFreshAdmin(): void
    {
        $base = $this->app->basePath();
        $databasePath = database_path();
        $isolatedBase = sys_get_temp_dir().'/zjmf-admin-login-'.bin2hex(random_bytes(8));
        File::makeDirectory($isolatedBase);
        $this->app->setBasePath($isolatedBase);
        $this->app->useDatabasePath($databasePath);
        try {
            $this->assertSame(0, Artisan::call('zjmf:install', [
                '--admin' => 'fresh-admin',
                '--password' => self::PASSWORD,
                '--email' => 'fresh-admin@example.test',
                '--no-interaction' => true,
            ]), Artisan::output());
            $this->assertFileExists($isolatedBase.'/data/install.lock');
        } finally {
            $this->app->setBasePath($base);
            $this->app->useDatabasePath($databasePath);
            File::deleteDirectory($isolatedBase);
        }
    }

    private function seedMenuRules(bool $withMenuMetadata = true): void
    {
        foreach ([
            [10, 0, 'clients', '客户', '', 1, ''],
            [11, 10, 'app\\admin\\controller\\UserManageController::clientList', '客户列表', '/customer-list', 1, '{"EN":"Customers"}'],
            [12, 11, 'app\\admin\\controller\\UserManageController::edit', '编辑客户', '', 0, ''],
            [13, 11, 'app\\admin\\controller\\UserManageController::delete', '删除客户', '', 0, ''],
            [20, 0, 'finance', '财务', '', 1, ''],
            [21, 20, 'app\\admin\\controller\\InvoiceController::invoiceList', '账单列表', '/bill-management', 1, ''],
        ] as [$id, $pid, $name, $title, $url, $display, $languageMap]) {
            $rule = [
                'id' => $id, 'pid' => $pid, 'name' => $name, 'title' => $title, 'url' => $url,
                'is_display' => $display,
            ];
            if ($withMenuMetadata) {
                $rule['language_map'] = $languageMap;
            }
            DB::table('auth_rule')->insert($rule);
        }
    }

    private function seedOldAdmins(): void
    {
        DB::table('role')->insert([
            ['id' => 1, 'name' => 'Old administrator', 'auth_role' => '10,11,12,13,20,21'],
            ['id' => 3, 'name' => 'Support', 'auth_role' => '10,11,12'],
        ]);
        foreach ([1 => ['old-admin', 1], 7 => ['old-support', 3]] as $id => [$login, $role]) {
            DB::table('user')->insert([
                'id' => $id, 'user_login' => $login, 'user_nickname' => $login, 'user_email' => $login.'@example.test',
                'user_pass' => cmf_password(self::PASSWORD), 'language' => 'EN',
            ]);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $role]);
        }
        foreach (DB::table('auth_rule')->whereIn('id', [10, 11, 12])->get() as $rule) {
            DB::table('auth_access')->insert([
                'role_id' => 3, 'rule_id' => $rule->id, 'rule_name' => $rule->name,
            ]);
        }
    }

    private function seedPluginRules(): void
    {
        foreach ([2041 => 'index', 2042 => 'details'] as $id => $action) {
            DB::table('auth_rule')->insert([
                'id' => $id, 'pid' => 0, 'name' => 'app\\admin\\controller\\ViewPluginsController::'.$action,
                'title' => '插件中心', 'url' => 'https://previous.example.test/plugins',
                'is_display' => 0, 'language_map' => '',
            ]);
        }
    }

    private function ruleIds(array $rules, string $children = 'list'): array
    {
        $ids = [];
        foreach ($rules as $rule) {
            $ids[] = $rule['id'];
            array_push($ids, ...$this->ruleIds($rule[$children] ?? [], $children));
        }

        return $ids;
    }

    private function createSchema(string $optionsTable, bool $withMenuMetadata = true): void
    {
        Schema::create($optionsTable, function (Blueprint $table): void {
            $table->increments('id');
            $table->string('option_name');
            $table->text('option_value');
            $table->integer('autoload')->default(1);
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('aff_refund');
        });
        foreach ($this->settings as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['user_login', 'user_email', 'user_pass', 'user_nickname', 'language', 'last_login_ip'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['user_type', 'user_status'] as $column) {
                $table->integer($column)->default(1);
            }
            foreach (['create_time', 'last_login_time', 'last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('user_token', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
            $table->integer('expire_time');
            $table->integer('create_time');
        });
        Schema::create('user_tastes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->text('preferences');
        });
        Schema::create('role', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('remark')->default('');
            $table->string('auth_role')->default('');
            $table->integer('status')->default(1);
            foreach (['parent_id', 'create_time', 'update_time', 'list_order'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('auth_rule', function (Blueprint $table) use ($withMenuMetadata): void {
            $table->increments('id');
            $table->integer('pid');
            $table->integer('status')->default(1);
            $table->integer('is_display');
            foreach (['name', 'title', 'url'] as $column) {
                $table->string($column);
            }
            if ($withMenuMetadata) {
                $table->integer('order')->default(0);
                $table->text('language_map')->nullable();
            }
        });
        Schema::create('auth_access', function (Blueprint $table): void {
            $table->integer('role_id');
            $table->integer('rule_id');
            $table->string('rule_name');
        });
        Schema::create('blacklist', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->integer('create_time');
            $table->integer('ip');
        });
        Schema::create('message_template', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('sms_operator');
        });
        DB::table('message_template')->insert(['sms_operator' => 'smsbao']);
        Schema::create('product_first_groups', fn (Blueprint $table) => $table->increments('id'));
        DB::table('product_first_groups')->insert(['id' => 1]);
        Schema::create('menus', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('type');
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type')->primary();
            $table->integer('menuid');
        });
    }
}
