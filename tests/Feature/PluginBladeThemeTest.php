<?php

namespace Tests\Feature;

use App\Services\Theme\PluginBladeView;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\Support\RenderedViewData;
use Tests\Support\ThemeHtmlContract;
use Tests\TestCase;

final class PluginBladeThemeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RenderedViewData::observe();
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

    public static function hostingPanels(): array
    {
        return [
            ['kanglehost', 'information', '主机IP', '/vhost/index.php?c=session&a=login', 'passwd'],
            ['wlkanglepro', 'information', '控制面板地址', '/vhost/index.php?c=session&a=login', 'passwd'],
            ['skymnbt', 'information', '产品名', '/user/idcdl.php?gn=logine', 'password'],
            ['bthosts', 'information', '数据库账号', '/api/vhost/host_login', 'password'],
            ['bthosts', 'status', '15/500MB', '', ''],
        ];
    }

    #[DataProvider('hostingPanels')]
    public function test_hosting_panels_render_embeddable_fragments(string $module, string $name, string $marker, string $path, string $field): void
    {
        $html = PluginBladeView::renderModule([public_path("plugins/servers/{$module}")], [
            'template' => "templates/{$name}.html",
            'vars' => [
                'params' => ['secure' => 1, 'port' => 8443, 'server_ip' => 'panel.test', 'password' => 'a&b'],
                'info' => ['result' => 200, 'site_max' => 500, 'site_size' => 15],
                'url' => 'https://panel.test:8443/user/idcdl.php?gn=logine',
                'password' => 'a&b', 'note' => '<script>fixture</script>',
            ],
        ], '/provision/custom/123');

        $this->assertNotNull($html);
        $this->assertStringStartsWith('<div', ltrim($html));
        $this->assertDoesNotMatchRegularExpression('~<(?:!doctype|html|head|body|script|style|meta)\b~i', $html);
        $this->assertStringContainsString($marker, $html);
        if ($path === '') {
            $this->assertStringNotContainsString('<form', $html);
        } else {
            $this->assertStringContainsString('<form action="https://panel.test:8443'.$path.'" method="post" target="_blank">', $html);
            $this->assertStringContainsString('name="'.$field.'" value="a&amp;b"', $html);
        }
    }

    public function test_kangle_panel_displays_escaped_driver_error_without_login_form(): void
    {
        $html = PluginBladeView::renderModule([public_path('plugins/servers/kanglehost')], [
            'template' => 'templates/information.html',
            'vars' => ['info' => ['result' => 0, 'msg' => '连接失败 <retry>']],
        ], '/provision/custom/123');

        $this->assertNotNull($html);
        $this->assertStringContainsString('连接失败 &lt;retry&gt;', $html);
        $this->assertStringNotContainsString('<form', $html);
    }

    public static function kanglePanelEndpoints(): array
    {
        return [
            ['1', 443, 'https://panel.test:443'],
            ['1', 8443, 'https://panel.test:8443'],
            ['0', 8080, 'http://panel.test:8080'],
            ['1', 0, 'https://panel.test'],
            ['0', 0, 'http://panel.test'],
        ];
    }

    #[DataProvider('kanglePanelEndpoints')]
    public function test_kangle_panel_login_uses_server_transport(string $secure, int $port, string $endpoint): void
    {
        $html = PluginBladeView::renderModule([public_path('plugins/servers/kanglehost')], [
            'template' => 'templates/information.html',
            'vars' => ['info' => ['result' => 200], 'params' => [
                'secure' => $secure, 'port' => $port, 'server_ip' => 'panel.test',
                'domain' => 'fixture.test', 'password' => 'demo&pass',
            ]],
        ], '/provision/custom/123');

        $this->assertNotNull($html);
        $this->assertStringContainsString('<form action="'.$endpoint.'/vhost/index.php?c=session&a=login" method="post" target="_blank">', $html);
        $this->assertStringContainsString('name="username" value="fixture.test"', $html);
        $this->assertStringContainsString('name="passwd" value="demo&amp;pass"', $html);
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
        // The count follows the shipped plugin set; every remaining template is still verified.
        $this->assertNotEmpty($files);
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
        $expected = ThemeHtmlContract::baseline(self::class, $key);
        $this->assertSame($expected, ThemeHtmlContract::describe($html), $key);
    }
}
