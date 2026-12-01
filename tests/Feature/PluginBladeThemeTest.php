<?php

namespace Tests\Feature;

use App\Services\Theme\PluginBladeView;
use App\Http\Controllers\Home\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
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

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_demo_addon_renders_its_admin_fragment_and_explicit_asset_variables(): void
    {
        $this->createProductEditTables(['configuration', 'auth_rule', 'plugin']);
        DB::table('plugin')->insert(['name' => 'DemoStyle', 'module' => 'addons', 'status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $request = Request::create('/admin/addons?_plugin=demo_style&_controller=AdminIndex&_action=addhelp&languagesys=CN');
        $request->setLaravelSession($this->app['session']->driver());
        $this->app->instance('request', $request);
        $_GET['languagesys'] = 'CN';

        $addon = new \addons\demo_style\controller\AdminIndexController();
        $view = $addon->getPlugin()->getView();
        $view->assign([
            'methods' => [['name' => 'email', 'name_zh' => 'Email']],
            'care' => ['method' => ['email']],
        ]);
        $html = $addon->addhelp();
        $this->assertStringContainsString('Demo样式1', $html);
        $this->assertStringContainsString('name="method[]"', $html);
        $this->assertStringContainsString('样式7', $html);
        $this->assertStringNotContainsString('<!DOCTYPE', $html);

        $asset = $view->display('{{ $__PLUGIN_ADMIN_TMPL__ }}/example.css');
        $this->assertStringContainsString('/plugins/demo_style/template/admin/example.css', $asset);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_demo_addon_uses_child_theme_language_overrides_and_parent_blade_layout(): void
    {
        $this->createProductEditTables(['configuration', 'plugin', 'menu_active', 'menus', 'nav', 'product_groups', 'product_first_groups', 'news_type']);
        $request = Request::create('/addons?_plugin=demo_style&_controller=Index&_action=addhelp&theme=child-theme-example&language=chinese');
        $request->setLaravelSession($this->app['session']->driver());
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        $model = \Mockery::mock('overload:app\\home\\model\\ViewModel');
        $model->shouldReceive('setting')->once()->andReturn(['web_url' => 'http://localhost', 'company_name' => 'Fixture site']);
        $model->shouldReceive('verify')->once()->andReturn([]);
        $model->shouldReceive('getDepot')->once()->andReturn([]);
        $this->mock(UserController::class)->shouldReceive('index')->once()
            ->withArgs(fn ($legacy) => $legacy->uid === 7)->andReturn(['second_verify_action_home' => []]);

        $addon = new \addons\demo_style\controller\clientarea\IndexController();
        $html = $addon->addhelp();
        $this->assertStringContainsString('Demo样式1', $html);
        $this->assertStringContainsString('/themes/clientarea/QRuser/', $html);
        $this->assertStringContainsString('/themes/clientarea/child-theme-example/', $html);
        $this->assertStringContainsString('child-theme-example 的 语言包', \Tests\Support\RenderedViewData::first()['Lang']['demo']);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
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
        $this->assertCount(26, $files);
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
