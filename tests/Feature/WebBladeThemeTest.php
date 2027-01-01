<?php

namespace Tests\Feature;

use App\Services\Catalog\CatalogPublicationSchema;
use App\Services\Catalog\PublicationSettings;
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
use Tests\Support\WebThemeDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WebBladeThemeTest extends TestCase
{
    use ProductEditDatabase;
    use WebThemeDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootWebThemeDatabase();
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $this->closeWebThemeDatabase();
        parent::tearDown();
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
            ['setting' => 'seo_title', 'value' => '云 &amp; 主机 &quot;特惠&quot;'],
            ['setting' => 'seo_desc', 'value' => '查看 <em>主机配置</em> &amp; 原价'],
            ['setting' => 'seo_keywords', 'value' => '主机, 服务器'],
        ]);

        foreach (['/', '/index.html?ref=example'] as $path) {
            $html = $this->get($path)->assertOk()
                ->assertSee('<html lang="zh-CN">', false)
                ->assertSee('<meta name="description" content="查看 主机配置 &amp; 原价" />', false)
                ->assertSee('<meta name="keywords" content="主机, 服务器" />', false)
                ->assertSee('<link rel="canonical" href="https://hosting.example/">', false)
                ->assertSee('<title>云 &amp; 主机 &quot;特惠&quot;</title>', false)
                ->assertSee('<meta property="og:title" content="云 &amp; 主机 &quot;特惠&quot;">', false)
                ->assertSee('<h1 class="qr-banner__title">Fixture Cloud</h1>', false)
                ->assertSee('<p class="qr-banner__subtitle">查看 主机配置 &amp; 原价</p>', false)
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
    }

    public function test_homepage_uses_only_configured_descriptions_and_omits_empty_metadata(): void
    {
        DB::table('configuration')->insert(['setting' => 'seo_title', 'value' => '  ']);
        $this->get('/')->assertOk()
            ->assertSee('<meta property="og:title" content="Fixture Cloud">', false)
            ->assertSee('<meta name="keywords" content="Fixture Cloud" />', false)
            ->assertSee('<meta name="description" content="Fixture profile" />', false);

        DB::table('configuration')->where('setting', 'company_profile')->update(['value' => '<p>&nbsp;</p>']);
        $html = $this->get('/')->assertOk()
            ->assertDontSee('name="description"', false)
            ->assertDontSee('property="og:description"', false)
            ->assertSee('<title>Fixture Cloud</title>', false)
            ->getContent();
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $script));
        $this->assertArrayNotHasKey('description', json_decode($script[1], true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_homepage_links_public_groups_to_cart_and_visible_help_without_per_item_queries(): void
    {
        app(CatalogPublicationSchema::class)->ensure();
        $settings = app(PublicationSettings::class);
        DB::table('product_first_groups')->insert([['id' => 1, 'name' => 'Cloud'], ['id' => 2, 'name' => 'Servers']]);
        foreach (range(1, 42) as $id) {
            DB::table('product_groups')->insert(['id' => $id, 'gid' => $id === 42 ? 2 : 1, 'order' => $id,
                'name' => 'Group &amp; '.$id, 'tagline' => '.', 'headline' => 'Heading '.$id, 'order_frm_tpl' => 'qrccart']);
            $settings->save('group', $id, ['publish_mode' => $id === 1 ? 'off' : 'on']);
            if ($id !== 2) {
                DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Plan '.$id,
                    'type' => 'other', 'p_uid' => $id === 3 ? 7 : 0, 'hidden' => $id === 4 ? 1 : 0]);
            }
        }
        $settings->save('product', 5, ['publish_mode' => 'off']);
        DB::table('products')->insert(['id' => 50, 'gid' => 6, 'name' => 'Another plan', 'type' => 'other']);
        DB::table('news_menu')->insert(['id' => 23, 'parent_id' => 12, 'title' => 'Draft', 'hidden' => 1]);
        DB::enableQueryLog();
        $html = $this->get('/')->assertOk()->assertSeeInOrder(['Group &amp; 6', 'Group &amp; 42', 'Group &amp; 7'], false)
            ->assertSee('Heading 6')->assertSee('href="/catalog"', false)->assertSee('href="/knowledgebaseview?id=22"', false)
            ->assertSee('Fixture Help')->assertDontSee('Fixture News')->assertDontSee('Draft')->getContent();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $this->assertSame(1, $queries->filter(fn ($sql) => str_contains($sql, 'shd_catalog_publications')
            && !str_contains($sql, 'sqlite_master') && !str_contains($sql, 'information_schema.tables'))->count());
        $this->assertFalse($queries->contains(fn ($sql) => str_contains($sql, 'shd_pricing')));
        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $links = $document->querySelectorAll('section[aria-labelledby="qr-plans"] a[href^="/cart"]');
        $this->assertSame([
            '/cart', '/cart?fid=1&gid=6', '/cart?fid=2&gid=42', '/cart?fid=1&gid=7', '/cart?fid=1&gid=8',
            '/cart?fid=1&gid=9', '/cart?fid=1&gid=10', '/cart?fid=1&gid=11', '/cart?fid=1&gid=12',
        ], array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($links)));
        $cards = $document->querySelectorAll('.qr-discover__plan');
        $this->assertSame(8, $cards->length);
        foreach ([6, 42, 7, 8, 9, 10, 11, 12] as $index => $id) {
            $card = $cards->item($index);
            $this->assertSame(2, $card->querySelectorAll('a')->length);
            $this->assertSame('/catalog/groups/'.$id, $card->querySelector('h3 a')->getAttribute('href'));
            $this->assertSame('Group & '.$id, $card->querySelector('h3 a')->textContent);
            $this->assertSame('立即选购 Group & '.$id, $card->querySelector('.qr-discover__buy')->getAttribute('aria-label'));
        }
        DB::table('product_first_groups')->update(['hidden' => 1]);
        DB::table('news_type')->where('id', 12)->update(['hidden' => 1]);
        $this->get('/index.html')->assertOk()->assertDontSee('class="qr-container qr-discover"', false);
    }

    public function test_homepage_can_show_help_without_catalogue_schema_and_skips_unavailable_sections(): void
    {
        DB::table('news_menu')->where('id', 22)->update(['title' => 'Help &amp; &lt;b&gt;info&lt;/b&gt;']);
        $this->get('/')->assertOk()->assertSee('Help &amp; &lt;b&gt;info&lt;/b&gt;', false)->assertDontSee('id="qr-plans"', false);
        $this->assertFalse(Schema::hasTable('catalog_publications'));
        Schema::drop('news');
        $this->get('/')->assertOk()->assertDontSee('id="qr-guides"', false);
    }

    public function test_homepage_without_a_brand_omits_placeholder_branding(): void
    {
        DB::table('configuration')->where('setting', 'company_name')->update(['value' => '']);

        $this->get('/')->assertOk()
            ->assertDontSee('首页 -')
            ->assertDontSee('property="og:title"', false)
            ->assertDontSee('class="qr-banner__title"', false)
            ->assertDontSee('欢迎来到')
            ->assertSee('购买产品');
    }

    public function test_homepage_with_an_invalid_site_url_still_renders(): void
    {
        DB::table('configuration')->where('setting', 'domain')->update(['value' => 'https://hosting.example?invalid=1']);

        $this->get('/')->assertOk()
            ->assertSee('<html lang="zh-CN">', false)
            ->assertDontSee('id="qr-guides"', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json', false)
            ->assertDontSee('property="og:', false);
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
        $this->writeWebView('without-index/other', 'Available page');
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
        $this->writeWebView('without-index/other', 'Available page');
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

    public function test_tagdata_in_recursive_includes_loads_only_declared_viewmodel_data(): void
    {
        $this->writeWebView('independent/index', "<head></head>@tagdata('newsCate')@include('webTheme::part') {{ count(\$newsCate) }}");
        $this->writeWebView('independent/part', "@tagdata('helpCate,product[pid:1|pid:2],newsList[num:3|order:asc]')@include('webTheme::nested')");
        $this->writeWebView('independent/nested', "@tagdata('helpCate') {{ count(\$helpCate) }}");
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
        $this->writeWebView('parent/index', "<head></head>@include('webTheme::part') @themeAsset('assets/site.css') {{ \$path }}");
        $this->writeWebView('parent/part', 'Parent');
        $this->writeWebView('child/part', 'Child {{ $value }}');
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
        $this->assertCount(2, $files);
        $files[] = new \SplFileInfo(resource_path('views/home/dcim/novnc.blade.php'));
        foreach ($files as $file) {
            $source = file_get_contents($file->getPathname());
            foreach (['<?php', '\\think\\', '$Think', '{tagdata', '{include', 'ob_start', 'GENERATED_PREFIX'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $source, $file->getPathname());
            }
            $this->assertNotEmpty(\PhpToken::tokenize(app('blade.compiler')->compileString($source), TOKEN_PARSE));
        }
        $this->assertFileDoesNotExist(resource_path('views/home/dcim/novnc.html'));
        $html = app(BladeRenderer::class)->renderBlade('themes.web.zjmf.index', [
            'setting' => ['company_name' => '<script>bad()</script>'],
            'www_top' => [], 'www_bottom' => [], 'f_links' => [], 'userInfo' => [], 'Lang' => [],
        ]);
        $this->assertStringNotContainsString('<script>bad()', $html);
        $this->assertStringContainsString('&lt;script&gt;bad()&lt;/script&gt;', $html);
    }

    public function test_authenticated_web_header_includes_the_logout_form_token(): void
    {
        $this->withSession(['_token' => 'web-logout-token']);
        $html = app(BladeRenderer::class)->renderBlade('themes.web.zjmf.index', [
            'setting' => ['company_name' => 'Fixture Cloud'], 'userInfo' => ['user' => ['id' => 7]],
            'www_top' => [], 'www_bottom' => [], 'f_links' => [], 'Lang' => [],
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
        $actual = \Tests\Support\ThemeHtmlContract::describe($html);
        if (\Tests\Support\ThemeHtmlContract::isUpdating()) {
            \Tests\Support\ThemeHtmlContract::record(static::class, $key, $actual);

            return;
        }
        $expected = \Tests\Support\ThemeHtmlContract::baseline(static::class, $key);
        $this->assertSame($expected, $actual, $key);
    }
}
