<?php

// cli-server may omit environment entries from $_SERVER/$_ENV (variables_order).
// Only the harness-provided process environment is promoted, never request input.
foreach (getenv() as $name => $value) {
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}

// CLI/server harness only. No production route, controller or session replacement.
$root = realpath((string) getenv('ZJMF_E2E_ROOT'));
$database = (string) getenv('DB_DATABASE');
if (!$root || !str_starts_with($root, '/tmp/zjmf-e2e-') || !is_file($root.'/.e2e-owned.json')
    || !preg_match('/^zjmf_test_[0-9a-f]{24}$/D', $database)
    || getenv('DB_CONNECTION') !== 'mysql' || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== '15357') {
    throw new RuntimeException('E2E requires an owned scratch application and isolated MySQL 5.7 database.');
}
$owned = json_decode(file_get_contents($root.'/.e2e-owned.json'), true, flags: JSON_THROW_ON_ERROR);
if ($owned['database'] !== $database) {
    throw new RuntimeException('E2E database ownership mismatch.');
}
defined('CMF_ROOT') || define('CMF_ROOT', $root.'/');
defined('WEB_ROOT') || define('WEB_ROOT', $root.'/public/');
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
return $app;
