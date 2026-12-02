<?php

use App\Services\Captcha\CaptchaManager;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:'
    || config('cache.default') !== 'array' || config('session.driver') !== 'array') {
    throw new RuntimeException('Parallel OpenAPI captcha checks require isolated stores.');
}

[, $directory, $token, $code, $name] = $argv;
config(['cache.default' => 'captcha_parallel', 'cache.stores.captcha_parallel' => [
    'driver' => 'file', 'path' => $directory . '/cache', 'lock_path' => $directory . '/locks',
]]);
touch($directory . '/' . $name);
$deadline = microtime(true) + 8;
while (!is_file($directory . '/release')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Parallel OpenAPI captcha check release was not received.');
    }
    usleep(10_000);
}

$error = app(CaptchaManager::class)->openApiError(
    'allow_login_email_captcha', ['idtoken' => $token, 'captcha' => $code], 'parallel@example.test', required: true,
);
echo json_encode($error === null, JSON_THROW_ON_ERROR);
