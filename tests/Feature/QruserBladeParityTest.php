<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeSelection;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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

        $this->app->instance(PluginManager::class, new class('') extends PluginManager {
            public function hook(string $hookName, mixed $params = null): array
            {
                return ["Hook <$hookName>"];
            }
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->workspace)) {
            File::deleteDirectory($this->workspace);
        }

        parent::tearDown();
    }

    public function test_bundled_default_asset_urls_preserve_theme_and_suffix_contracts(): void
    {
        $this->assertSame('/themes/clientarea/QRuser/assets/legacy-default/js/public.js?v=1',
            BladeRenderer::assetUrl('/themes/clientarea/QRuser', 'assets/js/public.js?v=1', sourceTheme: 'default'));
        $this->assertSame('/themes/clientarea/default/assets/js/other.js',
            BladeRenderer::assetUrl('/themes/clientarea/other', 'assets/js/other.js', sourceTheme: 'default'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_qruser_pilot_and_account_pages_match_the_installed_theme(): void
    {
        $data = $this->qruserData();
        $data['Setting']['allow_user_language'] = 1;
        $this->compareTemplate('header', $data, autoinclude: false);
        $this->compareTemplate('clientarea', $data, autoinclude: true);

        $data['CustomDepot'] = ['OpenNight' => '1', 'QJNight' => '1', 'ClientareaGG' => 'Confirm & continue'];
        $this->compareTemplate('clientarea', $data, autoinclude: true);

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
        if ($page === 'servicedetail/zjmfdcim') {
            // The last script lost an unused AJAX block. Check the surviving handlers explicitly.
            $this->assertCount(count($expected['scripts']), $actual['scripts']);
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//script[contains(., "function veriCrackPsd()") and contains(., "function veriRebuildPsd()") and contains(., "#copyIPContent") and contains(., "#rebuildPsdForm")]'));
            $this->assertStringNotContainsString('getMirrorOsConfig', $html);
            array_pop($expected['scripts']);
            array_pop($actual['scripts']);
        } elseif ($page === 'viewbilling') {
            // Removing the comment-only script shifts the script placeholders in the markup digest.
            $xpath = $this->htmlXPath($html);
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $this->assertCount(1, $xpath->query('//a[contains(@class, "pdfdownload")]'));
            $this->assertCount(1, $xpath->query('//script[contains(., "html2canvas(document.getElementById") and contains(., "PDF.save(")]'));
            $this->assertStringNotContainsString('原HTML代码', $html);
            $markupWithPlaceholder = preg_replace(
                '~(<script src="[^"]*/jspdf\.umd\.min\.js"></script>)~',
                '$1<script></script>',
                $html,
                1,
                $count,
            );
            $this->assertSame(1, $count);
            $actual['markup'] = \Tests\Support\ThemeHtmlContract::describe($markupWithPlaceholder)['markup'];
            array_splice($expected['scripts'], 18, 1);
        }
        $this->assertSame($expected, $actual, $key);
    }
}
