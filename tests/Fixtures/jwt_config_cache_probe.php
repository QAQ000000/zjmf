<?php

// Only synthetic configuration supplied by ClientJwtSigningKeyTest is loaded.
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Support\ClientJwt;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

if (($argv[1] ?? null) === 'bootstrap-no-key') {
    $directory = $argv[2] ?? '';
    if (!str_starts_with($directory, sys_get_temp_dir().'/zjmf-jwt-bootstrap-') || !is_dir($directory)
        || is_file($directory.'/.env')) {
        throw new RuntimeException('Empty synthetic environment directory required.');
    }
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->useEnvironmentPath($directory);
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $refused = false;
    try {
        ClientJwt::encode(['userinfo' => ['id' => 7], 'exp' => time() + 60]);
    } catch (RuntimeException) {
        $refused = true;
    }
    echo json_encode(['booted' => $app->isBooted(), 'environment_file_absent' => !is_file($directory.'/.env'),
        'signing_refused' => $refused], JSON_THROW_ON_ERROR)."\n";
    exit(0);
}

$cache = (string) getenv('APP_CONFIG_CACHE');
if (!str_starts_with($cache, sys_get_temp_dir().'/zjmf-jwt-config-') || !is_file($cache)) {
    throw new RuntimeException('Synthetic test configuration required.');
}
$app = new Application(dirname(__DIR__, 2));
$app->bootstrapWith([LoadConfiguration::class]);
$siteKey = 'base64:ampqampqampqampqampqampqampqampqampqampqamo=';
$retired = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';
$token = ClientJwt::encode(['userinfo' => ['id' => 7], 'exp' => time() + 60]);
$oldRejected = false;
try {
    JWT::decode($token, new Key(str_pad($retired, 32, '0'), 'HS256'));
} catch (SignatureInvalidException) {
    $oldRejected = true;
}
echo json_encode([
    'cached' => $app->configurationIsCached(),
    'cached_value_unchanged' => config('zjmf.jwt_key') === $retired,
    'site_signature' => JWT::decode($token, new Key($siteKey, 'HS256'))->userinfo->id === 7,
    'retired_signature_rejected' => $oldRejected,
    'site_key_unchanged' => config('app.key') === $siteKey,
], JSON_THROW_ON_ERROR)."\n";
