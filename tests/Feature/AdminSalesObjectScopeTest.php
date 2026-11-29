<?php

namespace Tests\Feature;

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

        $this->createProductEditTables([
            'accounts', 'activity_log', 'auth_access', 'auth_rule', 'clients', 'configuration', 'credit',
            'currencies', 'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'role_user', 'user', 'user_token',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'sales_scope_fixture']);
        DB::table('user')->insert([
            'id' => 2, 'user_status' => 1, 'last_login_time' => time(), 'user_login' => 'sales-fixture',
            'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0,
        ]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        foreach ([7 => 3, 8 => 2, 9 => 0] as $uid => $seller) {
            DB::table('clients')->insert(['id' => $uid, 'sale_id' => $seller, 'credit' => 20, 'currency' => 1]);
            DB::table('host')->insert(['id' => $uid * 10 + 1, 'uid' => $uid, 'domainstatus' => 'Active']);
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
            ['accounts', 'activity_log', 'clients', 'credit', 'host', 'invoice_items', 'invoices']);
    }
}
