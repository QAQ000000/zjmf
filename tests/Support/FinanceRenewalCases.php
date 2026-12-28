<?php

namespace Tests\Support;

use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinanceRenewalCases
{
    private ?array $paymentReply = null;
    private ?array $detailReply = null;
    private array $alternateReply = [];

    public static function renewalModes(): array
    {
        return ['manual' => [false], 'automatic' => [true]];
    }

    #[DataProvider('renewalModes')]
    public function test_unconfirmed_1001_only_reads_the_original_invoice_until_paid(bool $auto): void
    {
        $this->paymentReply = ['status' => 1001];
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->assertSame(1, $this->countCalls('/get_invoices_detail'));
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paying', 'supplier_invoice_id' => 123]);
        $id = $this->failedTasks()[0]['id'];
        $this->supplierFunded = true;
        $this->assertFalse($this->recoverDispatch());
        $this->assertSame(400, $this->repeat($id));
        $this->assertLocal('Pending');
        $this->assertSame(1, $this->countCalls('/host/header'));
        $this->remoteSettle();
        $this->assertSame(200, $this->repeat($id));
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->remoteDebits);
    }

    public static function delayedPayments(): iterable
    {
        foreach (self::renewalModes() as $mode => [$auto]) {
            yield $mode.' bare' => [$auto, ['status' => 1001]];
            yield $mode.' explicit' => [$auto, ['status' => 1001, 'data' => ['invoiceid' => 123, 'PayStatus' => 'Paid', 'paid' => 1]]];
        }
    }

    #[DataProvider('delayedPayments')]
    public function test_paid_response_waits_for_delivery_across_dispatch_and_admin_jobs(bool $auto, array $reply): void
    {
        $this->response = 'delayed';
        $this->paymentReply = $reply;
        $this->supplierFunded = true;
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paid_pending', 'remote_due_observed' => $this->oldDue]);
        $id = $this->failedTasks()[0]['id'];
        $this->enableRetryQueue();
        $calls = count($this->calls);
        $this->assertSame(202, $this->repeat($id));
        $this->processRetry();
        $this->assertSame(['/host/header'], array_slice($this->calls, $calls));
        $this->assertLocal('Pending');
        $this->travel(61)->seconds();
        if ($auto) {
            $this->assertSame(202, $this->repeat($id));
        }
        $this->assertTrue(app(PaidInvoiceDispatches::class)->recover());
        if (!$auto) {
            $this->assertSame(202, $this->repeat($id));
        }
        $this->assertDatabaseCount('laravel_jobs', 2);
        $this->remoteDue = $this->newDue;
        $this->processRetry();
        $this->processRetry();
        $this->assertLocal('Completed');
        $this->assertDatabaseEmpty('laravel_jobs');
        $this->assertDatabaseHas('paid_invoice_dispatches', ['status' => 'completed']);
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'completed', 'remote_due_observed' => $this->newDue]);
        $this->assertSame([], $this->failedTasks());
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->remoteDebits);
    }

    #[DataProvider('renewalModes')]
    public function test_missing_remote_baseline_defers_purchase_until_retry(bool $auto): void
    {
        $this->remoteDue = 0;
        $this->supplierFunded = true;
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'pending', 'supplier_invoice_id' => 0]);
        $this->assertSame(['/host/header'], $this->calls);
        $this->remoteDue = $this->oldDue;
        $this->assertSame(200, $this->repeat($this->failedTasks()[0]['id']));
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'completed', 'remote_due_before' => $this->oldDue]);
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->remoteDebits);
        $this->assertLocal('Completed');
    }

    #[DataProvider('renewalModes')]
    public function test_legacy_paid_term_needs_verified_supplier_history_before_retry(bool $auto): void
    {
        $this->response = 'paid_after_timeout';
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $id = $this->failedTasks()[0]['id'];
        DB::table('paid_upstream_renewals')->update(['remote_due_before' => 0, 'remote_due_expected' => 0]);
        $command = 'zjmf:restore-renewal-baseline';
        $args = ['item' => 1, 'invoice' => 123, 'host' => 81, 'before' => $this->oldDue];
        $this->artisan($command, $args)->assertFailed();
        $this->assertSame(400, $this->repeat($id));
        $this->assertLocal('Pending');
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paid_pending', 'remote_due_before' => 0]);
        $this->artisan($command, ['invoice' => 124] + $args)->assertFailed();
        $this->artisan($command, ['host' => 82] + $args)->assertFailed();
        $this->artisan($command, ['before' => $this->oldDue - 3600] + $args)->assertFailed();
        $this->remoteStatus = 'Unpaid';
        $this->artisan($command, $args)->assertFailed();
        $this->remoteStatus = 'Paid';
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paid_pending', 'remote_due_before' => 0]);
        $this->artisan($command, $args)->assertSuccessful();
        $this->artisan($command, $args)->assertFailed();
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paid_pending', 'remote_due_before' => $this->oldDue,
            'remote_due_expected' => $this->newDue]);
        $this->assertSame(200, $this->repeat($id));
        $this->assertLocal('Completed');
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->remoteDebits);
    }

    public function test_legacy_rejected_bill_recovers_its_missing_baseline_before_manual_payment(): void
    {
        $this->assertSame(400, $this->pay(true));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        DB::table('paid_upstream_renewals')->update(['remote_due_before' => 0, 'remote_due_expected' => 0]);
        $id = $this->failedTasks()[0]['id'];
        $this->supplierFunded = true;
        $this->remoteDue = 0;
        $this->assertSame(400, $this->repeat($id));
        $this->assertLocal('Pending');
        $this->assertSame(1, $this->countCalls('/apply_credit'));
        $this->remoteDue = $this->oldDue;
        $this->assertSame(200, $this->repeat($id));
        $this->assertSame(2, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->remoteDebits);
        $this->assertLocal('Completed');
    }

    public static function paymentOutcomes(): array
    {
        return [
            'zero' => [['status' => 400, 'msg' => '当前余额小于等于0,不可使用余额'], true],
            'legacy rejection' => [['status' => 200, 'msg' => '余额不足'], true],
            'partial' => [['status' => 200, 'msg' => '使用余额成功', 'data' => ['invoiceid' => 123]], true],
            'unknown success' => [['status' => 200, 'msg' => '处理中'], false],
            'transport' => [['status' => 400, 'http_code' => 400, 'msg' => '余额不足'], false],
            'wrong bill' => [['status' => 400, 'msg' => '余额不足', 'data' => ['invoiceid' => 124]], false],
            'uncertain' => [['status' => 200, 'uncertain' => true, 'msg' => '余额不足'], false],
            'processing' => [['status' => 400, 'msg' => '余额不足', 'data' => ['processing' => []]], false],
        ];
    }

    #[DataProvider('paymentOutcomes')]
    public function test_only_confirmed_non_settlement_permits_a_second_payment(array $reply, bool $retryable): void
    {
        $this->paymentReply = $reply;
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->assertDatabaseHas('paid_upstream_renewals', ['state' => $retryable ? 'payment_rejected' : 'paying']);
        $this->supplierFunded = true;
        $this->assertSame($retryable ? 200 : 400, $this->repeat($this->failedTasks()[0]['id']));
        $this->assertSame($retryable ? 2 : 1, $this->countCalls('/apply_credit'));
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertLocal($retryable ? 'Completed' : 'Pending');
    }

    public function test_paid_but_unfulfilled_retry_waits_for_the_supplier_term_without_repaying(): void
    {
        $before = $this->remoteDue = $this->oldDue + 2 * 86400;
        $this->paymentReply = ['status' => 400, 'msg' => '账单支付成功，但后续业务处理失败',
            'data' => ['invoiceid' => 123, 'processing' => []]];
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $this->enableRetryQueue();
        $task = $this->failedTasks()[0];
        $this->detailReply = ['status' => 400, 'http_code' => 400, 'content' => '<html>Bad Request</html>'];
        $this->alternateReply = ['status' => 200, 'data' => ['invoices' => ['id' => '123', 'status' => 'Paid'],
            'host' => [81 => [['type' => 'renew', 'rel_id' => '81']]]]];
        $this->supplierFunded = true;
        foreach ([$before, 0, $this->newDue] as $due) {
            $this->remoteDue = $due;
            $this->assertSame(202, $this->repeat($task['id']));
            $this->processRetry();
            $this->assertLocal('Pending');
            $this->assertDatabaseHas('paid_upstream_renewals', ['state' => 'paid_pending', 'remote_due_observed' => $due]);
            $this->assertStringContainsString('已支付，续费期限待核对', $this->failedTasks()[0]['description']);
        }
        $this->alternateReply['data']['invoices']['status'] = 'Unpaid';
        $this->remoteDue = getNextTime('monthly', 0, $before);
        $this->assertSame(202, $this->repeat($task['id']));
        $this->processRetry();
        $this->assertLocal('Pending');
        $this->alternateReply['data']['invoices']['status'] = 'Paid';
        $this->assertSame(202, $this->repeat($task['id']));
        $this->processRetry();
        $this->assertLocal('Completed');
        $this->assertSame([], $this->failedTasks());
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
    }

    public static function alternateRenewals(): array
    {
        return [
            'ordinary' => [false, 'rejected', 'Unpaid', 2, true],
            'automatic' => [true, 'rejected', 'Unpaid', 2, true],
            'paid independently' => [false, 'rejected', 'Paid', 1, true],
            'paid after timeout' => [false, 'paid_after_timeout', 'Paid', 1, true],
            'timeout still unpaid' => [false, 'timeout', 'Unpaid', 1, false],
            'cancelled' => [false, 'rejected', 'Cancelled', 1, false],
            'ready already paid' => [false, 'invoice_ready', 'Paid', 1, true],
        ];
    }

    #[DataProvider('alternateRenewals')]
    public function test_admin_retry_reads_grouped_original_bill_before_payment(bool $auto, string $first, string $status, int $attempts, bool $done): void
    {
        $this->response = $first;
        $this->assertSame($auto ? 400 : 1001, $this->pay($auto));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $task = $this->failedTasks()[0];
        if ($first === 'rejected') {
            $this->assertStringContainsString('上游余额不足', $task['description']);
        }
        if ($first === 'invoice_ready') {
            DB::table('paid_upstream_renewals')->update(['state' => 'invoice_ready']);
        }
        if ($status === 'Paid' && !$this->remoteDebits) {
            $this->remoteSettle();
        }
        $this->detailReply = ['status' => 400, 'http_code' => 400, 'content' => '<html>Bad Request</html>'];
        $this->alternateReply = ['status' => 200, 'data' => ['invoices' => ['id' => '123', 'status' => $status],
            'host' => [81 => [['type' => 'renew', 'rel_id' => '81'], ['type' => 'discount', 'rel_id' => 81]]]]];
        $this->supplierFunded = true;
        $this->assertSame($done ? 200 : 400, $this->repeat($task['id']));
        $this->assertSame(['/get_invoices_detail', '/invoices/123'], array_slice($this->calls, 3, 2));
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame($attempts, $this->countCalls('/apply_credit'));
        $this->assertSame((int) $done, $this->remoteDebits);
        $this->assertLocal($done ? 'Completed' : 'Pending');
    }

    public static function invalidRenewals(): array
    {
        $line = ['type' => 'renew', 'rel_id' => 81];
        $unpaid = ['id' => 123, 'status' => 'Unpaid'];
        $unavailable = ['status' => 400, 'http_code' => 400];
        $valid = ['status' => 200, 'data' => ['invoices' => $unpaid, 'host' => [81 => [$line]]]];
        $cases = [
            'both unavailable' => [$unavailable, $unavailable, 1],
            'invalid invoice' => [$unavailable, ['status' => 200, 'data' => ['invoices' => ['id' => 124, 'status' => 'Paid'], 'host' => [81 => [$line]]]], 1],
            'business error over HTTP' => [['status' => 400, 'http_code' => 400, 'content' => '{"status":400}'], $valid, 0],
            'denied' => [['status' => 400, 'msg' => '账单不存在'], $valid, 0],
            'wrong primary host' => [['status' => 200, 'data' => ['detail' => $unpaid, 'invoice_items' => [['type' => 'renew', 'rel_id' => 82]]]], $valid, 0],
        ];
        foreach ([
            'missing' => [], 'wrong host' => [82 => [['type' => 'renew', 'rel_id' => 82]]],
            'wrong group' => [82 => [$line]], 'duplicate' => [81 => [$line, $line]],
            'mixed' => [81 => [$line, ['type' => 'host', 'rel_id' => 81]]], 'malformed' => [81 => [false]],
        ] as $name => $groups) {
            $cases[$name] = [$unavailable, ['status' => 200, 'data' => ['invoices' => $unpaid, 'host' => $groups]], 1];
        }

        return $cases;
    }

    #[DataProvider('invalidRenewals')]
    public function test_invalid_supplier_invoice_leaves_original_payment_pending(array $detail, array $alternate, int $fallbacks): void
    {
        $this->assertSame(1001, $this->pay(false));
        $this->paidTime = (int) DB::table('invoices')->find(71)->paid_time;
        $this->assertLocal('Pending');
        $task = $this->failedTasks()[0];
        $this->detailReply = $detail;
        $this->alternateReply = $alternate;
        $this->supplierFunded = true;
        $this->assertSame(400, $this->repeat($task['id']));
        $this->assertStringContainsString('查询失败或明细不匹配', $this->failedTasks()[0]['description']);
        $this->assertSame($fallbacks, $this->countCalls('/invoices/123'));
        $this->assertSame(1, $this->countCalls('/host/renew'));
        $this->assertSame(1, $this->countCalls('/apply_credit'));
        $this->assertSame(0, $this->remoteDebits);
        $this->assertLocal('Pending');
    }
}
