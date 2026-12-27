<?php

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Host;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\Invoices;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

try {
    [$database, $mode, $invoiceId] = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (getenv('ZJMF_TEST_MYSQL') !== '1' || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_PORT') !== (getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357')
        || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $database)) {
        throw new RuntimeException('The worker requires the isolated MySQL test database.');
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.connections.mysql.database' => $database]);
    DB::purge('mysql');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
    Http::preventStrayRequests();
    $app->instance(LegacyHttpClient::class, Mockery::mock(LegacyHttpClient::class)->shouldReceive('request')->never()->getMock());
    $app->instance(Host::class, Mockery::mock(Host::class)->shouldReceive('renew')->andReturn(['status' => 200])->getMock());

    $reported = [];
    $app->make(ExceptionHandler::class)->reportable(static function (Throwable $error) use (&$reported): bool {
        $reported[] = $error->getMessage();

        return false;
    });
    $invoice = (array) DB::table('invoices')->find($invoiceId);
    echo json_encode(['thread' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id], JSON_THROW_ON_ERROR)."\n";
    flush();
    if (trim((string) fgets(STDIN)) !== 'pay') {
        throw new RuntimeException('Missing payment signal.');
    }

    $paid = match ($mode) {
        'manual' => app(InvoiceBalance::class)->pay($invoice, '8.00', '8.00'),
        'auto' => (new Invoices())->useCreditPay($invoiceId)['status'] === 200,
    };
    echo json_encode(['paid' => $paid, 'reported' => $reported, 'transaction_level' => DB::transactionLevel()], JSON_THROW_ON_ERROR)."\n";
    Mockery::close();
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error);
    exit(1);
}
