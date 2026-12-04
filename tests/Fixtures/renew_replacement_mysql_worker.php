<?php

use App\Http\LegacyRequest;
use App\Services\Logic\Renew;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\DB;

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $input['connection'];
    if (!preg_match('/^zjmf_batch_renew_[a-f0-9]{16}$/D', $connection['database'])
        || @filetype($connection['unix_socket']) !== 'socket') {
        throw new RuntimeException('The worker requires an isolated renewal test database.');
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $request = LegacyRequest::create('/renewal-fixture', 'POST');
    $request->attributes->set('uid', 7);
    $app->instance('request', $request);
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'batch_renew_mysql', 'database.connections.batch_renew_mysql' => $connection]);

    DB::statement('SET SESSION innodb_lock_wait_timeout = 20');
    echo json_encode(['thread' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id], JSON_THROW_ON_ERROR)."\n";
    flush();

    $renew = new Renew();
    $renew->uid = 7;
    $result = match ($input['mode']) {
        'single' => $renew->renew(21, 'monthly'),
        'batch' => $renew->batchRenew([21], [21 => 'monthly']),
    };
    echo json_encode($result + ['transaction_level' => DB::transactionLevel()], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error);
    exit(1);
}
