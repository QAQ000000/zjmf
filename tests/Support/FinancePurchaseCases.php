<?php

namespace Tests\Support;

use App\Services\Logic\Host;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

trait FinancePurchaseCases
{
    private function checkoutSteps(array $data = ['invoiceid' => 73, 'hostid' => [69]], int $status = 200): array
    {
        return [
            '/user_info' => ['status' => 200, 'user' => ['currency' => 7]],
            '/cart/clear' => ['status' => 200],
            '/cart/add_to_shop' => ['status' => 200],
            '/cart/settle' => ['status' => $status, 'data' => $data],
        ];
    }

    private static function invoice(string $status, int $id = 73, int $host = 69): array
    {
        return ['status' => 200, 'data' => [
            'detail' => ['id' => $id, 'status' => $status],
            'invoice_items' => [['type' => 'host', 'rel_id' => $host]],
        ]];
    }

    public function test_duplicate_unpaid_settlement_pays_only_the_verified_invoice(): void
    {
        $this->mockUpstream($this->checkoutSteps([
            'hostid' => ['69'], 'orderid' => 70, 'invoiceid' => '73', 'paid' => '0', 'host_status' => 'Pending',
        ], 1001) + [
            '/get_invoices_detail' => self::invoice('Unpaid'),
            '/apply_credit' => function (array $request): array {
                $this->assertSame(1, $request['enough']);
                $this->assertSame(1, $request['use_credit']);
                $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'binding_zjmf_api_id' => 5]);

                return ['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73, 'paid' => 1]];
            },
        ]);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
    }

    #[DataProvider('duplicateOrders')]
    public function test_duplicate_order_identity_and_payment_state(array $fields, int $expected, int $remote, string $state = 'Pending'): void
    {
        $this->mockUpstream($this->checkoutSteps($fields + [
            'hostid' => [69], 'orderid' => 70, 'invoiceid' => 73, 'paid' => 1, 'host_status' => 'Pending',
        ], 1001));
        $this->assertSame($expected, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => $remote, 'domainstatus' => $state]);
    }

    public static function duplicateOrders(): array
    {
        return [
            'paid pending' => [[], 200, 69],
            'paid active' => [['host_status' => 'Active'], 200, 69, 'Active'],
            'no invoice free' => [['paid' => 0, 'invoiceid' => 0, 'amount' => '0.00'], 200, 69],
            'missing charge' => [['paid' => 0, 'invoiceid' => 0, 'amount' => '10'], 406, 0],
            'contradictory state' => [['paid' => 0, 'host_status' => 'Active'], 406, 0],
            'invalid flag' => [['paid' => 'false'], 406, 0],
            'invalid order' => [['orderid' => 0], 406, 0],
            'multiple hosts' => [['hostid' => [69, 70]], 406, 0],
        ];
    }

    public function test_paid_cart_clear_keeps_pending_without_new_purchase(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 400, 'code' => 'Paid', 'paid' => '1', 'domainstatus' => 'Pending', 'hostid' => 69, 'orderid' => 70, 'invoiceid' => 73],
        ]);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending', 'binding_zjmf_api_id' => 5]);
    }

    public function test_finance_clear_without_saved_host_checks_invoice_item_before_binding(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 200, 'hostid' => 69, 'invoiceid' => 73, 'amount' => '5.00'],
            '/get_invoices_detail' => self::invoice('Unpaid', 73, 70),
        ]);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 0]);
    }

    public function test_bound_host_cannot_buy_again_when_clear_loses_the_order(): void
    {
        DB::table('host')->where('id', 42)->update(['dcimid' => 69]);
        $this->mockUpstream(['/user_info' => ['status' => 200, 'user' => ['currency' => 7]], '/cart/clear' => ['status' => 200]]);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
    }

    #[DataProvider('invoiceProblems')]
    public function test_bound_host_recovery_verifies_original_invoice_before_payment(array $invoice, int $expected): void
    {
        DB::table('host')->where('id', 42)->update(['dcimid' => 69]);
        $this->mockUpstream([
            '/user_info' => ['status' => 200], '/cart/clear' => ['status' => 200, 'invoiceid' => 73, 'hostid' => 69],
            '/get_invoices_detail' => $invoice,
        ]);
        $this->assertSame($expected, (new Host)->createFinal(42)['status']);
    }

    #[DataProvider('alternatePurchaseItems')]
    public function test_recovered_purchase_requires_the_original_host_on_alternate_invoice(int $remote, int $expected): void
    {
        DB::table('host')->where('id', 42)->update(['dcimid' => 69]);
        $steps = [
            '/user_info' => ['status' => 200], '/cart/clear' => ['status' => 200, 'invoiceid' => 73, 'hostid' => 69],
            '/get_invoices_detail' => ['status' => 400, 'http_code' => 400],
            'invoices/73' => ['status' => 200, 'data' => ['invoices' => ['id' => 73, 'status' => 'Unpaid'],
                'host' => [$remote => [['type' => 'host', 'rel_id' => $remote]]]]],
        ];
        if ($expected === 200) {
            $steps['/apply_credit'] = ['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73, 'paid' => 1]];
        }
        $this->mockUpstream($steps);
        $this->assertSame($expected, (new Host)->createFinal(42)['status']);
    }

    public static function alternatePurchaseItems(): array
    {
        return [[69, 200], [70, 406]];
    }

    public static function invoiceProblems(): array
    {
        return [
            'paid' => [self::invoice('Paid'), 200],
            'other host' => [self::invoice('Unpaid', 73, 70), 406],
            'other invoice' => [self::invoice('Unpaid', 72), 406],
            'missing items' => [['status' => 200, 'data' => ['detail' => ['id' => 73, 'status' => 'Unpaid']]], 406],
            'cancelled' => [self::invoice('Cancelled'), 406],
        ];
    }

    #[DataProvider('paymentProblems')]
    public function test_unexpected_payment_result_only_reads_the_original_invoice(mixed $reply, array $invoice, int $expected): void
    {
        $this->mockUpstream($this->checkoutSteps() + ['/apply_credit' => $reply, '/get_invoices_detail' => $invoice]);
        $result = (new Host)->createFinal(42);
        $this->assertSame($expected, $result['status']);
        $this->assertDatabaseHas('finance_host_purchases', ['host_id' => 42, 'supplier_invoice_id' => 73,
            'state' => $expected === 406 ? 'paying' : 'paid']);
        if ($expected === 406) {
            $this->assertStringContainsString('#73', $result['msg']);
        }
        $this->assertDatabaseHas('host', ['id' => 42, 'dcimid' => 69, 'domainstatus' => 'Pending']);
    }

    public static function paymentProblems(): array
    {
        return [
            'committed' => [['status' => 400, 'msg' => '账单支付成功，但后续业务处理失败', 'data' => ['invoiceid' => 73]], self::invoice('Paid'), 200],
            'paid' => [['status' => '406', 'data' => ['PayStatus' => 'Paid']], self::invoice('Paid'), 200],
            'timeout after debit' => [['status' => 400, 'msg' => 'CURL ERROR: timeout'], self::invoice('Paid'), 200],
            'unresolved timeout' => [['status' => 400, 'msg' => 'CURL ERROR: timeout'], self::invoice('Unpaid'), 406],
            'http error' => [['status' => 400, 'msg' => '余额不足', 'http_code' => 500], ['status' => 400], 406],
            'lost response' => [null, ['status' => 400], 406],
            'host only unpaid' => [['status' => 1001, 'data' => ['hostid' => [69]]], self::invoice('Unpaid'), 406],
            'host only paid' => [['status' => 1001, 'data' => ['hostid' => [69]]], self::invoice('Paid'), 200],
            'host only unavailable' => [['status' => 1001, 'data' => ['hostid' => [69]]], ['status' => 400], 406],
            'invoice without status' => [['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73]], self::invoice('Unpaid'), 406],
            'status without invoice' => [['status' => 1001, 'data' => ['hostid' => [69], 'paid' => 1]], self::invoice('Unpaid'), 406],
            'conflicting flags' => [['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73, 'paid' => 0, 'PayStatus' => 'Paid']], self::invoice('Unpaid'), 406],
            'null status' => [['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73, 'paid' => 1, 'PayStatus' => null]], self::invoice('Unpaid'), 406],
            'success wrong host' => [['status' => 1001, 'data' => ['hostid' => [70]]], self::invoice('Paid', 73, 70), 406],
            'changed invoice' => [['status' => 200, 'msg' => '账单已支付'], self::invoice('Paid', 74), 406],
        ];
    }

    #[DataProvider('creditLimitProblems')]
    public function test_credit_limit_reconciles_before_releasing_a_partial_balance(array $reply, array $invoice, bool $release, int $expected): void
    {
        $steps = $this->checkoutSteps() + [
            '/apply_credit' => ['status' => 200, 'msg' => '使用余额成功', 'data' => ['invoiceid' => 73]],
            '/get_invoices_detail' => self::invoice('Unpaid'),
            '/apply_credit_limit' => $reply,
            '/get_invoices_detail#after' => $invoice,
        ];
        if ($release) {
            $steps['/apply_credit#release'] = function (array $data): array {
                $this->assertSame(0, $data['use_credit']);

                return ['status' => 400, 'msg' => 'CURL ERROR: timeout'];
            };
        }
        $this->mockUpstream($steps);
        $this->assertSame($expected, (new Host)->createFinal(42)['status']);
    }

    public static function creditLimitProblems(): array
    {
        $rejected = ['status' => 400, 'data' => ['invoiceid' => 73], 'msg' => '支付失败:剩余信用额不足'];

        return [
            'host only unpaid' => [['status' => 1001, 'data' => ['hostid' => [69]]], self::invoice('Unpaid'), false, 406],
            'host only paid' => [['status' => 1001, 'data' => ['hostid' => [69]]], self::invoice('Paid'), false, 200],
            'paid after error' => [['status' => 400, 'msg' => '账单支付成功，但后续业务处理失败'], self::invoice('Paid'), false, 200],
            'unknown' => [['status' => 400, 'msg' => 'CURL ERROR: timeout'], self::invoice('Unpaid'), false, 406],
            'lookup failed' => [$rejected, ['status' => 400], false, 406],
            'release once' => [$rejected, self::invoice('Unpaid'), true, 406],
        ];
    }

    public function test_supplier_changed_after_partial_payment_stops_credit_limit(): void
    {
        $this->mockUpstream($this->checkoutSteps() + [
            '/apply_credit' => ['status' => 200, 'msg' => '使用余额成功', 'data' => ['invoiceid' => 73]],
            '/get_invoices_detail' => function (): array {
                DB::table('host')->where('id', 42)->update(['binding_zjmf_api_id' => 6]);

                return self::invoice('Unpaid');
            },
        ]);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('host', ['id' => 42, 'binding_zjmf_api_id' => 6]);
    }

    public function test_cart_lock_spans_clear_to_settlement_and_is_released_before_payment(): void
    {
        $key = 'zjmf:purchase-cart:'.hash('sha256', 'https://supplier.example.invalid|fixture');
        $steps = $this->checkoutSteps();
        foreach (['/cart/clear', '/cart/add_to_shop', '/cart/settle'] as $path) {
            $steps[$path] = function () use ($key, $steps, $path): array {
                $this->assertFalse(Cache::lock($key, 60)->get());

                return $steps[$path];
            };
        }
        $steps['/apply_credit'] = function () use ($key): array {
            $lock = Cache::lock($key, 60);
            $this->assertTrue($lock->get());
            $lock->release();

            return ['status' => 1001, 'data' => ['hostid' => [69], 'invoiceid' => 73, 'paid' => 1]];
        };
        $this->mockUpstream($steps);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
    }

    public function test_incomplete_upgrade_stops_before_supplier_checkout(): void
    {
        \Illuminate\Support\Facades\Schema::drop('finance_host_purchases');
        $this->mockUpstream([]);
        $this->assertStringContainsString('升级数据库', (new Host)->createFinal(42)['msg']);
    }

    public function test_incomplete_payment_receipt_stays_read_only_until_the_original_bill_is_paid(): void
    {
        $this->mockUpstream($this->checkoutSteps() + [
            '/apply_credit' => ['status' => '1001', 'msg' => '支付完成', 'data' => ['hostid' => [69]]],
            '/get_invoices_detail' => self::invoice('Unpaid'),
            '/get_invoices_detail#retry' => self::invoice('Unpaid'),
            '/get_invoices_detail#paid' => self::invoice('Paid'),
        ]);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
        $this->assertSame(406, (new Host)->retryCreation(42, '', 7)['status']);
        $this->assertDatabaseHas('finance_host_purchases', ['host_id' => 42, 'state' => 'paying']);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('finance_host_purchases', ['host_id' => 42, 'state' => 'paid']);
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Pending']);
        $this->assertSame(1, array_count_values($this->events)['/apply_credit']);
    }

    public function test_interrupted_debit_is_read_only_even_on_admin_retry(): void
    {
        $this->mockUpstream($this->checkoutSteps() + [
            '/apply_credit' => function (): never {
                $this->assertDatabaseHas('finance_host_purchases', ['host_id' => 42, 'supplier_host_id' => 69,
                    'supplier_invoice_id' => 73, 'state' => 'paying']);
                throw new \RuntimeException('interrupted');
            },
            '/get_invoices_detail' => self::invoice('Unpaid'),
            '/get_invoices_detail#later' => self::invoice('Paid'),
        ]);
        try {
            (new Host)->createFinal(42);
            $this->fail('Expected an interrupted request');
        } catch (\RuntimeException $error) {
            $this->assertSame('interrupted', $error->getMessage());
        }
        $this->assertSame(406, (new Host)->retryCreation(42, '', 7)['status']);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
        $this->assertSame(200, (new Host)->createFinal(42)['status']);
        $this->assertDatabaseHas('finance_host_purchases', ['host_id' => 42, 'state' => 'paid']);
        $this->assertSame(1, array_count_values($this->events)['/apply_credit']);
    }

    public function test_rejected_purchase_only_allows_manual_repayment_of_the_verified_original_bill(): void
    {
        $this->mockUpstream([
            '/user_info' => ['status' => 200],
            '/cart/clear' => ['status' => 200, 'hostid' => 69, 'invoiceid' => 73],
            '/apply_credit' => ['status' => 400, 'msg' => '余额不足'],
            '/get_invoices_detail' => self::invoice('Unpaid', 73, 70),
            '/get_invoices_detail#second' => self::invoice('Unpaid'),
            '/apply_credit#second' => ['status' => 400, 'msg' => 'CURL ERROR: timeout'],
            '/get_invoices_detail#timeout' => self::invoice('Unpaid'),
            '/get_invoices_detail#third' => self::invoice('Unpaid'),
        ]);
        $this->assertStringContainsString('补款', (new Host)->createFinal(42)['msg']);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
        $this->assertCount(3, $this->events);
        $this->assertSame(406, (new Host)->retryCreation(42, '', 7)['status']);
        $this->assertCount(4, $this->events);
        $this->assertStringContainsString('超时', (new Host)->retryCreation(42, '', 7)['msg']);
        $this->assertSame(406, (new Host)->retryCreation(42, '', 7)['status']);
        $this->assertSame(2, array_count_values($this->events)['/apply_credit']);
        $this->assertDatabaseHas('finance_host_purchases', ['state' => 'paying']);
    }

    public function test_cron_reconciles_late_payment_then_waits_for_activation_without_rebuying(): void
    {
        $this->createProductEditTables(['run_maping', 'server_groups']);
        $this->mock(\App\Services\Logic\ClientNotifications::class)->shouldReceive('smsRecipient')->once()->andReturn(false);
        $this->mockUpstream($this->checkoutSteps() + [
            '/apply_credit' => ['status' => 400, 'msg' => 'CURL ERROR: Operation timed out'],
            '/get_invoices_detail' => ['status' => 400, 'msg' => 'unavailable'],
            '/get_invoices_detail#cronUnpaid' => self::invoice('Unpaid'),
            '/get_invoices_detail#cronWrong' => self::invoice('Paid', 73, 70),
            '/get_invoices_detail#cron' => ['status' => 400, 'http_code' => 400],
            'invoices/73' => ['status' => 200, 'data' => ['invoices' => ['id' => 73, 'status' => 'Paid'],
                'host' => [69 => [['type' => 'host', 'rel_id' => 69], ['type' => 'discount', 'rel_id' => 69]]]]],
            '/host/header#cron' => ['status' => 200, 'data' => ['host_data' => ['id' => 69, 'domainstatus' => 'Pending']]],
            '/host/header#cron2' => ['status' => 200, 'data' => ['host_data' => ['id' => 69, 'domainstatus' => 'Active']]],
        ]);
        $this->assertFalse((new \app\queue\job\AutoCreate)->handle(['hid' => 42, 'ip' => '']));
        $task = DB::table('run_maping')->sole();
        $this->assertStringContainsString('付款请求超时，查账失败', $task->description);
        $cron = new \app\admin\command\Cron;
        $cron->hostInfo();
        $this->assertCount(6, $this->events);
        foreach ([7, 8] as $calls) {
            DB::table('finance_host_purchases')->update(['next_check' => 0]);
            $cron->hostInfo();
            $cron->hostInfo();
            $this->assertCount($calls, $this->events);
            $this->assertDatabaseHas('finance_host_purchases', ['state' => 'paying']);
            $this->assertDatabaseHas('host', ['domainstatus' => 'Pending']);
        }
        DB::table('finance_host_purchases')->update(['next_check' => 0]);
        $cron->hostInfo();
        $this->assertDatabaseHas('finance_host_purchases', ['state' => 'paid']);
        $this->assertStringContainsString('已付款，等待开通', DB::table('run_maping')->sole()->description);
        $this->assertDatabaseHas('host', ['domainstatus' => 'Pending']);
        $cron->hostInfo();
        $cron->hostInfo();
        $this->assertDatabaseHas('host', ['id' => 42, 'domainstatus' => 'Active']);
        $this->assertSame(1, (int) DB::table('run_maping')->sole()->status);
        $this->assertSame(1, array_count_values($this->events)['/apply_credit']);
    }

    public function test_cron_cannot_apply_a_late_invoice_to_a_rebound_instance(): void
    {
        $this->mockUpstream($this->checkoutSteps() + [
            '/apply_credit' => ['status' => 400, 'msg' => 'CURL ERROR: timeout'],
            '/get_invoices_detail' => self::invoice('Unpaid'),
            '/get_invoices_detail#cron' => function (): array {
                DB::table('host')->where('id', 42)->update(['binding_zjmf_api_id' => 6]);

                return self::invoice('Paid');
            },
        ]);
        $this->assertSame(406, (new Host)->createFinal(42)['status']);
        DB::table('finance_host_purchases')->update(['next_check' => 0]);
        (new \app\admin\command\Cron)->hostInfo();
        $this->assertSame(406, (new Host)->retryCreation(42, '', 7)['status']);
        $this->assertDatabaseHas('finance_host_purchases', ['state' => 'paying', 'supplier_id' => 5]);
        $this->assertDatabaseHas('host', ['domainstatus' => 'Pending', 'binding_zjmf_api_id' => 6]);
    }
}
