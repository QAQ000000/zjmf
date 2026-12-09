<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use think\captcha\Captcha;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (getenv('ZJMF_TEST_MYSQL') !== '1' || DB::connection()->getDriverName() !== 'mysql'
    || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', DB::connection()->getDatabaseName())
    || config('cache.default') !== 'array' || config('session.driver') !== 'array') {
    throw new RuntimeException('Parallel captcha checks require an isolated MySQL test database and stores.');
}
if (DB::connection()->selectOne('SELECT DATABASE() AS name')->name !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Parallel captcha checks must share their parent test database.');
}
[$script, $directory, $sessionId, $name] = $argv;
config([
    'cache.default' => 'captcha_shared',
    'cache.stores.captcha_shared' => [
        'driver' => 'file', 'path' => $directory.'/cache', 'lock_path' => $directory.'/locks',
    ],
]);
$session = new Store('synthetic-captcha-session', new FileSessionHandler(new Filesystem(), $directory, 120), $sessionId, 'php');
$session->start();
$app->instance('session', $session);
$app->instance('session.store', $session);
file_put_contents($directory.'/ready-'.$name, 'Ready');
$deadline = microtime(true) + 8;
while (!is_file($directory.'/release')) {
    if (microtime(true) > $deadline) {
        throw new RuntimeException('Parallel captcha check release was not received.');
    }
    usleep(10000);
}
echo json_encode((new Captcha())->check('AAA', 'login'), JSON_THROW_ON_ERROR);
