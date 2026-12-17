<?php

namespace Tests\Feature;

use App\Services\Admin\Hosts\HostBilling;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/**
 * The product refund path behind /admin/clients_services/refund. It had no positive
 * coverage after the gateway suites were removed, even though the endpoint still
 * ships; these cases pin the three refund schemes, the idempotency guard and the
 * credit ledger entry.
 */
final class HostProductRefundWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    private const ADMIN = ['id' => 1, 'is_sale' => 0, 'only_mine' => 0, 'cat_ownerless' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'host', 'invoices', 'invoice_items',
            'accounts', 'credit', 'user', 'admin_log', 'activity_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '0.00', 'defaultgateway' => 'bank', 'sale_id' => 0]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
    }

    public function test_a_full_refund_records_one_payout_and_the_second_attempt_is_refused(): void
    {
        $this->paidHost(['nextduedate' => time() + 86400, 'regdate' => time() - 86400 * 29, 'amount' => '100.00']);
        $billing = app(HostBilling::class);

        $this->assertSame(200, $billing->refund(['hid' => 51, 'refund_method' => 'full', 'refund_type' => 'only'], self::ADMIN)['status']);
        $payout = DB::table('accounts')->where('description', '产品退款')->get();
        $this->assertCount(1, $payout);
        $this->assertSame('100.00', number_format((float) $payout[0]->amount_out, 2, '.', ''));
        // Nothing is credited back when the admin chose a gateway refund.
        $this->assertSame('0.00', number_format((float) DB::table('clients')->where('id', 7)->value('credit'), 2, '.', ''));

        $second = $billing->refund(['hid' => 51, 'refund_method' => 'full', 'refund_type' => 'only'], self::ADMIN);
        $this->assertSame(400, $second['status']);
        $this->assertCount(1, DB::table('accounts')->where('description', '产品退款')->get());
    }

    public function test_refunding_to_balance_writes_the_payout_the_deposit_and_the_credit_log(): void
    {
        $this->paidHost(['nextduedate' => time() + 86400, 'regdate' => time() - 86400 * 29, 'amount' => '50.00']);

        $result = app(HostBilling::class)->refund(
            ['hid' => 51, 'refund_method' => 'full', 'refund_type' => 'addascredit'], self::ADMIN);

        $this->assertSame(200, $result['status']);
        $this->assertSame('50.00', number_format((float) DB::table('accounts')->where('description', '退款至余额入账')->value('amount_in'), 2, '.', ''));
        $this->assertSame('50.00', number_format((float) DB::table('clients')->where('id', 7)->value('credit'), 2, '.', ''));
        $this->assertGreaterThan(0, DB::table('credit')->count());
    }

    public function test_the_day_scheme_prorates_the_remaining_billing_period(): void
    {
        $period = 86400 * 30;
        $this->paidHost(['nextduedate' => time() + (int) ($period / 2), 'regdate' => time() - (int) ($period / 2), 'amount' => '60.00']);

        $result = app(HostBilling::class)->refund(
            ['hid' => 51, 'refund_method' => 'day', 'refund_type' => 'only'], self::ADMIN);

        $this->assertSame(200, $result['status']);
        // Roughly half the period remains, so roughly half of the 60.00 is refunded.
        $refunded = (float) DB::table('accounts')->where('description', '产品退款')->value('amount_out');
        $this->assertGreaterThan(29.0, $refunded);
        $this->assertLessThanOrEqual(30.0, $refunded);
    }

    public function test_the_custom_scheme_rejects_an_amount_above_the_paid_total(): void
    {
        $this->paidHost(['nextduedate' => time() + 86400, 'regdate' => time() - 86400 * 29, 'amount' => '40.00']);
        $billing = app(HostBilling::class);

        $tooMuch = $billing->refund(['hid' => 51, 'refund_method' => 'custom', 'amount' => '40.01', 'refund_type' => 'only'], self::ADMIN);
        $this->assertSame(400, $tooMuch['status']);
        $this->assertCount(0, DB::table('accounts')->where('description', '产品退款')->get());

        $partial = $billing->refund(['hid' => 51, 'refund_method' => 'custom', 'amount' => '12.34', 'refund_type' => 'only'], self::ADMIN);
        $this->assertSame(200, $partial['status']);
        $this->assertSame('12.34', number_format((float) DB::table('accounts')->where('description', '产品退款')->value('amount_out'), 2, '.', ''));
    }

    public function test_an_unknown_scheme_or_a_foreign_host_is_refused(): void
    {
        $this->paidHost(['nextduedate' => time() + 86400, 'regdate' => time() - 86400 * 29, 'amount' => '10.00']);
        $billing = app(HostBilling::class);

        $this->assertSame(400, $billing->refund(['hid' => 51, 'refund_method' => 'weekly', 'refund_type' => 'only'], self::ADMIN)['status']);
        $this->assertSame(400, $billing->refund(['hid' => 999, 'refund_method' => 'full', 'refund_type' => 'only'], self::ADMIN)['status']);
        $restricted = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0, 'sale_id' => 3];
        $this->assertSame(400, $billing->refund(['hid' => 51, 'refund_method' => 'full', 'refund_type' => 'only'], $restricted)['status']);
    }

    private function paidHost(array $options): void
    {
        DB::table('host')->insert([
            'id' => 51, 'uid' => 7, 'productid' => 11, 'domain' => 'refund.example.test',
            'domainstatus' => 'Active', 'billingcycle' => 'monthly',
            'regdate' => $options['regdate'], 'nextduedate' => $options['nextduedate'],
        ]);
        DB::table('invoices')->insert([
            'id' => 71, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'delete_time' => 0,
            'subtotal' => $options['amount'], 'total' => $options['amount'], 'paid_time' => time() - 86400 * 29,
        ]);
        DB::table('invoice_items')->insert([
            'id' => 21, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 51, 'type' => 'host',
            'amount' => $options['amount'], 'delete_time' => 0,
        ]);
    }
}