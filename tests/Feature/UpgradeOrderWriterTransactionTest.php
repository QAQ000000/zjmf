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
            'orders', 'upgrades', 'promo_code', 'credit', 'accounts'];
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
        $this->recordRefund($type);

        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        foreach (['invoices', 'invoice_items', 'accounts', 'credit'] as $table) {
            $this->assertDatabaseEmpty($table);
        }

        DB::unprepared('DROP TRIGGER reject_fixture_insert');
        $this->recordRefund($type);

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

    private function recordRefund(string $type): void
    {
        $writer = new UpgradeOrderWriter();
        $currency = ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => ''];
        if ($type === 'product') {
            $writer->recordProductDowngrade(41, 7, 4, '', $currency, 2.25, 'Original', 'Target');
        } else {
            $writer->recordConfigurationDowngrade(41, 7, '', '-2.25', $currency, 'Original', 'Fixture');
        }
    }

    private function rejectInsert(string $table): void
    {
        DB::unprepared("CREATE TRIGGER reject_fixture_insert BEFORE INSERT ON shd_{$table}
            BEGIN SELECT RAISE(ABORT, 'fixture insert rejected'); END");
    }
}
