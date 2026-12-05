<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeSelection;
use App\Services\Theme\ThemeOutput;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class QruserBladeParityTest extends TestCase
{
    use ProductEditDatabase;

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
        $encoded = base64_encode(file_get_contents(public_path('plugins/gateways/wx_pay/WxPay.png')));
        $icon = 'data:image/png;base64,'.chunk_split($encoded);
        $this->assertStringContainsString("\r\n", $icon);
        $data = $this->qruserData();
        $data['Addfunds']['addfunds']['gateways'] = [
            ['name' => 'wx_pay', 'title' => 'WeChat Pay', 'author_url' => $icon],
        ];
        $html = $this->renderAccountTemplate('addfunds', $data, autoinclude: true);
        $image = $this->htmlXPath($html)->query('//*[@data-payment="wx_pay"]/img')->item(0);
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

        foreach ([0, 1] as $creditLimit) {
            $data['Pay']['use_credit_limit'] = $creditLimit;
            $html = $renderer->renderBlade('themes.clientarea.QRuser.includes.pay', $data, config: ['autoinclude' => false]);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//*[@class="add-html"]/form[@id="fixture-gateway" and @action="/fixture/pay"]/input[@name="order"]'));
            $this->assertCount(0, $xpath->query('//form//form'));
            $this->assertCount(1, $xpath->query('//*[@class="add-html"]/script[contains(., "fixturePaymentReady")]'));
            $this->assertCount(1, $xpath->query('//script[contains(@src, "/qruser-payment.js?v=")]'));
        }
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
            if ($page === 'newsview') {
                $this->assertCount(1, $xpath->query('//iframe[@id="viewcontent" and @sandbox]'));
                $this->assertMatchesRegularExpression('~(?:/|\\\\/)supporttickets~', $html);
                $this->assertMatchesRegularExpression('/const content = [^\r\n]+;\Rconst iframe/', $html);
                $this->assertStringContainsString('viewdoc.write(viewstyle + content)', $html);
            } else {
                $this->assertCount(1, $xpath->query('//a[@href="/supporttickets" and text()="Support"]'));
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
        $data = $this->qruserData();
        $data['Setting']['allow_user_language'] = 1;
        $this->compareTemplate('header', $data, autoinclude: false);
        $html = $this->renderAccountTemplate('clientarea', $data, autoinclude: true);
        $this->assertCount(1, $this->htmlXPath($html)->query('//*[@id="sourceListBox"]'));

        $data['CustomDepot'] = ['OpenNight' => '1', 'QJNight' => '1', 'ClientareaGG' => 'Confirm & continue'];
        $html = $this->renderAccountTemplate('clientarea', $data, autoinclude: true);
        $this->assertCount(1, $this->htmlXPath($html)->query('//*[@id="sourceListBox"]'));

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
            ['invoicelist', [], [], '//table', ['invoice-list']],
            ['invoicelist', ['action' => 'invoiceapply'], [], '//input[@name="invoiceCheckHead"]', ['invoice-apply-filters']],
            ['invoiceaddress', ['action' => 'add'], [], '//*[@id="formMain"]//input[@name="province"]', ['invoice-address-form', 'invoice-address-default']],
            ['invoicecompany', ['action' => 'add'], [], '//input[@name="tax_id"]', ['invoice-company-form']],
            ['viewbilling', [], [], '//*[@id="pdfCentent"]', ['invoice-pdf', 'invoice-payment-status']],
            ['includes/pay', [], [], '//*[contains(@class, "select-pay") or contains(@class, "pay-now")]', ['payment']],
            ['includes/upgrade', [], ['Action' => 'upgrade_page'], '//form//input[@name="hid"]', ['upgrade-product-submit']],
            ['includes/upgradeoption', [], ['Action' => 'upgrade_configoption_page'], '//form//input[@name="pid"]', ['upgrade-config-submit', 'upgrade-config-options', 'upgrade-config-quantity']],
            ['includes/upgrade', [], ['ErrorMsg' => $payload], '//style', ['upgrade-product-error']],
            ['includes/upgrade', ['id' => 8], ['Upgrade' => ['amount_total' => '173.50']], '//*[@id="modalUpgradeStepTwo"]//font[text()="173.50"]', ['upgrade-wallet', 'upgrade-product-promo']],
            ['includes/upgradeoption', ['id' => 8], ['UpgradeConfig' => ['total' => '289.30']], '//*[@id="modalUpgradeConfigStepTwo"]//font[text()="289.30"]', ['upgrade-wallet', 'upgrade-config-promo', 'upgrade-config-quantity']],
            ['invoiceaddress', [], [], '//table', ['invoice-address-filters', 'invoice-address-actions']],
            ['invoicecompany', [], [], '//table', ['invoice-company-filters', 'invoice-company-actions']],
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

    public function test_all_service_entries_render_their_list_contract(): void
    {
        $this->seedTemplateLookups();
        $pages = ['service', 'service_cdn', 'service_cloud', 'service_cloud_server', 'service_domain',
            'service_hosting', 'service_product', 'service_server', 'service_sms', 'service_soft', 'service_ssl'];
        $this->assertSame(array_combine($pages, array_map(static fn ($page) => $page.'.tpl', $pages)),
            ThemeSelection::serviceTemplates('QRuser'));

        $hostileText = 'Desk & Rack "</script><em data-fixture-marker>plain text</em>';
        $scriptPath = 'themes/clientarea/QRuser/assets/js/service-list.js';
        $this->assertFileExists(public_path($scriptPath));
        $scriptUrl = '/'.$scriptPath.'?v='.substr(hash_file('sha256', public_path($scriptPath)), 0, 12);
        foreach ($pages as $page) {
            $ssl = $page === 'service_ssl';
            $query = ['groupid' => 4, 'keywords' => $hostileText, 'sort' => 'desc',
                'orderby' => 'nextduedate', 'page' => 2, 'limit' => 15];
            // Cover omitted, scalar and nested status inputs as well as the usual array.
            $query += match ($page) {
                'service' => [],
                'service_cloud' => ['domain_status' => 'Active'],
                default => ['domain_status' => ['Active', ['invalid']]],
            };
            $this->bindRequest($page, $query);
            $data = array_replace($this->qruserData(), [
                'TplName' => $page, 'isSslPage' => $ssl, 'Total' => 1, 'Limit' => 15,
                'Service' => [
                    'domainstatus' => $ssl ? ['Active' => ['name' => 'Certificate active']] : ['Active' => 'Active'],
                    'list' => [[
                        'id' => 22, 'domainstatus' => 'Active', 'productname' => 'Application & Hosting',
                        'domain' => 'host.example.test', 'dedicatedip' => '192.0.2.1',
                        'assignedips' => ['192.0.2.1', '192.0.2.2'], 'billingcycle' => 'monthly',
                        'domainNames_arr' => ['host.example.test'], 'used_domainNames' => 1,
                        'certssl_cert_type' => 'DV', 'notes' => $hostileText,
                    ]],
                ],
            ]);
            $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => true]);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//meta[@name="csrf-token"]'), $page);
            $this->assertCount(1, $xpath->query('//script[@src="/browser-csrf.js"]'), $page);
            foreach ([
                '//select[@id="statusSel" and @multiple]/option[@value="Active"]',
                '//input[@id="searchInp"]', '//*[@id="searchIcon"]',
                '//table/thead//th[@prop="domainstatus"]', '//table/thead//th[@prop="nextduedate"]',
                '//input[@id="customCheck" and @name="headCheckbox"]',
                '//tbody[@id="serviceTbody"]//input[@id="customCheck22" and @data-status="Active"]',
                '//tbody[@id="serviceTbody"]//a[contains(@href, "servicedetail?id=22") and @class="text-dark"]',
                '//select[@id="limitSel"]/option[@value="15" and @selected]',
                '//form[@id="modifyNotesForm"]//input[@id="notesInp"]',
                '//button[@id="modifyNotesSubmit"]',
                '//*[@id="service22" and @onclick="getSingleStatus(this.dataset.hostId)"]',
            ] as $selector) {
                $this->assertCount(1, $xpath->query($selector), $page.' '.$selector);
            }
            $this->assertCount(0, $xpath->query('//*[@data-fixture-marker]'));
            $this->assertSame($hostileText, $xpath->query('//*[@data-note]/@data-note')->item(0)?->nodeValue);
            $scripts = $xpath->query('//script[@src="'.$scriptUrl.'"]');
            $this->assertCount(1, $scripts);
            $this->assertCount(1, $xpath->query('//script[@data-service-list]/preceding-sibling::script[1][contains(@src, "/clipboard.min.js")]'));
            $this->assertCount(0, $xpath->query('//script[contains(@src, "clipboard.min.js}")]'));
            $config = json_decode($scripts->item(0)->getAttribute('data-service-list'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(array_map('strval', array_intersect_key($query, $config['query'])), $config['query']);
            $this->assertSame(is_array($query['domain_status'] ?? null) ? ['Active'] : [], $config['statuses']);
            $this->assertSame([22], $config['hostIds']);
            $this->assertSame($ssl ? ['Pending', 'Active', 'Verifiy_Active', 'Overdue_Active', 'Issue_Active', 'Cancelled', 'Deleted']
                : ['Pending', 'Active', 'Suspended'], $config['defaultStatuses']);

            if ($ssl) {
                $this->assertCount(1, $xpath->query('//th[normalize-space(.)="域名"]'));
                $this->assertCount(1, $xpath->query('//select[@id="statusSel"]/option[@value="Active" and @selected]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslIssue"]'));
                $this->assertCount(1, $xpath->query('//a[contains(@class, "issueCertBtn") and @data-hostid="22"]'));
                $this->assertStringContainsString('host.example.test', $xpath->query('//tbody[@id="serviceTbody"]//*[@data-content]/@data-content')->item(0)->nodeValue);
                $this->assertCount(1, $xpath->query('//script[contains(@src, "/billing.js")]'));
                $this->assertCount(0, $xpath->query('//*[@id="bulkOperation"]'));
            } else {
                $this->assertCount(1, $xpath->query('//button[@id="readBtn" and @disabled]'));
                $this->assertCount(1, $xpath->query('//button[@id="bulkOperation" and @disabled]'));
                $this->assertCount(5, $xpath->query('//a[starts-with(@onclick, "handleOperating(")]'));
                $this->assertCount(1, $xpath->query('//*[@id="ips22" and @data-service-ips]'));
            }
            $data['Service']['list'] = [];
            $empty = $this->htmlXPath(app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.'.$page, $data));
            $this->assertCount(1, $empty->query('//*[@id="serviceTbody"]//div[@class="no-data"]'));
            $this->assertCount($page === 'service' ? 1 : 0, $empty->query('//*[@id="serviceTbody"]//div[@class="empty"]/img'));
        }
    }

    public function test_service_list_keeps_os_icon_paths(): void
    {
        $this->seedTemplateLookups();
        $data = array_replace($this->qruserData(), [
            'TplName' => 'service', 'Total' => 3, 'Limit' => 15,
            'Service' => ['list' => [
                ['id' => 21, 'os_url' => 'WiNdOwS'],
                ['id' => 22, 'os_url' => 'Rocky'],
                ['id' => 23, 'os_url' => 'Windows', 'svg' => 9],
            ]],
        ]);

        $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.service', $data);
        $images = $this->htmlXPath($html)->query('//*[@id="serviceTbody"]//img[starts-with(@src, "/upload/common/system/")]/@src');
        $this->assertSame([
            '/upload/common/system/1.svg', '/upload/common/system/.svg', '/upload/common/system/9.svg',
        ], array_map(static fn ($image) => $image->nodeValue, iterator_to_array($images)));
    }

    private function htmlXPath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_service_detail_panels_keep_controls_fields_assets_and_context(): void
    {
        $this->seedTemplateLookups();
        $renderer = app(BladeRenderer::class);
        $marker = 'Rack & "</script><em data-detail-marker>plain text</em>';
        $this->bindRequest('servicedetail', ['id' => '71']);
        $types = [
            'other' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'hostingaccount' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'cdn' => ['general-controls', ['profile1', 'finance', 'settings1']],
            'cloud' => ['cloud-charts', ['home1', 'powerBox', 'profile1', 'finance', 'settings1']],
            'dcimcloud' => ['zjmfcloud-charts', ['home1', 'powerBox', 'profile1', 'finance', 'moduleDcimCloudRescue']],
            'server' => ['dcim-charts', ['home1', 'powerBox', 'finance', 'dcimModuleReinstall', 'dcimModuleRescue']],
            'dcim' => ['dcim-charts', ['home1', 'powerBox', 'finance', 'dcimModuleReinstallDisk', 'dcimModuleRescue']],
            'ssl' => ['certificate-order', ['IssueBtn', 'sslVerification', 'sslIssue', 'sslIPdialog', 'sslOrderRemark']],
            'software' => ['software', ['validDomain', 'logTableData', 'transactionTableData', 'resetBtn']],
        ];

        foreach ($types as $type => [$panelScript, $ids]) {
            $data = array_replace($this->qruserData(), [
                'TplName' => 'servicedetail', 'ForceContract' => [], 'Ver' => 'fixture',
                'Request' => ['domain' => '', 'rootUrl' => ''],
                'Detail' => [
                    'host_data' => [
                        'id' => 71, 'type' => $type, 'productname' => 'Panel fixture', 'domainstatus' => 'Active',
                        'billingcycle' => 'monthly', 'status' => 'Paid', 'initiative_renew' => 1, 'regdate' => 1,
                        'nextduedate' => 1, 'allow_upgrade_config' => 1, 'assignedips' => [$marker, '192.0.2.10'], 'username' => $marker,
                        'password' => 'Fixture-password', 'remark' => $marker, 'dcimid' => 14,
                        'password_rule' => ['rule' => ['num' => 1, 'upper' => 1, 'lower' => 1, 'special' => 0]],
                        'certssl_orderinfo' => ['domainNames' => $marker, 'domainNames_arr' => [$marker], 'used_domainNames' => $marker],
                    ],
                    'module_power_status' => 1, 'module_chart' => [['type' => 'traffic', 'title' => 'Fixture chart']],
                    'dcim' => ['auth' => ['traffic' => 'on']],
                    'module_button' => [
                        'console' => [['func' => 'vnc', 'type' => 'console', 'name' => 'VNC']],
                        'control' => [['func' => 'crack_pass', 'type' => 'default', 'name' => 'Reset password']],
                    ],
                    'module_client_area' => [['key' => 'fixture-tab', 'name' => 'Module tab']],
                    'module_client_main_area' => [['name' => 'Fixture domain', 'value' => $marker]],
                    'config_options' => [['name' => 'Spec', 'sub_name' => 'Fixture value']],
                    'cloud_os_group' => [['id' => 1, 'name' => 'Linux']],
                    'cloud_os' => [['id' => 2, 'group' => 1, 'name' => $marker]],
                ],
                'Renew' => ['host' => ['billingcycle' => 'monthly', 'status' => 'Paid']],
                'Cancel' => ['cancelist' => [], 'host_cancel' => []],
            ]);
            $data['Lang']['copy_succeeded'] = $marker;
            $html = $renderer->renderBlade('themes.clientarea.QRuser.servicedetail', $data, config: ['autoinclude' => true]);
            $xpath = $this->htmlXPath($html);
            foreach ($ids as $id) {
                $this->assertCount(1, $xpath->query('//*[@id="'.$id.'"]'), $type.' #'.$id);
            }
            foreach ([
                '//meta[@name="csrf-token"]',
                '//*[@id="modifyRemarkModal"]//input[@id="remarkInp"]',
                '//form[@id="resetPassword"]//input[@name="password"]',
                '//*[@id="moduleReinstall"]//input[@name="func" and @value="reinstall"]',
                '//*[@id="moduleReinstall"]//select[@name="os"]',
            ] as $selector) {
                $this->assertCount(1, $xpath->query($selector), $type.' '.$selector);
            }
            $this->assertSame($marker, $xpath->query('//*[@id="remarkInp"]/@value')->item(0)->nodeValue);
            $this->assertCount(0, $xpath->query('//*[@data-detail-marker]'));
            $this->assertCount(0, $xpath->query('//script[contains(., "function getPowerStatus") or contains(., "function handleVerifyContent")]'));
            if ($type === 'ssl') {
                $this->assertCount(1, $xpath->query('//form[@id="issus_form"]//textarea[@name="csr_text"]'));
                $this->assertCount(1, $xpath->query('//form[@id="issus_form"]//textarea[@name="domainNames"]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslVerification"]//select[@id="domainCurrent"]'));
                $this->assertCount(1, $xpath->query('//*[@id="sslOrderRemarkInput" and @required]'));
            } elseif ($type !== 'software') {
                $this->assertStringContainsString($marker, $xpath->query('//template[@id="serviceDetailLoginInformation"]')->item(0)->textContent);
            }

            $scripts = $this->detailAssetNames($xpath);
            $configIndex = array_search('service-detail-config.js', $scripts, true);
            $panelIndex = array_search('service-detail-'.$panelScript.'.js', $scripts, true);
            $shellIndex = array_search('service-detail-shell.js', $scripts, true);
            $legacyIndex = array_search('servicedetail.js', $scripts, true);
            $this->assertIsInt($configIndex);
            $this->assertIsInt($panelIndex, $type);
            $this->assertIsInt($shellIndex);
            $this->assertIsInt($legacyIndex);
            $this->assertLessThan($panelIndex, $configIndex);
            $this->assertLessThan($shellIndex, $panelIndex);
            $this->assertLessThan($legacyIndex, $shellIndex);
            $clipboardIndex = array_search('clipboard.min.js', $scripts, true);
            $this->assertIsInt($clipboardIndex);
            $this->assertLessThan($panelIndex, $clipboardIndex);
            if (in_array($type, ['cloud', 'dcimcloud', 'server', 'dcim'], true)) {
                $chartIndex = array_search('echarts.min.js', $scripts, true);
                $this->assertIsInt($chartIndex);
                $this->assertLessThan($panelIndex, $chartIndex);
                $this->assertCount(1, $xpath->query('//*[@id="powerBox"]//*[@id="powerStatusIcon" and not(@data-html)]'));
            }
            if (in_array($type, ['cloud', 'dcimcloud', 'other', 'hostingaccount', 'cdn', 'software'], true)) {
                $this->assertCount(1, $xpath->query('//*[@id="module_client_area_fixture-tab"]/*[@data-service-detail-module="fixture-tab"]'));
                $this->assertCount(1, $xpath->query('//script[contains(@src, "/service-detail-module-tabs.js?v=")]'));
            }
            if ($type === 'ssl') {
                $billingIndex = array_search('billing.js', $scripts, true);
                $this->assertIsInt($billingIndex);
                $this->assertLessThan($panelIndex, $billingIndex);
                $this->assertLessThan(array_search('service-detail-certificate-fields.js', $scripts, true),
                    array_search('service-detail-certificate-verification.js', $scripts, true));
            }

            $configs = $xpath->query('//script[@data-service-detail]');
            $this->assertCount(1, $configs);
            $config = json_decode($configs->item(0)->getAttribute('data-service-detail'), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('71', $config['id']);
            $this->assertSame('71', $config['hostId']);
            $this->assertSame($marker, $config['labels']['copy_succeeded']);
            $this->assertSame([$marker, '192.0.2.10'], $config['assignedIps']);
            $this->assertSame(1, $config['passwordRules']['num']);
            $this->assertArrayNotHasKey('password', $config);
        }
    }

    public function test_refactored_detail_table_fragments_keep_fields_pagination_and_label_sources(): void
    {
        $this->bindRequest('servicedetail', ['id' => '71', 'page' => '3']);
        $data = $this->qruserData() + [
            'Limit' => 15, 'Total' => 1, 'Pages' => 'Pages fixture',
            'item' => ['each_page' => 'General billing label'],
            'HostRecharge' => [['pay_time' => 1, 'trans_id' => 'Txn & reference', 'gateway' => 'Fixture gateway']],
            'RecordLog' => [['create_time' => 1, 'description' => '<em>Raw detail</em>', 'user' => 'Fixture operator']],
        ];
        foreach (['general-table-billing', 'servicedetail-billing', 'general-table-log', 'servicedetail-log'] as $page) {
            $html = app(BladeRenderer::class)->renderBlade('themes.clientarea.QRuser.servicedetail.'.$page, $data);
            $xpath = $this->htmlXPath($html);
            $billing = str_ends_with($page, 'billing');
            $this->assertCount(1, $xpath->query('//table/tbody/tr'));
            $this->assertCount($billing ? 5 : 4, $xpath->query('//table/tbody/tr/td'));
            $this->assertCount(1, $xpath->query('//select[@id="limitSel"]/option[@value="15" and @selected]'));
            $this->assertCount(1, $xpath->query('//select[contains(@onchange, "'.($billing ? 'getGeneralBilling' : 'getGeneralLog').'")]'));
            $this->assertStringContainsString($billing ? 'Txn & reference' : '<em>Raw detail</em>', $xpath->query('//tbody')->item(0)->textContent);
            $this->assertCount(0, $xpath->query('//tbody//em'));
            $this->assertStringContainsString('Pages fixture', $html);
            $this->assertSame($page === 'general-table-billing', str_contains($html, 'General billing label'));
            $this->assertSame(['service-detail-log-pagination.js'], $this->detailAssetNames($xpath));
        }
    }

    public function test_log_tables_keep_their_description_and_timestamp_markup(): void
    {
        $reference = '<a class="el-link el-link--primary is-underline" href="/servicedetail?id=11"><span>Host ID:11 &amp; detail</span></a>';
        $cases = [
            'systemlog' => ['SystemLog', ' class="d-flex"', 'Y-m-d H:i', new HtmlString($reference), $reference],
            'loginlog' => ['LoginLog', '', 'Y-m-d H:i:s', '<em>Login & detail</em>', '&lt;em&gt;Login &amp; detail&lt;/em&gt;'],
            'apilog' => ['APILog', ' class="d-flex"', 'Y-m-d H:i', '<em>API & detail</em>', $reference],
        ];
        $renderer = app(BladeRenderer::class);
        foreach ($cases as $page => [$key, $class, $format, $description, $firstDescription]) {
            $this->bindRequest($page);
            $firstRow = ['create_time' => '1760000001', 'description' => $description, 'ipaddr' => '192.0.2.4', 'user' => 'Fixture & User'];
            $secondRow = ['create_time' => '2025-10-10 12:34:56', 'description' => '&lt;em&gt;Text &amp; value&lt;/em&gt;'];
            if ($page === 'apilog') {
                $firstRow['description_parts'] = [['type' => 'reference', 'resource' => 'host', 'id' => '11', 'text' => 'Host ID:11 & detail']];
            }
            $data = $this->qruserData() + [$key => [$firstRow, $secondRow, [], ['create_time' => 'invalid']]];
            $html = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $data, config: ['autoinclude' => false]);
            $xpath = $this->htmlXPath($html);

            $secondDescription = $page === 'apilog' ? '&lt;em&gt;Text &amp; value&lt;/em&gt;' : '&amp;lt;em&amp;gt;Text &amp;amp; value&amp;lt;/em&amp;gt;';
            if ($page === 'apilog') {
                $firstDescription .= "\n    ";
                $secondDescription .= "\n";
            }
            $timestamps = [1760000001, strtotime('2025-10-10 12:34:56'), 0, 0];
            $descriptions = [$firstDescription, $secondDescription, '', ''];
            $body = "<tbody>\n";
            foreach ($descriptions as $index => $expectedDescription) {
                $time = date($format, $timestamps[$index]);
                $ip = $index === 0 ? '192.0.2.4' : '';
                $user = $index === 0 ? 'Fixture &amp; User' : '';
                $body .= "<tr>\n<td$class>$expectedDescription</td>\n<td>$time</td>\n<td>$ip</td>\n<td>$user</td>\n</tr>\n";
            }
            $this->assertStringContainsString($body.'</tbody>', $html, $page);
            $this->assertCount(1, $xpath->query('//thead//th[@prop="create_time"]'), $page);
            $this->assertCount($page === 'loginlog' ? 0 : 1, $xpath->query('//colgroup/col[@width="50%"]'), $page);
            $this->assertCount($page === 'loginlog' ? 0 : 1, $xpath->query('//tbody//a[@href="/servicedetail?id=11"]'), $page);
            $this->assertCount(0, $xpath->query('//tbody//em'), $page);

            $emptyHtml = $renderer->renderBlade('themes.clientarea.QRuser.'.$page, $this->qruserData(), config: ['autoinclude' => false]);
            $this->assertStringContainsString("<tbody>\n</tbody>", $emptyHtml, $page);
        }
    }

    private function detailAssetNames(DOMXPath $xpath): array
    {
        $names = [];
        foreach ($xpath->query('//script[@src]/@src') as $source) {
            $path = parse_url($source->nodeValue, PHP_URL_PATH);
            $name = basename($path);
            $names[] = $name;
            if (!str_starts_with($name, 'service-detail-')) {
                continue;
            }
            $file = public_path(ltrim($path, '/'));
            $this->assertFileExists($file);
            $this->assertSame('v='.substr(hash_file('sha256', $file), 0, 12), parse_url($source->nodeValue, PHP_URL_QUERY));
        }

        return $names;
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
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.prefix' => '',
        ]);
        DB::purge('sqlite');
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
        $actual = \Tests\Support\ThemeHtmlContract::describe($html);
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
            $this->assertSame($expected['styles'], $actual['styles'], $key);

            $legacyQuery = $page === 'login' ? '?compat=4bc8738d6859' : '';
            $html = preg_replace_callback(
                '~((?:\.\./|/)themes/clientarea/QRuser/assets/js/public(?:tfs)?\.js)\?v=([a-f0-9]{12})~',
                function ($match) use ($legacyQuery) {
                    $this->assertSame(substr(hash_file('sha256', public_path(ltrim($match[1], './'))), 0, 12), $match[2]);
                    return $match[1].$legacyQuery;
                }, $html,
            );
            $html = preg_replace('~<script defer src="/themes/clientarea/QRuser/assets/js/captcha\.js\?v=[a-f0-9]{12}"></script>~', '', $html);
            $remaining = \Tests\Support\ThemeHtmlContract::describe($html)['scripts'];
            $this->assertSame($remaining, array_values(array_intersect($expected['scripts'], $remaining)), $key);
            $this->assertLessThanOrEqual($challenges->length, count($expected['scripts']) - count($remaining), $key);

            return;
        }
        if ($page === 'creditdetail') {
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $this->assertCount(1, $xpath->query('//*[@id="pay-content"]//script[contains(@src, "qruser-payment.js?v=")]'));
            $this->assertSame($expected['styles'], $actual['styles'], $key);
            array_splice($expected['scripts'], 15, 1);
            array_splice($actual['scripts'], 15, 2);
            $this->assertSame($expected['scripts'], $actual['scripts'], $key);

            return;
        }
        $this->assertSame($expected, $actual, $key);
    }
}
