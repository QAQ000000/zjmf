<?php

use App\Services\Captcha\CaptchaManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (getenv('ZJMF_TEST_MYSQL') !== '1' || DB::connection()->getDriverName() !== 'mysql'
    || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', DB::connection()->getDatabaseName())
    || config('cache.default') !== 'array' || config('session.driver') !== 'array') {
    throw new RuntimeException('Parallel OpenAPI captcha checks require an isolated MySQL test database and stores.');
}
if (DB::connection()->selectOne('SELECT DATABASE() AS name')->name !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Parallel OpenAPI captcha checks must share their parent test database.');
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
