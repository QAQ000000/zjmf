<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class InvoicePartialRefundDisplayTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run through scripts/test-mysql57.sh for isolated MySQL.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'clients', 'contacts', 'currencies', 'plugin', 'invoices', 'invoice_items',
            'accounts', 'credit', 'host', 'customfields', 'customfieldsvalues', 'menu_active', 'menus', 'nav',
        ]);
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        Schema::table('credit', static function (Blueprint $table): void {
            $table->string('operation_type', 32)->default('');
            $table->unsignedInteger('invoice_id')->default(0);
        });
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Invoice owner', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => '¥']);
        DB::table('plugin')->insert(['id' => 1, 'module' => 'gateways', 'name' => 'bank', 'title' => 'Bank', 'status' => 1]);
    }

    public function test_both_views_show_direct_wallet_and_combined_refunds_without_changing_invoice_status(): void
    {
        foreach ([101 => 'Paid', 102 => 'Paid', 103 => 'Refunded', 104 => 'Paid', 105 => 'Unpaid', 106 => 'Paid', 107 => 'Paid'] as $id => $status) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => $id === 107 ? 8 : 7, 'status' => $status,
                'type' => $id === 104 ? 'combine' : 'product', 'payment' => 'bank', 'subtotal' => '50.00',
                'paid_time' => $status === 'Unpaid' ? 0 : 100]);
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'uid' => $id === 107 ? 8 : 7, 'type' => 'other', 'amount' => '50.00']);
        }
        DB::table('invoice_items')->insert(['invoice_id' => 104, 'rel_id' => 102, 'uid' => 7, 'type' => 'combine', 'amount' => '50.00']);
        $this->account(1, 101, 0, '0.00', 0, 100);
        $this->account(2, 101, 1, '5.25', 0, 200);
        $this->account(3, 101, 1, '7.00', 1, 200); // Deleted ordinary refund.
        $this->account(4, 104, 0, '0.00', 0, 100);
        $this->account(5, 104, 4, '10.00', 0, 200);
        $this->account(6, 102, 4, '10.00', 1, 200); // Child allocation.
        $this->account(7, 102, 4, '9.00', 1, 300); // No matching parent refund.
        $this->account(8, 103, 0, '0.00', 0, 100);
        $this->account(9, 103, 8, '50.00', 0, 200);
        $this->account(10, 105, 0, '0.00', 0, 100);
        $this->account(11, 105, 10, '2.00', 0, 200);
        DB::table('credit')->insert([
            ['uid' => 7, 'invoice_id' => 101, 'relid' => 101, 'operation_type' => 'invoice_remove', 'description' => 'Return', 'amount' => '-0.75', 'create_time' => 201],
            ['uid' => 7, 'invoice_id' => 101, 'relid' => 101, 'operation_type' => 'refund_to_credit', 'description' => 'Refund', 'amount' => '5.25', 'create_time' => 200],
            ['uid' => 7, 'invoice_id' => 0, 'relid' => 106, 'operation_type' => '', 'description' => 'Credit Removed from Invoice #106', 'amount' => '-2.13', 'create_time' => 201],
            ['uid' => 7, 'invoice_id' => 0, 'relid' => 106, 'operation_type' => '', 'description' => 'Credit Removed from Invoice #106', 'amount' => '-20.00', 'create_time' => 99],
            ['uid' => 8, 'invoice_id' => 106, 'relid' => 106, 'operation_type' => 'invoice_remove', 'description' => 'Other owner', 'amount' => '-30.00', 'create_time' => 201],
        ]);
        $before = DB::table('invoices')->orderBy('id')->get()->all();
        $headers = ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Invoice owner'])];
        $clientList = $this->getJson('/get_invoices?order=id&sort=asc', $headers)->assertOk()->assertJsonPath('status', 200)->json('data.invoices');
        $clientDetail = $this->getJson('/get_invoices_detail?id=101', $headers)->assertOk()->assertJsonPath('status', 200)->json('data.detail');
        $this->getJson('/get_invoices_detail?id=107', $headers)->assertOk()->assertJsonPath('status', 400);

        $this->withSession(['ADMIN_ID' => 1]);
        $adminList = $this->getJson('/admin/invoice/index?uid=7&order=id&sort=asc', [])->assertOk()->assertJsonPath('status', 200)->json('data');
        $adminDetail = $this->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)->json('invoices');
        $customerList = $this->getJson('/admin/user_invoice?uid=7&order=id&sort=asc')->assertOk()->assertJsonPath('status', 200)->json('invocies');

        $expected = [101 => ['6.00', true], 102 => ['10.00', true], 103 => ['50.00', false],
            104 => ['10.00', true], 105 => ['2.00', false], 106 => ['2.13', true]];
        foreach ([$clientList, $adminList, $customerList] as $rows) {
            $this->assertSame($expected, array_column(array_map($this->metrics(...), $rows), 'refund', 'id'));
        }
        $this->assertSame('Paid', $clientDetail['status']);
        $this->assertSame('Paid', $adminDetail['status']);
        $this->assertSame($expected[101], $this->metrics($clientDetail)['refund']);
        $this->assertSame($expected[101], $this->metrics($adminDetail)['refund']);
        $this->assertEquals($before, DB::table('invoices')->orderBy('id')->get()->all());
    }

    private function account(int $id, int $invoice, int $refund, string $out, int $deleted, int $time): void
    {
        DB::table('accounts')->insert(['id' => $id, 'invoice_id' => $invoice, 'uid' => 7, 'gateway' => 'bank',
            'amount_in' => $refund === 0 ? '50.00' : '0.00', 'amount_out' => $out, 'refund' => $refund,
            'delete_time' => $deleted, 'create_time' => $time]);
    }

    private function metrics(array $invoice): array
    {
        return ['id' => $invoice['id'], 'refund' => [$invoice['refunded_amount'], $invoice['partially_refunded']]];
    }
}
