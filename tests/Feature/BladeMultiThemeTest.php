<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeSelection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class BladeMultiThemeTest extends TestCase
{
    use ProductEditDatabase;

    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        request()->setLaravelSession($this->app['session']->driver('array'));
        $this->createProductEditTables(['configuration', 'product_first_groups', 'product_groups', 'news_type', 'news_menu']);
        $this->workspace = sys_get_temp_dir().'/zjmf-blade-themes-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace.'/public');
        $this->app->usePublicPath($this->workspace.'/public');
        $this->app['view']->getFinder()->prependLocation($this->workspace.'/views');
        // Real installed child metadata; no TPL sources or copied production views.
        $this->metadata('clientarea', 'child-theme-example', 'QRuser');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workspace);
        parent::tearDown();
    }

    private function write(string $file, string $contents): void
    {
        File::ensureDirectoryExists(dirname($file));
        File::put($file, $contents);
    }

    private function template(string $area, string $theme, string $page, string $source): void
    {
        $this->write($this->workspace."/views/themes/{$area}/{$theme}/{$page}.blade.php", $source);
    }

    private function metadata(string $area, string $theme, string $parent): void
    {
        // LF is deliberately used, unlike historical CRLF theme.config files.
        $this->write(public_path("themes/{$area}/{$theme}/theme.config"), "name: \"{$theme}\"\nconfig-parent-theme: \"{$parent}\"\n");
    }

    public function test_view_only_and_metadata_only_themes_are_discovered_without_tpl_markers(): void
    {
        foreach (['clientarea', 'cart'] as $area) {
            $this->template($area, 'independent', 'page', '<main>Independent {{ $value }}</main>');
            $this->metadata($area, 'child', 'independent');
            $this->write(public_path("themes/{$area}/asset-only/header.tpl"), 'obsolete');
            $this->assertContains('independent', ThemeSelection::installed($area));
            $this->assertContains('child', ThemeSelection::installed($area));
            $this->assertNotContains('asset-only', ThemeSelection::installed($area));
            $this->assertSame('independent', ThemeSelection::resolve($area, 'independent'));
            $this->assertSame(['child', 'independent'], ThemeSelection::themes($area, 'child'));
            $this->assertSame('independent', ThemeSelection::templateTheme($area, 'child', 'page'));
            $html = app(BladeRenderer::class)->renderBlade("themes.{$area}.child.page", ['value' => '<safe>']);
            $this->assertSame('<main>Independent &lt;safe&gt;</main>', $html);
        }
    }

    public function test_theme_parent_chains_do_not_traverse_outside_the_view_tree_or_loop(): void
    {
        $this->metadata('clientarea', 'a', 'b');
        $this->metadata('clientarea', 'b', 'a');
        $this->metadata('cart', 'invalid', '../../QRuser');
        $this->assertSame(['a', 'b'], ThemeSelection::themes('clientarea', 'a'));
        $this->assertSame(['invalid'], ThemeSelection::themes('cart', 'invalid'));
        $this->assertFalse(ThemeSelection::exists('clientarea', '../QRuser'));
        $this->assertNull(ThemeSelection::bladePath('clientarea', 'QRuser', '../../secret'));
        $this->assertNull(ThemeSelection::bladePath('../web', 'QRuser', 'login'));
        $this->assertNull(ThemeSelection::clientareaTemplateTheme('a', 'login'));
    }

    public function test_consecutive_theme_changes_and_exceptions_cannot_leak_finder_paths(): void
    {
        foreach (['one', 'two'] as $theme) {
            $this->template('clientarea', $theme, 'page', "@include('theme::part')");
            $this->template('clientarea', $theme, 'part', $theme.' {{ $value }}');
        }
        $this->template('clientarea', 'one', 'broken', "@include('theme::missing')");
        $finder = app('view')->getFinder();
        $finder->addNamespace('theme', [$this->workspace.'/previous']);
        $original = $finder->getHints()['theme'];
        foreach (['one', 'two', 'one'] as $theme) {
            $this->assertSame($theme.' &lt;safe&gt;', app(BladeRenderer::class)->renderBlade("themes.clientarea.{$theme}.page", ['value' => '<safe>']));
            $this->assertSame($original, $finder->getHints()['theme']);
        }
        try {
            app(BladeRenderer::class)->renderBlade('themes.clientarea.one.broken', []);
            $this->fail('Missing include must throw.');
        } catch (\Illuminate\View\ViewException $exception) {
            $this->assertStringContainsString('missing', $exception->getMessage());
        }
        $this->assertSame($original, $finder->getHints()['theme']);
        $this->assertSame('two ok', app(BladeRenderer::class)->renderBlade('themes.clientarea.two.page', ['value' => 'ok']));
    }

    public function test_cart_body_and_clientarea_shell_use_independent_inheritance_and_asset_roots(): void
    {
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => 'shell-child']);
        $this->metadata('clientarea', 'shell-child', 'shell');
        $this->metadata('cart', 'shop-child', 'shop');
        $this->template('clientarea', 'shell', 'layouts/app', "@include('theme::header', ['themeAssetRoot' => \$clientareaAssetRoot])@yield('content')@include('theme::footer')");
        $this->template('clientarea', 'shell', 'header', '<header><link href="@themeAsset(\'assets/shell.css\')"></header>');
        $this->template('clientarea', 'shell-child', 'footer', '<footer>Child shell</footer>');
        $this->template('cart', 'shop', 'layouts/app', "@extends('theme::layouts.app')");
        $this->template('cart', 'shop', 'product', "@extends(\$themeLayout)@section('content')<main>@include('cartTheme::part')</main>@endsection");
        $this->template('cart', 'shop-child', 'part', '<img src="@themeAsset(\'assets/shop.png\')">');
        $this->write(public_path('themes/clientarea/shell/assets/shell.css'), '');
        $this->write(public_path('themes/cart/shop-child/assets/shop.png'), '');
        $html = app(BladeRenderer::class)->renderBlade('themes.cart.shop-child.product', [], config: ['autoinclude' => true]);
        $this->assertSame('<header><link href="/themes/clientarea/shell/assets/shell.css"></header><main><img src="/themes/cart/shop-child/assets/shop.png"></main><footer>Child shell</footer>', $html);
        $this->assertStringNotContainsString('QRuser', $html);
        $this->assertStringNotContainsString('qrccart', $html);
    }

    public function test_assets_prefer_child_then_parent_and_keep_query_strings_and_legacy_mapping(): void
    {
        $this->metadata('clientarea', 'child', 'QRuser');
        $this->write(public_path('themes/clientarea/child/assets/custom.css'), '');
        $this->write(public_path('themes/clientarea/QRuser/assets/custom.css'), '');
        $this->write(public_path('themes/clientarea/QRuser/assets/base.css'), '');
        $root = '/themes/clientarea/child';
        $this->assertSame('/themes/clientarea/child/assets/custom.css', BladeRenderer::assetUrl($root, 'assets/custom.css'));
        $this->assertSame('../themes/clientarea/QRuser/assets/base.css?v=7#x', BladeRenderer::assetUrl($root, 'assets/base.css?v=7#x', '../'));
        $this->assertSame('/themes/clientarea/QRuser/assets/legacy-default/js/public.js', BladeRenderer::assetUrl($root, 'assets/js/public.js', '/', 'default'));
        $this->assertSame('/themes/clientarea/child/assets/missing.png', BladeRenderer::assetUrl($root, 'assets/missing.png'));
    }

    public function test_composers_apply_to_independent_namespaces_and_physical_view_names(): void
    {
        DB::table('product_groups')->insert(['id' => 2, 'name' => 'Visible group', 'hidden' => 0]);
        DB::table('news_type')->insert(['id' => 3, 'parent_id' => 2, 'hidden' => 0]);
        DB::table('news_menu')->insert(['parent_id' => 3, 'title' => 'Help topic', 'hidden' => '0']);
        $this->template('clientarea', 'other', 'includes/side', '{{ $popularGroups[0]["name"] }}{{ $Night }}');
        $this->template('clientarea', 'other', 'supporttickets/supporttickets-one', '{{ $helpArticles[0]["title"] }}');
        $this->assertSame('Visible group data-theme=&quot;dark&quot;', app(BladeRenderer::class)->renderBlade('themes.clientarea.other.includes.side', ['CustomDepot' => ['OpenNight' => '1', 'QJNight' => '1']]));
        $this->assertSame('Visible group', view('themes.clientarea.other.includes.side')->render());
        $this->assertSame('Help topic', app(BladeRenderer::class)->renderBlade('themes.clientarea.other.supporttickets.supporttickets-one', []));
        $this->template('cart', 'other', 'topbar-categories', '{{ $cart_first_id }}:{{ $cart_second[0]["id"] }}');
        $data = ['Cart' => ['product_groups' => [['id' => 2, 'second' => [['id' => 8]]]]]];
        $this->assertSame('2:8', app(BladeRenderer::class)->renderBlade('themes.cart.other.topbar-categories', $data));
        $this->template('cart', 'other', 'configureproduct', '{{ $selectedOsGroups[5]["linux"] ? "selected" : "missing" }}');
        $data = ['CartConfig' => ['config_options' => [5 => 3], 'option' => [['id' => 5, 'option_type' => 5, 'sub' => ['linux' => ['child' => [['id' => 3]]]]]]]];
        $this->assertSame('selected', app(BladeRenderer::class)->renderBlade('themes.cart.other.configureproduct', $data));
    }

    public function test_legacy_payment_link_renders_a_native_partial_without_public_tpl(): void
    {
        $html = pay(71);
        $this->assertStringContainsString('id="myModal"', $html);
        $this->assertStringContainsString('payamount(71)', $html);
        $this->assertStringNotContainsString('<select class="paySelect selectpicker"', $html);
        $this->assertFileDoesNotExist(public_path('themes/clientarea/QRuser/includes/paymodal.tpl'));
    }

    public function test_example_child_overrides_pages_and_inherits_every_other_view(): void
    {
        $this->assertSame('child-theme-example', ThemeSelection::clientareaTemplateTheme('child-theme-example', 'clientarea'));
        $this->assertSame('child-theme-example', ThemeSelection::clientareaTemplateTheme('child-theme-example', '404'));
        $this->assertSame('QRuser', ThemeSelection::clientareaTemplateTheme('child-theme-example', 'security'));
        $this->assertSame('QRuser', ThemeSelection::clientareaTemplateTheme('child-theme-example', 'layouts/app'));
        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.child-theme-example.404', [], config: ['autoinclude' => false]);
        $this->assertStringContainsString('child-theme-example 模板的404', $html);
        $this->assertSame(1, substr_count($html, 'name="csrf-token"'));
        $this->assertArrayHasKey('service_cloud', ThemeSelection::serviceTemplates('child-theme-example'));
    }
}
