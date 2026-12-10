<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogPublicationSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
    }

    public function test_unupgraded_database_defaults_are_read_only_with_one_schema_probe_per_request(): void
    {
        DB::enableQueryLog();
        $settings = app(PublicationSettings::class);
        foreach (range(1, 30) as $id) {
            $this->assertSame('off', $settings->read('group', $id)['publish_mode']);
            $this->assertSame('inherit', $settings->read('product', $id)['publish_mode']);
        }
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('information_schema', $queries[0]['query']);
        $settings->save('group', 2, []);
        $this->assertFalse(CatalogPublicationSchema::available());
        try {
            $settings->save('product', 4, ['seo_title' => 'Title']);
            $this->fail('A nonempty publication requires the schema upgrade.');
        } catch (HttpResponseException $error) {
            $this->assertSame(['status' => 406, 'msg' => PublicationSettings::UPGRADE_MESSAGE], json_decode($error->getResponse()->getContent(), true));
        }
    }

    public function test_save_updates_only_explicit_fields_and_empty_strings_restore_inheritance(): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, ['publish_mode' => 'on', 'seo_title' => 'Group title', 'product_title_template' => '{product_name} - {site_name}']);
        $settings->save('product', 4, ['seo_title' => 'Product title', 'seo_description' => 'Description', 'content_markdown' => '# Body']);
        $created = DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', 'product')->value('created_at');
        $settings->save('product', 4, []);
        $settings->save('product', 4, ['publish_mode' => 'off']);
        $this->assertSame('Product title', $settings->read('product', 4)['seo_title']);
        $settings->save('product', 4, ['publish_mode' => '', 'seo_title' => '']);
        $this->assertSame(array_replace($settings->defaults('product'), ['seo_description' => 'Description', 'content_markdown' => '# Body']), $settings->read('product', 4));
        $this->assertSame('on', $settings->read('group', 2)['publish_mode']);
        $this->assertSame($created, DB::table(CatalogPublicationSchema::TABLE)->where('subject_type', 'product')->value('created_at'));
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 2);
    }

    public static function badSettings(): iterable
    {
        yield 'unknown setting' => ['group', ['subject_id' => 99]];
        yield 'product cannot enable itself' => ['product', ['publish_mode' => 'on']];
        yield 'group cannot inherit' => ['group', ['publish_mode' => 'inherit']];
        yield 'non string body' => ['group', ['content_markdown' => ['nested']]];
        yield 'title too long' => ['group', ['seo_title' => str_repeat('a', 256)]];
        yield 'unknown placeholder' => ['group', ['product_title_template' => '{password}']];
        yield 'blade syntax' => ['group', ['product_title_template' => '{{product_name}}']];
        yield 'unclosed placeholder' => ['group', ['product_description_template' => '{product_name']];
        yield 'trailing brace' => ['group', ['product_description_template' => 'product_name}']];
        yield 'copied description help' => ['group', ['product_description_template' => '支持变量：{product_name} 商品名称、{group_name} 分组名称、{site_name} 站点名称、{group_description} 分组描述。']];
        yield 'copied title help' => ['group', ['product_title_template' => '支持变量: {product_name} 商品名称']];
    }

    #[DataProvider('badSettings')]
    public function test_invalid_settings_are_rejected_without_writes(string $type, array $input): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $this->assertTrue(Validator::make(['publication' => $input], PublicationSettings::rules($type))->fails());
        $this->assertDatabaseCount(CatalogPublicationSchema::TABLE, 0);
    }

    public function test_all_allowed_placeholders_and_an_empty_object_are_accepted(): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $input = ['product_description_template' => '{product_name} {group_name} {site_name} {group_description}'];
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, $input);
        $this->assertSame($input['product_description_template'], $settings->read('group', 2)['product_description_template']);
        $this->assertFalse(Validator::make(['publication' => []], PublicationSettings::rules('group'))->fails());
    }
}
