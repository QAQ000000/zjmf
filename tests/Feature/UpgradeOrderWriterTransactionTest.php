<?php

namespace Tests\Feature;

use App\Services\Logic\UpgradeOrderWriter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class UpgradeOrderWriterTransactionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $tables = ['configuration', 'clients', 'products', 'host', 'invoices', 'invoice_items',
            'orders', 'upgrades', 'promo_code', 'credit', 'accounts', 'activity_log'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');

        DB::table('configuration')->insert(['setting' => 'upgrade_down_product_config', 'value' => '1']);
        DB::table('clients')->insert(['id' => 7, 'credit' => 10]);
        DB::table('products')->insert([['id' => 10, 'api_type' => 'normal'], ['id' => 20, 'api_type' => 'normal']]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 10]);
    }

    #[TestWith(['product'])]
    #[TestWith(['configuration'])]
    public function test_order_rollback_restores_the_renewal_invoice_promo_and_balance(string $type): void
    {
        DB::table('promo_code')->insert(['code' => 'FIXTURE', 'type' => 'fixed', 'value' => 1, 'used' => 3]);
        DB::table('invoices')->insert(['id' => 50, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'renew']);
        DB::table('invoice_items')->insert(['id' => 51, 'invoice_id' => 50, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41]);
        DB::table('invoices')->insert(['id' => 52, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'upgrade', 'credit' => 3.25]);
        $this->rejectInsert('invoice_items');

        $writer = new UpgradeOrderWriter();
        if ($type === 'product') {
            $result = $writer->writeProductOrder(
                41, 7, '', '9.00', 'FIXTURE', true, ['original_value' => 10, 'new_value' => 20],
                [['type' => 'upgrade', 'description' => 'Fixture', 'amount' => '9.00']],
            );
            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('fixture insert rejected', $result['msg']);
        } else {
            try {
                $writer->writeConfigurationOrder(
                    41, 7, '', '9.00', 'FIXTURE', true, 'Fixture',
                    [['item' => [
                        'original_value' => '1', 'new_value' => '2', 'amountdue' => '9.00', 'recurring_change' => '0',
                        'upgrade_description' => 'Fixture', 'invoices_item_description' => 'Fixture',
                    ], 'invoice_amount' => '9.00']],
                    null,
                );
                $this->fail('Expected the configuration writer to propagate the insert failure');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('fixture insert rejected', $exception->getMessage());
            }
        }

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('invoices', ['id' => 50, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['id' => 51, 'invoice_id' => 50]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        $this->assertDatabaseHas('promo_code', ['code' => 'FIXTURE', 'used' => 3]);
        $this->assertDatabaseCount('invoices', 2);
        foreach (['orders', 'upgrades', 'credit'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    #[TestWith(['product'])]
    #[TestWith(['configuration'])]
    public function test_downgrade_refund_records_the_currency_code_and_rolls_back_a_late_failure(string $type): void
    {
        $this->rejectInsert('credit');
        try {
            $result = $this->writeDowngrade($type);
            $this->assertSame(400, $result['status']);
            $this->assertStringContainsString('fixture insert rejected', $result['msg']);
        } catch (QueryException $error) {
            $this->assertSame('configuration', $type);
            $this->assertStringContainsString('fixture insert rejected', $error->getMessage());
        }

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        foreach (['invoices', 'invoice_items', 'accounts', 'credit', 'orders', 'upgrades'] as $table) {
            $this->assertDatabaseEmpty($table);
        }

        DB::unprepared('DROP TRIGGER reject_fixture_insert');
        $result = $this->writeDowngrade($type);
        if ($type === 'product') {
            $this->assertSame(200, $result['status'], $result['msg'] ?? '');
        }
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('upgrades', 1);

        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 12.25]);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'amount' => 2.25, 'balance' => 12.25]);
        $invoice = DB::table('invoices')->sole();
        $this->assertSame('Refunded', $invoice->status);
        $this->assertSame('', $invoice->payment);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'type' => 'upgrade', 'amount' => 2.25]);
        $receipt = DB::table('accounts')->where('amount_in', 2.25)->sole();
        $this->assertSame('USD', $receipt->currency);
        $this->assertDatabaseHas('accounts', [
            'invoice_id' => $invoice->id, 'refund' => $receipt->id, 'currency' => 'USD', 'amount_out' => 2.25,
        ]);
    }

    #[TestWith(['product'])]
    #[TestWith(['configuration'])]
    public function test_replacing_an_upgrade_restores_only_the_cancelled_invoices_credit(string $type): void
    {
        $this->seedUpgradeInvoice(41, 'Unpaid', 3.25);
        $other = $this->seedUpgradeInvoice(42, 'Unpaid', 4.50);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $result = $this->writeOrder($type, '9.00');
            if ($type === 'product') {
                $this->assertSame(200, $result['status'], $result['msg'] ?? '');
            }
        }

        $this->assertDatabaseHas('invoices', ['id' => $other, 'credit' => 4.50]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 13.25]);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('upgrades', 2);
        $this->assertDatabaseCount('credit', 1);
    }

    #[TestWith(['Paid'])]
    #[TestWith(['Unpaid'])]
    public function test_funded_upgrade_invoice_survives_replacement(string $status): void
    {
        $invoice = $this->seedUpgradeInvoice(41, $status, 0);
        DB::table('accounts')->insert(['uid' => 7, 'invoice_id' => $invoice, 'amount_in' => '3.25']);

        $result = $this->writeOrder('product', '9.00');

        $this->assertSame(400, $result['status']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'status' => $status]);
        $this->assertDatabaseHas('accounts', ['invoice_id' => $invoice, 'amount_in' => '3.25']);
        $this->assertDatabaseCount('invoice_items', 1);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('upgrades', 1);
        $this->assertDatabaseEmpty('credit');
    }

    public function test_replacing_an_upgrade_preserves_an_invoice_shared_with_another_host(): void
    {
        $invoice = $this->seedUpgradeInvoice(41, 'Unpaid', 3.25);
        $order = DB::table('orders')->insertGetId(['uid' => 7, 'invoiceid' => $invoice]);
        DB::table('upgrades')->insert(['uid' => 7, 'order_id' => $order, 'relid' => 42, 'type' => 'product',
            'paid' => 'N', 'status' => 'Pending']);

        $this->assertSame(400, $this->writeOrder('product', '9.00')['status']);

        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'status' => 'Unpaid', 'credit' => '3.25']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '10.00']);
        $this->assertDatabaseCount('orders', 2);
        $this->assertDatabaseCount('upgrades', 2);
        $this->assertDatabaseEmpty('credit');
    }

    private function seedUpgradeInvoice(int $hostId, string $status, float $credit): int
    {
        $invoice = DB::table('invoices')->insertGetId(['uid' => 7, 'status' => $status, 'type' => 'upgrade', 'credit' => $credit]);
        $order = DB::table('orders')->insertGetId(['uid' => 7, 'invoiceid' => $invoice]);
        $upgrade = DB::table('upgrades')->insertGetId(['uid' => 7, 'order_id' => $order, 'relid' => $hostId, 'type' => 'product',
            'paid' => $status === 'Paid' ? 'Y' : 'N', 'status' => 'Pending']);
        DB::table('invoice_items')->insert(['uid' => 7, 'invoice_id' => $invoice, 'type' => 'upgrade', 'rel_id' => $upgrade]);

        return $invoice;
    }

    private function writeDowngrade(string $type): array
    {
        return $this->writeOrder($type, '-2.25', ['code' => 'USD']);
    }

    private function writeOrder(string $type, string $total, ?array $currency = null): array
    {
        $writer = new UpgradeOrderWriter();
        if ($type === 'product') {
            return $writer->writeProductOrder(41, 7, '', $total, '', false,
                ['original_value' => 10, 'new_value' => 20], [['type' => 'upgrade', 'description' => 'Fixture', 'amount' => $total]],
                $total < 0 ? [$currency, '2.25', 'Original', 'Target'] : null);
        }

        return $writer->writeConfigurationOrder(41, 7, '', $total, '', false, 'Fixture', [['item' => [
            'original_value' => '1', 'new_value' => '2', 'amountdue' => $total, 'recurring_change' => '0',
            'upgrade_description' => 'Fixture', 'invoices_item_description' => 'Fixture',
        ], 'invoice_amount' => $total]], null, $total < 0 ? [$currency, 'Original', 'Fixture'] : null);
    }

    private function rejectInsert(string $table): void
    {
        $this->rejectDatabaseWrite('reject_fixture_insert', 'INSERT', 'shd_'.$table, 'fixture insert rejected');
    }
}
