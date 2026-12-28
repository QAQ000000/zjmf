<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\Invoices;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

class RenewalBalancePaymentMysqlConcurrencyTest extends TestCase
{
    private const DUE_DATE = '2027-01-15 UTC';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->createTables();
        if (DB::connection()->getDriverName() === 'mysql') {
            (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();
        }
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
        (require database_path('migrations/2026_12_02_000005_create_paid_upstream_renewals_table.php'))->up();

        Http::preventStrayRequests();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->never();
        DB::table('configuration')->insert([
            ['setting' => 'shd_allow_email_send', 'value' => '0'],
            ['setting' => 'shd_allow_sms_send', 'value' => '0'],
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-renewal']);
        DB::table('clients')->insert(['id' => 7, 'credit' => '30.00', 'bill_repayment_period' => 7, 'defaultgateway' => 'fixture']);
    }

    public function test_direct_credit_limit_payment_is_rejected_before_billing(): void
    {
        $this->mock(Email::class)->shouldReceive('sendEmailBase')->once()->andReturn(true);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        DB::table('invoices')->insert([
            ['id' => 71, 'uid' => 7, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '5.35'],
            ['id' => 72, 'uid' => 7, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => '7.85'],
        ]);
        $invoices = new Invoices();

        foreach ([1, '1', true] as $pay) {
            $result = $invoices->createCreditLimit(7, $pay);
            $this->assertSame(400, $result['status']);
            $this->assertArrayNotHasKey('invoice_id', $result);
        }
        $this->assertDatabaseCount('invoices', 2);
        $this->assertSame([0, 0], DB::table('invoices')->orderBy('id')->pluck('invoice_id')->all());
        foreach (['invoice_items', 'credit', 'accounts', 'paid_invoice_dispatches', 'activity_log'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '30.00']);
        $this->assertSame(0, DB::transactionLevel());

        $bill = $invoices->createCreditLimit(7);
        $this->assertSame(200, $bill['status']);
        $this->assertDatabaseHas('invoices', ['id' => $bill['invoice_id'], 'type' => 'credit_limit', 'status' => 'Unpaid', 'total' => '13.20']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $bill['invoice_id'], 'type' => 'credit_limit', 'amount' => '13.20']);
        $this->assertSame([71, 72], DB::table('invoices')->where('invoice_id', $bill['invoice_id'])->orderBy('id')->pluck('id')->all());
    }

    public static function paymentOrder(): array
    {
        return ['manual first' => ['manual', 'auto'], 'auto first' => ['auto', 'manual']];
    }

    #[DataProvider('paymentOrder')]
    public function test_concurrent_manual_and_auto_payments_serialize_on_the_invoice(string $first, string $second): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Run with scripts/test-mysql57.sh to verify InnoDB row locks.');
        }
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame(getenv('ZJMF_TEST_MYSQL_PORT') ?: '15357', (string) config('database.connections.mysql.port'));
        $this->assertSame(3, DB::table('information_schema.tables')
            ->whereRaw('TABLE_SCHEMA = DATABASE()')->whereIn('TABLE_NAME', ['invoices', 'clients', 'accounts'])
            ->where('ENGINE', 'InnoDB')->count());
        DB::statement('SET SESSION innodb_lock_wait_timeout = 10');
        $this->mock(Host::class)->shouldReceive('renew')->with(51)->andReturn(['status' => 200]);
        $invoiceId = $this->createRenewal();
        $invoice = (array) DB::table('invoices')->find($invoiceId);
        $reported = [];
        $this->app->make(ExceptionHandler::class)->reportable(static function (Throwable $error) use (&$reported): bool {
            $reported[] = $error->getMessage();

            return false;
        });

