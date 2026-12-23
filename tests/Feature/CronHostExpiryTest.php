<?php

namespace Tests\Feature;

use App\Services\Logic\Host;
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
    }

    private function retry(int $type, string $description, string $source, int $owner = 7, ?array $binding = null): int
    {
        $id = DB::table('run_maping')->insertGetId([
            'host_id' => 5, 'user_id' => $owner, 'active_type' => $type, 'description' => $description,
            'from_type' => 400, 'active_type_param' => json_encode([5, $source, 'expired', 0] + ($binding ? ['termination_binding' => $binding] : [])),
        ]);
        $request = \App\Http\LegacyRequest::create('/admin/run_map/repeat_task', 'POST', ['rm_id' => $id]);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(\App\Http\Controllers\Admin\RunMapController::class))->newInstanceWithoutConstructor();
        return $controller->repeatTask(new \think\Request($request))->getData(true)['status'];
    }

    private function enableExpiry(): void
    {
        foreach ($this->config(true, true) as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => (int) $value]);
        }
    }

    public function test_old_failed_tasks_cannot_terminate_or_suspend_renewed_or_pending_hosts(): void
    {
        $this->enableExpiry();
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('terminate');
        $module->shouldNotReceive('suspend');
        $this->app->instance(Host::class, $module);
        DB::table('host')->update(['nextduedate' => time() + 86400]);
        $this->assertSame(400, $this->retry(4, '产品到期删除 Host ID:5失败', 'cron'));
        $this->assertSame(400, $this->retry(2, '产品到期暂停 Host ID:5失败', 'due'));
        DB::table('host')->update(['nextduedate' => $this->due]);
        $this->assertSame(400, $this->retry(4, '产品到期删除', 'cron', 8));
        $this->assertSame(400, $this->retry(4, '', 'cron'));
        $this->assertSame(400, $this->retry(2, '', 'due'));
        $this->addRenewal(71, 'Paid');
        $this->assertSame(400, $this->retry(4, '产品到期删除', 'cron'));
        $this->assertSame(400, $this->retry(2, '产品到期暂停', 'due'));
        $this->assertSame(0, DB::table('run_maping')->sum('status'));
    }

    public function test_finance_expiry_retry_requires_the_original_instance_and_due_date(): void
    {
        $this->enableExpiry();
        Schema::table('host', fn (Blueprint $table) => $table->integer('dcimid')->default(70));
        Schema::table('products', fn (Blueprint $table) => $table->integer('zjmf_api_id')->default(5));
        DB::table('products')->update(['api_type' => 'zjmf_api']);
        $binding = \App\Services\Logic\UpstreamTermination::binding(\App\Services\Logic\HostUpstreamBinding::forHost(5));
        $module = Mockery::mock(Host::class);
        $module->shouldReceive('terminate')->with(5, 'cron')->once()->andReturn(['status' => 202, 'pending' => true, 'cancel_request_id' => 51, 'msg' => '等待上游删除']);
        $this->app->instance(Host::class, $module);
        $this->assertSame(400, $this->retry(4, '产品到期删除', 'cron'));
        foreach (['supplier', 'remote', 'due'] as $field) {
            $changed = $binding;
            $changed[$field]++;
            $this->assertSame(400, $this->retry(4, '产品到期删除', 'cron', 7, $changed));
        }
        $this->assertSame(202, $this->retry(4, '产品到期删除', 'cron', 7, $binding));
        $this->assertSame(0, DB::table('run_maping')->sum('status'));
    }

    public function test_accepted_termination_keeps_the_invoice_and_saves_the_request_for_review(): void
    {
        $this->addRenewal(72, 'Overdue');
        DB::table('cancel_requests')->insert(['relid' => 5]);
        $module = Mockery::mock(Host::class);
        $module->shouldReceive('terminate')->with(5, 'cron')->once()->andReturn([
            'status' => 202, 'pending' => true, 'cancel_request_id' => 51, 'msg' => '等待上游删除',
            'termination_binding' => ['remote' => 70],
        ]);
        $this->app->instance(Host::class, $module);
        (new Cron())->host($this->config(terminate: true));
        $task = DB::table('run_maping')->where('host_id', 5)->first();
        $params = json_decode($task->active_type_param, true);
        $this->assertSame(51, $params['cancel_request_id']);
        $this->assertSame(70, $params['termination_binding']['remote']);
        $this->assertSame(0, (int) $task->status);
        $this->assertStringContainsString('待确认', $task->description);
        $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Overdue']);
        $this->assertDatabaseHas('cancel_requests', ['relid' => 5, 'status' => 0]);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public function test_due_retry_uses_expiry_transaction_and_preserves_manual_operations(): void
    {
        $this->enableExpiry();
        $module = Mockery::mock(Host::class);
        $module->shouldReceive('terminate')->with(5, 'cron')->once()->andReturnUsing(function () {
            $this->assertSame(1, DB::transactionLevel());
            return ['status' => 200, 'msg' => 'ok'];
        });
        $module->shouldReceive('suspend')->with(5, 'due', 'expired', 0)->once()->andReturn(['status' => 200, 'msg' => 'ok']);
        $module->shouldReceive('terminate')->with(5, '')->once()->andReturn(['status' => 200, 'msg' => 'ok']);
        $this->app->instance(Host::class, $module);
        $this->assertSame(200, $this->retry(4, '产品到期删除', 'cron'));
        DB::table('host')->update(['nextduedate' => time() + 86400]);
        $this->assertSame(200, $this->retry(4, '模块命令 - 删除', ''));
        $this->assertSame(200, $this->retry(2, '模块命令 - 暂停', 'due'));
        $this->assertSame(3, DB::table('run_maping')->sum('status'));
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

    #[DataProvider('unresolvedDispatchStatuses')]
    public function test_current_paid_renewal_dispatch_protects_a_host_with_a_changed_due_date(string $status): void
    {
        $this->addRenewal(71, 'Paid', 'N', $this->due - 86400);
        DB::table('invoices')->where('id', 71)->update(['paid_time' => $this->due]);
        DB::table('paid_invoice_dispatches')->insert(['invoice_id' => 71, 'paid_time' => $this->due, 'status' => $status]);
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('suspend');
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);

        (new Cron())->host($this->config(suspend: true, terminate: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public static function unresolvedDispatchStatuses(): array
    {
        return [['pending'], ['queued'], ['failed']];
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

    #[DataProvider('renewalCancellationConflicts')]
    public function test_termination_defers_when_renewal_cancellation_would_affect_other_items_or_funds(string $conflict): void
    {
        $this->addRenewal(71, 'Overdue');
        match ($conflict) {
            'other host' => DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'rel_id' => 6, 'type' => 'renew']),
            'other operation' => DB::table('invoice_items')->insert(['invoice_id' => 71, 'uid' => 7, 'rel_id' => 5, 'type' => 'upgrade']),
            'partial receipt' => DB::table('accounts')->insert(['invoice_id' => 71, 'amount_in' => '3.00']),
            'wallet credit' => DB::table('invoices')->where('id', 71)->update(['credit' => '3.00']),
        };
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('terminate');
        $this->app->instance(Host::class, $module);

        (new Cron())->host($this->config(terminate: true));

        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Overdue']);
        $this->assertDatabaseCount('run_croning', 0);
    }

    public static function renewalCancellationConflicts(): array
    {
        return [
            'shared renewal' => ['other host'],
            'mixed invoice' => ['other operation'],
            'partial receipt' => ['partial receipt'],
            'wallet credit' => ['wallet credit'],
        ];
    }

    #[DataProvider('terminationResults')]
    public function test_termination_commits_invoice_cancellation_only_on_module_success(?int $status, string $expectedInvoiceStatus): void
    {
        $this->addRenewal(71, 'Paid', 'N', $this->due - 86400);
        DB::table('invoices')->where('id', 71)->update(['paid_time' => $this->due]);
        DB::table('paid_invoice_dispatches')->insert([
            ['invoice_id' => 71, 'paid_time' => $this->due - 1, 'status' => 'pending'],
            ['invoice_id' => 71, 'paid_time' => $this->due, 'status' => 'completed'],
            ['invoice_id' => 999, 'paid_time' => $this->due, 'status' => 'pending'],
        ]);
        $this->addRenewal(72, 'Overdue');
        DB::table('invoice_items')->insert(['invoice_id' => 72, 'uid' => 7, 'rel_id' => 5, 'type' => 'discount']);
        DB::table('accounts')->insert([
            ['invoice_id' => 72, 'amount_in' => '3.00', 'amount_out' => '0.00', 'delete_time' => 0],
            ['invoice_id' => 72, 'amount_in' => '0.00', 'amount_out' => '3.00', 'delete_time' => 0],
            ['invoice_id' => 72, 'amount_in' => '3.00', 'amount_out' => '0.00', 'delete_time' => 1],
        ]);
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
        Schema::create('user', fn (Blueprint $table) => $table->id());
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
            $table->integer('paid_time')->default(0);
            $table->string('status');
            $table->string('payment_status')->default('Unpaid');
            $table->decimal('credit', 10, 2)->default(0);
            $table->string('type')->default('renew');
        });
        Schema::create('paid_invoice_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('paid_time');
            $table->string('status');
            $table->unique(['invoice_id', 'paid_time']);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->decimal('amount_in', 10, 2)->default(0);
            $table->decimal('amount_out', 10, 2)->default(0);
            $table->integer('delete_time')->default(0);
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
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'create_time', 'update_time', 'last_execute_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $field) {
                $table->string($field)->default('');
            }
        });
    }
}
