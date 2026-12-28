<?php

namespace Tests\Support;

use App\Services\Cron\CronTaskContext;
use App\Services\Cron\InvoiceReminders;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\InvoiceFulfillmentLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;

trait QueuedRenewalCases
{
    private function withContendedInvoiceLock(string $stage, callable $operation): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'mysql') {
            config(['database.connections.competitor' => $connection->getConfig()]);
            $key = 'paid-invoice:'.sha1($connection->getDatabaseName().':'.$connection->getTablePrefix().':71:'.$stage);
            DB::purge('competitor');
            $other = DB::connection('competitor');
            $this->assertNotSame((int) $connection->selectOne('SELECT CONNECTION_ID() AS id')->id, (int) $other->selectOne('SELECT CONNECTION_ID() AS id')->id);
            $this->assertSame(1, (int) $other->selectOne('SELECT GET_LOCK(?,0) AS acquired', [$key])->acquired);
            try {
                $operation();
            } finally {
                $other->selectOne('SELECT RELEASE_LOCK(?)', [$key]);
                DB::purge('competitor');
            }
        } else {
            app(InvoiceFulfillmentLock::class)->$stage(71, $operation);
        }
    }

    public function test_daily_retry_renews_locally_once_while_supplier_waits_for_funds(): void
    {
        $this->oldDue = $this->remoteDue = time() + 3600;
        $this->newDue = getNextTime('monthly', 1, $this->oldDue);
        DB::table('host')->update(['nextduedate' => $this->oldDue, 'nextinvoicedate' => $this->oldDue]);
        DB::table('renew_cycle')->update(['expire_time' => $this->oldDue]);
        DB::table('invoices')->update(['due_time' => $this->oldDue]);
        DB::table('clients')->update(['credit' => 5]);
        $scan = fn () => (new InvoiceReminders(new CronTaskContext(fn () => $this->fail('Unexpected new bill'))))
            ->invoice(['cron_invoice_create_default_days' => 7, 'cron_invoice_pay_email' => 0]);
        $scan();
        $this->assertDatabaseEmpty('credit');
        $this->assertSame([], $this->calls);
        DB::table('clients')->update(['credit' => 30]);
        $this->paymentStarted = time();
        $scan();
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->assertSame($this->oldDue, $this->remoteDue);
        $before = $this->calls;
        $scan();
        $this->assertLocal('Pending');
        $this->assertSame($before, $this->calls);
        $this->supplierFunded = true;
        $this->assertSame(200, $this->repeat($this->failedTasks()[0]['id']));
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->remoteDebits);
        $this->assertSame($this->newDue, $this->remoteDue);
    }

    private function enableRetryQueue(): void
    {
        (require database_path('migrations/2026_11_28_000002_create_laravel_jobs_table.php'))->up();
        config(['queue.default' => 'database', 'queue.connections.database.connection' => config('database.default'),
            'queue.connections.database.table' => 'laravel_jobs']);
    }

    private function processRetry(): void
    {
        $job = Queue::connection('database')->pop('billing');
        $this->assertNotNull($job);
        $job->fire();
    }

    public function test_queued_renewals_allow_two_hosts_on_one_invoice_without_waiting_or_double_charging(): void
    {
        DB::table('host')->insert(['id' => 52, 'dcimid' => 82] + (array) DB::table('host')->find(51));
        DB::table('invoice_items')->insert(['id' => 2, 'rel_id' => 52] + (array) DB::table('invoice_items')->find(1));
        DB::table('renew_cycle')->insert(['id' => 82, 'relid' => 2] + (array) DB::table('renew_cycle')->find(81));
        DB::table('invoices')->update(['subtotal' => 20, 'total' => 20]);
        $attempts = $orders = $paid = $running = [];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(
            function ($url, $payload) use (&$attempts, &$orders, &$paid, &$running): array {
                switch ('/'.ltrim(parse_url($url, PHP_URL_PATH), '/')) {
                    case '/host/header':
                        $due = in_array($payload['host_id'] + 100, $paid, true) ? $this->newDue : $this->oldDue;
                        return ['status' => 200, 'data' => ['host_data' => ['nextduedate' => $due]]];
                    case '/host/renew':
                        $orders[] = $payload['hostid'];
                        return ['status' => 200, 'data' => ['invoiceid' => $payload['hostid'] + 100]];
                    case '/apply_credit':
                        $attempts[] = $payload['invoiceid'];
                        if (!$this->supplierFunded) {
                            return ['status' => 400, 'msg' => '余额不足'];
                        }
                        $paid[] = $payload['invoiceid'];
                        return ['status' => 1001];
                    case '/get_invoices_detail':
                        $id = $payload['id'];
                        $running[] = array_column($this->failedTasks(), 'retry_state', 'host_id');
                        return ['status' => 200, 'data' => [
                            'detail' => ['id' => $id, 'status' => in_array($id, $paid) ? 'Paid' : 'Unpaid'],
                            'invoice_items' => [['type' => 'renew', 'rel_id' => $id - 100]],
                        ]];
                }
                $this->fail('Unexpected supplier request');
            });
        $this->assertSame(1001, $this->pay(false));
        $this->enableRetryQueue();
        $tasks = array_column($this->failedTasks(), 'id', 'host_id');
        $this->assertCount(2, $tasks);
        $this->supplierFunded = true;
        foreach ([51, 51, 52] as $host) {
            $this->assertSame(202, $this->repeat($tasks[$host]));
        }
        $this->assertDatabaseCount('laravel_jobs', 2);
        $this->assertSame(['queued', 'queued'], array_column($this->failedTasks(), 'retry_state'));
        $this->assertSame([], $paid);
        $this->processRetry();
        $this->assertSame('running', $running[0][51]);
        $this->assertSame('queued', $running[0][52]);
        $this->assertSame([181], $paid);
        $this->assertSame(400, $this->repeat($tasks[51]));
        $this->processRetry();
        $this->assertSame([181, 182], $paid);
        $this->assertEqualsCanonicalizing([81, 82], $orders);
        $this->assertCount(4, $attempts);
        $this->assertSame([], $this->failedTasks());
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 10]);
        $this->assertSame(2, DB::table('host')->where('nextduedate', $this->newDue)->count());
        $this->assertSame(2, DB::table('renew_cycle')->where('status', 'Completed')->count());
    }

    public static function retryLocks(): array
    {
        return [['effect', false], ['fulfillment', true]];
    }

    #[DataProvider('retryLocks')]
    public function test_queued_renewal_only_defers_for_invoice_lock(string $stage, bool $auto): void
    {
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->enableRetryQueue();
        $this->supplierFunded = true;
        $id = $this->failedTasks()[0]['id'];
        $this->assertSame(202, $this->repeat($id));
        $before = $this->calls;
        $this->withContendedInvoiceLock($stage, fn () => $this->processRetry());
        $this->assertSame($before, $this->calls);
        $this->assertSame('queued', $this->failedTasks()[0]['retry_state']);
        $this->assertSame(202, $this->repeat($id));
        $this->assertDatabaseCount('laravel_jobs', 1);
        $this->assertNull(Queue::connection('database')->pop('billing'));
        $this->travel(11)->seconds();
        $this->processRetry();
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->remoteDebits);
        $this->assertDatabaseEmpty('laravel_jobs');
    }

    public function test_queued_renewal_releases_failed_row_and_never_replays_an_uncertain_payment(): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->enableRetryQueue();
        $id = $this->failedTasks()[0]['id'];
        foreach (['rejected', 'timeout', 'rejected'] as $index => $response) {
            $this->response = $response;
            $this->supplierFunded = $index > 0;
            $this->assertSame(202, $this->repeat($id));
            $this->processRetry();
            $this->assertDatabaseEmpty('laravel_jobs');
            $row = $this->failedTasks()[0];
            $this->assertNull($row['retry_state']);
            $this->assertStringContainsString($index ? '支付结果未确认' : '余额不足', $row['description']);
            $this->assertLocal('Pending');
        }
        $this->assertSame(3, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(0, $this->remoteDebits);
    }

    public function test_queued_renewal_dispatch_failure_and_worker_interruption_allow_new_manual_retry(): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->enableRetryQueue();
        $id = $this->failedTasks()[0]['id'];
        $before = $this->calls;
        $this->rejectDatabaseWrite('deny_retry', 'INSERT', 'laravel_jobs', 'queue offline');
        $this->assertSame(400, $this->repeat($id));
        $this->assertNull($this->failedTasks()[0]['retry_state']);
        DB::unprepared('DROP TRIGGER deny_retry');
        $this->assertSame(202, $this->repeat($id));
        $job = Queue::connection('database')->pop('billing');
        $job->fail(new \RuntimeException('interrupted'));
        $row = $this->failedTasks()[0];
        $this->assertNull($row['retry_state']);
        $this->assertStringContainsString('核对上游原单', $row['description']);
        $this->assertSame($before, $this->calls);
        $this->supplierFunded = true;
        $this->assertSame(202, $this->repeat($id));
        $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'billing', '--once' => true, '--sleep' => 0, '--force' => true,
        ])->assertExitCode(0);
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertSame(1, $this->remoteDebits);
        $this->assertLocal('Completed');
    }

    public function test_queued_renewal_survives_a_backlog_longer_than_an_hour(): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->enableRetryQueue();
        $this->supplierFunded = true;
        $id = $this->failedTasks()[0]['id'];
        $this->assertSame(202, $this->repeat($id));
        $this->travel(61)->minutes();
        \Illuminate\Support\Facades\Cache::put('zjmf_finance_jwt_5', 'synthetic', 3600);
        $this->assertSame(202, $this->repeat($id));
        $this->assertDatabaseCount('laravel_jobs', 1);
        $this->processRetry();
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->remoteDebits);
    }

    public static function lostMarkers(): array
    {
        return [['expired'], ['cleared'], ['newer result'], ['completed']];
    }

    #[DataProvider('lostMarkers')]
    public function test_queued_renewal_reports_a_lost_marker_only_for_the_original_failure(string $scenario): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->enableRetryQueue();
        $before = $this->calls;
        $id = $this->failedTasks()[0]['id'];
        $this->assertSame(202, $this->repeat($id));
        if ($scenario === 'expired') {
            $this->travel(25)->hours();
        } else {
            \Illuminate\Support\Facades\Cache::forget('zjmf:renewal-retry:'.$id);
        }
        if ($scenario === 'newer result' || $scenario === 'completed') {
            DB::table('run_maping')->where('id', $id)->update(['description' => '最新结果', 'status' => (int) ($scenario === 'completed')]);
        }
        $this->processRetry();
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertSame($before, $this->calls);
        if ($scenario === 'newer result' || $scenario === 'completed') {
            $this->assertDatabaseHas('run_maping', ['id' => $id, 'description' => '最新结果', 'status' => (int) ($scenario === 'completed')]);
            return;
        }
        $this->assertStringContainsString('任务已过期', $this->failedTasks()[0]['description']);
        $this->assertSame(202, $this->repeat($id));
        $this->assertDatabaseCount('laravel_jobs', 1);
    }

    public function test_queued_renewal_expired_job_cannot_consume_new_request_or_changed_payment(): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->enableRetryQueue();
        $before = $this->calls;
        $id = $this->failedTasks()[0]['id'];
        $this->assertSame(202, $this->repeat($id));
        $this->travel(25)->hours();
        $this->assertSame(202, $this->repeat($id));
        $this->processRetry();
        $this->assertSame('queued', $this->failedTasks()[0]['retry_state']);
        DB::table('invoices')->increment('paid_time');
        $this->processRetry();
        $this->assertNull($this->failedTasks()[0]['retry_state']);
        $this->assertStringContainsString('原账单或上游绑定已变化', $this->failedTasks()[0]['description']);
        $this->assertSame($before, $this->calls);
        $this->assertDatabaseEmpty('laravel_jobs');
    }
}
