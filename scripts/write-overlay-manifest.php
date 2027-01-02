<?php

use App\Services\Deployment\OverlayUpdatePackage;

require_once __DIR__.'/../app/Services/Deployment/OverlayUpdateBlocked.php';
require_once __DIR__.'/../app/Services/Deployment/OverlayUpdatePackage.php';

if (PHP_SAPI !== 'cli' || $argc !== 2 || !OverlayUpdatePackage::validRelease($argv[1])) {
    fwrite(STDERR, 'Usage: php scripts/write-overlay-manifest.php RELEASE'.PHP_EOL);
    exit(1);
}

$root = dirname(__DIR__);
$directory = $root.'/update';
$manifest = $directory.'/manifest.json';
try {
    $fingerprint = (new OverlayUpdatePackage($root))->fingerprint();
    if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0755, true))) {
        throw new RuntimeException('Cannot create the project update directory.');
    }
    if (realpath($directory) !== realpath($root).DIRECTORY_SEPARATOR.'update') {
        throw new RuntimeException('The update directory must be inside the project root.');
    }
    if (is_link($manifest) || array_diff(scandir($directory), ['.', '..', 'manifest.json']) !== []) {
        throw new RuntimeException('The update directory must contain only a regular manifest.');
    }
    $json = json_encode(['format' => 1, 'release' => $argv[1], 'build_sha256' => $fingerprint],
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
    if (file_put_contents($manifest, $json, LOCK_EX) !== strlen($json)) {
        throw new RuntimeException('Cannot write update/manifest.json.');
    }
    fwrite(STDOUT, 'Wrote update/manifest.json for '.$argv[1].PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
