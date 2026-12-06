<?php

use app\admin\command\Cron;
use App\Http\Controllers\OpenApi\AffiliateController;
use App\Services\Logic\AffiliateCommissionSettlement;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function sendEvent(string $event, array $data = []): void
{
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

try {
    $connection = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $socket = preg_match('/^zjmf_aff_test_[a-f0-9]{16}$/D', $connection['database'] ?? '')
        && @filetype($connection['unix_socket'] ?? '') === 'socket';
    $runner = getenv('ZJMF_TEST_MYSQL') === '1'
        && preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $connection['database'] ?? '')
        && ($connection['host'] ?? null) === (getenv('ZJMF_TEST_MYSQL_HOST') ?: '127.0.0.1')
        && (string) ($connection['port'] ?? '') === (getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357')
        && ($connection['username'] ?? null) === (getenv('ZJMF_TEST_MYSQL_USER') ?: 'zjmf_tests')
        && empty($connection['unix_socket']);
    if (($connection['driver'] ?? '') !== 'mysql' || ($connection['prefix'] ?? '') !== 'shd_'
        || ($connection['strict'] ?? false) !== true || (! $socket && ! $runner)) {
        throw new RuntimeException('The worker requires an explicitly enabled disposable MySQL test connection.');
    }

    $_SERVER['REMOTE_ADDR'] = '0.0.0.0';
    unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP']);
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'affiliate_mysql_test', 'database.connections.affiliate_mysql_test' => $connection]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
    $thread = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;

    $result = [];
    if (in_array($argv[1], ['openapi', 'refund_hold'], true)) {
        DB::beginTransaction();
        DB::table('affiliates')->where('id', 1)->lockForUpdate()->first();
        if ($argv[1] === 'openapi') {
            $controller = (new ReflectionClass(AffiliateController::class))->newInstanceWithoutConstructor();
            $controller->updateCommission(7, [8], []);
        } else {
            app(AffiliateCommissionSettlement::class)->reconcileRefunds(101);
        }
        sendEvent('held', [
            'thread' => $thread,
            'confirmed' => DB::table('invoices')->where('is_aff', 1)->orderBy('id')->pluck('id')->all(),
        ]);
        if (trim((string) fgets(STDIN)) !== 'commit') {
            throw new RuntimeException('The test did not release the OpenAPI transaction.');
        }
        DB::commit();
    } elseif ($argv[1] === 'cron') {
        sendEvent('started', ['thread' => $thread]);
        (new Cron)->updateCommission();
    } elseif ($argv[1] === 'refund') {
        sendEvent('started', ['thread' => $thread]);
        app(AffiliateCommissionSettlement::class)->reconcileRefunds(101);
    } elseif ($argv[1] === 'withdrawal') {
        $key = str_repeat('affiliate-mysql-test', 3);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'synthetic-affiliate'],
            'nbf' => time() - 10, 'exp' => time() + 60, 'ip' => '127.0.0.1',
        ], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $request = Request::create('/openapi/affiliates/withdraw', 'POST', server: [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'JWT '.$token, 'REMOTE_ADDR' => '127.0.0.1',
        ], content: '{"num":"55.25"}');
        sendEvent('started', ['thread' => $thread]);
        $http = $app->make(HttpKernel::class);
        $response = $http->handle($request);
        $http->terminate($request, $response);
        $body = json_decode((string) $response->getContent(), true);
        $result = [
            'http_status' => $response->getStatusCode(), 'withdrawal_status' => $body['status'] ?? null,
            'message' => $body['msg'] ?? '',
        ];
    } else {
        throw new InvalidArgumentException('Unknown affiliate test worker.');
    }
    sendEvent('done', $result);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
