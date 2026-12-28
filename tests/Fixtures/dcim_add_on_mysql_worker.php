<?php

use App\Jobs\InvoicePaidJob;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\DcimCloud;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

function sendEvent(string $event, array $data = []): void
{
    fwrite(STDOUT, json_encode(['event' => $event] + $data, JSON_THROW_ON_ERROR)."\n");
    fflush(STDOUT);
}

try {
    $input = json_decode((string) fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $connection = $input['connection'];
    if (getenv('ZJMF_TEST_MYSQL') !== '1' || !preg_match('/^zjmf_test_[a-f0-9]{24}$/D', $connection['database'])
        || $connection['host'] !== getenv('DB_HOST') || (string) $connection['port'] !== getenv('DB_PORT')) {
        throw new RuntimeException('The worker requires the isolated MySQL test connection.');
    }

    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    unset($_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CLIENT_IP']);
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['database.default' => 'dcim_add_on_mysql_test', 'database.connections.dcim_add_on_mysql_test' => $connection]);
    DB::statement('SET SESSION innodb_lock_wait_timeout = 20');
    $thread = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;

    $transport = new class extends LegacyHttpClient
    {
        public array $calls = [];

        public function request($url, $data = [], $timeout = 30, $request = 'POST', $header = []): array
        {
            if (!str_starts_with($url, 'https://supplier.example.invalid/') || $request !== 'POST') {
                throw new RuntimeException('Unexpected external request in the DCIM fixture.');
            }
            if (str_ends_with($url, '/dcim/buy_reinstall_times')) {
                $this->calls[] = ['operation' => 'buy', 'data' => $data];

                return ['status' => 200, 'data' => ['invoiceid' => 501]];
            }
            if (str_ends_with($url, '/apply_credit')) {
                $this->calls[] = ['operation' => 'pay', 'data' => $data];

                return ['status' => 1001];
            }

            throw new RuntimeException('Unexpected supplier route in the DCIM fixture.');
        }
    };
    $app->instance(LegacyHttpClient::class, $transport);

    $cloud = new class extends DcimCloud
    {
        public array $calls = [];

        public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
        {
            if ($action !== '/clouds/91/reinstall' || $request !== 'PUT') {
                throw new RuntimeException('Unexpected cloud route in the DCIM fixture.');
            }
            $this->calls[] = ['operation' => 'reinstall', 'data' => $data];

            return ['status' => 'success'];
        }
    };
    $app->instance(DcimCloud::class, $cloud);

    $mode = $argv[1];
    if ($mode === 'deliver') {
        Cache::put('zjmf_finance_jwt_1', 'synthetic-supplier-session', 60);
        sendEvent('started', ['thread' => $thread]);
        try {
            (new InvoicePaidJob(['invoiceid' => $input['invoice_id'], 'email' => false]))->handle();
            $busy = false;
        } catch (\App\Services\Logic\InvoiceFulfillmentBusy) {
            $busy = true;
        }
        sendEvent('done', ['calls' => $transport->calls, 'busy' => $busy]);
        exit(0);
    }

    $server = [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1',
    ];
    $cookies = [];
    if (in_array($mode, ['home', 'openapi', 'reinstall-home', 'reinstall-openapi', 'reinstall-execute-home', 'reinstall-execute-openapi'], true)) {
        $key = str_repeat('dcim-add-on-mysql-test', 2);
        $uid = $input['uid'];
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'is_api' => 1, 'username' => 'fixture-buyer']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);
        $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        $hostPrefix = '/openapi/hosts/'.$input['host_id'].'/module/';
        $path = match ($mode) {
            'home' => '/dcim/buy_flow_packet',
            'openapi' => $hostPrefix.'flow_packet_buy',
            'reinstall-home' => '/dcim/buy_reinstall_times',
            'reinstall-openapi' => $hostPrefix.'reinstall_buy',
            'reinstall-execute-home' => '/provision/default',
            'reinstall-execute-openapi' => $hostPrefix.'reinstall',
        };
        $method = $mode === 'reinstall-execute-openapi' ? 'PUT' : 'POST';
        $body = match ($mode) {
            'reinstall-execute-home' => ['id' => $input['host_id'], 'func' => 'reinstall', 'os' => 22, 'format_data_disk' => 1],
            'reinstall-execute-openapi' => ['os_id' => 22, 'format_data_disk' => 1],
            default => ['id' => $input['host_id'], 'fid' => 6],
        };
    } elseif ($mode === 'delete') {
        $session = $app['session']->driver();
        $session->start();
        $session->put(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $session->save();
        $name = $session->getName();
        $encrypter = $app['encrypter'];
        $cookies[$name] = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()).$session->getId(), false);
        $path = '/admin/dcim/buy_record';
        $method = 'DELETE';
        $body = ['id' => $input['record_id']];
    } else {
        throw new InvalidArgumentException('Unknown DCIM test worker.');
    }

    $request = Request::create($path, $method, cookies: $cookies, server: $server, content: json_encode($body, JSON_THROW_ON_ERROR));
    sendEvent('started', ['thread' => $thread]);
    $http = $app->make(HttpKernel::class);
    $response = $http->handle($request);
    $http->terminate($request, $response);
    $data = json_decode((string) $response->getContent(), true);
    sendEvent('done', [
        'http' => $response->getStatusCode(), 'status' => $data['status'] ?? null,
        'invoice_id' => $data['data']['invoiceid'] ?? null, 'message' => $data['msg'] ?? '',
        'calls' => $cloud->calls,
    ]);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
