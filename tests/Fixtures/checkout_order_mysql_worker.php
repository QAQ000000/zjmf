<?php

use App\Services\Cart\CheckoutOrderWriter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

function checkoutEvent(string $event, array $data = []): void
{
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

try {
    $fixture = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $fixture['connection'];
    if (!preg_match('/^zjmf_checkout_test_[a-f0-9]{16}$/D', $connection['database'])
        || @filetype($connection['unix_socket']) !== 'socket') {
        throw new RuntimeException('The worker requires a disposable checkout test database over a Unix socket.');
    }

    $_SERVER['REMOTE_ADDR'] = '0.0.0.0';
    unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP']);
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'checkout_mysql_test', 'database.connections.checkout_mysql_test' => $connection]);
    DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    DB::statement('SET SESSION innodb_lock_wait_timeout = 8');

    $thread = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    $pause = true;
    DB::listen(static function (QueryExecuted $query) use (&$pause, $thread): void {
        if ($pause && DB::transactionLevel() === 1 && str_starts_with($query->sql, 'select * from `shd_products`')) {
            $pause = false;
            checkoutEvent('read', ['thread' => $thread]);
            if (trim((string) fgets(STDIN)) !== 'continue') {
                throw new LogicException('The test did not release the checkout worker.');
            }
        }
    });

    $uid = $fixture['uid'];
    $applied = $fixture['applied'];
    $amount = $applied ? '8.00' : '10.00';
    $invoiceLines = [['uid' => $uid, 'type' => 'host', 'amount' => '10.00']];
    if ($applied) {
        $invoiceLines[] = ['uid' => $uid, 'type' => 'promo', 'amount' => '-2.00'];
    }
    try {
        $result = (new CheckoutOrderWriter())->persist(
            uid: $uid,
            total: $amount,
            payment: 'fixture',
            defaultPayment: 'fixture',
            createInvoice: true,
            productItems: [[
                'uid' => $uid, 'productid' => $fixture['product'], 'billingcycle' => 'monthly', 'qty' => 1,
                'host' => 'checkout.example.invalid', 'password' => '', 'payment' => 'fixture',
                'firstpaymentamount' => $amount, 'amount' => '10.00', 'promoid' => $applied ? 1 : 0,
                'invoices_items' => $invoiceLines, 'product_config' => [['configid' => 3, 'optionid' => 4]],
                'customfields' => [['fieldid' => 5, 'value' => 'Fixture reference']],
            ]],
            products: [['groupid' => 0]],
            promo: $fixture['include_promo'] ? ['id' => 1, 'code' => 'FIXTURE2', 'type' => 'fixed', 'value' => '2.00'] : [],
            cartData: '{"products":[],"promo":""}',
            insertCart: false,
            notes: null,
            downstream: null,
            logFormats: ['order' => 'Order %s', 'invoice' => 'Invoice %s for order %s'],
            invoiceErrorMessage: 'Invoice generation failed',
            stockErrorMessage: static fn (string $name) => $name.' is out of stock',
        );
        $response = ['uid' => $uid, 'invoice' => $result['invoice_id']];
    } catch (RuntimeException $exception) {
        $response = ['uid' => $uid, 'error' => $exception->getMessage()];
    }
    checkoutEvent('done', $response + ['transaction_level' => DB::transactionLevel()]);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
