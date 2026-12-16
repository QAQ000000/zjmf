<?php

namespace Tests\Feature;

use gateways\wx_pay\WxPayPlugin;
use gateways\wx_pay\lib\PaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class WechatPayNotificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('name');
            $table->text('config')->nullable();
        });
    }

    public static function missingConfigurations(): iterable
    {
        yield 'no plugin row' => [null];
        yield 'JSON null' => ['null'];
        yield 'malformed JSON' => ['{'];
        yield 'empty configuration' => ['{}'];
        yield 'missing merchant key' => ['{"AppId":"fixture-app","MerchantId":"fixture-merchant"}'];
        yield 'whitespace merchant key' => ['{"AppId":"fixture-app","MerchantId":"fixture-merchant","Key":" "}'];
    }

    public function test_payment_start_reports_missing_merchant_configuration(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(WxPayPlugin::CONFIG_ERROR);
        (new WxPayPlugin())->WxPayHandle([]);
    }

    public function test_jsapi_requires_a_secret_before_creating_a_payment_link(): void
    {
        DB::table('plugin')->insert(['name' => 'WxPay', 'config' => json_encode([
            'AppId' => 'fixture-app', 'MerchantId' => 'fixture-merchant', 'Key' => 'fixture-key', 'ProductJsapi' => 1,
        ], JSON_THROW_ON_ERROR)]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(WxPayPlugin::CONFIG_ERROR);
        (new WxPayPlugin())->WxPayHandle([]);
    }

    public function test_cached_jsapi_order_renders_configuration_error_when_configuration_is_removed(): void
    {
        cache()->put('wxjspay_fixture', ['out_trade_no' => 'fixture'], 60);
        $this->get('/gateway/wx_pay/index/jsapipay?orderid=fixture')->assertOk()->assertSee(WxPayPlugin::CONFIG_ERROR);
    }

    #[DataProvider('missingConfigurations')]
    public function test_unconfigured_callback_returns_failure_without_constructing_the_payment_service(?string $config): void
    {
        if ($config !== null) {
            DB::table('plugin')->insert(['name' => 'WxPay', 'config' => $config]);
        }
        $constructed = false;
        $this->app->bind(PaymentService::class, function () use (&$constructed): never {
            $constructed = true;
            throw new \LogicException('Unexpected payment service construction');
        });

        $this->assertNotificationFailed('<xml/>');
        $this->assertFalse($constructed);
    }

    public function test_configured_callback_still_requires_a_valid_signature_before_order_query(): void
    {
        DB::table('plugin')->insert(['name' => 'WxPay', 'config' => json_encode([
            'AppId' => 'fixture-app', 'MerchantId' => 'fixture-merchant', 'Key' => 'fixture-key',
        ], JSON_THROW_ON_ERROR)]);
        $service = null;
        $this->app->bind(PaymentService::class, function ($app, array $arguments) use (&$service): PaymentService {
            return $service = new class($arguments['config']) extends PaymentService
            {
                public array $queried = [];

                public function orderQueryResult($transaction_id)
                {
                    $this->queried[] = $transaction_id;
                    return false;
                }
            };
        });
        $xml = '<xml><return_code>SUCCESS</return_code><transaction_id>fixture-transaction</transaction_id><sign>%s</sign></xml>';
        $this->assertNotificationFailed(sprintf($xml, 'invalid-signature'));
        $this->assertSame([], $service->queried);
        $signed = strtoupper(md5('return_code=SUCCESS&transaction_id=fixture-transaction&key=fixture-key'));
        $this->assertNotificationFailed(sprintf($xml, $signed));
        $this->assertSame(['fixture-transaction'], $service->queried);
    }

    private function assertNotificationFailed(string $body): void
    {
        $response = $this->call('POST', '/gateway/wx_pay/index/notifyHandle', [], [], [], [
            'CONTENT_TYPE' => 'application/xml',
        ], $body)->assertOk();
        $xml = simplexml_load_string($response->getContent());
        $this->assertSame('FAIL', (string) $xml->return_code);
        $this->assertSame('PAYMENT_NOT_RECORDED', (string) $xml->return_msg);
    }
}
