<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeOutput;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\Support\QruserServiceAndLogViewTests;
use Tests\TestCase;

final class QruserBladeParityTest extends TestCase
{
    use ProductEditDatabase;
    use QruserServiceAndLogViewTests;

    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = sys_get_temp_dir().'/zjmf-qruser-parity-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($this->workspace.'/storage/framework/views');
        $this->app->useStoragePath($this->workspace.'/storage');
        config(['view.compiled' => storage_path('framework/views')]);

        $this->bindRequest('clientarea');

    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            File::deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    public function test_header_and_sidebar_logout_submit_with_the_session_csrf_token(): void
    {
        $this->seedTemplateLookups();
        foreach (['header', 'includes.side'] as $page) {
            $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page, $this->qruserData());
            $xpath = $this->htmlXPath($html);
            $this->assertCount(0, $xpath->query('//a[@href="logout" or @href="/logout"]'));
            $this->assertCount(1, $xpath->query('//form[@action="/logout" and @method="post"]'));
            $this->assertCount(1, $xpath->query('//form[@action="/logout"]/input[@type="hidden" and @name="_token" and @value="parity-fixture-token"]'));
            $this->assertCount(1, $xpath->query('//form[@action="/logout"]/button[@type="submit" and @class="dropdown-item text-danger"]//*[contains(@class, "bx-power-off")]'));
        }
    }

    public function test_bundled_default_asset_urls_preserve_theme_and_suffix_contracts(): void
    {
        $this->assertSame('/themes/clientarea/QRuser/assets/legacy-default/js/public.js?v=1',
            BladeRenderer::assetUrl('/themes/clientarea/QRuser', 'assets/js/public.js?v=1', sourceTheme: 'default'));
        $this->assertSame('/themes/clientarea/default/assets/js/other.js',
            BladeRenderer::assetUrl('/themes/clientarea/other', 'assets/js/other.js', sourceTheme: 'default'));
    }

    public function test_addfunds_renders_line_wrapped_gateway_icons(): void
    {
        $this->seedTemplateLookups();
        $this->bindRequest('addfunds');
        $encoded = base64_encode(file_get_contents(public_path('plugins/gateways/hpj_alipay_pay/HpjAlipayPay.png')));
        $icon = 'data:image/png;base64,'.chunk_split($encoded);
        $this->assertStringContainsString("\r\n", $icon);
        $data = $this->qruserData();
        $data['Addfunds']['addfunds']['gateways'] = [
            ['name' => 'hpj_alipay_pay', 'title' => 'Alipay', 'author_url' => $icon],
        ];
        $html = $this->renderAccountTemplate('addfunds', $data, autoinclude: true);
        $image = $this->htmlXPath($html)->query('//*[@data-payment="hpj_alipay_pay"]/img')->item(0);
        $this->assertNotNull($image);
        $this->assertSame('data:image/png;base64,'.$encoded, $image->getAttribute('src'));
    }

    public function test_business_driver_fragments_render_controls_and_keep_scripts_without_addon_hooks(): void
    {
        $this->seedTemplateLookups();
        $renderer = app(BladeRenderer::class);
        $data = array_replace($this->qruserData(), [
            'ErrorMsg' => '',
            'Action' => 'billing',
            'Url' => false,
            'QrcodeUrl' => '',
            'CertifiHtml' => '<form action="/fixture/verify"><button>Verify</button></form>',
            'Pay' => ['pay_html' => [
                'type' => 'html',
                'data' => '<form id="fixture-gateway" method="post" action="/fixture/pay"><input name="order" value="8"><button>Pay</button></form><script>window.fixturePaymentReady = true;</script>',
            ]],
        ]);
        foreach ([
            'partials.verified.pending-payment' => '//form[@action="/fixture/verify"]/button',
        ] as $page => $selector) {
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => false]);
            $this->assertCount(1, $this->htmlXPath($html)->query($selector), $page);
        }

        $data['Pay'] += ['credit' => 20, 'use_credit' => 1, 'credit_enough' => 1, 'use_credit_limit' => 1];
        $html = $renderer->renderBlade('themes.clientarea.QRuser.includes.pay', $data, config: ['autoinclude' => false]);
        $xpath = $this->htmlXPath($html);
        $this->assertCount(1, $xpath->query('//*[@class="add-html"]/form[@id="fixture-gateway" and @action="/fixture/pay"]/input[@name="order"]'));
        $this->assertCount(0, $xpath->query('//form//form'));
        $this->assertCount(1, $xpath->query('//*[@class="add-html"]/script[contains(., "fixturePaymentReady")]'));
        $this->assertCount(1, $xpath->query('//script[contains(@src, "/qruser-payment.js?v=")]'));
        $this->assertCount(1, $xpath->query('//input[@name="use_credit" and @checked]'));
        $this->assertCount(1, $xpath->query('//button[contains(@class, "pay-now")]'));
        $this->assertStringNotContainsString('信用额支付', $html);
        $this->assertStringNotContainsString('useCreditLimit', $html);
    }

    public function test_configured_rich_content_and_oauth_render_with_context_specific_safety(): void
    {
        $this->seedTemplateLookups();
        $unsafe = '<script>window.fixtureUnexpected()</script><img src="/logo.png" onerror="fixtureUnexpected()"><a href="javascript:fixtureUnexpected()">Bad</a>';
        $rich = '<a href="/security" class="el-link">Continue</a>'.$unsafe;
        $icon = ThemeOutput::oauthImage('data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'), 40);
        $data = $this->qruserData();
        $data['Userinfo'] = [];
        $data['ErrorMsg'] = $unsafe;
        $data['Login']['oauth'] = true;
        $data['Oauth'] = [
            ['url' => '/oauth/url/qq', 'img' => $icon],
            ['url' => '/oauth/url/weibo', 'img' => $unsafe],
        ];
        $data['Setting']['login_header'] = $rich;
        $data['Setting']['login_footer'] = $rich;
        $renderer = app(BladeRenderer::class);
        foreach (['login', 'register', 'pwreset', 'bind', 'loginaccesstoken'] as $page) {
            $this->bindRequest($page);
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => true]);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(2, $xpath->query('//a[@href="/security" and @class="el-link"]'), $page);
            $this->assertCount(0, $xpath->query('//*[@onerror] | //a[starts-with(@href, "javascript:fixture")]'));
            $this->assertStringNotContainsString('<script>window.fixtureUnexpected()', $html);
            if ($page === 'login') {
                $this->assertCount(1, $xpath->query('//a[@href="/oauth/url/qq"]/img[starts-with(@src, "data:image/svg+xml;base64,")]'));
                $this->assertCount(0, $xpath->query('//a[@href="/oauth/url/weibo"]/*'));
            }
        }

        $this->bindRequest('security');
        $data['Userinfo']['user']['username'] = 'Fixture client';
        $data['Security']['oauthBind'] = [[
            'name' => 'Fixture OAuth', 'oauth' => 'unbind', 'url' => '/oauth/url/qq',
            'img' => ThemeOutput::oauthImage('data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg"/>'), 30),
        ]];
        $html = $renderer->renderBlade('themes.clientarea.QRuser.partials.security.settings', $data, config: ['autoinclude' => false]);
        $xpath = $this->htmlXPath($html);
        $this->assertCount(1, $xpath->query('//*[@class="security-item-icon"]/img[@width="30"]'));
        $this->assertCount(1, $xpath->query('//*[@class="security-item"]//a[@href="/oauth/url/qq"]'));
    }

    public function test_ticket_and_article_rich_text_preserve_links_without_active_markup(): void
    {
        $this->seedTemplateLookups();
        $rich = '<a href="/supporttickets">Support</a><script>fixtureUnexpected()</script><a href="javascript:fixtureUnexpected()" onclick="fixtureUnexpected()">Bad</a>';
        $data = array_replace($this->qruserData(), [
            'ViewTicket' => ['ticket' => ['tid' => 7], 'list' => [['content' => $rich]]],
            'KnowledgeBaseArticle' => ['content' => $rich],
            'ViewAnnouncement' => ['content' => $rich],
        ]);
        $renderer = app(BladeRenderer::class);
        foreach (['viewticket', 'knowledgebaseview', 'newsview'] as $page) {
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => false]);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(0, $xpath->query('//a[starts-with(@href, "javascript:fixture") or contains(@onclick, "fixtureUnexpected")]'));
            $this->assertStringNotContainsString('fixtureUnexpected()', $html);
            $this->assertCount(1, $xpath->query('//a[@href="/supporttickets" and text()="Support"]'));
            if ($page !== 'viewticket') {
                $this->assertCount(1, $xpath->query('//div[contains(@class,"qr-article-content")]'));
                $this->assertCount(0, $xpath->query('//iframe[@id="viewcontent"]'));
            }
        }
    }

    public function test_credit_invoice_header_uses_invoice_identity_and_client_address(): void
    {
        $this->seedTemplateLookups();
        $data = $this->qruserData();
        $data['CreditDetail'] = ['detail' => ['username' => 'Credit Client', 'companyname' => 'Billing & Co']];
        $data['Userinfo']['user']['address1'] = 'Credit Street 27';
        $html = $this->renderAccountTemplate('creditdetail', $data, autoinclude: false);
        $this->assertStringContainsString('Credit Client', $html);
        $this->assertStringContainsString('Billing &amp; Co', $html);
        $this->assertStringContainsString('Credit Street 27', $html);
    }

    public function test_ticket_department_label_uses_the_public_language_dictionary(): void
    {
        $this->seedTemplateLookups();
        $data = $this->qruserData();
        $data['ViewTicket'] = ['ticket' => ['department' => ['name' => 'Fixture Help Desk']]];
        $html = $this->renderAccountTemplate('viewticket', $data, autoinclude: false);
        $this->assertStringContainsString($data['Lang']['work_order_department'].'：Fixture Help Desk', $html);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_qruser_pilot_and_account_pages_match_the_installed_theme(): void
    {
        $this->seedTemplateLookups();
        $data = $this->qruserData();
        $data['Setting']['allow_user_language'] = 1;
        $this->compareTemplate('header', $data, autoinclude: false);
        $html = $this->renderAccountTemplate('clientarea', $data, autoinclude: true);
        $this->assertCount(1, $this->htmlXPath($html)->query('//*[@id="sourceListBox"]'));

        $data['CustomDepot'] = ['OpenNight' => '1', 'QJNight' => '1', 'ClientareaGG' => 'Confirm & continue'];
        request()->cookies->set(\App\Services\Theme\ThemeComposer::MODE_COOKIE, 'dark');
        $html = $this->renderAccountTemplate('clientarea', $data, autoinclude: true);
        $this->assertCount(1, $this->htmlXPath($html)->query('//body[@data-theme="dark"]//*[@id="sourceListBox"]'));

        $data['Userinfo'] = [];
        foreach (['login', 'register'] as $page) {
            $data['TplName'] = $page;
            $this->compareTemplate($page, $data, autoinclude: true);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_all_installed_qruser_templates_keep_the_rendered_bytes(): void
    {
        $this->seedTemplateLookups();
        $prefix = $this->name().'/';
        $keys = \Tests\Support\ThemeHtmlContract::keys(static::class);
        $templates = array_filter($keys, static fn ($key) => str_starts_with($key, $prefix));
        $this->assertNotEmpty($templates);
        $data = $this->qruserData() + [
            'Limit' => 10,
            'Total' => 1,
            'Pages' => '<li><a href="?page=2">2</a></li>',
            'Details' => ['areas' => ['country' => [['name' => 'China']]]],
            'Detail' => [
                'host_data' => ['assignedips' => [], 'domainstatus' => 'Active'],
                'module_button' => ['control' => [], 'console' => []],
                'custom_field_data' => [],
            ],
            'Billing' => [[
                'id' => 12,
                'subtotal' => '10.00',
                'type_zh' => 'Invoice',
                'status' => 'Unpaid',
                'status_zh' => ['name' => 'Unpaid'],
                'due_time' => 1760000000,
            ]],
            'SupportTickets' => [[
                'tid' => 42,
                'c' => 'fixture-ticket-code',
                'title' => 'Network & connectivity',
                'department_name' => 'Support',
                'create_time' => 1760000000,
                'last_reply_time' => 1760001200,
                'status' => ['title' => 'Open', 'color' => '#ccc'],
            ]],
        ];

        $renderer = $this->app->make(BladeRenderer::class);
        foreach (['includes.side' => 'Cloud Instances', 'supporttickets.supporttickets-one' => 'Getting started'] as $partial => $text) {
            $this->assertStringContainsString($text, $renderer->renderBlade('themes.clientarea.QRuser.'.$partial, $data));
        }

        foreach ($templates as $key) {
            $name = substr($key, strlen($prefix), -2);
            $this->assertFileExists(resource_path('views/themes/clientarea/QRuser/'.$name.'.blade.php'));
            $page = array_replace($data, ['TplName' => $name, 'RouteName' => $name]);
            if (in_array($name, ['bind', 'login', 'loginaccesstoken', 'pwreset', 'register'], true)) {
                $page['Userinfo'] = [];
            }

            $this->bindRequest($name);
            $autoinclude = !str_contains($name, '/') && !in_array($name, ['header', 'footer'], true);
            $this->compareTemplate($name, $page, $autoinclude);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_refactored_account_pages_keep_their_dom_and_script_contracts(): void
    {
        $this->seedTemplateLookups();
        $payload = '"</script><span id="fixture-injected">&';
        $data = array_replace($this->qruserData(), [
            'ErrorMsg' => '',
            'SuccessMsg' => '',
            'api_open' => 0,
            'api_open_total' => 1,
            'need_bind_phone' => 0,
            'need_certify' => 0,
            'Verified' => ['certifi_select' => [], 'certifi_message' => ['status' => '0']],
            'ViewBilling' => ['detail' => ['status' => 'Unpaid']],
            'Pay' => ['invoiceid' => 23, 'pay' => true, 'credit' => 12],
            'Detail' => ['module_chart' => [['type' => 'cpu', 'title' => $payload]]],
        ]);
        $data['Userinfo']['user']['api_password'] = 'fixture-credential-'.$payload;
        $data['Userinfo']['user']['is_password'] = 1;
        $data['Post']['real_name'] = $payload;
        $data['Lang']['prompt'] = $payload;

        $cases = [
            ['clientarea', [], [], '//*[@id="sourceListBox"]', ['dashboard-overview']],
            ['includes/clientarea', [], ['TplName' => 'clientarea'], '//script[@src]', ['dashboard-summary']],
            ['includes/chart', [], [], '//*[@id="module_chart_cpu"]', ['product-charts']],
            ['security', [], [], '//*[@id="modifyPwdForm"]//input[@name="old_password"]', ['security-actions']],
            ['apimanage', [], [], '//*[@id="customSureBtn"]', ['api-open']],
            ['loginaccesstoken', [], ['Userinfo' => []], '//form//input[@name="password" and @type="password"]', ['access-login']],
            ['verified', ['action' => 'personal', 'step' => 'info'], [], '//input[@name="real_name"]', ['verified-billing', 'verified-personal-form', 'verified-personal-redirect']],
            ['verified', ['action' => 'enterprises', 'step' => 'info'], [], '//input[@name="company_organ_code"]', ['verified-billing', 'verified-company-form']],
            ['contract', [], [], '//table', ['contract-actions', 'contract-filters', 'contract-delivery']],
            ['contracthost', [], [], '//*[@id="keywords"]', ['contract-host']],
            ['invoicelist', [], [], '//table', ['invoice-list', 'finance-sort']],
            ['invoicelist', ['action' => 'invoiceapply'], [], '//input[@name="invoiceCheckHead"]', ['invoice-apply-filters', 'finance-sort']],
            ['invoiceaddress', ['action' => 'add'], [], '//*[@id="formMain"]//input[@name="province"]', ['invoice-address-form', 'invoice-address-default']],
            ['invoicecompany', ['action' => 'add'], [], '//input[@name="tax_id"]', ['invoice-company-form']],
            ['viewbilling', [], [], '//*[@id="pdfCentent"]', ['invoice-pdf', 'invoice-payment-status']],
            ['includes/pay', [], [], '//*[contains(@class, "select-pay") or contains(@class, "pay-now")]', ['payment']],
            ['includes/upgrade', [], ['Action' => 'upgrade_page'], '//form//input[@name="hid"]', ['upgrade-product-submit']],
            ['includes/upgradeoption', [], ['Action' => 'upgrade_configoption_page'], '//form//input[@name="pid"]', ['upgrade-config-submit', 'upgrade-config-options', 'upgrade-config-quantity']],
            ['includes/upgrade', [], ['ErrorMsg' => $payload], '//style', ['upgrade-product-error']],
            ['includes/upgrade', ['id' => 8], ['Upgrade' => ['amount_total' => '173.50']], '//*[@id="modalUpgradeStepTwo"]//font[text()="173.50"]', ['upgrade-wallet', 'upgrade-promo-shared', 'upgrade-product-promo']],
            ['includes/upgradeoption', ['id' => 8], ['UpgradeConfig' => ['total' => '289.30']], '//*[@id="modalUpgradeConfigStepTwo"]//font[text()="289.30"]', ['upgrade-wallet', 'upgrade-promo-shared', 'upgrade-config-promo', 'upgrade-config-quantity']],
            ['invoiceaddress', [], [], '//table', ['finance-sort', 'invoice-address-filters', 'invoice-address-actions']],
            ['invoicecompany', [], [], '//table', ['finance-sort', 'invoice-company-filters', 'invoice-company-actions']],
            ['clientarea', [], ['CustomDepot' => ['ClientareaGG' => $payload]], '//*[@id="sourceListBox"]', ['dashboard-notice', 'dashboard-overview']],
        ];

        foreach ($cases as [$name, $query, $overrides, $selector, $expectedScripts]) {
            $this->bindRequest($name, $query);
            $html = $this->renderAccountTemplate($name, array_replace($data, ['TplName' => $name], $overrides), !str_contains($name, '/'));
            $xpath = $this->htmlXPath($html);
            $this->assertGreaterThan(0, $xpath->query($selector)->length, $name);
            $this->assertCount(0, $xpath->query('//*[@id="fixture-injected"]'), $name);
            $assets = [];
            foreach ($xpath->query('//script[@src]/@src') as $source) {
                $path = parse_url($source->nodeValue, PHP_URL_PATH);
                $asset = basename($path);
                if (!str_starts_with($asset, 'qruser-')) {
                    continue;
                }
                $file = public_path(ltrim($path, '/'));
                $this->assertFileExists($file);
                $this->assertSame('v='.substr(hash_file('sha256', $file), 0, 12), parse_url($source->nodeValue, PHP_URL_QUERY));
                $assets[] = substr($asset, 7, -3);
            }

            $this->assertSame($expectedScripts, $assets, $name);
            foreach ($xpath->query('//script[@data-qruser-config]') as $config) {
                $decoded = json_decode($config->textContent, true, flags: JSON_THROW_ON_ERROR);
                $this->assertIsArray($decoded);
                $this->assertStringNotContainsString('fixture-credential-', $config->textContent);
            }

            if ($name === 'includes/chart') {
                $config = $xpath->query('//script[@data-qruser-config="qruser-product-charts"]')->item(0);
                $this->assertSame($payload, json_decode($config->textContent, true, flags: JSON_THROW_ON_ERROR)['charts'][0]['title']);
            } elseif ($name === 'security') {
                $this->assertSame('fixture-credential-'.$payload, $xpath->query('//template[@id="qruser-api-credential"]')->item(0)->textContent);
                $this->assertCount(0, $xpath->query('//@*[contains(., "fixture-credential-")]'));
                $this->assertCount(1, $xpath->query('//meta[@name="csrf-token"]'));
            } elseif ($name === 'includes/upgrade' && isset($overrides['ErrorMsg'])) {
                $config = $xpath->query('//script[@data-qruser-config="qruser-upgrade-product-error"]')->item(0);
                $this->assertSame($payload, json_decode($config->textContent, true, flags: JSON_THROW_ON_ERROR)['error']);
            } elseif ($name === 'viewbilling') {
                $this->assertCount(1, $xpath->query('//a[contains(@class, "pdfdownload")]'));
                $this->assertCount(1, $xpath->query('//script[contains(@src, "jspdf.umd.min.js")]/following::script[contains(@src, "qruser-invoice-pdf.js")]'));
            }
        }
    }

    public function test_api_management_renders_only_the_controls_for_its_current_state(): void
    {
        $this->seedTemplateLookups();
        $this->bindRequest('apimanage');
        $data = array_replace($this->qruserData(), [
            'api_open_total' => 1, 'need_bind_phone' => 0, 'need_certify' => 0,
            'server_clause_url' => '/terms',
            'API' => ['client' => ['api_password' => 'synthetic-api-key'], 'form_api' => [0, 0, 0, 0, 0, 0, 0]],
        ]);
        foreach ([1, 2, 0] as $state) {
            $html = $this->renderAccountTemplate('apimanage', array_replace($data, ['api_open' => $state]), false);
            $xpath = $this->htmlXPath($html);
            $disabled = $state === 0;
            $this->assertCount($disabled ? 1 : 0, $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " api-apply ")]'), 'API state '.$state);
            $this->assertCount($disabled ? 1 : 0, $xpath->query('//button[contains(concat(" ", normalize-space(@class), " "), " apiOn ")]'));
            $this->assertCount($disabled ? 1 : 0, $xpath->query('//script[@data-qruser-config="qruser-api-open"]'));
            $this->assertCount($disabled ? 0 : 1, $xpath->query('//button[@id="closeApi"]'));
            $this->assertCount($disabled ? 0 : 1, $xpath->query('//div[@id="api-charts-main"]'));
            $summary = $xpath->query('//script[@data-qruser-config="qruser-api-summary"]');
            $this->assertCount($disabled ? 0 : 1, $summary);
            if (!$disabled) {
                $config = json_decode($summary->item(0)->textContent, true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame($state === 2, $config['locked']);
            }
            $this->assertStringContainsString('.api-apply {', $html, 'The activation card keeps its styles in every state');
        }
    }

    private function renderAccountTemplate(string $page, array $data, bool $autoinclude): string
    {
        return app(BladeRenderer::class)->renderBlade(
            'themes.clientarea.QRuser.'.str_replace('/', '.', $page),
            array_replace(['TplName' => $page], $data, ['RouteName' => $page]),
            config: ['autoinclude' => $autoinclude],
        );
    }

    private function htmlXPath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    private function bindRequest(string $name, ?array $query = null): void
    {
        $request = Request::create('/'.$name.'?'.($query === null ? 'sample=first%20%26%20second&domain_status[]=Active' : http_build_query($query)), 'POST', [
            'message' => 'Test & confirm',
        ]);
        $request->setLaravelSession($this->app['session']->driver('array'));
        $request->session()->put('_token', 'parity-fixture-token');
        $this->app->instance('request', $request);
    }

    private function seedTemplateLookups(): void
    {
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('');
        $this->createProductEditTables(['configuration', 'product_first_groups', 'product_groups', 'news_type', 'news_menu']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Compute']);
        DB::table('product_groups')->insert(['id' => 2, 'gid' => 1, 'name' => 'Cloud Instances', 'tagline' => 'Compute services']);
        DB::table('news_type')->insert(['id' => 3, 'parent_id' => 2, 'title' => 'Documentation']);
        DB::table('news_menu')->insert(['parent_id' => 3, 'title' => 'Getting started', 'hidden' => '0']);
    }

    private function compareTemplate(string $page, array $data, bool $autoinclude): string
    {
        $html = app(BladeRenderer::class)->renderBlade(
            'themes.clientarea.QRuser.'.str_replace('/', '.', $page),
            $data,
            config: ['autoinclude' => $autoinclude],
        );
        $this->assertBladeContract($page, $html);
        return $html;
    }

    private function qruserData(): array
    {
        $_LANG = [];
        require public_path('language/chinese.php');

        return [
            'TplName' => 'clientarea',
            'Title' => 'QRuser fixture & client',
            'CustomDepot' => [],
            'Night' => '',
            'Get' => [],
            'Post' => ['email' => 'client@example.test'],
            'ErrorMsg' => 'Please check & retry',
            'SuccessMsg' => 'Test confirmed',
            'Oauth' => [],
            'SmsCountry' => [],
            'Token' => 'parity-fixture-page-token',
            'Lang' => $_LANG,
            'Language' => ['chinese' => ['display_flag' => 'cn', 'display_name' => '中文']],
            'LanguageCheck' => ['display_flag' => 'cn', 'display_name' => '中文'],
            'Nav' => [['name' => 'Fixture services', 'url' => '/service?groupid=1', 'fa_icon' => 'services']],
            'Setting' => [
                'company_name' => 'Fixture & Co',
                'web_jump_url' => '/',
                'system_url' => 'https://site.example.test',
                'templates' => 'QRuser',
            ],
            'Userinfo' => ['user' => ['id' => 17, 'username' => '测试用户', 'email' => 'client@example.test', 'create_time' => 1760000000]],
            'ClientArea' => ['index' => [
                'client' => ['credit' => '12.00'],
                'invoice_unpaid' => '2.00',
                'host_nav' => [['groupname' => 'Fixture services', 'count' => 1]],
            ]],
            'Login' => ['allow_login_email' => 1, 'allow_login_email_captcha' => 1, 'is_captcha' => 1],
            'Register' => ['allow_register_email' => 1, 'allow_email_register_code' => 1],
            'Verify' => ['is_captcha' => 1],
        ];
    }

    private array $contractCalls = [];

    private function assertBladeContract(string $page, string $html): void
    {
        $case = $this->name().'/'.$page;
        $index = $this->contractCalls[$case] = ($this->contractCalls[$case] ?? 0) + 1;
        $key = $case.'/'.$index;
        $expected = \Tests\Support\ThemeHtmlContract::baseline(static::class, $key);
        $actual = \Tests\Support\ThemeHtmlContract::describe(\Tests\Support\ThemeHtmlContract::normalizeQruserAssetVersions($html));
        if ($page === 'product_divert/pushpulllist') {
            $xpath = $this->htmlXPath($html);
            $this->assertSame('共 1 条', trim($xpath->query('//div[contains(@class, "table-pageinfo")]/span[1]')->item(0)->textContent));
            $this->assertSame('10', $xpath->query('//select[@id="limitSel"]/option[@selected]')->item(0)->getAttribute('value'));
        }
        if (in_array($page, ['login', 'register', 'pwreset', 'bind', 'includes/verify', 'includes/verify-login'], true)) {
            $xpath = $this->htmlXPath($html);
            $partial = str_starts_with($page, 'includes/');
            $challenges = $xpath->query(($partial ? '' : '//form').'//*[@data-captcha-purpose]');
            $asset = $xpath->query('//script[contains(@src, "/assets/js/captcha.js?v=")]');
            $this->assertCount($challenges->length ? 1 : 0, $asset);
            if ($challenges->length) {
                $version = substr(hash_file('sha256', public_path('themes/clientarea/QRuser/assets/js/captcha.js')), 0, 12);
                $this->assertSame('/themes/clientarea/QRuser/assets/js/captcha.js?v='.$version, $asset->item(0)->getAttribute('src'));
            }
            foreach ($challenges as $challenge) {
                $this->assertCount(1, $xpath->query('.//input[@name="captcha" and @disabled]', $challenge));
                $this->assertCount(1, $xpath->query('.//input[@name="captcha_payload" and @disabled]', $challenge));
                $this->assertCount(1, $xpath->query('.//button[@data-captcha-refresh and @type="button"]', $challenge));
            }
            $this->assertStringNotContainsString('captcha_key', $html);
            $this->assertStringNotContainsString('onClick="getVerify(', $html);
            preg_match_all('~((?:\.\./|/)themes/clientarea/QRuser/assets/js/public(?:tfs)?\.js)\?v=([a-f0-9]{12})~', $html, $assets, PREG_SET_ORDER);
            foreach ($assets as [, $path, $version]) {
                $this->assertSame(substr(hash_file('sha256', public_path(ltrim($path, './'))), 0, 12), $version);
            }
            if ($partial) {
                $this->assertSame($expected['styles'], $actual['styles'], $key);
                $html = preg_replace('~<script defer src="/themes/clientarea/QRuser/assets/js/captcha\.js\?v=[a-f0-9]{12}"></script>~', '', $html);
                $remaining = \Tests\Support\ThemeHtmlContract::describe($html)['scripts'];
                $this->assertSame($remaining, array_values(array_intersect($expected['scripts'], $remaining)), $key);
                $this->assertLessThanOrEqual($challenges->length, count($expected['scripts']) - count($remaining), $key);
                return;
            }
        }
        if ($page === 'creditdetail') {
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $this->assertCount(1, $xpath->query('//*[@id="pay-content"]//script[contains(@src, "qruser-payment.js?v=")]'));
        }
        $this->assertSame($expected, $actual, $key);
    }
}
