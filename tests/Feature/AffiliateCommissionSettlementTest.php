<?php

namespace Tests\Feature;

use app\admin\command\Cron;
use App\Http\Controllers\Admin\InvoiceController;
use App\Services\Logic\AffiliateCommissionSettlement;
use App\Services\Theme\BladeRenderer;
use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Controller;
use think\Request;

class AffiliateCommissionSettlementTest extends TestCase
{
    private int $now;

    private ?string $previousAddress = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        DB::connection()->setTablePrefix('shd_');
        $this->withoutExceptionHandling();
        $this->previousAddress = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->now = time();
        $this->createTables();

        DB::table('configuration')->insert([
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'affiliate_delay_commission', 'value' => '2'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_affiliate_commission'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => 'CNY']);
        DB::table('products')->insert(['id' => 101, 'name' => 'Synthetic VPS']);
        DB::table('affiliates_products_setting')->insert(['pid' => 101, 'affiliate_enabled' => 1]);
        foreach ([7, 8, 17, 18] as $clientId) {
            DB::table('clients')->insert(['id' => $clientId, 'username' => 'synthetic-'.$clientId]);
        }
        foreach ([7, 8, 17] as $clientId) {
            DB::table('affiliates')->insert([
                'id' => $clientId + 100, 'uid' => $clientId, 'balance' => 50,
                'withdrawn' => 6, 'withdraw_ing' => 4, 'sum' => 60,
            ]);
            DB::table('affiliates_user_setting')->insert(['uid' => $clientId]);
        }
        DB::table('affiliates_user')->insert([['uid' => 17, 'affid' => 107], ['uid' => 18, 'affid' => 108]]);
        config(['zjmf.jwt_key' => str_repeat('affiliate-settlement-test', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'synthetic-7'],
            'nbf' => $this->now - 10, 'exp' => $this->now + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    protected function tearDown(): void
    {
        if ($this->previousAddress === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->previousAddress;
        }
        parent::tearDown();
    }

    public static function purchaseRecordRoutes(): array
    {
        return [
            'Home first' => ['/affbuyrecord', 'data.0.invoiceid', '/openapi/affiliates/record', 'data.record.0.invoice_id'],
            'OpenAPI first' => ['/openapi/affiliates/record', 'data.record.0.invoice_id', '/affbuyrecord', 'data.0.invoiceid'],
        ];
    }

    #[DataProvider('purchaseRecordRoutes')]
    public function test_repeated_purchase_record_requests_confirm_only_the_authenticated_affiliates_invoices(
        string $first, string $firstInvoicePath, string $second, string $secondInvoicePath
    ): void {
        $this->seedInvoice(201, 17, 100);
        DB::table('invoice_items')->insert([
            'id' => 6501, 'invoice_id' => 201, 'rel_id' => 2201, 'type' => 'other', 'amount' => 20,
        ]);
        $this->seedInvoice(202, 18, 80);
        $this->getJson($first.'?uid=8')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath($firstInvoicePath, 201);
        $this->assertInvoiceConfirmed(201, 10);
        $this->assertDatabaseHas('invoice_items', ['id' => 6501, 'is_aff' => 0]);
        $this->assertAffiliate(7, 60, 0, 70, 1);
        $this->assertDatabaseHas('invoices', ['id' => 202, 'is_aff' => 0]);
        $this->assertAffiliate(8, 50, 0, 60, 0);

        $firstConfirmation = DB::table('invoices')->where('id', 201)->value('aff_sure_time');
        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_bates' => 25]);
        $this->getJson($second)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath($secondInvoicePath, 201)
            ->assertJsonPath(str_replace(['.invoiceid', '.invoice_id'], '.commission', $secondInvoicePath), 10);
        $this->assertInvoiceConfirmed(201, 10);
        $this->assertSame($firstConfirmation, DB::table('invoices')->where('id', 201)->value('aff_sure_time'));
        $this->assertAffiliate(7, 60, 0, 70, 1);
        $this->assertAffiliate(8, 50, 0, 60, 0);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cron_catches_up_multiple_overdue_invoices_and_respects_payment_eligibility(): void
    {
        $this->seedInvoice(201, 17, 100);
        $this->seedInvoice(202, 17, 30);
        $this->seedInvoice(203, 17, 70, ['paid_time' => $this->now - 3600]);
        $this->seedInvoice(204, 17, 100, ['status' => 'Refunded']);
        $this->seedInvoice(205, 17, 100, ['delete_time' => $this->now]);
        $this->seedInvoice(206, 17, 100, ['use_credit_limit' => 1]);
        $this->seedInvoice(207, 17, 50, ['use_credit_limit' => 1, 'invoice_id' => 299]);
        DB::table('invoices')->insert([
            'id' => 299, 'uid' => 17, 'type' => 'credit_limit', 'subtotal' => 50,
            'status' => 'Paid', 'paid_time' => $this->now - 3 * 86400,
        ]);
        $this->seedInvoice(208, 18, 80);
        $this->seedInvoice(209, 17, 100, ['status' => 'Unpaid']);
        $this->seedInvoice(210, 17, 100, ['use_credit_limit' => 1, 'invoice_id' => 298]);
        DB::table('invoices')->insert([
            'id' => 298, 'uid' => 17, 'type' => 'credit_limit', 'subtotal' => 100, 'status' => 'Unpaid',
        ]);

        $cron = new Cron;
        $cron->updateCommission();
        $cron->updateCommission();

        $this->assertInvoiceConfirmed(201, 10);
        $this->assertInvoiceConfirmed(202, 3);
        $this->assertInvoiceConfirmed(207, 5);
        $this->assertInvoiceConfirmed(208, 8);
        foreach ([203, 204, 205, 206, 209, 210, 298, 299] as $invoiceId) {
            $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'is_aff' => 0]);
        }
        foreach ([203, 204, 205, 206, 209, 210] as $invoiceId) {
            $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'is_aff' => 0]);
        }
        $this->assertAffiliate(7, 68, 7, 85, 4);
        $this->assertAffiliate(8, 58, 0, 68, 1);

        DB::table('invoices')->where('id', 298)->update(['status' => 'Paid', 'paid_time' => $this->now]);
        $cron->updateCommission();
        $this->assertInvoiceConfirmed(210, 10);
        $this->assertAffiliate(7, 78, 7, 95, 5);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_client_purchase_record_renders_dates_without_a_string_or_epoch_sentinel(): void
    {
        config(['app.timezone' => 'Asia/Shanghai']);
        $this->seedInvoice(201, 17, 100, ['status' => 'Refunded']);
        $this->seedInvoice(202, 17, 100, ['paid_time' => $this->now - 3600]);
        $this->seedInvoice(203, 17, 100, [
            'is_aff' => 1, 'aff_sure_time' => $this->now - 600, 'aff_commission' => 10,
            'aff_commmission_bates' => 10, 'aff_commmission_bates_type' => 2,
        ]);
        $this->seedInvoice(204, 17, 100, ['status' => 'Refunded', 'paid_time' => 0]);
        $response = $this->getJson('/affbuyrecord')->assertOk()->assertJsonPath('status', 200);
        $records = array_column($response->json('data'), null, 'invoiceid');

        $this->assertSame($this->now - 86400, $records[201]['paid_time']);
        $this->assertSame($this->now - 3600 + 2 * 86400, $records[202]['paid_time']);
        $this->assertSame(0, $records[204]['paid_time']);

        $data = [
            'AffBuyRecord' => $records, 'Lang' => get_lang('chinese'), 'Pages' => '', 'Total' => 4, 'Limit' => 10,
        ];
        $renderer = app(BladeRenderer::class);
        $html = $renderer->renderBlade('themes.clientarea.QRuser.affiliates.affbuyrecord', $data);
        $this->assertStringNotContainsString('1970-01-01', $html);
        $this->assertStringContainsString(date('Y-m-d H:i', $this->now - 86400), $html);
        $this->assertStringContainsString(date('Y-m-d H:i', $this->now - 600), $html);
    }

    public function test_refund_reconciliation_claws_back_only_against_the_recommender_and_is_repeatable(): void
    {
        $this->seedInvoice(201, 17, 100);
        $settlement = app(AffiliateCommissionSettlement::class);
        $settlement->confirmForAffiliate(7);
        $this->assertInvoiceConfirmed(201, 10);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'aff_commission_affiliate_id' => 107]);

        DB::table('affiliates_user_setting')->where('uid', 7)->update(['affiliate_bates' => 25]);
        DB::table('affiliates_user')->where('uid', 17)->update(['affid' => 108]);

        DB::table('accounts')->insert([
            ['id' => 1, 'invoice_id' => 201, 'amount_out' => 40, 'refund' => 1],
            ['id' => 2, 'invoice_id' => 201, 'amount_out' => 15, 'refund' => 0],
        ]);
        DB::table('credit')->insert([
            ['id' => 1, 'uid' => 17, 'relid' => 201, 'amount' => -10, 'description' => 'Credit Removed from Invoice #201'],
            ['id' => 2, 'uid' => 17, 'relid' => 201, 'amount' => 10, 'description' => 'Unrelated customer credit'],
        ]);

        $settlement->reconcileRefunds(201);
        $settlement->reconcileRefunds(201);

        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertDatabaseHas('accounts', ['id' => 2, 'aff_refund' => 0]);
        $this->assertDatabaseHas('credit', ['id' => 1, 'aff_refund' => 1]);
        $this->assertDatabaseHas('credit', ['id' => 2, 'aff_refund' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 5]);
        $this->assertAffiliate(7, 55, 0, 65, 0);
        $this->assertAffiliate(8, 50, 0, 60, 0);
        $this->assertAffiliate(17, 50, 0, 60, 0);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_historical_confirmed_invoice_without_referrer_snapshot_uses_its_existing_referral(): void
    {
        $this->seedInvoice(201, 17, 100, [
            'is_aff' => 1, 'aff_sure_time' => $this->now - 86400, 'aff_commission' => 10,
            'aff_commmission_bates' => 10, 'aff_commmission_bates_type' => 2,
        ]);
        DB::table('affiliates')->where('uid', 7)->update(['balance' => 60, 'sum' => 70, 'payamount' => 1]);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 25, 'refund' => 1]);

