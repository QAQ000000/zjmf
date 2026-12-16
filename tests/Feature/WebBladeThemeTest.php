<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\BladeTagData;
use App\Services\Theme\ThemeSelection;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebBladeThemeTest extends TestCase
{
    use ProductEditDatabase;

    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();
        $tables = ['configuration', 'system_message', 'clients', 'currencies', 'customfields', 'customfieldsvalues',
            'menu_active', 'menus', 'nav', 'friendly_links', 'news_type', 'news_menu', 'news', 'user',
            'products', 'product_groups', 'product_first_groups', 'pricing', 'user_product_bates', 'user_products',
            'product_config_links', 'product_config_groups', 'product_config_options', 'product_config_options_sub'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        foreach (['themes_templates' => 'zjmf', 'is_themes' => '1', 'domain' => 'http://localhost',
            'company_email' => '', 'main_address' => '', 'main_phone' => '', 'company_qq' => '', 'beta_version' => 'fixture',
            'company_name' => 'Fixture Cloud', 'company_profile' => 'Fixture profile', 'cookie_clientarea_nmae' => 'web-test'] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('news_type')->insert([
            ['id' => 11, 'parent_id' => 1, 'title' => 'News category', 'hidden' => 0],
            ['id' => 12, 'parent_id' => 2, 'title' => 'Help category', 'hidden' => 0],
        ]);
        DB::table('news_menu')->insert([
            ['id' => 21, 'parent_id' => 11, 'title' => 'Fixture News', 'hidden' => 0],
            ['id' => 22, 'parent_id' => 12, 'title' => 'Fixture Help', 'hidden' => 0],
        ]);
        DB::table('news')->insert([
            ['relid' => 21, 'content' => '<p>News body</p>'],
            ['relid' => 22, 'content' => '<p>Help body</p>'],
        ]);
        $this->workspace = sys_get_temp_dir().'/zjmf-web-blade-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace);
        $this->app['view']->getFinder()->prependLocation($this->workspace.'/views');
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workspace);
        parent::tearDown();
    }

    private function write(string $relative, string $source): void
    {
        $path = $this->workspace.'/views/themes/web/'.$relative.'.blade.php';
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $source);
    }

    public static function pages(): array
    {
        $root = dirname(__DIR__, 2).'/resources/views/themes/web/zjmf';
        $pages = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $page = substr($file->getPathname(), strlen($root) + 1, -10);
            if ($page === '404' || str_starts_with($page, 'common/')) {
                continue;
            }
            $path = match ($page) {
                'newscontent', 'newsarticle' => $page.'/21',
                'helpcontent', 'helparticle' => $page.'/22',
                'newscate', 'newscategory' => $page.'/11',
                'helpcate', 'helpcategory' => $page.'/12',
                default => $page,
            };
            $pages[$page] = ['/'.$path.'.html', $page];
        }
        return $pages;
    }

    #[DataProvider('pages')]
    public function test_shipped_pages_render_via_real_routes_without_public_html(string $path, string $page): void
    {
        $this->assertSame([], File::glob(public_path('themes/web/*/*.html')));
        $response = $this->get($path);
        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('<html lang="zh-CN">', $html);
        $this->assertStringNotContainsString('@tagdata', $html);
        $this->assertDoesNotMatchRegularExpression('/\{(?:\$|tagdata|include|for\b)/', $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $this->assertSame(1, substr_count($html, 'src="/browser-csrf.js"'));
        $this->assertStringContainsString('<', $html);
        $this->assertBladeContract($page, $html);
    }

    public function test_homepage_metadata_uses_site_settings_for_both_index_routes(): void
    {
        DB::table('configuration')->where('setting', 'domain')->update(['value' => 'https://hosting.example/']);
        DB::table('configuration')->insert([
            ['setting' => 'seo_desc', 'value' => '查看 <em>主机配置</em> &amp; 原价'],
            ['setting' => 'seo_keywords', 'value' => '主机, 服务器'],
        ]);

        foreach (['/', '/index.html?ref=example'] as $path) {
            $html = $this->get($path)->assertOk()
                ->assertSee('<html lang="zh-CN">', false)
                ->assertSee('<meta name="description" content="查看 主机配置 &amp; 原价" />', false)
                ->assertSee('<meta name="keywords" content="主机, 服务器" />', false)
                ->assertSee('<link rel="canonical" href="https://hosting.example/">', false)
                ->assertSee('<meta property="og:title" content="首页 - Fixture Cloud">', false)
                ->assertSee('<meta property="og:description" content="查看 主机配置 &amp; 原价">', false)
                ->assertSee('<meta property="og:url" content="https://hosting.example/">', false)
                ->getContent();
            $this->assertSame(3, substr_count($html, 'property="og:'));
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $script));
            $this->assertSame([
                '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Fixture Cloud',
                'url' => 'https://hosting.example/', 'description' => '查看 主机配置 & 原价', 'inLanguage' => 'zh-CN',
            ], json_decode($script[1], true, flags: JSON_THROW_ON_ERROR));
        }

        $this->get('/about.html')->assertOk()
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json', false)
            ->assertDontSee('property="og:', false);
    }

    public function test_homepage_metadata_falls_back_to_profile_and_visible_service_description(): void
    {
        $this->get('/')->assertOk()->assertSee('<meta name="description" content="Fixture profile" />', false);

        DB::table('configuration')->where('setting', 'company_profile')->update(['value' => '<p>&nbsp;</p>']);
        $this->get('/')->assertOk()
            ->assertSee('<meta name="description" content="提供服务器租用、服务器托管和云主机服务，支持在线查看产品配置与订购。" />', false);
    }

    public function test_homepage_with_an_invalid_site_url_still_renders(): void
    {
        DB::table('configuration')->where('setting', 'domain')->update(['value' => 'https://hosting.example?invalid=1']);

        $this->get('/')->assertOk()
            ->assertSee('<html lang="zh-CN">', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json', false)
            ->assertDontSee('property="og:', false);
    }

    public static function relatedProductPages(): array
    {
        return [
            'SSL' => ['/ssl.html', []],
            'education' => ['/solution/edu.html', ['/cloud.html', '/server.html']],
            'game' => ['/solution/game.html', ['/cloud.html']],
            'high availability' => ['/solution/highbuild.html', []],
            'high performance computing' => ['/solution/highcalculation.html', ['/cloud.html', '/server.html']],
            'online retail' => ['/solution/onlineretailers.html', ['/cloud.html']],
            'video' => ['/solution/video.html', ['/cloud.html']],
            'website' => ['/solution/website.html', ['/cloud.html']],
        ];
    }

    #[DataProvider('relatedProductPages')]
    public function test_related_product_links_resolve_from_the_rendered_page(string $path, array $expected): void
    {
        $html = $this->get($path)->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $targets = [];
        foreach ($xpath->query('//dd[contains(concat(" ", normalize-space(@class), " "), " t2 ")]//a/@href') as $href) {
            $targets[] = $href->value;
        }
        $this->assertSame($expected, $targets);
        foreach (array_unique($targets) as $target) {
            $this->get($target)->assertOk();
        }
    }

    public static function maintenancePages(): array
    {
        return array_intersect_key(self::pages(), array_flip([
            'news', 'newssearch', 'newscategory', 'newsarticle',
            'help', 'helpsearch', 'helpcategory', 'helparticle',
        ]));
    }

    #[DataProvider('maintenancePages')]
    public function test_news_and_help_pages_keep_the_maintenance_markup(string $path, string $page): void
    {
        $reason = 'Scheduled <em>maintenance</em> & upgrades';
        $this->withSession(['ADMIN_ID' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'main_tenance_mode', 'value' => '1'],
            ['setting' => 'main_tenance_mode_message', 'value' => $reason],
            ['setting' => 'seo_keywords', 'value' => 'fixture keywords'],
            ['setting' => 'seo_desc', 'value' => 'fixture description'],
        ]);

        $html = $this->get($path)->assertOk()
            ->assertSee('<title>抱歉,我们暂时进入了维护模式 - Fixture Cloud</title>', false)
            ->assertSee('<meta name="keywords" content="fixture keywords" />', false)
            ->assertSee('<meta name="description" content="fixture description" />', false)
            ->assertSee("background: url('/themes/web/zjmf/assets/images/pages/404/bg.jpg')", false)
            ->assertSee('<p>原因为'.e($reason).'</p>', false)
            ->assertDontSee($reason, false)
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="notfound"'), $page);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'), $page);
    }

    public function test_empty_maintenance_reasons_keep_the_news_content(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        DB::table('configuration')->insert(['setting' => 'main_tenance_mode', 'value' => '1']);
        $this->get('/news.html')->assertOk()->assertSee('News category')->assertDontSee('id="notfound"', false);

        foreach (['', '0'] as $reason) {
            DB::table('configuration')->updateOrInsert(['setting' => 'main_tenance_mode_message'], ['value' => $reason]);
            $this->get('/news.html')->assertOk()->assertSee('News category')->assertDontSee('id="notfound"', false);
        }
    }

    public static function productComparisonPages(): array
    {
        return [
            ['/antiddos.html', true],
            ['/colocation.html', true],
            ['/dediserver.html', true],
            ['/hosting.html', true],
            ['/nat.html', true],
            ['/server.html', false],
        ];
    }

    #[DataProvider('productComparisonPages')]
    public function test_product_comparison_visibility_and_columns(string $path, bool $visible): void
    {
        $html = $this->get($path)->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);

        $this->assertCount($visible ? 1 : 0, $xpath->query('//section[@id="duibi"]'));
        if ($visible) {
            $this->assertCount(1, $xpath->query('//section[@id="duibi"]//h2[text()="产品对比"]'));
            $this->assertCount(3, $xpath->query('//section[@id="duibi"]//div[@class="hardware-list" and count(div)=5]'));
            $this->assertCount(1, $xpath->query('//section[@id="duibi"]//img[@src="/themes/web/zjmf/assets/img/compass_weifuwu.png" and @alt=""]'));
        }
    }

    public function test_web_fragments_resolve_assets_from_the_selected_child_theme(): void
    {
        $this->app->usePublicPath($this->workspace.'/public');
        $child = 'themes/web/child';
        $background = 'assets/images/pages/404/bg.jpg';
        $icon = 'assets/img/compass_weifuwu.png';
        foreach ([$background, $icon, 'theme.config'] as $file) {
            File::ensureDirectoryExists(dirname(public_path($child.'/'.$file)));
        }
        File::put(public_path($child.'/theme.config'), "config-parent-theme: zjmf\n");
        File::put(public_path($child.'/'.$background), '');
        File::put(public_path($child.'/'.$icon), '');
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'child']);
        $this->withSession(['ADMIN_ID' => 1]);
        DB::table('configuration')->insert([
            ['setting' => 'main_tenance_mode', 'value' => '1'],
            ['setting' => 'main_tenance_mode_message', 'value' => 'Fixture maintenance'],
        ]);

        $this->get('/news.html')->assertOk()->assertSee("/$child/$background", false);
        $this->get('/colocation.html')->assertOk()->assertSee('src="/'.$child.'/'.$icon.'"', false);
        $this->withExceptionHandling();
        $this->get('/zjmf-web-maintenance.html')->assertNotFound();
        $this->get('/zjmf-product-comparison.html')->assertNotFound();
    }

    public function test_help_detail_displays_article_body_using_the_theme_html_contract(): void
    {
        DB::table('news')->where('relid', 22)->update(['content' => '<p>Article text <strong>in bold</strong></p>']);

        $this->get('/helpcontent/22.html')->assertOk()
            ->assertSee('<h3>Fixture Help</h3>', false)
            ->assertSee('<p>Article text <strong>in bold</strong></p>', false);
    }

    public function test_article_cover_path_uses_only_the_cover_filename(): void
    {
        DB::table('news_menu')->where('id', 22)->update(['head_img' => 'help-cover.png']);

        $this->get('/helpcontent/22.html')->assertOk()->assertSee('<p>Help body</p>', false);
        $article = (new \app\home\model\ViewModel())->helpContent(['html2' => 22]);
        $this->assertSame(CMF_ROOT.'/public/upload/news/help-cover.png', $article['head_img']);
        $this->assertSame('', (new \app\home\model\ViewModel())->newsContent(['html2' => 21])['head_img']);
    }

    public function test_article_pages_require_the_public_section_category_and_publication_state(): void
    {
        $this->withExceptionHandling();
        DB::table('news')->where('relid', 21)->update(['content' => htmlspecialchars('<p><code>&lt;literal&gt;</code></p>')]);
        $this->get('/newscontent/21.html')->assertOk()->assertSee('<code>&lt;literal&gt;</code>', false);
        $this->get('/newsarticle/21.html')->assertOk()->assertSee('Fixture News');
        $this->get('/helpcontent/21.html')->assertNotFound();
        $this->get('/helparticle/21.html')->assertNotFound();
        $this->get('/newscate/12.html')->assertNotFound();

        DB::table('news_menu')->where('id', 21)->update(['hidden' => 1]);
        foreach (['/newscontent/21.html', '/newsarticle/21.html', '/newsview?id=21'] as $path) {
            $this->get($path)->assertNotFound()->assertDontSee('Fixture News');
        }
        DB::table('news_menu')->where('id', 21)->update(['hidden' => 0]);
        DB::table('news_type')->where('id', 11)->update(['hidden' => 1]);
        $this->get('/newscontent/21.html')->assertNotFound();
        DB::table('news_type')->where('id', 12)->update(['hidden' => 1]);
        $this->get('/knowledgebaseview?id=22')->assertNotFound()->assertDontSee('Fixture Help');
    }

    public function test_article_seo_and_markdown_follow_the_published_article(): void
    {
        $this->withExceptionHandling();
        app(\App\Services\Content\ArticleSeoSchema::class)->ensure();
        DB::table('news_menu')->where('id', 21)->update([
            'seo_title' => '文章 SEO 标题', 'seo_description' => '说明 & 示例',
            'keywords' => 'SEO关键词', 'label' => '文章标签', 'read' => 0,
        ]);
        DB::table('news')->where('relid', 21)->update(['content' => \App\Services\Content\ArticleWriter::encodeBody(
            '<h2>测试标题</h2><p><strong>加粗</strong><code>&lt;literal&gt;</code></p>'
                .'<ul><li><a href="/catalog">商品目录</a></li></ul><script>unsafe()</script>',
        )]);

        $canonical = 'http://localhost/newscontent/21.html';
        $document = 'http://localhost/newscontent/21.md';
        $this->get('/newscontent/21.md')->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')
            ->assertHeader('Link', '<'.$canonical.'>; rel="canonical"')
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSeeInOrder(['# Fixture News', '说明 & 示例', '文章 SEO 标题', 'SEO关键词', '文章标签',
                '## 测试标题', '**加粗**', '`<literal>`', '[商品目录](/catalog)', $canonical], false)
            ->assertDontSee('unsafe()', false);
        $this->assertDatabaseHas('news_menu', ['id' => 21, 'read' => 0]);

        foreach (['/newscontent/21.html', '/newsarticle/21.html'] as $path) {
            $this->get($path)->assertOk()->assertSee('<title>文章 SEO 标题 - Fixture Cloud</title>', false)
                ->assertSee('<meta name="description" content="说明 &amp; 示例" />', false)
                ->assertSee('<meta name="keywords" content="SEO关键词" />', false)
                ->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
                ->assertSee('<link rel="alternate" type="text/markdown" href="'.$document.'">', false)
                ->assertSee('Fixture News');
        }

        $this->get('/helpcontent/21.md')->assertNotFound();
        $this->get('/newscontent/22.md')->assertNotFound();
        DB::table('news')->where('relid', 22)->update(['content' => '<p>Help body</p>'
            .'<table><tr><th>项目</th><th>值</th></tr><tr><td>端口</td><td>443</td></tr></table>']);
        $this->get('/helpcontent/22.md')->assertOk()->assertSeeInOrder([
            '# Fixture Help', 'Help body', '| 项目 | 值 |', '|---|---|', '| 端口 | 443 |',
        ], false);
        DB::table('news_menu')->where('id', 21)->update(['hidden' => 1]);
        $this->get('/newscontent/21.md')->assertNotFound()->assertDontSee('Fixture News');
        DB::table('news_type')->where('id', 12)->update(['hidden' => 1]);
        $this->get('/helpcontent/22.md')->assertNotFound()->assertDontSee('Fixture Help');
    }

    public function test_clientareaonly_and_missing_or_invalid_paths_keep_redirect_and_404_contracts(): void
    {
        $this->withExceptionHandling();
        Schema::table('news_type', static fn ($table) => $table->string('alias')->default(''));
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'clientareaonly']);
        foreach (['/', '/index.html'] as $path) {
            $this->get($path)->assertOk()->assertSee('0;url=/clientarea', false);
        }
        $this->get('/not-a-web-page')->assertNotFound()->assertSee('页面未找到')
            ->assertSee('href="/catalog"', false);
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'zjmf']);
        foreach (['/404', '/404.html', '/news/999/888.html', '/news/999.html', '/help/999.html'] as $path) {
            $this->get($path)->assertNotFound()->assertSee('页面未找到')->assertDontSee('Hostick');
        }
        $this->get('/help/1.html')->assertOk();
        $this->get('/newscontent/21.html')->assertOk()->assertSee('Fixture News');
        $this->get('/ai.txt')->assertNotFound();
        $this->get('/help/not-numeric.html')->assertNotFound();
        $this->get('/news.html?page=not-numeric')->assertNotFound();
        $this->get('/newscontent/999999.html')->assertNotFound();
        DB::table('configuration')->where('setting', 'is_themes')->update(['value' => '0']);
        $this->get('/')->assertRedirect('http://localhost/clientarea');
    }

    public function test_missing_index_falls_back_only_for_the_declared_home_route(): void
    {
        $this->withExceptionHandling();
        $this->write('without-index/other', 'Available page');
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'without-index']);

        $this->get('/')->assertRedirect('http://localhost/clientarea');
        $this->get('/other.html')->assertOk()->assertSee('Available page');
        foreach (['/index.html', '/missing', '/missing/nested', '/missing/nested/page',
            '/missing?route=web.home', '/missing?html=index'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }

    public function test_missing_index_home_fallback_follows_the_route_when_mounted_at_another_path(): void
    {
        $this->withExceptionHandling();
        $this->write('without-index/other', 'Available page');
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'without-index']);
        $router = $this->app['router'];
        $home = $router->getRoutes()->getByName('web.home');
        $this->assertNotNull($home);
        $home->setUri('mounted-site');
        $routes = new RouteCollection();
        foreach ($router->getRoutes() as $route) {
            $routes->add($route);
        }
        $router->setRoutes($routes);

        $this->get('/mounted-site?from=campaign')->assertRedirect('http://localhost/clientarea');
        $this->get('/mounted-site/unknown')->assertNotFound();
        $this->get('/unknown?route=web.home')->assertNotFound();
    }

    public function test_page_requires_a_renderable_template(): void
    {
        $this->withExceptionHandling();
        foreach (['/page', '/page?page=abc', '/page?id=1', '/page?tpl[]=login', '/page?tpl=missing-template',
            '/page?tpl=404', '/page?tpl=%2F404'] as $path) {
            $this->get($path)->assertNotFound()->assertSee('页面未找到');
        }
        $this->get('/page?tpl=login')->assertOk()->assertSee('data-testid="alternative-login"', false);
    }

    public function test_category_routes_return_404_for_empty_categories_and_pages_past_the_end(): void
    {
        $this->withExceptionHandling();
        DB::table('news_type')->insert(['id' => 13, 'parent_id' => 1, 'title' => 'Empty category', 'hidden' => 0]);
        foreach (['/newscate/11/2.html', '/newscategory/11/99.html', '/helpcate/12/99.html',
            '/helpcategory/12/2.html', '/newscate/13/1.html', '/newscate/11.html?page=99'] as $path) {
            $this->get($path)->assertNotFound()->assertSee('页面未找到');
        }
        $this->get('/newscate/11/1.html')->assertOk()->assertSee('Fixture News');
        $this->get('/helpcate/12/1.html')->assertOk()->assertSee('Fixture Help');
        foreach (range(31, 41) as $id) {
            DB::table('news_menu')->insert(['id' => $id, 'parent_id' => 11, 'title' => 'Extra article '.$id, 'hidden' => 0]);
        }
        $this->get('/newscate/11/2.html')->assertOk()->assertSee('Extra article');
        $this->get('/newscate/11/3.html')->assertNotFound();
    }

    public function test_tagdata_in_recursive_includes_loads_only_declared_viewmodel_data(): void
    {
        $this->write('independent/index', "<head></head>@tagdata('newsCate')@include('webTheme::part') {{ count(\$newsCate) }}");
        $this->write('independent/part', "@tagdata('helpCate,product[pid:1|pid:2],newsList[num:3|order:asc]')@include('webTheme::nested')");
        $this->write('independent/nested', "@tagdata('helpCate') {{ count(\$helpCate) }}");
        $path = ThemeSelection::bladePath('web', 'independent', 'index');
        $tags = app(BladeTagData::class)->declarations($path, 'web', 'independent', array_fill_keys(['newsCate', 'helpCate', 'product', 'newsList'], []));
        $this->assertSame(['newsCate' => [], 'helpCate' => [], 'product' => ['1', '2'], 'newsList' => ['num' => '3', 'order' => 'asc']], $tags);
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'independent']);
        DB::enableQueryLog();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('@tagdata', $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $data = \Tests\Support\RenderedViewData::first();
        $this->assertCount(1, $data['newsCate']);
        $this->assertCount(1, $data['helpCate']);
        $this->assertArrayHasKey('product', $data);
        $this->assertArrayNotHasKey('newsContent', $data);
        $this->assertArrayNotHasKey('helpContent', $data);
        $this->assertTrue(collect(DB::getQueryLog())->contains(fn ($query) => str_contains($query['query'], 'shd_news_type')));
    }

    public function test_web_inheritance_assets_composer_and_namespace_restoration(): void
    {
        $this->write('parent/index', "<head></head>@include('webTheme::part') @themeAsset('assets/site.css') {{ \$path }}");
        $this->write('parent/part', 'Parent');
        $this->write('child/part', 'Child {{ $value }}');
        $this->app->usePublicPath($this->workspace.'/public');
        File::ensureDirectoryExists(public_path('themes/web/child'));
        File::ensureDirectoryExists(public_path('themes/web/parent/assets'));
        File::put(public_path('themes/web/child/theme.config'), "config-parent-theme: parent\n");
        File::put(public_path('themes/web/parent/assets/site.css'), 'body{}');
        $this->assertSame(['child', 'parent'], ThemeSelection::themes('web', 'child'));
        $this->assertSame(['index' => 'index.html', 'part' => 'part.html'], ThemeSelection::webTemplates('child'));
        request()->setLaravelSession($this->app['session']->driver('array'));
        $renderer = app(BladeRenderer::class);
        $html = $renderer->renderBlade('themes.web.child.index', ['value' => '<safe>']);
        $this->assertStringContainsString('Child &lt;safe&gt;', $html);
        $this->assertStringContainsString('/themes/web/parent/assets/site.css', $html);
        $this->assertStringContainsString(' /', $html);
        $this->assertSame([], app('view')->getFinder()->getHints()['webTheme']);
        $this->assertStringContainsString('Parent', $renderer->renderBlade('themes.web.parent.index', []));
    }

    public function test_web_and_vnc_views_are_native_and_compile_with_context_safe_output(): void
    {
        $files = File::allFiles(resource_path('views/themes/web'));
        $this->assertCount(47, $files);
        $files[] = new \SplFileInfo(resource_path('views/home/dcim/novnc.blade.php'));
        foreach ($files as $file) {
            $source = file_get_contents($file->getPathname());
            foreach (['<?php', '\\think\\', '$Think', '{tagdata', '{include', 'ob_start', 'GENERATED_PREFIX'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $source, $file->getPathname());
            }
            $this->assertNotEmpty(\PhpToken::tokenize(app('blade.compiler')->compileString($source), TOKEN_PARSE));
        }
        $this->assertFileDoesNotExist(resource_path('views/home/dcim/novnc.html'));
        $html = app(BladeRenderer::class)->renderBlade('themes.web.zjmf.newscontent', [
            'setting' => ['company_name' => '<script>bad()</script>'], 'newsContent' => ['title' => '\"><script>bad()</script>',
                'content' => '<p>Safe text</p><script>bad()</script><img src=x onerror=bad()>'],
            'newsCate' => [], 'www_top' => [], 'www_bottom' => [], 'f_links' => [], 'userInfo' => [], 'Lang' => [],
        ]);
        $this->assertStringNotContainsString('<script>bad()', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringContainsString('<p>Safe text</p>', $html);
    }

    public function test_authenticated_web_header_includes_the_logout_form_token(): void
    {
        $this->withSession(['_token' => 'web-logout-token']);
        $html = app(BladeRenderer::class)->renderBlade('themes.web.zjmf.common.header', [
            'setting' => [], 'userInfo' => ['user' => ['id' => 7]], 'www_top' => [], 'Lang' => [],
        ]);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertCount(1, $xpath->query('//form[@action="/logout" and @method="post"]/input[@name="_token" and @value="web-logout-token"]'));
    }

    private array $contractCalls = [];

    private function assertBladeContract(string $page, string $html): void
    {
        $case = $this->name().'/'.$page;
        $index = $this->contractCalls[$case] = ($this->contractCalls[$case] ?? 0) + 1;
        $key = $case.'/'.$index;
        $expected = \Tests\Support\ThemeHtmlContract::baseline(static::class, $key);
        $this->assertSame($expected, \Tests\Support\ThemeHtmlContract::describe($html), $key);
    }
}
