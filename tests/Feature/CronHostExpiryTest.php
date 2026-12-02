<?php

namespace Tests\Feature;

use App\Services\Logic\Host;
use App\Services\PluginManager;
use app\admin\command\Cron;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CronHostExpiryTest extends TestCase
{
    private int $due;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->createTables();

        $this->due = time() - 86400;
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-cron-customer']);
        DB::table('products')->insert(['id' => 3, 'type' => 'cloud']);
        DB::table('host')->insert(['id' => 5, 'uid' => 7, 'productid' => 3, 'nextduedate' => $this->due]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Customer']);
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);
    }

    public function test_suspension_rechecks_the_due_date_after_the_candidate_query(): void
    {
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('suspend');
        $this->app->instance(Host::class, $module);
        $newDue = time() + 86400;
        $this->afterCandidateQuery(static function () use ($newDue): void {
            DB::table('host')->where('id', 5)->update(['nextduedate' => $newDue]);
        });

        (new Cron())->host($this->config(suspend: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active', 'nextduedate' => $newDue]);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_product_specific_termination_rechecks_the_current_product_grace_period(): void
    {
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);
        $this->afterCandidateQuery(static function (): void {
            DB::table('products')->where('id', 3)->update(['type' => 'server']);
        });

        (new Cron())->host(array_replace($this->config(terminate: true), [
            'cron_host_terminate_high' => 1, 'cron_host_terminate_time_cloud' => 0,
            'cron_host_terminate_time_server' => 2,
        ]));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_settlement_after_candidate_selection_prevents_both_module_actions(): void
    {
        $this->addRenewal(71);
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('suspend');
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);
        $this->afterCandidateQuery(static function (): void {
            DB::table('invoices')->where('id', 71)->update(['status' => 'Paid']);
        });

        (new Cron())->host($this->config(suspend: true, terminate: true));

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active', 'nextduedate' => $this->due]);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_applied_renewal_waiting_on_its_module_prevents_termination(): void
    {
        $this->addRenewal(71, 'Paid', 'Y', $this->due - 86400);
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);

        (new Cron())->host($this->config(terminate: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_termination_defers_until_the_combined_renewal_invoice_is_released(): void
    {
        $this->addRenewal(71, 'Overdue');
        DB::table('invoices')->insert(['id' => 72, 'uid' => 7, 'type' => 'combine', 'status' => 'Unpaid']);
        DB::table('invoices')->where('id', 71)->update(['combined_into' => 72]);
        DB::table('invoice_items')->insert(['invoice_id' => 72, 'uid' => 7, 'rel_id' => 71, 'type' => 'combine']);

        $module = Mockery::mock(Host::class);
        $module->shouldReceive('terminate')->with(5, 'cron')->once()->andReturnUsing(function (): array {
            $this->assertSame('Cancelled', DB::table('invoices')->where('id', 72)->value('status'));
            DB::table('host')->where('id', 5)->update(['domainstatus' => 'Deleted']);

            return ['status' => 200, 'msg' => 'Deleted'];
        });
        $this->app->instance(Host::class, $module);
        $cron = new Cron();

        $cron->host($this->config(terminate: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Overdue']);
        $this->assertDatabaseCount('run_croning', 0);

        DB::table('invoices')->where('id', 72)->update(['status' => 'Cancelled']);
        $cron->host($this->config(terminate: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Deleted']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Cancelled']);
    }

    #[DataProvider('terminationResults')]
    public function test_termination_commits_invoice_cancellation_only_on_module_success(?int $status, string $expectedInvoiceStatus): void
    {
        $this->addRenewal(71, 'Paid', 'N', $this->due - 86400);
        $this->addRenewal(72, 'Overdue');
        DB::table('cancel_requests')->insert(['relid' => 5]);
        $module = Mockery::mock(Host::class);
        $observedTransaction = null;
        $observedInvoiceStatus = null;
        $module->shouldReceive('terminate')->with(5, 'cron')->once()->andReturnUsing(function () use ($status, &$observedTransaction, &$observedInvoiceStatus) {
            $observedTransaction = DB::transactionLevel();
            $observedInvoiceStatus = DB::table('invoices')->where('id', 72)->value('status');
            if ($status === 200 || $status === null) {
                DB::table('host')->where('id', 5)->update(['domainstatus' => 'Deleted']);
            }
            if ($status === null) {
                throw new \RuntimeException('Synthetic module failure');
            }

            return ['status' => $status, 'msg' => 'Synthetic module reply'];
        });
        $this->app->instance(Host::class, $module);

        (new Cron())->host($this->config(terminate: true));

        $this->assertSame(1, $observedTransaction);
        $this->assertSame('Cancelled', $observedInvoiceStatus);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => $expectedInvoiceStatus]);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => $status === 200 ? 'Deleted' : 'Active']);
        $this->assertDatabaseHas('run_croning', ['status' => $status === 200 ? 1 : 0]);
        $this->assertDatabaseHas('cancel_requests', ['relid' => 5, 'status' => $status === 200 ? 1 : 0]);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_termination_stops_before_the_module_when_invoice_cancellation_fails(): void
    {
        $this->addRenewal(71, 'Overdue');
        DB::unprepared("CREATE TRIGGER deny_expiry_cancellation BEFORE UPDATE ON invoices
            WHEN NEW.status = 'Cancelled' BEGIN SELECT RAISE(ABORT, 'synthetic cancellation failure'); END");
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);

        (new Cron())->host($this->config(terminate: true));

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Overdue']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseHas('run_croning', ['status' => 0]);
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function terminationResults(): array
    {
        return ['success' => [200, 'Cancelled'], 'failure' => [406, 'Overdue'], 'exception' => [null, 'Overdue']];
    }

    private function config(bool $suspend = false, bool $terminate = false): array
    {
        return [
            'cron_host_suspend' => $suspend, 'cron_host_suspend_time' => 0,
            'cron_host_terminate' => $terminate, 'cron_host_terminate_time' => 0, 'cron_host_terminate_high' => 0,
        ];
    }

    private function addRenewal(int $invoiceId, string $status = 'Unpaid', string $cyclePaid = 'N', ?int $expiry = null): void
    {
        DB::table('invoices')->insert(['id' => $invoiceId, 'uid' => 7, 'status' => $status]);
        $itemId = DB::table('invoice_items')->insertGetId(['invoice_id' => $invoiceId, 'uid' => 7, 'rel_id' => 5, 'type' => 'renew']);
        DB::table('renew_cycle')->insert(['relid' => $itemId, 'paid' => $cyclePaid, 'expire_time' => $expiry ?? $this->due]);
    }

    private function afterCandidateQuery(callable $change): void
    {
        $changed = false;
        DB::listen(static function (QueryExecuted $query) use ($change, &$changed): void {
            if (!$changed && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'host')
                && str_contains($query->sql, 'nextduedate') && str_contains($query->sql, ' > ')) {
                $changed = true;
                $change();
            }
        });
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'productid', 'nextduedate', 'suspend_time', 'overideautosuspend', 'overidesuspenduntil'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('domainstatus')->default('Active');
            $table->string('billingcycle')->default('monthly');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->string('api_type')->default('');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('combined_into')->default(0);
            $table->integer('is_delete')->default(0);
            $table->integer('delete_time')->default(0);
            $table->integer('update_time')->default(0);
            $table->string('status');
            $table->string('payment_status')->default('Unpaid');
            $table->string('type')->default('renew');
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('rel_id');
            $table->integer('uid');
            $table->integer('delete_time')->default(0);
            $table->string('type');
        });
        Schema::create('renew_cycle', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->integer('expire_time');
            $table->integer('delete_time')->default(0);
            $table->string('status')->default('Pending');
            $table->string('paid');
        });
        Schema::create('cancel_requests', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->integer('delete_time')->default(0);
            $table->integer('status')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'usertype', 'description', 'ipaddr', 'port'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('run_croning', function (Blueprint $table): void {
            $table->id();
            foreach (['cron_type', 'active_type', 'status', 'create_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('datetime');
            $table->string('unique_tab');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $field) {
                $table->string($field)->default('');
            }
        });
    }
}
