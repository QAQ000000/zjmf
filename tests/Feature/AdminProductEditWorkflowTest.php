<?php

namespace Tests\Feature;

use App\Services\Logic\Menu;
use App\Services\PluginManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

class AdminProductEditWorkflowTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpAdminProductEdit();
    }

    public static function productModes(): array
    {
        return ['normal product' => [0], 'resource product' => [99]];
    }

    #[DataProvider('productModes')]
    public function test_late_validation_keeps_the_product_and_real_navigation_unchanged(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $menu = $this->productMenuSnapshot();

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload([
            'type' => 'dcim', 'password_rule_special' => 1,
        ]))->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '魔方DCIM密码不能包含特殊字符！');

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_invalid_navigation_preserves_each_error_envelope(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $menu = $this->productMenuSnapshot();

        $this->asProductEditor();
        foreach ([404, 7] as $invalidNavigation) {
            $response = $this->postJson('/admin/edit_product', $this->editProductPayload(['ptype' => $invalidNavigation]))
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '前台导航页面不存在！');

            if ($resourcePid > 0) {
                $response->assertJsonStructure(['identify', 'action', 'is_sale', 'per_page_limit']);
            } else {
                $response->assertJsonPath('is_aff', '1')->assertJsonMissingPath('action');
            }
        }

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_product_edit_routes_run_authentication_and_action_checks(): void
    {
        $this->seedEditProduct();
        $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/edit_product', $this->editProductPayload())->assertOk()->assertJsonPath('status', 405);

        $this->asProductEditor()->getJson('/admin/edit_product_page/4')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('action', 'editPage');
        $this->assertGreaterThan(0, DB::table('user')->where('id', 1)->value('last_act_time'));

        // The legacy action denial emits JSON and exits before the response reaches Laravel.
        $script = <<<'PHP_CODE'
            require 'vendor/autoload.php';

            (new class('exercise') extends Tests\TestCase {
                use Tests\Support\AdminProductEditFixtures;

                public function exercise(): void
                {
                    parent::setUp();
                    $this->setUpAdminProductEdit();
                    $this->seedEditProduct();
                    Illuminate\Support\Facades\DB::table('user')->insert([
                        'id' => 2, 'user_login' => 'Limited editor', 'last_login_time' => time(),
                    ]);
                    Illuminate\Support\Facades\DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
                    Illuminate\Support\Facades\DB::table('auth_rule')->insert([
                        'name' => 'app\\admin\\controller\\Productcontroller::edit',
                        'title' => 'Save product',
                    ]);
                    $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2], 'AUTH_IDS_2' => '[]'])
                        ->postJson('/admin/edit_product', $this->editProductPayload());
                }
            })->exercise();
            PHP_CODE;
        $process = new Process([PHP_BINARY, '-r', $script], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ]);
        $process->mustRun();
        $denial = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(401, $denial['status']);
        $this->assertSame('Save product', $denial['name']);
    }

    public static function supplierModes(): array
    {
        return [
            'ordinary manual' => [0, 'manual', 21, 0, 200, 'manual', 21, 0],
            'ordinary compatible manual' => [0, 'zjmf_api', 21, 0, 200, 'manual', 21, 0],
            'ordinary WHMCS' => [0, 'whmcs', 22, 22, 200, 'whmcs', 0, 22],
            'resource direct manual' => [99, 'manual', 21, 21, 400, 'normal', 0, 0],
            'resource direct WHMCS' => [99, 'whmcs', 22, 22, 400, 'normal', 0, 0],
            'resource compatible manual' => [99, 'zjmf_api', 21, 0, 200, 'manual', 21, 0],
            'ordinary DCIM compatible manual' => [0, 'zjmf_api', 21, 0, 200, 'manual', 21, 0, 'dcim'],
            'resource DCIM compatible manual' => [99, 'zjmf_api', 21, 0, 200, 'manual', 21, 0, 'dcim'],
        ];
    }

    #[DataProvider('supplierModes')]
    public function test_supplier_mode_dispatch_preserves_whitelists_and_clears_stale_upstream_pid(
        int $resourcePid,
        string $requestedMode,
        int $supplier,
        int $submittedUpperId,
        int $status,
        string $savedMode,
        int $savedUpperId,
        int $savedApiId,
        string $productType = 'other',
    ): void {
        $this->seedEditProduct(resourcePid: $resourcePid, overrides: ['type' => $productType]);
        $this->seedSuppliers();
        $menu = $this->productMenuSnapshot();

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload([
            'api_type' => $requestedMode, 'server_group' => $supplier, 'type' => $productType,
            'upper_reaches_id' => $submittedUpperId, 'upstream_pid' => 876,
        ]))->assertOk()->assertJsonPath('status', $status)->assertJsonPath('action', 'edit');

        $this->assertDatabaseHas('products', [
            'id' => 4, 'api_type' => $savedMode, 'upper_reaches_id' => $savedUpperId,
            'zjmf_api_id' => $savedApiId, 'upstream_pid' => 0,
        ]);
        $this->assertDatabaseCount('customfields', $savedMode === 'whmcs' ? 1 : 0);
        if ($savedMode === 'whmcs') {
            $this->assertDatabaseHas('customfields', ['relid' => 4, 'type' => 'product', 'fieldname' => 'hostid']);
        }
        if ($status === 400) {
            $this->assertSame($menu, $this->productMenuSnapshot());
        }
        $this->assertDatabaseHas('products', ['id' => 4, 'auto_create_config_options' => 0]);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_edit_page_and_submit_preserve_saved_links_and_use_supplier_flag_for_display(): void
    {
        $this->seedSuppliers();
        $this->seedEditProduct(overrides: [
            'api_type' => 'whmcs', 'zjmf_api_id' => 22, 'server_group' => 22,
            'product_shopping_url' => 'https://example.test/custom-buy',
        ]);
        $this->seedEditProduct(5, 99);
        $this->asProductEditor();

        $product = $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.is_resource', 1)
            ->assertJsonPath('data.product.product_shopping_url', 'https://example.test/custom-buy')
            ->assertJsonPath('data.product.product_group_url', 'http://localhost/cart?gid=2&fid=1')
            ->json('data.product');
        $this->getJson('/admin/edit_product_page/5')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.is_resource', 0)
            ->assertJsonPath('data.product.product_shopping_url', 'http://localhost/cart?action=configureproduct&pid=5');

        $this->postJson('/admin/edit_product', $this->editProductPayload([
            'api_type' => $product['api_type'], 'server_group' => $product['server_group'],
            'product_shopping_url' => $product['product_shopping_url'],
            'product_group_url' => $product['product_group_url'],
        ]))->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('products', [
            'id' => 4, 'name' => 'Edited', 'product_shopping_url' => 'https://example.test/custom-buy',
        ]);
    }

    #[DataProvider('productModes')]
    public function test_edit_writes_real_related_rows_and_refreshes_the_cache_after_the_hook(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid, overrides: [
            'qty' => 8, 'stock_control' => 1, 'pay_method' => 'postpaid', 'server_group' => 31,
        ]);
        $this->seedEditProduct(6);
        DB::table('product_config_groups')->insert(['id' => 12, 'name' => 'Configuration fixture']);
        DB::table('server_groups')->insert([
            ['id' => 31, 'name' => 'Original group'], ['id' => 32, 'name' => 'Updated group'],
        ]);
        $stale = json_encode([4 => ['id' => 4, 'name' => 'Cached original']], JSON_THROW_ON_ERROR);
        Cache::forever('shd_all_products_detail_4', $stale);
        Cache::forever('shd_all_products_info', $stale);
        Cache::forever('shd_all_products_list', $stale);
        $this->app->make(PluginManager::class)->shouldReceive('hook')->with('product_edit', ['pid' => 4])
            ->once()->andReturnUsing(function () use ($resourcePid, $stale): array {
                $this->assertSame($resourcePid > 0 ? 1 : 0, DB::transactionLevel());
                $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Edited']);
                $this->assertDatabaseHas('product_config_links', ['pid' => 4, 'gid' => 12]);
                $this->assertSame($stale, Cache::get('shd_all_products_detail_4'));

                return [false, ['status' => 400], ['is_resource' => true, 'status' => $resourcePid > 0 ? '200' : 400]];
            });

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload($this->relatedRowsPayload([
            'stock_control' => 1, 'server_group' => 32,
            'currency' => [1 => $this->productPricePayload(['monthly' => '7.25', 'quarterly' => 0])],
            'upgradepackages' => [6],
            'configoptionlinks' => [12],
        ])))->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseHas('products', ['id' => 4, 'qty' => 0, 'description' => '']);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => 7.25, 'quarterly' => 0, 'annually' => -1]);
        $this->assertDatabaseHas('product_upgrade_products', ['product_id' => 4, 'upgrade_product_id' => 6]);
        $this->assertDatabaseHas('customfields', ['type' => 'product', 'relid' => 4, 'fieldname' => 'Asset tag']);
        $nav = app(Menu::class)->getOneNavs('client', null);
        $this->assertSame('', $nav[3]['relid']);
        $this->assertSame('6,4', $nav[5]['relid']);
        $this->assertStringContainsString('库存由“8”改为“0”', $this->productEditDescription());
        $this->assertStringContainsString('付款方式由“后付费”改为“预付费”', $this->productEditDescription());
        $this->assertStringContainsString('服务器组由“Original group”改为“Updated group”', $this->productEditDescription());
        $this->assertStringContainsString('添加自定义字段', $this->productEditDescription());
        $this->assertSame('Edited', json_decode(Cache::get('shd_all_products_detail_4'), true)[4]['name']);
        $this->assertSame('Edited', json_decode(Cache::get('shd_all_products_info'), true)[0]['name']);
        $this->assertSame('Edited', json_decode(Cache::get('shd_all_products_list'), true)[4]['name']);
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_throwing_product_hook_respects_each_commit_boundary(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $this->seedEditProduct(6);
        DB::table('product_config_groups')->insert(['id' => 12, 'name' => 'Configuration fixture']);
        $menu = $this->productMenuSnapshot();
        $this->app->make(PluginManager::class)->shouldReceive('hook')->with('product_edit', ['pid' => 4])
            ->once()->andReturnUsing(function () use ($resourcePid): never {
                $this->assertSame($resourcePid > 0 ? 1 : 0, DB::transactionLevel());
                $this->assertDatabaseHas('customfields', ['type' => 'product', 'relid' => 4, 'fieldname' => 'Asset tag']);
                throw new \TypeError('Fixture plugin call failed');
            });

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload($this->relatedRowsPayload([
            'currency' => [1 => $this->productPricePayload(['monthly' => '7.25'])],
            'upgradepackages' => [6],
            'configoptionlinks' => [12],
        ])))->assertOk()->assertJsonPath('status', $resourcePid > 0 ? 400 : 200);

        $this->assertDatabaseHas('products', ['id' => 4, 'name' => $resourcePid > 0 ? 'Original' : 'Edited']);
        if ($resourcePid > 0) {
            $this->assertSame($menu, $this->productMenuSnapshot());
            foreach (['pricing', 'product_upgrade_products', 'product_config_links', 'customfields', 'affiliates_products_setting', 'activity_log'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
            $this->assertNull(Cache::get('shd_all_products_detail_4'));
        } else {
            $this->assertNotSame($menu, $this->productMenuSnapshot());
            $this->assertDatabaseCount('activity_log', 2);
            $this->assertSame('Edited', json_decode(Cache::get('shd_all_products_detail_4'), true)[4]['name']);
        }
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_resource_business_rejection_rolls_back_real_navigation_and_related_rows(): void
    {
        $this->seedEditProduct(resourcePid: 99);
        $menu = $this->productMenuSnapshot();
        $this->app->make(PluginManager::class)->shouldReceive('hook')->with('product_edit', ['pid' => 4])
            ->once()->andReturn([['is_resource' => true, 'status' => 400, 'msg' => 'Fixture refusal']]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload($this->relatedRowsPayload([
            'currency' => [1 => $this->productPricePayload(['monthly' => '7.25'])],
        ])))->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '商品同步至资源池失败,失败原因:Fixture refusal');

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseEmpty('pricing');
        $this->assertDatabaseEmpty('customfields');
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_real_custom_field_write_exception_does_not_leave_partial_product_edit(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $menu = $this->productMenuSnapshot();
        DB::unprepared("CREATE TRIGGER reject_custom_field BEFORE INSERT ON customfields BEGIN SELECT RAISE(ABORT, 'fixture constraint'); END");
        $this->app->make(PluginManager::class)->shouldNotReceive('hook')->with('product_edit', ['pid' => 4]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload($this->relatedRowsPayload([
            'currency' => [1 => $this->productPricePayload(['monthly' => '7.25'])],
        ])))->assertOk()->assertJsonPath('status', $resourcePid > 0 ? 400 : 406);

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseEmpty('pricing');
        $this->assertDatabaseEmpty('customfields');
        $this->assertDatabaseEmpty('affiliates_products_setting');
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_real_navigation_write_failure_aborts_the_product_edit(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $menu = $this->productMenuSnapshot();
        DB::unprepared("CREATE TRIGGER reject_menu_edit BEFORE UPDATE ON menus BEGIN SELECT RAISE(ABORT, 'fixture navigation constraint'); END");
        $this->app->make(PluginManager::class)->shouldNotReceive('hook')->with('product_edit', ['pid' => 4]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload())
            ->assertOk()->assertJsonPath('status', 400);

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_post_commit_cache_refresh_failure_does_not_change_success_response(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $refreshAttempted = false;
        DB::listen(function (QueryExecuted $event) use (&$refreshAttempted): void {
            if (str_contains($event->sql, 'select `id`, `name`, `location_version`, `stock_control`, `qty` from "products"')) {
                $this->assertSame(0, DB::transactionLevel());
                $refreshAttempted = true;
                throw new \RuntimeException('Fixture cache refresh query failed');
            }
        });
        $this->app->make(PluginManager::class)->shouldReceive('hook')->with('product_edit', ['pid' => 4])->once()->andReturn([]);

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload())
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertTrue($refreshAttempted);
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Edited']);
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_foreign_affiliate_row_is_rejected_and_own_precision_and_omission_are_preserved(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $this->seedEditProduct(6);
        DB::table('affiliates_products_setting')->insert([
            ['id' => 23, 'pid' => 4, 'affiliate_enabled' => 1, 'affiliate_reorder' => '1.15', 'affiliate_renew' => '2.25'],
            ['id' => 24, 'pid' => 6, 'affiliate_enabled' => 1, 'affiliate_reorder' => '6.56', 'affiliate_renew' => '7.78'],
        ]);
        $this->asProductEditor();
        $menu = $this->productMenuSnapshot();
        $settings = [
            'affiliate_enabled' => 1, 'affiliate_bates' => '5.21', 'affiliate_type' => 1,
            'affiliate_is_reorder' => 1, 'affiliate_reorder' => '1.27', 'affiliate_reorder_type' => 1,
            'affiliate_is_renew' => 1, 'affiliate_renew' => '2.38', 'affiliate_renew_type' => 1,
        ];

        $this->postJson('/admin/edit_product', $this->editProductPayload(['afpid' => 24] + $settings))
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseHas('affiliates_products_setting', ['id' => 24, 'pid' => 6, 'affiliate_reorder' => 6.56, 'affiliate_renew' => 7.78]);

        $this->postJson('/admin/edit_product', $this->editProductPayload(['afpid' => 23] + $settings))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('affiliates_products_setting', ['id' => 23, 'pid' => 4, 'affiliate_reorder' => 1.27, 'affiliate_renew' => 2.38]);
        $this->assertStringContainsString('1.27', $this->productEditDescription());
        $this->assertStringContainsString('2.38', $this->productEditDescription());

        $this->postJson('/admin/edit_product', $this->editProductPayload(['name' => 'No affiliate changes']))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('affiliates_products_setting', ['id' => 23, 'pid' => 4, 'affiliate_reorder' => 1.27, 'affiliate_renew' => 2.38]);

        $updated = array_replace($settings, ['affiliate_reorder' => '1.29', 'affiliate_renew' => '2.41']);
        $this->postJson('/admin/edit_product', $this->editProductPayload($updated))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('affiliates_products_setting', ['id' => 23, 'pid' => 4, 'affiliate_reorder' => 1.29, 'affiliate_renew' => 2.41]);
        $this->assertDatabaseCount('affiliates_products_setting', 2);
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_sparse_prices_and_omitted_relationships_preserve_values_and_explicit_empties_clear(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $this->seedEditProduct(6);
        DB::table('product_config_groups')->insert(['id' => 12, 'name' => 'Configuration fixture']);
        DB::table('product_upgrade_products')->insert(['product_id' => 4, 'upgrade_product_id' => 6]);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 12]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => 13.46, 'quarterly' => 20, 'qsetupfee' => 3.5]);
        $this->asProductEditor();

        $payload = $this->editProductPayload();
        unset($payload['currency'], $payload['configoptionlinks'], $payload['upgradepackages']);
        $this->postJson('/admin/edit_product', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => 13.46, 'quarterly' => 20, 'qsetupfee' => 3.5]);
        $this->assertDatabaseHas('product_upgrade_products', ['product_id' => 4, 'upgrade_product_id' => 6]);
        $this->assertDatabaseHas('product_config_links', ['pid' => 4, 'gid' => 12]);

        $this->postJson('/admin/edit_product', $this->editProductPayload([
            'currency' => [1 => ['monthly' => 0], 2 => ['monthly' => '4.90']],
            'configoptionlinks' => [], 'upgradepackages' => [],
        ]))->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => 0, 'quarterly' => 20, 'qsetupfee' => 3.5]);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 2, 'monthly' => 4.9, 'quarterly' => -1, 'qsetupfee' => 0]);
        $this->assertDatabaseEmpty('product_upgrade_products');
        $this->assertDatabaseEmpty('product_config_links');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_urlencoded_empty_relationship_lists_clear_links_omitted_by_the_browser(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $this->seedEditProduct(6);
        DB::table('product_config_groups')->insert(['id' => 12, 'name' => 'Configuration fixture']);
        DB::table('product_upgrade_products')->insert(['product_id' => 4, 'upgrade_product_id' => 6]);
        DB::table('product_config_links')->insert(['pid' => 4, 'gid' => 12]);

        // Empty arrays disappear when the browser encodes the legacy product form.
        parse_str(http_build_query($this->editProductPayload()), $form);
        $this->assertArrayNotHasKey('upgradepackages', $form);
        $this->assertArrayNotHasKey('configoptionlinks', $form);
        $this->asProductEditor()->post('/admin/edit_product', $form, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseEmpty('product_upgrade_products');
        $this->assertDatabaseEmpty('product_config_links');
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('productModes')]
    public function test_nokvm_initialises_options_and_prices_once(int $resourcePid): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        DB::table('server_groups')->insert(['id' => 31, 'name' => 'NOKVM', 'type' => 'nokvm']);

        $payload = $this->editProductPayload(['type' => 'cloud', 'server_group' => 31]);
        unset($payload['configoptionlinks']);
        $this->asProductEditor();
        $this->postJson('/admin/edit_product', $payload)->assertOk()->assertJsonPath('status', 200);
        $groupId = DB::table('product_config_links')->where('pid', 4)->value('gid');
        $this->assertDatabaseHas('products', ['id' => 4, 'auto_create_config_options' => 1]);
        $this->assertDatabaseHas('product_config_groups', ['id' => $groupId, 'name' => 'nokvm-Edited']);
        $this->assertDatabaseCount('product_config_options', 11);
        $this->assertDatabaseCount('product_config_options_sub', 13);
        $this->assertDatabaseCount('pricing', 26);
        $this->assertDatabaseHas('product_config_options', ['gid' => $groupId, 'option_name' => 'os|操作系统', 'order' => 1, 'hidden' => 0]);
        $this->assertDatabaseHas('product_config_options', ['gid' => $groupId, 'option_name' => 'nat_web_limit|共享建站', 'order' => 11, 'hidden' => 1]);

        $this->postJson('/admin/edit_product', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('product_config_groups', 1);
        $this->assertDatabaseCount('product_config_links', 1);
        $this->assertDatabaseCount('pricing', 26);
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function malformedForms(): array
    {
        $invalidForms = [
            'scalar price row' => ['currency' => [1 => '12.50']],
            'scalar trial condition' => ['pay_ontrial_condition' => 'phone'],
            'unknown trial condition' => ['pay_ontrial_condition' => ['invalid']],
            'unknown product group' => ['gid' => 404],
            'unknown product type' => ['type' => 'unexpected'],
            'unknown upgrade package' => ['upgradepackages' => ['unexpected']],
        ];

        $cases = [];
        foreach (self::productModes() as $mode => [$resourcePid]) {
            foreach ($invalidForms as $description => $fields) {
                $cases[$mode.' '.$description] = [$resourcePid, $fields];
            }
        }

        return $cases;
    }

    #[DataProvider('malformedForms')]
    public function test_malformed_edit_inputs_return_406_before_writing(int $resourcePid, array $fields): void
    {
        $this->seedEditProduct(resourcePid: $resourcePid);
        $menu = $this->productMenuSnapshot();

        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload($fields))
            ->assertOk()->assertJsonPath('status', 406);

        $this->assertSame($menu, $this->productMenuSnapshot());
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    private function relatedRowsPayload(array $overrides): array
    {
        return array_replace([
            'addfieldname' => 'Asset tag', 'addfieldtype' => 'text',
            'addcustomfielddesc' => '', 'addfieldoptions' => '', 'addregexpr' => '',
            'addadminonly' => 0, 'addrequired' => 0, 'addshoworder' => 0, 'addsortorder' => 0, 'addshowdetail' => 0,
        ], $overrides);
    }

    private function productEditDescription(): string
    {
        return DB::table('activity_log')->orderByDesc('id')->value('description');
    }

    private function seedSuppliers(): void
    {
        DB::table('zjmf_finance_api')->insert([
            ['id' => 21, 'name' => 'Manual fixture', 'type' => 'manual', 'is_resource' => 0],
            ['id' => 22, 'name' => 'WHMCS fixture', 'type' => 'whmcs', 'is_resource' => 1],
        ]);
    }
}
