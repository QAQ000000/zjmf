<?php

use App\Http\Controllers\Home\OrderController;
use App\Support\ClientJwt;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $input['connection'];
    $legacySocket = preg_match('/^zjmf_admin_payment_test_[a-f0-9]{16}$/D', $connection['database'])
        && @filetype($connection['unix_socket'] ?? '') === 'socket';
    $managedMysql = getenv('ZJMF_TEST_MYSQL') === '1'
        && preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $connection['database'])
        && $connection['host'] === (getenv('ZJMF_TEST_MYSQL_HOST') ?: '127.0.0.1')
        && (int) $connection['port'] === (int) (getenv('ZJMF_TEST_MYSQL_PORT') ?: 15357);
    if (!$legacySocket && !$managedMysql) {
        throw new RuntimeException('The worker requires an isolated admin billing database.');
    }
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $route = match ($input['operation']) {
        'combine' => ['POST', '/combine_invoices'],
        'recharge' => ['POST', '/recharge-concurrency-fixture'],
        'fulfill' => ['POST', '/fulfill-concurrency-fixture'],
        'refund' => ['POST', '/admin/invoice/refund'],
        'apply-wallet' => ['POST', '/admin/invoice/add_pay_invoice'],
        'return-credit' => ['POST', '/admin/invoice/delete_pay_invoice'],
        'gateway' => ['POST', '/gateway/fixture/index/notifyHandle'],
        'mark' => ['POST', '/admin/invoice/paid'],
        'post' => ['POST', '/admin/invoice/addpay'],
        'cancel' => ['POST', '/admin/invoice/cancelled'],
        'delete' => ['DELETE', '/admin/invoice/delete'],
        'credit-admin' => ['POST', '/admin/invoice/apply_credit_limit'],
        'credit-home' => ['POST', '/apply_credit_limit'],
        'credit-openapi' => ['POST', '/openapi/invoices/'.(int) $input['payload']['id'].'/credit'],
    };
    $request = Request::create($route[1], $route[0], $input['payload'], server: ['HTTP_ACCEPT' => 'application/json']);
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->instance('request', $request);
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    config(['database.default' => 'admin_payment_test', 'database.connections.admin_payment_test' => $connection]);
    Queue::fake();
    if (in_array($input['operation'], ['combine', 'credit-home', 'credit-openapi'], true)) {
        $jwt = ClientJwt::encode(['userinfo' => ['id' => 7, 'is_api' => 1, 'username' => 'fixture-client']]);
        Cache::put('client_user_login_token_'.$jwt, 7, 60);
        $request->headers->set('Authorization', 'Bearer '.$jwt);
    } else {
        session(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }
    DB::statement('SET SESSION innodb_lock_wait_timeout = 20');
    echo json_encode(['thread' => (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id,
        'provenance' => app(\App\Services\Billing\Core\CreditLedger::class)->hasProvenance()], JSON_THROW_ON_ERROR)."\n";
    flush();

    if (isset($input['pause_before'])) {
        DB::connection()->beforeExecuting(static function (string $sql) use ($input): void {
            static $paused = false;
            if ($paused || !str_starts_with(strtolower($sql), $input['pause_before'])) {
                return;
            }
            $paused = true;
            echo "paused\n";
            flush();
            if (trim((string) fgets(STDIN)) !== 'resume') {
                throw new RuntimeException('Test did not release the billing worker.');
            }
        });
    }

    if ($input['operation'] === 'fulfill') {
        try {
            (new \App\Jobs\InvoicePaidJob(['invoiceid' => 71, 'email' => false]))->handle();
            $status = 200;
        } catch (\App\Services\Logic\InvoiceFulfillmentBusy) {
            $status = 409;
        }
        echo json_encode(['http' => 200, 'status' => $status], JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }

    if ($input['operation'] === 'recharge') {
        $context = new \App\Services\Billing\Core\InvoiceContext(new \App\Services\Logic\Invoices(),
            ['credit_log' => static fn (...$arguments) => credit_log(...$arguments)]);
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($context))->postRecharge(
            (int) $input['payload']['id'], 7, '5.25', '', (int) $input['payload']['occurrence']);
        echo json_encode(['http' => 200, 'status' => 200], JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }

    if ($input['operation'] === 'gateway') {
        $booked = (new OrderController())->orderPayHandle($input['payload']);
        echo json_encode(['http' => 200, 'status' => $booked ? 200 : 400], JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }

    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    echo json_encode(['http' => $response->getStatusCode(), 'status' => $body['status'] ?? null, 'msg' => $body['msg'] ?? null], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error);
    exit(1);
}
