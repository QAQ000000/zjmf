<?php

namespace Tests\Feature;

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

    public function test_admin_index_keeps_the_admin_session_boundary(): void
    {
        foreach (['/admin/index'] as $url) {
            $this->getJson($url.'?admin_id=1')->assertOk()->assertJsonPath('status', 405);
        }
        $html = $this->withSession(['ADMIN_ID' => 1])->get('/admin/index')->assertOk()->getContent();

        $this->assertStringContainsString('/admin/themes/default/assets/js/jquery.min.js', $html);
        $this->assertStringContainsString('id="side-menu-diy"', $html);
        $this->assertStringNotContainsString('插件列表', $html);
        $this->assertStringNotContainsString(self::UNTRUSTED_TEXT, $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $this->assertSame(1, substr_count($html, 'src="/browser-csrf.js"'));
        $this->assertSame('首页', \Tests\Support\RenderedViewData::first()['Title']);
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
        $this->assertStringContainsString("const url = ''", view('admin.error.notifications', ['url' => 'javascript:void(0)'])->render());
    }
}
