<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use App\Services\Theme\BladeRenderer;
use App\Services\Theme\QruserAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Symfony\Component\Process\Process;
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

    public function test_bundled_default_assets_are_served_from_qruser_in_both_renderers(): void
    {
        $public = $this->workspace.'/public';
        $source = $public.'/themes/clientarea/QRuser';
        $otherTheme = $public.'/themes/clientarea/other';
        File::ensureDirectoryExists($source);
        File::ensureDirectoryExists($otherTheme);
        $this->app->usePublicPath($public);

        $template = <<<'TPL'
            <script src="themes/clientarea/default/assets/js/public.js?v=1"></script>
            <link rel="stylesheet" href="/themes/clientarea/default/assets/libs/bootstrap-select/css/bootstrap-select.min.css">
            <div style="background:url('/themes/clientarea/default/assets/images/money.png')"></div>
            <p>/themes/clientarea/default/assets/js/public.js</p>
            <script src="/themes/clientarea/default/assets/js/other.js"></script>
            TPL;
        File::put($source.'/page.tpl', $template);
        File::put($otherTheme.'/page.tpl', $template);
        $this->convert($source);
        File::copyDirectory($this->workspace.'/views/themes/clientarea/QRuser', $this->workspace.'/views/themes/clientarea/other');

        $expected = <<<'HTML'
            <script src="/themes/clientarea/QRuser/assets/legacy-default/js/public.js?v=1"></script>
            <link rel="stylesheet" href="/themes/clientarea/QRuser/assets/legacy-default/libs/bootstrap-select/css/bootstrap-select.min.css">
            <div style="background:url('/themes/clientarea/QRuser/assets/legacy-default/images/money.png')"></div>
            <p>/themes/clientarea/default/assets/js/public.js</p>
            <script src="/themes/clientarea/default/assets/js/other.js"></script>
            HTML;
        $renderer = $this->app->make(BladeRenderer::class);
        $options = ['autoinclude' => false];

        $this->assertSame($expected, \Tests\Support\LegacyTheme::render($source.'/page.tpl', [], $options));
        $this->assertSame($expected, $renderer->renderBlade('themes.clientarea.QRuser.page', [], config: $options));
        $this->assertSame($template, \Tests\Support\LegacyTheme::render($otherTheme.'/page.tpl', [], $options));
        $this->assertSame($template, $renderer->renderBlade('themes.clientarea.other.page', [], 'other', $options));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_converter_preserves_escaped_values_raw_html_lists_conditions_includes_and_assets(): void
    {
        $source = $this->workspace.'/source';
        File::ensureDirectoryExists($source.'/includes');
        File::put($source.'/header.tpl', '<html><head>{include file="includes/head"}</head><body>');
        File::put($source.'/includes/head.tpl', '<link rel="stylesheet" href="/themes/clientarea/QRuser/assets/a.css">');
        File::put($source.'/footer.tpl', '</body></html>');
        File::put($source.'/includes/row.tpl', '<li>[name]: {$entry.label}</li>');
        File::put($source.'/page.tpl', <<<'TPL'
            {if condition="$a == 1"}<p>{$Think.get.sample}</p>{else/}<strong>Disabled</strong>{/if}
            <input value="{$Think.post.message}"><div>{$markup|raw}</div>
            <ul>{volist name="$list" id="entry"}{include file="includes/row" name="$entry.name"}{/volist}</ul>
            <script src="../themes/clientarea/QRuser/assets/a.js"></script>
            TPL);

        $this->convert($source);
        $data = [
            'a' => 1,
            'markup' => '<em>Allowed markup</em>',
            'list' => [
                ['name' => 'Desk & shelf', 'label' => 'Large < standard'],
                ['name' => 'Chair', 'label' => '"Blue"'],
            ],
        ];

        $full = $this->compareTemplate($source, 'page', $data, autoinclude: true);
        $this->assertStringContainsString('<meta name="csrf-token" content="parity-fixture-token">', $full);
        $this->assertStringContainsString('href="/themes/clientarea/QRuser/assets/a.css"', $full);
        $this->assertStringContainsString('src="../themes/clientarea/QRuser/assets/a.js"', $full);
        $this->assertStringContainsString('<li>Desk &amp; shelf: Large &lt; standard</li>', $full);
        $this->assertStringContainsString('<p>first &amp; second</p>', $full);
        $this->assertStringContainsString('<em>Allowed markup</em>', $full);

        $data['a'] = 0;
        $data['list'] = [];
        $fragment = $this->compareTemplate($source, 'page', $data, autoinclude: false);
        $this->assertStringContainsString('<strong>Disabled</strong>', $fragment);
        $this->assertStringContainsString('<ul></ul>', $fragment);
        $this->assertStringNotContainsString('<html>', $fragment);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_qruser_pilot_and_account_pages_match_the_installed_theme(): void
    {
        $source = $this->qruserSource();
        $data = $this->qruserData();
        $data['Setting']['allow_user_language'] = 1;
        $this->compareTemplate($source, 'header', $data, autoinclude: false);
        $this->compareTemplate($source, 'clientarea', $data, autoinclude: true);

        $data['CustomDepot'] = ['OpenNight' => '1', 'QJNight' => '1', 'ClientareaGG' => 'Confirm & continue'];
        $this->compareTemplate($source, 'clientarea', $data, autoinclude: true);

        $data['Userinfo'] = [];
        foreach (['login', 'register'] as $page) {
            $data['TplName'] = $page;
            $this->compareTemplate($source, $page, $data, autoinclude: true);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_all_installed_qruser_templates_keep_the_rendered_bytes(): void
    {
        $source = $this->qruserSource();
        $this->seedTemplateLookups();
        $templates = array_filter(File::allFiles($source), static fn ($file) => $file->getExtension() === 'tpl');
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

        // Generated lookup templates resolve Db before the legacy fixture introduces its alias.
        $renderer = $this->app->make(BladeRenderer::class);
        foreach (['includes.side' => 'Cloud Instances', 'supporttickets.supporttickets-one' => 'Getting started'] as $partial => $text) {
            $this->assertStringContainsString($text, $renderer->renderBlade('themes.clientarea.QRuser.'.$partial, $data));
        }
        if (!class_exists('Db', false)) {
            class_alias(\think\Db::class, 'Db');
        }

        foreach ($templates as $template) {
            $name = substr($template->getRelativePathname(), 0, -4);
            $page = array_replace($data, ['TplName' => $name, 'RouteName' => $name]);
            if (in_array($name, ['bind', 'login', 'loginaccesstoken', 'pwreset', 'register'], true)) {
                $page['Userinfo'] = [];
            }

            $this->bindRequest($name);
            $autoinclude = !str_contains($name, '/') && !in_array($name, ['header', 'footer'], true);
            $this->compareTemplate($source, $name, $page, $autoinclude);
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

    private function qruserSource(): string
    {
        $externalSource = getenv('ZJMF_QRUSER_TEMPLATE_DIR');
        $source = $externalSource ?: base_path('tests/Fixtures/legacy-themes/clientarea/QRuser');
        $this->assertFileExists($source.'/header.tpl');
        define('VIEW_TEMPLATE_DEFAULT', 'QRuser');

        return $source;
    }

    private function layoutTemplates(): array
    {
        return [
            'header.tpl', 'footer.tpl',
            'includes/head.tpl', 'includes/menu.tpl', 'includes/pageheader.tpl', 'includes/breadcrumb.tpl',
        ];
    }

    private function convert(string $source, array $files = []): void
    {
        $views = $this->workspace.'/views';
        $process = new Process([PHP_BINARY, base_path('scripts/tpl-to-blade.php'), $source, $views.'/themes/clientarea/QRuser', ...$files]);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        $this->app['view']->getFinder()->prependLocation($views);
    }

    private function compareTemplate(string $source, string $page, array $data, bool $autoinclude): string
    {
        $renderer = $this->app->make(BladeRenderer::class);
        $options = ['autoinclude' => $autoinclude, 'view_path' => $source];
        $legacyReadsOptionalQuery = $page === 'includes/side' || !empty($data['Setting']['allow_user_language']);
        if ($legacyReadsOptionalQuery) {
            // The legacy language links pass an absent query string to preg_replace on PHP 8.4.
            $previous = set_error_handler(static function ($severity, $message, $file, $line) use (&$previous): bool {
                if ($severity === E_DEPRECATED && $message === 'preg_replace(): Passing null to parameter #3 ($subject) of type array|string is deprecated') {
                    return true;
                }

                return $previous !== null && $previous($severity, $message, $file, $line);
            });
        }

        try {
            $baseline = \Tests\Support\LegacyTheme::render($source.'/'.$page.'.tpl', $data, $options);
        } finally {
            if ($legacyReadsOptionalQuery) {
                restore_error_handler();
            }
        }

        $candidate = $renderer->renderBlade('themes.clientarea.QRuser.'.str_replace('/', '.', $page), $data, 'QRuser', $options);
        // An externally supplied QRuser tree may live outside Laravel's public path.
        $this->assertHtmlOutputEqual(QruserAssets::relocateDefaultUrls($baseline), $candidate, $page);

        return $candidate;
    }

    private function assertHtmlOutputEqual(string $expected, string $actual, string $page): void
    {
        $normalizeTokens = static fn (string $html): string => preg_replace(
            [
                '~(<meta name="csrf-token" content=")[^"]+(">)~',
                '~(<input\b[^>]*\bname="_token"[^>]*\bvalue=")[^"]+(")~',
            ],
            '${1}{{csrf-token}}${2}',
            $html,
        );

        $expected = \Tests\Support\ThemeHtmlContract::normalize($normalizeTokens($expected));
        $actual = \Tests\Support\ThemeHtmlContract::normalize($normalizeTokens($actual));
        if ($expected !== $actual) {
            file_put_contents('/tmp/native-blade-expected.html', $expected);
            file_put_contents('/tmp/native-blade-actual.html', $actual);
        }
        $this->assertSame($expected, $actual, $page.' HTML differs');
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
}
