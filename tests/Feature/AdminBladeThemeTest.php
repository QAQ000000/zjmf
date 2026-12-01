<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PluginController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminBladeThemeTest extends TestCase
{
    use ProductEditDatabase;

    private const UNTRUSTED_TEXT = 'O\'Reilly </script><script>window.unwanted()</script> " onmouseover="unwanted()';

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();
        $this->createProductEditTables(['configuration', 'user', 'plugin', 'auth_rule']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => self::UNTRUSTED_TEXT]);
        DB::table('configuration')->insert(['setting' => 'domain', 'value' => 'http://localhost']);
        DB::table('auth_rule')->insert([
            ['id' => 5, 'pid' => 0, 'name' => 'test-top', 'title' => 'Site menu', 'url' => '/home', 'status' => 1, 'is_display' => 1],
            ['id' => 6, 'pid' => 5, 'name' => 'test-child', 'title' => self::UNTRUSTED_TEXT, 'url' => '/orders', 'status' => 1, 'is_display' => 1],
            ['id' => 7, 'pid' => 0, 'name' => 'test-plugin', 'title' => '插件', 'url' => '/admin/plugins', 'status' => 1, 'is_display' => 1],
        ]);
        $this->withoutExceptionHandling();
    }

    public function test_admin_index_and_plugins_keep_the_admin_session_boundary(): void
    {
        foreach (['/admin/index', '/admin/plugins'] as $url) {
            $this->getJson($url.'?admin_id=1')->assertOk()->assertJsonPath('status', 405);
        }
        $html = $this->withSession(['ADMIN_ID' => 1])->get('/admin/index')->assertOk()->getContent();

        $this->assertStringContainsString('/admin/themes/default/assets/js/jquery.min.js', $html);
        $this->assertStringContainsString('id="side-menu-diy"', $html);
        $this->assertStringContainsString('插件列表', $html);
        $this->assertStringNotContainsString(self::UNTRUSTED_TEXT, $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $this->assertSame(1, substr_count($html, 'src="/browser-csrf.js"'));
        $this->assertSame('首页', \Tests\Support\RenderedViewData::first()['Title']);
    }

    public function test_plugins_search_top_menu_and_native_pagination_after_authentication(): void
    {
        // Substitute the catalogue response only. The route, middleware, table layout and menu queries are real.
        $catalogue = $this->mock(PluginController::class);
        $catalogue->shouldReceive('plIndex')->twice()->withArgs(fn ($request) => $request->moduleName === 'addons')
            ->andReturn(response()->json(['data' => [
                ['id' => 1, 'name' => 'fixture '.self::UNTRUSTED_TEXT, 'title' => 'Match one', 'description' => self::UNTRUSTED_TEXT, 'status' => 3],
                ['id' => 2, 'name' => 'fixture-two', 'title' => 'Match two', 'status' => 0],
                ['id' => 3, 'name' => 'different-plugin', 'title' => 'Excluded product', 'status' => 1],
            ]]));
        $this->withSession(['ADMIN_ID' => 1]);
        $url = '/admin/plugins?limit=1&languagesys=US&keywords=Match';
        $html = $this->get($url)->assertOk()->assertSee('Match one')->assertDontSee('Excluded product')->getContent();
        $this->assertStringContainsString('Site menu', $html);
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringContainsString(e(self::UNTRUSTED_TEXT), $html);
        $this->assertStringNotContainsString('<script>window.unwanted()', $html);
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $nextPage = (new \DOMXPath($document))->query('//a[@class="page-link" and text()="2"]')->item(0);
        $this->assertNotNull($nextPage);
        $nextUrl = $nextPage->getAttribute('href');
        $this->assertSame('/admin/plugins', parse_url($nextUrl, PHP_URL_PATH));
        parse_str(parse_url($nextUrl, PHP_URL_QUERY), $query);
        $this->assertEquals(['limit' => '1', 'languagesys' => 'US', 'keywords' => 'Match', 'page' => '2'], $query);
        $this->assertStringContainsString('id="searchInp"', $html);
        $this->assertStringContainsString('window.directory', $html);
        $this->get($url.'&page=2')->assertOk()->assertSee('Match two')->assertDontSee('Match one');
    }

    public function test_native_admin_views_compile_and_no_public_tpl_is_packaged(): void
    {
        $this->assertSame([], array_values(array_filter(File::allFiles(public_path('admin/themes')), static fn ($file) => $file->getExtension() === 'tpl')));
        foreach (File::allFiles(resource_path('views/admin')) as $file) {
            $source = $file->getContents();
            foreach (['<?php', '\\think\\', '$Think', '{include', 'GENERATED_PREFIX'] as $obsolete) {
                $this->assertStringNotContainsString($obsolete, $source, $file->getRelativePathname());
            }
            $this->assertDoesNotMatchRegularExpression('/\{\/?(?:if|foreach|volist|php|tagdata)\b|\{\$/', $source);
            $compiled = app('blade.compiler')->compileString($source);
            $this->assertNotEmpty(\PhpToken::tokenize('<?php ?>'.$compiled, TOKEN_PARSE));
        }
    }

    public function test_notice_and_language_values_are_encoded_for_script_and_html_contexts(): void
    {
        $html = view('admin.plugins', [
            'Admin' => 'admin', 'Themes' => '/admin/themes/default', 'Lang' => [
                'determine' => self::UNTRUSTED_TEXT, 'are_you_sure_install' => self::UNTRUSTED_TEXT,
            ], 'ErrorMsg' => self::UNTRUSTED_TEXT, 'SuccessMsg' => self::UNTRUSTED_TEXT,
            'Plugins' => [], 'Get' => ['keywords' => self::UNTRUSTED_TEXT],
        ])->render();

        $this->assertStringContainsString(e(self::UNTRUSTED_TEXT), $html);
        $this->assertStringContainsString('\\u003C', $html);
        $this->assertStringContainsString('escapeHtml: true', $html);
        $this->assertStringContainsString('m.textContent = msg', $html);
        $this->assertStringNotContainsString('<script>window.unwanted()', $html);
        $this->assertStringNotContainsString('m.innerHTML = msg', $html);
        $this->assertStringContainsString("const url = ''", view('admin.error.notifications', ['url' => 'javascript:void(0)'])->render());
    }
}
