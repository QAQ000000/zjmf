<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class FinancialDataProjectionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'accounts', 'activity_log', 'admin_log', 'affiliates', 'affiliates_withdraw', 'base_info',
            'clients', 'configuration', 'currencies', 'host', 'invoice_items', 'invoices',
            'news_menu', 'news_type', 'role_user', 'user', 'user_token',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'financial-projection-test']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'test-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('currencies')->insert([
            ['id' => 1, 'default' => 1, 'code' => 'CNY'],
            ['id' => 2, 'default' => 0, 'code' => 'USD'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 2, 'username' => 'USD customer']);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withoutExceptionHandling();
    }

    public function test_approved_withdrawal_writes_a_transaction_in_the_clients_currency(): void
    {
        // The final affiliates table definition in the legacy schema includes this column.
        Schema::table('affiliates', fn (Blueprint $table) => $table->decimal('withdraw_ing', 12, 2)->default(0));
        DB::table('affiliates')->insert(['uid' => 7, 'withdraw_ing' => '25.55', 'withdrawn' => '5.00']);
        DB::table('affiliates_withdraw')->insert(['id' => 31, 'uid' => 7, 'num' => '25.55', 'status' => 1]);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/aff/affiwithdrawsh', [
                'id' => 31, 'status' => 2, 'type' => 3, 'payment' => 'WireTransfer', 'trans_id' => 'test-transfer',
            ])->assertOk()->assertJsonPath('status', 200);

        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseHas('accounts', [
            'uid' => 7, 'currency' => 'USD', 'gateway' => 'WireTransfer', 'trans_id' => 'test-transfer',
            'amount_in' => 0, 'amount_out' => '25.55', 'fees' => 0, 'refund' => 0,
        ]);
        $this->assertDatabaseHas('affiliates', ['uid' => 7, 'withdraw_ing' => 0, 'withdrawn' => '30.55']);
        $this->assertDatabaseHas('affiliates_withdraw', ['id' => 31, 'status' => 2, 'type' => 3]);
    }

    public function test_staff_sales_ranking_subtracts_all_eligible_refunds_once(): void
    {
        DB::table('base_info')->insert(['name' => 'staff_sales_ranking', 'desc' => 'Sales ranking']);
        DB::table('user')->insert([
            ['id' => 2, 'user_nickname' => 'Seller A', 'is_sale' => 1],
            ['id' => 3, 'user_nickname' => 'Seller B', 'is_sale' => 1],
        ]);
        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        DB::table('clients')->insert(['id' => 8, 'sale_id' => 3]);
        DB::table('host')->insert(['id' => 51]);
        $currentMonth = strtotime(date('Y-m-01'));
        $paidInvoice = ['uid' => 7, 'status' => 'Paid', 'paid_time' => $currentMonth, 'delete_time' => 0, 'use_credit_limit' => 0, 'invoice_id' => 0];
        DB::table('invoices')->insert([
            ['id' => 21] + $paidInvoice,
            ['id' => 22, 'uid' => 8] + $paidInvoice,
            ['id' => 23, 'paid_time' => $currentMonth - 1] + $paidInvoice,
            ['id' => 24, 'delete_time' => 1] + $paidInvoice,
            ['id' => 25, 'status' => 'Unpaid'] + $paidInvoice,
            ['id' => 26, 'uid' => 8, 'use_credit_limit' => 1] + $paidInvoice,
            ['id' => 27, 'uid' => 8, 'use_credit_limit' => 1, 'invoice_id' => 26] + $paidInvoice,
        ]);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 21, 'rel_id' => 51, 'amount' => '100.10'],
            ['invoice_id' => 21, 'rel_id' => 51, 'amount' => '25.65'],
            ['invoice_id' => 22, 'rel_id' => 51, 'amount' => '100.00'],
            ['invoice_id' => 27, 'rel_id' => 51, 'amount' => '25.00'],
        ]);
        DB::table('accounts')->insert([
            ['invoice_id' => 21, 'refund' => 1, 'amount_out' => '30.05'],
            ['invoice_id' => 21, 'refund' => 2, 'amount_out' => '5.10'],
            ['invoice_id' => 21, 'refund' => 0, 'amount_out' => '11.00'],
            ['invoice_id' => 23, 'refund' => 1, 'amount_out' => '12.00'],
            ['invoice_id' => 24, 'refund' => 1, 'amount_out' => '13.00'],
            ['invoice_id' => 25, 'refund' => 1, 'amount_out' => '14.00'],
            ['invoice_id' => 26, 'refund' => 1, 'amount_out' => '15.00'],
            ['invoice_id' => 27, 'refund' => 1, 'amount_out' => '15.00'],
        ]);

        $ranking = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->getJson('/admin/report/base_info')->assertOk()->assertJsonPath('status', 200)
            ->json('data.modules.staff_sales_ranking');

        $this->assertSame(['Seller B', 'Seller A'], array_column($ranking, 'sale_username'));
        $this->assertEquals([110.00, 90.60], array_column($ranking, 'total_amount'));
    }

    public function test_news_visibility_filter_counts_and_returns_only_the_selected_status(): void
    {
        DB::table('news_menu')->insert([
            ['id' => 11, 'title' => 'Visible article', 'hidden' => '0'],
            ['id' => 12, 'title' => 'Hidden article', 'hidden' => '1'],
        ]);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->getJson('/admin/news/list?status=0')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.list')->assertJsonPath('data.list.0.id', 11);
        $this->getJson('/admin/news/list?status=1')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.count', 1)->assertJsonCount(1, 'data.list')->assertJsonPath('data.list.0.id', 12);
    }

    public function test_withdrawals_sort_by_description_without_exposing_other_clients_or_pending_rows(): void
    {
        DB::table('affiliates_withdraw')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 2, 'type' => 3, 'reason' => 'Zebra'],
            ['id' => 32, 'uid' => 7, 'status' => 2, 'type' => 3, 'reason' => 'Apple'],
            ['id' => 33, 'uid' => 7, 'status' => 1, 'type' => 0, 'reason' => 'Banana'],
            ['id' => 34, 'uid' => 8, 'status' => 2, 'type' => 3, 'reason' => 'Cherry'],
        ]);
        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 7, 'username' => 'USD customer']));

        $this->getJson('/withdraw_record?order=des&sort=asc&uid=8')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.rows.0.id', 32)
            ->assertJsonPath('data.rows.0.des', 'Apple')->assertJsonPath('data.rows.0.reason', '推介计划提现')
            ->assertJsonPath('data.rows.1.des', 'Zebra')->assertJsonPath('data.currency.code', 'USD');
        $this->getJson('/withdraw_record?order=des&sort=desc')->assertOk()
            ->assertJsonPath('data.rows.0.des', 'Zebra')->assertJsonPath('data.rows.1.des', 'Apple');
    }
}
