<?php

namespace Tests\Feature;

use App\Jobs\SendProductExpiryDigest;
use App\Services\Cron\CronTaskContext;
use App\Services\Cron\InvoiceReminders;
use App\Services\Logic\Currencies;
use App\Services\Logic\Email;
use App\Services\Logic\InvoiceCombination;
use App\Services\Logic\Invoices;
use App\Services\Logic\Renew;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AutomaticRenewalDatabase;
use Tests\TestCase;

final class AutomaticRenewalTest extends TestCase
{
    use AutomaticRenewalDatabase;

    private function scan(): void
    {
        (new InvoiceReminders(new CronTaskContext(static fn () => null)))->invoice([
            'cron_invoice_create_default_days' => 7, 'cron_invoice_pay_email' => 0,
        ]);
    }

    public static function firstAttempt(): array
    {
        return ['top up' => [1, 5], 'opt in' => [0, 30], 'immediate' => [1, 30]];
    }

    #[DataProvider('firstAttempt')]
    public function test_reuses_one_invoice_and_debits_once(int $enabled, int $balance): void
    {
        DB::table('clients')->update(['credit' => $balance]);
        DB::table('host')->update(['initiative_renew' => $enabled]);
        $this->scan();
        $invoice = DB::table('invoices')->sole();
        $cycle = DB::table('renew_cycle')->sole();
        $this->assertEquals(1, $invoice->is_cron);
        if (! $enabled || $balance < 10) {
            $this->assertSame('Unpaid', $invoice->status);
            $this->scan();
            $this->assertDatabaseEmpty('credit');
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => $balance]);
            $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $this->due]);
            DB::table('clients')->update(['credit' => 30]);
            DB::table('host')->update(['initiative_renew' => 1]);
        } else {
            $this->assertSame('Paid', $invoice->status);
        }
        $this->scan();
        $this->scan();
        $this->assertSame($invoice->id, DB::table('invoices')->sole()->id);
        $this->assertSame('Paid', DB::table('invoices')->sole()->status);
        $this->assertSame($cycle->id, DB::table('renew_cycle')->sole()->id);
        $this->assertDatabaseHas('renew_cycle', ['id' => $cycle->id, 'status' => 'Completed', 'paid' => 'Y']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('credit', ['relid' => $invoice->id, 'amount' => 10]);
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => getNextTime('monthly', 1, $this->due)]);
        $this->assertSame(['renew'], $this->actions);
        Queue::assertPushed(SendProductExpiryDigest::class, 1);
    }

    public static function batchOrders(): iterable
    {
        foreach ([[51, 52], [52, 51]] as $hosts) {
            yield 'admin '.implode(',', $hosts) => [$hosts, false];
            yield 'cron '.implode(',', $hosts) => [$hosts, true];
        }
    }

    #[DataProvider('batchOrders')]
    public function test_paid_batch_only_blocks_the_original_term_of_each_host(array $hosts, bool $cron): void
    {
        $this->createProductEditTables(['user_product_bates', 'user_products']);
        (require database_path('migrations/2026_11_28_000012_add_combined_into_to_invoices.php'))->up();
        $this->mock(Currencies::class)->shouldReceive('getUserCurrency')->andReturn(['id' => 1]);
        $this->mock(Email::class)->shouldReceive('sendEmailBase')->andReturn(true);
        DB::table('clients')->update(['defaultgateway' => 'fixture']);
        DB::table('products')->update(['pay_method' => 'prepayment']);
        $first = strtotime('-35 days');
        $second = getNextTime('monthly', 1, $first);
        DB::table('host')->update(['nextduedate' => $first, 'nextinvoicedate' => $first]);
        DB::table('host')->insert(['id' => 52, 'nextduedate' => $second, 'nextinvoicedate' => $second]
            + (array) DB::table('host')->find(51));
        $renew = new Renew;
        $renew->uid = 7;
        $batch = $renew->batchRenew($hosts, [51 => 'monthly', 52 => 'monthly']);
        $this->assertSame(200, $batch['status'], json_encode($batch));
        $id = $batch['data']['invoice_id'];
        DB::table('invoices')->where('id', $id)->update(['status' => 'Paid', 'paid_time' => time()]);
        $items = DB::table('invoice_items')->where('invoice_id', $id)->where('type', 'renew')->pluck('id', 'rel_id');
        foreach ($hosts as $host) {
            $this->assertSame(400, (new Invoices)->createRenew($host)['status']);
            $renew->renewHandle($items[$host]);
            $this->assertDatabaseHas('renew_cycle', ['relid' => $items[$host], 'paid' => 'Y', 'status' => 'Completed']);
        }
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $second]);
        if ($cron) {
            $this->scan();
            $this->scan();
            $this->assertDatabaseCount('credit', 1);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
            $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => getNextTime('monthly', 1, $second)]);
        } else {
            $this->assertSame(200, (new Invoices)->createRenew(51)['status']);
            $this->assertDatabaseEmpty('credit');
        }
        $next = DB::table('invoice_items')->where('rel_id', 51)->where('invoice_id', '<>', $id)->sole();
        $this->assertDatabaseHas('invoices', ['id' => $next->invoice_id, 'due_time' => $second, 'status' => $cron ? 'Paid' : 'Unpaid']);
    }

    public static function protectedBills(): array
    {
        return [
            ['manual'], ['hourly'], ['manual combined'], ['cron combined'], ['wrong period'], ['cancel'],
            ['changed price'], ['other owner'], ['disabled'], ['changed cycle'], ['other bill'],
            ['same term paid'], ['batch paid'], ['duplicate cycles'],
        ];
    }

    #[DataProvider('protectedBills')]
    public function test_unsafe_bills_are_neither_replaced_nor_charged(string $case): void
    {
        $this->bill(! str_starts_with($case, 'manual') && $case !== 'hourly');
        switch ($case) {
            case 'hourly':
                DB::table('invoices')->update(['type' => '']);
                DB::table('renew_cycle')->delete();
                break;
            case 'duplicate cycles':
                DB::table('renew_cycle')->insert(['id' => 82, 'relid' => 1, 'uid' => 7, 'expire_time' => $this->due]);
                break;
            case 'batch paid':
                DB::table('invoices')->insert(['id' => 72, 'uid' => 7, 'type' => 'renew', 'due_time' => $this->due + 60, 'status' => 'Paid']);
                DB::table('invoice_items')->insert(['id' => 2, 'invoice_id' => 72, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51]);
                DB::table('renew_cycle')->insert(['id' => 82, 'relid' => 2, 'uid' => 7, 'expire_time' => $this->due, 'status' => 'Pending']);
                break;
            case 'manual':
                DB::table('renew_cycle')->update(['new_cycle' => 'annually', 'new_recurring_amount' => 100]);
                break;
            case 'cron combined':
            case 'manual combined':
                DB::table('invoices')->insert(['id' => 72, 'uid' => 7, 'type' => 'combine', 'subtotal' => 10, 'total' => 10, 'status' => 'Unpaid']);
                DB::table('invoice_items')->insert(['invoice_id' => 72, 'uid' => 7, 'type' => 'combine', 'rel_id' => 71, 'amount' => 10]);
                $this->assertTrue(app(InvoiceCombination::class)->isReserved((array) DB::table('invoices')->find(71)));
                $this->assertSame(400, (new Invoices)->createRenew(51)['status']);
                break;
            case 'wrong period':
                DB::table('host')->update(['nextduedate' => $this->due + 10]);
                break;
            case 'cancel':
                DB::table('cancel_requests')->insert(['relid' => 51, 'delete_time' => 0]);
                break;
            case 'changed price':
                DB::table('host')->update(['amount' => 9]);
                break;
            case 'other owner':
                DB::table('host')->update(['uid' => 8]);
                break;
            case 'disabled':
                DB::table('host')->update(['initiative_renew' => 0]);
                break;
            case 'changed cycle':
                DB::table('host')->update(['billingcycle' => 'annually']);
                break;
            case 'other bill':
            case 'same term paid':
                DB::table('invoices')->insert(['id' => 72, 'uid' => 7, 'type' => 'renew', 'due_time' => $this->due,
                    'status' => $case === 'other bill' ? 'Unpaid' : 'Paid']);
                DB::table('invoice_items')->insert(['invoice_id' => 72, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51]);
                break;
        }
        $state = fn () => array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), ['invoices', 'invoice_items', 'renew_cycle', 'host']);
        $before = $state();
        $this->scan();
        $this->assertSame(400, (new Invoices)->useCreditPay(71)['status']);
        $this->assertSame($before, $state());
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 30]);
        $this->assertDatabaseEmpty('credit');
        $this->assertSame([], $this->actions);
        Queue::assertNothingPushed();
    }

    public function test_consent_withdrawn_after_selection_is_checked_under_host_lock(): void
    {
        $this->bill();
        $changed = false;
        DB::listen(static function (QueryExecuted $query) use (&$changed): void {
            if (! $changed && DB::transactionLevel() === 0 && str_contains($query->sql, 'cancel_requests')) {
                $changed = true;
                DB::table('host')->update(['initiative_renew' => 0]);
            }
        });
        $this->scan();
        $this->assertTrue($changed);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid']);
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 30]);
    }
}
