<?php

namespace Tests\Feature;

use App\Services\Theme\BladeRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClientSsrQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();

        $tables = [
            'configuration', 'clients', 'currencies', 'system_message', 'hook_plugin', 'plugin',
            'certifi_person', 'certifi_company', 'client_groups', 'developer', 'customfields',
            'customfieldsvalues', 'user', 'menu_active', 'menus', 'nav', 'friendly_links', 'cart_session',
            'affiliates', 'host', 'products', 'dcim_servers', 'orders', 'invoices', 'invoice_items', 'accounts',
            'ticket', 'ticket_department', 'ticket_status', 'news_type', 'news_menu', 'cancel_requests',
            'product_first_groups', 'product_groups', 'nav_group', 'pricing', 'product_upgrade_products',
            'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'host_config_options', 'promo_code', 'downloads', 'product_downloads',
            'cancel_reason', 'contract', 'contract_pdf', 'user_product_bates', 'user_products', 'servers', 'server_groups',
            'activity_log', 'api_resource_log',
        ];
        $socket = getenv('ZJMF_SSR_QUERY_MYSQL_SOCKET');
        if ($socket) {
            $database = 'zjmf_ssr_query_'.bin2hex(random_bytes(8));
            $mysql = new PDO('mysql:unix_socket='.$socket, 'root', '');
            $mysql->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $this->beforeApplicationDestroyed(fn () => $mysql->exec('DROP DATABASE `'.$database.'`'));
            config(['database.default' => 'mysql', 'database.connections.mysql' => [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                'username' => 'root', 'password' => '', 'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => false,
            ]]);
            DB::unprepared(file_get_contents(database_path('legacy/mysql-schema.sql')));
            foreach ($tables as $table) {
                DB::table($table)->delete();
            }
        } else {
            $this->createProductEditTables($tables);
            foreach ($tables as $table) {
                Schema::rename($table, 'shd_'.$table);
            }
            DB::connection()->setTablePrefix('shd_');
            Schema::create('options', static function (Blueprint $table): void {
                $table->id();
                $table->string('option_name');
                $table->text('option_value');
            });
        }
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

        foreach ([
            'cookie_clientarea_nmae' => 'ssr-query-budget', 'order_page_style' => 'area',
            'domain' => 'http://localhost', 'company_name' => 'SSR Query Cloud',
            'contract_open' => '1', 'second_verify_action_home' => '', 'second_verify_action_home_type' => '',
            'clients_profoptional' => '',
            'company_email' => '', 'company_profile' => '', 'main_address' => '', 'main_phone' => '',
            'company_qq' => '', 'beta_version' => 'fixture',
        ] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'suffix' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture Client', 'status' => 1, 'currency' => 1, 'credit' => 12, 'groupid' => 1]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Top group']);
        DB::table('product_groups')->insert(['id' => 2, 'gid' => 1, 'name' => 'Product group']);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Client Support', 'hidden' => 0]);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open']);
        DB::table('nav')->insert(['id' => 29, 'url' => 'service?groupid=29', 'name' => 'Fixture services']);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([[
            'id' => 29, 'relid' => implode(',', range(21, 40)), 'url' => 'service?groupid=29', 'order' => 1,
            'pid' => 0, 'name' => 'Fixture services', 'muti' => 0, 'lang' => '', 'templatePage' => 'service',
            'nav_type' => 2,
        ]])]);
        DB::table('customfields')->insert(['id' => 41, 'type' => 'depot', 'fieldname' => 'Depot']);
        DB::table('customfieldsvalues')->insert(['id' => 42, 'fieldid' => 41, 'value' => 'Depot value']);
        DB::table('system_message')->insert(['uid' => 7, 'type' => 1, 'read_time' => 0, 'delete_time' => 0]);
        DB::table('friendly_links')->insert(['is_open' => 1]);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 21, 'gid' => 1]);
        DB::table('product_config_options')->insert([
            'id' => 1, 'gid' => 1, 'option_name' => 'location|Location', 'option_type' => 1, 'is_rebate' => 1, 'hidden' => 0,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 1, 'config_id' => 1, 'option_name' => 'expensive|Expensive', 'sort_order' => 2, 'hidden' => 0],
            ['id' => 2, 'config_id' => 1, 'option_name' => 'default|Default', 'sort_order' => 1, 'hidden' => 0],
            ['id' => 3, 'config_id' => 1, 'option_name' => 'hidden|Hidden', 'sort_order' => 0, 'hidden' => 1],
        ]);
        DB::table('pricing')->insert([
            ['type' => 'configoptions', 'relid' => 1, 'currency' => 1, 'onetime' => 9, 'osetupfee' => 0],
            ['type' => 'configoptions', 'relid' => 2, 'currency' => 1, 'onetime' => 3, 'osetupfee' => 2],
            ['type' => 'configoptions', 'relid' => 3, 'currency' => 1, 'onetime' => 99, 'osetupfee' => 0],
        ]);
        DB::table('user_products')->insert(['id' => 1, 'gid' => 1, 'pid' => 21]);
        DB::table('user_product_bates')->insert([
            ['user' => 1, 'products' => 1, 'type' => 2, 'bates' => 4],
            ['user' => 2, 'products' => 1, 'type' => 2, 'bates' => 8],
        ]);

        $now = time();
        for ($index = 1; $index <= 20; $index++) {
            DB::table('products')->insert([
                'id' => 20 + $index, 'gid' => 2, 'name' => "Fixture product $index", 'api_type' => 'normal',
                'type' => 'other', 'password' => '{}', 'pay_type' => '{"pay_type":"onetime"}',
                'pay_method' => 'prepayment', 'order' => $index,
            ]);
            DB::table('pricing')->insert(['type' => 'product', 'relid' => 20 + $index, 'currency' => 1, 'onetime' => 20 + $index]);
            DB::table('orders')->insert(['id' => 30 + $index, 'uid' => 7, 'invoiceid' => 40 + $index, 'create_time' => $now]);
            DB::table('invoices')->insert([
                'id' => 40 + $index, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'product',
                'subtotal' => 20, 'total' => 20, 'create_time' => $now,
            ]);
            DB::table('invoice_items')->insert(['invoice_id' => 40 + $index, 'uid' => 7, 'type' => 'host', 'amount' => 20]);
            DB::table('host')->insert([
                'id' => 10 + $index, 'uid' => 7, 'productid' => 20 + $index, 'orderid' => 30 + $index,
                'domainstatus' => 'Active', 'billingcycle' => 'onetime', 'domain' => "fixture-host-$index.example.test",
                'create_time' => $now - 86400, 'regdate' => $now - 86400, 'nextduedate' => $now + 86400, 'remark' => '',
            ]);
            DB::table('ticket')->insert(['uid' => 7, 'dptid' => 1, 'status' => 1, 'title' => "Client ticket $index"]);
            DB::table('contract')->insert(['id' => $index, 'status' => 1, 'product_id' => (string) (20 + $index), 'force' => 1]);
        }
        DB::table('accounts')->insert([
            ['uid' => 7, 'create_time' => $now - 86400, 'amount_in' => 12, 'amount_out' => 4, 'invoice_id' => 41, 'delete_time' => 0],
            ['uid' => 7, 'create_time' => $now - 14 * 86400, 'amount_in' => 25, 'amount_out' => 0, 'invoice_id' => 41, 'delete_time' => 1],
            ['uid' => 8, 'create_time' => $now - 86400, 'amount_in' => 50, 'amount_out' => 0, 'invoice_id' => 0, 'delete_time' => 0],
        ]);
    }

    public function test_production_caches_preserve_frontend_routes_in_separate_processes(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-cached-frontend-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($directory.'/storage/framework/views');
        File::ensureDirectoryExists($directory.'/storage/framework/sessions');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));

        DB::table('configuration')->insert(['setting' => 'allow_login_email', 'value' => '1']);
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if ($connection->getDriverName() === 'sqlite') {
            $database = $directory.'/fixture.sqlite';
            $pdo = $connection->getPdo();
            $pdo->exec('VACUUM INTO '.$pdo->quote($database));
        }
        $env = [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://localhost',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $directory.'/config.php',
            'APP_ROUTES_CACHE' => $directory.'/routes.php',
            'APP_EVENTS_CACHE' => $directory.'/events.php',
            'APP_SERVICES_CACHE' => $directory.'/services.php',
            'APP_PACKAGES_CACHE' => $directory.'/packages.php',
            'LARAVEL_STORAGE_PATH' => $directory.'/storage',
            'VIEW_COMPILED_PATH' => $directory.'/storage/framework/views',
            'DB_CONNECTION' => $connection->getDriverName(),
            'DB_DATABASE' => $database,
            'DB_PREFIX' => $connection->getTablePrefix(),
            'DB_URL' => $connection->getDriverName() === 'sqlite' ? 'sqlite://localhost?prefix=shd_' : '',
            'DB_HOST' => $connection->getConfig('host') ?? '',
            'DB_PORT' => $connection->getConfig('port') ?? '',
            'DB_SOCKET' => $connection->getConfig('unix_socket') ?? '',
            'DB_USERNAME' => $connection->getConfig('username') ?? '',
            'DB_PASSWORD' => $connection->getConfig('password') ?? '',
            'CACHE_STORE' => 'file',
            'SESSION_DRIVER' => 'file',
            'ZJMF_TRUSTED_PROXIES' => '127.0.0.1,::1/128,invalid',
        ];
        $run = static fn (array $command): string => (new Process([PHP_BINARY, ...$command], base_path(), $env))
            ->mustRun()->getOutput();

        $listing = static function (string $json): array {
            $routes = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach ($routes as &$route) {
                if (str_starts_with($route['name'] ?? '', 'generated::')) {
                    $route['name'] = null;
                }
                // Serialized closure routes lose their source-location metadata.
                if (in_array($route['uri'], ['v1/{path?}', 'addons/{path?}', 'plugin/{path?}', 'cart/market_app'], true)) {
                    $route['path'] = null;
                }
            }
            return $routes;
        };
        $list = ['artisan', 'route:list', '--except-vendor', '--json'];
        $before = $listing($run($list));
        foreach (['config:cache', 'route:cache', 'event:cache', 'view:cache'] as $command) {
            $run(['artisan', $command]);
        }
        $this->assertCount(1532, $before);
        $this->assertCount(1, array_filter($before, static fn (array $route): bool =>
            $route['uri'] === 'admin/batch_edit_product' && $route['method'] === 'POST'));
        $this->assertSame($before, $listing($run($list)));

        $probe = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $request = Illuminate\Http\Request::create($argv[1]);
            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            ob_start();
            try {
                $response = $kernel->handle($request);
            } finally {
                $output = ob_get_clean();
            }
            echo json_encode([
                'configCached' => $app->configurationIsCached(),
                'routesCached' => $app->routesAreCached(),
                'eventsCached' => $app->eventsAreCached(),
                'proxies' => config('trustedproxy.proxies'),
                'action' => $app['request']->route()?->getActionName(),
                'status' => $response->getStatusCode(),
                'location' => $response->headers->get('Location'),
                'body' => $output.$response->getContent(),
            ], JSON_THROW_ON_ERROR);
            PHP;
        foreach (['/', '/login', '/cart'] as $path) {
            $result = json_decode($run(['-r', $probe, $path]), true, flags: JSON_THROW_ON_ERROR);
            $this->assertTrue($result['configCached']);
            $this->assertTrue($result['routesCached']);
            $this->assertTrue($result['eventsCached']);
            $this->assertSame(['127.0.0.1', '::1/128'], $result['proxies']);
            if ($path === '/') {
                $this->assertSame(\App\Http\Controllers\Home\ViewController::class.'@index', $result['action']);
                $this->assertSame(302, $result['status']);
                $this->assertSame('http://localhost/clientarea', $result['location']);
            } else {
                $this->assertSame(200, $result['status'], $path);
                $this->assertSame(1, substr_count($result['body'], '<meta name="csrf-token"'), $path);
                $this->assertStringContainsString($path === '/login' ? 'type="password"' : 'Fixture product 1', $result['body']);
            }
        }
    }

    public static function pages(): iterable
    {
        yield 'dashboard' => ['/clientarea?limit=20&orderby=nextduedate', 'ClientArea'];
        yield 'services' => ['/service?groupid=29&orderby=nextduedate', 'Service'];
        yield 'service detail' => ['/servicedetail?id=11', 'Detail'];
        yield 'billing' => ['/billing?'.http_build_query(['ids' => range(41, 60)]), 'Billing'];
        yield 'tickets' => ['/supporttickets', 'SupportTickets'];
        yield 'cart' => ['/cart?alias=', 'Cart'];
    }

    public function test_qrccart_route_renders_the_blade_catalog_with_the_legacy_layout(): void
    {
        $compiled = sys_get_temp_dir().'/zjmf-cart-views-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($compiled);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($compiled));
        config(['view.compiled' => $compiled]);
        $bladePath = app('blade.compiler')->getCompiledPath(resource_path('views/themes/cart/qrccart/product.blade.php'));
        $this->assertFileDoesNotExist($bladePath);

        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $response = $this->get('/cart?alias=&carttheme=qrccart', ['Authorization' => 'Bearer '.$jwt])->assertOk();
        $response->assertSee('Fixture product 1');
        $response->assertSee('../themes/cart/qrccart/assets/css/topbar.css', false);
        $this->assertFileExists($bladePath);
        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, '<meta name="csrf-token"'));
        $response->assertDontSee('console.info("[ZJMF] 页面性能"', false);
        $dom = new \DOMDocument();
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertGreaterThan(0, $xpath->query('//a[contains(@href, "action=configureproduct")]')->length);
        $this->assertCount(1, $xpath->query('//script[@src="/browser-csrf.js"]'));
        $this->assertCount(1, $xpath->query('//link[contains(@href, "topbar.css")]'));
    }

    public function test_example_child_theme_uses_its_dashboard_and_inherits_qruser_pages(): void
    {
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => 'child-theme-example']);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $headers = ['Authorization' => 'Bearer '.$jwt];

        $this->get('/clientarea?limit=20&orderby=nextduedate', $headers)->assertOk()
            ->assertSee('/themes/clientarea/QRuser/assets/css/bootstrap.min.css', false)
            ->assertSee('/themes/clientarea/child-theme-example/custom.css', false)
            ->assertSee('id="balanceCharts"', false)
            ->assertSee('/themes/clientarea/QRuser/assets/legacy-default/libs/echarts/echarts.min.js', false)
            ->assertDontSee('/themes/clientarea/default/', false);

        $lang = \Tests\Support\RenderedViewData::first()['Lang'];
        $this->assertStringContainsString('child-theme-example', $lang['demo']);
        $this->assertSame('没有查询到符合条件的记录', $lang['nothing_contentts']);

        $this->get('/security', $headers)->assertOk()
            ->assertSee('/themes/clientarea/QRuser/assets/css/bootstrap.min.css', false)
            ->assertSee('Fixture Client');
        $this->assertSame('QRuser', \Tests\Support\RenderedViewData::first()['Setting']['templates']);
    }

    public static function themeOverrideSources(): iterable
    {
        yield 'query theme' => [true];
        yield 'cookie theme' => [false];
    }

    #[DataProvider('themeOverrideSources')]
    public function test_custom_theme_override_keeps_full_profile_when_configured_default_is_qruser(bool $query): void
    {
        $views = sys_get_temp_dir().'/zjmf-profile-theme-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($views));
        $root = $views.'/themes/clientarea/profile-theme';
        File::ensureDirectoryExists($root.'/layouts');
        File::put($root.'/layouts/app.blade.php', "<main>@yield('content')</main>");
        File::put($root.'/supporttickets.blade.php', <<<'BLADE'
            @extends($themeLayout)@section('content'){{ $Userinfo['customs'][0]['value'] }}|{{ $Userinfo['gateways'][0]['title'] }}|{{ $Userinfo['client_group']['group_name'] }}|{{ $Userinfo['user']['api_password'] }}@endsection
            BLADE);
        $this->app['view']->getFinder()->prependLocation($views);
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => 'QRuser']);
        DB::table('clients')->where('id', 7)->update(['api_password' => aesPasswordEncode('theme-owner-api-key')]);
        DB::table('client_groups')->insert(['id' => 1, 'group_name' => 'Theme group']);
        DB::table('plugin')->insert(['name' => 'theme-gateway', 'title' => 'Theme gateway', 'module' => 'gateways', 'status' => 1]);
        DB::table('customfields')->insert(['id' => 50, 'type' => 'client', 'fieldname' => 'Theme field', 'adminonly' => 0]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 50, 'relid' => 7, 'value' => 'Theme value']);
        $cookies = $_COOKIE;
        try {
            unset($_COOKIE['clientarea_theme']);
            if (!$query) {
                $_COOKIE['clientarea_theme'] = 'profile-theme';
            }
            $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
            $this->get('/supporttickets'.($query ? '?theme=profile-theme' : ''), ['Authorization' => 'Bearer '.$jwt])
                ->assertOk()->assertContent('<main>Theme value|Theme gateway|Theme group|theme-owner-api-key</main>');
            $this->assertSame('profile-theme', \Tests\Support\RenderedViewData::first()['Setting']['templates']);
        } finally {
            $_COOKIE = $cookies;
        }
    }

    #[DataProvider('independentThemeRoutes')]
    public function test_independent_blade_only_themes_render_through_real_routes(string $area, string $url, string $page): void
    {
        $views = sys_get_temp_dir().'/zjmf-independent-views-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($views));
        $root = $views.'/themes/'.$area.'/independent';
        File::ensureDirectoryExists($root.'/layouts');
        File::put($root.'/layouts/app.blade.php', "<main>@yield('content')</main>");
        File::put($root.'/'.$page.'.blade.php', "@extends(\$themeLayout)@section('content')Independent {{ \$Userinfo['user']['username'] }}@endsection");
        $this->app['view']->getFinder()->prependLocation($views);
        DB::table('configuration')->updateOrInsert(['setting' => $area === 'cart' ? 'order_page_style' : 'clientarea_default_themes'], ['value' => 'independent']);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $response = $this->get($url, ['Authorization' => 'Bearer '.$jwt])->assertOk();
        $this->assertSame('<main>Independent Fixture Client</main>', $response->getContent());
        $this->assertSame('independent', \Tests\Support\RenderedViewData::first()['Setting']['templates']);
    }

    public function test_cart_theme_languages_follow_its_own_parent_chain(): void
    {
        $workspace = sys_get_temp_dir().'/zjmf-cart-language-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($workspace));
        $views = $workspace.'/views';
        File::ensureDirectoryExists($views.'/themes/cart/independent/layouts');
        File::put($views.'/themes/cart/independent/layouts/app.blade.php', "<main>@yield('content')</main>");
        File::put($views.'/themes/cart/independent/product.blade.php', "@extends(\$themeLayout)@section('content'){{ \$Lang['theme_marker'] }}|{{ \$Lang['parent_marker'] }}@endsection");
        foreach (['parent', 'independent'] as $theme) {
            $root = $workspace.'/public/themes/cart/'.$theme;
            File::ensureDirectoryExists($root.'/language');
            File::put($root.'/theme.config', $theme === 'independent' ? 'config-parent-theme:"parent"' : 'name:"Parent"');
            $dictionary = ['display_name' => 'Chinese', 'display_flag' => 'CN', 'theme_marker' => $theme];
            if ($theme === 'parent') {
                $dictionary['parent_marker'] = 'inherited';
            }
            $source = "<?php\n";
            foreach ($dictionary as $key => $value) {
                $source .= "\$_LANG[".var_export($key, true)."] = ".var_export($value, true).";\n";
            }
            File::put($root.'/language/chinese.php', $source);
        }
        $this->app['view']->getFinder()->prependLocation($views);
        $this->app->usePublicPath($workspace.'/public');
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $this->get('/cart?carttheme=independent', ['Authorization' => 'Bearer '.$jwt])->assertOk()
            ->assertContent('<main>independent|inherited</main>');
    }

    public static function independentThemeRoutes(): iterable
    {
        yield 'clientarea' => ['clientarea', '/clientarea?orderby=nextduedate', 'clientarea'];
        yield 'cart' => ['cart', '/cart?carttheme=independent', 'product'];
    }

    public function test_guest_login_renders_the_shipped_qruser_theme_from_the_default_setting(): void
    {
        DB::table('configuration')->insert([
            ['setting' => 'clientarea_default_themes', 'value' => 'default'],
            ['setting' => 'clients_profoptional', 'value' => ''],
            ['setting' => 'allow_login_email', 'value' => '1'],
        ]);

        $this->get('/login')->assertOk()
            ->assertSee('id="emailPwdInp"', false)
            ->assertSee('<meta name="csrf-token"', false)
            ->assertSee('/themes/clientarea/QRuser/assets/js/public.js', false)
            ->assertDontSee('/themes/clientarea/default/', false);
    }

    public function test_cart_keeps_child_shell_css_and_parent_scripts_without_tpl(): void
    {
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => 'child-theme-example']);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $this->get('/cart', ['Authorization' => 'Bearer '.$jwt])->assertOk()
            ->assertSee('/themes/clientarea/child-theme-example/custom.css', false)
            ->assertSee('/themes/clientarea/QRuser/assets/libs/jquery/jquery.min.js', false)
            ->assertSee('/themes/cart/qrccart/assets/css/topbar.css', false);
    }

    public function test_clientarea_page_with_web_header_metadata_keeps_its_native_body(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $this->get('/security?site=web', ['Authorization' => 'Bearer '.$jwt])->assertOk()
            ->assertSee('Fixture Client')
            ->assertSee('<meta name="csrf-token"', false)
            ->assertSee('/themes/clientarea/QRuser/assets/css/bootstrap.min.css', false);
        $this->assertSame('web', \Tests\Support\RenderedViewData::first()['Setting']['current_header']);
    }

    public static function missingThemes(): iterable
    {
        yield 'stored default with debugging off' => ['default', 'default', false];
        yield 'stored empty with debugging on' => ['', '', true];
        yield 'removed cart theme with debugging off' => ['area', 'default', false];
        yield 'product configuration from a legacy cart link' => ['default', 'default', false, 'configureproduct'];
        yield 'configured child theme inherits the QRuser layout' => ['area', 'child-theme-example', false];
    }

    #[DataProvider('missingThemes')]
    public function test_qrccart_inherits_scripts_from_the_installed_clientarea_theme_without_default(
        string $cartTheme, string $clientTheme, bool $debug, string $page = 'product',
    ): void
    {
        $public = sys_get_temp_dir().'/zjmf-cart-theme-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($public));
        File::ensureDirectoryExists($public.'/themes/cart/qrccart');
        if ($clientTheme === 'child-theme-example') {
            $child = 'themes/clientarea/'.$clientTheme;
            File::ensureDirectoryExists($public.'/'.$child);
            File::copy(public_path($child.'/theme.config'), $public.'/'.$child.'/theme.config');
        }
        // Test a Blade-only installed shell with no production TPL sources.
        $views = $public.'/views';
        File::ensureDirectoryExists($views.'/themes/clientarea/QRuser/includes');
        File::put($views.'/themes/clientarea/QRuser/header.blade.php', '<html><head>@include(\'theme::includes.csrf\')@include(\'theme::includes.head\')</head><body>');
        File::put($views.'/themes/clientarea/QRuser/includes/head.blade.php', '<script src="/themes/clientarea/QRuser/assets/libs/jquery/jquery.min.js"></script>@include(\'theme::includes.scripts\')');
        File::put($views.'/themes/clientarea/QRuser/includes/scripts.blade.php', '<script src="/themes/clientarea/QRuser/assets/legacy-default/js/public.js"></script>');
        File::put($views.'/themes/clientarea/QRuser/footer.blade.php', '<script src="/themes/clientarea/QRuser/assets/js/app.js"></script></body></html>');
        $this->app['view']->getFinder()->prependLocation($views);
        $this->app->usePublicPath($public);
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => $clientTheme]);
        DB::table('configuration')->where('setting', 'order_page_style')->update(['value' => $cartTheme]);
        if ($debug) {
            config(['app.debug' => true]);
        }

        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $url = $page === 'configureproduct' ? '/cart?pid=21&carttheme=default' : '/cart?alias=';
        $response = $this->get($url, ['Authorization' => 'Bearer '.$jwt])->assertOk();

        $response->assertSeeInOrder([
            '<meta name="csrf-token"',
            '/themes/clientarea/QRuser/assets/libs/jquery/jquery.min.js',
            '/themes/clientarea/QRuser/assets/legacy-default/js/public.js',
            'Fixture product 1',
            '/themes/clientarea/QRuser/assets/js/app.js',
        ], false);
        $this->assertSame('qrccart', \Tests\Support\RenderedViewData::first()['Setting']['templates']);
        if ($page === 'configureproduct') {
            $response->assertSee('name="pid" value="21"', false);
        }
        $html = $response->getContent();
        $metricPattern = '~<script>console\.info\("\[ZJMF\] 页面性能", \{[^<]+\}\);</script>~';
        $html = preg_replace($metricPattern, '', $html, -1, $metrics);
        $this->assertSame($debug ? 1 : 0, $metrics);
        $this->assertSame(1, substr_count($html, '<meta name="csrf-token"'));
        $this->assertStringStartsWith('<html><head>', $html);
        $this->assertStringEndsWith('</body></html>', trim($html));
        $this->assertSame([], File::allFiles($public.'/themes/cart/qrccart'));
    }

    #[DataProvider('pages')]
    public function test_installed_blade_pages_render_without_any_theme_tpl_sources(string $url, string $section): void
    {
        $public = sys_get_temp_dir().'/zjmf-native-blade-'.bin2hex(random_bytes(8));
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($public));
        File::ensureDirectoryExists($public.'/themes/clientarea/QRuser');
        File::ensureDirectoryExists($public.'/themes/cart/qrccart');
        $this->app->usePublicPath($public);
        DB::table('configuration')->insert(['setting' => 'clientarea_default_themes', 'value' => 'default']);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);

        $html = $this->get($url, ['Authorization' => 'Bearer '.$jwt])->assertOk()->getContent();

        $this->assertStringContainsString('SSR Query Cloud', $html);
        $this->assertSame(1, substr_count($html, '<meta name="csrf-token"'));
        $this->assertArrayHasKey($section, \Tests\Support\RenderedViewData::first());
        $this->assertSame([], File::allFiles($public));
    }

    public function test_classified_service_list_renders_through_its_navigation_entry(): void
    {
        $navigation = json_decode(DB::table('menus')->where('id', 1)->value('nav_list'), true);
        $navigation[0]['templatePage'] = 'service_server';
        DB::table('menus')->where('id', 1)->update(['nav_list' => json_encode($navigation)]);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);

        $response = $this->get('/service?groupid=29&orderby=nextduedate', ['Authorization' => 'Bearer '.$jwt])
            ->assertOk()->assertSee('id="serviceTbody"', false);
        $dom = new \DOMDocument();
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertCount(20, $xpath->query('//tbody[@id="serviceTbody"]//input[@data-status]'));
        $script = $xpath->query('//script[contains(@src, "/service-list.js?v=")]')->item(0);
        $this->assertNotNull($script);
        $config = json_decode($script->getAttribute('data-service-list'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('29', $config['query']['groupid']);
        $this->assertSame(['Pending', 'Active', 'Suspended'], $config['statuses']);
        $this->assertSame(['已激活'], $config['labels']['powerAllowed']);
        $this->assertCount(20, $config['hostIds']);
        $this->assertCount(1, $xpath->query('//script[contains(@src, "/clipboard.min.js")]'));
        $this->assertCount(0, $xpath->query('//script[contains(@src, "/clipboard.min.js}")]'));
    }

    public function test_service_pagination_links_preserve_filters_and_open_the_next_page(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $headers = ['Authorization' => 'Bearer '.$jwt];
        $query = ['groupid' => 29, 'limit' => 1, 'domain_status' => ['Active'], 'sample' => 'A & "B"'];
        $html = $this->get('/service?'.http_build_query($query), $headers)->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $link = $xpath->query('//ul[contains(@class, "pagination")]/li/a[@class="page-link" and text()="2"]')->item(0);
        $this->assertNotNull($link);
        $href = $link->getAttribute('href');
        $this->assertSame('/service', parse_url($href, PHP_URL_PATH));
        parse_str(parse_url($href, PHP_URL_QUERY), $nextQuery);
        $this->assertEquals($query + ['page' => 2], $nextQuery);
        $this->assertStringContainsString('&amp;', $html);
        $firstHost = $xpath->query('//tbody[@id="serviceTbody"]//input[@data-status]')->item(0)->getAttribute('id');
        $nextHtml = $this->get($href, $headers)->assertOk()->getContent();
        $document->loadHTML($nextHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame('2', trim($xpath->query('//li[contains(@class, "active")]/a[@class="page-link"]')->item(0)->textContent));
        $this->assertNotSame($firstHost, $xpath->query('//tbody[@id="serviceTbody"]//input[@data-status]')->item(0)->getAttribute('id'));
    }

    public function test_log_pages_generate_reference_links_and_keep_description_text_inert(): void
    {
        $description = 'Host ID:11 & <em>literal</em> <script>fixtureUnexpected()</script>';
        DB::table('activity_log')->insert(['uid' => 7, 'usertype' => 'Client', 'type' => 0, 'description' => $description]);
        DB::table('api_resource_log')->insert(['uid' => 7, 'description' => $description]);
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);

        foreach (['/systemlog', '/apilog'] as $url) {
            $html = $this->get($url, ['Authorization' => 'Bearer '.$jwt])->assertOk()->getContent();
            $document = new \DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertCount(1, $xpath->query('//td/a[@href="/servicedetail?id=11" and contains(@class, "el-link")]'));
            $this->assertCount(0, $xpath->query('//td//em | //script[text()="fixtureUnexpected()"]'));
        }
    }

    public function test_log_pages_keep_filters_and_follow_the_next_page(): void
    {
        foreach ([1, 2] as $index) {
            $row = ['uid' => 7, 'create_time' => 1760000000 + $index];
            DB::table('activity_log')->insert($row + ['type' => 0, 'usertype' => 'Client', 'description' => "Fixture system $index"]);
            DB::table('activity_log')->insert($row + ['type' => 1, 'usertype' => 'Client', 'description' => "Fixture login $index"]);
            DB::table('api_resource_log')->insert($row + ['description' => "Fixture api $index"]);
        }
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Fixture Client'])];
        $query = ['keywords' => 'Fixture', 'sort' => 'asc', 'orderby' => 'create_time', 'limit' => '1'];

        foreach (['system', 'login', 'api'] as $kind) {
            $path = '/'.$kind.'log';
            $html = $this->get($path.'?'.http_build_query($query), $headers)->assertOk()->getContent();
            $this->assertStringContainsString("location.href = '{$kind}log?keywords='", $html);
            $this->assertStringContainsString("location.href = '{$kind}log?keywords=Fixture&sort=asc&orderby=create_time&page=1&limit='", $html);
            $document = new \DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertSame("Fixture $kind 1", trim($xpath->query('//table/tbody/tr/td[1]')->item(0)->textContent));
            $pagination = '//ul[contains(@class, "pagination")]/li';
            $link = $xpath->query($pagination.'/a[@class="page-link" and text()="2"]')->item(0);
            $this->assertNotNull($link);
            $href = $link->getAttribute('href');
            $this->assertSame($path, parse_url($href, PHP_URL_PATH));
            parse_str(parse_url($href, PHP_URL_QUERY), $nextQuery);
            $this->assertSame($query + ['page' => '2'], $nextQuery);

            $nextHtml = $this->get($href, $headers)->assertOk()->getContent();
            $document->loadHTML($nextHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertSame('2', trim($xpath->query($pagination.'[contains(@class, "active")]/a')->item(0)->textContent));
            $this->assertSame("Fixture $kind 2", trim($xpath->query('//table/tbody/tr/td[1]')->item(0)->textContent));
        }
    }

    public function test_cart_checkout_notice_turns_only_the_system_actions_into_links(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        $message = 'Verify & continue <em>literal</em>';
        $cart = $this->partialMock(\App\Http\Controllers\Home\CartController::class);
        $cart->shouldReceive('settle')->once()->andReturn(['status' => 410, 'msg' => $message, 'msg_phone' => 'Bind phone']);
        $html = $this->post('/cart?action=viewcart&statuscart=checkout&carttheme=qrccart', ['terms' => 'on'], ['Authorization' => 'Bearer '.$jwt])
            ->assertOk()->getContent();
        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertCount(1, $xpath->query('//strong/a[@href="/verified"]'));
        $this->assertCount(1, $xpath->query('//strong/a[@href="/security"]'));
        $this->assertCount(0, $xpath->query('//strong/em'));
        $this->assertStringContainsString(e($message), $html);
    }

    public function test_direct_download_errors_return_plain_text(): void
    {
        $down = $this->partialMock(\App\Http\Controllers\Home\DownController::class);
        $message = 'Download unavailable for product <em>Literal</em>';
        $down->shouldReceive('productFile')->once()->andReturn(['status' => 406, 'msg' => $message]);

        $this->get('/downloads?action=download&type=0&id=1')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertContent($message);
    }

    public function test_real_cart_checkout_page_batches_lines_and_configuration_without_writes(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->withoutExceptionHandling();
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Fixture Client'])];
        $line = ['pid' => 21, 'billingcycle' => 'onetime', 'qty' => 1, 'configoptions' => [1 => 2],
            'customfield' => [], 'os' => [], 'host' => 'Cart host', 'password' => '', 'hostid' => 0];
        $measuring = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$measuring): void {
            if ($measuring && !preg_match('/^\s*select\b/i', $sql)) {
                throw new \RuntimeException('Cart checkout display attempted a database write.');
            }
        });
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('cart_session')->delete();
            $cart = json_encode(['products' => array_fill(0, $size, $line), 'promo' => '']);
            DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
            app(\App\Support\SiteDataCache::class)->clear();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $measuring = true;
            try {
                $response = $this->get('/cart?action=viewcart&carttheme=qrccart', $headers)->assertOk();
            } finally {
                $measuring = false;
            }
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $counts[] = count($queries);
            $this->assertLessThanOrEqual(70, count($queries));
            $data = \Tests\Support\RenderedViewData::first()['ShopData'];
            $this->assertCount($size, $data['cart_products']);
            $this->assertSame(bcmul('22.00', (string) $size, 2), $data['total_price']);
            foreach ($data['cart_products'] as $row) {
                $this->assertSame($line, $row['conf']);
                $this->assertSame([['option_type' => 1, 'name' => 'Location', 'sub_name' => 'Default']], $row['conf_child']);
                $this->assertSame('22.00', $row['_sale_price']);
            }
            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertCount($size, $xpath->query('//*[@data-cart-remove]'));
            $this->assertCount($size, $xpath->query('//div[contains(@class,"goods_info")]/div[contains(@class,"info")]'));
            $this->assertSame($cart, DB::table('cart_session')->value('cart_data'));
            $this->assertSame('12.00', DB::table('clients')->where('id', 7)->value('credit'));
            \Illuminate\Support\Facades\Queue::assertNothingPushed();
        }
        $this->assertCount(1, array_unique($counts), 'Checkout page query count must stay fixed as cart lines grow.');
    }

    public function test_credit_statement_document_keeps_all_children_and_fixed_queries_without_writes(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->createProductEditTables(['credit']);
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        DB::table('invoices')->insert(['id' => 900, 'uid' => 7, 'status' => 'Paid', 'type' => 'credit_limit',
            'subtotal' => '100.17', 'total' => '90.03']);
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Fixture Client'])];
        $measuring = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$measuring): void {
            if ($measuring && !preg_match('/^\s*select\b/i', $sql)) {
                throw new \RuntimeException('Credit document attempted a database write.');
            }
        });
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('invoices')->where('invoice_id', 900)->delete();
            DB::table('invoice_items')->where('invoice_id', '>', 100000)->delete();
            foreach (range(1, $size) as $index) {
                DB::table('invoices')->insert(['id' => 100000 + $index, 'uid' => 7, 'invoice_id' => 900,
                    'status' => 'Paid', 'type' => 'product', 'subtotal' => '1.25', 'total' => '1.25']);
                DB::table('invoice_items')->insert(['invoice_id' => 100000 + $index, 'uid' => 7,
                    'rel_id' => 11, 'type' => 'host', 'description' => 'Statement line '.$index, 'amount' => '1.25']);
            }
            $before = DB::table('invoices')->orderBy('id')->get()->toJson();
            app(\App\Support\SiteDataCache::class)->clear();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $measuring = true;
            try {
                // Document/PDF rendering keeps the complete statement even when API pagination is requested.
                $response = $this->get('/creditdetail?id=900&limit=1&page=99', $headers)->assertOk();
            } finally {
                $measuring = false;
            }
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertLessThan(35, end($counts));
            $data = \Tests\Support\RenderedViewData::first();
            $this->assertCount($size, $data['CreditDetail']['invoices']);
            $this->assertSame('100.17', $data['CreditDetail']['detail']['subtotal']);
            $this->assertSame('90.03', $data['CreditDetail']['detail']['total']);
            $this->assertSame('10.14', $data['CreditDetail']['detail']['credit']);
            $this->assertSame('Paid', $data['Pay']['PayStatus']);
            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $this->assertCount($size, $xpath->query('//*[@id="pdfCentent"]//h5[contains(@class,"title_h4")]'));
            $this->assertCount($size, $xpath->query('//*[@id="pdfCentent"]//ul[contains(@class,"order_title")]/li'));
            $response->assertSee('Statement line '.$size);
            $this->assertSame($before, DB::table('invoices')->orderBy('id')->get()->toJson());
            $this->assertSame('12.00', DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame(0, DB::table('credit')->count());
            \Illuminate\Support\Facades\Queue::assertNothingPushed();
        }
        $this->assertCount(1, array_unique($counts));
    }

    public function test_paid_invoice_ssr_batches_1_20_100_and_9999_items_without_payment_or_data_writes(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables(['credit']);
        config(['app.debug' => true]);
        \Illuminate\Support\Facades\Queue::fake();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        DB::table('customfields')->insert([
            ['id' => 61, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Region <literal>', 'showorder' => 1],
            ['id' => 62, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Hidden field', 'showorder' => 0],
        ]);
        $hosts = $values = [];
        foreach (range(1, 9999) as $index) {
            $hosts[] = ['id' => 100000 + $index, 'uid' => 7, 'productid' => 21,
                'domainstatus' => 'Active', 'domain' => "host-$index.example.test"];
            $values[] = ['fieldid' => 61, 'relid' => 100000 + $index, 'value' => "Zone $index & node"];
            if (count($hosts) === 500 || $index === 9999) {
                DB::table('host')->insert($hosts);
                DB::table('customfieldsvalues')->insert($values);
                $hosts = $values = [];
            }
        }
        DB::table('invoices')->insert(['id' => 800105, 'uid' => 7, 'type' => 'product', 'status' => 'Paid',
            'create_time' => 1700000000, 'paid_time' => 1700000010, 'subtotal' => '10.01', 'total' => '10.01']);
        DB::table('accounts')->insert(['id' => 800105, 'uid' => 7, 'invoice_id' => 800105,
            'amount_in' => '10.01', 'pay_time' => 1700000010, 'trans_id' => 'fixture-paid-receipt']);
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Fixture Client'])];
        $measuring = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$measuring): void {
            if ($measuring && !preg_match('/^\s*select\b/i', $sql)) {
                throw new \RuntimeException('Paid invoice display attempted a database write: '.strtok($sql, ' '));
            }
        });
        $counts = [];
        foreach ([1, 20, 100, 9999] as $count) {
            DB::table('invoice_items')->where('invoice_id', 800105)->delete();
            $rows = [];
            foreach (range(1, $count) as $index) {
                $rows[] = ['invoice_id' => 800105, 'uid' => 7, 'rel_id' => 100000 + $index,
                    'type' => 'host', 'description' => "Line $index", 'amount' => '10.01'];
                if (count($rows) === 500 || $index === $count) {
                    DB::table('invoice_items')->insert($rows);
                    $rows = [];
                }
            }
            $total = bcmul('10.01', (string) $count, 2);
            DB::table('invoices')->where('id', 800105)->update(['subtotal' => $total, 'total' => $total]);
            DB::table('accounts')->where('id', 800105)->update(['amount_in' => $total]);
            $invoiceBefore = (array) DB::table('invoices')->where('id', 800105)->sole();
            $receiptBefore = (array) DB::table('accounts')->where('id', 800105)->sole();
            app(\App\Support\SiteDataCache::class)->clear();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $measuring = true;
            $start = hrtime(true);
            try {
                $response = $this->get('/viewbilling?id=800105', $headers)->assertOk();
            } finally {
                $measuring = false;
            }
            $elapsedMs = (hrtime(true) - $start) / 1e6;
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $counts[] = count($queries);
            $target = getenv('ZJMF_SSR_QUERY_LOG');
            if ($target !== false) {
                file_put_contents($target, json_encode(['url' => '/viewbilling?id=800105', 'item_count' => $count,
                    'elapsed_ms' => $elapsedMs, 'response_bytes' => strlen($response->getContent()),
                    'test_process_peak_bytes_before_dom' => memory_get_peak_usage(true),
                    'queries' => $queries], JSON_THROW_ON_ERROR).PHP_EOL, FILE_APPEND);
            }
            $this->assertLessThan(35, count($queries), "Paid invoice with $count items executed ".count($queries).' SQL statements.');
            $data = \Tests\Support\RenderedViewData::first();
            $this->assertSame('Paid', $data['Pay']['PayStatus']);
            $this->assertSame($total, $data['Pay']['total']);
            $this->assertCount($count, $data['ViewBilling']['invoice_items']);
            $this->assertSame("Line $count-host-$count.example.test\nRegion <literal>=Zone $count & node",
                $data['ViewBilling']['invoice_items'][0]['description']);
            $this->assertSame(100000 + $count, (int) $data['ViewBilling']['invoice_items'][0]['hid']);
            $this->assertSame(29, (int) $data['ViewBilling']['invoice_items'][0]['groupid']);
            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $this->assertCount(1, $xpath->query('//*[@id="page-topbar"]'));
            $this->assertCount(1, $xpath->query('//*[@id="pdfCentent"]'));
            $rowsPath = '(//*[@id="pdfCentent"]//table)[1]/tbody/tr';
            $this->assertCount($count, $xpath->query($rowsPath));
            $this->assertCount($count, $xpath->query($rowsPath.'/td[3][text()="10.01CNY"]'));
            $this->assertSame($total.'CNY', trim($xpath->query('(//*[@id="pdfCentent"]//table)[1]/tfoot/tr/td[3]')->item(0)->textContent));
            $this->assertSame("Line $count-host-$count.example.test", trim($xpath->query($rowsPath.'[1]/td[1]/div[1]')->item(0)->textContent));
            $this->assertSame('Region <literal>=Zone 1 & node', trim($xpath->query($rowsPath.'[last()]/td[1]/div[2]')->item(0)->textContent));
            $this->assertCount(0, $xpath->query('//*[@id="pdfCentent"]//literal'));
            $this->assertSame(1, preg_match('/console\.info\("\[ZJMF\] 页面性能", (\{[^}]+\})\)/', $response->getContent(), $metrics));
            $this->assertSame(count($queries), json_decode($metrics[1], true, flags: JSON_THROW_ON_ERROR)['db_queries']);
            $this->assertSame($invoiceBefore, (array) DB::table('invoices')->where('id', 800105)->sole());
            $this->assertSame($receiptBefore, (array) DB::table('accounts')->where('id', 800105)->sole());
            $this->assertSame('12.00', DB::table('clients')->where('id', 7)->value('credit'));
            $this->assertSame(0, DB::table('credit')->count());
            \Illuminate\Support\Facades\Queue::assertNothingPushed();
        }
        $this->assertCount(1, array_unique($counts), 'Cold-cache query count must stay fixed as invoice item count grows.');
    }

    #[DataProvider('pages')]
    public function test_signed_in_ssr_queries_and_template_projection(string $url, string $section): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'Fixture Client']);
        DB::enableQueryLog();
        $start = hrtime(true);
        $response = $this->get($url, ['Authorization' => 'Bearer '.$jwt])->assertOk();
        $elapsedMs = (hrtime(true) - $start) / 1e6;
        $queries = DB::getQueryLog();

        $data = \Tests\Support\RenderedViewData::first();
        $this->assertArrayHasKey($section, $data);
        $this->assertSame('SSR Query Cloud', $data['Setting']['company_name']);
        $this->assertSame(1, $data['Setting']['unread_num']);
        $this->assertSame(['Depot' => 'Depot value'], $data['CustomDepot']);
        $this->assertSame('无', $data['Userinfo']['sale_name']);
        $this->assertCount(1, $data['f_links']);
        match ($section) {
            'ClientArea' => $this->assertDashboard($data[$section]),
            'Service' => $this->assertCount(20, $data[$section]['list']),
            'Detail' => $this->assertServiceDetail($data),
            'Billing' => $this->assertBilling($data['Combine_billing']),
            'SupportTickets' => $this->assertTickets($data[$section]),
            'Cart' => $this->assertCart($data[$section]['products']),
        };

        $target = getenv('ZJMF_SSR_QUERY_LOG');
        if ($target !== false) {
            file_put_contents($target, json_encode([
                'url' => $url, 'elapsed_ms' => $elapsedMs, 'queries' => $queries,
            ]).PHP_EOL, FILE_APPEND);
        }

        $limits = [
            'ClientArea' => 50, 'Service' => 40, 'Detail' => 85, 'Billing' => 33, 'SupportTickets' => 30, 'Cart' => 60,
        ];
        $this->assertLessThanOrEqual($limits[$section], count($queries), implode("\n", array_column($queries, 'query')));
        $this->assertSame(0, $this->selectsFrom($queries, 'hook_plugin'));
        $this->assertSame(0, $this->selectsFrom($queries, 'hook'));
        foreach (['configuration', 'system_message', 'menu_active', 'menus', 'friendly_links'] as $table) {
            $this->assertSame(1, $this->selectsFrom($queries, $table), $table);
        }
        if ($section === 'Billing') {
            $this->assertSame(1, $this->selectsFrom($queries, 'accounts'));
            $this->assertSame(1, $this->selectsFrom($queries, 'invoice_items'));
        } elseif ($section === 'Detail') {
            $response->assertSee('id="moduleReinstall"', false)->assertSee('id="modifyRemarkModal"', false);
            $dom = new \DOMDocument();
            $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($dom);
            $config = $xpath->query('//script[@data-service-detail]');
            $this->assertCount(1, $config);
            $this->assertSame('11', json_decode($config->item(0)->getAttribute('data-service-detail'), true, flags: JSON_THROW_ON_ERROR)['id']);
            $this->assertCount(1, $xpath->query('//script[contains(@src, "/service-detail-shell.js?v=")]/following-sibling::script[1][contains(@src, "/servicedetail.js")]'));
            $this->assertSame(2, $this->selectsFrom($queries, 'contract_pdf'));
        } elseif ($section === 'Cart') {
            $this->assertSame(2, $this->selectsFrom($queries, 'user_product_bates'));
            $this->assertLessThanOrEqual(6, $this->selectsFrom($queries, 'pricing'));
        }
    }

    private function selectsFrom(array $queries, string $table): int
    {
        return count(array_filter($queries, static fn (array $query): bool =>
            preg_match('/^select\b.*?\bfrom\s+[`"]([^"`]+)[`"]/is', $query['query'], $match) === 1
                && $match[1] === 'shd_'.$table
        ));
    }

    private function assertDashboard(array $data): void
    {
        $this->assertCount(20, $data['hostlist']);
        $this->assertSame(20, $data['nextduedate3']);
        $this->assertSame(20, $data['nextduedate7']);
        $this->assertSame(20, $data['product_num_day_7']);
        $this->assertSame(20, $data['product_num_day_30']);
        $this->assertSame('12.00', $data['product_money_day_7']);
        $this->assertSame('12.00', $data['product_money_day_30']);
        $this->assertSame('37.00', $data['accounts']);
    }

    private function assertServiceDetail(array $data): void
    {
        $this->assertSame('Fixture product 1', $data['Detail']['host_data']['productname']);
        $this->assertSame(1, $data['ForceContract']['force']);
    }

    private function assertBilling(array $rows): void
    {
        $this->assertSame(range(41, 60), array_column($rows, 'id'));
        $this->assertSame(12.0, $rows[0]['total']);
        $this->assertSame(20.0, $rows[1]['total']);
        $this->assertSame(['id', 'type', 'description', 'amount', 'type_zh'], array_keys($rows[0]['items'][0]));
    }

    private function assertTickets(array $rows): void
    {
        $this->assertCount(20, $rows);
        $this->assertSame('Open', $rows[0]['status']['title']);
    }

    private function assertCart(array $products): void
    {
        $this->assertSame(range(21, 40), array_column($products, 'id'));
        $this->assertSame('26.00', $products[0]['product_price']);
        $this->assertSame('22.00', $products[0]['sale_price']);
        $this->assertSame(1, $products[0]['has_bates']);
        $this->assertSame('22.00', $products[1]['product_price']);
        $this->assertSame(0, $products[1]['has_bates']);
    }
}
