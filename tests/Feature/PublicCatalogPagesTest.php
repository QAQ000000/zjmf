<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Http\Middleware\CatalogPurchaseMetadata;
use App\Services\Catalog\PublicationSettings;
use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PublicCatalogPagesTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'products', 'product_groups', 'product_first_groups', 'currencies',
            'pricing', 'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub']);
        Schema::table('product_groups', static fn ($table) => $table->string('alias')->default(''));
        app(CatalogPublicationSchema::class)->ensure();
        DB::table('configuration')->insert([
            ['setting' => 'domain', 'value' => 'https://catalog.example.test'],
            ['setting' => 'company_name', 'value' => 'Example & Co'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Cloud']);
        DB::table('product_groups')->insert(['id' => 2, 'gid' => 1, 'name' => 'Public plans', 'headline' => 'Plan heading',
            'tagline' => 'Group specification', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom', 'alias' => 'plans']);
        $this->product(3);
        app(PublicationSettings::class)->save('group', 2, ['publish_mode' => 'on', 'seo_title' => 'Group SEO',
            'seo_description' => 'Group description', 'seo_keywords' => 'cloud, service,cloud',
            'product_title_template' => '{product_name} | {group_name} | {site_name}',
            'product_description_template' => '{product_name}: {group_description}', 'content_markdown' => 'Group **notes**']);
        $this->withoutExceptionHandling([\Symfony\Component\HttpKernel\Exception\HttpException::class]);
        Http::preventStrayRequests();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request', 'downstreamRequest', 'batch', 'batchPost');
    }

    public function test_html_markdown_and_json_ld_share_inherited_metadata_and_fractional_public_prices(): void
    {
        $html = $this->get('/catalog/products/3')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $html->assertSee('<title>Product 3 | Public plans | Example &amp; Co</title>', false)
            ->assertSee('Product 3: Group description')->assertSee('10.30 CNY')->assertSee('100.50 CNY')
            ->assertSee('Group <strong>notes</strong>', false)->assertDontSee('supplier-secret');
        $graph = $this->graph($html->getContent());
        $this->assertSame('Product', $graph[0]['@type']);
        $this->assertSame(['10.30', '100.50'], array_column($graph[0]['offers'], 'price'));
        $this->assertSame('CNY', $graph[0]['offers'][0]['priceCurrency']);
        $this->assertSame('BreadcrumbList', $graph[1]['@type']);
        $md = $this->get('/catalog/products/3.md')->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('Link', '<https://catalog.example.test/catalog/products/3>; rel="canonical"');
        $md->assertSee('10.30 CNY', false)->assertSee('100.50 CNY', false)->assertSee('Group **notes**', false);
        $this->get('/catalog/groups/2')->assertOk()->assertSee('<title>Group SEO</title>', false)
            ->assertSee('content="Group description"', false)->assertSee('10.30 CNY');
        $this->get('/catalog/groups/2.md')->assertOk()->assertSee('/catalog/products/3.md');
        $this->get('/catalog/index.md')->assertOk()->assertSee('/catalog/groups/2.md');
    }

    public function test_group_fallback_uses_only_public_products_on_the_current_page(): void
    {
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, ['seo_title' => '', 'seo_description' => '.']);
        DB::table('product_groups')->where('id', 2)->update(['headline' => '。', 'tagline' => '']);
        $this->product(4);
        $settings->save('product', 4, ['publish_mode' => 'off']);
        $description = 'Public plans分组提供Product 3的配置与报价。';
        $html = $this->get('/catalog/groups/2')->assertOk()
            ->assertSee('<title>Public plans - 配置与报价 | Example &amp; Co</title>', false)
            ->assertSee('content="'.$description.'"', false)->assertDontSee('Product 4')
            ->assertDontSee('同类分组')->getContent();
        $this->assertSame($description, $this->graph($html)[0]['description']);
        $this->get('/catalog/groups/2.md')->assertOk()->assertSee($description)->assertDontSee('Product 4');
        $settings->save('product', 3, ['publish_mode' => 'off']);
        $this->get('/catalog/groups/2')->assertOk()->assertDontSee('Product 3')->assertSee('本页暂无公开商品');
    }

    public function test_related_groups_are_distinct_public_siblings_in_catalogue_order_with_a_four_link_limit(): void
    {
        DB::table('product_first_groups')->insert(['id' => 2, 'name' => 'Other']);
        $settings = app(PublicationSettings::class);
        foreach (range(4, 13) as $id) {
            DB::table('product_groups')->insert(['id' => $id, 'gid' => $id === 4 ? 2 : 1,
                'name' => 'Sibling &amp; '.$id, 'order' => $id === 13 ? 0 : $id, 'hidden' => $id === 5 ? 1 : 0]);
            $settings->save('group', $id, ['publish_mode' => $id === 6 ? 'off' : 'on']);
            if ($id !== 7) {
                $this->product($id, false);
                DB::table('products')->where('id', $id)->update(['gid' => $id]);
            }
        }
        $settings->save('product', 8, ['publish_mode' => 'off']);
        $this->product(14, false);
        DB::table('products')->where('id', 14)->update(['gid' => 13]);
        foreach (['', '.md'] as $suffix) {
            $body = $this->get('/catalog/groups/2'.$suffix)->assertOk()->assertSeeInOrder([
                '同类分组', '/catalog/groups/13', '/catalog/groups/9', '/catalog/groups/10', '/catalog/groups/11',
            ])->getContent();
            $this->assertSame(4, substr_count($body, 'Sibling'));
            $this->assertStringNotContainsString('/catalog/groups/12', $body);
        }
    }

    public static function specifications(): iterable
    {
        $list = '<li>核心：2核</li><li>内存：2GB</li>';
        foreach (['raw', 'encoded', 'double encoded'] as $type) {
            yield $type => [$list, "- 核心：2核\n- 内存：2GB", '<li>内存：2GB</li>', '核心：2核 内存：2GB'];
            $list = htmlspecialchars($list);
        }
        yield 'line breaks' => ['CPU：&lt;strong&gt;2核&lt;/strong&gt;&lt;br/&gt;内存：2G',
            "CPU：**2核**  \n内存：2G", '<strong>2核</strong><br', 'CPU：2核 内存：2G'];
        yield 'table' => ['<table><tr><td>规格</td><td>容量</td></tr><tr><td>磁盘</td><td>60G</td></tr></table>',
            '| 磁盘 | 60G |', '<td>60G</td>', '规格 容量 磁盘 60G'];
        yield 'native' => ["### 用途\n\n- **建站**\n- [教程](/guide)", '- **建站**', '<a href="/guide">教程</a>', '用途 建站 教程'];
        yield 'inline example' => ['支持 `<br>` 换行', '`<br>`', '<code>&lt;br&gt;</code>', '支持 <br> 换行'];
        yield 'fenced example' => ["示例\n\n```html\n<p>服务器</p>\n```", "```\n<p>服务器</p>\n```",
            '<pre><code>&lt;p&gt;服务器&lt;/p&gt;', '示例 <p>服务器</p>'];
        yield 'native table' => ["|配置|默认|\n|---|---|\n|CPU|2核|", '| CPU | 2核 |', '<td>2核</td>', '配置 默认 CPU 2核'];
        yield 'plain' => ['2 &lt; 3 &amp; 5 &gt; 4', '2 &lt; 3', '2 &lt; 3 &amp; 5 &gt; 4', '2 < 3 & 5 > 4'];
    }

    #[DataProvider('specifications')]
    public function test_public_specifications_preserve_structure_and_supply_plain_metadata(string $source, string $markdown, string $html, string $summary): void
    {
        DB::table('products')->where('id', 3)->update(['description' => $source]);
        DB::table('product_groups')->where('id', 2)->update(['headline' => '。', 'tagline' => '.']);
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, ['seo_description' => ' . ', 'product_description_template' => '{product_name}：{group_description}']);
        $settings->save('product', 3, ['content_markdown' => 'Product **notes**']);
        $page = $this->get('/catalog/products/3')->assertOk()->assertSee($html, false)
            ->assertSee('Product <strong>notes</strong>', false)->assertSee('Group <strong>notes</strong>', false)
            ->assertSee('content="'.e('Product 3：'.$summary).'"', false)->assertDontSee('&lt;li&gt;', false);
        $this->assertSame('Product 3：'.$summary, $this->graph($page->getContent())[0]['description']);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee($markdown, false)
            ->assertSee('Product **notes**', false)->assertSee('Group **notes**', false)->assertSee('10.30 CNY');
        $this->assertSame($source, DB::table('products')->where('id', 3)->value('description'));
    }

    public function test_default_descriptions_skip_placeholders_and_obey_explicit_overrides(): void
    {
        $settings = app(PublicationSettings::class);
        $settings->save('group', 2, ['seo_description' => '.', 'product_description_template' => '']);
        DB::table('product_groups')->where('id', 2)->update(['tagline' => '<p>。 </p>']);
        $this->get('/catalog/groups/2')->assertOk()->assertSee('content="Plan heading"', false);
        $this->get('/catalog/products/3')->assertOk()->assertSee('Product 3：Plan heading');
        DB::table('product_groups')->where('id', 2)->update(['headline' => '']);
        $this->get('/catalog/products/3')->assertOk()->assertSee('Product 3：Public specification');
        $settings->save('product', 3, ['seo_description' => 'My own summary']);
        $this->get('/catalog/products/3')->assertOk()->assertSee('content="My own summary"', false);
    }

    public function test_untrusted_or_unfinished_descriptions_cannot_hide_the_generated_purchase_section(): void
    {
        foreach (['&lt;script&gt;bad()&lt;/script&gt;&lt;b&gt;Facts&lt;/b&gt;', "[Facts](javascript:bad)\n\n```\ncode"] as $source) {
            DB::table('products')->where('id', 3)->update(['description' => $source]);
            foreach (['', '.md'] as $suffix) {
                $this->get('/catalog/products/3'.$suffix)->assertOk()->assertSee('Facts')->assertDontSee('bad()')
                    ->assertDontSee('javascript:bad')->assertSee($suffix ? '## 公开原价' : '<h2>公开原价</h2>', false)
                    ->assertSee('10.30 CNY')->assertSee('前往订购');
            }
        }
    }

    public static function emptyDescriptions(): iterable
    {
        yield 'legacy null' => [null];
        yield 'empty string' => [''];
    }

    #[DataProvider('emptyDescriptions')]
    public function test_optional_business_description_renders_in_html_and_markdown_without_changing_the_stored_value(?string $description): void
    {
        DB::table('products')->where('id', 3)->update(['description' => $description]);
        $html = $this->get('/catalog/products/3')->assertOk()->assertSee('Product 3: Group description');
        $this->assertSame('Product 3: Group description', $this->graph($html->getContent())[0]['description']);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('10.30 CNY');

        // Also exercise the plain-text fallback when no group description is available.
        DB::table('product_groups')->where('id', 2)->update(['headline' => '', 'tagline' => '']);
        app(PublicationSettings::class)->save('group', 2, ['seo_description' => '', 'product_description_template' => '{group_description}']);
        $this->get('/catalog/products/3')->assertOk();
        $this->get('/catalog/products/3.md')->assertOk();
        $this->assertSame($description, DB::table('products')->where('id', 3)->value('description'));
    }

    public function test_product_overrides_and_keyword_extension_can_be_cleared_back_to_live_group_templates(): void
    {
        $settings = app(PublicationSettings::class);
        $settings->save('product', 3, ['seo_title' => 'Unique title', 'seo_description' => 'Unique description',
            'seo_keywords' => 'service, special', 'content_markdown' => 'Product supplement']);
        $this->get('/catalog/products/3')->assertOk()->assertSee('<title>Unique title</title>', false)
            ->assertSee('cloud, service, special')->assertSee('Unique description')->assertSee('Product supplement');
        $settings->save('product', 3, ['seo_title' => '', 'seo_description' => '']);
        $settings->save('group', 2, ['product_title_template' => '{product_name} changed', 'seo_description' => 'Updated group']);
        $this->get('/catalog/products/3')->assertOk()->assertSee('<title>Product 3 changed</title>', false)
            ->assertSee('Product 3: Updated group')->assertSee('Product supplement');
        $this->assertSame('', $settings->read('product', 3)['seo_title']);
    }

    public static function unpublishedStates(): iterable
    {
        yield 'hidden product' => ['products', 'hidden', 1];
        yield 'retired product' => ['products', 'retired', 1];
        yield 'private product' => ['products', 'p_uid', 77];
        yield 'hidden second group' => ['product_groups', 'hidden', 1];
        yield 'hidden first group' => ['product_first_groups', 'hidden', 1];
        yield 'special uuid group' => ['product_groups', 'order_frm_tpl', 'uuid'];
        yield 'disabled product publication' => ['product-publication', 'publish_mode', 'off'];
        yield 'disabled group publication' => ['group-publication', 'publish_mode', 'off'];
    }

    #[DataProvider('unpublishedStates')]
    public function test_unpublished_entities_disappear_from_both_representations_lists_and_sitemap(string $table, string $field, mixed $value): void
    {
        if (str_ends_with($table, '-publication')) {
            $type = str_starts_with($table, 'group') ? 'group' : 'product';
            app(PublicationSettings::class)->save($type, $type === 'group' ? 2 : 3, [$field => $value]);
        } else {
            DB::table($table)->update([$field => $value]);
        }
        $this->get('/catalog/products/3')->assertNotFound();
        $this->get('/catalog/products/3.md')->assertNotFound();
        $this->get('/catalog/sitemap/products-1.xml')->assertNotFound();
        $response = $this->get('/catalog/groups/2');
        $this->assertStringNotContainsString('/catalog/products/3', $response->getContent());
        Http::assertNothingSent();
    }

    public function test_price_stock_description_and_publication_changes_are_visible_on_the_next_request_without_snapshot_rebuilds(): void
    {
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('10.30 CNY');
        DB::table('pricing')->where('relid', 3)->update(['monthly' => '20.66']);
        DB::table('products')->where('id', 3)->update([
            'description' => '<p>Updated facts</p>', 'api_type' => 'zjmf_api',
            'stock_control' => 0, 'upstream_stock_control' => 1, 'upstream_qty' => 0,
        ]);
        $response = $this->get('/catalog/products/3')->assertOk()->assertSee('20.79 CNY')->assertSee('Updated facts')->assertSee('暂时缺货');
        $this->assertSame('https://schema.org/OutOfStock', $this->graph($response->getContent())[0]['offers'][0]['availability']);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('20.79 CNY')->assertSee('Updated facts');
        DB::table('products')->where('id', 3)->delete();
        $this->get('/catalog/products/3')->assertNotFound();
    }

    public function test_inherited_description_preserves_multibyte_characters_next_to_punctuation(): void
    {
        DB::table('products')->where('id', 3)->update(['name' => 'CDN普通']);
        app(PublicationSettings::class)->save('group', 2, [
            'publish_mode' => 'on', 'product_description_template' => ' ：{product_name}： ',
        ]);
        $this->get('/catalog/products/3')->assertOk()->assertSee('content="CDN普通"', false);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee("CDN普通\n", false);
    }

    public function test_legacy_template_help_text_is_ignored_in_public_product_metadata(): void
    {
        DB::table(CatalogPublicationSchema::TABLE)->where(['subject_type' => 'group', 'subject_id' => 2])->update([
            'product_title_template' => '支持变量：{product_name} 商品名称',
            'product_description_template' => '支持变量：{product_name} 商品名称、{group_name} 分组名称、{site_name} 站点名称、{group_description} 分组描述。',
        ]);

        $html = $this->get('/catalog/products/3')->assertOk()->assertDontSee('支持变量')
            ->assertSee('<title>Product 3 - Public plans | Example &amp; Co</title>', false);
        $this->assertSame('Product 3：Group description', $this->graph($html->getContent())[0]['description']);
        $this->get('/catalog/products/3.md')->assertOk()->assertDontSee('支持变量')->assertSee('Product 3：Group description');
    }

    public function test_llms_index_reuses_public_documents_and_excludes_unpublished_groups(): void
    {
        $document = $this->get('/catalog/index.md')->assertOk()->getContent();
        $index = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('https://catalog.example.test/catalog/groups/2.md', false);
        $this->assertSame($document, $index->getContent());

        app(PublicationSettings::class)->save('group', 2, ['publish_mode' => 'off']);
        $this->get('/llms.txt')->assertOk()->assertDontSee('/catalog/groups/2.md', false);
    }

    public function test_cart_canonical_uses_the_original_query_and_preserves_noindex_for_purchase_actions(): void
    {
        $middleware = app(CatalogPurchaseMetadata::class);
        $render = static function (Request $request) {
            $request->query->add(['pid' => 3, 'fid' => 1]);
            return response('cart');
        };
        foreach (['GET', 'HEAD'] as $method) {
            $headers = $middleware->handle(Request::create('/cart?gid=2', $method), $render)->headers;
            $this->assertSame('<https://catalog.example.test/catalog/groups/2>; rel="canonical"', $headers->get('Link'));
            $this->assertFalse($headers->has('X-Robots-Tag'));
        }
        foreach (['action=viewcart', 'pid=3', 'i=0', 'keywords=cloud', 'statuscart=checkout'] as $query) {
            $headers = $middleware->handle(Request::create('/cart?gid=2&'.$query), $render)->headers;
            $this->assertSame('noindex, follow', $headers->get('X-Robots-Tag'));
            $this->assertFalse($headers->has('Link'));
        }
    }

    public function test_customer_state_query_parameters_and_host_header_do_not_change_public_offers_or_canonical_domain(): void
    {
        $plain = $this->get('/catalog/products/3')->assertOk()->getContent();
        $this->withSession(['uid' => 777, 'currency' => 2, 'promo' => 'PRIVATE'])
            ->withHeaders(['Host' => 'untrusted.example.test', 'Authorization' => 'JWT private'])
            ->get('/catalog/products/3?currency=2&currencyid=2&uid=777&promocode=PRIVATE&sub_id[9]=99')
            ->assertOk()->assertContent($plain);
    }

    public function test_markdown_supplements_and_metadata_cannot_break_out_into_active_html(): void
    {
        app(PublicationSettings::class)->save('product', 3, ['seo_title' => '\"><script>alert(1)</script>',
            'content_markdown' => '<script>window.bad=1</script> [danger](javascript:alert(2))']);
        DB::table('products')->where('id', 3)->update(['name' => '</script><script>window.bad=3</script>',
            'description' => '<p>Safe facts</p><img src=x onerror="window.bad=4"><script>window.bad=5</script>']);
        $html = $this->get('/catalog/products/3')->assertOk()->assertSee('Safe facts')->getContent();
        $this->assertStringNotContainsString('<script>window.bad', $html);
        $this->assertStringNotContainsString('onerror=', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertSame('</script><script>window.bad=3</script>', $this->graph($html)[0]['name']);
    }

    public function test_legacy_entities_are_decoded_once_before_output_context_escaping(): void
    {
        DB::table('products')->where('id', 3)->update(['name' => 'Plan &amp; &lt;One&gt;']);
        DB::table('product_groups')->where('id', 2)->update(['name' => 'Group &amp; Two']);
        $html = $this->get('/catalog/products/3')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Plan &amp; &lt;One&gt; | Group &amp; Two | Example &amp; Co</title>', $html);
        $this->assertSame('Plan & <One>', $this->graph($html)[0]['name']);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('Plan & \\<One\\>', false)->assertSee('Group & Two', false);
    }

    public function test_invalid_configured_domain_cannot_become_a_canonical_header(): void
    {
        DB::table('configuration')->where('setting', 'domain')->update(['value' => "https://example.test/\r\nInjected:value"]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('请配置有效的站点域名');
        $this->get('/catalog/products/3.md');
    }

    public function test_numeric_url_boundaries_return_not_found_instead_of_overflow_errors(): void
    {
        // Route matching must also survive the legacy generic theme catch-alls.
        foreach (['/catalog/products/'.str_repeat('9', 30), '/catalog/groups/'.str_repeat('9', 30).'.md',
            '/catalog/sitemap/products-'.str_repeat('9', 30).'.xml'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get('/catalog/products/9999999999')->assertNotFound();
        $this->get('/catalog/sitemap/products-999999999.xml')->assertNotFound();
    }

    public function test_group_business_updates_refresh_inherited_product_document_and_sitemap_dates(): void
    {
        $time = time() + 60;
        DB::table('product_groups')->where('id', 2)->update(['name' => 'Renamed group', 'update_time' => $time]);
        $this->get('/catalog/products/3.md')->assertOk()->assertSee('Renamed group')
            ->assertSee(date('Y-m-d H:i:s P', $time), false);
        $this->get('/catalog/sitemap/products-1.xml')->assertOk()->assertSee(date('c', $time), false);
    }

    public function test_paginated_group_and_sitemap_are_bounded_and_have_only_public_urls(): void
    {
        for ($id = 4; $id <= 1003; $id++) {
            $this->product($id, false);
        }
        $page = $this->get('/catalog/groups/2?page=2')->assertOk()->getContent();
        $url = 'https://catalog.example.test/catalog/groups/2?page=2';
        $this->assertStringContainsString('<title>Group SEO（第 2 页）</title>', $page);
        $this->assertStringContainsString('rel="canonical" href="'.$url.'"', $page);
        $this->assertSame($url, $this->graph($page)[0]['url']);
        $this->assertSame($url, $this->graph($page)[1]['itemListElement'][1]['item']);
        $this->assertSame(20, substr_count($page, '>Markdown</a>'));
        $this->assertStringContainsString('rel="next"', $page);
        $this->get('/catalog/groups/2.md?page=2')->assertOk()
            ->assertSee('来源：'.$url, false)
            ->assertSee('/catalog/groups/2.md?page=1', false)->assertSee('/catalog/groups/2.md?page=3', false);
        $first = simplexml_load_string($this->get('/catalog/sitemap/products-1.xml')->assertOk()->getContent());
        $second = simplexml_load_string($this->get('/catalog/sitemap/products-2.xml')->assertOk()->getContent());
        $this->assertCount(1000, $first->url);
        $this->assertCount(1, $second->url);
        $declaration = '<?xml version="1.0" encoding="UTF-8"?>';
        $index = $this->get('/sitemap.xml')->assertOk()->assertSee('/catalog/sitemap/products-2.xml')->getContent();
        $catalog = $this->get('/catalog/sitemap/catalog-1.xml')->assertOk()->assertSee('https://catalog.example.test/catalog')->getContent();
        $this->assertStringStartsWith($declaration, $index);
        $this->assertStringStartsWith($declaration, $catalog);
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: https://catalog.example.test/sitemap.xml');
        $this->get('/catalog/groups/2?page=999')->assertNotFound();
        $this->get('/catalog/groups/2?page[]=2')->assertNotFound();
    }

    public function test_request_queries_stay_bounded_and_do_not_write_business_data_or_load_clients(): void
    {
        $counts = [];
        foreach ([1, 20, 1000] as $count) {
            if ($count > 1) {
                for ($id = 4; $id < $count + 3; $id++) {
                    if (!DB::table('products')->where('id', $id)->exists()) {
                        $this->product($id);
                    }
                }
            }
            app(SiteDataCache::class)->clear();
            DB::connection()->flushQueryLog();
            DB::connection()->enableQueryLog();
            $start = hrtime(true);
            $this->get('/catalog/groups/2')->assertOk();
            $queries = DB::getQueryLog();
            DB::connection()->disableQueryLog();
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
                $this->assertDoesNotMatchRegularExpression('/\b(?:shd_clients|shd_user_product_bates|shd_host)\b/', $query['query']);
            }
            $counts[] = count($queries);
            fwrite(STDERR, sprintf("catalog candidates=%d queries=%d sql_ms=%.2f wall_ms=%.2f\n", $count, count($queries), array_sum(array_column($queries, 'time')), (hrtime(true) - $start) / 1e6));
        }
        $this->assertSame($counts[1], $counts[2]);
        $this->assertLessThanOrEqual(14, max($counts));
    }

    public function test_empty_old_database_and_maintenance_do_not_expose_unpublished_products(): void
    {
        Schema::drop('catalog_publications');
        $this->get('/catalog')->assertOk()->assertSee('暂无公开商品分组');
        $this->get('/catalog/products/3')->assertNotFound();
        DB::table('configuration')->insert(['setting' => 'main_tenance_mode', 'value' => '1']);
        $this->get('/catalog')->assertStatus(503);
        $this->get('/sitemap.xml')->assertStatus(503);
    }

    private function product(int $id, bool $priced = true): void
    {
        DB::table('products')->insert(['id' => $id, 'gid' => 2, 'name' => 'Product '.$id, 'description' => '<p>Public specification</p>',
            'type' => 'other', 'api_type' => 'normal', 'pay_type' => json_encode(['pay_type' => 'recurring']),
            'config_option1' => 'supplier-secret', 'update_time' => 1730000000]);
        if ($priced) {
            $prices = [];
            foreach (config('price_type') as [$price, $setup]) {
                $prices[$price] = '-1.00';
                $prices[$setup] = '0.00';
            }
            DB::table('pricing')->insert(['type' => 'product', 'relid' => $id, 'currency' => 1]
                + array_replace($prices, ['monthly' => '10.17', 'msetupfee' => '0.13', 'annually' => '100.17', 'asetupfee' => '0.33']));
        }
    }

    private function graph(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match));
        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];
    }
}