        $input = new InputStream();
        $input->write(json_encode([DB::connection()->getDatabaseName(), $second, $invoiceId], JSON_THROW_ON_ERROR)."\n");
        $worker = new Process([
            PHP_BINARY, '-d', 'disable_functions=', '-d', 'opcache.enable_cli=0',
            base_path('tests/Fixtures/renewal_balance_mysql_worker.php'),
        ], base_path(), null, $input, 20);
        $worker->start();
        try {
            $this->assertTrue($worker->waitUntil(fn () => str_contains($worker->getOutput(), "\n")), $worker->getErrorOutput());
            $thread = json_decode(trim($worker->getOutput()), true, flags: JSON_THROW_ON_ERROR)['thread'];
            $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, $thread);
            $waitedOnInvoice = false;
            $locks = [];
            DB::listen(function (QueryExecuted $query) use ($thread, $input, $worker, &$waitedOnInvoice, &$locks): void {
                if (DB::transactionLevel() !== 1) {
                    return;
                }
                if (str_starts_with($query->sql, 'update `clients`')) {
                    $locks[] = 'clients';
                }
                if (!preg_match('/^select .*? from `(invoices|accounts|clients)`.* for update$/i', $query->sql, $parts)) {
                    return;
                }
                $locks[] = $parts[1];
                if ($parts[1] === 'invoices' && !$waitedOnInvoice) {
                    $input->write("pay\n");
                    $input->close();
                    $this->awaitInvoiceLock($worker, $thread);
                    $waitedOnInvoice = true;
                }
            });

            $invoices = new Invoices();
            $balance = app(InvoiceBalance::class);
            $paid = $first === 'manual'
                ? $balance->pay($invoice, '8.00', '8.00')
                : $invoices->useCreditPay($invoiceId)['status'] === 200;
            $this->assertTrue($paid, implode("\n", $reported));
            $this->assertTrue($waitedOnInvoice);
            $this->assertSame(['invoices', 'accounts', 'clients'], array_values(array_unique($locks)));
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame([], $reported);
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            [, $result] = explode("\n", trim($worker->getOutput()));
            $this->assertSame(['paid' => false, 'reported' => [], 'transaction_level' => 0], json_decode($result, true, flags: JSON_THROW_ON_ERROR));

