<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RunMapController;
use App\Jobs\InvoicePaidJob;
use App\Services\Logic\Host;
use App\Services\Logic\Invoices;
use App\Services\Logic\Upgrade;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class PaidInvoiceFulfillmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->createTables();
        if (DB::connection()->getDriverName() === 'mysql') {
            (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();
        }
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-fulfillment-user']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Client', 'credit' => '10.00']);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'Paid', 'invoice_num' => 'INV71']);
        DB::table('products')->insert(['id' => 11, 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'nextduedate' => strtotime('2027-01-15 UTC')]);
        DB::table('user')->insert(['id' => 1]);

        $this->app->instance(RunMapController::class, (new \ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor());
    }

    public function test_paid_invoice_producer_retries_the_real_worker_and_posts_credit_once(): void
    {
        $this->useDatabaseQueue();
        $this->denyRechargeLedgerWrites();

        $this->assertTrue((new Invoices())->processPaidInvoice(71, false));
        $job = DB::table('laravel_jobs')->sole();
        $this->assertSame('billing', $job->queue);
        $this->assertSame(InvoicePaidJob::class, json_decode($job->payload, true)['displayName']);

        $this->workInvoiceQueue();
        $retry = DB::table('laravel_jobs')->sole();
        $this->assertSame(1, $retry->attempts);
        $this->assertSame($job->payload, $retry->payload);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('credit', 0);

        DB::unprepared('DROP TRIGGER deny_recharge_ledger');
        $this->workInvoiceQueue();
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 15.25]);
        $this->assertDatabaseCount('credit', 1);

        $this->assertTrue((new Invoices())->processPaidInvoice(71, false));
        $this->assertDatabaseCount('laravel_jobs', 0);
    }

    public function test_worker_reaches_failed_jobs_with_the_original_legacy_invoice_payload(): void
    {
        $this->useDatabaseQueue();
        $this->denyRechargeLedgerWrites();

        \app\queue\job\InvoicePaid::push(['invoiceid' => 71, 'email' => false]);
        $original = DB::table('laravel_jobs')->sole();

        $this->workInvoiceQueue();
        $this->assertSame($original->payload, DB::table('laravel_jobs')->sole()->payload);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->workInvoiceQueue();
        $this->workInvoiceQueue();

        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame($original->payload, $failed->payload);
        $this->assertStringContainsString('synthetic recharge ledger failure', $failed->exception);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('credit', 0);
    }

    public function test_exhausted_native_attempts_enter_failed_jobs_and_can_be_retried(): void
    {
        $this->useDatabaseQueue();
        $this->denyRechargeLedgerWrites();

        $this->assertTrue((new Invoices())->processPaidInvoice(71, false));
        $original = DB::table('laravel_jobs')->sole();
        $this->workInvoiceQueue();
        $this->workInvoiceQueue();
        $this->workInvoiceQueue();

        $failed = DB::table('failed_jobs')->sole();
        $this->assertSame($original->payload, $failed->payload);
        $this->assertSame('billing', $failed->queue);
        $this->assertStringContainsString('synthetic recharge ledger failure', $failed->exception);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'failed']);
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('credit', 0);

        DB::unprepared('DROP TRIGGER deny_recharge_ledger');
        $this->artisan('queue:retry', ['id' => [$failed->uuid]])->assertSuccessful();
        $this->workInvoiceQueue();
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'completed']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 15.25]);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_failed_initial_publication_is_durable_and_the_recovery_command_resumes_it(): void
    {
        $this->useDatabaseQueue();
        Schema::drop('laravel_jobs');

        $this->assertTrue((new Invoices())->processPaidInvoice(71, false));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending']);
        $this->assertDatabaseCount('credit', 0);

        (require base_path('database/migrations/2026_11_28_000002_create_laravel_jobs_table.php'))->up();
        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices')->assertSuccessful();
        $this->artisan('zjmf:dispatch-paid-invoices')->assertSuccessful();
        $this->assertDatabaseCount('laravel_jobs', 1);
        $this->workInvoiceQueue();
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'completed']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 15.25]);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_inline_failure_keeps_the_paid_invoice_available_for_cron_recovery(): void
    {
        $this->useDatabaseQueue();
        DB::table('configuration')->where('setting', 'shd_process_paid_invoice')->update(['value' => '0']);
        $this->denyRechargeLedgerWrites();

        $this->assertFalse((new Invoices())->processPaidInvoice(71, false));
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending']);
        $this->assertDatabaseCount('credit', 0);

        DB::unprepared('DROP TRIGGER deny_recharge_ledger');
        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices')->assertSuccessful();
        $this->workInvoiceQueue();

        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'completed']);
        $this->assertDatabaseCount('credit', 1);
    }

    public function test_recovery_ignores_a_stale_job_when_the_original_publish_result_was_unknown(): void
    {
        $this->useDatabaseQueue();
        $publications = 0;
        Event::listen(JobQueued::class, static function () use (&$publications): void {
            if (++$publications === 1) {
                throw new RuntimeException('synthetic queue acknowledgement failure');
            }
        });

        $this->assertTrue((new Invoices())->processPaidInvoice(71, false));
        $this->assertDatabaseCount('laravel_jobs', 1);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'pending']);

        $this->travel(61)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 71])->assertSuccessful();
        $this->assertDatabaseCount('laravel_jobs', 2);
        $this->workInvoiceQueue();
        $this->assertDatabaseCount('credit', 0);
        $this->workInvoiceQueue();
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => 71, 'status' => 'completed']);
    }

    public function test_paid_invoice_does_not_publish_until_the_outermost_transaction_commits(): void
    {
        $this->useDatabaseQueue();
        $invoices = new Invoices();
        DB::beginTransaction();
        $this->assertTrue($invoices->processPaidInvoice(71, false));
        $this->assertDatabaseCount('laravel_jobs', 0);
        DB::rollBack();
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        $this->assertDatabaseCount('laravel_jobs', 0);

        DB::beginTransaction();
        DB::transaction(fn () => $this->assertTrue($invoices->processPaidInvoice(71, false)));
        $this->assertDatabaseCount('laravel_jobs', 0);
        DB::commit();
        $this->assertDatabaseCount('laravel_jobs', 1);
        $this->workInvoiceQueue();
        $this->assertDatabaseCount('credit', 1);
    }

    private function useDatabaseQueue(): void
    {
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => DB::getDefaultConnection(),
            'queue.failed.database' => DB::getDefaultConnection(),
        ]);
        $this->app->forgetInstance('queue.failer');
        foreach (['000001_create_failed_jobs_table', '000002_create_laravel_jobs_table'] as $migration) {
            (require base_path("database/migrations/2026_11_28_{$migration}.php"))->up();
        }
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require base_path('database/migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'amount' => '5.25']);
    }

    private function denyRechargeLedgerWrites(): void
    {
        $this->rejectDatabaseWrite('deny_recharge_ledger', 'INSERT', 'credit', 'synthetic recharge ledger failure');
    }

    private function workInvoiceQueue(): void
    {
        $this->travel(11)->seconds();
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'billing,default', '--once' => true,
            '--tries' => 3, '--sleep' => 0, '--timeout' => 30, '--force' => true,
        ])->assertSuccessful();
    }

    public function test_replaying_recharge_does_not_duplicate_identical_items(): void
    {
        DB::table('invoice_items')->insert([
            ['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'amount' => '5.25'],
            ['id' => 2, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'amount' => '5.25'],
        ]);
        $job = new InvoicePaidJob(['invoiceid' => 71, 'email' => false]);
        $job->handle();

        $job->handle();

        $this->assertEquals(20.50, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertEquals(10.50, DB::table('credit')->sum('amount'));
        $this->assertSame(2, DB::table('credit')->count());
    }

    public function test_retired_hook_progress_does_not_block_fulfillment_but_real_incomplete_effects_do(): void
    {
        $this->useDatabaseQueue();
        $effects = new \App\Services\Logic\PaidInvoiceEffects(71);
        DB::table('paid_invoice_effects')->insert([
            ['dispatch_id' => 71, 'item_id' => 0, 'action' => 'paid_hook', 'status' => 'failed'],
            ['dispatch_id' => 71, 'item_id' => 0, 'action' => 'before_email_hook', 'status' => 'unknown'],
        ]);
        $this->assertFalse($effects->hasIncomplete());

        foreach (['failed', 'unknown'] as $status) {
            DB::table('paid_invoice_effects')->updateOrInsert(
                ['dispatch_id' => 71, 'item_id' => 81, 'action' => 'create'], ['status' => $status],
            );
            $this->assertTrue($effects->hasIncomplete());
        }
        $effects->resumeConfirmed(81, 'create');
        $this->assertFalse($effects->hasIncomplete());
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'paid_hook', 'status' => 'failed']);
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'before_email_hook', 'status' => 'unknown']);
    }

    public function test_historical_recharge_ledger_counts_without_charging_the_same_item_again(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '15.25']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'amount' => '5.25']);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 71, 'description' => 'Add Funds Invoice #71', 'amount' => '5.25']);

        (new InvoicePaidJob(['invoiceid' => 71, 'email' => false]))->handle();

        $this->assertEquals(15.25, DB::table('clients')->where('id', 7)->value('credit'));
        $this->assertSame(1, DB::table('credit')->count());
    }

    public function test_failed_renewal_resumes_through_admin_without_extending_the_local_term_again(): void
    {
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 51, 'type' => 'renew']);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'new_cycle' => 'monthly', 'new_recurring_amount' => '12.00']);
        $host = Mockery::mock(Host::class);
        $host->shouldReceive('renew')->with(51)->once()->andReturn(['status' => 406, 'msg' => 'upstream pending']);
        $host->shouldReceive('renew')->with(51)->once()->andReturn(['status' => 200, 'msg' => 'renewed']);
        $this->app->instance(Host::class, $host);
        $job = new InvoicePaidJob(['invoiceid' => 71, 'email' => false]);

        $job->handle();
        $expected = strtotime('2027-02-15 UTC');
        $this->assertSame($expected, DB::table('host')->where('id', 51)->value('nextduedate'));
        $this->assertSame('Y', DB::table('renew_cycle')->where('id', 81)->value('paid'));
        $this->assertSame('Pending', DB::table('renew_cycle')->where('id', 81)->value('status'));
        $operation = DB::table('run_maping')->sole();
        $this->assertSame(0, $operation->status);
        $this->assertSame(1, json_decode($operation->active_type_param, true)['paid_operation_id']);

        $job->handle();
        $this->assertSame($expected, DB::table('host')->where('id', 51)->value('nextduedate'));
        $this->assertSame('Pending', DB::table('renew_cycle')->where('id', 81)->value('status'));

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/run_map/repeat_task', ['rm_id' => $operation->id])
            ->assertOk()->assertJsonPath('status', 200);
        $job->handle();

        $this->assertSame($expected, DB::table('host')->where('id', 51)->value('nextduedate'));
        $this->assertSame('Completed', DB::table('renew_cycle')->where('id', 81)->value('status'));
        $this->assertSame(1, DB::table('run_maping')->sole()->status);
    }

    public function test_paid_renewal_for_a_deleted_host_records_a_failure_without_changing_its_term(): void
    {
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Deleted']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 51, 'type' => 'renew']);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'new_cycle' => 'monthly', 'new_recurring_amount' => '12.00']);
        $host = Mockery::mock(Host::class);
        $host->shouldNotReceive('renew');
        $this->app->instance(Host::class, $host);

        (new InvoicePaidJob(['invoiceid' => 71, 'email' => false]))->handle();

        $this->assertDatabaseHas('host', ['id' => 51, 'domainstatus' => 'Deleted', 'nextduedate' => strtotime('2027-01-15 UTC')]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'N', 'status' => 'Pending']);
        $this->assertSame(0, DB::table('run_maping')->sole()->status);
    }

    public function test_failed_config_upgrade_records_one_local_change_and_admin_retry_completes_it(): void
    {
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 81, 'type' => 'upgrade']);
        DB::table('orders')->insert(['id' => 61]);
        DB::table('upgrades')->insert([
            'id' => 81, 'order_id' => 61, 'uid' => 7, 'relid' => 51, 'type' => 'configoptions',
            'original_value' => '91=>0', 'new_value' => '92', 'recurring_change' => '3.25',
        ]);
        DB::table('product_config_options')->insert(['id' => 91, 'option_type' => 1, 'option_name' => 'Plan']);
        $host = Mockery::mock(Host::class);
        $host->shouldReceive('changePackage')->with(51, [], 1, 0, 81, Mockery::type(\Closure::class))
            ->once()->andReturn(['status' => 406, 'msg' => 'upstream pending']);
        $host->shouldReceive('changePackage')->with(51, [], 1, 0, 81, Mockery::type(\Closure::class))
            ->once()->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge) {
                $this->assertTrue($acknowledge());

                return ['status' => 200, 'msg' => 'upgraded'];
            });
        $this->app->instance(Host::class, $host);
        $job = new InvoicePaidJob(['invoiceid' => 71, 'email' => false]);

        $job->handle();
        $this->assertEquals(3.25, DB::table('host')->where('id', 51)->value('amount'));
        $this->assertSame('Y', DB::table('upgrades')->where('id', 81)->value('paid'));
        $this->assertSame('Pending', DB::table('upgrades')->where('id', 81)->value('status'));
        $operation = DB::table('run_maping')->sole();
        $this->assertSame(0, $operation->status);

        $job->handle();
        $this->assertEquals(3.25, DB::table('host')->where('id', 51)->value('amount'));
        $this->assertSame('Pending', DB::table('upgrades')->where('id', 81)->value('status'));

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/run_map/repeat_task', ['rm_id' => $operation->id])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertTrue((new Upgrade())->doUpgrade(81));
        $job->handle();

        $this->assertEquals(3.25, DB::table('host')->where('id', 51)->value('amount'));
        $this->assertSame('Completed', DB::table('upgrades')->where('id', 81)->value('status'));
        $this->assertSame(1, DB::table('run_maping')->sole()->status);
    }

    public function test_paid_product_upgrade_leaves_the_instance_unchanged_after_a_supplier_switch(): void
    {
        DB::table('products')->where('id', 11)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 12, 'upstream_pid' => 21,
            'stock_control' => 1, 'qty' => 2,
        ]);
        DB::table('products')->insert([
            'id' => 20, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 12, 'upstream_pid' => 24,
            'pay_type' => '{"pay_type":"recurring"}', 'stock_control' => 1, 'qty' => 3,
        ]);
        DB::table('host')->where('id', 51)->update([
            'dcimid' => 71, 'binding_api_type' => 'zjmf_api',
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 21,
        ]);
        $this->seedPaidProductUpgrade();
        $module = Mockery::mock(Host::class);
        $module->shouldReceive('changePackage')->andReturn(['status' => 406, 'msg' => 'unexpected module call']);
        $this->app->instance(Host::class, $module);

        (new InvoicePaidJob(['invoiceid' => 71, 'email' => false]))->handle();

        $this->assertDatabaseHas('host', [
            'id' => 51, 'productid' => 11, 'dcimid' => 71, 'amount' => 0,
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 21,
        ]);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 2]);
        $this->assertDatabaseHas('products', ['id' => 20, 'qty' => 3]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
        $module->shouldNotHaveReceived('changePackage');
    }

    public function test_paid_product_upgrade_changes_the_sku_within_the_bound_account_once(): void
    {
        DB::table('products')->where('id', 11)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 12, 'upstream_pid' => 21,
        ]);
        DB::table('products')->insert([
            'id' => 20, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 11, 'upstream_pid' => 24,
            'pay_type' => '{"pay_type":"recurring"}',
        ]);
        DB::table('host')->where('id', 51)->update([
            'dcimid' => 71, 'binding_api_type' => 'zjmf_api',
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 21,
        ]);
        $this->seedPaidProductUpgrade();
        $module = Mockery::mock(Host::class);
        $expectedParams = Mockery::on(fn (array $params) => $params['customfields'] === ['vserverid' => 0]
            && $params['target_upstream_binding']['zjmf_api_id'] === 11
            && $params['target_upstream_binding']['upstream_pid'] === 24);
        $module->shouldReceive('changePackage')->once()->with(51, $expectedParams, 0, 1, 81, Mockery::type(\Closure::class))
            ->andReturn(['status' => 406, 'msg' => 'upstream pending']);
        $module->shouldReceive('changePackage')->once()->with(51, $expectedParams, 0, 1, 81, Mockery::type(\Closure::class))
            ->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge) {
                $this->assertTrue($acknowledge());

                return ['status' => 200, 'msg' => 'upgraded'];
            });
        $this->app->instance(Host::class, $module);
        $job = new InvoicePaidJob(['invoiceid' => 71, 'email' => false]);

        $job->handle();
        $this->assertDatabaseHas('host', [
            'id' => 51, 'productid' => 20, 'dcimid' => 71, 'amount' => 12,
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 21,
        ]);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending', 'paid' => 'Y']);
        DB::table('products')->where('id', 20)->update(['zjmf_api_id' => 99, 'upstream_pid' => 90]);
        $retry = (new Upgrade())->completePaidUpgrade(81, 51, true);
        $this->assertSame(200, $retry['status']);
        $job->handle();

        $this->assertDatabaseHas('host', [
            'id' => 51, 'productid' => 20, 'dcimid' => 71, 'amount' => 12,
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 24,
        ]);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed', 'paid' => 'Y']);
    }

    public function test_paid_product_upgrade_does_not_promote_or_retry_a_changed_remote_instance(): void
    {
        DB::table('products')->where('id', 11)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 11, 'upstream_pid' => 21,
        ]);
        DB::table('products')->insert([
            'id' => 20, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 11, 'upstream_pid' => 24,
            'pay_type' => '{"pay_type":"recurring"}',
        ]);
        DB::table('host')->where('id', 51)->update([
            'dcimid' => 71, 'binding_api_type' => 'zjmf_api',
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 21,
        ]);
        $this->seedPaidProductUpgrade();
        $module = Mockery::mock(Host::class);
        $module->shouldReceive('changePackage')->once()->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge) {
            DB::table('host')->where('id', 51)->update(['dcimid' => 72]);
            $this->assertFalse($acknowledge());

            return ['status' => 409, 'msg' => 'instance changed'];
        });
        $this->app->instance(Host::class, $module);

        $this->assertFalse((new Upgrade())->doUpgrade(81));
        $this->assertDatabaseHas('host', ['id' => 51, 'productid' => 20, 'dcimid' => 72, 'binding_upstream_pid' => 21]);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending', 'paid' => 'Y']);
        $operation = json_decode(DB::table('run_maping')->sole()->active_type_param, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($operation['module_acknowledged']);
        DB::table('host')->where('id', 51)->update(['dcimid' => 71]);
        $this->assertSame(400, (new Upgrade())->completePaidUpgrade(81, 51, true)['status']);
    }

    private function seedPaidProductUpgrade(): void
    {
        Schema::create('customfields', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->integer('relid');
            $table->string('fieldname');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('relid');
            $table->integer('fieldid');
            $table->string('value');
        });
        Schema::table('product_config_options', function (Blueprint $table): void {
            foreach (['gid', 'hidden', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->id();
            $table->integer('config_id');
            $table->string('option_name');
            foreach (['qty_minimum', 'qty_maximum', 'sort_order'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->integer('default')->default(0);
        });
        DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'rel_id' => 81, 'type' => 'upgrade']);
        DB::table('orders')->insert(['id' => 61]);
        DB::table('upgrades')->insert([
            'id' => 81, 'order_id' => 61, 'uid' => 7, 'relid' => 51, 'type' => 'product',
            'original_value' => '11', 'new_value' => '20', 'new_cycle' => 'monthly', 'new_recurring_amount' => '12.00',
        ]);
    }

    public function test_invalid_paid_host_trial_unit_preserves_the_existing_expiry(): void
    {
        $due = strtotime('2027-01-15 UTC');
        DB::table('orders')->insert(['id' => 31, 'amount' => '10.00']);
        DB::table('host')->where('id', 51)->update([
            'orderid' => 31, 'billingcycle' => 'ontrial', 'nextinvoicedate' => $due,
        ]);
        DB::table('products')->where('id', 11)->update([
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_cycle":2,"pay_ontrial_cycle_type":"0"}',
        ]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'host', 'rel_id' => 51]);

        try {
            (new Invoices())->processPaidInvoiceFinal(71, false);
            $this->fail('Expected the invalid trial cycle to stop fulfillment.');
        } catch (\DomainException $error) {
            $this->assertSame(lang('CYCLE_ERROR'), $error->getMessage());
        }

        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $due, 'nextinvoicedate' => $due]);
    }

    public function test_missing_and_unpaid_invoices_do_not_run_paid_effects(): void
    {
        DB::table('invoices')->where('id', 71)->update(['status' => 'Unpaid']);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'recharge', 'amount' => '5.25']);
        (new InvoicePaidJob(['invoiceid' => 71, 'email' => false]))->handle();
        (new InvoicePaidJob(['invoiceid' => 72, 'email' => false]))->handle();
        $this->assertSame(0, DB::table('credit')->count());
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->id();
            $table->string('user_login')->default('Administrator');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('activity_log', function (Blueprint $table): void {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->nullable();
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('dcim_buy_record', function (Blueprint $table): void {
            $table->integer('invoiceid');
            $table->integer('status');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('username');
            $table->string('phonenumber')->default('');
            $table->integer('groupid')->default(0);
            $table->integer('currency')->default(1);
            $table->decimal('credit', 10, 2)->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('description')->default('');
            $table->string('notes')->default('');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->string('status');
            $table->unsignedInteger('paid_time')->default(0);
            $table->string('invoice_num')->default('');
            $table->string('notes')->default('');
            $table->integer('is_delete')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id');
            $table->integer('uid');
            $table->integer('rel_id')->default(0);
            $table->string('type');
            $table->decimal('amount', 10, 2)->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('promo_code')->default('');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'productid', 'nextduedate', 'nextinvoicedate', 'update_time', 'port', 'flag', 'promoid',
                'dcimid', 'binding_zjmf_api_id', 'binding_upstream_pid', 'orderid', 'regdate'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('billingcycle')->default('monthly');
            $table->string('domainstatus')->default('Active');
            $table->string('binding_api_type')->default('');
            $table->string('dedicatedip')->default('');
            $table->string('domain')->default('');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            foreach (['pay_type', 'api_type', 'type', 'name', 'upgrade_email'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['zjmf_api_id', 'upstream_pid', 'stock_control', 'qty', 'welcome_email'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('renew_cycle', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->string('new_cycle');
            $table->decimal('new_recurring_amount', 10, 2);
            $table->string('status')->default('Pending');
            $table->string('paid')->default('N');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('upgrades', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'relid', 'order_id', 'days_remaining'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'original_value', 'new_value'] as $field) {
                $table->string($field)->default('');
            }
            $table->decimal('recurring_change', 10, 2)->default(0);
            $table->decimal('new_recurring_amount', 10, 2)->default(0);
            $table->string('new_cycle')->default('');
            $table->string('status')->default('Pending');
            $table->string('paid')->default('N');
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty')->default(0);
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('option_type');
            $table->string('option_name');
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'user', 'products'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('module');
            $table->string('name');
            $table->integer('status');
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->id();
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'create_time', 'last_execute_time'] as $field) {
                $table->integer($field);
            }
            foreach (['user', 'description', 'active_user', 'active_type_param'] as $field) {
                $table->text($field)->nullable();
            }
        });
    }
}
