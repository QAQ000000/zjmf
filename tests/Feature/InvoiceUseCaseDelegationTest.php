<?php

namespace Tests\Feature;

use App\Services\Logic\Invoices;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InvoiceUseCaseDelegationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['invoices', 'invoice_items', 'accounts', 'host', 'orders', 'renew_cycle']);
    }

    public function test_refund_projection_keeps_the_legacy_override_and_original_decimal_accumulation(): void
    {
        DB::table('accounts')->insert([
            ['invoice_id' => 71, 'amount_in' => '1.23', 'amount_out' => '0.01'],
            ['invoice_id' => 71, 'amount_in' => '0.08', 'amount_out' => '0.02'],
            ['invoice_id' => 81, 'amount_in' => '99.00', 'amount_out' => '0.00'],
        ]);
        $invoices = $this->invoiceFacade();

        $this->assertSame('1.35', $invoices->refundAndApply(71));
        $this->assertSame([71], $invoices->refundQueries);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_renewal_creation_observes_credit_override_before_replacing_existing_invoice(): void
    {
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid', 'credit' => '0.00', 'due_time' => 1893456000]);
        DB::table('invoice_items')->insert(['id' => 81, 'invoice_id' => 71, 'uid' => 7, 'type' => 'renew', 'rel_id' => 91, 'amount' => '1.00']);
        DB::table('host')->insert(['id' => 91, 'uid' => 7, 'nextduedate' => 1893456000, 'billingcycle' => 'monthly', 'domainstatus' => 'Active']);
        $invoices = $this->invoiceFacade();

        $result = $invoices->createRenew(91);

        $this->assertSame(['status' => 400, 'msg' => '请使用现有续费账单'], $result);
        $this->assertSame([71], $invoices->refundQueries);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => '0.00']);
        $this->assertDatabaseHas('invoice_items', ['id' => 81, 'invoice_id' => 71]);
        $this->assertSame(0, DB::transactionLevel());
    }

    private function invoiceFacade(): Invoices
    {
        return new class extends Invoices {
            public array $refundQueries = [];

            public function creditRefund($invoiceid)
            {
                $this->refundQueries[] = $invoiceid;
                return '0.07';
            }
        };
    }
}
