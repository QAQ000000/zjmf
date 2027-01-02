<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Jobs\InvoicePaidJob;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Renew;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\HostDriverDispatcher;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RoundNineRenewalDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private const JWT_KEY = 'round-nine-renewal-isolated-fixture-key';
    private const DUE = 1767225600;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'contacts', 'currencies',
            'host', 'invoice_items', 'invoices', 'nav_group', 'orders', 'pricing',
            'product_config_groups', 'product_config_links', 'products', 'renew_cycle',
            'user', 'user_product_bates', 'user_products', 'cancel_requests', 'plugin',
        ]);
        config(['zjmf.jwt_key' => self::JWT_KEY]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'round-nine-renewal-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        foreach ([7, 8] as $uid) {
            DB::table('clients')->insert(['id' => $uid, 'status' => 1, 'currency' => 1, 'username' => 'Fixture '.$uid]);
        }
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Fixture product', 'api_type' => 'normal', 'pay_method' => 'prepayment',
            'pay_type' => '{"pay_type":"recurring"}', 'cancel_control' => 1,
        ]);
        foreach ([41 => 7, 42 => 8] as $id => $uid) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => $uid, 'productid' => 11, 'billingcycle' => 'monthly',
                'domainstatus' => 'Active', 'amount' => '18.25', 'nextduedate' => self::DUE,
            ]);
        }
        $this->withoutExceptionHandling();
    }

    public static function renewalRoutes(): array
    {
        $routes = [];
        foreach (['openapi'] as $prefix) {
            foreach (['hosts', 'products'] as $kind) {
                $routes[$prefix.' '.$kind] = ['/'.$prefix.'/'.$kind];
            }
        }
        return $routes;
    }

    #[DataProvider('renewalRoutes')]
    public function test_single_renewal_validates_missing_and_wrong_cycle_types_without_creating_invoices(string $route): void
    {
        foreach ([[], ['billingcycle' => ''], ['billingcycle' => []], ['billingcycle' => true], ['billingcycle' => 'invalid']] as $payload) {
            $this->postJson($route.'/41/renew', $payload, $this->identity())
                ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('renew_cycle');
    }

    #[DataProvider('renewalRoutes')]
    public function test_monthly_renewal_without_synthetic_cycle_keys_or_configured_gateways_preserves_amount_and_period(string $route): void
    {
        $response = $this->postJson($route.'/41/renew', ['billingcycle' => 'monthly'], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.payment', '');
        $invoice = DB::table('invoices')->sole();
        $this->assertEquals($invoice->id, $response->json('data.invoiceid'));
        $this->assertSame(7, (int) $invoice->uid);
        $this->assertEquals('18.25', $invoice->total);
        $this->assertSame('Unpaid', $invoice->status);
        $this->assertStringContainsString(date('Y/m/d H', strtotime('+1 month', self::DUE)), DB::table('invoice_items')->sole()->description);
        $this->assertSame('monthly', DB::table('renew_cycle')->sole()->new_cycle);
        $this->assertEquals(self::DUE, DB::table('host')->where('id', 41)->value('nextduedate'));
    }

    #[DataProvider('renewalRoutes')]
    public function test_foreign_or_missing_host_cannot_be_renewed(string $route): void
    {
        foreach ([42, 999] as $host) {
            $this->postJson($route.'/'.$host.'/renew', ['billingcycle' => 'monthly', 'uid' => 8], $this->identity())
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertDatabaseEmpty('invoices');
    }

    #[DataProvider('renewalRoutes')]
    public function test_single_preview_and_submit_reject_a_new_cycle_without_a_price(string $route): void
    {
        $this->getJson($route.'/41/renew?billingcycle=annually', $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->postJson($route.'/41/renew', ['billingcycle' => 'annually'], $this->identity())
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('renew_cycle');
    }

    public function test_missing_option_currency_price_keeps_base_amount_and_free_quote_shape(): void
    {
        $this->createProductEditTables(['host_config_options', 'product_config_options']);
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => 'fixture']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 21, 'option_type' => 1]);
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => 31, 'optionid' => 131, 'qty' => 0]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 18.25],
            ['type' => 'configoptions', 'relid' => 131, 'currency' => 2, 'monthly' => 87],
        ]);

        $renew = new Renew();
        $this->assertSame(['price_cycle' => '18.25', 'price_sale_cycle' => '0.00'], $renew->calculatedPrice(41, 'monthly', 1));
        $this->assertSame(['price_cycle' => '0.00', 'price_sale_cycle' => '0.00'], $renew->calculatedPrice(41, 'free', 1));
        $this->assertSame(['price_cycle' => '0.00', 'price_sale_cycle' => '0.00'], $renew->calculatedPrice(41, '', 1));
        $this->assertSame(0.0, $renew->calculatedPrice(41, 'free'));
    }

    #[DataProvider('renewalRoutes')]
    public function test_batch_requires_positive_ids_and_a_cycle_for_every_owned_host(string $route): void
    {
        foreach ([[], ['ids' => []], ['ids' => [[41]], 'billingcycles' => [41 => 'monthly']],
            ['ids' => [41]], ['ids' => [41], 'billingcycles' => 'monthly'],
            ['ids' => [41], 'billingcycles' => [41 => []]], ['ids' => [41], 'billingcycles' => [42 => 'monthly']],
            ['ids' => [41, 42], 'billingcycles' => [41 => 'monthly', 42 => 'monthly']]] as $payload) {
            $this->postJson($route.'/renew/batch', $payload, $this->identity())
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->assertDatabaseEmpty('invoices');
        $this->assertSame(0, DB::connection()->transactionLevel());
    }

    #[DataProvider('renewalRoutes')]
    public function test_valid_batch_with_no_gateway_keeps_invoice_contract(string $route): void
    {
        $this->postJson($route.'/renew/batch', ['ids' => [41], 'billingcycles' => [41 => 'monthly']], $this->identity())
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.payment', '')
            ->assertJsonStructure(['data' => ['invoice_id']]);
        $this->assertEquals('18.25', DB::table('invoices')->sole()->total);
        $this->assertSame(0, DB::connection()->transactionLevel());
    }

    #[DataProvider('renewalRoutes')]
    public function test_auto_renew_requires_an_explicit_boolean_integer_and_preserves_ownership(string $route): void
    {
        foreach ([[], ['initiative_renew' => []], ['initiative_renew' => 2], ['initiative_renew' => true]] as $payload) {
            $this->putJson($route.'/41/renew', $payload, $this->identity())
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->putJson($route.'/42/renew', ['initiative_renew' => 1, 'uid' => 8], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->putJson($route.'/41/renew', ['initiative_renew' => '1'], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(1, DB::table('host')->where('id', 41)->value('initiative_renew'));
        $this->assertEquals(0, DB::table('host')->where('id', 42)->value('initiative_renew'));
    }

    public static function prefixes(): array
    {
        return [['openapi']];
    }

    #[DataProvider('prefixes')]
    public function test_cancellation_validates_type_and_reason_without_creating_requests(string $prefix): void
    {
        foreach ([[], ['type' => 'Immediate'], ['type' => []], ['type' => 'Immediate', 'reason' => []],
            ['type' => 'Immediate', 'reason' => ' ']] as $payload) {
            $this->postJson('/'.$prefix.'/hosts/41/cancel', $payload, $this->identity())
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->postJson('/'.$prefix.'/hosts/42/cancel', ['type' => 'Immediate', 'reason' => 'Fixture', 'uid' => 8], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('cancel_requests');
    }

    #[DataProvider('prefixes')]
    public function test_valid_cancellation_still_creates_the_owned_request(string $prefix): void
    {
        $this->postJson('/'.$prefix.'/hosts/41/cancel', ['type' => 'Endofbilling', 'reason' => 'Fixture cancellation'], $this->identity())
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('cancel_requests', ['relid' => 41, 'type' => 'Endofbilling', 'reason' => 'Fixture cancellation']);
    }

    public static function timedConfigurations(): array
    {
        return [
            'hour missing length' => ['hour', '{"pay_type":"hour"}', false, 0],
            'day missing length' => ['day', '{"pay_type":"day"}', false, 0],
            'hour wrong length type' => ['hour', '{"pay_type":"hour","pay_hour_cycle":[]}', false, 0],
            'day zero length' => ['day', '{"pay_type":"day","pay_day_cycle":0}', false, 0],
            'hour negative length' => ['hour', '{"pay_type":"hour","pay_hour_cycle":-1}', false, 0],
            'hour valid length' => ['hour', '{"pay_type":"hour","pay_hour_cycle":"3"}', true, 10800],
            'day valid length' => ['day', '{"pay_type":"day","pay_day_cycle":2}', true, 172800],
            'malformed pay type' => ['monthly', 'broken json', false, 0],
            'scalar pay type' => ['monthly', '1', false, 0],
        ];
    }

    #[DataProvider('timedConfigurations')]
    public function test_renewal_dates_require_valid_hour_or_day_configuration(string $cycle, string $configuration, bool $success, int $seconds): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => $configuration]);
        DB::table('host')->where('id', 41)->update(['billingcycle' => $cycle]);
        $response = $this->postJson('/openapi/hosts/41/renew', ['billingcycle' => $cycle], $this->identity())
            ->assertOk()->assertJsonPath('status', $success ? 200 : 400);
        if ($success) {
            $this->assertStringContainsString(date('Y/m/d H', self::DUE + $seconds), DB::table('invoice_items')->sole()->description);
            $this->assertEquals('18.25', DB::table('invoices')->sole()->total);
        } else {
            $this->assertDatabaseEmpty('invoices');
            $this->assertDatabaseEmpty('renew_cycle');
        }
    }

    public static function renewalSubmissions(): iterable
    {
        foreach (self::renewalRoutes() as $label => [$route]) {
            yield $label.' single' => [$route.'/41/renew', ['billingcycle' => 'monthly'], 200, 'invoiceid', 'host-gateway'];
            yield $label.' duplicate batch' => [
                $route.'/renew/batch', ['ids' => [41, '41'], 'billingcycles' => [41 => 'monthly']],
                1001, 'invoice_id', 'client-gateway',
            ];
        }
    }

    private function setDistinctGateways(): void
    {
        DB::table('host')->where('id', 41)->update(['payment' => 'host-gateway']);
        DB::table('clients')->where('id', 7)->update(['defaultgateway' => 'client-gateway']);
    }

    #[DataProvider('renewalSubmissions')]
    public function test_fully_covered_replacement_keeps_the_invoice_pointer_and_dispatches_once(
        string $route, array $input, int $status, string $invoiceKey, string $gateway
    ): void {
        $this->setDistinctGateways();
        $this->createProductEditTables(['accounts', 'credit']);
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        Queue::fake();
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('invoices')->insert(['id' => 61, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid', 'subtotal' => '24.00', 'total' => '24.00']);
        DB::table('invoice_items')->insert(['invoice_id' => 61, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41, 'amount' => '24.00']);
        DB::table('accounts')->insert(['invoice_id' => 61, 'uid' => 7, 'amount_in' => '18.25']);

        $response = $this->postJson($route, $input, $this->identity())->assertOk()->assertJsonPath('status', $status);
        $invoice = DB::table('invoices')->sole();
        $this->assertNotEquals(61, $invoice->id);
        $this->assertSame('Paid', $invoice->status);
        $this->assertEquals('18.25', $invoice->subtotal);
        $this->assertSame($gateway, $invoice->payment);
        $this->assertEquals($invoice->id, $response->json('data.'.$invoiceKey));
        $response->assertJsonPath('data.payment', $gateway);
        $this->assertEquals($invoice->id, DB::table('invoice_items')->sole()->invoice_id);
        $this->assertDatabaseCount('renew_cycle', 1);
        $this->assertDatabaseEmpty('credit');
        $this->assertEquals(self::DUE, DB::table('host')->where('id', 41)->value('nextduedate'));
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->assertEquals($invoice->id, $dispatch->invoice_id);
        $this->assertSame('queued', $dispatch->status);
        Queue::assertPushed(InvoicePaidJob::class, 1);
        Queue::assertPushedOn('billing', InvoicePaidJob::class, fn ($job) => $job->payload['dispatch_id'] === $dispatch->id);
    }

    public static function zeroPriceSubmissions(): iterable
    {
        yield from self::renewalSubmissions();
        foreach (self::renewalRoutes() as $label => [$route]) {
            yield $label.' no gateway' => [$route.'/41/renew', ['billingcycle' => 'monthly'], 200, 'invoiceid', ''];
        }
    }

    #[DataProvider('zeroPriceSubmissions')]
    public function test_zero_price_renewal_returns_an_empty_invoice_pointer_and_fulfills_once(
        string $route, array $input, int $status, string $invoiceKey, string $gateway
    ): void {
        if ($gateway !== '') {
            $this->setDistinctGateways();
        }
        $this->createProductEditTables(['servers', 'customfields', 'customfieldsvalues',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'run_maping']);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        DB::table('servers')->insert(['id' => 1, 'type' => '']);
        DB::table('host')->where('id', 41)->update(['amount' => 0, 'serverid' => 1]);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function () use (&$calls): array {
            $calls++;
            return ['status' => 200, 'msg' => 'Fixture fulfillment'];
        });

        $this->postJson($route, $input, $this->identity())
            ->assertOk()->assertJsonPath('status', $status)->assertJsonPath('data.'.$invoiceKey, 0)
            ->assertJsonPath('data.payment', $gateway);
        $this->assertSame(1, $calls);
        $this->assertEquals(strtotime('+1 month', self::DUE), DB::table('host')->where('id', 41)->value('nextduedate'));
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('invoice_items');
        $this->assertDatabaseEmpty('renew_cycle');
    }

    public function test_bad_configuration_in_a_later_batch_host_rolls_back_prior_invoice_removal(): void
    {
        DB::table('products')->insert(['id' => 12, 'name' => 'Hourly fixture', 'pay_method' => 'prepayment',
            'api_type' => 'normal', 'pay_type' => '{"pay_type":"hour"}']);
        DB::table('host')->insert(['id' => 43, 'uid' => 7, 'productid' => 12, 'billingcycle' => 'hour',
            'domainstatus' => 'Active', 'amount' => '4.25', 'nextduedate' => self::DUE]);
        DB::table('invoices')->insert(['id' => 61, 'uid' => 7, 'status' => 'Unpaid', 'total' => '18.25']);
        DB::table('invoice_items')->insert(['invoice_id' => 61, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41, 'amount' => '18.25']);

        $this->postJson('/openapi/hosts/renew/batch', ['ids' => [41, 43], 'billingcycles' => [41 => 'monthly', 43 => 'hour']], $this->identity())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(61, DB::table('invoices')->sole()->id);
        $this->assertEquals(61, DB::table('invoice_items')->sole()->invoice_id);
        $this->assertDatabaseEmpty('renew_cycle');
        $this->assertSame(0, DB::connection()->transactionLevel());
    }

    public function test_logic_missing_or_foreign_host_returns_error_even_when_invoked_directly(): void
    {
        $request = LegacyRequest::create('/openapi/hosts/999/renew', 'POST');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        foreach ([999, 42] as $host) {
            $this->assertSame(400, (new Renew())->renew($host, 'monthly')['status']);
        }
        $this->assertDatabaseEmpty('invoices');
    }

    private function identity(): array
    {
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Fixture client'], 'exp' => time() + 600], self::JWT_KEY, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7, 600);
        return ['Authorization' => 'Bearer '.$token];
    }
}
