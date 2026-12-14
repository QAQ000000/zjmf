<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AdminManualInvoiceMysqlConcurrencyTest extends TestCase
{
    private ?PDO $mysql = null;
    private ?string $database = null;
    private array $connection = [];
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ZJMF_TEST_MYSQL') === '1') {
            $this->assertIsolatedTestDatabase();
            $this->connection = config('database.connections.mysql');
            $this->connection['prefix'] = 'shd_';
            $this->mysql = DB::connection()->getPdo();
        } else {
            $socket = getenv('ZJMF_BILLING_TEST_MYSQL_SOCKET');
            if (!$socket) {
                $this->markTestSkipped('Set ZJMF_BILLING_TEST_MYSQL_SOCKET to run isolated billing concurrency tests.');
            }
            $socket = realpath($socket);
            $this->assertIsString($socket);
            $this->assertStringNotContainsString(';', $socket);
            $this->assertSame('socket', filetype($socket));

            $user = getenv('ZJMF_BILLING_TEST_MYSQL_USER') ?: 'root';
            $password = getenv('ZJMF_BILLING_TEST_MYSQL_PASSWORD') ?: '';
            $this->mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
            $this->database = 'zjmf_admin_payment_test_'.bin2hex(random_bytes(8));
            $this->mysql->exec('CREATE DATABASE `'.$this->database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $this->connection = [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $this->database,
                'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => false,
            ];
        }
        config(['database.default' => 'admin_payment_test', 'database.connections.admin_payment_test' => $this->connection]);
        $this->createBillingSchema();
        (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();

        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'g2a_admin_invoice_fixture'],
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
        ]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('clients')->insert(['id' => 7, 'credit' => '20.00', 'currency' => 1, 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('invoices')->insert([
            'id' => 71, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '10.00', 'total' => '7.00', 'payment' => 'fixture',
        ]);
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->workers as $worker) {
                $worker->stop(0.2);
            }
            if ($this->mysql && $this->database) {
                DB::purge('admin_payment_test');
                $this->mysql->exec('DROP DATABASE `'.$this->database.'`');
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function parallelPayments(): iterable
    {
        yield 'concurrent mark-paid' => ['mark', null, [200, 200], 'Paid', '7.00', true];
        yield 'concurrent full manual payment' => ['post', '7.00', [200, 400], 'Paid', '7.00', true];
        yield 'concurrent installments with same reference' => ['post', '2.50', [200, 400], 'Unpaid', '2.50', false];
    }

    #[DataProvider('parallelPayments')]
    public function test_concurrent_admin_writes_book_at_most_one_receipt(
        string $operation, ?string $amount, array $expectedStatus, string $invoiceStatus, string $posted, bool $queued
    ): void {
        $payload = $operation === 'mark' ? ['ids' => [71]] : [
            'id' => 71, 'amount' => $amount, 'fees' => '0', 'pay_time' => 1700000000, 'gateway' => 'fixture', 'trans_id' => 'fixture-admin-receipt',
        ];

        $workers = DB::transaction(function () use ($operation, $payload): array {
            DB::table('invoices')->where('id', 71)->lockForUpdate()->first();
            $workers = [$this->startWorker($operation, $payload), $this->startWorker($operation, $payload)];
            foreach ($workers as $worker) {
                $this->assertWaitingForLock($worker);
            }
            return $workers;
        });

        $status = array_map($this->finishWorker(...), $workers);
        sort($status);
        $this->assertSame($expectedStatus, $status);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'amount_in' => $posted]);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => $invoiceStatus, 'payment_status' => $invoiceStatus, 'credit' => '3.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '17.00']);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('credit', ['invoice_id' => 71, 'operation_type' => 'invoice_apply', 'amount' => '3.00']);
        $this->assertDatabaseCount('paid_invoice_dispatches', (int) $queued);
    }

    #[DataProvider('closeOperations')]
    public function test_close_observes_a_committed_payment_before_modifying_the_invoice(string $operation): void
    {
        $worker = DB::transaction(function () use ($operation): Process {
            DB::table('invoices')->where('id', 71)->update(['status' => 'Paid', 'payment_status' => 'Paid']);
            $worker = $this->startWorker($operation, ['ids' => [71]]);
            $this->assertWaitingForLock($worker);
            return $worker;
        });

        $this->assertSame(400, $this->finishWorker($worker));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseCount('activity_log', 0);
    }

    public static function closeOperations(): iterable
    {
        yield 'cancel' => ['cancel'];
        yield 'delete' => ['delete'];
    }

    public function test_combination_and_gateway_source_payment_cannot_both_commit(): void
    {
        DB::table('invoices')->insert([
            'id' => 72, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '5.00', 'total' => '5.00', 'payment' => 'fixture',
        ]);
        $gateway = [
            'invoice_id' => 71, 'amount_in' => '7.00', 'currency' => 'CNY', 'payment' => 'fixture',
            'trans_id' => 'gateway-combine-race', 'paid_time' => '2026-11-29 10:00:00',
        ];
        [$combineWorker, $gatewayWorker] = DB::transaction(function () use ($gateway): array {
            DB::table('invoices')->where('id', 71)->lockForUpdate()->first();
            $combineWorker = $this->startWorker('combine', ['ids' => [71, 72]]);
            $gatewayWorker = $this->startWorker('gateway', $gateway);
            $this->assertWaitingForLock($combineWorker);
            $this->assertWaitingForLock($gatewayWorker);
            return [$combineWorker, $gatewayWorker];
        });

        $combineResult = $this->finishWorker($combineWorker);
        $gatewayResult = $this->finishWorker($gatewayWorker);
        $statuses = [$combineResult, $gatewayResult];
        sort($statuses);
        $this->assertSame([200, 400], $statuses);
        if ($combineResult === 200) {
            $parent = DB::table('invoices')->where('type', 'combine')->sole();
            $this->assertSame('15.00', $parent->total);
            $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'combined_into' => $parent->id]);
            $this->assertDatabaseHas('invoices', ['id' => 72, 'status' => 'Unpaid', 'combined_into' => $parent->id]);
            $this->assertDatabaseCount('accounts', 0);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.00']);
        } else {
            $this->assertDatabaseMissing('invoices', ['type' => 'combine']);
            $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'combined_into' => 0]);
            $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'amount_in' => '7.00']);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '17.00']);
        }
    }

    public static function gatewayReceiptOwners(): iterable
    {
        yield 'same customer' => [7];
        yield 'different customers' => [8];
    }

    #[DataProvider('gatewayReceiptOwners')]
    public function test_gateway_reference_can_be_booked_to_only_one_invoice(int $secondOwner): void
    {
        if ($secondOwner !== 7) {
            DB::table('clients')->insert(['id' => $secondOwner, 'credit' => '20.00', 'currency' => 1, 'status' => 1]);
        }
        DB::table('invoices')->insert([
            'id' => 72, 'uid' => $secondOwner, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '10.00', 'total' => '7.00', 'payment' => 'fixture',
        ]);
        $receipt = [
            'amount_in' => '7.00', 'currency' => 'CNY', 'payment' => 'fixture',
            'trans_id' => 'fixture-shared-receipt', 'paid_time' => '2026-11-29 10:00:00',
        ];

        $workers = DB::transaction(function () use ($receipt, $secondOwner): array {
            DB::table('clients')->whereIn('id', [7, $secondOwner])->orderBy('id')->lockForUpdate()->get();
            $workers = [
                $this->startWorker('gateway', ['invoice_id' => 71] + $receipt),
                $this->startWorker('gateway', ['invoice_id' => 72] + $receipt),
            ];
            foreach ($workers as $worker) {
                $this->assertWaitingForLock($worker, 'clients');
            }
            return $workers;
        });

        $statuses = array_map($this->finishWorker(...), $workers);
        sort($statuses);
        $this->assertSame([200, 400], $statuses);
        $this->assertDatabaseCount('accounts', 1);
        $booked = DB::table('accounts')->sole();
        $this->assertSame($receipt['trans_id'], $booked->trans_id);
        $this->assertDatabaseHas('invoices', ['id' => $booked->invoice_id, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertSame(1, DB::table('invoices')->where('status', 'Unpaid')->count());
        $this->assertDatabaseHas('clients', ['id' => $booked->uid, 'credit' => '17.00']);
        if ($secondOwner !== 7) {
            $losingOwner = (int) $booked->uid === 7 ? $secondOwner : 7;
            $this->assertDatabaseHas('clients', ['id' => $losingOwner, 'credit' => '20.00']);
        }
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
    }

    public static function rechargeOccurrences(): iterable
    {
        yield 'first recharge posting' => [1];
        yield 'second identical recharge item' => [2];
    }

    #[DataProvider('rechargeOccurrences')]
    public function test_concurrent_recharge_fulfillment_posts_each_real_occurrence_once(int $occurrence): void
    {
        DB::table('invoices')->where('id', 71)->update(['type' => 'recharge', 'status' => 'Paid', 'payment_status' => 'Paid']);
        if ($occurrence === 2) {
            DB::table('clients')->where('id', 7)->update(['credit' => '25.25']);
            DB::table('credit')->insert(['uid' => 7, 'relid' => 71, 'amount' => '5.25', 'balance' => '25.25',
                'description' => 'Renamed first recharge', 'operation_type' => 'recharge', 'invoice_id' => 71]);
        }
        $workers = DB::transaction(function () use ($occurrence): array {
            DB::table('clients')->where('id', 7)->lockForUpdate()->first();
            $payload = ['id' => 71, 'occurrence' => $occurrence];
            $workers = [$this->startWorker('recharge', $payload), $this->startWorker('recharge', $payload)];
            foreach ($workers as $worker) {
                $this->assertWaitingForLock($worker, 'clients');
            }

            return $workers;
        });
        $this->assertSame([200, 200], array_map($this->finishWorker(...), $workers));
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => bcadd('20.00', bcmul('5.25', (string) $occurrence, 2), 2)]);
        $this->assertDatabaseCount('credit', $occurrence);
        $this->assertSame($occurrence, DB::table('credit')->where('invoice_id', 71)->where('operation_type', 'recharge')->count());
    }

    public static function creditLimitPairs(): iterable
    {
        yield 'admin and home' => ['credit-admin', 'credit-home'];
        yield 'home and openapi' => ['credit-home', 'credit-openapi'];
    }

    #[DataProvider('creditLimitPairs')]
    public function test_credit_payments_share_the_customer_lock_and_cannot_exceed_the_limit(string $first, string $second): void
    {
        DB::table('clients')->where('id', 7)->update(['is_open_credit_limit' => 1, 'credit_limit' => '12.50']);
        DB::table('configuration')->insert([
            ['setting' => 'credit_limit', 'value' => '1'],
            ['setting' => 'shd_credit_limit', 'value' => '1'],
        ]);
        DB::table('invoices')->where('id', 71)->update(['subtotal' => '6.26', 'total' => '6.26']);
        DB::table('invoices')->insert([
            'id' => 72, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => '6.25', 'total' => '6.25', 'payment' => 'fixture',
        ]);

        $workers = DB::transaction(function () use ($first, $second): array {
            DB::table('clients')->where('id', 7)->lockForUpdate()->first();
            $workers = [
                $this->startWorker($first, ['id' => 71, 'invoiceid' => 71]),
                $this->startWorker($second, ['id' => 72, 'invoiceid' => 72]),
            ];
            foreach ($workers as $worker) {
                $this->assertWaitingForLock($worker, 'clients');
            }
            return $workers;
        });

        $statuses = [];
        foreach ($workers as $index => $worker) {
            $result = $this->workerResult($worker);
            $operation = [$first, $second][$index];
            $statuses[] = $result['status'];
            if ($result['status'] === 400) {
                $this->assertSame($operation === 'credit-openapi'
                    ? 'The current credit balance is insufficient, and the credit cannot be used to pay'
                    : '当前信用额余额不足,不可使用信用额支付', $result['msg']);
            } else {
                $this->assertSame($operation === 'credit-admin' ? 200 : 1001, $result['status']);
            }
        }
        $this->assertCount(1, array_filter($statuses, static fn (int $status): bool => $status === 400));
        $paid = DB::table('invoices')->where('status', 'Paid')->where('use_credit_limit', 1)->sole();
        $this->assertLessThanOrEqual(0, bccomp($paid->total, '12.50', 2));
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => $paid->id, 'paid_time' => $paid->paid_time]);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
    }

    public static function refundOperations(): iterable
    {
        yield 'cash refund' => ['refund', 'only'];
        yield 'cash refunded to wallet' => ['refund', 'addascredit'];
        yield 'return applied wallet funds' => ['return-credit', null];
    }

    #[DataProvider('refundOperations')]
    public function test_running_fulfillment_rejects_refund_until_it_finishes(string $operation, ?string $type): void
    {
        $payload = $this->prepareRefundRace($operation, $type);
        $fulfillment = $this->pauseWorker('fulfill', [], 'update `shd_invoices`');

        $this->assertSame(409, $this->finishWorker($this->startWorker($operation, $payload)));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'invoice_num' => '']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.00']);
        $this->assertDatabaseCount('credit', 0);
        $this->assertDatabaseCount('accounts', (int) ($operation === 'refund'));

        $this->resumeWorker($fulfillment);
        $this->assertNotSame('', DB::table('invoices')->where('id', 71)->value('invoice_num'));
        $this->assertSame(200, $this->finishWorker($this->startWorker($operation, $payload)));
        $this->assertRefundBookedOnce($operation, $type, $payload);
    }

    #[DataProvider('refundOperations')]
    public function test_full_refund_finishes_before_fulfillment_can_apply_effects(string $operation, ?string $type): void
    {
        $payload = $this->prepareRefundRace($operation, $type);
        $write = $operation === 'refund' ? 'insert into `shd_accounts`' : 'update `shd_invoices`';
        $refund = $this->pauseWorker($operation, $payload, $write);

        $this->assertSame(409, $this->finishWorker($this->startWorker('fulfill', [])));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'invoice_num' => '']);

        $this->resumeWorker($refund);
        $this->assertSame(200, $this->finishWorker($this->startWorker('fulfill', [])));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded', 'invoice_num' => '']);
        $this->assertRefundBookedOnce($operation, $type, $payload);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_worker_defers_during_a_refund_and_recovers_according_to_the_final_invoice_status(bool $full): void
    {
        foreach (['000001_create_failed_jobs_table', '000002_create_laravel_jobs_table'] as $migration) {
            (require database_path("migrations/2026_11_28_{$migration}.php"))->up();
        }
        (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => DB::getDefaultConnection(),
            'queue.failed.database' => DB::getDefaultConnection(),
        ]);

        $payload = array_replace($this->prepareRefundRace('refund', 'only'), ['amount' => $full ? '7.00' : '2.00']);
        $dispatches = app(\App\Services\Logic\PaidInvoiceDispatches::class);
        $dispatchId = $dispatches->record(71, false, false);
        $this->assertTrue($dispatches->publish($dispatchId));
        $this->assertDatabaseHas('paid_invoice_dispatches', ['id' => $dispatchId, 'status' => 'queued']);

        $work = fn () => $this->artisan('queue:work', [
            'connection' => 'database', '--queue' => 'billing', '--once' => true, '--force' => true,
        ])->assertSuccessful();
        $refund = $this->pauseWorker('refund', $payload, 'insert into `shd_accounts`');
        $work();
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['id' => $dispatchId, 'status' => 'pending', 'dispatch_token' => '']);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'invoice_num' => '']);
        $this->resumeWorker($refund);
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => $full ? 'Refunded' : 'Paid']);
        $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'refund' => 25, 'amount_out' => $payload['amount']]);

        $this->travel(16)->seconds();
        $this->artisan('zjmf:dispatch-paid-invoices', ['invoice' => 71])->assertSuccessful();
        $this->assertDatabaseCount('laravel_jobs', 1);
        $work();
        $this->assertDatabaseCount('laravel_jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['id' => $dispatchId, 'status' => $full ? 'skipped' : 'completed']);
        $this->assertSame($full, DB::table('invoices')->where('id', 71)->value('invoice_num') === '');
    }

    public function test_concurrent_replays_apply_partial_wallet_payment_once(): void
    {
        $payload = ['id' => 71, 'amount' => '2.00', 'request_id' => 'wallet-apply'];
        $workers = DB::transaction(function () use ($payload): array {
            DB::table('invoices')->where('id', 71)->lockForUpdate()->first();
            $workers = [$this->startWorker('apply-wallet', $payload), $this->startWorker('apply-wallet', $payload)];
            foreach ($workers as $worker) {
                $this->assertWaitingForLock($worker);
            }
            return $workers;
        });

        $this->assertSame([200, 200], array_map($this->finishWorker(...), $workers));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => '2.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '18.00']);
        $this->assertDatabaseHas('credit', ['relid' => 71, 'wallet_request_id' => 'wallet-apply', 'amount' => '2.00']);
        $this->assertDatabaseCount('credit', 1);
        $this->assertSame(400, $this->finishWorker($this->startWorker('return-credit', $payload)));
        $second = array_replace($payload, ['request_id' => 'wallet-apply-next']);
        $this->assertSame(200, $this->finishWorker($this->startWorker('apply-wallet', $second)));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Unpaid', 'credit' => '4.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '16.00']);
        $this->assertDatabaseCount('credit', 2);
    }

    public function test_partial_wallet_refund_replay_and_distinct_requests(): void
    {
        $payload = array_replace($this->prepareRefundRace('return-credit', null), ['amount' => '2.00']);
        $refund = $this->pauseWorker('return-credit', $payload, 'update `shd_invoices`');
        $this->assertSame(409, $this->finishWorker($this->startWorker('return-credit', $payload)));
        $this->resumeWorker($refund);
        $this->assertSame(200, $this->finishWorker($this->startWorker('return-credit', $payload)));
        $this->assertSame(400, $this->finishWorker($this->startWorker('return-credit', array_replace($payload, ['amount' => '1.00']))));
        $this->assertSame(200, $this->finishWorker($this->startWorker('return-credit', array_replace($payload, ['request_id' => 'wallet-second']))));

        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Paid', 'credit' => '3.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '24.00']);
        $this->assertDatabaseCount('credit', 2);
        $this->assertDatabaseCount('accounts', 0);
    }

    private function prepareRefundRace(string $operation, ?string $type): array
    {
        $wallet = $operation === 'return-credit';
        DB::table('invoices')->where('id', 71)->update([
            'status' => 'Paid', 'payment_status' => 'Paid', 'subtotal' => '7.00',
            'credit' => $wallet ? '7.00' : '0.00', 'total' => $wallet ? '0.00' : '7.00',
        ]);
        if ($wallet) {
            return ['id' => 71, 'amount' => '7.00', 'request_id' => 'wallet-refund-race'];
        }
        DB::table('accounts')->insert([
            'id' => 25, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '7.00',
            'currency' => 'CNY', 'gateway' => 'fixture', 'trans_id' => 'refund-race-receipt',
        ]);
        return ['id' => 25, 'amount' => '7.00', 'type' => $type, 'request_id' => 'refund-race-retry'];
    }

    private function assertRefundBookedOnce(string $operation, ?string $type, array $payload): void
    {
        $cash = $operation === 'refund';
        $wallet = $type !== 'only';
        $this->assertSame(200, $this->finishWorker($this->startWorker($operation, $payload)));
        $this->assertDatabaseHas('invoices', ['id' => 71, 'status' => 'Refunded', 'credit' => '0.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => $wallet ? '27.00' : '20.00']);
        $this->assertDatabaseCount('credit', (int) $wallet);
        $this->assertDatabaseCount('accounts', $cash ? ($wallet ? 3 : 2) : 0);
        if ($cash) {
            $this->assertDatabaseHas('accounts', ['invoice_id' => 71, 'refund' => 25, 'amount_out' => '7.00']);
        }
        if ($wallet) {
            $this->assertDatabaseHas('credit', [
                'invoice_id' => 71, 'operation_type' => $cash ? 'refund_to_credit' : 'invoice_remove',
                'amount' => $cash ? '7.00' : '-7.00',
            ]);
        }
    }

    private function pauseWorker(string $operation, array $payload, string $before): array
    {
        $input = new InputStream();
        $worker = $this->startWorker($operation, $payload, $input, $before);
        $this->assertTrue($worker->waitUntil(static fn ($stream, $output): bool => str_contains($output, "paused\n")),
            $worker->getErrorOutput().' '.$worker->getOutput());
        return [$worker, $input];
    }

    private function resumeWorker(array $paused): void
    {
        [$worker, $input] = $paused;
        $input->write("resume\n");
        $input->close();
        $this->assertSame(200, $this->finishWorker($worker));
    }

    private function startWorker(string $operation, array $payload, ?InputStream $stream = null, ?string $pauseBefore = null): Process
    {
        $input = json_encode(['connection' => $this->connection, 'operation' => $operation, 'payload' => $payload,
            'pause_before' => $pauseBefore], JSON_THROW_ON_ERROR)."\n";
        $stream?->write($input);
        $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/admin_invoice_mysql_worker.php')], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => $this->connection['database'], 'DB_HOST' => $this->connection['host'] ?? '127.0.0.1',
            'DB_PORT' => (string) ($this->connection['port'] ?? 3306),
            'DB_USERNAME' => $this->connection['username'], 'DB_PASSWORD' => $this->connection['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'SESSION_SERIALIZATION' => 'php',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'ZJMF_ADMIN_PREFIX' => 'admin',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('i', 32)),
        ], $stream ?? $input, 25);

        $this->workers[] = $worker;
        $worker->start();
        return $worker;
    }

    private function assertWaitingForLock(Process $worker, string $table = 'invoices'): void
    {
        $deadline = microtime(true) + 8;
        $query = getenv('ZJMF_TEST_MYSQL') === '1' ? null : $this->mysql->prepare(
            "SELECT trx_query FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'"
        );
        do {
            $header = json_decode(explode("\n", $worker->getOutput())[0], true);
            if (isset($header['thread'])) {
                $this->assertTrue($header['provenance'], 'Workers must see the migrated ledger columns.');
                if ($query === null) {
                    foreach ($this->mysql->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $process) {
                        if ((int) $process['Id'] === (int) $header['thread'] && in_array($process['Command'], ['Query', 'Execute'], true)
                            && str_contains((string) $process['Info'], '`shd_'.$table.'`')
                            && str_contains(strtolower((string) $process['Info']), 'for update')) {
                            // The parent holds this exact row; this live locking SELECT cannot finish yet.
                            $this->assertTrue($worker->isRunning());
                            return;
                        }
                    }
                } else {
                    $query->execute([$header['thread']]);
                    $statement = $query->fetchColumn();
                    $query->closeCursor();
                    if (is_string($statement)) {
                        $this->assertStringContainsString('`shd_'.$table.'`', $statement);
                        return;
                    }
                }
            }
            usleep(100_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Billing worker did not wait for the '.$table.' lock. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }

    private function finishWorker(Process $worker): int
    {
        return $this->workerResult($worker)['status'];
    }

    private function workerResult(Process $worker): array
    {
        $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
        $lines = explode("\n", trim($worker->getOutput()));
        $result = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $result['http'], json_encode($result));
        return $result;
    }

    private function createBillingSchema(): void
    {
        $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
        foreach (['accounts', 'activity_log', 'admin_log', 'clients', 'configuration', 'credit', 'currencies',
            'dcim_buy_record', 'host', 'invoice_items', 'invoices', 'option', 'orders', 'plugin', 'role_user', 'user', 'user_token'] as $table) {
            $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'` \(.*?^\).*?;/ms', $schema, $definition), $table);
            DB::unprepared($definition[0]);
        }
        foreach ([
            'accounts' => ['refund_credit'], 'activity_log' => ['port', 'type_data_id'], 'credit' => ['aff_refund', 'notes', 'balance'],
            'clients' => ['is_open_credit_limit', 'credit_limit'],
            'invoices' => ['payment_status', 'is_delete', 'use_credit_limit', 'invoice_id'], 'user' => ['all_sale', 'cat_ownerless'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $pattern = '/^ALTER TABLE `shd_'.$table.'`\s+ADD COLUMN `'.$column.'` .*?;\h*\r?$/m';
                $this->assertSame(1, preg_match($pattern, $schema, $definition), $table.'.'.$column);
                DB::unprepared($definition[0]);
            }
        }
        foreach ([
            '000006_track_dcim_add_on_delivery', '000009_create_paid_invoice_dispatches_table', '000011_add_gateway_receipt_currency_to_accounts',
            '000012_add_combined_into_to_invoices',
        ] as $migration) {
            (require database_path('migrations/2026_11_28_'.$migration.'.php'))->up();
        }
        (require database_path('migrations/2026_12_13_000001_add_invoice_refund_requests.php'))->up();
        (require database_path('migrations/2026_12_13_000002_add_invoice_wallet_requests.php'))->up();
    }
}
