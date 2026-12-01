<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$fixture = $argv[1] ?? '';
if (PHP_SAPI !== 'cli' || !is_dir($fixture)) {
    exit(2);
}

$root = dirname(__DIR__, 3);
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$paths = ['/__test__/browser/csrf/form', '/admin/login', '/admin/logout', '/admin/upgrade/checkupdatecopy'];
if (!in_array($input['path'], $paths, true)) {
    exit(2);
}

$_SERVER['LARAVEL_STORAGE_PATH'] = $fixture.'/storage';
$_SERVER['APP_CONFIG_CACHE'] = $fixture.'/config-cache.php';
$_SERVER['APP_ROUTES_CACHE'] = $fixture.'/route-cache.php';
$_SERVER['APP_ENV'] = 'local';
$_SERVER['HTTP_HOST'] = $input['host'];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SERVER_ADDR'] = '127.0.0.1';
require $root.'/vendor/autoload.php';
require $root.'/tests/Fixtures/admin_login_notification.php';

$app = require $root.'/bootstrap/app.php';
$server = ['REMOTE_ADDR' => '127.0.0.1', 'SERVER_ADDR' => '127.0.0.1'];
foreach ($input['headers'] as $name => $value) {
    $name = strtoupper(str_replace('-', '_', $name));
    $server[in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $name : 'HTTP_'.$name] = $value;
}
$cookies = [];
foreach (explode('; ', $input['headers']['cookie'] ?? '') as $cookie) {
    if (str_contains($cookie, '=')) {
        [$name, $value] = explode('=', $cookie, 2);
        $cookies[$name] = rawurldecode($value);
    }
}
parse_str($input['body'], $form);
$request = Request::create('http://'.$input['host'].$input['path'], $input['method'], $form, $cookies, server: $server);
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$database = $fixture.'/csrf.sqlite';
$initialize = !is_file($database);
if ($initialize) {
    touch($database);
}

config([
    'app.debug' => false,
    'app.key' => 'base64:'.base64_encode(str_repeat('b', 32)),
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $database,
    'database.connections.sqlite.prefix' => '',
    'session.driver' => 'file',
    'session.files' => $fixture.'/sessions',
    'session.cookie' => 'browser_csrf_fixture',
    'session.domain' => null,
    'session.secure' => false,
    'cache.default' => 'array',
    'logging.default' => 'stderr',
]);

if ($initialize) {
    mkdir($fixture.'/sessions', 0755);
    foreach ([
        'CREATE TABLE options (option_name TEXT, option_value TEXT)',
        'CREATE TABLE configuration (setting TEXT PRIMARY KEY, value TEXT)',
        'CREATE TABLE user (id INTEGER PRIMARY KEY, user_login TEXT, user_pass TEXT, user_type INTEGER, user_nickname TEXT, user_email TEXT,
            language TEXT, user_status INTEGER, last_login_time INTEGER, last_login_ip TEXT, last_act_time INTEGER)',
        'CREATE TABLE blacklist (username TEXT, ip INTEGER, create_time INTEGER)',
        'CREATE TABLE role (id INTEGER PRIMARY KEY, status INTEGER)',
        'CREATE TABLE role_user (user_id INTEGER, role_id INTEGER)',
        'CREATE TABLE auth_rule (id INTEGER PRIMARY KEY, is_display INTEGER, "order" INTEGER)',
        'CREATE TABLE user_tastes (id INTEGER PRIMARY KEY, uid INTEGER, preferences TEXT)',
        'CREATE TABLE user_token (user_id INTEGER, device_type TEXT, token TEXT, create_time INTEGER, expire_time INTEGER)',
        'CREATE TABLE admin_log (id INTEGER PRIMARY KEY, sessionid TEXT, admin_username TEXT, ipaddress TEXT, port TEXT,
            logintime INTEGER, lastvisit INTEGER, logouttime INTEGER DEFAULT 0)',
    ] as $statement) {
        DB::statement($statement);
    }
    DB::table('user')->insert([
        'id' => 1, 'user_login' => 'csrf-fixture', 'user_pass' => cmf_password('fixture-password'),
        'user_type' => 1, 'user_status' => 1, 'user_nickname' => 'Fixture', 'user_email' => 'admin@example.test', 'language' => 'CN',
    ]);
    DB::table('role')->insert(['id' => 1, 'status' => 1]);
    DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);

    file_put_contents($fixture.'/form.blade.php', <<<'HTML'
<!doctype html>
<html><head>@include('themes.shared.csrf')<title>Isolated Laravel CSRF fixture</title></head>
<body><form action="/admin/login" method="post">
<input name="username" value="csrf-fixture">
<input name="password" type="password" value="fixture-password">
<input name="captcha" value="">
<button type="submit">Sign in</button>
</form></body></html>
HTML);
}

Route::middleware('web')->get('/__test__/browser/csrf/form', static fn () =>
    view()->file($fixture.'/form.blade.php')->render()
);
$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'type' => $response->headers->get('content-type'),
    'cookies' => array_map(strval(...), $response->headers->getCookies()),
    'body' => $response->getContent(),
], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
