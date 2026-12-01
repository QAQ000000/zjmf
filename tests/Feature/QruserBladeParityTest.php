<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use App\Services\Theme\BladeRenderer;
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
            'Service' => [
                'domainstatus' => ['Active' => 'Active'],
                'list' => [[
                    'id' => 22,
                    'domainstatus' => 'Active',
                    'productname' => 'Application & Hosting',
                    'domain' => 'host.example.test',
                    'dedicatedip' => '192.0.2.1',
                    'assignedips' => ['192.0.2.1', '192.0.2.2'],
                    'domainNames_arr' => [],
                    'billingcycle' => 'monthly',
                    'notes' => "Desk's service",
                ]],
            ],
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

    private function bindRequest(string $name): void
    {
        $request = Request::create('/'.$name.'?sample=first%20%26%20second&domain_status[]=Active', 'POST', [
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
        $this->assertSame($expected, \Tests\Support\ThemeHtmlContract::describe($html), $key);
    }
}
