<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\CartController as LegacyCart;
use App\Services\Client\PaymentIntent;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientCommerceApiTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'invoices', 'invoice_items', 'cart_session', 'currencies',
            'products', 'product_groups', 'product_first_groups', 'plugin', 'hook_plugin',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'spa_commerce_test']);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1], ['id' => 8, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1]);
        DB::table('invoices')->insert([
            ['id' => 71, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => 'Unpaid'],
            ['id' => 72, 'uid' => 8, 'status' => 'Paid', 'payment_status' => 'Paid'],
        ]);
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_guest_and_forged_uid_cannot_pay_or_checkout(): void
    {
        $this->postJson('/v1/client/commerce/cart/checkout', ['uid' => 7])->assertJsonPath('status', 405);
        $this->getJson('/v1/client/commerce/invoices/71/status?uid=7')->assertJsonPath('status', 405);
    }

    public function test_contact_without_orders_or_invoices_is_rejected_before_any_writes(): void
    {
        DB::enableQueryLog();
        $this->withToken(createJwt(['id' => 7, 'username' => 'commerce', 'contactid' => 41]))
            ->postJson('/v1/client/commerce/cart/checkout', [])->assertJsonPath('status', 403);
        $this->getJson('/v1/client/commerce/invoices/71/status')->assertJsonPath('status', 403);
        $writes = array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']));
        $this->assertSame([], $writes);
    }

    public static function invalidCheckoutSelections(): iterable
    {
        yield 'absent positions' => [[]];
        yield 'empty positions' => [['positions' => []]];
        yield 'non-array positions' => [['positions' => '0']];
        yield 'negative position' => [['positions' => [-1]]];
        yield 'duplicate positions' => [['positions' => [0, 0]]];
    }

    #[DataProvider('invalidCheckoutSelections')]
    public function test_invalid_selection_cannot_fall_back_to_the_whole_cart(array $input): void
    {
        $this->withToken($this->token())->postJson('/v1/client/commerce/cart/checkout', $input + [
            'revision' => str_repeat('a', 64), 'terms' => true,
            'cart_data' => ['pid' => 123, 'qty' => 1, 'billingcycle' => 'free'],
        ])->assertStatus(400)->assertJsonPath('status', 400);
        $this->assertSame(0, DB::table('cart_session')->count());
    }

    public function test_stale_cart_revision_is_rejected_instead_of_ordering_shifted_positions(): void
    {
        $cart = ['products' => [['pid' => 12, 'qty' => 1, 'billingcycle' => 'free']]];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode($cart)]);
        $this->withToken($this->token())->postJson('/v1/client/commerce/cart/checkout', [
            'positions' => [0], 'revision' => str_repeat('a', 64), 'terms' => true,
        ])->assertStatus(409)->assertJsonPath('status', 409);
        $this->assertSame($cart, json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true));
    }

    public function test_checkout_rejects_partially_stale_positions_without_calling_order_writer(): void
    {
        $cart = ['products' => [['pid' => 12, 'qty' => 1, 'billingcycle' => 'free']]];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode($cart)]);
        $revision = hash_hmac('sha256', json_encode($cart), (string) config('app.key'));
        $this->withToken($this->token())->postJson('/v1/client/commerce/cart/checkout', [
            'positions' => [0, 99], 'revision' => $revision, 'terms' => true,
        ])->assertStatus(409);
    }

    public function test_checkout_passes_only_validated_positions_to_existing_order_writer(): void
    {
        $cart = ['products' => [['pid' => 12, 'qty' => 1, 'billingcycle' => 'free']]];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode($cart)]);
        $legacy = Mockery::mock(LegacyCart::class);
        $legacy->shouldReceive('cartCheckout')->once()->andReturnUsing(function () {
            $this->assertSame([0], request()->input('position'));
            $this->assertNull(request()->input('cart_data'));
            $this->assertSame([0], request()->request->all('position'));
            $this->assertFalse(request()->request->has('cart_data'));
            $this->assertFalse(request()->request->has('uid'));
            $this->assertNull(request()->input('uid'));
            $this->assertNull(request()->input('downstream_url'));
            $this->assertSame(7, request()->attributes->get('uid'));

            return response()->json(['status' => 200, 'data' => ['invoiceid' => 71]]);
        });
        $this->app->instance(LegacyCart::class, $legacy);
        $revision = hash_hmac('sha256', json_encode($cart), (string) config('app.key'));
        $this->withToken($this->token())->postJson('/v1/client/commerce/cart/checkout?uid=8', [
            'positions' => [0], 'revision' => $revision, 'terms' => true, 'payment' => 'fixture',
            'cart_data' => ['pid' => 999], 'uid' => 8, 'downstream_url' => 'https://attacker.invalid',
        ])->assertOk()->assertJsonPath('data.invoiceid', 71);
    }

    public function test_status_never_exposes_another_customers_invoice_and_pending_is_not_failure(): void
    {
        $this->withToken($this->token())->getJson('/v1/client/commerce/invoices/72/status?uid=8')->assertNotFound();
        $this->getJson('/v1/client/commerce/invoices/71/status')->assertOk()->assertJsonPath('data.state', 'pending')->assertJsonPath('data.host_ids', []);
        DB::table('invoices')->where('id', 71)->update(['payment_status' => 'Paid', 'status' => 'Paid']);
        DB::table('invoice_items')->insert(['uid' => 7, 'invoice_id' => 71, 'type' => 'host', 'rel_id' => 100]);
        $this->getJson('/v1/client/commerce/invoices/71/status')->assertOk()->assertJsonPath('data.state', 'paid')->assertJsonPath('data.host_ids', [100]);
    }

    public function test_missing_product_and_invalid_cart_position_return_json_instead_of_php_warnings(): void
    {
        $this->getJson('/v1/client/commerce/products/999/configuration')->assertNotFound()->assertJsonPath('status', 404);
        $this->getJson('/v1/client/commerce/cart/items/999')->assertNotFound()->assertJsonPath('status', 404);
    }

    public static function unsafePaymentRedirects(): iterable
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', '//example.invalid', 'https://user:pass@example.invalid', "https://example.invalid/\nLocation:x"] as $url) {
            yield $url => [$url];
        }
    }

    #[DataProvider('unsafePaymentRedirects')]
    public function test_gateway_redirects_reject_executable_or_ambiguous_urls(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(PaymentIntent::class)->fromGateway(['data' => [['type' => 'jump', 'data' => $url]]]);
    }

    public function test_gateway_outputs_keep_qr_data_and_isolate_html_as_a_document(): void
    {
        $intent = app(PaymentIntent::class);
        $this->assertSame(['type' => 'redirect', 'url' => 'https://pay.example.test/order?a=1'], $intent->fromGateway(['data' => [['type' => 'jump', 'data' => 'https://pay.example.test/order?a=1']]]));
        $this->assertSame(['type' => 'qr', 'value' => 'weixin://wxpay/bizpayurl?pr=sample'], $intent->fromGateway(['type' => 'url', 'data' => 'weixin://wxpay/bizpayurl?pr=sample']));
        $this->assertSame(['type' => 'document', 'document' => '<form action="https://pay.example.test"></form>'], $intent->fromGateway(['type' => 'html', 'data' => '<form action="https://pay.example.test"></form>']));
    }

    public function test_invoice_exposes_an_owned_credit_summary_without_any_online_gateway_or_payment_call(): void
    {
        DB::table('configuration')->insert([['setting' => 'credit_limit', 'value' => '1'], ['setting' => 'shd_credit_limit', 'value' => '1']]);
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => 100, 'api_password' => 'not-financial-data']);
        DB::table('invoices')->insert(array_map(static fn ($row) => $row + ['use_credit_limit' => 0, 'type' => 'product', 'is_delete' => 0], [
            ['id' => 73, 'uid' => 7, 'total' => 20, 'status' => 'Paid', 'use_credit_limit' => 1],
            ['id' => 74, 'uid' => 7, 'total' => 15, 'status' => 'Unpaid', 'type' => 'credit_limit'],
            ['id' => 75, 'uid' => 8, 'total' => 999, 'status' => 'Paid', 'use_credit_limit' => 1],
            ['id' => 76, 'uid' => 7, 'total' => 500, 'status' => 'Paid', 'use_credit_limit' => 1, 'is_delete' => 1],
        ]));
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->mock(Email::class)->shouldNotReceive('sendEmailBase');
        $this->mock(Sms::class)->shouldNotReceive('sendSms');
        DB::enableQueryLog();
        $response = $this->withToken($this->token())->getJson('/v1/client/commerce/invoices/71')->assertOk()
            ->assertJsonPath('data.gateway_list', [])->assertJsonPath('data.client', ['is_open_credit_limit' => 1, 'credit_limit_balance' => '65.00']);
        $this->assertStringNotContainsString('not-financial-data', $response->getContent());
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']))));
    }

    public function test_disabled_system_or_client_credit_is_not_offered_without_a_gateway(): void
    {
        DB::table('configuration')->insert([['setting' => 'credit_limit', 'value' => '1'], ['setting' => 'shd_credit_limit', 'value' => '1']]);
        $this->withToken($this->token())->getJson('/v1/client/commerce/invoices/71')->assertOk()
            ->assertJsonPath('data.client', ['is_open_credit_limit' => 0, 'credit_limit_balance' => '0.00']);
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => 100]);
        DB::table('configuration')->where('setting', 'shd_credit_limit')->update(['value' => '0']);
        $this->getJson('/v1/client/commerce/invoices/71')->assertOk()
            ->assertJsonPath('data.client.is_open_credit_limit', 0);
        DB::table('configuration')->where('setting', 'shd_credit_limit')->update(['value' => '1']);
        DB::table('configuration')->where('setting', 'credit_limit')->update(['value' => '0']);
        $this->getJson('/v1/client/commerce/invoices/71')->assertOk()->assertJsonPath('data.client.is_open_credit_limit', 0);
    }

    private function token(): string
    {
        return createJwt(['id' => 7, 'username' => 'commerce', 'contactid' => 0]);
    }
}
