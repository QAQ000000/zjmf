<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DcimController as AdminDcimController;
use App\Http\Controllers\Admin\UpperReachesController;
use App\Http\Controllers\Home\DcimController as HomeDcimController;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\VncTicket;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class VncPageCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Existing auth middleware also mirrors trusted attributes as properties.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedTinyInteger('user_status')->default(1);
        });
        DB::table('user')->insert(['id' => 1]);
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'cancellation_time', 'value' => '1'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_vnc_cookie'],
        ]);

        // Keep the real routes, middleware, page actions and template renderer.
        // Omit constructors that perform unrelated DCIM/API and admin bookkeeping.
        foreach ([HomeDcimController::class, AdminDcimController::class, UpperReachesController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))
                ->setValue($controller, new ThinkRequest());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    public static function pages(): array
    {
        return [
            'client console' => ['/dcim/novnc', false],
            'admin console' => ['/admin/dcim/novnc', true],
            'upstream resource console' => ['/admin/upper/dcim_client/vnc', true],
        ];
    }

    #[DataProvider('pages')]
    public function test_console_routes_render_and_pass_parameters_to_the_real_page_script(string $path, bool $admin): void
    {
        $url = 'wss://console.example.invalid/websockify?token=synthetic';
        $password = 'Synthetic-VNC-password';
        $html = $this->page($path, $admin, $url, $password);

        $this->assertStringContainsString('id="screen"', $html);
        $this->assertStringContainsString('Send CtrlAltDel', $html);
        $this->assertStringContainsString('vendor/noVNC/core/rfb.js', str_replace('\\/', '/', $html));
        $this->assertDoesNotMatchRegularExpression('/\{\$[A-Za-z_]/', $html);
        $this->assertStringNotContainsString('auth-full-bg', $html);
        $this->assertSame(['url' => $url, 'password' => $password], $this->consoleArguments($html));
    }

    #[DataProvider('pages')]
    public function test_console_scripts_preserve_quotes_backslashes_and_script_delimiters(string $path, bool $admin): void
    {
        $url = 'wss://console.example.invalid/websockify?token=synthetic\'"\\</script><script>unwanted()</script>&x=1';
        $password = 'Synthetic\'"\\</script><script>unwanted()</script>';
        $html = $this->page($path, $admin, $url, $password);

        $this->assertStringNotContainsString('<script>unwanted()', $html);
        $this->assertSame(['url' => $url, 'password' => $password], $this->consoleArguments($html));
    }

    public static function hostPasswordPages(): array
    {
        return [
            'client console' => ['/dcim/novnc', false],
            'admin console' => ['/admin/dcim/novnc', true],
        ];
    }

    #[DataProvider('hostPasswordPages')]
    public function test_password_is_requested_only_upon_paste_and_the_ticket_is_single_use(string $path, bool $admin): void
    {
        $url = 'wss://console.example.invalid/websockify';
        $hostPassword = 'Host\'"\\</script><script>unwanted()</script>&+';
        $html = $this->page($path, $admin, $url, 'Synthetic-VNC-password', [
            'password' => cmf_encrypt($hostPassword),
        ]);

        $this->assertConsoleButton($html, 'paste', true);
        $this->assertConsoleButton($html, 'pastePassword', true);
        $this->assertStringNotContainsString('<script>unwanted()', $html);
        $this->assertStringNotContainsString('unwanted', $html);
        $this->assertSame(1, preg_match('/let pasteTicket = .([a-f0-9]{64}).;/', $html, $m));
        $response = $this->post($path.'/paste', ['ticket' => $m[1]])->assertOk()->assertJsonPath('password', $hostPassword);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->post($path.'/paste', ['ticket' => $m[1]])->assertForbidden();
        $this->post($path.'/paste', ['ticket' => $response->json('ticket')])->assertOk()->assertJsonPath('password', $hostPassword);
        $result = $this->consoleScriptResult($html, [
            'click' => '#pastePassword', 'reply' => $response->json(),
            'href' => 'http://synthetic.example.invalid'.$path.'?pass=Untrusted-query-password',
        ]);

        $this->assertSame(['url' => $url, 'password' => 'Synthetic-VNC-password'], $result['connection']);
        $this->assertTypedText($hostPassword, $result['keys']);
        $this->assertSame(1, $result['focusCount']);
        $this->assertSame(0, $result['promptCount']);
    }

    #[DataProvider('pages')]
    public function test_console_without_a_host_password_keeps_only_the_clipboard_button(string $path, bool $admin): void
    {
        $html = $this->page($path, $admin, 'wss://console.example.invalid/websockify', 'Synthetic-password');
        $this->assertConsoleButton($html, 'paste', true);
        $this->assertConsoleButton($html, 'pastePassword', false);
    }

    public function test_clipboard_button_sends_text_and_ignores_cancelled_or_empty_prompts(): void
    {
        $html = $this->page('/dcim/novnc', false, 'wss://console.example.invalid/websockify', 'Synthetic-password');
        $this->assertConsoleButton($html, 'paste', true);

        foreach (['Synthetic text !+"\\', null, ''] as $prompt) {
            $result = $this->consoleScriptResult($html, ['click' => '#paste', 'prompt' => $prompt]);

            $this->assertSame(1, $result['promptCount']);
            $this->assertTypedText($prompt ?? '', $result['keys']);
            if ($prompt === null || $prompt === '') {
                $this->assertSame([], $result['keys']);
            }
        }
    }

    #[DataProvider('pages')]
    public function test_socket_special_characters_survive_ticket_exchange(string $path, bool $admin): void
    {
        $url = 'wss://console.example.invalid/websockify?token=~';
        $this->assertStringContainsString('+', base64_encode($url));
        $html = $this->page($path, $admin, $url, 'Synthetic-password');

        $this->assertSame(['url' => $url, 'password' => 'Synthetic-password'], $this->consoleArguments($html));
    }

    public function test_console_remains_standalone_when_a_client_theme_layout_has_been_enabled(): void
    {
        define('VIEW_TEMPLATE_WEBSITE', true);
        define('VIEW_TEMPLATE_DIRECTORY', 'clientarea');
        $html = $this->page('/dcim/novnc', false, 'wss://console.example.invalid/websockify', 'Synthetic-password');

        $this->assertSame(1, substr_count(strtolower($html), '<!doctype html>'));
        $this->assertStringNotContainsString('auth-full-bg', $html);
        $this->assertStringNotContainsString('topnav', $html);
        $this->assertStringContainsString('id="screen"', $html);
    }

    public function test_client_console_initializer_accepts_device_verification_settings_without_a_page_action(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('phonenumber');
            $table->string('email');
            $table->integer('second_verify')->default(0);
        });
        DB::table('clients')->insert([
            'id' => 7, 'phonenumber' => '15500000007', 'email' => 'synthetic@example.invalid',
        ]);
        Schema::create('host', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('serverid');
            $table->integer('dcimid')->default(80);
            $table->string('domainstatus')->default('Active');
        });
        DB::table('host')->insert(['id' => 71, 'uid' => 7, 'productid' => 1, 'serverid' => 3]);
        Schema::create('products', fn (Blueprint $table) => $table->integer('id')->primary());
        DB::table('products')->insert(['id' => 1]);
        Schema::create('dcim_servers', function (Blueprint $table): void {
            $table->integer('serverid');
            $table->string('is_certifi');
        });
        // Device actions can require verification; the standalone page has no setting.
        DB::table('dcim_servers')->insert(['serverid' => 3, 'is_certifi' => '{"on":1,"novnc":1}']);

        $url = 'wss://console.example.invalid/websockify';
        $request = \Illuminate\Http\Request::create('/dcim/novnc', 'GET', [
            'id' => 71,
        ]);
        $route = $this->app['router']->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        // Mirror the trusted properties/attributes normally supplied by auth middleware.
        $request->uid = 7;
        $request->is_api = 0;
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
        $this->app->instance('request', $request);
        $this->assertSame('novncPage', $request->action());

        // Unlike the other page tests, exercise the real constructor and initializer.
        // Match production's conversion of PHP warnings into request failures.
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        }, E_WARNING | E_NOTICE);
        try {
            $ticket = VncTicket::issue(HostUpstreamBinding::forHost(71), false, $url, 'Synthetic-password');
            parse_str(parse_url($ticket, PHP_URL_QUERY), $query);
            $request->query->add($query);
            $html = (new HomeDcimController())->novncPage()->getContent();
        } finally {
            restore_error_handler();
        }

        $this->assertStringContainsString('id="screen"', $html);
        $this->assertSame([
            'url' => $url, 'password' => 'Synthetic-password',
        ], $this->consoleArguments($html));
    }

    public function test_admin_console_routes_still_require_a_trusted_admin_session(): void
    {
        foreach (['/admin/dcim/novnc', '/admin/upper/dcim_client/vnc'] as $path) {
            $this->getJson($path.'?'.http_build_query([
                'ADMIN_ID' => 1, 'admin_id' => 1, 'uid' => 1,
                'url' => base64_encode('wss://console.example.invalid/websockify'),
                'password' => 'Synthetic-password',
            ]))->assertOk()->assertJson(['status' => 405, 'msg' => '您还没有登录']);
        }
    }

    public function test_rendered_console_assets_and_their_module_dependencies_are_packaged(): void
    {
        $html = $this->page('/dcim/novnc', false, 'wss://console.example.invalid/websockify', 'Synthetic-password');
        preg_match_all('~\b(?:src|href)=["\']([^"\']+)["\']~', $html, $htmlAssets);
        preg_match_all('~\bimport\s+(?:[^;"\']+?\s+from\s+)?["\']([^"\']+)["\']~', $html, $moduleAssets);
        $decodeJs = static fn (string $literal): string => json_decode('"'.$literal.'"', true, flags: JSON_THROW_ON_ERROR);
        $assets = array_merge($htmlAssets[1], array_map($decodeJs, $moduleAssets[1]));
        $this->assertNotEmpty($assets);

        // The old-browser fallback constructs its URL from a directory literal.
        $this->assertSame(1, preg_match('~loader\.src\s*=\s*["\']([^"\']+)["\']~', $html, $loader));
        $assets[] = $decodeJs($loader[1]).'browser-es-module-loader.js';
        $assets[] = $decodeJs($loader[1]).'babel-worker.js';
        $visited = [];
        foreach (array_unique($assets) as $asset) {
            $path = parse_url($asset, PHP_URL_PATH);
            if (is_string($path) && str_starts_with($path, '/vendor/noVNC/')) {
                $this->assertAssetDependencies(public_path(ltrim($path, '/')), $visited);
            }
        }

        $this->assertArrayHasKey(realpath(public_path('vendor/noVNC/core/rfb.js')), $visited);
        foreach (['LICENSE.txt', 'vendor/pako/LICENSE'] as $license) {
            $this->assertFileExists(public_path('vendor/noVNC/'.$license));
        }
    }

    public function test_native_console_template_renders_under_the_sites_open_basedir_boundary(): void
    {
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ($severity === E_WARNING || $severity === E_NOTICE) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return false;
        });
        echo json_encode(view('home.dcim.novnc', [
            'url' => 'wss://console.example.invalid/websockify',
            'password' => 'Synthetic-password', 'msg' => '',
        ])->render(), JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINARY, '-d', 'open_basedir='.base_path().PATH_SEPARATOR.'/tmp', '-r', $script,
        ], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 15);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $html = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('id="screen"', $html);
        $this->assertSame([
            'url' => 'wss://console.example.invalid/websockify', 'password' => 'Synthetic-password',
        ], $this->consoleArguments($html));
    }

    private function assertAssetDependencies(string $file, array &$visited): void
    {
        $this->assertFileExists($file);
        $canonical = realpath($file);
        if (isset($visited[$canonical])) {
            return;
        }
        $visited[$canonical] = true;
        // The classic polyfill bundles contain example imports inside comments and
        // parser strings. Only the actual ES module trees have import dependencies.
        $moduleRoot = public_path('vendor/noVNC/');
        if (!str_starts_with($canonical, $moduleRoot.'core/')
            && !str_starts_with($canonical, $moduleRoot.'vendor/pako/')) {
            return;
        }
        preg_match_all('~^\s*import\s+(?:[^;"\']+?\s+from\s+)?["\']([^"\']+)["\']~m',
            file_get_contents($file), $imports);
        foreach ($imports[1] as $dependency) {
            // Browser ES modules resolve these paths relative to the importing file.
            $this->assertStringStartsWith('.', $dependency);
            $this->assertAssetDependencies(dirname($file).'/'.$dependency, $visited);
        }
    }

    private function page(string $path, bool $admin, string $url, string $password, array $parameters = []): string
    {
        $resource = str_contains($path, '/upper/');
        if ($admin) {
            $this->withSession(['ADMIN_ID' => 1]);
            request()->attributes->set('admin_id', 1);
        } else {
            Schema::create('clients', function ($table) {
                $table->integer('id');
                $table->integer('status');
            });
            DB::table('clients')->insert(['id' => 7, 'status' => 1]);
            $key = str_repeat('a', 32);
            config(['zjmf.jwt_key' => $key]);
            $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'fixture'], 'exp' => time() + 60], $key, 'HS256');
            Cache::put('client_user_login_token_'.$token, 7, 60);
            $this->withHeader('Authorization', 'Bearer '.$token);
            request()->attributes->set('uid', 7);
        }
        if ($resource) {
            Schema::create('upper_reaches_res', fn ($table) => $table->integer('id'));
            DB::table('upper_reaches_res')->insert(['id' => 71]);
            $host = ['id' => 71];
        } else {
            Schema::create('products', function ($table) {
                $table->integer('id');
                $table->string('type');
            });
            DB::table('products')->insert(['id' => 1, 'type' => 'dcim']);
            Schema::create('host', function ($table) {
                foreach (['id', 'uid', 'serverid', 'dcimid', 'productid'] as $field) {
                    $table->integer($field);
                }
                $table->string('domainstatus');
                $table->text('password')->default('');
            });
            DB::table('host')->insert(['id' => 71, 'uid' => 7, 'productid' => 1, 'serverid' => 3,
                'dcimid' => 9, 'domainstatus' => 'Active'] + $parameters);
            $host = HostUpstreamBinding::forHost(71);
        }
        $location = VncTicket::issue($host, $admin, $url, $password, $resource);
        $this->assertSame($path, parse_url($location, PHP_URL_PATH));
        return $this->get($location)->assertOk()->getContent();
    }

    public function test_untrusted_old_query_cannot_supply_connection_or_password(): void
    {
        $this->get('/dcim/novnc?password=synthetic&url=fixture&uid=7')->assertForbidden()->assertDontSee('synthetic');
    }

    public function test_connection_failure_keeps_window_open_and_allows_retry(): void
    {
        $html = $this->page('/dcim/novnc', false, 'wss://console.example.invalid/websockify', 'Synthetic');
        $this->assertStringNotContainsString('window.close', $html);
        $result = $this->consoleScriptResult($html, ['fail' => true]);
        $this->assertStringContainsString('认证失败', $result['status']);
        $this->assertSame(2, $result['attempts']);
    }

    private function consoleArguments(string $html): array
    {
        return $this->consoleScriptResult($html);
    }

    private function consoleScriptResult(string $html, array $options = []): array
    {
        $process = new Process([
            'node', base_path('tests/Fixtures/vnc_page_script.cjs'), json_encode($options, JSON_THROW_ON_ERROR),
        ]);
        $process->setInput($html)->mustRun();
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertConsoleButton(string $html, string $id, bool $visible): void
    {
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $buttons = (new \DOMXPath($document))->query('//*[@id="'.$id.'"]');
        $this->assertCount($visible ? 1 : 0, $buttons, 'Unexpected visibility for #'.$id);
    }

    private function assertTypedText(string $expected, array $keys): void
    {
        $pressed = [];
        $released = [];
        foreach ($keys as $key) {
            // Shift is a modifier; all other events must match the text exactly,
            // including the absence of an automatically appended Enter key.
            if ($key['keysym'] === 0xffe1) {
                continue;
            }
            if ($key['down']) {
                $pressed[] = $key['keysym'];
            } else {
                $released[] = $key['keysym'];
            }
        }
        $expectedKeysyms = array_map('ord', str_split($expected));
        $this->assertSame($expectedKeysyms, $pressed);
        $this->assertSame($expectedKeysyms, $released);
    }
}
