<?php

use App\Services\Theme\BladeRenderer;
use Illuminate\Contracts\Console\Kernel;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== ':memory:') {
    throw new RuntimeException('Run in the isolated SQLite test environment.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
request()->query->set('id', 51);
$renderer = app(BladeRenderer::class);
$cycles = [['billingcycle' => 'monthly', 'billingcycle_zh' => '月付', 'amount' => '10.00', 'renew_end' => '2027-01-10 15:00'],
    ['billingcycle' => 'quarterly', 'billingcycle_zh' => '季付', 'amount' => '28.00', 'renew_end' => '2027-03-10 15:00']];
$data = ['hostid' => 51, 'cycle' => $cycles, 'currency' => ['prefix' => '¥'], 'total' => '10.00',
    'hosts' => [['id' => 51, 'billingcycle' => 'monthly', 'name' => '日本 BGP', 'allow_billingcycle' => $cycles]]];
$views = [];
foreach (['includes.renew', 'mulitrenew'] as $view) {
    $views[$view] = $renderer->renderBlade('themes.clientarea.QRuser.'.$view, [
        'Renew' => $data, 'MultiRenew' => $data, 'Lang' => ['immediate_renewal' => '立即续费'],
    ], config: ['autoinclude' => false]);
}
$views['renew_invoice'] = $renderer->renderBlade('themes.clientarea.QRuser.mulitrenew', [
    'RenewInvoice' => 71, 'MultiRenew' => $data, 'Lang' => ['immediate_renewal' => '立即续费'],
], config: ['autoinclude' => false]);
echo json_encode($views, JSON_THROW_ON_ERROR);
