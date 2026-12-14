<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RefundAuditCommandTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = ['accounts', 'invoices', 'invoice_items', 'credit'];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run through scripts/test-mysql57.sh for isolated MySQL.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(self::TABLES);
    }

    public function test_valid_partial_combined_and_wallet_refunds_do_not_raise_findings(): void
    {
        $this->invoice(101, 'Paid');
        $this->account(1, 101, '70.00');
        $this->account(2, 101, '70.00', refund: 1);
        $this->wallet(101, '30.00'); // The invoice still has its wallet payment.
        DB::table('invoices')->where('id', 101)->update(['credit' => '30.00', 'total' => '70.00']);

        $this->invoice(102, 'Refunded');
        $this->account(3, 102, '70.00');
        $this->account(4, 102, '70.00', refund: 3);
        $this->wallet(102, '30.00');
        $this->wallet(102, '-30.00', returned: true);

        $this->invoice(103, 'Paid', 'combine');
        $this->invoice(104, 'Paid');
        DB::table('invoice_items')->insert(['invoice_id' => 103, 'rel_id' => 104, 'uid' => 7, 'type' => 'combine']);
        $this->account(5, 103, '100.00');
        $this->account(6, 103, '60.00', refund: 5);
        $this->account(7, 104, '60.00', refund: 5, deleted: 1); // Child mirror of the parent refund.
        $this->account(8, 101, '99.00', refund: 999, deleted: 1); // Inactive ordinary refund.

        $report = $this->audit();
        $this->assertNull($report['invoice_id']);
        $this->assertSame([
            'over_refund' => 0, 'orphan_refund' => 0, 'customer_mismatch' => 0,
            'paid_fully_refunded' => 0, 'refunded_with_balance' => 0,
        ], $report['counts']);
        foreach ($report['samples'] as $samples) {
            $this->assertSame([], $samples);
        }
    }

    public function test_audit_counts_findings_independent_of_sample_limit_and_does_not_write(): void
    {
        $this->invoice(201, 'Paid');
        $this->account(11, 201, '40.00');
        $this->account(12, 201, '60.00');
        $this->account(13, 201, '25.00', refund: 11);
        $this->account(14, 201, '20.00', refund: 11);

        $this->invoice(202, 'Unpaid');
        $this->account(15, 202, '1.00', refund: 999);
        $this->account(16, 202, '2.00', refund: 998);
        $this->account(17, 202, '3.00', refund: 11, uid: 8);

        $this->invoice(203, 'Paid');
        $this->account(18, 203, '70.00');
        $this->account(19, 203, '70.00', refund: 18);
        $this->wallet(203, '30.00');
        $this->wallet(203, '-30.00', returned: true);

        $this->invoice(204, 'Refunded');
        $this->account(20, 204, '100.00');
        $this->account(21, 204, '50.00', refund: 20);
        $this->account(22, 202, '10.00', deleted: 1);
        $this->account(23, 202, '1.00', refund: 22);
        $before = $this->snapshot();

        DB::enableQueryLog();
        $report = $this->audit(['--limit' => 1]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^\s*(?:select|show)\b/i', $query['query']);
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([
            'over_refund' => 1, 'orphan_refund' => 3, 'customer_mismatch' => 1,
            'paid_fully_refunded' => 1, 'refunded_with_balance' => 1,
        ], $report['counts']);
        foreach ($report['samples'] as $samples) {
            $this->assertCount(1, $samples);
        }
        $this->assertSame(['invoice_id' => 201, 'receipt_id' => 11, 'received_amount' => '40.00', 'refunded_amount' => '48.00'],
            $report['samples']['over_refund'][0]);
        $this->assertSame(['invoice_id' => 203, 'remaining_amount' => '0.00', 'refunded_amount' => '100.00'],
            $report['samples']['paid_fully_refunded'][0]);
        $this->assertSame(['invoice_id' => 204, 'remaining_amount' => '50.00', 'refunded_amount' => '50.00'],
            $report['samples']['refunded_with_balance'][0]);
        $this->assertStringNotContainsString('private-transaction-fixture', json_encode($report, JSON_THROW_ON_ERROR));

        $scoped = $this->audit(['--invoice' => 203]);
        $this->assertSame(203, $scoped['invoice_id']);
        $this->assertSame([
            'over_refund' => 0, 'orphan_refund' => 0, 'customer_mismatch' => 0,
            'paid_fully_refunded' => 1, 'refunded_with_balance' => 0,
        ], $scoped['counts']);
        $this->assertSame(203, $scoped['samples']['paid_fully_refunded'][0]['invoice_id']);

        $scopedToRefund = $this->audit(['--invoice' => 202]);
        $this->assertSame(1, $scopedToRefund['counts']['over_refund']);
        $this->assertSame(3, $scopedToRefund['counts']['orphan_refund']);
        $this->assertSame(1, $scopedToRefund['counts']['customer_mismatch']);
    }

    public function test_audit_rejects_invalid_ranges_and_reports_unavailable_data(): void
    {
        foreach ([['--invoice' => 0], ['--invoice' => '1e3'], ['--limit' => 0], ['--limit' => 101]] as $options) {
            $this->assertSame(1, Artisan::call('zjmf:audit-refunds', $options + ['--json' => true]));
        }

        Schema::drop('accounts');
        $this->assertSame(1, Artisan::call('zjmf:audit-refunds', ['--json' => true]));
        $this->assertSame('unavailable', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status']);
    }

    private function audit(array $options = []): array
    {
        $exitCode = Artisan::call('zjmf:audit-refunds', $options + ['--json' => true]);
        $output = Artisan::output();
        $this->assertSame(0, $exitCode, $output);
        $report = json_decode($output, true);
        $this->assertIsArray($report, $output);
        $this->assertSame('complete', $report['status']);

        return $report;
    }

    private function snapshot(): array
    {
        return array_map(fn (string $table): array => DB::table($table)->orderBy('id')->get()
            ->map(fn (object $row): array => (array) $row)->all(), self::TABLES);
    }

    private function invoice(int $id, string $status, string $type = 'product'): void
    {
        DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'status' => $status, 'type' => $type,
            'subtotal' => '100.00', 'total' => '100.00', 'paid_time' => $status === 'Unpaid' ? 0 : 100]);
    }

    private function account(int $id, int $invoice, string $amount, int $refund = 0, int $uid = 7, int $deleted = 0): void
    {
        DB::table('accounts')->insert(['id' => $id, 'invoice_id' => $invoice, 'uid' => $uid, 'refund' => $refund,
            'amount_in' => $refund === 0 ? $amount : '0.00', 'amount_out' => $refund === 0 ? '0.00' : $amount,
            'delete_time' => $deleted, 'create_time' => $refund === 0 ? 100 : 200, 'trans_id' => 'private-transaction-fixture']);
    }

    private function wallet(int $invoice, string $amount, bool $returned = false): void
    {
        DB::table('credit')->insert(['uid' => 7, 'relid' => $invoice, 'amount' => $amount,
            'create_time' => $returned ? 200 : 100,
            'description' => ($returned ? 'Credit Removed from Invoice #' : 'Credit Applied to Invoice #').$invoice]);
    }
}
