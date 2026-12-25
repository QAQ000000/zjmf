<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinanceRenewalCases
{
    private ?array $paymentReply = null;
    private ?array $detailReply = null;
    private array $alternateReply = [];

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
        $this->assertSame(202, $this->repeat($task['id']));
        $this->processRetry();
        $this->assertLocal('Pending');
        $this->alternateReply['data']['invoices']['status'] = 'Paid';
        $this->remoteDue = getNextTime('monthly', 0, $before);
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
