<?php

namespace Tests\Feature;

use App\Jobs\InvoicePaidJob;
use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LostPaidDispatchTest extends TestCase
{
    private const COMMAND = 'zjmf:dispatch-paid-invoices';
    private const RETRY = ['invoice' => 71, '--retry-lost' => 9];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Queue::fake();
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->integer('paid_time');
            $table->integer('delete_time')->default(0);
            $table->integer('is_delete')->default(0);
            $table->string('status');
        });
        foreach (['2026_11_28_000009_create_paid_invoice_dispatches_table', '2026_12_02_000004_create_paid_invoice_effects_table'] as $name) {
            (require database_path("migrations/$name.php"))->up();
        }
        DB::table('invoices')->insert(['id' => 71, 'paid_time' => 10, 'status' => 'Paid']);
        DB::table('paid_invoice_dispatches')->insert([
            'id' => 9, 'invoice_id' => 71, 'paid_time' => 10, 'status' => 'queued', 'dispatch_token' => 'old',
            'domain' => '', 'root_url' => '', 'email' => false, 'is_admin' => false, 'next_dispatch_at' => now()->timestamp,
        ]);
    }

    public function test_only_explicit_recovery_can_replace_a_lost_job_and_late_delivery_is_ignored(): void
    {
        $this->artisan(self::COMMAND, self::RETRY)->assertFailed();
        $this->travel(600)->seconds();
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->artisan(self::COMMAND, ['--retry-lost' => 9])->assertFailed();
        $this->artisan(self::COMMAND, ['invoice' => 72, '--retry-lost' => 9])->assertFailed();
        $this->artisan(self::COMMAND, self::RETRY + ['--diagnose' => true])->assertFailed();
        $lock = Cache::lock('zjmf:paid-invoice-dispatch:9', 100);
        $lock->get(fn () => $this->artisan(self::COMMAND, self::RETRY)->assertFailed()->run());
        Queue::assertNothingPushed();
        $this->artisan(self::COMMAND, self::RETRY)->assertSuccessful();
        $this->artisan(self::COMMAND, self::RETRY)->assertFailed();
        Queue::assertPushed(InvoicePaidJob::class, 1);
        $this->assertNull(app(PaidInvoiceDispatches::class)->start(9, 'old'));
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->assertSame('queued', $dispatch->status);
        Queue::assertPushedOn('billing', InvoicePaidJob::class, fn ($job) => $job->payload['dispatch_token'] === $dispatch->dispatch_token);
    }

    public function test_interrupted_dispatch_does_not_reset_unverified_external_actions_or_old_payments(): void
    {
        $args = ['invoice' => 71, '--resume' => 9];
        DB::table('paid_invoice_effects')->insert(['dispatch_id' => 9, 'action' => 'create', 'status' => 'running', 'updated_at' => now()->timestamp]);
        $this->travel(301)->seconds();
        $this->artisan(self::COMMAND, ['--diagnose' => true])->expectsOutputToContain('create')->assertSuccessful();
        $this->artisan(self::COMMAND, $args)->assertFailed();
        DB::table('paid_invoice_effects')->update(['action' => 'dcim_add_on']);
        $this->artisan(self::COMMAND, $args + ['--diagnose' => true])->assertFailed();
        $this->artisan(self::COMMAND, $args + ['--retry-lost' => 9])->assertFailed();
        $this->artisan(self::COMMAND, ['--resume' => 9])->assertFailed();
        DB::table('invoices')->update(['status' => 'Refunded']);
        $this->artisan(self::COMMAND, $args)->assertFailed();
        DB::table('invoices')->update(['status' => 'Paid']);
        Queue::assertNothingPushed();
        $this->artisan(self::COMMAND, $args)->assertSuccessful();
        $this->assertNull(app(PaidInvoiceDispatches::class)->start(9, 'old'));
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'dcim_add_on', 'status' => 'running']);
        Queue::assertPushed(InvoicePaidJob::class, 1);
    }

    public function test_changed_payment_and_any_recorded_effect_prevent_reissue(): void
    {
        $this->travel(600)->seconds();
        DB::table('invoices')->update(['paid_time' => 11]);
        $this->artisan(self::COMMAND, self::RETRY)->assertFailed();
        DB::table('invoices')->update(['paid_time' => 10, 'status' => 'Refunded']);
        $this->artisan(self::COMMAND, self::RETRY)->assertFailed();
        DB::table('invoices')->update(['status' => 'Paid']);
        DB::table('paid_invoice_effects')->insert(['dispatch_id' => 9, 'action' => 'renew', 'status' => 'unknown']);
        $this->artisan(self::COMMAND, self::RETRY)->assertFailed();
        $this->assertDatabaseHas('paid_invoice_dispatches', ['id' => 9, 'dispatch_token' => 'old', 'status' => 'queued']);
        Queue::assertNothingPushed();
    }
}
