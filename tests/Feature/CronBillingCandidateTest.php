<?php

namespace Tests\Feature;

use App\Services\Cron\CandidateSnapshot;
use App\Services\Cron\CreditBilling;
use App\Services\Cron\CronTaskContext;
use App\Services\Cron\InvoiceReminders;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CronBillingCandidateTest extends TestCase
{
    use ProductEditDatabase;

    public function test_repeat_scan_skips_billed_hosts_and_clients_without_debt_in_batches(): void
    {
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables(['clients', 'host', 'invoices', 'invoice_items', 'cancel_requests']);
        $clients = $hosts = $invoices = $items = [];
        $due = time() + 86400;
        foreach (range(1, CandidateSnapshot::BATCH_SIZE + 1) as $id) {
            $clients[] = ['id' => $id, 'bill_generation_date' => (int) date('j')];
            $hosts[] = ['id' => $id, 'uid' => $id, 'domainstatus' => 'Active', 'nextduedate' => $due, 'billingcycle' => 'monthly'];
            $invoices[] = ['id' => $id, 'uid' => $id, 'type' => 'renew', 'status' => 'Unpaid', 'is_cron' => 1];
            $items[] = ['invoice_id' => $id, 'type' => 'renew', 'rel_id' => $id];
        }
        foreach (['clients' => $clients, 'host' => $hosts, 'invoices' => $invoices, 'invoice_items' => $items] as $table => $rows) {
            DB::table($table)->insert($rows);
        }
        $context = new CronTaskContext(fn () => $this->fail('Unexpected billing effect'));
        DB::enableQueryLog();
        (new CreditBilling($context))->generateRepaymentBill();
        (new InvoiceReminders($context))->invoice([
            'cron_invoice_create_default_days' => 7, 'cron_invoice_pay_email' => 0, 'cron_invoice_unpaid_email' => 0,
        ]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(6, $queries);
        $this->assertDatabaseCount('invoices', count($invoices));
    }
}
