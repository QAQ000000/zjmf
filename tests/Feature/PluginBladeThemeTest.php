<?php

namespace Tests\Feature;

use App\Services\Theme\PluginBladeView;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\exception\TemplateNotFoundException;

final class PluginBladeThemeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();
    }

    public static function moduleTemplates(): array
    {
        return [
            ['bthosts', 'information'], ['bthosts', 'status'], ['nokvm', 'backups'], ['nokvm', 'cd_rom'],
            ['nokvm', 'nat_acl'], ['nokvm', 'nat_web'], ['nokvm', 'security_group'], ['nokvm', 'snapshot'],
            ['wlkanglepro', 'information'], ['wlkanglepro', 'tips'],
        ];
    }

    #[DataProvider('moduleTemplates')]
    public function test_module_fragments_match_frozen_dom_and_scripts(string $module, string $name): void
    {
        $path = "servers/{$module}/templates/{$name}";
        $button = '<button class="btn btn-block btn-success btn-sm"><i class="bx bx-loader-circle bx-spin"></i> 运行中</button>';
        $data = [
            'info' => ['status' => $module === 'bthosts' ? $button : 0, 'site_max' => 500, 'site_size' => 15, 'flow_max' => 0, 'sql_max' => 0],
            'params' => ['server_ip' => '192.0.2.1', 'port' => 8080, 'username' => 'FixtureUser', 'domain' => 'fixture.test'],
            'list' => [['id' => 9, 'name' => 'Fixture entry', 'created_at' => '2026-01-01']],
            'used' => 9, 'host' => [], 'MODULE_CUSTOM_API' => '/provision/custom/123',
        ];
        if ($module === 'bthosts') {
            $data['info']['status'] = new HtmlString($button);
        }
        unset($data['MODULE_CUSTOM_API']);
        $results = [];
        foreach (['.html', '.blade.php', ''] as $suffix) {
            $results[] = PluginBladeView::renderModule([public_path("plugins/servers/{$module}")], [
                'template' => "templates/{$name}{$suffix}", 'vars' => $data,
            ], '/provision/custom/123');
        }

        $this->assertNotNull($results[0]);
        $this->assertSame($results[0], $results[1]);
        $this->assertSame($results[0], $results[2]);
        $this->assertBladeContract($path, $results[0]);
    }

    public function test_missing_plugin_view_keeps_the_template_exception_and_module_traversal_cannot_fall_through(): void
    {
        $root = public_path('plugins/gateways/user_custom');
        $this->assertNull(PluginBladeView::renderModule([$root], [
            'template' => '../wx_pay/template/errmsg.html',
        ], '/api'));
        $this->expectException(TemplateNotFoundException::class);
        $this->expectExceptionMessage('admin_index.blade.php');
        (new PluginBladeView($root.'/template'))->fetch('/admin_index');
    }

    public function test_wechat_views_encode_company_error_and_jsapi_options_in_their_contexts(): void
    {
        $payload = '</script><script>unexpected()</script>" onerror="unexpected()';
        $view = new PluginBladeView(public_path('plugins/gateways/wx_pay/template'));
        $html = $view->fetch('jsapipay', ['company_name' => $payload, 'jsapidata' => ['package' => $payload]]);
        $this->assertStringContainsString(e($payload), $html);
        $this->assertStringNotContainsString('<script>unexpected()', $html);
        $this->assertSame(1, preg_match("/'getBrandWCPayRequest',\s*(\{[^\n]+\}),/", $html, $match));
        $this->assertSame(['package' => $payload], json_decode($match[1], true, flags: JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('{lang', $html);
        $this->assertStringContainsString('$("#show_msg").text(', $html);

        $error = $view->fetch('errmsg', ['company_name' => $payload, 'msg' => $payload]);
        $this->assertSame(2, substr_count($error, e($payload)));
        $this->assertStringNotContainsString('<script>unexpected()', $error);

        $this->createProductEditTables(['configuration']);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        DB::table('configuration')->insert(['setting' => 'company_name', 'value' => $payload]);
        $this->get('/gateway/wx_pay/index/jsapipay')->assertOk()
            ->assertSee('no orderid')->assertSee($payload)->assertDontSee('<script>unexpected()', false);
    }

    public function test_native_plugin_templates_compile_and_static_sms_descriptions_are_still_present(): void
    {
        $files = [];
        foreach (File::allFiles(public_path('plugins')) as $file) {
            if (str_contains($file->getRelativePathname(), '/vendor/')) {
                continue;
            }
            $this->assertNotSame('tpl', $file->getExtension(), $file->getRelativePathname());
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file;
            }
        }
        $this->assertCount(12, $files);
        foreach ($files as $file) {
            $source = $file->getContents();
            $this->assertDoesNotMatchRegularExpression('~<\?php|\\\\think\\\\|\$Think|\{/?(?:if|foreach|volist|php|lang|include)\b|\{\$~', $source, $file->getRelativePathname());
            $this->assertNotEmpty(\PhpToken::tokenize(app('blade.compiler')->compileString($source), TOKEN_PARSE));
        }
        $this->assertCount(6, glob(public_path('plugins/sms/*/config/description.html')));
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