        app(AffiliateCommissionSettlement::class)->reconcileRefunds(201);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'aff_commission' => 7.5]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertAffiliate(7, 57.5, 0, 67.5, 1);
        $this->assertAffiliate(17, 50, 0, 60, 0);
    }

    public function test_capped_refund_cannot_create_negative_commission_or_withdrawable_balance(): void
    {
        $this->seedInvoice(201, 17, 100, [
            'is_aff' => 1, 'aff_sure_time' => $this->now - 86400, 'aff_commission' => 10,
            'aff_commmission_bates' => 10, 'aff_commmission_bates_type' => 2, 'aff_commission_affiliate_id' => 107,
        ]);
        DB::table('affiliates')->where('uid', 7)->update(['balance' => 2, 'sum' => 12, 'payamount' => 1]);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 150, 'refund' => 1]);

        $settlement = app(AffiliateCommissionSettlement::class);
        $settlement->reconcileRefunds(201);
        $settlement->reconcileRefunds(201);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'aff_commission' => 0]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertAffiliate(7, 0, 0, 10, 1);
    }

    public function test_partial_refund_before_confirmation_is_only_subtracted_once(): void
    {
        $this->seedInvoice(201, 17, 100);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 30, 'refund' => 1]);
        DB::table('credit')->insert([
            'id' => 1, 'uid' => 17, 'relid' => 201, 'amount' => -10, 'description' => 'Credit Removed from Invoice #201',
        ]);

        $settlement = app(AffiliateCommissionSettlement::class);
        $settlement->confirmForAffiliate(7);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 6]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertDatabaseHas('credit', ['id' => 1, 'aff_refund' => 1]);
        $this->assertAffiliate(7, 56, 0, 66, 1);

        $settlement->reconcileRefunds(201);
        $settlement->confirmForAffiliate(7);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 6]);
        $this->assertAffiliate(7, 56, 0, 66, 1);
    }

    public function test_write_failure_rolls_back_invoice_children_affiliate_and_refund_markers(): void
    {
        $this->seedInvoice(201, 17, 100);
        $this->seedInvoice(202, 17, 20);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 30, 'refund' => 1]);
        $table = DB::getTablePrefix().'affiliates';
        $this->rejectDatabaseWrite('synthetic_settlement_failure', 'UPDATE OF balance', $table,
            'Synthetic settlement write failure');

        $failure = null;
        try {
            app(AffiliateCommissionSettlement::class)->confirmForAffiliate(7);
        } catch (QueryException $e) {
            $failure = $e;
        }

        $this->assertInstanceOf(QueryException::class, $failure);
        $this->assertStringContainsString('Synthetic settlement write failure', $failure->getMessage());
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 0, 'aff_commission' => 0, 'aff_sure_time' => 0]);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 201, 'is_aff' => 0, 'aff_commission' => 0, 'aff_sure_time' => 0]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => 202, 'is_aff' => 0]);
        $this->assertAffiliate(7, 50, 0, 60, 0);
        $this->assertSame(0, DB::transactionLevel());

        DB::unprepared('DROP TRIGGER synthetic_settlement_failure');
        app(AffiliateCommissionSettlement::class)->confirmForAffiliate(7);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 7]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertInvoiceConfirmed(202, 2);
        $this->assertAffiliate(7, 59, 0, 69, 2);
    }

    public function test_confirmed_refund_rolls_back_when_the_marker_write_fails(): void
    {
        $this->seedInvoice(201, 17, 100);
        $settlement = app(AffiliateCommissionSettlement::class);
        $settlement->confirmForAffiliate(7);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 30, 'refund' => 1]);

        $table = DB::getTablePrefix().'accounts';
        $this->rejectDatabaseWrite('synthetic_refund_failure', 'UPDATE OF aff_refund', $table,
            'Synthetic refund marker failure');
        $failure = null;
        try {
            $settlement->reconcileRefunds(201);
        } catch (QueryException $e) {
            $failure = $e;
        }

        $this->assertInstanceOf(QueryException::class, $failure);
        $this->assertStringContainsString('Synthetic refund marker failure', $failure->getMessage());
        $this->assertInvoiceConfirmed(201, 10);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 0]);
        $this->assertAffiliate(7, 60, 0, 70, 1);
        $this->assertSame(0, DB::transactionLevel());

        DB::unprepared('DROP TRIGGER synthetic_refund_failure');
        $settlement->reconcileRefunds(201);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 7]);
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertAffiliate(7, 57, 0, 67, 1);
    }

    public function test_purchase_records_project_pending_refunds_without_applying_them(): void
    {
        $this->seedInvoice(201, 17, 100);
        $this->getJson('/affbuyrecord')->assertOk()->assertJsonPath('data.0.commission', 10);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_out' => 30, 'refund' => 1]);

        foreach (['/affbuyrecord' => 'data.0.commission', '/openapi/affiliates/record' => 'data.record.0.commission'] as $url => $commissionPath) {
            $this->getJson($url)->assertOk()->assertJsonPath('status', 200)->assertJsonPath($commissionPath, 7);
        }
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 0]);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 10]);
        $this->assertAffiliate(7, 60, 0, 70, 1);

        $cron = new Cron;
        $cron->updateCommission();
        $cron->updateCommission();
        $this->assertDatabaseHas('accounts', ['id' => 1, 'aff_refund' => 1]);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'is_aff' => 1, 'aff_commission' => 7]);
        $this->assertAffiliate(7, 57, 0, 67, 1);
    }

    public function test_admin_ledger_refund_reconciles_confirmed_commission_through_the_real_route(): void
    {
        $this->seedInvoice(201, 17, 100);
        app(AffiliateCommissionSettlement::class)->confirmForAffiliate(7);
        DB::table('accounts')->insert(['id' => 1, 'invoice_id' => 201, 'amount_in' => 100, 'trans_id' => 'synthetic-receipt']);
        DB::table('orders')->where('invoiceid', 201)->update(['delete_time' => $this->now]);
        $this->prepareAdminRefund();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/refund', ['id' => 1, 'amount' => 30, 'type' => 'only'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', ['refund' => 1, 'amount_out' => 30, 'invoice_id' => 201, 'aff_refund' => 1]);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'status' => 'Paid', 'aff_commission' => 7]);
        $this->assertAffiliate(7, 57, 0, 67, 1);
        $this->assertAffiliate(17, 50, 0, 60, 0);
        $this->assertSame(0, DB::transactionLevel());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/refund', ['id' => 1, 'amount' => 80, 'type' => 'only'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(1, DB::table('accounts')->where('refund', 1)->count());
        $this->assertAffiliate(7, 57, 0, 67, 1);
        $this->postJson('/admin/invoice/refund', ['id' => 1, 'amount' => 70, 'type' => 'only'])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'status' => 'Refunded', 'aff_commission' => 0]);
        $this->assertAffiliate(7, 50, 0, 60, 0);
    }

    public function test_combined_refunds_share_limits_across_receipts_and_reconcile_actual_allocations(): void
    {
        $this->seedPaidCombination();
        $this->prepareAdminRefund();

        $this->refundCombinationReceipt(1, '14.99')->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 250, 'status' => 'Refunded']);
        $this->assertDatabaseHas('invoices', ['id' => 202, 'status' => 'Paid', 'aff_commission' => '2.51']);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'status' => 'Paid', 'aff_commission' => '10.00']);
        $this->assertDatabaseHas('invoices', ['id' => 203, 'status' => 'Paid', 'aff_commission' => '3.00']);

        $this->refundCombinationReceipt(2, '50.00')->assertJsonPath('status', 200);
        $this->assertDatabaseHas('accounts', [
            'invoice_id' => 202, 'refund' => 2, 'amount_out' => '25.01', 'delete_time' => 1, 'aff_refund' => 1,
        ]);
        $this->assertDatabaseHas('accounts', [
            'invoice_id' => 201, 'refund' => 2, 'amount_out' => '24.99', 'delete_time' => 1, 'aff_refund' => 1,
        ]);
        $this->assertDatabaseHas('invoices', ['id' => 202, 'status' => 'Refunded', 'aff_commission' => '0.00']);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'status' => 'Paid', 'aff_commission' => '7.51']);
        $this->assertDatabaseMissing('accounts', ['invoice_id' => 203, 'delete_time' => 1]);
        $this->assertAffiliate(7, 60.51, 0, 70.51, 2);

        $this->refundCombinationReceipt(1, '')->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => 201, 'status' => 'Paid', 'aff_commission' => '2.00']);
        $this->refundCombinationReceipt(1, '0.01')->assertJsonPath('status', 400);
        $this->refundCombinationReceipt(2, '50.00')->assertJsonPath('status', 200);

        $allocations = DB::table('accounts')->where('delete_time', 1)->selectRaw('invoice_id, SUM(amount_out) as total')
            ->groupBy('invoice_id')->orderBy('invoice_id')->pluck('total', 'invoice_id')->map(fn ($value) => (float) $value)->all();
        $this->assertSame([201 => 100.0, 202 => 40.0, 203 => 30.0], $allocations);
        $this->assertSame(170.0, (float) DB::table('accounts')->where('invoice_id', 250)->sum('amount_out'));
        $this->assertSame(6, DB::table('accounts')->where('delete_time', 1)->where('aff_refund', 1)->count());
        foreach ([201, 202, 203] as $id) {
            $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'Refunded', 'aff_commission' => '0.00']);
            app(AffiliateCommissionSettlement::class)->reconcileRefunds($id);
        }
        $this->assertAffiliate(7, 50, 0, 60, 0);
    }

    public function test_failed_combined_allocation_rolls_back_all_ledger_and_invoice_changes(): void
    {
        $this->seedPaidCombination();
        $this->prepareAdminRefund();
        $this->rejectDatabaseWrite('reject_second_combined_allocation', 'INSERT', 'shd_accounts',
            'Synthetic allocation failure', 'NEW.delete_time = 1 AND NEW.invoice_id = 201');

        $this->refundCombinationReceipt(1, '50.00')->assertJsonPath('status', 400);

        $this->assertDatabaseCount('accounts', 2);
        foreach ([201 => 10, 202 => 4, 203 => 3, 250 => 0] as $id => $commission) {
            $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'Paid', 'aff_commission' => $commission]);
        }
        $this->assertAffiliate(7, 67, 0, 77, 3);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_combined_refund_counts_a_legacy_allocation_after_its_receipt_was_removed(): void
    {
        $this->seedPaidCombination();
        $this->prepareAdminRefund();
        DB::table('accounts')->insert([
            ['invoice_id' => 250, 'refund' => 89, 'amount_out' => '10.99', 'delete_time' => 0],
            ['invoice_id' => 202, 'refund' => 89, 'amount_out' => '10.99', 'delete_time' => 1],
        ]);

        $this->refundCombinationReceipt(2, '50.00')->assertJsonPath('status', 200);

        $this->assertDatabaseHas('accounts', [
            'invoice_id' => 202, 'refund' => 2, 'amount_out' => '29.01', 'delete_time' => 1, 'aff_refund' => 1,
        ]);
        $this->assertDatabaseHas('accounts', [
            'invoice_id' => 201, 'refund' => 2, 'amount_out' => '20.99', 'delete_time' => 1, 'aff_refund' => 1,
        ]);
        $this->assertDatabaseHas('invoices', ['id' => 202, 'status' => 'Refunded', 'aff_commission' => '0.00']);
        $this->assertAffiliate(7, 60.91, 0, 70.91, 2);
    }

    private function seedPaidCombination(): void
    {
        $this->seedInvoice(201, 17, 100);
        $this->seedInvoice(202, 17, 40);
        $this->seedInvoice(203, 17, 30);
        app(AffiliateCommissionSettlement::class)->confirmForAffiliate(7);
        DB::table('invoices')->insert(['id' => 250, 'uid' => 17, 'type' => 'combine', 'subtotal' => 170]);
        DB::table('invoice_items')->insert([
            ['id' => 4102, 'invoice_id' => 250, 'rel_id' => 201, 'amount' => 100, 'type' => 'combine', 'uid' => 17],
            ['id' => 4101, 'invoice_id' => 250, 'rel_id' => 202, 'amount' => 40, 'type' => 'combine', 'uid' => 17],
            ['id' => 4103, 'invoice_id' => 250, 'rel_id' => 203, 'amount' => 30, 'type' => 'combine', 'uid' => 17],
        ]);
        DB::table('accounts')->insert([
            ['id' => 1, 'invoice_id' => 250, 'amount_in' => 70, 'trans_id' => 'synthetic-first-receipt'],
            ['id' => 2, 'invoice_id' => 250, 'amount_in' => 100, 'trans_id' => 'synthetic-second-receipt'],
        ]);
    }

    private function prepareAdminRefund(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin']);
        $controller = (new \ReflectionClass(InvoiceController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Controller::class, 'request'))->setValue($controller, new Request);
        (new \ReflectionProperty(InvoiceController::class, 'lang'))
            ->setValue($controller, ['Invoice_admin_refund' => 'Synthetic refund for customer %s invoice %s amount %s']);
        $this->app->instance(InvoiceController::class, $controller);
    }

    private function refundCombinationReceipt(int $receiptId, string $amount): \Illuminate\Testing\TestResponse
    {
        return $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/invoice/refund', ['id' => $receiptId, 'amount' => $amount, 'type' => 'only'])
            ->assertOk();
    }

    private function seedInvoice(int $id, int $customer, int $subtotal, array $overrides = []): void
    {
        DB::table('invoices')->insert($overrides + [
            'id' => $id, 'uid' => $customer, 'subtotal' => $subtotal,
            'paid_time' => $this->now - 3 * 86400, 'create_time' => $this->now - 4 * 86400,
        ]);
        DB::table('orders')->insert([
            'id' => $id + 1000, 'uid' => $customer, 'invoiceid' => $id,
            'create_time' => $this->now - 4 * 86400, 'amount' => $subtotal,
        ]);
        DB::table('host')->insert(['id' => $id + 2000, 'uid' => $customer, 'productid' => 101, 'orderid' => $id + 1000]);
        DB::table('invoice_items')->insert([
            'id' => $id + 3000, 'invoice_id' => $id, 'rel_id' => $id + 2000,
            'type' => 'host', 'amount' => $subtotal,
        ]);
    }

    private function assertInvoiceConfirmed(int $invoiceId, int $commission): void
    {
        $invoice = DB::table('invoices')->find($invoiceId);
        $item = DB::table('invoice_items')->where('invoice_id', $invoiceId)->where('type', 'host')->sole();
        foreach ([$invoice, $item] as $row) {
            $this->assertSame(1, $row->is_aff);
            $this->assertSame((float) $commission, (float) $row->aff_commission);
            $this->assertSame(10.0, (float) $row->aff_commmission_bates);
            $this->assertSame(2, $row->aff_commmission_bates_type);
            $this->assertGreaterThanOrEqual($this->now, $row->aff_sure_time);
        }
        $this->assertSame($invoice->aff_sure_time, $item->aff_sure_time);
    }

    private function assertAffiliate(int $uid, float $balance, float $pending, float $total, int $payments): void
    {
        $row = DB::table('affiliates')->where('uid', $uid)->sole();
        $this->assertSame($balance, round((float) $row->balance, 2));
        $this->assertSame($pending, round((float) $row->audited_balance, 2));
        $this->assertSame($total, round((float) $row->sum, 2));
        $this->assertSame($payments, $row->payamount);
        $this->assertSame(6.0, (float) $row->withdrawn);
        $this->assertSame(4.0, (float) $row->withdraw_ing);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('username');
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('prefix');
            $table->string('suffix');
        });
        Schema::create('affiliates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            foreach (['balance', 'audited_balance', 'withdrawn', 'withdraw_ing', 'sum'] as $field) {
                $table->decimal($field, 12, 2)->default(0);
            }
            $table->integer('payamount')->default(0);
            $table->integer('updated_time')->default(0);
        });
        Schema::create('affiliates_user', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('affid');
        });
        Schema::create('affiliates_user_setting', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            foreach (['affiliate_enabled', 'affiliate_is_reorder', 'affiliate_is_renew'] as $field) {
                $table->integer($field)->default(1);
            }
            foreach (['affiliate_type', 'affiliate_renew_type', 'affiliate_reorder_type'] as $field) {
                $table->integer($field)->default(2);
            }
            foreach (['affiliate_renew', 'affiliate_reorder', 'affiliate_bates'] as $field) {
                $table->decimal($field, 12, 2)->default(10);
            }
        });
        Schema::create('affiliate_ladder', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('turnover', 12, 2);
            $table->decimal('bates', 12, 2);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->string('status')->default('Paid');
            $table->string('type')->default('product');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->string('payment')->default('synthetic-gateway');
            foreach (['create_time', 'paid_time', 'delete_time', 'is_delete', 'use_credit_limit', 'invoice_id', 'aff_commission_affiliate_id'] as $field) {
                $table->integer($field)->default(0);
            }
            $this->commissionColumns($table);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoice_id');
            $table->integer('rel_id');
            $table->integer('uid')->default(17);
            $table->integer('delete_time')->default(0);
            $table->string('type');
            $table->decimal('amount', 12, 2);
            $this->commissionColumns($table);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('invoiceid');
            $table->integer('create_time');
            $table->integer('delete_time')->default(0);
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('Active');
            $table->string('payment')->default('synthetic-gateway');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('productid');
            $table->integer('orderid');
            $table->string('domainstatus')->default('Active');
            $table->string('domain')->default('test.example.invalid');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
        });
        Schema::create('affiliates_products_setting', function (Blueprint $table): void {
            $table->integer('pid')->primary();
            $table->integer('affiliate_enabled');
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid')->default(17);
            $table->integer('invoice_id');
            foreach (['currency', 'gateway', 'description', 'trans_id'] as $field) {
                $table->string($field)->default('');
            }
            $table->decimal('amount_out', 12, 2)->default(0);
            $table->decimal('amount_in', 12, 2)->default(0);
            foreach (['refund', 'aff_refund', 'delete_time', 'create_time', 'pay_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('relid');
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->increments('id');
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
    }

    private function commissionColumns(Blueprint $table): void
    {
        foreach (['is_aff', 'aff_sure_time', 'aff_commmission_bates_type'] as $field) {
            $table->integer($field)->default(0);
        }
        foreach (['aff_commission', 'aff_commmission_bates'] as $field) {
            $table->decimal($field, 12, 2)->default(0);
        }
    }
}
