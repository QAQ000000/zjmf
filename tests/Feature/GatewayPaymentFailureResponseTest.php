<?php

namespace Tests\Feature;

use gateways\response_fixture\ResponseFixturePlugin;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class GatewayPaymentFailureResponseTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32))]);
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'host', 'products',
            'invoices', 'invoice_items', 'accounts', 'credit', 'certifi_log', 'customfields',
            'customfieldsvalues', 'activity_log', 'nav_group', 'orders', 'user', 'option',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'gateway-response-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1, 'credit' => '6.25']);
        DB::table('invoices')->insert([
            'id' => 101, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'type' => 'recharge',
            'subtotal' => '18.25', 'total' => '18.25', 'payment' => 'ResponseFixture',
        ]);
        DB::table('plugin')->insert(['name' => 'ResponseFixture', 'title' => 'Synthetic gateway', 'module' => 'gateways', 'status' => 1]);
        ResponseFixturePlugin::$response = ['type' => 'html', 'data' => '<form>Synthetic payment</form>'];
        ResponseFixturePlugin::$throwTypeError = false;
        ResponseFixturePlugin::$calls = [];
        $this->withoutExceptionHandling();
        $this->withHeaders(['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Fixture client'])]);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    public static function paymentPaths(): array
    {
        return [['/start_pay', 406], ['/openapi/pay', 400]];
    }

    #[DataProvider('paymentPaths')]
    public function test_missing_gateway_returns_a_business_error_before_changing_the_payment(string $path, int $status): void
    {
        DB::table('plugin')->update(['name' => 'MissingResponseFixture']);
        $this->postJson($path, ['invoiceid' => 101])->assertOk()->assertJsonPath('status', $status);
        $this->assertDatabaseHas('invoices', ['id' => 101, 'suffix' => 0, 'payment' => 'ResponseFixture']);
        $this->assertSame([], ResponseFixturePlugin::$calls);
        $this->assertNoSettlement();
    }

    public static function gatewayFailures(): iterable
    {
        foreach (self::paymentPaths() as [$path, $status]) {
            yield $path.' message only' => [$path, $status, ['status' => 400, 'msg' => 'Synthetic rejection'], 'Synthetic rejection'];
            yield $path.' error only' => [$path, $status, ['error' => 'Synthetic error'], 'Synthetic error'];
            yield $path.' empty array' => [$path, $status, [], ''];
            yield $path.' no response' => [$path, $status, null, ''];
        }
    }

    #[DataProvider('gatewayFailures')]
    public function test_rejected_gateway_response_keeps_its_message_without_an_array_warning(string $path, int $status, mixed $response, string $message): void
    {
        ResponseFixturePlugin::$response = $response;
        $this->postJson($path, ['invoiceid' => 101])->assertOk()->assertJsonPath('status', $status)
            ->assertSee($message);
        $this->assertCount(1, ResponseFixturePlugin::$calls);
        $this->assertNoSettlement();
    }

    #[DataProvider('paymentPaths')]
    public function test_gateway_type_error_returns_a_business_error(string $path, int $status): void
    {
        ResponseFixturePlugin::$throwTypeError = true;
        $this->postJson($path, ['invoiceid' => 101])->assertOk()->assertJsonPath('status', $status)
            ->assertJsonPath('msg', 'Synthetic gateway type error');
        $this->assertNoSettlement();
    }

    public function test_openapi_keeps_the_message_when_the_gateway_returns_an_empty_error(): void
    {
        ResponseFixturePlugin::$response = ['error' => '', 'msg' => 'Synthetic rejection'];
        $this->postJson('/openapi/pay', ['invoiceid' => 101])->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', 'Payment interface configuration error! or Synthetic rejection');
        $this->assertNoSettlement();
    }

    #[DataProvider('paymentPaths')]
    public function test_missing_currency_returns_the_conversion_error_without_an_array_warning(string $path, int $status): void
    {
        DB::table('currencies')->delete();
        $response = $this->postJson($path, ['invoiceid' => 101])->assertOk()->assertJsonPath('status', $status);
        $this->assertStringContainsString('支付币种或汇率不可用', $response->json('msg'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'suffix' => 0]);
        $this->assertSame([], ResponseFixturePlugin::$calls);
        $this->assertNoSettlement();
    }

    #[DataProvider('paymentPaths')]
    public function test_successful_gateway_response_keeps_the_existing_payment_contract(string $path, int $failureStatus): void
    {
        $this->postJson($path, ['invoiceid' => 101])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.pay_html', ResponseFixturePlugin::$response);
        $this->assertCount(1, ResponseFixturePlugin::$calls);
        $this->assertSame('18.25', ResponseFixturePlugin::$calls[0]['total_fee']);
        $this->assertNoSettlement();
    }

    private function assertNoSettlement(): void
    {
        $this->assertDatabaseHas('invoices', ['id' => 101, 'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'total' => '18.25']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '6.25']);
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseEmpty('accounts');
    }
}

namespace gateways\response_fixture;

final class ResponseFixturePlugin
{
    public static mixed $response;
    public static bool $throwTypeError = false;
    public static array $calls = [];

    public function responseFixtureHandle(array $request): mixed
    {
        self::$calls[] = $request;
        if (self::$throwTypeError) {
            throw new \TypeError('Synthetic gateway type error');
        }
        return self::$response;
    }
}
