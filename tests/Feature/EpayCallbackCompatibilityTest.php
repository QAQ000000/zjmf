<?php

namespace Tests\Feature;

use gateways\epay_alipay\lib\EpayCore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EpayCallbackCompatibilityTest extends TestCase
{
    private const CONFIG = [
        'pid' => 'synthetic-merchant',
        'key' => 'synthetic-epay-key-do-not-use',
        'apiurl' => 'https://epay.example.invalid/',
    ];

    private array $originalGet;
    private array $originalPost;

    protected function setUp(): void
    {
        // Each test runs in its own process: no real invoice processing can run.
        if ($this->name() !== 'test_the_real_legacy_payment_handler_resolves_to_the_migrated_order_controller') {
            class_alias(EpayCallbackPaymentRecorder::class, 'app\\home\\controller\\OrderController');
        }
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->originalGet = $_GET;
        $this->originalPost = $_POST;
        EpayCallbackPaymentRecorder::$payments = [];

        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('module');
            $table->integer('status');
            $table->text('config');
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('options', function (Blueprint $table) {
            $table->string('option_name');
            $table->text('option_value');
        });
        DB::table('plugin')->insert([
            'name' => 'EpayAlipay', 'module' => 'gateways', 'status' => 1,
            'config' => json_encode(self::CONFIG),
        ]);
        config(['return_url' => '/clientarea']);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalGet)) {
            $_GET = $this->originalGet;
            $_POST = $this->originalPost;
        }
        parent::tearDown();
    }

    public function test_the_real_legacy_payment_handler_resolves_to_the_migrated_order_controller(): void
    {
        $this->assertTrue(class_exists('app\\home\\controller\\OrderController'));
        $legacy = new \ReflectionClass('app\\home\\controller\\OrderController');
        $this->assertSame(\App\Http\Controllers\Home\OrderController::class, $legacy->getName());
        $this->assertInstanceOf(
            \App\Http\Controllers\Home\OrderController::class,
            $legacy->newInstanceWithoutConstructor(),
        );
        $this->assertTrue($legacy->getMethod('orderPayHandle')->isPublic());
    }

    public function test_signed_notify_preserves_query_and_echoes_the_gateway_acknowledgement(): void
    {
        $query = $this->signedQuery();
        $before = time();

        $this->sendCallback('notifyHandle', $query)->assertOk()->assertContent('success');

        $this->assertSame($query, $_GET);
        $this->assertRecordedPayment($before);
    }

    public function test_signed_return_preserves_query_and_redirects_to_the_client_area(): void
    {
        $query = $this->signedQuery();
        $before = time();

        $this->sendCallback('returnHandle', $query)->assertRedirect('/clientarea');

        $this->assertSame($query, $_GET);
        $this->assertRecordedPayment($before);
    }

    public static function invalidSignatures(): array
    {
        return [
            'notify with tampered amount' => ['notifyHandle', false, 'fail'],
            'return with tampered amount' => ['returnHandle', false, '签名验证失败'],
            'notify without signature' => ['notifyHandle', true, 'fail'],
            'return without signature' => ['returnHandle', true, '签名验证失败'],
        ];
    }

    #[DataProvider('invalidSignatures')]
    public function test_invalid_signature_cannot_process_an_invoice(
        string $action, bool $removeSignature, string $expected
    ): void {
        $query = $this->signedQuery();
        if ($removeSignature) {
            unset($query['sign']);
        } else {
            $query['money'] = '99.00';
        }

        $this->sendCallback($action, $query)->assertOk()->assertContent($expected);

        $this->assertSame([], EpayCallbackPaymentRecorder::$payments);
    }

    public function test_a_valid_signature_without_success_status_does_not_process_an_invoice(): void
    {
        $this->sendCallback('notifyHandle', $this->signedQuery('WAIT_BUYER_PAY'))
            ->assertOk()->assertContent('fail');

        $this->assertSame([], EpayCallbackPaymentRecorder::$payments);
    }

    public function test_post_callback_can_reach_the_plugin_with_its_original_query_parameters(): void
    {
        $query = $this->signedQuery();
        $before = time();

        // This SDK signs GET parameters even when a callback is sent with POST.
        $this->sendCallback('notifyHandle', $query, 'POST')->assertOk()->assertContent('success');

        $this->assertSame($query, $_GET);
        $this->assertSame(['transport_marker' => 'synthetic'], $_POST);
        $this->assertRecordedPayment($before);
    }

    private function signedQuery(string $status = 'TRADE_SUCCESS'): array
    {
        $link = (new EpayCore(self::CONFIG))->getPayLink([
            'pid' => self::CONFIG['pid'],
            'trade_no' => 'synthetic-transaction',
            'out_trade_no' => '987654321',
            'type' => 'alipay',
            'name' => '合成测试服务费',
            'money' => '1.00',
            'trade_status' => $status,
        ]);
        parse_str(parse_url($link, PHP_URL_QUERY), $query);

        return $query;
    }

    private function sendCallback(string $action, array $query, string $method = 'GET')
    {
        // Laravel's test client does not populate PHP superglobals like PHP-FPM.
        $_GET = $query;
        $_POST = $method === 'POST' ? ['transport_marker' => 'synthetic'] : [];

        return $this->call($method, '/gateway/epay_alipay/index/'.$action.'?'.http_build_query($query), $_POST);
    }

    private function assertRecordedPayment(int $before): void
    {
        $this->assertCount(1, EpayCallbackPaymentRecorder::$payments);
        $payment = EpayCallbackPaymentRecorder::$payments[0];
        $paidAt = strtotime($payment['paid_time']);
        unset($payment['paid_time']);
        $this->assertSame([
            'invoice_id' => '987654321',
            'trans_id' => 'synthetic-transaction',
            'currency' => 'CNY',
            'payment' => 'EpayAlipay',
            'amount_in' => '1.00',
        ], $payment);
        $this->assertGreaterThanOrEqual($before, $paidAt);
        $this->assertLessThanOrEqual(time(), $paidAt);
    }
}

class EpayCallbackPaymentRecorder
{
    public static array $payments = [];

    public function orderPayHandle(array $payment): bool
    {
        self::$payments[] = $payment;

        return true;
    }
}
