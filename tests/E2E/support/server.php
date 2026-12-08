<?php

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = realpath((string) getenv('ZJMF_E2E_ROOT'));
if (!$root || !str_starts_with($root, '/tmp/zjmf-e2e-')) {
    http_response_code(500);
    exit('Isolated E2E root required');
}
$public = $root.'/public';
$file = realpath($public.$path);
if ($file && str_starts_with($file, $public.'/') && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
    return false;
}
// Like the deployed web server, /admin/ serves the real compiled SPA entry.
if ($path === '/admin/' || $path === '/admin') {
    header('Content-Type: text/html; charset=utf-8');
    readfile($public.'/admin/index.html');
    return;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require __DIR__.'/external-effects.php';
$app = require __DIR__.'/bootstrap.php';
$request = Illuminate\Http\Request::capture();
$app->instance('request', $request);
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
(require __DIR__.'/bot-telegram.php')();
// No real upstream/payment requests are part of the first billing acceptance flow.
$app->bind(App\Services\Http\LegacyHttpClient::class, static fn () => new class extends App\Services\Http\LegacyHttpClient {
    public function request($url, $data = [], $timeout = 30, $request = 'POST', $header = []) {
        throw new RuntimeException('Unexpected external HTTP transport in billing E2E');
    }
});
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
