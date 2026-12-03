<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\BladeTagData;
use App\Services\Theme\ThemeSelection;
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
            if (str_starts_with($page, 'common/')) {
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
        $this->assertStringNotContainsString('@tagdata', $html);
        $this->assertDoesNotMatchRegularExpression('/\{(?:\$|tagdata|include|for\b)/', $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $this->assertSame(1, substr_count($html, 'src="/browser-csrf.js"'));
        $this->assertStringContainsString('<', $html);
        $this->assertBladeContract($page, $html);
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

    public function test_clientareaonly_and_missing_or_invalid_paths_keep_redirect_and_404_contracts(): void
    {
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'clientareaonly']);
        $this->get('/')->assertOk()->assertSee('0;url=/clientarea', false);
        $this->get('/not-a-web-page')->assertRedirect('http://localhost/clientarea');
        DB::table('configuration')->where('setting', 'themes_templates')->update(['value' => 'zjmf']);
        $this->get('/help/not-numeric.html')->assertOk()->assertSee('404');
        $this->get('/news.html?page=not-numeric')->assertOk()->assertSee('404');
        $this->get('/newscontent/999999.html')->assertOk()->assertSee('404');
        DB::table('configuration')->where('setting', 'is_themes')->update(['value' => '0']);
        $this->get('/')->assertRedirect('http://localhost/clientarea');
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
