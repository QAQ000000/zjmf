<?php

namespace Tests\Support;

use App\Http\Controllers\Home\OrderController;
use gateways\ali_pay\lib\AlipayTradeService;
use gateways\wx_pay\lib\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

trait GatewayReceiptAndRefundFixture
{
    private function recordReceipt(string $amount, string $id = 'gateway-fixture', string $currency = 'CNY', string $gateway = 'AliPay'): bool
    {
        return (new OrderController())->orderPayHandle([
            'invoice_id' => 101, 'amount_in' => $amount, 'trans_id' => $id,
            'currency' => $currency, 'payment' => $gateway, 'paid_time' => '2026-11-28 13:00:00',
        ]);
    }

    private function sendCallback(string $plugin, array $query, array $form, string $action = 'notifyHandle'): TestResponse
    {
        $previousGet = $_GET;
        $previousPost = $_POST;
        $_GET = $query;
        $_POST = $form;
        try {
            return $this->post('/gateway/'.$plugin.'/index/'.$action.'?'.http_build_query($query), $form);
        } finally {
            $_GET = $previousGet;
            $_POST = $previousPost;
        }
    }

    private function prepareGatewayCallback(string $plugin, string $name): array
    {
        [$configuration, $query, $form] = match ($plugin) {
            'ali_pay' => $this->alipayCallbackFixture(),
            'wx_pay' => $this->wechatCallbackFixture(),
            'hpj_alipay_pay', 'hpj_wechat_pay' => $this->xunhupayCallbackFixture(),
            default => $this->epayCallbackFixture($plugin),
        };
        $this->configureGatewayCallback($name, $configuration);

        return [$query, $form];
    }

