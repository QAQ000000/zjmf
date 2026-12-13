<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

trait AdminLoginMenuFixture
{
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
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->string('name');
        });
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

    private function prepareMigrationDependencies(): void
    {
        DB::table('auth_rule')->insert([
            ['id' => 30, 'pid' => 0, 'name' => 'config', 'title' => '系统设置', 'url' => null, 'is_display' => 1],
            ['id' => 31, 'pid' => 30, 'name' => 'app\\admin\\controller\\SystemController::getInfo',
                'title' => '系统信息', 'url' => '/system-message', 'is_display' => 1],
        ]);
        Schema::create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('refund')->default(0);
        });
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
        Schema::create('certifi_log', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('productid')->default(0);
        });
        Schema::create('products', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('dcim_buy_record', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoiceid')->default(0);
            $table->integer('status')->default(0);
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
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['admin_username', 'ipaddress', 'sessionid', 'port'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['logintime', 'lastvisit', 'logouttime'] as $field) {
                $table->integer($field)->default(0);
            }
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
            foreach (['name', 'title', 'app', 'type'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('url')->nullable();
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
            $table->integer('type')->default(1);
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
