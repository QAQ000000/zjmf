<?php
// Do not expose this administrator tool as an HTTP endpoint.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$options = getopt('', ['host:', 'upstream-id:', 'confirmed']);
if (!isset($options['confirmed']) || !ctype_digit((string) ($options['host'] ?? ''))
    || !ctype_digit((string) ($options['upstream-id'] ?? '')) || (int) $options['host'] <= 0 || (int) $options['upstream-id'] <= 0) {
    fwrite(STDERR, "Usage: php recover.php --host=SERVICE_ID --upstream-id=CODE_ID --confirmed\n先在上游核对该兑换码确属这笔订单，再执行恢复。\n");
    exit(2);
}
$root = dirname(__DIR__, 5) . '/';
try {
    require $root . 'vendor/autoload.php';
    $app = require $root . 'bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $provision = $app->make(\App\Services\Logic\Provision::class);
    $params = $provision->getParams((int) $options['host']);
    if (($params['module_type'] ?? '') !== 'sub2api') {
        throw new \RuntimeException('not this module');
    }
    sub2api_RecoverDelivery($params, $options['upstream-id']);
    echo "原兑换码已恢复到该服务，未生成新码。\n";
    if (($params['domainstatus'] ?? '') === 'Pending') {
        echo "请在后台执行一次开通以完成服务状态更新，模块将复用原码。\n";
    }
} catch (\Throwable $e) {
    fwrite(STDERR, "恢复失败，未完成交付。请核对服务、原接口地址、上游 ID 和交付记录。\n");
    if ($e instanceof \Sub2apiModuleException) {
        fwrite(STDERR, $e->getMessage() . "\n");
    } else {
        // Print only the location, never credentials or raw database/API errors.
        fwrite(STDERR, get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine() . "\n");
        if (preg_match('/^Call to undefined function ([A-Za-z0-9_\\\\]+)\(\)$/D', $e->getMessage(), $missing)) {
            fwrite(STDERR, 'Missing helper: ' . $missing[1] . "\n");
        }
    }
    exit(1);
}
