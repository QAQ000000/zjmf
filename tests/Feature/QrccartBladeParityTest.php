<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QrccartBladeParityTest extends TestCase
{
    use \Tests\Support\ProductEditDatabase;

    private const SOURCE = 'themes/cart/qrccart';

    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration']);

        $this->workspace = sys_get_temp_dir().'/zjmf-qrccart-parity-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace.'/storage/framework/views');
        $this->app->useStoragePath($this->workspace.'/storage');
        config(['view.compiled' => storage_path('framework/views')]);
    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            File::deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    public function test_all_nine_entry_views_preserve_their_dom_and_asset_contracts(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $pages = [
            'complete' => '//*[@id="progress-confirm-detail"]',
            'configureproduct-v10-cloud' => '//*[@v-cloak]//*[contains(@class, "mf-cloud")]',
            'configureproduct-v10-common' => '//*[@v-cloak]//*[contains(@class, "common-config")]',
            'configureproduct-v10-dcim' => '//*[@v-cloak]//*[contains(@class, "mf-dcim")]',
            'configureproduct' => '//form[@id="addCartForm"]//input[@name="currencyid"]',
            'ordersummary' => '//*[@id="addToCartBtnTwo"]',
            'product' => '//a[@href="/cart?action=configureproduct&pid=72&site=clientarea"]',
            'topbar-categories' => '//link[@href="../themes/cart/qrccart/assets/css/topbar.css"]',
            'viewcart' => '//form[@id="submit-form"]//input[@name="terms" and @required]',
        ];
        $this->assertSame(array_keys($pages), array_map(
            static fn (string $path) => basename($path, '.blade.php'),
            glob(resource_path('views/themes/cart/qrccart/*.blade.php')),
        ));

        foreach ($pages as $page => $expected) {
            $this->bindRequest($page, $data['Get']);
            $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);

            $dom = $this->xpath($html);
            $this->assertGreaterThan(0, $dom->query($expected)->length, $page);
            $expectedScripts = match ($page) {
                'product' => ['catalog-notice', 'catalog'],
                'topbar-categories' => ['catalog-notice'],
                'viewcart' => ['checkout'],
                'configureproduct' => ['configure', 'ranges'],
                'ordersummary' => ['summary'],
                default => [],
            };
            $this->assertSame($expectedScripts, $this->assertVersionedScripts($dom), $page);
            if (str_starts_with($page, 'configureproduct-v10-')) {
                $this->assertCount(1, $dom->query('//meta[@name="csrf-token"]'), $page);
                $this->assertCount(1, $dom->query('//script[@src="/browser-csrf.js"]'), $page);
                $this->assertGreaterThan(0, $dom->query('//*[@v-cloak]//custom-goods')->length, $page);
                $this->assertStringContainsString('/themes/cart/qrccart/v10/lang/CN.js', $html, $page);
                $this->assertMatchesRegularExpression('/\{\{\s*lang\.[^}]+\}\}/', $html, $page);
            }
            if ($page === 'configureproduct-v10-cloud') {
                $this->assertStringContainsString('@tab-click="handleClick"', $html);
                $this->assertStringContainsString('name="custom" :lazy="true"', $html);
                $this->assertCount(1, $dom->query('//*[@custom-class="cartDialog"]'));
            }
            if ($page === 'configureproduct') {
                $this->assertCount(1, $dom->query('//form[@id="addCartForm"]//input[@name="billingcycle"]'));
                $this->assertCount(1, $dom->query('//script[contains(@src, "qrccart-configure.js?v=")]/following::script[contains(@src, "legacy-default/js/configureproduct.js")]/following::script[contains(@src, "qrccart-ranges.js?v=")]'));
            }
            if ($page === 'viewcart') {
                $this->assertCount(1, $dom->query('//script[starts-with(@src, "/themes/cart/qrccart/assets/js/viewcart.js?v=")]'));
                $this->assertCount(1, $dom->query('//form[@id="submit-form" and @action="cart?action=viewcart&statuscart=checkout"]//*[@data-cart-remove="0"]'));
                $this->assertCount(1, $dom->query('//*[@id="customSureBtn"]'));
                $this->assertCount(1, $dom->query('//form[@id="submit-form"]//input[@name="paymt" and @value="credit"]'));
                $this->assertCount(0, $dom->query('//form[@id="submit-form"]//input[@name="paymt" and @value="credit_limit"]'));
            }
            if ($page === 'configureproduct-v10-dcim') {
                $this->assertStringContainsString(':class="{empty:', $html);
            }
        }
    }

    public function test_product_configuration_uses_servable_theme_assets(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $this->bindRequest('configureproduct', $data['Get']);
        $html = $this->compareTemplate('configureproduct', $data, ['autoinclude' => false]);

        foreach ([
            'assets/js/bootstrap-select/css/bootstrap-select.min.css',
            'assets/js/bootstrap-select/js/bootstrap-select.min.js',
            'assets/js/ion-rangeslider/css/ion.rangeSlider.min.css',
            'assets/js/ion-rangeslider/js/ion.rangeSlider.min.js',
            'assets/legacy-default/js/configureproduct.js',
        ] as $asset) {
            $path = self::SOURCE.'/'.$asset;
            $this->assertStringContainsString('="/'.$path.'"', $html);
            $this->assertFileIsReadable(public_path($path));
        }
    }

    public static function stockViewPaths(): array
    {
        return [
            'direct path' => [false],
            'symlink alias' => [true],
        ];
    }

    #[DataProvider('stockViewPaths')]
    public function test_cart_uses_one_copy_of_shared_assets_and_keeps_fragment_fallbacks(bool $symlinkAlias): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $this->createProductEditTables(['product_first_groups', 'product_groups', 'news_type']);
        if ($symlinkAlias) {
            $alias = $this->workspace.'/view-alias';
            $this->assertTrue(symlink(resource_path('views'), $alias));
            $finder = $this->app['view']->getFinder();
            $finder->setPaths([$alias, ...$finder->getPaths()]);
        }

        foreach (['product', 'configureproduct', 'viewcart'] as $page) {
            $this->bindRequest($page, $data['Get']);
            $full = $this->xpath($this->compareTemplate($page, $data, ['autoinclude' => true]));
            $fragment = $this->xpath($this->compareTemplate($page, $data, ['autoinclude' => false]));

            $this->assertCount(1, $full->query('//link[contains(@href, "toastr.min.css")]'), $page);
            $this->assertCount(1, $full->query('//script[contains(@src, "toastr.min.js")]'), $page);
            $this->assertCount(1, $full->query('//script[contains(@src, "bootstrap-select.min.js")]'), $page);
            if ($page === 'configureproduct') {
                $this->assertCount(2, $full->query('//link[contains(@href, "bootstrap-select.min.css")]'));
                $this->assertCount(1, $full->query('//link[contains(@href, "/clientarea/QRuser/assets/js/bootstrap-select/css/")]'
                    .'/following::link[contains(@href, "/cart/qrccart/assets/js/bootstrap-select/css/")]'));
                $this->assertCount(1, $fragment->query('//script[contains(@src, "/themes/cart/qrccart/assets/js/bootstrap-select/")]'));
            } else {
                $this->assertCount(1, $fragment->query('//link[contains(@href, "toastr.min.css")]'), $page);
                $this->assertCount($page === 'viewcart' ? 1 : 0, $fragment->query('//script[contains(@src, "toastr.min.js")]'), $page);
            }
        }
    }

    public static function customizedClientareaShells(): array
    {
        return [
            'independent' => ['fixture-shell'],
            'override' => ['QRuser'],
        ];
    }

    #[DataProvider('customizedClientareaShells')]
    public function test_cart_preserves_its_checkout_assets_with_a_customized_clientarea_shell(string $shell): void
    {
        $this->selectTheme('qrccart');
        updateConfiguration('clientarea_default_themes', $shell);
        $views = $this->workspace.'/views';
        $layouts = $views.'/themes/clientarea/'.$shell.'/layouts';
        File::ensureDirectoryExists($layouts);
        File::put($layouts.'/app.blade.php',
            '<html><head><title>Customized shell</title></head><body>@yield("content")</body></html>');
        $this->app['view']->getFinder()->prependLocation($views);
        $data = $this->cartData();
        $this->bindRequest('viewcart', $data['Get']);

        $html = $this->compareTemplate('viewcart', $data, ['autoinclude' => true]);
        $this->assertStringContainsString('<title>Customized shell</title>', $html);
        $dom = $this->xpath($html);
        $this->assertCount(1, $dom->query('//link[@href="/themes/cart/qrccart/assets/js/toastr/build/toastr.min.css"]'));
        $this->assertCount(1, $dom->query('//script[@src="/themes/cart/qrccart/assets/js/toastr/build/toastr.min.js"]'));
    }

    public function test_checkout_renders_line_wrapped_gateway_icons(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $encoded = base64_encode(file_get_contents(public_path('plugins/gateways/hpj_alipay_pay/HpjAlipayPay.png')));
        $icon = 'data:image/png;base64,'.chunk_split($encoded);
        $this->assertStringContainsString("\r\n", $icon);
        $data['ShopData']['gateway_list'][0]['author_url'] = $icon;
        $this->bindRequest('viewcart', $data['Get']);
        $html = $this->compareTemplate('viewcart', $data, ['autoinclude' => true]);
        $image = $this->xpath($html)->query('//form[@id="submit-form"]//*[@data-payment="fixture"]/img')->item(0);
        $this->assertNotNull($image);
        $this->assertSame('data:image/png;base64,'.$encoded, $image->getAttribute('src'));
    }

    public function test_cart_listing_and_configurator_render_the_actual_markdown_product_description(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $native = "支持 `<br>` 换行\n\n- CPU：**2 核**\n- [指南](/guide)\n- [危险](javascript:bad)\n\n|配置|值|\n|---|---|\n|磁盘|60G|";
        $legacy = htmlspecialchars('<li>CPU：<strong>2 核</strong></li><li><a href="/guide">指南</a></li>');
        foreach ([$native, $legacy] as $source) {
            $data['Cart']['products'][0]['description'] = $source;
            $data['CartConfig']['product']['description'] = $source;
            foreach (['product', 'configureproduct'] as $page) {
                $this->bindRequest($page, $data['Get']);
                $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);
                $dom = $this->xpath($html);
                $root = '//*[contains(@class, "qr-product-description")]';
                $this->assertCount(1, $dom->query($root.'//li/strong[text()="2 核"]'));
                $this->assertCount(1, $dom->query($root.'//a[@href="/guide"]'));
                $this->assertCount($source === $native ? 1 : 0, $dom->query($root.'//table//td[text()="60G"]'));
                $this->assertCount($source === $native ? 1 : 0, $dom->query($root.'//code[text()="<br>"]'));
                $this->assertStringNotContainsString('javascript:bad', $html);
            }
        }
    }

    public function test_checkout_notice_and_product_rich_text_keep_safe_links(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $unsafe = '<script>window.fixtureUnexpected()</script><a href="javascript:fixtureUnexpected()">Bad</a><img src="/logo.png" onerror="fixtureUnexpected()">';
        $rich = '<a href="/terms">Terms</a>'.$unsafe;
        $data['Cart']['products'][0]['description'] = '<li>'.$rich.'</li>';
        $data['CartConfig']['product']['description'] = $rich;
        $data['Setting']['cart_product_description'] = $rich;
        $data['ErrorMsg'] = new \Illuminate\Support\HtmlString(e($unsafe).'<a href="/verified">Verify</a>');

        foreach (['product', 'configureproduct', 'viewcart'] as $page) {
            $this->bindRequest($page, $data['Get']);
            $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);
            $dom = $this->xpath($html);
            $this->assertGreaterThan(0, $dom->query('//a[@href="/terms" and text()="Terms"]')->length);
            $this->assertCount(0, $dom->query('//*[@onerror] | //a[starts-with(@href, "javascript:fixture")]'));
            $this->assertStringNotContainsString('<script>window.fixtureUnexpected()', $html);
            if ($page === 'viewcart') {
                $this->assertCount(1, $dom->query('//strong/a[@href="/verified"]'));
                $this->assertStringContainsString(e($unsafe), $html);
            }
        }
    }

    public function test_os_group_selection_and_icons_keep_the_configurator_contract(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $this->bindRequest('configureproduct', $data['Get']);
        $data['CartConfig']['option'] = [[
            'id' => 105, 'option_type' => 5, 'option_name' => 'Operating system', 'notes' => '',
            'sub' => [
                'windows' => ['child' => [['id' => 1, 'version' => 'Windows Server']]],
                'ubuntu' => ['child' => [['id' => 2, 'version' => 'Ubuntu 24']]],
                'empty' => ['child' => []],
            ],
        ]];
        foreach ([[105 => 1], [105 => 2], []] as $selected) {
            $data['CartConfig']['config_options'] = $selected;
            $data['getUrlConfig']['config_options'] = [105 => 2];
            $html = $this->compareTemplate('configureproduct', $data, ['autoinclude' => false]);
            $this->assertStringContainsString('/upload/common/system/1.svg', $html);
            $this->assertStringContainsString('/upload/common/system/3.svg', $html);
            $this->assertStringContainsString('name="configoption[105]"', $html);
        }
    }

    public function test_v10_configurators_load_the_local_language_before_the_page_script(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $pages = ['cloud' => 'mf_cloud', 'common' => 'common_product', 'dcim' => 'mf_dcim'];

        foreach (['CN', 'HK', 'US'] as $flag) {
            $data['LanguageCheck']['display_flag'] = $flag;
            $path = self::SOURCE.'/v10/lang/'.$flag.'.js';
            $this->assertFileIsReadable(public_path($path));

            foreach ($pages as $type => $script) {
                $page = 'configureproduct-v10-'.$type;
                $this->bindRequest($page, $data['Get']);
                $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);
                $languageScript = strpos($html, 'src="/'.$path.'"');
                $pageScript = strpos($html, 'src="/'.self::SOURCE.'/v10/js/'.$script.'.js"');

                $this->assertNotFalse($languageScript, $page);
                $this->assertNotFalse($pageScript, $page);
                $this->assertLessThan($pageScript, $languageScript, $page);
                $this->assertCount(1, $this->xpath($html)->query('//script[contains(@src, "/v10/resource/vue.js")]/following::script[contains(@src, "/v10/resource/element.js")]/following::script[contains(@src, "/v10/api/'.$script.'.js")]/following::script[contains(@src, "/v10/js/'.$script.'.js")]'));
            }
        }
    }

    public function test_cart_catalog_preserves_the_empty_state_and_the_relative_navigation_asset(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $data['Cart']['products'] = [];
        $this->bindRequest('product', $data['Get']);

        $html = $this->compareTemplate('product', $data, ['autoinclude' => false]);

        $this->assertStringContainsString('未查询到该区域下的相关产品', $html);
        $this->assertStringContainsString('src="/'.self::SOURCE.'/assets/img/empty.svg"', $html);
        $this->assertFileIsReadable(public_path(self::SOURCE.'/assets/img/empty.svg'));
        $this->assertStringContainsString('href="../themes/cart/qrccart/assets/css/topbar.css"', $html);
        $this->assertStringNotContainsString('action=configureproduct', $html);
    }

    public function test_guest_checkout_preserves_phone_and_email_verification_forms(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $data['Userinfo'] = [];
        $data['Register'] = [
            'is_captcha' => 1, 'allow_register_phone' => 1, 'allow_register_email' => 1,
            'allow_register_phone_captcha' => 1, 'allow_register_email_captcha' => 1, 'allow_email_register_code' => 1,
        ];
        $data['Login'] = [
            'is_captcha' => 1, 'allow_login_phone' => 1, 'allow_login_email' => 1,
            'allow_login_phone_captcha' => 1, 'allow_login_email_captcha' => 1,
        ];
        $data['SmsCountry'] = [['phone_code' => '+86', 'name' => 'China']];
        $data['setsaler'] = '';
        $this->bindRequest('viewcart', $data['Get']);

        $html = $this->compareTemplate('viewcart', $data, ['autoinclude' => false]);

        foreach (['register_phone', 'register_email', 'login_phone', 'login_email'] as $kind) {
            $this->assertStringContainsString('data-captcha-purpose="allow_'.$kind.'_captcha"', $html);
        }
        $this->assertStringContainsString('name="register_or_login" value="register"', $html);
        $this->assertStringContainsString('id="register_email_get_code"', $html);
        $this->assertStringContainsString("getCode('phone',this)", $html);
        $this->assertStringContainsString("getCode('email',this)", $html);
    }

    public function test_cart_page_keeps_inherited_layout_and_csrf_markup_while_fragments_do_not_use_the_layout(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $views = $this->workspace.'/views';
        File::ensureDirectoryExists($views.'/themes/clientarea/QRuser');
        File::put($views.'/themes/clientarea/QRuser/header.blade.php', '<!doctype html><html><head>@include(\'theme::includes.csrf\')<title>{{ $Title }}</title></head><body>');
        File::put($views.'/themes/clientarea/QRuser/footer.blade.php', '<footer>{{ $Title }}</footer></body></html>');
        $this->app['view']->getFinder()->prependLocation($views);
        $data['CustomDepot'] = ['OpenNight' => '1', 'QJNight' => '1'];
        $this->bindRequest('product', $data['Get']);

        $full = app(BladeRenderer::class)->tryRenderCart('product', $data, ['autoinclude' => true]);
        $fragment = app(BladeRenderer::class)->tryRenderCart('product', $data, ['autoinclude' => false]);

        $this->assertStringStartsWith('<!doctype html><html><head>', $full);
        $this->assertStringContainsString('<meta name="csrf-token" content="qrccart-fixture-token">', $full);
        $this->assertStringContainsString('<script src="/browser-csrf.js"></script>', $full);
        $this->assertStringContainsString('<title>Cart &amp; checkout</title>', $full);
        $this->assertCount(1, $this->xpath($full)->query('//a[contains(concat(" ", normalize-space(@class), " "), " qr-cart-buy ")]'));
        $this->assertStringEndsWith('<footer>Cart &amp; checkout</footer></body></html>', trim($full));
        $this->assertStringNotContainsString('<head>', $fragment);
        $this->assertStringNotContainsString('<footer>', $fragment);
        $this->assertCount(1, $this->xpath($fragment)->query('//a[contains(concat(" ", normalize-space(@class), " "), " qr-cart-buy ")]'));

        foreach (['cloud', 'dcim', 'common'] as $type) {
            $page = 'configureproduct-v10-'.$type;
            $this->bindRequest($page, $data['Get']);
            $document = app(BladeRenderer::class)->tryRenderCart($page, $data, ['autoinclude' => true]);
            $this->assertCount(1, $this->xpath($document)->query('//meta[@name="csrf-token"]'), $page);
            $this->assertCount(1, $this->xpath($document)->query('//script[@src="/browser-csrf.js"]'), $page);
        }
    }

    public function test_public_tpl_only_directory_is_not_an_installed_blade_theme(): void
    {
        $this->selectTheme('default');
        $data = $this->cartData();
        $public = $this->workspace.'/public';
        File::ensureDirectoryExists($public.'/themes/cart/default');
        File::put($public.'/themes/cart/default/product.tpl', '<p>Obsolete cart catalog</p>');
        $this->app->usePublicPath($public);
        $this->bindRequest('product', []);
        $this->assertFalse(\App\Services\Theme\ThemeSelection::exists('cart', 'default'));
        $this->assertSame('qrccart', \App\Services\Theme\ThemeSelection::resolve('cart', 'default'));
        $this->assertStringNotContainsString('Obsolete', app(BladeRenderer::class)->tryRenderCart('product', $data, ['autoinclude' => false]));
    }

    public function test_missing_native_cart_template_returns_null(): void
    {
        $this->selectTheme('qrccart');
        $renderer = app(BladeRenderer::class);
        $this->assertNull($renderer->tryRenderCart('external', [], ['autoinclude' => false]));
        $this->assertNull($renderer->tryRenderCart('../external', [], ['autoinclude' => false]));
    }

    private function selectTheme(string $theme): void
    {
        define('VIEW_TEMPLATE_DIRECTORY', 'cart');
        define('VIEW_TEMPLATE_WEBSITE', true);
        define('VIEW_TEMPLATE_DEFAULT', $theme);
    }

    private function bindRequest(string $page, array $query): void
    {
        $request = Request::create('/cart', 'GET', ['action' => $page] + $query);
        $request->setLaravelSession($this->app['session']->driver('array'));
        $request->session()->put('_token', 'qrccart-fixture-token');
        $this->app->instance('request', $request);
    }

    private function compareTemplate(string $page, array $data, array $config): string
    {
        $renderer = $this->app->make(BladeRenderer::class);
        $blade = $renderer->tryRenderCart($page, $data, $config);

        $this->assertNotNull($blade, $page.' must use the Blade bridge');

        return $blade;
    }

    private function cartData(): array
    {
        $_LANG = [];
        require public_path('language/chinese.php');

        $product = [
            'id' => 72, 'name' => 'Cloud & compute', 'description' => 'Fast < standard', 'stock_control' => 1,
            'qty' => 4, 'sale_price' => '8', 'product_price' => '10', 'ontrial' => 0, 'billingcycle_zh' => 'Monthly',
        ];
        $currency = ['prefix' => '¥', 'suffix' => '元'];

        return [
            'Title' => 'Cart & checkout',
            'Lang' => $_LANG,
            'LanguageCheck' => ['display_flag' => 'CN'],
            'Get' => ['carttheme' => 'qrccart', 'site' => 'clientarea', 'fid' => 12, 'gid' => 32, 'keywords' => 'cloud'],
            'Night' => false,
            'Setting' => ['company_name' => 'Example & Co', 'web_tos_url' => '/terms'],
            'CustomDepot' => ['cartround' => '1', 'AlertGG' => '1', 'ConfirmGG' => '1', 'GG' => 'Updates & more'],
            'Cart' => [
                'product_groups' => [[
                    'id' => 12, 'name' => 'Compute',
                    'second' => [['id' => 32, 'name' => 'Cloud instances'], ['id' => 33, 'name' => 'Dedicated servers']],
                ]],
                'product_groups_checked' => ['headline' => 'Compute', 'tagline' => 'Choose a product'],
                'products' => [$product],
                'currency' => $currency,
            ],
            'CartConfig' => [
                'product' => $product + [
                    'cycle' => [['billingcycle' => 'monthly', 'billingcycle_zh' => 'Monthly', 'is_checked' => 1]],
                    'host' => ['show' => 0, 'host' => 'fixture.example.test'],
                    'password' => ['show' => 0, 'password' => '', 'rule' => []],
                ],
                'dafault_currencyid' => 1,
                'config_options' => [101 => 1001],
                'option' => [[
                    'id' => 101, 'option_type' => 1, 'option_name' => 'Storage & throughput', 'notes' => '',
                    'sub' => [['id' => 1001, 'option_name' => 'Standard']],
                ]],
                'custom_fields' => [], 'links' => [], 'billingcyle' => 'monthly',
            ],
            'ConfigureTotal' => [
                'product_name' => $product['name'], 'product_price' => '10.00', 'product_setup_fee' => '1.00',
                'currency' => $currency, 'type' => ['type' => '1', 'bates' => 80], 'total' => '12.00',
                'signal_price' => '11.00', 'signal_setupfee' => '1.00', 'sale_signal_price' => '9.00', 'sale_setupfee_total' => '1.00',
                'child' => [[
                    'option_name' => 'Operating system', 'option_type' => '5', 'icon_os' => 'linux',
                    'sub_name' => 'Linux & tools', 'suboption_price' => '1.00', 'suboption_setup_fee' => '0',
                ]],
            ],
            'ShopData' => [
                'currency' => $currency, 'total_price' => '16.00', 'default_gateway' => 'fixture',
                'gateway_list' => [['name' => 'fixture', 'title' => 'Card & more']],
                'cart_products' => [[
                    'productsname' => $product['name'], 'productid' => $product['id'], 'allow_qty' => 1, 'qty' => 2,
                    'conf' => ['host' => 'fixture.example.test'], 'conf_child' => [], 'configoptions' => [],
                    'product_pricing' => '8.00',
                ]],
            ],
            'Userinfo' => ['user' => ['username' => 'Client & contact', 'sale_id' => 0, 'credit' => '12.00']],
            'client' => ['is_open_credit_limit' => 1, 'credit_limit_balance' => '50.00'],
            'is_open_shd_credit_limit' => true,
            'ErrorMsg' => '', 'sale_setting' => '', 'promocode' => '', 'order_frm_tpl' => 'qrccart', 'tpl_type' => 'custom',
            'addParam' => [], 'getUrlConfig' => ['config_options' => []],
        ];
    }

    public function test_page_configuration_preserves_plain_text_and_resists_script_breakout(): void
    {
        $this->selectTheme('qrccart');
        $payload = '"</script><b id="fixture-injected">&';
        $data = $this->cartData();
        $data['CustomDepot']['GG'] = $payload;
        $data['Lang']['sure_delete'] = $payload;
        $data['ShopData']['cart_products'] = [$payload => $data['ShopData']['cart_products'][0]];
        $data['Setting']['web_tos_url'] = 'javascript:invalid';
        $data['CartConfig']['product']['password']['password'] = 'fixture-private-password';

        foreach (['product' => 'catalog-notice', 'viewcart' => 'checkout', 'configureproduct' => 'configure'] as $page => $script) {
            $this->bindRequest($page, $data['Get']);
            $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);
            $dom = $this->xpath($html);
            $this->assertCount(0, $dom->query('//*[@id="fixture-injected"]'));
            $this->assertCount(0, $dom->query('//a[@href="javascript:invalid"]'));
            $json = $dom->query('//script[@type="application/json" and @data-qrccart-config="'.$script.'"]')->item(0);
            $this->assertNotNull($json);
            $config = json_decode($json->textContent, true, flags: JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('fixture-private-password', $json->textContent);

            if ($page === 'product') {
                $this->assertSame($payload, $config['notice']);
            } elseif ($page === 'viewcart') {
                $this->assertSame($payload, $config['deleteText']);
                $this->assertSame($payload, $dom->query('//@data-cart-remove')->item(0)->nodeValue);
                $this->assertCount(0, $dom->query('//*[@data-cart-remove]/@onclick'));
            }
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return new DOMXPath($document);
    }

    private function assertVersionedScripts(DOMXPath $dom): array
    {
        $scripts = [];
        foreach ($dom->query('//script[contains(@src, "/assets/js/qrccart-")]/@src') as $source) {
            $url = $source->nodeValue;
            $path = parse_url($url, PHP_URL_PATH);
            $file = public_path(ltrim($path, '/'));
            $this->assertFileIsReadable($file);
            $this->assertSame('v='.substr(hash_file('sha256', $file), 0, 12), parse_url($url, PHP_URL_QUERY));
            $scripts[] = substr(basename($path), strlen('qrccart-'), -3);
        }

        return $scripts;
    }
}
