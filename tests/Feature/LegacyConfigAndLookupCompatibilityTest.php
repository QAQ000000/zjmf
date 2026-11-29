<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TicketStatusController;
use App\Http\Controllers\Home\HostController;
use App\Services\Logic\ConfigOptions;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class LegacyConfigAndLookupCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'compatibility_test_cookie',
        ]);
    }

    public static function linkageReaders(): array
    {
        return [['getLinkAgeList'], ['webGetLinkAgeList']];
    }

    #[DataProvider('linkageReaders')]
    public function test_selected_configuration_includes_its_linked_children_and_excludes_unrelated_groups(string $method): void
    {
        $this->createConfigurationTables();
        $this->bindRequest(['cid' => 1, 'sub_id' => 12]);
        $result = (new ConfigOptions())->{$method}(new ThinkRequest());

        $this->assertEqualsCanonicalizing([1, 2], array_keys($result));
        $this->assertSame([11], array_column($result[1]['sub_son'], 'id'));
        $this->assertSame([12], array_column($result[2]['sub_son'], 'id'));
    }

    #[DataProvider('linkageReaders')]
    public function test_empty_or_missing_linkage_keeps_the_root_without_invalid_in_sql(string $method): void
    {
        $this->createConfigurationTables();
        foreach ([0, 99] as $subId) {
            $this->bindRequest(['cid' => 1, 'sub_id' => $subId]);
            $result = (new ConfigOptions())->{$method}(new ThinkRequest());
            $this->assertSame([1], array_keys($result));
        }
    }

    public function test_ticket_status_duplicate_name_uses_exact_bound_value(): void
    {
        $this->createTicketTables();
        $title = "O'Reilly 待处理";
        DB::table('ticket_status')->insert(['title' => $title]);
        $this->bindRequest(['title' => ' '.$title.' ', 'color' => '', 'order' => 0]);
        session(['ADMIN_ID' => 1]);

        $result = $this->ticketController()->add()->getData(true);

        $this->assertSame('该状态已存在', $result['msg']);
        $this->assertSame(1, DB::table('ticket_status')->count());
    }

    public function test_unrelated_numeric_ticket_title_does_not_block_new_status(): void
    {
        $this->createTicketTables();
        DB::table('ticket_status')->insert(['title' => '123']);
        $this->bindRequest(['title' => 'New status', 'color' => '#fff', 'order' => 1]);
        session(['ADMIN_ID' => 1]);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->with('log_activity', Mockery::type('array'))->once()->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);

        $result = $this->ticketController()->add()->getData(true);

        $this->assertSame('添加成功', $result['msg']);
        $this->assertSame(2, DB::table('ticket_status')->count());
        $this->assertSame('#fff', DB::table('ticket_status')->where('title', 'New status')->value('color'));
    }

    public static function mobileNumbers(): array
    {
        return [
            ['13800138000', true], [13800138000, true], ['19912345678', true],
            ['12800138000', false], ['1380013800', false], ['+8613800138000', false],
            ["13800138000' OR 1=1 --", false], [null, false], [[], false],
        ];
    }

    #[DataProvider('mobileNumbers')]
    public function test_mobile_validation_matches_the_original_thinkphp_rule(mixed $value, bool $valid): void
    {
        $this->assertSame($valid, \think\Validate::isMobile($value));
        $this->assertSame($valid, \think\facade\Validate::isMobile($value));
    }

    public function test_phone_transfer_lookup_preserves_country_prefix_and_rejects_invalid_input(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id');
            $table->string('username');
            $table->string('phonenumber');
            $table->string('email');
        });
        DB::table('clients')->insert([
            ['id' => 1, 'username' => 'Owner', 'phonenumber' => '13900139000', 'email' => 'owner@example.test'],
            ['id' => 2, 'username' => 'Receiver', 'phonenumber' => '+86.13800138000', 'email' => 'receiver@example.test'],
        ]);
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        $controller = (new \ReflectionClass(HostController::class))->newInstanceWithoutConstructor();
        foreach (['13800138000', 'receiver@example.test'] as $name) {
            $this->bindRequest(['tranfer_name' => $name]);
            $result = $controller->postNameToUser(new ThinkRequest())->getData(true);
            $this->assertSame(200, $result['status']);
            $this->assertSame(2, $result['data']['id']);
        }
        $this->bindRequest(['tranfer_name' => '13900139000']);
        $this->assertSame(406, $controller->postNameToUser(new ThinkRequest())->getData(true)['status']);
        $this->bindRequest(['tranfer_name' => "13800138000' OR 1=1 --"]);
        $this->assertSame(400, $controller->postNameToUser(new ThinkRequest())->getData(true)['status']);
    }

    private function bindRequest(array $parameters): void
    {
        $request = Request::create('/__compatibility_lookup', 'POST', $parameters);
        $request->attributes->set('uid', 1);
        $this->app->instance('request', $request);
    }

    private function ticketController(): TicketStatusController
    {
        return (new \ReflectionClass(TicketStatusController::class))->newInstanceWithoutConstructor();
    }

    private function createConfigurationTables(): void
    {
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('linkage_pid')->default(0);
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id');
            $table->integer('config_id');
            $table->string('linkage_level')->default('');
            $table->integer('linkage_pid')->default(0);
            $table->integer('linkage_top_pid')->default(0);
            $table->integer('sort_order')->default(0);
        });
        DB::table('product_config_options')->insert([
            ['id' => 1, 'linkage_pid' => 0], ['id' => 2, 'linkage_pid' => 1],
            ['id' => 3, 'linkage_pid' => 0],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 11, 'config_id' => 1, 'linkage_level' => '0-11', 'linkage_pid' => 0],
            ['id' => 12, 'config_id' => 2, 'linkage_level' => '0-11-12', 'linkage_pid' => 11],
            ['id' => 99, 'config_id' => 3, 'linkage_level' => '0-999', 'linkage_pid' => 0],
        ]);
    }

    private function createTicketTables(): void
    {
        Schema::create('ticket_status', function (Blueprint $table) {
            $table->increments('id');
            $table->string('title');
            $table->string('color')->default('');
            foreach (['order', 'show_active', 'show_await', 'auto_close'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id');
            $table->string('user_login')->default('test-admin');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
        });
    }
}