    private function configureGatewayCallback(string $name, array $configuration): void
    {
        Schema::create('plugin', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('module');
            $table->integer('status');
            $table->text('config');
        });
        DB::table('plugin')->insert([
            'name' => $name, 'module' => 'gateways', 'status' => 1, 'config' => json_encode($configuration),
        ]);
        (require database_path('migrations/2026_11_28_000002_create_laravel_jobs_table.php'))->up();
        config(['queue.default' => 'database', 'return_url' => '/clientarea']);
        DB::table('invoices')->where('id', 101)->update(['payment' => $name]);
    }

    private function assertCallbackAcknowledgement(TestResponse $response, string $plugin, bool $booked): void
    {
        $response->assertOk();
        if ($plugin === 'wx_pay') {
            $xml = simplexml_load_string($response->getContent());
            $this->assertSame($booked ? 'SUCCESS' : 'FAIL', (string) $xml->return_code);
        } else {
            $response->assertContent($booked ? 'success' : 'fail');
        }
    }

    private function epayCallbackFixture(string $plugin): array
    {
        $configuration = [
            'pid' => 'synthetic-merchant',
            'key' => 'synthetic-epay-key',
            'apiurl' => 'https://epay.example.invalid/',
        ];
        $core = 'gateways\\'.$plugin.'\\lib\\EpayCore';
        $url = (new $core($configuration))->getPayLink([
            'pid' => $configuration['pid'], 'out_trade_no' => '101', 'trade_no' => 'gateway-callback-fixture',
            'trade_status' => 'TRADE_SUCCESS', 'money' => '110.00',
        ]);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return [$configuration, $query, []];
    }

    private function xunhupayCallbackFixture(): array
    {
        $configuration = ['api_key' => 'synthetic-app-id', 'secret_key' => 'synthetic-xunhupay-key'];
        $form = [
            'status' => 'OD', 'total_fee' => '110.00', 'trade_order_id' => '101',
            'transaction_id' => 'gateway-callback-fixture',
        ];
        $form['hash'] = md5(http_build_query($form).$configuration['secret_key']);

        return [$configuration, [], $form];
    }

    private function alipayCallbackFixture(array $overrides = []): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $public = str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n"], '', openssl_pkey_get_details($key)['key']);
        $configuration = [
            'app_id' => 'synthetic-app-id',
            'alipay_public_key' => $public,
            'merchant_private_key' => 'unused-by-verification',
            'product_pc' => 0, 'product_wap' => 0, 'product_qr' => 0,
        ];
        $form = array_replace([
            'app_id' => $configuration['app_id'], 'trade_status' => 'TRADE_SUCCESS',
            'gmt_payment' => '2026-11-28 13:00:00', 'out_trade_no' => '101',
            'total_amount' => '110.00', 'trade_no' => 'gateway-callback-fixture',
        ], $overrides);
        ksort($form);
        $plain = urldecode(http_build_query($form, '', '&', PHP_QUERY_RFC3986));
        $this->assertTrue(openssl_sign($plain, $signature, $key, OPENSSL_ALGO_SHA256));
        $form['sign_type'] = 'RSA2';
        $form['sign'] = base64_encode($signature);
        $this->app->bind(AlipayTradeService::class, function ($app, array $arguments) {
            return new class($arguments['config']) extends AlipayTradeService
            {
                public function queryResult($trade_no = null, $out_trade_no = null)
                {
                    return $trade_no === 'gateway-callback-fixture';
                }
            };
        });

        return [$configuration, [], $form];
    }

    private function wechatCallbackFixture(): array
    {
        cache()->put('wxjspay_101', ['fixture' => 'pending'], 60);
        $this->app->bind(PaymentService::class, function () {
            return new class extends PaymentService
            {
                public function __construct() {}

                public function notify()
                {
                    return [
                        'out_trade_no' => '20261128101', 'transaction_id' => 'gateway-callback-fixture',
                        'total_fee' => '11000', 'time_end' => '20261128130000',
                    ];
                }
            };
        });

        return [[
            'AppId' => 'synthetic-app-id', 'MerchantId' => 'synthetic-merchant',
            'Key' => 'synthetic-wechat-key', 'AppSecret' => 'synthetic-app-secret',
            'ProductNative' => 0, 'ProductJsapi' => 0, 'ProductWap' => 0,
        ], [], []];
    }

    private function markInvoicePaid(): void
    {
        DB::table('invoices')->where('id', 101)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
    }

    private function refund(string $method, ?string $amount = null, string $type = 'addascredit'): TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/clients_services/refund', [
                'hid' => 8, 'refund_method' => $method, 'refund_type' => $type, 'amount' => $amount,
            ]);
    }

    private function createLedgerTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('options', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale', 'cat_ownerless', 'last_login_time', 'last_act_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('user_token', function (Blueprint $table) {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('username');
            $table->integer('currency');
            $table->decimal('credit', 12, 2)->default(0);
            $table->string('defaultgateway')->default('AliPay');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 5)->default(1);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->string('type');
            $table->decimal('subtotal', 10, 2);
            $table->decimal('total', 10, 2);
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('status')->default('Unpaid');
            $table->string('payment_status')->default('');
            $table->string('payment')->default('');
            foreach (['create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time', 'is_delete', 'suffix'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('invoice_id');
            $table->string('type');
            $table->integer('rel_id');
            $table->decimal('amount', 10, 2);
            $table->integer('delete_time')->default(0);
            $table->string('payment')->default('');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('regdate');
            $table->integer('nextduedate');
        });
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'create_time', 'pay_time', 'invoice_id', 'refund', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['currency', 'gateway', 'description', 'trans_id'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['amount_in', 'amount_out', 'fees'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
            $table->decimal('rate', 10, 5)->default(0);
        });
        Schema::create('credit', function (Blueprint $table) {
            $table->id();
            $table->integer('uid');
            $table->integer('relid')->default(0);
            $table->string('description');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 12, 2)->default(0);
            $table->integer('create_time')->default(0);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->nullable();
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->id();
            $table->string('sessionid');
        });
    }
}
