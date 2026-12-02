<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Services\Http\LegacyHttpClient;

$fixture = $argv[1] ?? '';
$uri = $argv[2] ?? '';
$role = $argv[3] ?? '';
$prefix = getenv('ADMIN_PATH') ?: 'admin';
$authenticated = in_array($role, ['admin', 'restricted'], true);
$routes = array_map(static fn (string $route): string => '/'.$prefix.'/'.$route,
    ['plugins', 'pl_index/addons', 'common', 'community/configLang', 'community/clientConfigLang']);
if (PHP_SAPI !== 'cli' || !is_dir($fixture) || !in_array(parse_url($uri, PHP_URL_PATH), $routes, true)) {
    exit(2);
}

$root = dirname(__DIR__, 3);
$admin = realpath($argv[4] ?? $root.'/public/admin');
if ($admin === false) {
    exit(2);
}
$public = $fixture.'/public';
if (!is_dir($public.'/plugins/addons/browser_fixture')) {
    mkdir($public.'/plugins/addons/browser_fixture', 0755, true);
}
if (!is_link($public.'/admin')) {
    symlink($admin, $public.'/admin');
}
define('WEB_ROOT', $public.'/');
$_SERVER['LARAVEL_STORAGE_PATH'] = $fixture.'/storage';
$_SERVER['APP_CONFIG_CACHE'] = $fixture.'/config-cache.php';
$_SERVER['APP_ROUTES_CACHE'] = $fixture.'/route-cache.php';
$_SERVER['APP_ENV'] = 'testing';
$_SERVER['APP_DEBUG'] = 'false';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_ADDR'] = '127.0.0.1';
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->usePublicPath($public);
$request = Request::create('http://127.0.0.1'.$uri, 'GET', server: [
    'REMOTE_ADDR' => '127.0.0.1',
    'SERVER_ADDR' => '127.0.0.1',
]);
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config([
    'app.env' => 'testing',
    'app.debug' => false,
    'app.key' => 'base64:'.base64_encode(str_repeat('f', 32)),
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.prefix' => 'shd_',
    'session.driver' => 'array',
    'cache.default' => 'array',
    'logging.default' => 'stderr',
]);
Http::preventStrayRequests();
$app->instance(LegacyHttpClient::class, new class extends LegacyHttpClient
{
    public function request($url, $data = [], $timeout = 30, $request = 'POST', $header = [])
    {
        if ($url !== 'https://my.idcsmart.com/market/app_version' || $request !== 'GET') {
            throw new RuntimeException('Unexpected legacy HTTP request: '.$url);
        }

        return ['status' => 200, 'data' => []];
    }
});

class AdminBrowserFixtureAddon
{
    public array $info = [
        'name' => 'BrowserFixture', 'title' => 'Fixture browser addon',
        'description' => 'Isolated addon listing', 'author' => 'Fixture',
        'version' => '1.0.0', 'type' => 1,
    ];
}

class_alias(AdminBrowserFixtureAddon::class, 'addons\\browser_fixture\\BrowserFixturePlugin');

DB::statement('CREATE TABLE shd_options (option_name TEXT, option_value TEXT)');
DB::statement('CREATE TABLE shd_configuration (setting TEXT, value TEXT)');
DB::statement('CREATE TABLE shd_user (
    id INTEGER PRIMARY KEY, user_login TEXT, user_nickname TEXT, last_login_time INTEGER, last_act_time INTEGER,
    user_status INTEGER NOT NULL DEFAULT 1,
    is_sale INTEGER, sale_is_use INTEGER, only_mine INTEGER, all_sale INTEGER
)');
DB::statement('CREATE TABLE shd_role_user (role_id INTEGER, user_id INTEGER)');
DB::statement('CREATE TABLE shd_role (id INTEGER PRIMARY KEY, auth_role TEXT, status INTEGER NOT NULL DEFAULT 1)');
DB::statement('CREATE TABLE shd_auth_access (role_id INTEGER, rule_id INTEGER)');
DB::statement('CREATE TABLE shd_user_token (user_id INTEGER, device_type TEXT, token TEXT)');
DB::statement('CREATE TABLE shd_plugin (
    id INTEGER PRIMARY KEY, status INTEGER, module TEXT, name TEXT, title TEXT, url TEXT, "order" INTEGER
)');
DB::statement('CREATE TABLE shd_auth_rule (
    id INTEGER PRIMARY KEY, pid INTEGER, status INTEGER, is_display INTEGER, "order" INTEGER,
    title TEXT, language_map TEXT, url TEXT, name TEXT, app TEXT, type TEXT
)');
DB::table('configuration')->insert([
    ['setting' => 'language', 'value' => 'CN'],
    ['setting' => 'admin_default_theme', 'value' => 'default'],
    ['setting' => 'sms_operator', 'value' => 'MissingSmsFixture'],
    ['setting' => 'upgrade_send_template_version', 'value' => '1'],
]);
DB::table('user')->insert(['id' => 1, 'user_login' => 'Fixture admin', 'last_login_time' => time(), 'is_sale' => 0]);
DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
if ($role === 'restricted') {
    DB::table('user')->insert(['id' => 3, 'user_login' => 'Restricted fixture admin', 'last_login_time' => time(), 'is_sale' => 0]);
    DB::table('role')->insert(['id' => 3, 'auth_role' => '']);
    DB::table('role_user')->insert(['role_id' => 3, 'user_id' => 3]);
    $app['session']->driver()->put('ADMIN_ID', 3);
} elseif ($authenticated) {
    $app['session']->driver()->put(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
}

$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'type' => $response->headers->get('content-type'),
    'body' => $response->getContent(),
], JSON_THROW_ON_ERROR);
