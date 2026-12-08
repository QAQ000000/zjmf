<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use App\Services\Catalog\PublicCatalogue;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class CatalogPublicationBatchEditTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        config(['database.connections.mysql.prefix' => 'shd_']);
        DB::connection()->setTablePrefix('shd_');
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['product_first_groups']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First']);
        DB::table('product_groups')->insert(['id' => 3, 'gid' => 1, 'name' => 'Other group']);
        DB::table('user')->where('id', 1)->update(['last_act_time' => time()]);
        foreach ([4, 5, 6] as $id) {
            $this->seedEditProduct($id, overrides: ['name' => 'Product '.$id, 'location_version' => 8, 'update_time' => 10]);
        }
        $this->seedEditProduct(7, overrides: ['gid' => 3]);
        DB::table('pricing')->insert($this->productPricePayload(['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => '20.66']));
        app(CatalogPublicationSchema::class)->ensure();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withoutExceptionHandling();
        $this->asProductEditor();
    }

    public function test_enable_opens_the_selected_group_and_products_preserving_content_business_data_and_siblings(): void
    {
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, ['publish_mode' => 'off', 'seo_title' => 'Shared SEO', 'content_markdown' => '# Group', 'product_title_template' => '{product_name} | {site_name}']);
        $settings->save('group', 3, ['publish_mode' => 'off', 'seo_title' => 'Other SEO']);
        $settings->save('product', 4, ['publish_mode' => 'off', 'seo_title' => 'Product SEO', 'content_markdown' => '# Product']);
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');

        $this->submitPatch([5, 4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.selected_count', 2)->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.updated_group_count', 1)->assertJsonMissingPath('changed_ids');

        $this->assertSame('on', $settings->read('group', 2)['publish_mode']);
        $this->assertSame('Shared SEO', $settings->read('group', 2)['seo_title']);
        $this->assertSame('# Group', $settings->read('group', 2)['content_markdown']);
        $this->assertSame('{product_name} | {site_name}', $settings->read('group', 2)['product_title_template']);
        $this->assertSame('inherit', $settings->read('product', 4)['publish_mode']);
        $this->assertSame('Product SEO', $settings->read('product', 4)['seo_title']);
        $this->assertSame('# Product', $settings->read('product', 4)['content_markdown']);
        $this->assertSame('inherit', $settings->read('product', 5)['publish_mode']);
        $this->assertSame('off', $settings->read('group', 3)['publish_mode']);
        $this->assertSame('Other SEO', $settings->read('group', 3)['seo_title']);
        $this->assertSame(['groups' => 1, 'products' => 3], app(PublicCatalogue::class)->sitemapCounts(), 'The inherited unselected sibling follows the newly opened group.');
        $this->assertSame($before['products'], $this->snapshot()['products']);
        foreach (['pricing', 'menus', 'nav', 'product_groups'] as $table) {
            $this->assertSame($before[$table], $this->snapshot()[$table], $table);
        }
        $this->assertDatabaseCount('activity_log', 3);
        $this->assertDatabaseMissing(CatalogPublicationSchema::TABLE, ['subject_type' => 'product', 'subject_id' => 6]);
        $this->assertDatabaseHas('pricing', ['relid' => 4, 'monthly' => '20.66']);
    }

    public function test_disable_closes_only_selected_products_and_keeps_the_group_and_other_products_open(): void
    {
        app(PublicationSettings::class)->save('group', 2, ['publish_mode' => 'on']);
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([4], ['catalog_publication' => 0])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.updated_count', 1)->assertJsonPath('data.updated_group_count', 0);
        $this->assertSame('on', app(PublicationSettings::class)->read('group', 2)['publish_mode']);
        $this->assertSame('off', app(PublicationSettings::class)->read('product', 4)['publish_mode']);
        $this->assertSame(['groups' => 1, 'products' => 2], app(PublicCatalogue::class)->sitemapCounts());
        $this->assertSame($before['products'], $this->snapshot()['products']);
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_opening_multiple_groups_and_repeating_a_request_have_accurate_counts_without_timestamp_or_log_churn(): void
    {
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([7, 5, 4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.updated_count', 3)->assertJsonPath('data.updated_group_count', 2);
        DB::table(CatalogPublicationSchema::TABLE)->update(['updated_at' => 1]);
        $before = $this->snapshot();
        $this->submitPatch([4, 5, 7], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.updated_count', 0)->assertJsonPath('data.updated_group_count', 0);
        $this->assertSame($before, $this->snapshot());
        $this->submitPatch([4], ['catalog_publication' => 0])->assertJsonPath('data.updated_count', 1);
        DB::table(CatalogPublicationSchema::TABLE)->update(['updated_at' => 1]);
        $before = $this->snapshot();
        $this->submitPatch([4], ['catalog_publication' => 0])->assertJsonPath('data.updated_count', 0);
        $this->assertSame($before, $this->snapshot());
    }

    public static function invalidPatches(): iterable
    {
        yield 'unknown sibling field' => [['catalog_publication' => 1, 'seo_title' => 'Injected']];
        yield 'nested publication' => [['catalog_publication' => ['publish_mode' => 'on']]];
        yield 'invalid mode' => [['catalog_publication' => 2]];
        yield 'null mode' => [['catalog_publication' => null]];
        yield 'text mode' => [['catalog_publication' => 'on']];
    }

    #[DataProvider('invalidPatches')]
    public function test_invalid_publication_patch_is_rejected_without_writes(array $changes): void
    {
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([4, 5], $changes)->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_missing_schema_refuses_publication_but_keeps_old_batch_requests_available(): void
    {
        Schema::drop(CatalogPublicationSchema::TABLE);
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4])->andReturn(true);
        $this->submitPatch([4], ['catalog_publication' => 1, 'hidden' => 1])->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', PublicationSettings::UPGRADE_MESSAGE);
        $this->assertSame($before, $this->snapshot());
        $this->submitPatch([4], ['hidden' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonMissingPath('data.updated_group_count');
        $this->assertFalse(Schema::hasTable(CatalogPublicationSchema::TABLE));
    }

    public function test_missing_or_out_of_scope_products_refuse_the_entire_batch_before_group_publication(): void
    {
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->submitPatch([4, 999], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('data.invalid_products.0.id', 999);
        $this->assertSame($before, $this->snapshot());
        DB::table('product_groups')->where('id', 3)->update(['order_frm_tpl' => 'uuid']);
        $before = $this->snapshot();
        $this->submitPatch([4, 7], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('data.invalid_products.0.id', 7);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_supplier_restrictions_do_not_block_local_publication_but_still_refuse_mixed_restricted_changes(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 11, 'type' => 'zjmf_api', 'is_resource' => 1]);
        DB::table('products')->where('id', 5)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 11, 'upstream_auto_setup' => 'order']);
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->submitPatch([4, 5], ['catalog_publication' => 1, 'hidden' => 1])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
        $this->submitPatch([4, 5], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.updated_count', 2)->assertJsonPath('data.updated_group_count', 1);
        $this->assertSame($before['products'], $this->snapshot()['products']);
    }

    public function test_a_late_publication_failure_rolls_back_group_product_publications_and_mixed_changes(): void
    {
        foreach ([4, 5] as $id) {
            app(PublicationSettings::class)->save('product', $id, ['publish_mode' => 'off']);
        }
        $this->rejectDatabaseWrite('reject_publication', 'UPDATE', 'shd_catalog_publications', 'Fixture publication failure', "NEW.subject_type='product' AND NEW.subject_id=5");
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([5, 4], ['catalog_publication' => 1, 'hidden' => 1])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_a_late_business_write_failure_rolls_back_publication_and_audit_rows_together(): void
    {
        $this->rejectDatabaseWrite('reject_business_write', 'UPDATE', 'shd_products', 'Fixture business failure', 'NEW.id=5');
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([4, 5], ['catalog_publication' => 1, 'hidden' => 1])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_mixed_success_refreshes_business_cache_after_the_shared_transaction_commits(): void
    {
        $this->mock(Product::class)->shouldReceive('updateCache')->once()->with([4, 5])->andReturnUsing(function (): bool {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('on', app(PublicationSettings::class)->read('group', 2)['publish_mode']);
            return true;
        });
        $this->submitPatch([4, 5], ['catalog_publication' => 1, 'is_bind_phone' => 1])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.updated_count', 2)->assertJsonPath('data.updated_group_count', 1);
        foreach ([4, 5] as $id) {
            $this->assertDatabaseHas('products', ['id' => $id, 'is_bind_phone' => 1, 'location_version' => 9]);
        }
    }

    public static function routeCollections(): iterable
    {
        yield 'normal routes' => [false];
        yield 'compiled routes' => [true];
    }

    #[DataProvider('routeCollections')]
    public function test_group_permission_is_required_for_enable_but_not_for_closing_selected_products(bool $compiled): void
    {
        if ($compiled) {
            $router = $this->app['router'];
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }
        $this->limitedEditor(['edit']);
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $before = $this->snapshot();
        $this->submitPatch([4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 401)
            ->assertJsonPath('msg', '您没有修改商品分组的权限，不能批量开启公开介绍');
        $this->assertSame($before, $this->snapshot());
        $this->submitPatch([4], ['catalog_publication' => 0])->assertOk()->assertJsonPath('status', 200);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 52]);
        $this->withSession(['AUTH_IDS_2' => '[]']);
        $this->submitPatch([4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 200);
    }

    public function test_group_permission_alone_does_not_grant_product_edit_access_and_login_is_still_required(): void
    {
        $this->limitedEditor(['saveProductGroup']);
        $before = $this->snapshot();
        $this->mock(Product::class)->shouldNotReceive('updateCache');
        $this->submitPatch([4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 401);
        $this->assertSame($before, $this->snapshot());
        $this->withSession(['ADMIN_ID' => null]);
        $this->submitPatch([4], ['catalog_publication' => 1])->assertOk()->assertJsonPath('status', 405);
        $this->assertSame($before, $this->snapshot());
    }

    private function submitPatch(array $ids, array $changes): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/admin/batch_edit_product', compact('ids', 'changes'));
    }

    private function limitedEditor(array $actions): void
    {
        DB::table('user')->insert(['id' => 2, 'user_login' => 'Limited editor', 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        foreach ([51 => 'edit', 52 => 'saveProductGroup'] as $id => $action) {
            DB::table('auth_rule')->insert(['id' => $id, 'name' => 'app\\admin\\controller\\productcontroller::'.strtolower($action),
                'title' => $action, 'type' => 'admin_url', 'app' => 'admin', 'status' => 1]);
            if (in_array($action, $actions, true)) {
                DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id]);
            }
        }
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2], 'AUTH_IDS_2' => '[]']);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['products', 'product_groups', 'pricing', 'menus', 'nav', 'activity_log'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        }
        $snapshot['catalog_publications'] = Schema::hasTable(CatalogPublicationSchema::TABLE)
            ? DB::table(CatalogPublicationSchema::TABLE)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all() : null;
        return $snapshot;
    }
}
