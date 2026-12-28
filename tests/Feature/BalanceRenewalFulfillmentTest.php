<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\RunMapController;
use App\Services\Billing\Home\BalancePayment;
use App\Services\Billing\Home\HomePaymentContext;
use App\Services\Bots\BotNotifications;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Jobs\InvoicePaidJob;
use App\Http\LegacyRequest as Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class BalanceRenewalFulfillmentTest extends TestCase
{
    use ProductEditDatabase;
    use \Tests\Support\FinanceRenewalCases;
    use \Tests\Support\QueuedRenewalCases;

    private int $oldDue;
    private int $newDue;
    private int $remoteDue;
    private string $remoteStatus = 'Unpaid';
    private string $response = 'rejected';
    private bool $supplierFunded = false;
    private array $calls = [];
    private int $remoteDebits = 0;
    private int $paidTime;
    private ?array $firstDebit = null;
    private int $paymentStarted;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'configuration', 'clients', 'invoices', 'invoice_items', 'host', 'products', 'renew_cycle',
            'accounts', 'credit', 'cancel_requests', 'upgrades', 'run_maping', 'activity_log', 'admin_log',
            'message_template', 'dcim_buy_record', 'zjmf_finance_api', 'user',
        ]);
        foreach ([
            '2026_11_28_000005_add_upstream_binding_to_host',
            '2026_11_28_000009_create_paid_invoice_dispatches_table',
            '2026_12_02_000004_create_paid_invoice_effects_table',
            '2026_12_02_000005_create_paid_upstream_renewals_table',
            '2026_12_05_000003_add_credit_operation_provenance',
        ] as $migration) {
            (require database_path('migrations/'.$migration.'.php'))->up();
        }
        $this->oldDue = strtotime('2027-01-01 00:00:00 UTC');
        $this->newDue = strtotime('2027-02-01 00:00:00 UTC');
        $this->remoteDue = $this->oldDue;
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'r05-fixture']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture', 'credit' => 30, 'defaultgateway' => 'fixture']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'api_type' => 'zjmf_api', 'zjmf_api_id' => 5,
            'upstream_pid' => 111, 'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}']);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'dcimid' => 81,
            'domainstatus' => 'Active', 'initiative_renew' => 1, 'billingcycle' => 'monthly', 'nextduedate' => $this->oldDue,
            'nextinvoicedate' => $this->oldDue, 'amount' => 10]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid',
            'is_cron' => 1, 'subtotal' => 10, 'total' => 10, 'credit' => 0, 'due_time' => $this->oldDue]);
        DB::table('invoice_items')->insert(['id' => 1, 'invoice_id' => 71, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51, 'amount' => 10]);
        DB::table('renew_cycle')->insert(['id' => 81, 'relid' => 1, 'uid' => 7, 'expire_time' => $this->oldDue,
            'new_cycle' => 'monthly', 'new_recurring_amount' => 10, 'status' => 'Pending', 'paid' => 'N']);
        DB::table('zjmf_finance_api')->insert(['id' => 5, 'hostname' => 'https://supplier.example.invalid', 'is_resource' => 0]);
        Cache::put('zjmf_finance_jwt_5', 'synthetic', 3600);
        $this->mock(BotNotifications::class)->shouldIgnoreMissing();
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing($this->supplier(...));
    }

    public static function scenarios(): array
    {
        $data = [];
        foreach (['ordinary' => false, 'automatic' => true] as $mode => $auto) {
            foreach (['rejected', 'rejected_already_paid', 'timeout', 'paid_after_timeout', 'order_timeout'] as $scenario) {
                $data[$mode.'_'.$scenario] = [$auto, $scenario];
            }
        }
        return $data;
    }

    private function supplier($url, $payload, $timeout, $verb): array
    {
        $this->assertStringStartsWith('https://supplier.example.invalid/', $url);
        $path = '/'.ltrim(parse_url($url, PHP_URL_PATH), '/');
        $this->calls[] = $path;
        switch ($path) {
            case '/host/header':
                $this->assertSame('GET', $verb);
                $this->assertSame(['host_id' => 81], $payload);
                return ['status' => 200, 'data' => ['host_data' => ['nextduedate' => $this->remoteDue]]];
            case '/host/renew':
                $this->assertSame('POST', $verb);
                $this->assertSame(['hostid' => 81, 'billingcycles' => 'monthly'], $payload);
                if ($this->response === 'order_timeout') {
                    return ['status' => 400, 'msg' => 'CURL ERROR:Operation timed out', 'uncertain' => true];
                }
                return ['status' => 200, 'data' => ['invoiceid' => 123]];
            case '/apply_credit':
                $this->assertSame('POST', $verb);
                $this->assertSame(['invoiceid' => 123, 'use_credit' => 1], $payload);
                if ($this->response === 'timeout' || $this->response === 'paid_after_timeout') {
                    if ($this->response === 'paid_after_timeout') {
                        $this->remoteSettle();
                    }
                    return ['status' => 400, 'msg' => 'CURL ERROR:Operation timed out', 'uncertain' => true];
                }
                if (!$this->supplierFunded && $this->paymentReply !== null) {
                    return $this->paymentReply;
                }
                if (!$this->supplierFunded) {
                    return ['status' => 400, 'msg' => '余额不足：上游模拟余额不足'];
                }
                $this->remoteSettle();
                return $this->response === 'delayed' && $this->paymentReply ? $this->paymentReply : ['status' => 1001];
            case '/get_invoices_detail':
                $this->assertSame('GET', $verb);
                $this->assertSame(['id' => 123], $payload);
                return $this->detailReply ?? ['status' => 200, 'data' => [
                    'detail' => ['id' => 123, 'status' => $this->remoteStatus],
                    'invoice_items' => [['type' => 'renew', 'rel_id' => 81]],
                ]];
            case '/invoices/123':
                $this->assertSame('https://supplier.example.invalid/invoices/123', $url);
                $this->assertSame('GET', $verb);
                $this->assertSame([], $payload);
                return $this->alternateReply;
        }
        $this->fail('Unexpected upstream request: '.$path);
    }

    private function remoteSettle(): void
    {
        $this->assertSame('Unpaid', $this->remoteStatus, '上游重复支付');
        $this->remoteDebits++;
        $this->remoteStatus = 'Paid';
        $this->remoteDue = $this->response === 'delayed' ? $this->remoteDue : $this->newDue;
        if (isset($this->alternateReply['data']['invoices'])) {
            $this->alternateReply['data']['invoices']['status'] = 'Paid';
        }
    }

    private function pay(bool $auto): int
    {
        $this->paymentStarted ??= time();
        if ($auto) {
            return (int) (new Invoices())->useCreditPay(71)['status'];
        }
        $request = Request::create('/apply_credit', 'POST', ['invoiceid' => 71, 'use_credit' => 1, 'enough' => 1]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $response = (new BalancePayment(new HomePaymentContext($request)))->applyCredit(new \think\Request($request));
        return (int) $response->getData(true)['status'];
    }

    private function admin(): RunMapController
    {
        return (new \ReflectionClass(RunMapController::class))->newInstanceWithoutConstructor();
    }

    private function failedTasks(): array
    {
        $request = Request::create('/admin/run_map/list', 'GET', ['query' => ['status' => 0, 'active_type' => 5], 'page' => 1, 'limit' => 20]);
        $this->app->instance('request', $request);
        $result = $this->admin()->runMapList(new \think\Request($request))->getData(true);
        $this->assertSame(200, $result['status']);
        $this->assertCount($result['data']['count'], $result['data']['list']);
        return $result['data']['list'];
    }

    private function repeat(int $id): int
    {
        $request = Request::create('/admin/run_map/repeat_task', 'POST', ['rm_id' => $id]);
        $this->app->instance('request', $request);
        return (int) $this->admin()->repeatTask(new \think\Request($request))->getData(true)['status'];
    }

    private function assertLocal(string $cycle): void
    {
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => 10, 'total' => 0, 'paid_time' => $this->paidTime]);
        $this->assertGreaterThan(0, $this->paidTime);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => 20]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'relid' => 71, 'amount' => 10, 'balance' => 20]);
        $debit = (array) DB::table('credit')->sole();
        $this->firstDebit ??= $debit;
        $this->assertSame($this->firstDebit, $debit);
        $this->assertGreaterThanOrEqual($this->paymentStarted, $debit['create_time']);
        $this->assertLessThanOrEqual(time(), $debit['create_time']);
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $this->newDue, 'nextinvoicedate' => $this->newDue]);
        $this->assertDatabaseHas('renew_cycle', ['id' => 81, 'paid' => 'Y', 'status' => $cycle]);
    }

    public function test_automatic_renewal_calls_the_bound_local_driver_after_settlement_once(): void
    {
        $this->useLocalProduct('normal', 1);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function ($action, $host) use (&$calls): array {
            $calls++;
            $this->assertSame('renew', $action);
            $this->assertSame(51, $host['id']);
            $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
            $this->assertLocal('Pending');
            return ['status' => 200];
        });

        $this->assertSame(200, $this->pay(true));
        $this->assertLocal('Completed');
        $this->assertSame(400, $this->pay(true));
        $this->assertTrue($this->recoverDispatch());
        $this->assertSame(1, $calls);
        $this->assertSame([], $this->calls);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 5, 'status' => 1]);
    }

    public function test_manual_product_completes_without_contacting_a_module(): void
    {
        $this->useLocalProduct('manual', 0);
        app(HostDriverDispatcher::class)->register('manual', ['renew'], fn () => $this->fail('Unexpected module call'));

        $this->assertSame(200, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Completed');
        $this->assertSame([], $this->calls);
        $this->assertDatabaseCount('run_maping', 0);
    }

    public static function localFailures(): array
    {
        return ['rejected' => ['rejected'], 'exception' => ['exception'], 'ambiguous response' => ['uncertain']];
    }

    #[DataProvider('localFailures')]
    public function test_automatic_local_module_failure_preserves_paid_term(string $failure): void
    {
        $this->useLocalProduct('normal', 1);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function ($action, $host, $admin) use (&$calls, $failure): array {
            if (++$calls === 1) {
                return match ($failure) {
                    'rejected' => ['status' => 400, 'msg' => '续期被拒绝'],
                    'exception' => throw new \RuntimeException('Simulated lost module response'),
                    'uncertain' => ['status' => 409, 'msg' => 'Gateway timeout', 'uncertain' => true],
                };
            }
            $this->assertTrue($admin);
            return ['status' => 200];
        });

        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $task = $this->failedTasks()[0];
        $this->assertDatabaseHas('paid_invoice_effects', ['action' => 'balance_renewal', 'status' => $failure === 'rejected' ? 'failed' : 'unknown']);
        if ($failure === 'rejected') {
            $this->assertSame(200, $this->repeat($task['id']));
            $this->assertLocal('Completed');
            $this->assertSame(2, $calls);
            $this->assertSame([], $this->failedTasks());
        } else {
            $this->assertSame(400, $this->repeat($task['id']));
            $this->assertFalse($this->recoverDispatch());
            $this->assertLocal('Pending');
            $this->assertSame(1, $calls);
            $this->assertSame($task['id'], $this->failedTasks()[0]['id']);
        }
    }

    public function test_ordinary_local_unknown_result_keeps_admin_and_dispatch_from_replaying(): void
    {
        $this->useLocalProduct('normal', 1);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function () use (&$calls): array {
            ++$calls;
            return ['status' => 409, 'uncertain' => true, 'msg' => '模块结果待确认'];
        });
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $task = $this->failedTasks()[0];
        $this->assertTrue(json_decode($task['active_type_param'], true)['arguments']['uncertain']);
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertFalse($this->recoverDispatch());
        $this->assertSame(1, $calls);
        $this->assertLocal('Pending');
    }

    public function test_retry_uses_the_old_binding_but_stops_on_instance_binding_or_status_changes(): void
    {
        DB::table('host')->where('id', 51)->update([
            'binding_api_type' => 'zjmf_api', 'binding_zjmf_api_id' => 5, 'binding_upstream_pid' => 111,
        ]);
        DB::table('products')->where('id', 11)->update(['zjmf_api_id' => 6, 'upstream_pid' => 222]);
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $task = $this->failedTasks()[0];
        $before = $this->calls;
        $this->supplierFunded = true;
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Deleted']);
        $this->assertSame(400, $this->repeat($task['id']));
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Active', 'binding_zjmf_api_id' => 6]);
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertSame($before, $this->calls);
        $this->assertLocal('Pending');
        DB::table('host')->where('id', 51)->update(['binding_zjmf_api_id' => 5]);
        $this->assertSame(200, $this->repeat($task['id']));
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/host/renew'));
    }

    public function test_local_module_retry_uses_snapshot_and_rejects_instance_rebinding(): void
    {
        $this->useLocalProduct('normal', 1);
        DB::table('host')->where('id', 51)->update(['binding_api_type' => 'normal', 'binding_server_group' => 1]);
        DB::table('products')->where('id', 11)->update(['server_group' => 2]);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function ($action, $host) use (&$calls): array {
            $this->assertSame(1, $host['server_group']);
            return ++$calls === 1 ? ['status' => 406, 'msg' => '拒绝续期'] : ['status' => 200];
        });
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $task = $this->failedTasks()[0];
        DB::table('host')->where('id', 51)->update(['binding_server_group' => 2]);
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertSame(1, $calls);
        $this->assertLocal('Pending');
        DB::table('host')->where('id', 51)->update(['binding_server_group' => 1]);
        $this->assertSame(200, $this->repeat($task['id']));
        $this->assertLocal('Completed');
        $this->assertSame(2, $calls);
    }

    public function test_admin_retry_respects_the_existing_invoice_lock_and_rejects_an_old_payment(): void
    {
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $task = $this->failedTasks()[0];
        $before = $this->calls;
        $this->supplierFunded = true;
        $this->withContendedInvoiceLock('fulfillment', fn () => $this->assertSame(400, $this->repeat($task['id'])));
        $this->assertSame($before, $this->calls);

        DB::table('invoices')->where('id', 71)->update(['paid_time' => $this->paidTime + 1]);
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertSame($before, $this->calls);
        $this->assertDatabaseHas('run_maping', ['id' => $task['id'], 'status' => 0]);
    }

    public function test_interrupted_before_supplier_call_can_resume_without_a_second_local_debit(): void
    {
        Cache::lock('zjmf:upstream-renew-host:51', 300)->get(fn () => $this->assertSame(400, $this->pay(true)));
        $this->assertSame([], $this->calls);
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'pending']);
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        DB::table('paid_invoice_effects')->where('action', 'balance_renewal')->update(['status' => 'running']);
        $this->supplierFunded = true;
        $this->assertTrue($this->recoverDispatch());
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->remoteDebits);
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
    }

    public static function interruptedRemote(): array
    {
        return [[true, 'paid_after_timeout', 'running'], [true, 'timeout', 'unknown'],
            [true, 'rejected', 'running'], [false, 'paid_after_timeout', 'running']];
    }

    #[DataProvider('interruptedRemote')]
    public function test_interrupted_remote_checks_original_purchase(bool $auto, string $response, string $state): void
    {
        $this->response = $response;
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        DB::table('paid_invoice_effects')->where('action', $auto ? 'balance_renewal' : 'renew')->update(['status' => $state]);
        $this->supplierFunded = true;
        $task = $this->failedTasks()[0];
        if ($response === 'timeout') {
            $this->assertSame(400, $this->repeat($task['id']));
            $this->assertSame(1, $this->countCalls('/apply_credit'));
            $this->assertLocal('Pending');
            $this->remoteSettle();
        }
        if ($auto) {
            $this->assertSame(200, $this->repeat($task['id']));
        } else {
            $this->assertTrue($this->recoverDispatch());
        }
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->remoteDebits);
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame($response === 'rejected' ? 2 : 1, $this->countCalls('/apply_credit'));
        $this->assertDatabaseHas('paid_invoice_dispatches', ['status' => 'completed']);
    }

    public function test_resume_requires_a_stale_original_payment_and_invalidates_old_job(): void
    {
        $this->response = 'paid_after_timeout';
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        DB::table('paid_invoice_dispatches')->update(['status' => 'queued']);
        DB::table('paid_invoice_effects')->update(['status' => 'running']);
        $command = 'zjmf:dispatch-paid-invoices';
        $args = ['invoice' => 71, '--resume' => $dispatch->id];
        $this->artisan($command, $args)->assertFailed();
        $this->travel(301)->seconds();
        $this->artisan($command, ['invoice' => 71, '--diagnose' => true])->expectsOutputToContain('balance_renewal')->assertSuccessful();
        $this->artisan($command, $args + ['--local-renewal' => 'applied'])->assertFailed();
        DB::table('invoices')->update(['paid_time' => $this->paidTime + 1]);
        $this->artisan($command, $args)->assertFailed();
        DB::table('invoices')->update(['paid_time' => $this->paidTime]);
        $this->withContendedInvoiceLock('effect', fn () => $this->artisan($command, $args)->assertFailed()->run());
        $this->artisan($command, $args)->assertSuccessful();
        $this->artisan($command, $args)->assertFailed();
        $this->assertNull(app(PaidInvoiceDispatches::class)->start($dispatch->id, $dispatch->dispatch_token));
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/apply_credit'));
    }

    public static function localOutcomes(): array
    {
        return [['applied', 1], ['not-applied', 2]];
    }

    #[DataProvider('localOutcomes')]
    public function test_interrupted_local_driver_requires_explicit_verification(string $outcome, int $expected): void
    {
        $this->useLocalProduct('normal', 1);
        $calls = 0;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], function () use (&$calls) {
            return ++$calls === 1 ? ['status' => 409, 'uncertain' => true] : ['status' => 200];
        });
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->travel(301)->seconds();
        $args = ['invoice' => 71, '--resume' => $dispatch->id];
        $command = 'zjmf:dispatch-paid-invoices';
        $this->artisan($command, $args)->assertFailed();
        $this->assertSame(1, $calls);
        $this->assertLocal('Pending');
        $this->artisan($command, $args + ['--local-renewal' => $outcome])->assertSuccessful();
        $this->assertSame($expected, $calls);
        $this->assertLocal('Completed');
        $this->assertDatabaseHas('paid_invoice_dispatches', ['status' => 'completed']);
    }

    private function useLocalProduct(string $driver, int $serverGroup): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => $driver, 'server_group' => $serverGroup]);
        DB::table('host')->where('id', 51)->update(['binding_api_type' => '', 'dcimid' => 0]);
    }

    private function countCalls(string $path): int
    {
        return count(array_keys($this->calls, $path, true));
    }

    private function recoverDispatch(): bool
    {
        $this->travel(61)->seconds();
        return app(PaidInvoiceDispatches::class)->publish(DB::table('paid_invoice_dispatches')->sole()->id, inline: true);
    }

    #[DataProvider('scenarios')]
    public function test_renewal_accounting_and_retry(bool $auto, string $scenario): void
    {
        $this->response = $scenario;
        $status = $this->pay($auto);
        $this->assertSame($auto ? 400 : 1001, $status);
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $state = match ($scenario) {'rejected', 'rejected_already_paid' => 'payment_rejected', 'order_timeout' => 'creating', default => 'paying'};
        $this->assertDatabaseHas('paid_upstream_renewals', ['invoice_item_id' => 1, 'host_id' => 51,
            'state' => $state, 'supplier_invoice_id' => $scenario === 'order_timeout' ? 0 : 123]);
        $this->assertSame($scenario === 'paid_after_timeout' ? $this->newDue : $this->oldDue, $this->remoteDue);
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame('pending', DB::table('paid_invoice_dispatches')->sole()->status);
        $this->assertSame($scenario === 'order_timeout' ? 0 : 1, $this->countCalls('/apply_credit'));

        $before = $this->calls;
        $this->assertSame($auto ? 400 : 406, $this->pay($auto));
        $this->assertSame($before, $this->calls, '重复客户点击不得再次访问供应商');
        $this->assertLocal('Pending');
        $tasks = $this->failedTasks();
        $this->assertCount(1, $tasks);
        $task = $tasks[0];
        $params = json_decode($task['active_type_param'], true);
        $dispatchId = DB::table('paid_invoice_dispatches')->sole()->id;
        $this->assertSame(1, $params['paid_operation_id']);
        if ($auto) {
            $this->assertSame($dispatchId, $params['arguments']['balance_renewal_dispatch_id']);
        } else {
            $this->assertSame([], $params['arguments']);
        }
        $retry = fn () => $this->repeat($task['id']) === 200;
        $this->supplierFunded = true;
        if ($scenario === 'rejected') {
            $this->assertTrue($retry());
            $this->assertSame(['/get_invoices_detail', '/apply_credit', '/get_invoices_detail', '/host/header'], array_slice($this->calls, -4));
        } elseif (in_array($scenario, ['paid_after_timeout', 'rejected_already_paid'], true)) {
            if ($scenario === 'rejected_already_paid') {
                $this->remoteSettle(); // Operator paid the existing supplier invoice independently.
            }
            $this->assertTrue($retry());
            $this->assertSame(['/get_invoices_detail', '/host/header'], array_slice($this->calls, -2));
        } else {
            $this->assertFalse($retry());
            $this->assertLocal('Pending');
            $this->assertDatabaseHas('paid_upstream_renewals', ['invoice_item_id' => 1, 'state' => $state]);
            $this->assertFalse($retry());
            $this->assertSame($task['id'], $this->failedTasks()[0]['id']);
            $this->assertDatabaseCount('run_maping', 1);
            $this->assertSame(1, $this->countCalls('/host/renew'));
            $this->assertSame($scenario === 'order_timeout' ? 0 : 1, $this->countCalls('/apply_credit'));
            $this->assertSame(0, $this->remoteDebits);
            $this->assertSame($this->oldDue, $this->remoteDue);
            $this->assertLocal('Pending');
            return;
        }
        $this->assertLocal('Completed');
        $this->assertSame($this->newDue, $this->remoteDue);
        $this->assertSame(1, $this->remoteDebits);
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'completed', 'supplier_invoice_id' => 123]);
        $this->assertCount(0, $this->failedTasks());
        $before = $this->calls;
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertDatabaseHas('run_maping', ['id' => $task['id'], 'status' => 1]);
        $this->assertDatabaseCount('run_maping', 1);
        if (!$auto) {
            $this->assertTrue($this->recoverDispatch());
        }
        $dispatch = DB::table('paid_invoice_dispatches')->sole();
        $this->assertSame($dispatchId, $dispatch->id);
        $this->assertSame('completed', $dispatch->status);
        $job = new InvoicePaidJob(['dispatch_id' => $dispatch->id, 'dispatch_token' => $dispatch->dispatch_token]);
        $job->handle(inline: true);
        $job->handle(inline: true);
        $this->assertSame($before, $this->calls);
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame($scenario === 'rejected' ? 2 : 1, $this->countCalls('/apply_credit'));
    }

    public static function oldTaskCases(): array
    {
        return [['unique'], ['predates payment'], ['multiple'], ['new binding'], ['shifted'], ['wrong host'], ['upgrade'], ['wrong arguments'], ['no invoice'], ['wrong owner']];
    }

    #[DataProvider('oldTaskCases')]
    public function test_old_tasks_only_retry_a_unique_verified_renewal_invoice(string $case): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $task = DB::table('run_maping')->sole();
        $args = match ($case) {
            'wrong host' => [52],
            'shifted' => [51, [], 1, 0],
            'upgrade' => ['upgrade_id' => 1, 'legacy' => [51, [], 1, 0]],
            'wrong arguments' => ['paid_operation_id' => 1, 'arguments' => [[], 1, 0]],
            default => [51],
        };
        DB::table('run_maping')->where('id', $task->id)->update(['active_type_param' => json_encode($args), 'user_id' => $case === 'wrong owner' ? 8 : 7]);
        if ($case === 'predates payment') {
            DB::table('run_maping')->update(['create_time' => $this->paidTime - 1]);
        } elseif ($case === 'multiple') {
            DB::table('invoice_items')->insert(['id' => 2, 'invoice_id' => 71, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51]);
            DB::table('renew_cycle')->insert(['id' => 82, 'relid' => 2, 'uid' => 7, 'new_cycle' => 'monthly', 'status' => 'Pending', 'paid' => 'Y']);
        } elseif ($case === 'new binding') {
            DB::table('host')->update(['dcimid' => 84]);
        } elseif ($case === 'no invoice') {
            DB::table('paid_upstream_renewals')->update(['state' => 'creating', 'supplier_invoice_id' => 0]);
            $this->remoteDue = $this->newDue;
        }
        $this->supplierFunded = true;
        $before = $this->calls;
        $this->assertSame($case === 'unique' ? 200 : 400, $this->repeat($task->id));
        if ($case !== 'unique') {
            $this->assertSame($before, $this->calls);
        }
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame($case === 'unique' ? 1 : 0, $this->remoteDebits);
        $this->assertLocal($case === 'unique' ? 'Completed' : 'Pending');
    }
}
