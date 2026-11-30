<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ProductController;
use App\Services\Logic\AdminProductEditor;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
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
class AdminResourceProductEditHookTest extends TestCase
{
    protected function setUp(): void
    {
        $menu = Mockery::mock('overload:app\\common\\logic\\Menu');
        $menu->shouldReceive('getOneNavs')->with('client', null)->andReturn([3 => ['nav_type' => 2, 'relid' => '']]);
        $menu->shouldReceive('editDefaultNav')->andReturn(true);
        Mockery::mock('overload:app\\common\\logic\\Product')->shouldReceive('updateCache')->with([4])->andReturn(true);
        parent::setUp();

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'gid', 'resource_pid', 'auto_create_config_options', 'welcome_email', 'clientscount',
                'is_truename', 'is_bind_phone', 'stock_control', 'qty', 'groupid', 'allow_qty',
                'server_group', 'recurring_cycles', 'auto_terminate_days', 'auto_terminate_email',
                'config_options_upgrade', 'upgrade_email', 'retired', 'is_featured', 'hidden', 'cancel_control',
                'affiliate_pay_amount', 'affiliateonetime', 'update_time', 'is_domain', 'upstream_version',
                'zjmf_api_id', 'upstream_pid', 'upper_reaches_id', 'location_version', 'rate',
            ] as $column) {
                $table->integer($column)->default(0);
            }
            foreach ([
                'type', 'name', 'description', 'product_shopping_url', 'product_group_url', 'pay_type',
                'pay_method', 'auto_setup', 'server_type', 'affiliate_pay_type', 'host', 'password', 'api_type',
            ] as $column) {
                $table->text($column)->default('');
            }
            foreach (range(1, 24) as $number) {
                $table->string('config_option'.$number)->default('');
            }
        });
        Schema::create('product_groups', function (Blueprint $table): void {
            $table->id();
            $table->integer('gid');
        });
        Schema::create('product_upgrade_products', function (Blueprint $table): void {
            $table->integer('product_id');
            $table->integer('upgrade_product_id');
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('affiliates_products_setting', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'pid', 'affiliate_enabled', 'affiliate_bates', 'affiliate_type', 'affiliate_is_reorder',
                'affiliate_reorder', 'affiliate_reorder_type', 'affiliate_is_renew', 'affiliate_renew',
                'affiliate_renew_type', 'create_time',
            ] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_session']);
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('synthetic-admin');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr', 'port'] as $column) {
                $table->text($column)->nullable();
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->id();
            $table->string('sessionid');
        });
        DB::table('products')->insert([
            'id' => 4, 'name' => 'Original', 'type' => 'other', 'gid' => 2, 'resource_pid' => 99,
            'pay_type' => json_encode(['pay_type' => 'free', 'pay_hour_cycle' => 720, 'pay_day_cycle' => 30,
                'pay_ontrial_status' => 0, 'pay_ontrial_cycle' => 0, 'pay_ontrial_condition' => []]),
        ]);
        DB::table('product_groups')->insert(['id' => 2, 'gid' => 1]);

        $controller = (new \ReflectionClass(ProductController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(ProductController::class, 'editor'))->setValue($controller, $this->app->make(AdminProductEditor::class));
        $controller->lang = get_system_langs();
        $this->app->instance(ProductController::class, $controller);
    }

    public static function hookResults(): array
    {
        return [
            'notification returns and successful synchronization' => [
                [false, true, 'notification detail', ['status' => 500], ['is_resource' => true, 'status' => '200']],
                200, 'Edited', '编辑成功',
            ],
            'explicit synchronization rejection' => [
                [null, ['is_resource' => true, 'status' => 400, 'msg' => 'Synthetic upstream failure']],
                400, 'Original', '商品同步至资源池失败,失败原因:Synthetic upstream failure',
            ],
            'malformed resource synchronization result' => [
                [['is_resource' => true, 'msg' => ['unexpected']]],
                400, 'Original', '商品同步至资源池失败,失败原因:资源池未返回有效的状态',
            ],
        ];
    }

    #[DataProvider('hookResults')]
    public function test_resource_edit_accepts_notification_results_and_rolls_back_resource_failures(
        array $hookResults,
        int $status,
        string $productName,
        string $message,
    ): void {
        $plugin = $this->mock(PluginManager::class);
        $plugin->shouldReceive('hook')->andReturn([])->byDefault();
        $plugin->shouldReceive('hook')->with('product_edit', ['pid' => 4])->once()->andReturn($hookResults);

        $data = [
            'id' => 4, 'name' => 'Edited', 'type' => 'other', 'gid' => 2, 'api_type' => 'normal',
            'pay_type' => 'free', 'pay_method' => 'prepayment', 'groupid' => 3, 'ptype' => 3,
            'qty' => 0, 'rate' => 1, 'upper_reaches_id' => 0, 'upstream_pid' => 0, 'server_group' => 0,
            'auto_terminate_days' => 0, 'auto_terminate_email' => 0, 'recurring_cycles' => 0,
            'upgrade_email' => 0, 'config_options_upgrade' => 0, 'affiliate_pay_amount' => 0,
            'is_domain' => 0, 'is_truename' => 0, 'is_bind_phone' => 0, 'clientscount' => 0,
            'description' => '', 'welcome_email' => 0, 'product_shopping_url' => 'https://example.test/buy',
            'product_group_url' => 'https://example.test/group', 'auto_setup' => 'payment', 'server_type' => '',
            'affiliate_pay_type' => 'default', 'pay_ontrial_cycle_type' => 'day',
            'currency' => [], 'upgradepackages' => [], 'customfieldname' => [], 'configoptionlinks' => [],
            'packageconfigoption' => array_fill(1, 24, ''),
        ];
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/edit_product', $data)
            ->assertOk()->assertJsonPath('status', $status)->assertJsonPath('msg', $message);
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => $productName]);
        $this->assertDatabaseCount('affiliates_products_setting', $status === 200 ? 1 : 0);
        $this->assertSame(0, DB::transactionLevel());
    }
}
