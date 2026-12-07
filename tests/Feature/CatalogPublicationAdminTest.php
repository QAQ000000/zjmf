<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class CatalogPublicationAdminTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['product_first_groups', 'product_groups_customfields', 'plugin']);
        Schema::table('product_groups', static fn ($table) => $table->string('alias')->default(''));
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Root']);
        DB::table('user')->where('id', 1)->update(['last_act_time' => time()]);
        $this->seedEditProduct();
        $this->withoutExceptionHandling();
    }

    public static function productKinds(): iterable
    {
        yield 'local' => [0];
        yield 'resource' => [99];
    }

    #[DataProvider('productKinds')]
    public function test_existing_product_save_and_read_support_publication_without_changing_the_price(int $resourceId): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        DB::table('products')->where('id', 4)->update(['resource_pid' => $resourceId]);
        DB::table('pricing')->insert($this->productPricePayload(['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => '20.66']));
        $input = ['seo_title' => 'Public product', 'seo_description' => 'Public details', 'content_markdown' => '# About product'];
        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload(['publication' => $input]))
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.product.publication.seo_title', 'Public product');
        $this->postJson('/admin/edit_product', $this->editProductPayload())->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/edit_product', $this->editProductPayload(['publication' => []]))->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals($input + ['publish_mode' => 'inherit', 'seo_keywords' => '', 'product_title_template' => '', 'product_description_template' => ''], app(PublicationSettings::class)->read('product', 4));
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 1);
        $this->assertDatabaseHas('pricing', ['type' => 'product', 'relid' => 4, 'currency' => 1, 'monthly' => '20.66']);
    }

    public function test_group_save_and_read_use_the_existing_entity_and_support_partial_updates(): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $this->asProductEditor()->postJson('/admin/save_product_group', $this->groupInput([
            'publication' => ['publish_mode' => 'on', 'product_title_template' => '{product_name} - {group_name}', 'content_markdown' => '# Group'],
        ]))->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/edit_product_group_page?id=2')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.productgroup.publication.publish_mode', 'on');
        $this->postJson('/admin/save_product_group', $this->groupInput(['publication' => ['seo_title' => 'Updated']]))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('# Group', app(PublicationSettings::class)->read('group', 2)['content_markdown']);
        $this->assertSame('on', app(PublicationSettings::class)->read('group', 2)['publish_mode']);
    }

    public function test_missing_schema_keeps_legacy_saves_and_default_reads_but_refuses_publication_before_writes(): void
    {
        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload())->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/admin/edit_product_page/4')->assertOk()->assertJsonPath('data.product.publication.publish_mode', 'inherit');
        $before = DB::table('products')->where('id', 4)->first();
        $this->postJson('/admin/edit_product', $this->editProductPayload(['name' => 'Rejected', 'publication' => ['seo_title' => 'Title']]))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', PublicationSettings::UPGRADE_MESSAGE);
        $this->assertEquals($before, DB::table('products')->where('id', 4)->first());
        $this->postJson('/admin/save_product_group', $this->groupInput(['name' => 'Rejected', 'publication' => ['publish_mode' => 'on']]))
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', PublicationSettings::UPGRADE_MESSAGE);
        $this->assertDatabaseHas('product_groups', ['id' => 2, 'name' => 'Group']);
    }

    public static function invalidPublication(): iterable
    {
        yield 'string' => [''];
        yield 'unknown key' => [['subject_id' => 99]];
        yield 'invalid template' => [['product_title_template' => '{credit}']];
        yield 'overlong title' => [['seo_title' => str_repeat('x', 256)]];
    }

    #[DataProvider('invalidPublication')]
    public function test_invalid_nested_input_cannot_change_product_or_group(mixed $publication): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload(['publication' => $publication]))
            ->assertOk()->assertJsonPath('status', 406);
        $this->postJson('/admin/save_product_group', $this->groupInput(['publication' => $publication]))
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseHas('products', ['id' => 4, 'name' => 'Original']);
        $this->assertDatabaseHas('product_groups', ['id' => 2, 'name' => 'Group']);
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 0);
    }

    public function test_existing_admin_authentication_remains_required(): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $this->postJson('/admin/edit_product', $this->editProductPayload(['publication' => ['seo_title' => 'Title']]))
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/save_product_group', $this->groupInput(['publication' => ['publish_mode' => 'on']]))
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 0);
    }

    #[DataProvider('productKinds')]
    public function test_publication_write_failure_rolls_back_the_product_edit_and_navigation(int $resourceId): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        DB::table('products')->where('id', 4)->update(['resource_pid' => $resourceId]);
        $this->rejectDatabaseWrite('reject_publication', 'INSERT', CatalogPublicationSchema::TABLE, 'Fixture publication write failure');
        $before = DB::table('products')->where('id', 4)->first();
        $navigation = $this->productMenuSnapshot();
        $this->asProductEditor()->postJson('/admin/edit_product', $this->editProductPayload(['publication' => ['seo_title' => 'Title']]))
            ->assertOk()->assertJsonPath('status', $resourceId ? 400 : 406);
        $this->assertEquals($before, DB::table('products')->where('id', 4)->first());
        $this->assertSame($navigation, $this->productMenuSnapshot());
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 0);
    }

    private function groupInput(array $changes = []): array
    {
        return array_replace(['id' => 2, 'name' => 'Group', 'headline' => '', 'tagline' => '', 'type' => 1, 'gid' => 1,
            'order_frm_tpl' => 'default', 'tpl_type' => 'default', 'hidden' => 0, 'customfields' => []], $changes);
    }
}
