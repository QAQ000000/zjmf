<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminSalesObjectScopeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'admin_log', 'auth_access', 'auth_rule', 'clients', 'configuration', 'credit',
            'currencies', 'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'pricing',
            'product_config_groups', 'product_config_links', 'product_config_options', 'product_config_options_sub',
            'products', 'promo_code', 'renew_cycle', 'role', 'role_user', 'upgrades', 'user', 'user_token', 'zjmf_finance_api',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'sales_scope_fixture']);
        DB::table('user')->insert([
            'id' => 2, 'user_status' => 1, 'last_login_time' => time(), 'user_login' => 'sales-fixture',
            'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0,
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        foreach ([7 => 3, 8 => 2, 9 => 0] as $uid => $seller) {
            DB::table('clients')->insert(['id' => $uid, 'sale_id' => $seller, 'credit' => 20, 'currency' => 1]);
            DB::table('host')->insert([
                'id' => $uid * 10 + 1, 'uid' => $uid, 'domainstatus' => 'Active', 'orderid' => $uid * 10,
            ]);
            DB::table('orders')->insert([
                'id' => $uid * 10, 'uid' => $uid, 'status' => 'Pending', 'invoiceid' => $uid * 10 + 2,
            ]);
            DB::table('invoices')->insert([
                'id' => $uid * 10 + 2, 'uid' => $uid, 'subtotal' => 10, 'total' => 10, 'status' => 'Paid',
                'payment_status' => 'Paid', 'type' => 'product', 'notes' => 'fixture invoice notes',
            ]);
            DB::table('credit')->insert(['id' => $uid * 10 + 3, 'uid' => $uid, 'description' => 'fixture adjustment']);
        }
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [1]]);
    }

    public static function rejectedReads(): iterable
    {
        yield 'host refund page' => ['/clients_services/refund_page?hid=71', 'ClientsServicesController::getRefundPage'];
        yield 'invoice summary' => ['/invoice/summary/72', 'InvoiceController::summary'];
        yield 'invoice refund page' => ['/invoice/refund_page?id=72', 'InvoiceController::refundPage'];
        yield 'invoice notes' => ['/invoice/notes_page?id=72', 'InvoiceController::notesPage'];
        yield 'invoice log' => ['/invoice/log_list?invoice_id=72&uid=8', 'InvoiceController::invoiceLog'];
        yield 'credit list' => ['/credit?uid=7', 'CreditController::index'];
        yield 'credit detail' => ['/credit/73', 'CreditController::read'];
        yield 'order detail' => ['/orders/70', 'OrderController::read'];
    }

    #[DataProvider('rejectedReads')]
    public function test_action_grant_does_not_authorize_a_different_client(string $route, string $action): void
    {
        $this->grant($action);
        $this->getJson('/admin'.$route)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('NOT_USER_ID'))->assertJsonMissingPath('data');
    }

    public static function rejectedWrites(): iterable
    {
        yield 'host suspension' => ['POST', '/clients_services/host_suspend', 'ClientsServicesController::suspend', ['id' => 71, 'reason_type' => 'due', 'reason' => '']];
        yield 'host refund' => ['POST', '/clients_services/refund', 'ClientsServicesController::refund', ['hid' => 71, 'refund_method' => 'full', 'refund_type' => 'addascredit']];
        yield 'edit invoice notes' => ['POST', '/invoice/notes', 'InvoiceController::notes', ['id' => 72, 'notes' => 'fixture updated notes']];
        yield 'credit increase' => ['POST', '/credit', 'CreditController::save', ['uid' => 7, 'amount' => 2]];
        yield 'credit reduction' => ['POST', '/credit/reduce', 'CreditController::reduce', ['uid' => 7, 'amount' => 2]];
        yield 'credit edit' => ['PUT', '/credit/73', 'CreditController::update', ['description' => 'fixture updated adjustment']];
        yield 'credit delete' => ['DELETE', '/credit/73', 'CreditController::delete', []];
        yield 'approve mixed orders' => ['POST', '/order/check', 'OrderController::check', ['ids' => [80, 70]]];
        yield 'cancel mixed orders' => ['POST', '/order/cancel', 'OrderController::cancel', ['ids' => [80, 70]]];
        yield 'delete mixed orders' => ['DELETE', '/orders/delete', 'OrderController::delete', ['ids' => [80, 70]]];
        yield 'activate order' => ['POST', '/orders/active', 'OrderController::active', ['id' => 70, 'status' => 'Active']];
        yield 'change order status' => ['POST', '/orders/change_status', 'OrderController::changeStatus', ['id' => 70, 'status' => 'Active']];
        yield 'edit order notes' => ['POST', '/orders/notes', 'OrderController::notes', ['id' => 70, 'notes' => 'fixture']];
    }

    #[DataProvider('rejectedWrites')]
    public function test_denied_action_leaves_business_tables_untouched(string $method, string $route, string $action, array $input): void
    {
        $this->grant($action);
        $before = $this->businessSnapshot();

        $this->json($method, '/admin'.$route, $input)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', lang('NOT_USER_ID'));

        $this->assertSame($before, $this->businessSnapshot());
    }

    public static function missingOrderParameters(): iterable
    {
        yield 'missing notes order' => ['/orders/notes', 'OrderController::notes', []];
        yield 'missing notes text preserves the original' => ['/orders/notes', 'OrderController::notes', ['id' => 80]];
        yield 'missing activation order' => ['/orders/active', 'OrderController::active', ['status' => 'Active']];
        yield 'missing status order' => ['/orders/change_status', 'OrderController::changeStatus', []];
        yield 'missing new status' => ['/orders/change_status', 'OrderController::changeStatus', ['id' => 80]];
        yield 'missing new order client' => ['/order/create', 'OrderController::save', []];
    }

    #[DataProvider('missingOrderParameters')]
    public function test_incomplete_order_mutations_are_rejected_without_writes(string $route, string $action, array $input): void
    {
        $this->grant($action);
        $before = $this->businessSnapshot();
        $this->postJson('/admin'.$route, $input)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->businessSnapshot());
    }

    public static function ownerlessAccess(): iterable
    {
        yield 'ownerless access disabled' => [0, 400];
        yield 'ownerless access enabled' => [1, 200];
    }

    #[DataProvider('ownerlessAccess')]
    public function test_owned_client_and_explicit_ownerless_access_remain_available(int $allow, int $status): void
    {
        DB::table('user')->where('id', 2)->update(['cat_ownerless' => $allow]);
        $this->grant('InvoiceController::notesPage');
        $this->getJson('/admin/invoice/notes_page?id=82')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('notes', 'fixture invoice notes');
        $this->getJson('/admin/invoice/notes_page?id=92')->assertOk()->assertJsonPath('status', $status);
    }

    public function test_granted_sales_action_still_updates_the_owned_host(): void
    {
        $this->grant('ClientsServicesController::suspend');
        $this->postJson('/admin/clients_services/host_suspend', ['id' => 81, 'reason_type' => 'due'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 81, 'uid' => 8, 'domainstatus' => 'Suspended']);
    }

    #[DataProvider('ownerlessAccess')]
    public function test_client_picker_uses_the_same_sales_policy(int $allow, int $status): void
    {
        DB::table('user')->where('id', 2)->update(['cat_ownerless' => $allow]);
        $clients = $this->getJson('/admin/getClient')->assertOk()->assertJsonPath('status', 200)->json('data');

        $this->assertSame($status === 200 ? [8, 9] : [8], array_column($clients, 'id'));
    }

    public function test_ordinary_roles_stack_only_active_grants_and_use_legacy_action_names(): void
    {
        DB::table('role_user')->where('user_id', 2)->delete();
        DB::table('role')->insert([
            ['id' => 2, 'status' => 1], ['id' => 3, 'status' => 1], ['id' => 4, 'status' => 0],
        ]);
        DB::table('role_user')->insert([
            ['user_id' => 2, 'role_id' => 2], ['user_id' => 2, 'role_id' => 3], ['user_id' => 2, 'role_id' => 4],
        ]);
        foreach ([
            [2, 'app\admin\controller\InVoiceController::NOTESPAGE', 1, 'admin', 'admin_url'],
            [3, 'app\\\\admin\\\\controller\\\\OrderController::changeStatus', 1, 'admin', 'admin_url'],
            [4, 'app\\\\admin\\\\controller\\\\OrderController::cancel', 1, 'admin', 'admin_url'],
            [3, 'app\\\\admin\\\\controller\\\\OrderController::delete', 0, 'admin', 'admin_url'],
            [3, 'app\\\\admin\\\\controller\\\\OrderController::check', 1, 'home', 'admin_url'],
            [3, 'app\\\\admin\\\\controller\\\\OrderController::active', 1, 'admin', 'other_url'],
        ] as $index => [$role, $rule, $enabled, $app, $type]) {
            DB::table('auth_rule')->insert(['id' => $index + 20, 'name' => $rule, 'status' => $enabled, 'app' => $app, 'type' => $type]);
            DB::table('auth_access')->insert(['role_id' => $role, 'rule_id' => $index + 20, 'rule_name' => $rule]);
        }

        $this->assertTrue(cmf_auth_check(2, [
            'app\\\\admin\\\\controller\\\\InvoiceController::notesPage',
            'app\admin\controller\OrderController::changeStatus',
        ], 'and'));
        $this->getJson('/admin/invoice/notes_page?id=82')->assertJsonPath('status', 200);
        $this->postJson('/admin/orders/change_status', ['id' => 80, 'status' => 'Active'])->assertJsonPath('status', 200);
        foreach (['/order/cancel', '/order/check', '/orders/active'] as $path) {
            $this->postJson('/admin'.$path, ['ids' => [80]])->assertJsonPath('status', 401);
        }
        $this->deleteJson('/admin/orders/delete', ['ids' => [80]])->assertJsonPath('status', 401);
        $this->assertDatabaseHas('orders', ['id' => 80, 'status' => 'Active', 'delete_time' => 0]);
    }

    public function test_supplier_lists_and_batch_comparison_use_the_same_local_customer_scope(): void
    {
        DB::table('products')->insert(['id' => 1, 'type' => 'other', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 1, 'type' => 'zjmf_api', 'is_resource' => 0, 'hostname' => 'https://supplier.example.invalid',
        ]);
        foreach ([7, 8] as $uid) {
            DB::table('host')->where('uid', $uid)->update([
                'productid' => 1, 'billingcycle' => 'monthly', 'dcimid' => $uid + 300,
                'password' => cmf_encrypt('fixture-secret-'.$uid),
            ]);
            DB::table('invoice_items')->insert([
                'invoice_id' => $uid * 10 + 2, 'uid' => $uid, 'type' => 'renew', 'rel_id' => $uid * 10 + 1,
            ]);
        }

        $this->getJson('/admin/zjmf_finance_api/host')->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.hosts.0.id', 81)
            ->assertJsonMissingPath('data.hosts.0.password')->assertDontSee('fixture-secret');
        $this->getJson('/admin/zjmf_finance_api/renew')->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 1)->assertJsonPath('data.lists.0.hostid', 81);

        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://supplier.example.invalid/cart/hostinfo', ['hostid' => [308]], 30, 'GET', ['Authorization: Bearer fixture-upstream-session'])
            ->andReturn(['status' => 200, 'data' => ['currency' => '¥', 'hosts' => [
                ['id' => 308, 'password' => 'fixture-remote-secret'],
                ['id' => 307, 'password' => 'fixture-inaccessible-secret'],
            ]]]);
        $this->postJson('/admin/zjmf_finance_api/upstreamhost', ['id' => 1, 'hostid' => [308, 307]])
            ->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
        $this->postJson('/admin/zjmf_finance_api/upstreamhost', ['id' => 1, 'hostid' => [308]])
            ->assertJsonPath('status', 200)->assertJsonCount(1, 'data.hosts')
            ->assertJsonPath('data.hosts.0.password_mismatches.81', true)
            ->assertJsonMissingPath('data.hosts.0.password')->assertDontSee('fixture-remote-secret')
            ->assertDontSee('fixture-inaccessible-secret');
    }

    public function test_host_customer_hover_returns_only_the_requested_client_in_sales_scope(): void
    {
        $this->grant('HostController::userInfo');
        DB::table('clients')->where('id', 8)->update([
            'usertype' => 2, 'username' => 'Owned customer', 'companyname' => 'Example company',
            'email' => 'owned@example.invalid', 'qq' => '1000', 'lastloginip' => '192.0.2.8',
            'address1' => 'Example address', 'phone_code' => 86, 'phonenumber' => '12345',
            'notes' => 'Owned customer note',
        ]);

        $url = '/admin/host/userInfo';
        $response = $this->postJson($url, ['uid' => '8'])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([
            'usertype' => '会员', 'username' => 'Owned customer', 'companyname' => 'Example company',
            'email' => 'owned@example.invalid', 'qq' => '1000', 'ip' => '192.0.2.8',
            'address1' => 'Example address', 'phone_code' => 86, 'phonenumber' => '12345',
            'notes' => 'Owned customer note',
        ], $response->json('data'));

        foreach ([[], ['uid' => 7], ['uid' => 9], ['uid' => 999], ['uid' => 0], ['uid' => true],
            ['uid' => 8.5], ['uid' => [8]], ['uid' => '8x']] as $params) {
            $this->postJson($url, $params)->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        }
    }

    public function test_order_detail_and_approval_keep_an_owned_host_password_on_the_server(): void
    {
        DB::table('products')->insert(['id' => 1, 'type' => 'other']);
        $password = cmf_encrypt('fixture-host-secret');
        DB::table('host')->where('id', 81)->update([
            'productid' => 1, 'billingcycle' => 'monthly', 'password' => $password,
        ]);

        $this->getJson('/admin/orders/80')->assertJsonPath('status', 200)
            ->assertJsonPath('data.server.0.id', 81)->assertJsonMissingPath('data.server.0.password')
            ->assertDontSee('fixture-host-secret');
        $this->postJson('/admin/orders/active', [
            'id' => 80, 'status' => 'Active', 'host' => [['id' => 81, 'server' => 0]],
        ])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 81, 'password' => $password]);

        DB::table('orders')->where('id', 80)->update(['invoiceid' => 72]);
        $this->getJson('/admin/orders/80')->assertJsonPath('status', 200)->assertJsonPath('data.invoiceid', 0)
            ->assertJsonPath('data.i_status', null)->assertJsonPath('data.server.0.invoice_id.name', lang('NO_INVOICE'));
    }

    private function grant(string $action): void
    {
        $name = 'app\\admin\\controller\\'.$action;
        DB::table('auth_rule')->insert(['id' => 1, 'name' => $name]);
        DB::table('auth_access')->insert(['role_id' => 1, 'rule_id' => 1, 'rule_name' => $name]);
        $this->withSession(['AUTH_IDS_2' => json_encode([1])]);
    }

    private function businessSnapshot(): array
    {
        return array_map(static fn (string $table): array => DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row): array => (array) $row)->all(),
            ['accounts', 'activity_log', 'clients', 'credit', 'host', 'invoice_items', 'invoices', 'orders']);
    }
}
