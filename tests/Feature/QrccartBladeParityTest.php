<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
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

    public function test_every_qrccart_template_matches_the_legacy_html_with_its_existing_assets(): void
    {
        $this->selectTheme('qrccart');
        $data = $this->cartData();
        $pages = [
            'complete' => 'id="progress-confirm-detail"',
            'configureproduct-v10-cloud' => '/themes/cart/qrccart/v10/js/mf_cloud.js',
            'configureproduct-v10-common' => '/themes/cart/qrccart/v10/js/common_product.js',
            'configureproduct-v10-dcim' => '/themes/cart/qrccart/v10/js/mf_dcim.js',
            'configureproduct' => 'id="addCartForm"',
            'ordersummary' => 'id="addToCartBtnTwo"',
            'product' => 'href="/cart?action=configureproduct&pid=72&site=clientarea"',
            'topbar-categories' => 'href="../themes/cart/qrccart/assets/css/topbar.css"',
            'viewcart' => 'src="/themes/cart/qrccart/assets/img/CreditCard.png"',
        ];
        $this->assertSame(array_keys($pages), array_map(
            static fn (string $path) => basename($path, '.blade.php'),
            glob(resource_path('views/themes/cart/qrccart/*.blade.php')),
        ));

        foreach ($pages as $page => $expected) {
            $this->bindRequest($page, $data['Get']);
            $html = $this->compareTemplate($page, $data, ['autoinclude' => false]);

            $this->assertStringContainsString($expected, $html, $page);
            if (str_starts_with($page, 'configureproduct-v10-')) {
                $this->assertStringContainsString('/themes/cart/qrccart/v10/lang/CN.js', $html, $page);
                $this->assertMatchesRegularExpression('/\{\{\s*lang\.[^}]+\}\}/', $html, $page);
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
            $this->assertStringContainsString('/verify?name=allow_'.$kind.'_captcha', $html);
        }
        $this->assertStringContainsString('name="register_or_login" value="register"', $html);
        $this->assertStringContainsString('id="register_email_get_code"', $html);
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
        $this->assertStringContainsString('border-color: #303243', $full);
        $this->assertStringEndsWith('<footer>Cart &amp; checkout</footer></body></html>', trim($full));
        $this->assertStringNotContainsString('<head>', $fragment);
        $this->assertStringNotContainsString('<footer>', $fragment);
        $this->assertStringContainsString('border-color: #303243', $fragment);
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

    public function test_custom_view_paths_and_unconverted_cart_partials_can_use_the_legacy_engine(): void
    {
        $this->selectTheme('qrccart');
        $custom = $this->workspace.'/custom';
        $public = $this->workspace.'/public';
        File::ensureDirectoryExists($custom);
        File::ensureDirectoryExists($public.'/'.self::SOURCE);
        File::put($custom.'/product.tpl', '<p>Custom catalog</p>');
        File::put($public.'/'.self::SOURCE.'/external.tpl', '<aside>Unconverted partial</aside>');
        File::copy(base_path('tests/Fixtures/legacy-'.self::SOURCE.'/product.tpl'), $public.'/'.self::SOURCE.'/product.tpl');
        $this->app->usePublicPath($public);
        $this->bindRequest('product', []);
        $renderer = $this->app->make(BladeRenderer::class);
        $partial = ['autoinclude' => false];
        $customView = $partial + ['view_path' => $custom];

        $this->assertNull($renderer->tryRenderCart('product', [], $customView));
        $this->assertSame('<p>Custom catalog</p>', \Tests\Support\LegacyTheme::render('product', [], $customView));
        $this->assertNull($renderer->tryRenderCart('external', [], $partial));
        $this->assertSame('<aside>Unconverted partial</aside>', \Tests\Support\LegacyTheme::render('external', [], $partial + ['view_path' => $public.'/'.self::SOURCE]));
    }

    private function selectTheme(string $theme): void
    {
        define('VIEW_TEMPLATE_DIRECTORY', 'cart');
        define('VIEW_TEMPLATE_SUFFIX', 'tpl');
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
        $legacy = \Tests\Support\LegacyTheme::render($page, $data, $config);
        $blade = $renderer->tryRenderCart($page, $data, $config);

        $this->assertNotNull($blade, $page.' must use the Blade bridge');
        $this->assertNotSame('', $legacy, $page.' must render in the legacy engine');
        $this->assertSame(\Tests\Support\ThemeHtmlContract::normalize($legacy), \Tests\Support\ThemeHtmlContract::normalize($blade), $page.' HTML differs');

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
}
