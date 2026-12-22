<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HpjGatewayReceiptTest extends TestCase
{
    use ProductEditDatabase;

    private const INVOICE = 71;

    private const CLIENT = 7;

    private const TRANSACTION = 'hpj-fixture-receipt';

    private const AMOUNT = '18.25';

    private string $database;

    private string $secret;

    protected function setUp(): void
    {
        if (getenv('ZJMF_TEST_MYSQL') === '1') {
            $this->markTestSkipped('Run this gateway fixture with the SQLite runner.');
        }
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));

        Http::preventStrayRequests();
        Queue::fake();

        $this->createProductEditTables([
            'accounts', 'activity_log', 'admin_log', 'clients', 'configuration', 'credit', 'currencies',
            'host', 'invoice_items', 'invoices', 'orders', 'plugin', 'role', 'role_user', 'user', 'user_token',
        ]);
        foreach ([
            '2026_11_28_000009_create_paid_invoice_dispatches_table',
            '2026_11_28_000011_add_gateway_receipt_currency_to_accounts',
            '2026_11_28_000012_add_combined_into_to_invoices',
            '2026_12_05_000003_add_credit_operation_provenance',
            '2026_12_13_000001_add_invoice_refund_requests',
        ] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'hpj-receipt-fixture'],
            ['setting' => 'shd_process_paid_invoice', 'value' => '1'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'rate' => 1]);
        DB::table('clients')->insert(['id' => self::CLIENT, 'currency' => 1, 'credit' => '6.25']);

        // The CLI child must see the same receipts and invoices as this test.
        $database = tempnam(sys_get_temp_dir(), 'zjmf-hpj-');
        $this->assertNotFalse($database);
        $this->database = $database;
        $this->beforeApplicationDestroyed(static function () use ($database): void {
            DB::purge('sqlite');
            unlink($database);
        });
        DB::statement('VACUUM INTO ?', [$database]);
        config(['database.connections.sqlite.database' => $database]);
        DB::purge('sqlite');
        $this->withoutExceptionHandling();
    }

    public static function gateways(): array
    {
        return [
            'Alipay' => ['hpj_alipay_pay', 'HpjAlipayPay'],
            'WeChat' => ['hpj_wechat_pay', 'HpjWechatPay'],
        ];
    }

    #[DataProvider('gateways')]
    public function test_signed_notification_books_once_and_retries_acknowledge_without_mutation(string $driver, string $gateway): void
    {
        $this->seedInvoice($gateway, subtotal: '20.25');
        $form = $this->signedForm();

        $this->notify($driver, $form, 'success', jobs: 1);
        $receipt = $this->assertPaidReceipt($gateway);
        $this->assertDatabaseHas('invoices', ['id' => self::INVOICE, 'credit' => '2.00']);
        $this->assertDatabaseHas('clients', ['id' => self::CLIENT, 'credit' => '4.25']);
        $this->assertDatabaseHas('credit', [
            'uid' => self::CLIENT, 'invoice_id' => self::INVOICE, 'operation_type' => 'invoice_apply', 'amount' => '2.00', 'balance' => '4.25',
        ]);
        $this->assertDatabaseCount('credit', 1);
        $this->assertGreaterThan(0, $receipt->pay_time);

        $settled = $this->accountingState();
        $this->notify($driver, $form, 'success');
        $this->assertSame($settled, $this->accountingState());
    }

    public static function rejectedNotifications(): iterable
    {
        foreach (self::gateways() as $label => [$driver, $gateway]) {
            yield "$label missing required data" => [$driver, $gateway, 'data_fail'];
            yield "$label wrong signing key" => [$driver, $gateway, 'sign_fail'];
            yield "$label signed unsuccessful payment" => [$driver, $gateway, 'fail'];
        }
    }

    #[DataProvider('rejectedNotifications')]
    public function test_rejected_notification_leaves_financial_state_untouched(string $driver, string $gateway, string $ack): void
    {
        $this->seedInvoice($gateway, subtotal: '20.25');
        $form = match ($ack) {
            'data_fail' => array_diff_key($this->signedForm(), ['hash' => true]),
            'sign_fail' => $this->signedForm(secret: bin2hex(random_bytes(16))),
            'fail' => $this->signedForm(status: 'WP'),
        };
        $before = $this->accountingState();

        $this->notify($driver, $form, $ack);

        $this->assertSame($before, $this->accountingState());
    }

    #[DataProvider('gateways')]
    public function test_refund_entries_link_to_the_gateway_receipt_and_preserve_the_original_payment(string $driver, string $gateway): void
    {
        $this->seedInvoice($gateway);
        $form = $this->signedForm();
        $this->notify($driver, $form, 'success', jobs: 1);
        $receipt = $this->assertPaidReceipt($gateway);

        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->getJson('/admin/invoice/refund_page?id='.self::INVOICE)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'accounts')
            ->assertJsonPath('accounts.0.id', $receipt->id)->assertJsonPath('accounts.0.trans_id', self::TRANSACTION);

        $firstRefund = ['amount' => '5.10', 'trans_id' => 'fixture-refund-one', 'request_id' => 'hpj-partial'];
        $this->refund($receipt->id, $firstRefund, 200);
        $this->assertRefundEntry($receipt->id, 'fixture-refund-one', '5.10');
        $this->assertDatabaseHas('invoices', ['id' => self::INVOICE, 'status' => 'Paid']);
        $partiallyRefunded = $this->accountingState();

        $this->refund($receipt->id, $firstRefund, 200);
        $this->refund($receipt->id, ['amount' => '13.16', 'request_id' => 'hpj-too-much'], 400);
        $this->assertSame($partiallyRefunded, $this->accountingState());

        $this->refund($receipt->id, ['trans_id' => 'fixture-refund-two', 'request_id' => 'hpj-rest'], 200);
        $this->assertRefundEntry($receipt->id, 'fixture-refund-two', '13.15');
        $this->assertDatabaseHas('invoices', ['id' => self::INVOICE, 'status' => 'Refunded']);
        $this->assertDatabaseCount('accounts', 3);
        $this->assertEquals($receipt, DB::table('accounts')->find($receipt->id));
        $this->assertDatabaseHas('clients', ['id' => self::CLIENT, 'credit' => '6.25']);
        $this->assertDatabaseEmpty('credit');
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);

        $refunded = $this->accountingState();
        $this->notify($driver, $form, 'success');
        $this->assertSame($refunded, $this->accountingState());
    }

    private function seedInvoice(string $gateway, string $subtotal = self::AMOUNT): void
    {
        $this->secret = bin2hex(random_bytes(16));
        // A synthetic configuration row supplies the real driver without installing it.
        DB::table('plugin')->insert([
            'name' => $gateway, 'module' => 'gateways', 'status' => 1,
            'config' => json_encode([
                'api_key' => 'hpj-test-app', 'secret_key' => $this->secret, 'gateway' => 'https://hpj-fixture.invalid',
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('invoices')->insert([
            'id' => self::INVOICE, 'uid' => self::CLIENT, 'type' => 'product', 'payment' => $gateway,
            'status' => 'Unpaid', 'payment_status' => 'Unpaid', 'subtotal' => $subtotal, 'total' => self::AMOUNT,
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => self::INVOICE, 'uid' => self::CLIENT, 'amount' => $subtotal]);
    }

    private function signedForm(string $status = 'OD', ?string $secret = null): array
    {
        $form = [
            'trade_order_id' => (string) self::INVOICE,
            'transaction_id' => self::TRANSACTION,
            'total_fee' => self::AMOUNT,
            'status' => $status,
        ];
        $sorted = $form;
        ksort($sorted);

        // Use the notification wire format and PHP's standard library to sign the fixture.
        return $form + ['hash' => md5(http_build_query($sorted, '', '&').($secret ?? $this->secret))];
    }

    private function notify(string $driver, array $form, string $ack, int $jobs = 0): void
    {
        $process = new Process([
            PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'allow_url_fopen=0',
            '-d', 'disable_functions=curl_init,fsockopen,pfsockopen,stream_socket_client,socket_connect,mail',
            base_path('tests/Fixtures/hpj_gateway_notify.php'),
        ], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'),
            'APP_CONFIG_CACHE' => $this->database.'.config-cache', 'APP_ROUTES_CACHE' => $this->database.'.routes-cache',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->database, 'DB_URL' => false,
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr',
        ], json_encode(['driver' => $driver, 'form' => $form], JSON_THROW_ON_ERROR), 15);
        $process->mustRun();

        $this->assertSame('InvoicePaidJob='.$jobs.PHP_EOL, $process->getErrorOutput(), $process->getOutput());
        $this->assertSame($ack, $process->getOutput());
    }

    private function assertPaidReceipt(string $gateway): object
    {
        $this->assertDatabaseHas('invoices', ['id' => self::INVOICE, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => self::INVOICE, 'payment' => $gateway]);
        $this->assertDatabaseHas('accounts', [
            'uid' => self::CLIENT, 'invoice_id' => self::INVOICE, 'gateway' => $gateway, 'trans_id' => self::TRANSACTION,
            'currency' => 'CNY', 'amount_in' => self::AMOUNT, 'gateway_currency' => 'CNY', 'gateway_amount' => self::AMOUNT,
            'amount_out' => 0, 'refund' => 0,
        ]);
        $receipt = DB::table('accounts')->sole();
        $this->assertDatabaseHas('paid_invoice_dispatches', [
            'invoice_id' => self::INVOICE, 'paid_time' => $receipt->pay_time, 'status' => 'queued',
        ]);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);

        return $receipt;
    }

    private function refund(int $receiptId, array $params, int $status): void
    {
        $this->postJson('/admin/invoice/refund', ['id' => $receiptId, 'type' => 'only'] + $params)
            ->assertOk()->assertJsonPath('status', $status);
    }

    private function assertRefundEntry(int $receiptId, string $transaction, string $amount): void
    {
        $this->assertDatabaseHas('accounts', [
            'uid' => self::CLIENT, 'invoice_id' => self::INVOICE, 'refund' => $receiptId,
            'gateway' => '退款至接口', 'trans_id' => $transaction, 'currency' => 'CNY', 'amount_out' => $amount,
        ]);
    }

    private function accountingState(): array
    {
        $state = [];
        foreach (['accounts', 'invoices', 'invoice_items', 'clients', 'credit', 'paid_invoice_dispatches'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
        }

        return $state;
    }
}
