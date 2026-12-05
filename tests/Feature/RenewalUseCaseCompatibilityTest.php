<?php

namespace Tests\Feature;

use App\Services\Logic\Renew;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class RenewalUseCaseCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'currencies', 'clients', 'host', 'products', 'orders',
            'invoices', 'invoice_items', 'renew_cycle', 'accounts', 'credit',
            'user_product_bates', 'user_products', 'user', 'activity_log', 'admin_log',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'renewal-usecase-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'defaultgateway' => 'fixture', 'credit' => '13.25']);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Fixture renewal', 'api_type' => 'normal', 'pay_method' => 'prepayment',
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
        ]);
        foreach ([41, 42] as $id) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => 7, 'productid' => 11, 'billingcycle' => 'monthly',
                'domainstatus' => 'Active', 'amount' => '0.00', 'nextduedate' => 1800000000,
            ]);
        }
    }

    public static function renewalEntries(): array
    {
        return ['single' => [false], 'batch' => [true]];
    }

    #[DataProvider('renewalEntries')]
    public function test_failed_free_fulfillment_uses_the_protected_override_inside_the_replacement_transaction(bool $batch): void
    {
        $invoiceId = DB::table('invoices')->insertGetId([
            'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '5.00', 'total' => '5.00',
        ]);
        $itemId = DB::table('invoice_items')->insertGetId([
            'uid' => 7, 'type' => 'renew', 'invoice_id' => $invoiceId, 'rel_id' => 41, 'amount' => '5.00',
        ]);
        DB::table('renew_cycle')->insert(['uid' => 7, 'relid' => $itemId, 'new_cycle' => 'monthly', 'paid' => 'N', 'status' => 'Pending']);
        $before = [];
        foreach (['invoices', 'invoice_items', 'renew_cycle', 'host', 'clients'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->all();
        }
        $renewal = new class extends Renew {
            public array $calls = [];
            protected function renewHandleIn($billingcycle, $hid)
            {
                $this->calls[] = [$billingcycle, $hid, DB::transactionLevel(), DB::table('invoices')->count()];
                return false;
            }
        };
        $renewal->is_admin = true;
        $renewal->uid = 7;
        $this->assertSame($renewal, $renewal->setOtherParams([41 => '0.00']));
        $this->assertSame($renewal, $renewal->setPayType('fixture'));
        $this->assertSame('fixture', $renewal->getPayType());

        $result = $batch ? $renewal->batchRenew([41], [41 => 'monthly']) : $renewal->renew(41, 'monthly');

        $this->assertSame(400, $result['status']);
        $this->assertSame([['monthly', 41, 1, 0]], $renewal->calls);
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->orderBy('id')->get()->all(), $table);
        }
        $this->assertSame([41 => '0.00'], $renewal->getOtherParams());
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseEmpty('activity_log');
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_batch_keeps_admin_custom_amount_rounding_input_order_and_the_public_period_override(): void
    {
        $renewal = new class extends Renew {
            public array $calls = [];
            public function renewalEndTime(array $host, string $cycle): ?int
            {
                $this->calls[] = [$host['id'], $cycle, DB::transactionLevel()];
                return $host['nextduedate'] + 123;
            }
        };
        $renewal->is_admin = true;
        $renewal->uid = 7;
        $renewal->setOtherParams([41 => '10.005', 42 => '0.335']);

        $result = $renewal->batchRenew([42, 41], [41 => 'monthly', 42 => 'monthly']);

        $this->assertSame(200, $result['status'], json_encode($result));
        $this->assertSame([[42, 'monthly', 1], [41, 'monthly', 1]], $renewal->calls);
        $invoice = DB::table('invoices')->sole();
        $this->assertSame($result['data']['invoice_id'], $invoice->id);
        $this->assertEquals('10.35', $invoice->total);
        $this->assertSame([42, 41], DB::table('invoice_items')->orderBy('id')->pluck('rel_id')->all());
        $this->assertSame(['0.34', '10.01'], DB::table('invoice_items')->orderBy('id')->pluck('amount')->map(fn ($amount) => number_format($amount, 2, '.', ''))->all());
        $this->assertSame(['0.34', '10.01'], DB::table('renew_cycle')->orderBy('id')->pluck('new_recurring_amount')->map(fn ($amount) => number_format($amount, 2, '.', ''))->all());
        $this->assertEquals('13.25', DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame([1800000000, 1800000000], DB::table('host')->orderBy('id')->pluck('nextduedate')->all());
        $this->assertSame(0, DB::transactionLevel());
    }
}