            if ($first === 'manual') {
                $published = $invoices->processPaidInvoice($invoiceId, false);
                $this->assertTrue($published, implode("\n", $reported));
            }
            $this->assertFalse($balance->pay($invoice, '8.00', '8.00'));
            $this->assertSame(400, $invoices->useCreditPay($invoiceId)['status']);
            $this->assertSame([], $reported);
            $this->assertSettlement($invoiceId, $first === 'manual' ? 'invoice_apply' : 'renewal_apply');
        } finally {
            $input->close();
            if ($worker->isRunning()) {
                $worker->stop(0.2);
            }
        }
    }

    private function awaitInvoiceLock(Process $worker, int $thread): void
    {
        $deadline = microtime(true) + 5;
        do {
            $this->assertTrue($worker->isRunning(), $worker->getErrorOutput().$worker->getOutput());
            foreach (DB::select('SHOW FULL PROCESSLIST') as $row) {
                if ((int) $row->Id === $thread && preg_match('/^select .*? from `invoices`.* for update$/i', (string) $row->Info)) {
                    return;
                }
            }
            usleep(25_000);
        } while (microtime(true) < $deadline);
        $this->fail('The second connection did not wait for the invoice row lock.');
    }

    private function assertSettlement(int $id, string $operation): void
    {
        $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'Paid', 'payment_status' => 'Paid', 'credit' => '8.00', 'total' => '0.00']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '22.00']);
        $this->assertDatabaseCount('credit', 1);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'invoice_id' => $id, 'relid' => $id, 'amount' => '8.00', 'balance' => '22.00', 'operation_type' => $operation]);
        $this->assertDatabaseCount('accounts', 1);
        $this->assertDatabaseHas('accounts', ['invoice_id' => $id, 'amount_in' => '2.50', 'amount_out' => '0.50']);
        $this->assertDatabaseCount('renew_cycle', 1);
        $this->assertDatabaseHas('renew_cycle', ['paid' => 'Y', 'status' => 'Completed']);
        $due = strtotime('2027-02-15 UTC');
        $this->assertDatabaseHas('host', ['id' => 51, 'nextduedate' => $due, 'nextinvoicedate' => $due]);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => $id, 'status' => 'completed']);
    }

    private function createRenewal(): int
    {
        $due = strtotime(self::DUE_DATE);
        DB::table('host')->insert(['id' => 51, 'uid' => 7, 'productid' => 11, 'nextduedate' => $due]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Fixture', 'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}']);
        $id = DB::table('invoices')->insertGetId(['uid' => 7, 'type' => 'renew', 'is_cron' => 1, 'subtotal' => '10.00', 'total' => '10.00', 'due_time' => $due]);
        $itemId = DB::table('invoice_items')->insertGetId(['invoice_id' => $id, 'uid' => 7, 'type' => 'renew', 'rel_id' => 51, 'amount' => '10.00']);
        DB::table('renew_cycle')->insert(['uid' => 7, 'relid' => $itemId, 'expire_time' => $due]);
        DB::table('accounts')->insert(['invoice_id' => $id, 'amount_in' => '2.50', 'amount_out' => '0.50']);

        return $id;
    }

    private function createTables(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'use_credit_limit', 'is_cron', 'create_time', 'due_time', 'paid_time', 'update_time', 'delete_time', 'is_delete', 'credit_limit_prepayment', 'combined_into'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'total'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['type', 'payment', 'payment_status', 'url', 'notes', 'invoice_num'] as $field) {
                $table->string($field)->default('');
            }
            $table->string('status')->default('Unpaid');
            $table->text('credit_limit_prepayment_invoices')->nullable();
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['invoice_id', 'uid', 'rel_id', 'delete_time', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type');
            $table->string('description')->default('');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('renew_cycle', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'expire_time', 'create_time', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('type')->default('normal');
            $table->string('new_cycle')->default('monthly');
            $table->string('status')->default('Pending');
            $table->string('paid')->default('N');
            $table->decimal('new_recurring_amount', 10, 2)->default(10);
        });
        Schema::create('cancel_requests', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->integer('initiative_renew')->default(1);
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'nextduedate', 'nextinvoicedate', 'dcimid', 'promoid', 'flag'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->string('billingcycle')->default('monthly');
            $table->string('domainstatus')->default('Active');
            $table->string('domain')->default('fixture');
            $table->string('dedicatedip')->default('');
            $table->string('payment')->default('fixture');
            $table->decimal('amount', 10, 2)->default(10);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('pay_type');
            $table->string('api_type')->default('');
            $table->string('pay_method')->default('prepayment');
            $table->decimal('upstream_price_value', 10, 2)->default(0);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoiceid')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->increments('id');
            $table->decimal('credit', 10, 2);
            $table->integer('bill_repayment_period');
            $table->integer('groupid')->default(0);
            $table->string('defaultgateway');
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('invoice_id')->index();
            $table->integer('delete_time')->default(0);
            $table->decimal('amount_in', 10, 2)->default(0);
            $table->decimal('amount_out', 10, 2)->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'relid', 'create_time', 'aff_refund'] as $field) {
                $table->integer($field);
            }
            $table->text('description');
            $table->text('notes');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance', 10, 2);
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('dcim_buy_record', function (Blueprint $table): void {
            $table->integer('invoiceid');
            $table->integer('status');
        });
        Schema::create('plugin', function (Blueprint $table): void {
            $table->string('name');
            $table->string('module');
            $table->integer('status');
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_login');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::table('clients', fn (Blueprint $table) => $table->string('username')->default('fixture'));
        Schema::table('host', function (Blueprint $table): void {
            $table->integer('port')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('upgrades', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['relid', 'uid', 'days_remaining'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'status', 'paid'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('run_maping', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['user_id', 'host_id', 'from_type', 'active_type', 'status', 'create_time', 'last_execute_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['user', 'active_user', 'active_type_param', 'description'] as $field) {
                $table->string($field)->default('');
            }
        });
    }
}
