<?php

namespace Tests\Feature;

use App\Services\Bots\BotDelivery;
use App\Services\Bots\BotReminders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

final class BotRemindersTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));
    }

    public function test_email_disabled_does_not_block_independent_reminder_progress_and_repeated_runs_are_silent(): void
    {
        $due = now()->startOfDay()->subDays(2)->timestamp;
        DB::table('invoices')->where('id', 4)->update(['status' => 'Unpaid', 'payment_status' => '', 'due_time' => $due, 'due_email_times' => 0]);
        DB::table('host')->where('id', 5)->update(['nextduedate' => now()->startOfDay()->addDays(3)->timestamp]);
        $settings = ['cron_invoice_pay_email' => 0, 'cron_invoice_unpaid_email' => 3,
            'cron_invoice_first_overdue_email' => 2, 'cron_invoice_second_overdue_email' => 5, 'cron_invoice_third_overdue_email' => 10];
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 2);
        $this->assertDatabaseHas('invoices', ['id' => 4, 'due_email_times' => 0]);
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 2);
        $invoiceDelivery = DB::table('bot_deliveries')->where('category', 'invoice')->value('id');
        $hostDelivery = DB::table('bot_deliveries')->where('category', 'product')->value('id');
        DB::table('invoices')->where('id', 4)->update(['status' => 'Paid']);
        DB::table('host')->where('id', 5)->increment('nextduedate', 86400);
        app(BotDelivery::class)->deliver($invoiceDelivery);
        app(BotDelivery::class)->deliver($hostDelivery);
        $this->assertSame(2, DB::table('bot_deliveries')->where('status', 'skipped')->count());
        Http::assertNothingSent();
    }

    public function test_cancelled_products_free_products_and_settled_or_deleted_invoices_are_excluded(): void
    {
        DB::table('host')->where('id', 5)->update(['nextduedate' => now()->startOfDay()->addDays(3)->timestamp]);
        DB::table('cancel_requests')->insert(['relid' => 5, 'delete_time' => 0]);
        $settings = ['cron_invoice_unpaid_email' => 3, 'cron_invoice_first_overdue_email' => 1];
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 0);
        DB::table('cancel_requests')->delete();
        DB::table('host')->where('id', 5)->update(['billingcycle' => 'free']);
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 0);
        DB::table('invoices')->where('id', 4)->update(['status' => 'Unpaid', 'delete_time' => 1, 'due_time' => now()->subDays(2)->timestamp]);
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 0);
        DB::table('invoices')->where('id', 4)->update(['delete_time' => 0, 'due_time' => now()->subMonths(2)->timestamp]);
        app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 0);
    }

    public function test_reminder_candidates_cross_the_batch_boundary_without_duplicates(): void
    {
        $due = now()->startOfDay()->subDay()->timestamp;
        $rows = [];
        for ($id = 20; $id < 125; $id++) {
            $rows[] = ['id' => $id, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => '',
                'due_time' => $due, 'total' => '20.66'];
        }
        DB::table('invoices')->insert($rows);
        app(BotReminders::class)->run(['cron_invoice_first_overdue_email' => 1]);
        $this->assertDatabaseCount('bot_deliveries', 105);
        $this->assertSame(105, DB::table('bot_deliveries')->distinct()->count('event_key'));
        $this->assertSame(0, DB::table('invoices')->where('due_email_times', '>', 0)->count());
        Http::assertNothingSent();
    }

    public function test_one_thousand_candidate_scan_records_sql_time_and_stays_within_bounded_memory(): void
    {
        $due = now()->startOfDay()->subDay()->timestamp;
        for ($start = 1000; $start < 2000; $start += 100) {
            $rows = [];
            for ($id = $start; $id < $start + 100; $id++) {
                $rows[] = ['id' => $id, 'uid' => 7, 'status' => 'Unpaid', 'payment_status' => '',
                    'due_time' => $due, 'total' => '20.66'];
            }
            DB::table('invoices')->insert($rows);
        }
        $queries = 0;
        $sqlMs = 0.0;
        $candidateQueries = 0;
        DB::listen(static function ($query) use (&$queries, &$sqlMs, &$candidateQueries): void {
            $queries++;
            $sqlMs += $query->time;
            if (str_contains($query->sql, 'from `invoices`') && str_contains($query->sql, 'limit 100')) {
                $candidateQueries++;
            }
        });
        $memory = memory_get_usage(true);
        $started = hrtime(true);
        app(BotReminders::class)->run(['cron_invoice_first_overdue_email' => 1]);
        $elapsedMs = (hrtime(true) - $started) / 1e6;
        $increment = memory_get_peak_usage(true) - $memory;
        $this->assertDatabaseCount('bot_deliveries', 1000);
        $this->assertSame(11, $candidateQueries);
        $this->assertLessThanOrEqual(32 * 1024 * 1024, $increment);
        $this->assertLessThan(60000, $elapsedMs);
        fwrite(STDERR, sprintf("\nBot reminder 1k: %.1f ms, SQL %.1f ms/%d queries, peak +%d bytes\n", $elapsedMs, $sqlMs, $queries, $increment));
    }
}
