<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigGeneralController;
use App\Http\Controllers\Admin\MenusController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\UserManageController;
use App\Services\Logic\AdminClientService;
use App\Services\Logic\AdminProductCatalog;
use App\Services\Logic\AdminProductEditor;
use App\Services\Logic\AdminProductWriter;
use App\Services\Logic\Product;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminWriteConsistencyTest extends TestCase
{
    private array $events = [];
    private array $originalCookies;

    protected function setUp(): void
    {
        $this->originalCookies = $_COOKIE;
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('f', 32))]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->createCommonTables();

        foreach ([UserManageController::class, ProductController::class, ConfigGeneralController::class, MenusController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
            $services = match ($class) {
                UserManageController::class => ['clients' => AdminClientService::class],
                ProductController::class => [
                    'catalog' => AdminProductCatalog::class,
                    'editor' => AdminProductEditor::class,
                    'writer' => AdminProductWriter::class,
                ],
                default => [],
            };
            foreach ($services as $property => $service) {
                (new \ReflectionProperty($class, $property))->setValue($controller, $this->app->make($service));
            }
            (new \ReflectionProperty($class, 'lang'))->setValue($controller, [
                'UserManage_user_createClientPost_success' => 'Created %s %d',
                'UserManage_user_profilePost_success' => 'Updated %d %s',
                'UserManage_user_profilePost_success_home' => 'Updated',
                'UserManage_user_deleteClient_success' => 'Deleted %s %d',
                'ConfigGen_admin_postGeneral' => 'Settings %s',
                'Product_admin_delete' => 'Deleted %s %d',
            ]);
            if ($controller instanceof ConfigGeneralController) {
                (new \ReflectionProperty($class, 'validate'))->setValue($controller, new \app\admin\validate\ConfigGeneralValidate());
            }
            $this->app->instance($class, $controller);
        }
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturnUsing(function ($hook, $data): array {
            $this->events[] = [$hook, $data, DB::transactionLevel()];
            return [];
        });
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $_COOKIE = $this->originalCookies;
        }
    }

    public function test_client_creation_validates_custom_values_and_rolls_back_associated_writes(): void
    {
        $this->createClientTables();
        DB::table('nav_group')->insert(['id' => 11]);
        $payload = $this->clientPayload();
        $this->postJson('/admin/create_client_post', $payload + ['custom' => [21 => 'invalid']])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('clients');
        $this->assertDatabaseEmpty('nav_group_user');

        DB::unprepared("CREATE TRIGGER reject_custom BEFORE INSERT ON customfieldsvalues BEGIN SELECT RAISE(ABORT, 'fixture rejection'); END");
        $this->postJson('/admin/create_client_post', $payload + ['custom' => [21 => 'TEST-7']])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('clients');
        $this->assertDatabaseEmpty('nav_group_user');
        $this->assertNotContains('client_add', array_column($this->events, 0));

        DB::unprepared('DROP TRIGGER reject_custom');
        $this->postJson('/admin/create_client_post', $payload + ['custom' => [21 => 'TEST-7']])
            ->assertOk()->assertJsonPath('status', 200);
        $client = DB::table('clients')->sole();
        $this->assertSame('Fixture', $client->defaultgateway);
        $this->assertDatabaseHas('nav_group_user', ['uid' => $client->id, 'groupid' => 11]);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 21, 'relid' => $client->id, 'value' => 'TEST-7']);
        $created = collect($this->events)->firstWhere('0', 'client_add');
        $this->assertSame($client->id, $created[1]['userid']);
        $this->assertSame(0, $created[2]);
    }

    public function test_admin_theme_settings_and_menu_discovery_use_the_shipped_themes(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'clientarea_default_themes', 'value' => 'default'],
            ['setting' => 'order_page_style', 'value' => 'province'],
            ['setting' => 'themes_templates', 'value' => 'zjmf'],
        ]);
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('gid');
            $table->string('name');
            $table->string('type');
        });
        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->text('nav_list');
        });
        DB::table('products')->insert(['id' => 31, 'gid' => 1, 'name' => 'Fixture product', 'type' => 'fixture']);
        config(['product_type_tpl' => ['fixture' => 'service_cloud']]);

        $this->getJson('/admin/config_general/general')->assertOk()
            ->assertJsonPath('data.config_value.clientarea_default_themes', 'QRuser');
        $this->getJson('/admin/config_general/buy_product_page')->assertOk()
            ->assertJsonPath('data.order_page_style', 'qrccart');
        $this->assertDatabaseHas('configuration', ['setting' => 'clientarea_default_themes', 'value' => 'default']);

        foreach (['default', 'child-theme-example'] as $theme) {
            DB::table('configuration')->where('setting', 'clientarea_default_themes')->update(['value' => $theme]);
            $this->postJson('/admin/menus/getDefaultSenior', ['pIds' => '31'])->assertOk()
                ->assertJsonPath('data.templatePage', 'service_cloud');
            $this->postJson('/admin/menus/getProductList', ['m_id' => 1, 'ids' => [31]])->assertOk()
                ->assertJsonPath('data.tplList.service_cloud', 'service_cloud.tpl');
        }
        $views = sys_get_temp_dir().'/zjmf-admin-blade-themes-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($views));
        foreach (['clientarea', 'cart', 'web'] as $area) {
            \Illuminate\Support\Facades\File::ensureDirectoryExists($views.'/themes/'.$area.'/independent');
            \Illuminate\Support\Facades\File::put($views.'/themes/'.$area.'/independent/service_custom.blade.php', '<p>Independent</p>');
        }
        $this->app['view']->getFinder()->prependLocation($views);
        DB::table('configuration')->where('setting', 'clientarea_default_themes')->update(['value' => 'independent']);
        DB::table('configuration')->where('setting', 'order_page_style')->update(['value' => 'independent']);
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'independent']);
        config(['product_type_tpl' => ['fixture' => 'service_custom']]);
        $this->getJson('/admin/config_general/general')->assertOk()
            ->assertJsonPath('data.config_value.clientarea_default_themes', 'independent')
            ->assertJsonPath('data.clientarea_themes', ['QRuser', 'child-theme-example', 'independent'])
            ->assertJsonPath('data.themes_templates', ['clientareaonly', 'independent', 'zjmf']);
        foreach (['product_first_groups', 'product_groups'] as $table) {
            Schema::create($table, function (Blueprint $table): void { $table->id(); $table->string('name'); });
        }
        $this->getJson('/admin/menus/getCreateWebData')->assertOk()
            ->assertJsonPath('data.all_tpl.service_custom', 'service_custom.html');
        $this->getJson('/admin/config_general/buy_product_page')->assertOk()
            ->assertJsonPath('data.order_page_style', 'independent')
            ->assertJsonPath('data.cart_themes', ['independent', 'qrccart']);
        $this->postJson('/admin/menus/getDefaultSenior', ['pIds' => '31'])->assertOk()
            ->assertJsonPath('data.templatePage', 'service_custom');
        $this->postJson('/admin/menus/getProductList', ['m_id' => 1, 'ids' => [31]])->assertOk()
            ->assertJsonPath('data.tplList.service_custom', 'service_custom.tpl');

    }

    public function test_client_profile_rolls_back_on_custom_failure_and_keeps_existing_password(): void
    {
        $this->createClientTables();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Original', 'password' => 'original-hash']);
        $payload = ['client_id' => 7, 'custom' => [21 => 'TEST-7'], 'password' => ''] + $this->clientPayload();

        DB::unprepared("CREATE TRIGGER reject_custom BEFORE INSERT ON customfieldsvalues BEGIN SELECT RAISE(ABORT, 'fixture rejection'); END");
        $this->postJson('/admin/profile_post', $payload)->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Original', 'password' => 'original-hash']);
        $this->assertNotContains('client_edit', array_column($this->events, 0));

        DB::unprepared('DROP TRIGGER reject_custom');
        $this->postJson('/admin/profile_post', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'New customer', 'password' => 'original-hash']);
        $edited = collect($this->events)->firstWhere('0', 'client_edit');
        $this->assertSame(7, $edited[1]['userid']);
        $this->assertSame(0, $edited[2]);
    }

    public static function retainedClients(): array
    {
        return ['paid invoice' => ['Paid', 'Deleted'], 'active service' => ['Unpaid', 'Active']];
    }

    #[DataProvider('retainedClients')]
    public function test_client_deletion_retains_paid_history_and_active_services(string $invoice, string $host): void
    {
        $this->createClientTables();
        $this->createDeletionTables();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Original']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => $invoice]);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'domainstatus' => $host]);

        $this->deleteJson('/admin/delete_client/7')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7]);
        $this->assertDatabaseHas('invoices', ['id' => 71]);
        $this->assertDatabaseHas('host', ['id' => 51]);
        $this->assertNotContains('pre_client_delete', array_column($this->events, 0));
    }

    public function test_deleting_an_unused_client_cleans_owned_associations(): void
    {
        $this->createClientTables();
        $this->createDeletionTables();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Original']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7]);
        DB::table('invoice_items')->insert(['id' => 17, 'invoice_id' => 71, 'type' => 'renew']);
        DB::table('renew_cycle')->insert(['relid' => 17]);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Deleted']);
        DB::table('cancel_requests')->insert(['relid' => 51]);
        DB::table('upper_reaches_res')->insert(['hid' => 51]);
        DB::table('nav_group_user')->insert(['uid' => 7, 'groupid' => 11, 'is_show' => 1]);
        DB::table('affiliates')->insert(['id' => 31, 'uid' => 8, 'registcount' => 1]);
        DB::table('affiliates_user')->insert(['uid' => 7, 'affid' => 31]);
        DB::table('affiliates_user_temp')->insert(['uid' => 9, 'affid_uid' => 7]);

        $this->getJson('/admin/delete_client/7')->assertStatus(405);
        $this->assertDatabaseHas('clients', ['id' => 7]);
        $this->assertDatabaseHas('invoice_items', ['id' => 17, 'invoice_id' => 71]);
        $this->assertNotContains('pre_client_delete', array_column($this->events, 0));

        $this->deleteJson('/admin/delete_client/7')->assertOk()->assertJsonPath('status', 200);
        foreach (['clients', 'invoices', 'invoice_items', 'renew_cycle', 'host', 'cancel_requests', 'nav_group_user', 'affiliates_user', 'affiliates_user_temp'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertDatabaseHas('upper_reaches_res', ['hid' => 0]);
        $this->assertDatabaseHas('affiliates', ['id' => 31, 'registcount' => 0]);
        $deleted = collect($this->events)->firstWhere('0', 'client_delete');
        $this->assertSame(0, $deleted[2]);
    }

    public function test_product_deletion_detaches_shared_configuration_and_removes_its_own_likes(): void
    {
        $this->createProductTables();
        $product = $this->mock(Product::class);
        $product->shouldReceive('deleteDetailCache')->once()->with([11]);
        $product->shouldReceive('updateInfoCache')->once();
        $product->shouldReceive('updateListCache')->once()->with([11], true);
        DB::table('products')->insert([['id' => 11, 'name' => 'Delete'], ['id' => 12, 'name' => 'Keep']]);
        DB::table('product_config_groups')->insert([
            ['id' => 1, 'global' => 0], ['id' => 2, 'global' => 0], ['id' => 3, 'global' => 1],
        ]);
        DB::table('product_config_links')->insert([
            ['gid' => 1, 'pid' => 11], ['gid' => 1, 'pid' => 12], ['gid' => 2, 'pid' => 11], ['gid' => 3, 'pid' => 11],
        ]);
        DB::table('product_config_options')->insert([['id' => 61, 'gid' => 1], ['id' => 62, 'gid' => 2]]);
        DB::table('product_config_options_sub')->insert([['id' => 71, 'config_id' => 61], ['id' => 72, 'config_id' => 62]]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 71], ['type' => 'configoptions', 'relid' => 72], ['type' => 'product', 'relid' => 11],
        ]);
        DB::table('evaluation')->insert([
            ['id' => 30, 'rid' => 11, 'type' => 'products'], ['id' => 31, 'rid' => 12, 'type' => 'products'],
            ['id' => 32, 'rid' => 11, 'type' => 'ticket'],
        ]);
        DB::table('evaluation_like')->insert([['eid' => 30], ['eid' => 31], ['eid' => 32]]);

        $this->deleteJson('/admin/del_product', ['id' => 11])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('products', ['id' => 11]);
        $this->assertSame([1, 3], DB::table('product_config_groups')->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('product_config_links', ['gid' => 1, 'pid' => 12]);
        $this->assertDatabaseMissing('product_config_links', ['pid' => 11]);
        $this->assertSame([71], DB::table('pricing')->pluck('relid')->all());
        $this->assertSame([31, 32], DB::table('evaluation_like')->orderBy('eid')->pluck('eid')->all());
    }

    public function test_local_and_recharge_forms_reject_invalid_settings_and_rollback_failed_saves(): void
    {
        $_COOKIE['lang'] = 'english';
        $local = ['charset' => 'utf-8', 'date_format' => 'Y-m-d', 'client_date_format' => 'Y/m/d', 'default_country' => 'CN', 'language' => 'zh-cn'];
        $this->postJson('/admin/config_general/local', ['date_format' => ['bad']] + $local)
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('configuration', ['setting' => 'charset']);
        DB::unprepared("CREATE TRIGGER reject_language BEFORE INSERT ON configuration WHEN NEW.setting = 'language' BEGIN SELECT RAISE(ABORT, 'fixture rejection'); END");
        $this->postJson('/admin/config_general/local', $local)->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('configuration', ['setting' => 'charset']);
        $this->assertSame('english', $_COOKIE['lang']);
        DB::unprepared('DROP TRIGGER reject_language');
        $this->postJson('/admin/config_general/local', $local + ['unrelated' => ['ignored']])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('configuration', ['setting' => 'date_format', 'value' => 'Y-m-d']);
        $this->assertDatabaseMissing('configuration', ['setting' => 'unrelated']);
        $this->assertSame('zh-cn', $_COOKIE['lang']);

        $this->postJson('/admin/config_general/recharge', ['addfunds_minimum' => -1, 'addfunds_maximum' => 100])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('configuration', ['setting' => 'addfunds_enabled']);
        DB::unprepared("CREATE TRIGGER reject_recharge BEFORE INSERT ON configuration WHEN NEW.setting = 'addfunds_maximum' BEGIN SELECT RAISE(ABORT, 'fixture rejection'); END");
        $this->postJson('/admin/config_general/recharge', ['addfunds_minimum' => 1, 'addfunds_maximum' => 100])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseMissing('configuration', ['setting' => 'addfunds_minimum']);
    }

    public function test_invoice_settings_stay_unchanged_when_sequence_validation_or_ddl_fails(): void
    {
        Schema::create('invoices', static fn (Blueprint $table) => $table->id());
        DB::table('invoices')->insert(['id' => 71]);
        DB::table('configuration')->insert(['setting' => 'upgrade_down_product_config', 'value' => '0']);
        $payload = ['allow_custom_invoice_id' => '1', 'upgrade_down_product_config' => '1'];
        foreach ([71, '71.5', 100] as $start) {
            $this->postJson('/admin/config_general/invoice_post', $payload + ['custom_invoice_id_start' => $start])
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertDatabaseHas('configuration', ['setting' => 'upgrade_down_product_config', 'value' => '0']);
            $this->assertDatabaseMissing('configuration', ['setting' => 'allow_custom_invoice_id']);
        }
        $this->postJson('/admin/config_general/invoice_post', ['custom_invoice_id_start' => 0, 'upgrade_down_product_config' => '1'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('configuration', ['setting' => 'upgrade_down_product_config', 'value' => '1']);
    }

    private function clientPayload(): array
    {
        return ['username' => 'New customer', 'email' => 'fixture@example.test', 'status' => 1];
    }

    private function createCommonTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->id();
            $table->string('setting')->unique();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture-customer']);
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('Admin');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $setting) {
                $table->integer($setting)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $name) {
                $table->string($name);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $name) {
                $table->integer($name)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
    }

    private function createClientTables(): void
    {
        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'title', 'url', 'author_url'] as $name) {
                $table->string($name)->default('');
            }
            $table->string('module')->default('gateways');
            $table->integer('status')->default(1);
            $table->integer('order')->default(0);
        });
        DB::table('plugin')->insert(['name' => 'Fixture', 'title' => 'Fixture']);
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            foreach (['username', 'password', 'email', 'avatar', 'api_password', 'defaultgateway', 'phonenumber'] as $name) {
                $table->string($name)->default('');
            }
            foreach (['status', 'sale_id', 'api_open', 'create_time', 'update_time'] as $name) {
                $table->integer($name)->default(0);
            }
            $table->integer('currency')->default(1);
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('language')->default('zh-cn');
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->integer('default');
        });
        DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
        Schema::create('nav_group', static fn (Blueprint $table) => $table->id());
        $this->createIntegerTable('nav_group_user', ['uid', 'groupid', 'is_show']);
        Schema::create('customfields', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid')->default(0);
            $table->integer('required')->default(0);
            $table->integer('sortorder')->default(0);
            $table->string('type')->default('client');
            foreach (['fieldname', 'fieldtype', 'description', 'fieldoptions', 'regexpr'] as $name) {
                $table->string($name)->default('');
            }
        });
        DB::table('customfields')->insert(['id' => 21, 'fieldname' => 'Fixture reference', 'fieldtype' => 'text',
            'required' => 1, 'regexpr' => '^TEST-[0-9]+$']);
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->id();
            $table->integer('fieldid');
            $table->integer('relid');
            $table->integer('create_time');
            $table->integer('update_time');
            $table->text('value');
        });
    }

    private function createDeletionTables(): void
    {
        foreach (['contacts', 'orders', 'certifi_log', 'contract_pdf', 'clients_oauth', 'upgrades', 'developer', 'ticket'] as $table) {
            $this->createIntegerTable($table, ['uid']);
        }
        foreach (['certifi_company', 'certifi_person'] as $table) {
            $this->createIntegerTable($table, ['auth_user_id']);
        }
        foreach (['cancel_requests', 'host_config_options', 'renew_cycle'] as $table) {
            $this->createIntegerTable($table, ['relid']);
        }
        foreach (['ticket_reply', 'ticket_note'] as $table) {
            $this->createIntegerTable($table, ['tid']);
        }
        $this->createIntegerTable('upper_reaches_res', ['hid']);
        $this->createIntegerTable('affiliates', ['uid', 'registcount']);
        $this->createIntegerTable('affiliates_user', ['uid', 'affid']);
        $this->createIntegerTable('affiliates_user_temp', ['uid', 'affid_uid']);
        $this->createIntegerTable('credit', ['uid', 'amount']);
        $this->createIntegerTable('accounts', ['uid', 'amount_in', 'amount_out']);
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('productid');
            $table->string('domainstatus');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->string('type');
        });
    }

    private function createProductTables(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        foreach (['app_version', 'app_favorite'] as $table) {
            $this->createIntegerTable($table, ['pid']);
        }
        $this->createIntegerTable('host', ['productid']);
        $this->createIntegerTable('product_config_groups', ['global']);
        $this->createIntegerTable('product_config_links', ['gid', 'pid']);
        $this->createIntegerTable('product_config_options', ['gid']);
        $this->createIntegerTable('product_config_options_sub', ['config_id']);
        $this->createIntegerTable('evaluation_like', ['eid']);
        foreach (['pricing' => 'relid', 'evaluation' => 'rid'] as $name => $column) {
            Schema::create($name, function (Blueprint $table) use ($column): void {
                $table->id();
                $table->integer($column);
                $table->string('type');
            });
        }
    }

    private function createIntegerTable(string $name, array $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            $table->id();
            foreach ($columns as $column) {
                $table->integer($column);
            }
        });
    }
}
