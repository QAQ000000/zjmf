<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ClientServiceDetailPageTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'host', 'products', 'product_groups', 'orders', 'invoices',
            'currencies', 'nav_group', 'zjmf_finance_api', 'promo_code', 'product_upgrade_products', 'plugin',
            'customfields', 'customfieldsvalues', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'product_config_options_links', 'pricing',
            'host_config_options', 'downloads', 'product_downloads', 'cancel_reason', 'cancel_requests',
            'contract', 'contract_pdf', 'accounts', 'invoice_items', 'credit', 'activity_log', 'api_resource_log',
            'system_message', 'user', 'certifi_company', 'certifi_person', 'client_groups', 'developer', 'cart_session',
            'friendly_links', 'menu_active', 'user_product_bates', 'user_products',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'service-detail-session'],
            ['setting' => 'contract_open', 'value' => '1'],
            ['setting' => 'second_verify_action', 'value' => ''],
            ['setting' => 'second_verify_action_type', 'value' => ''],
            ['setting' => 'second_verify_action_home', 'value' => ''],
            ['setting' => 'second_verify_action_home_type', 'value' => ''],
            ['setting' => 'company_email', 'value' => ''],
            ['setting' => 'company_profile', 'value' => ''],
            ['setting' => 'main_address', 'value' => ''],
            ['setting' => 'main_phone', 'value' => ''],
            ['setting' => 'company_name', 'value' => ''],
            ['setting' => 'company_qq', 'value' => ''],
            ['setting' => 'beta_version', 'value' => 'fixture'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1],
            ['id' => 9, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('contacts')->insert([
            ['id' => 70, 'uid' => 7, 'status' => 1, 'permissions' => 'emails'],
            ['id' => 71, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 72, 'uid' => 7, 'status' => 0, 'permissions' => 'products'],
            ['id' => 73, 'uid' => 9, 'status' => 1, 'permissions' => 'products'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('contract')->insert(['id' => 40, 'status' => 1, 'product_id' => '21', 'force' => 1]);
        DB::table('products')->insert([
            'id' => 21, 'name' => 'Service detail fixture', 'type' => 'other', 'api_type' => 'zjmf_api',
            'zjmf_api_id' => 1, 'pay_method' => 'prepayment', 'cancel_control' => 1, 'password' => '{}',
        ]);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 31, 'dcimid' => 81,
            'domainstatus' => 'Active', 'billingcycle' => 'onetime', 'dedicatedip' => '',
        ]);
        DB::table('orders')->insert(['id' => 31, 'uid' => 7, 'invoiceid' => 32, 'create_time' => 1700000000]);
        DB::table('invoices')->insert(['id' => 32, 'uid' => 7, 'status' => 'Paid']);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://provider.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
    }

    public static function deniedRequests(): iterable
    {
        yield 'foreign NAT' => ['GET', ['id' => 11, 'action' => 'nat'], 9, 0];
        yield 'missing host flow packets' => ['GET', ['id' => 999, 'action' => 'flowpacket'], 7, 0];
        yield 'no products permission cancellation' => ['POST', ['id' => 11, 'action' => 'cancel'], 7, 70];
        yield 'inactive contact billing' => ['GET', ['id' => 11, 'action' => 'billing_page'], 7, 72];
        yield 'foreign contact cancellation deletion' => ['POST', ['id' => 11, 'action' => 'delete_cancel'], 7, 73];
    }

    #[DataProvider('deniedRequests')]
    public function test_denied_page_stops_before_contracts_upstream_or_writes(string $method, array $data, int $uid, int $contact): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        if ($data['action'] === 'delete_cancel') {
            DB::table('cancel_requests')->insert(['relid' => 11, 'type' => 'Immediate', 'reason' => 'Existing request']);
        }
        DB::enableQueryLog();
        $response = $this->call($method, '/servicedetail', $data + ['type' => 'Immediate', 'reason' => 'Fixture'], [], [], [
            'HTTP_AUTHORIZATION' => $this->identity($uid, $contact)['Authorization'],
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        $response->assertRedirect('/service');
        $this->assertNoContractReadsOrWrites();
    }

    public function test_a_transfer_during_the_header_read_stops_the_template_action(): void
    {
        $transferQuery = null;
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $data, $timeout, $method) =>
                str_ends_with($url, '/host/header') && $data === ['host_id' => 81] && $method === 'GET')
            ->andReturnUsing(static function () use (&$transferQuery): array {
                DB::table('host')->where('id', 11)->update(['uid' => 9]);
                $transferQuery = array_key_last(DB::getQueryLog());

                return ['status' => 200, 'data' => ['host_data' => ['dedicatedip' => '192.0.2.11', 'password' => 'fixture']]];
            });
        DB::enableQueryLog();
        $this->post('/servicedetail', [
            'id' => 11, 'action' => 'cancel', 'type' => 'Immediate', 'reason' => 'Fixture',
        ], $this->identity(7))->assertRedirect('/service');
        $this->assertNotNull($transferQuery);
        $this->assertNoContractReadsOrWrites($transferQuery);
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 9, 'dedicatedip' => '']);
        $this->assertDatabaseEmpty('cancel_requests');
    }

    public function test_billing_fragment_projects_only_the_current_owners_credit_rows(): void
    {
        $this->expectHeader(['host_data' => []]);
        DB::table('invoice_items')->insert(['invoice_id' => 32, 'rel_id' => 11, 'type' => 'host']);
        DB::table('credit')->insert([
            ['id' => 712, 'uid' => 7, 'relid' => 32, 'description' => 'Credit Applied to Invoice #32', 'amount' => 10],
            ['id' => 913, 'uid' => 9, 'relid' => 32, 'description' => 'Credit Applied to Invoice #32', 'amount' => 90],
        ]);

        $this->get('/servicedetail?id=11&action=billing_page', $this->identity(7, 71))
            ->assertOk()->assertSee('<td>712</td>', false)->assertDontSee('<td>913</td>', false);
    }

    public function test_flowpacket_fragment_renders_empty_upstream_packets(): void
    {
        $this->expectHeader(['dcim' => ['flowpacket' => 'invalid']]);

        $this->get('/servicedetail?id=11&action=flowpacket', $this->identity(7))
            ->assertOk()->assertSee('modalOrderFlow')->assertSee('共 0 条');
        $this->assertDatabaseEmpty('host_config_options');
    }

    public static function contractAvailability(): iterable
    {
        yield 'contracts disabled' => [false];
        yield 'product has no contract template' => [true];
    }

    #[DataProvider('contractAvailability')]
    public function test_service_detail_renders_without_a_contract_notice(bool $enabled): void
    {
        $this->expectHeader(['host_data' => []]);
        DB::table('products')->where('id', 21)->update(['pay_type' => '{"pay_type":"onetime"}']);
        if ($enabled) {
            DB::table('contract')->where('id', 40)->delete();
        } else {
            DB::table('configuration')->where('setting', 'contract_open')->update(['value' => '0']);
        }

        $this->get('/servicedetail?id=11', $this->identity(7))
            ->assertOk()->assertSee('id="modifyRemarkModal"', false)->assertDontSee('合同签订提示');
    }

    public function test_service_detail_renders_upstream_snapshot_action_from_the_owned_query_id(): void
    {
        $this->expectHeader(['upstream_info_available' => true, 'host_data' => []]);

        $this->get('/servicedetail?id=11', $this->identity(7))
            ->assertOk()
            ->assertSee('id="upstream-info-widget-11"', false)
            ->assertSee('data-host-id="11"', false)
            ->assertSee('/provision/upstream-info', false);
    }

    public static function clientCartStates(): array
    {
        return ['no stored cart' => [false], 'existing cart' => [true]];
    }

    #[DataProvider('clientCartStates')]
    public function test_opening_service_details_leaves_cart_storage_and_guest_cookie_untouched(bool $hasCart): void
    {
        $this->expectHeader(['host_data' => []]);
        DB::table('products')->where('id', 21)->update(['pay_type' => '{"pay_type":"onetime"}']);
        if ($hasCart) {
            DB::table('cart_session')->insert([
                'uid' => 7, 'cart_data' => '{"products":[],"promo":""}', 'update_time' => 100,
            ]);
        }
        $before = DB::table('cart_session')->get()->all();
        $guestCart = '{"products":[{"pid":21,"qty":1}],"promo":"GUEST"}';
        $_COOKIE['shop_cookie'] = $guestCart;
        DB::enableQueryLog();

        $this->get('/servicedetail?id=11', $this->identity(7))
            ->assertOk()->assertSee('id="modifyRemarkModal"', false);

        $cartWrites = array_filter(DB::getQueryLog(), static fn (array $query) =>
            preg_match('/^\s*(?:insert|update|delete|replace)\b.*\bcart_session\b/i', $query['query']) === 1);
        $this->assertSame([], $cartWrites);
        $this->assertEquals($before, DB::table('cart_session')->get()->all());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie'] ?? null);
    }

    private function expectHeader(array $data): void
    {
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->withArgs(static fn ($url, $parameters, $timeout, $method) =>
                str_ends_with($url, '/host/header') && $parameters === ['host_id' => 81] && $method === 'GET')
            ->andReturn(['status' => 200, 'data' => $data]);
    }

    private function assertNoContractReadsOrWrites(?int $transferQuery = null): void
    {
        $this->assertNotEmpty(DB::getQueryLog());
        foreach (DB::getQueryLog() as $index => $query) {
            if ($index === $transferQuery) {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\bcontract(?:_pdf)?["`]/i', $query['query']);
            $this->assertMatchesRegularExpression('/^\s*select\b/i', $query['query']);
        }
    }

    private function identity(int $uid, int $contact = 0): array
    {
        $key = str_repeat('service-detail-test', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => $uid, 'contactid' => $contact, 'username' => 'fixture']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, $uid, 60);

        return ['Authorization' => 'Bearer '.$token, 'X-Requested-With' => 'XMLHttpRequest'];
    }
}
