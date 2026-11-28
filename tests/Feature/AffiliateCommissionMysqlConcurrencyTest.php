<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class AffiliateCommissionMysqlConcurrencyTest extends TestCase
{
    private const CONNECTION = 'affiliate_mysql_test';

    private ?PDO $admin = null;

    private ?string $database = null;

    private array $connection = [];

    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $socket = getenv('ZJMF_AFFILIATE_TEST_MYSQL_SOCKET');
        if (! $socket) {
            $this->markTestSkipped('Set ZJMF_AFFILIATE_TEST_MYSQL_SOCKET to opt in to the disposable MySQL concurrency tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));

        $user = getenv('ZJMF_AFFILIATE_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_AFFILIATE_TEST_MYSQL_PASSWORD');
        $password = $password === false ? '' : $password;
        $this->admin = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $database = 'zjmf_aff_test_'.bin2hex(random_bytes(8));
        $this->admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->database = $database;
        $this->connection = [
            'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true, 'engine' => 'InnoDB',
        ];
        config(['database.default' => self::CONNECTION, 'database.connections.'.self::CONNECTION => $this->connection]);
        DB::statement('SET SESSION innodb_lock_wait_timeout = 5');
        $this->createTables();
        DB::table('configuration')->insert([
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'affiliate_delay_commission', 'value' => '0'],
            ['setting' => 'affiliate_is_authentication', 'value' => '0'],
            ['setting' => 'affiliate_withdraw', 'value' => '10'],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'affiliate_mysql_test'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'synthetic-affiliate'], ['id' => 8, 'username' => 'synthetic-buyer'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'suffix' => 'CNY']);
        DB::table('affiliates')->insert(['id' => 1, 'uid' => 7, 'balance' => 50]);
        DB::table('affiliates_user')->insert(['uid' => 8, 'affid' => 1]);
        DB::table('affiliates_user_setting')->insert(['uid' => 7, 'affiliate_is_renew' => 1, 'affiliate_renew' => 10]);
        DB::table('products')->insert(['id' => 1, 'name' => 'Synthetic compute']);
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->workers as $worker) {
                $worker->stop(0.2);
            }
            if ($this->database !== null) {
                DB::purge(self::CONNECTION);
                $this->admin->exec('DROP DATABASE `'.$this->database.'`');
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function invoiceCases(): array
    {
        return ['same invoice' => [false], 'different invoices for the same affiliate' => [true]];
    }

    #[DataProvider('invoiceCases')]
    public function test_openapi_and_cron_serialize_commission_confirmation_on_mysql(bool $publishAnotherInvoice): void
    {
        [$openApi, $openApiInput, $heldThread] = $this->holdOpenApiConfirmation();
        if ($publishAnotherInvoice) {
            $this->publishInvoice(102, 75);
        }
        $cron = $this->startBlockedWorker('cron', $heldThread);
        $this->releaseWorkers($openApiInput, $openApi, $cron);

        $expected = $publishAnotherInvoice ? [101 => '10.00', 102 => '7.50'] : [101 => '10.00'];
        foreach (['invoices' => 'id', 'invoice_items' => 'invoice_id'] as $table => $key) {
            $this->assertSame($expected, DB::table($table)->where('is_aff', 1)->orderBy($key)->pluck('aff_commission', $key)->all());
        }
        $this->assertSame([1], DB::table('invoices')->distinct()->pluck('aff_commission_affiliate_id')->all());
        $this->assertSame($publishAnotherInvoice ? '67.50' : '60.00', DB::table('affiliates')->value('balance'));
        $this->assertSame($publishAnotherInvoice ? 1 : 0, DB::table('activity_log')->where('type', 5)->count());
    }

    public function test_openapi_withdrawal_uses_balance_after_concurrent_commission_confirmation(): void
    {
        [$openApi, $openApiInput, $heldThread] = $this->holdOpenApiConfirmation();
        $withdrawal = $this->startBlockedWorker('withdrawal', $heldThread);
        $this->releaseWorkers($openApiInput, $openApi, $withdrawal);

        $response = $this->awaitEvent($withdrawal, 'done');
        $this->assertSame(200, $response['http_status']);
        $this->assertSame(200, $response['withdrawal_status'], $response['message']);
        $this->assertDatabaseHas('invoices', ['id' => 101, 'is_aff' => 1, 'aff_commission' => '10.00']);
        $this->assertDatabaseHas('affiliates', ['id' => 1, 'balance' => '4.75', 'withdraw_ing' => '55.25', 'sum' => '60.00']);
        $this->assertDatabaseHas('affiliates_withdraw', ['uid' => 7, 'num' => '55.25', 'status' => 1]);
        $this->assertSame(1, DB::table('affiliates_withdraw')->count());
    }

    private function holdOpenApiConfirmation(): array
    {
        $this->publishInvoice(101, 100);
        [$worker, $input] = $this->startWorker('openapi');
        $held = $this->awaitEvent($worker, 'held');
        $this->assertSame([101], $held['confirmed']);
        $this->assertSame(0, DB::table('invoices')->where('id', 101)->value('is_aff'));

        return [$worker, $input, $held['thread']];
    }

    private function startBlockedWorker(string $mode, int $heldThread): Process
    {
        [$worker, $input] = $this->startWorker($mode);
        $input->close();
        $started = $this->awaitEvent($worker, 'started');
        $this->assertNotSame($heldThread, $started['thread']);
        $this->assertAffiliateLockWait($worker, $started['thread']);

        return $worker;
    }

    private function releaseWorkers(InputStream $input, Process ...$workers): void
    {
        $input->write("commit\n");
        $input->close();
        foreach ($workers as $worker) {
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringContainsString('"event":"done"', $worker->getOutput());
        }
    }

    private function startWorker(string $mode): array
    {
        $input = new InputStream;
        $input->write(json_encode($this->connection, JSON_THROW_ON_ERROR)."\n");
        $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/affiliate_commission_mysql_worker.php'), $mode], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ], $input, 25);
        $this->workers[] = $worker;
        $worker->start();

        return [$worker, $input];
    }

    private function awaitEvent(Process $worker, string $event): array
    {
        $deadline = microtime(true) + 8;
        do {
            foreach (explode("\n", $worker->getOutput()) as $line) {
                $message = json_decode($line, true);
                if (($message['event'] ?? null) === $event) {
                    return $message;
                }
            }
            usleep(20000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Worker did not send '.$event.'. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }

    private function assertAffiliateLockWait(Process $worker, int $thread): void
    {
        $query = $this->admin->prepare(
            "SELECT trx_query FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'"
        );
        $deadline = microtime(true) + 8;
        do {
            $query->execute([$thread]);
            $statement = $query->fetchColumn();
            $query->closeCursor();
            if ($statement !== false) {
                $this->assertStringContainsString('`shd_affiliates`', $statement);
                $this->assertStringContainsString('for update', strtolower($statement));

                return;
            }
            // MySQL 5.7 keeps this InnoDB snapshot until the readers go idle.
            usleep(150000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Worker did not wait for the affiliate row lock. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }

    private function publishInvoice(int $id, int $subtotal): void
    {
        DB::transaction(function () use ($id, $subtotal): void {
            DB::table('invoices')->insert([
                'id' => $id, 'uid' => 8, 'subtotal' => $subtotal, 'status' => 'Paid', 'type' => 'renew',
                'create_time' => time() - 100, 'paid_time' => time() - 90,
            ]);
            DB::table('host')->insert(['id' => $id, 'productid' => 1, 'uid' => 8]);
            DB::table('invoice_items')->insert([
                'invoice_id' => $id, 'rel_id' => $id, 'type' => 'renew', 'amount' => $subtotal,
            ]);
        });
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->integer('currency')->default(1);
            $table->integer('status')->default(1);
            $table->string('username');
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('suffix');
        });
        Schema::create('affiliates', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid')->index();
            $table->integer('updated_time')->default(0);
            $table->integer('payamount')->default(0);
            foreach (['balance', 'withdrawn', 'withdraw_ing', 'audited_balance', 'sum'] as $column) {
                $table->decimal($column, 12, 2)->default(0);
            }
        });
        Schema::create('affiliates_user', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid')->index();
            $table->integer('affid')->index();
        });
        Schema::create('affiliates_withdraw', function (Blueprint $table): void {
            $table->id();
            $table->decimal('num', 12, 2);
            foreach (['uid', 'type', 'status', 'create_time'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('affiliates_user_setting', function (Blueprint $table): void {
            $table->integer('uid')->primary();
            $table->integer('affiliate_is_renew');
            $table->integer('affiliate_renew_type')->default(2);
            $table->decimal('affiliate_renew', 12, 2);
        });
        Schema::create('affiliate_ladder', function (Blueprint $table): void {
            $table->id();
            $table->decimal('turnover', 12, 2);
            $table->decimal('bates', 12, 2);
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('invoiceid')->index();
            $table->integer('create_time');
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid');
            $table->integer('productid');
            $table->string('domain')->default('synthetic.example.invalid');
            $table->string('domainstatus')->default('Active');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->integer('uid')->index();
            $table->string('status');
            $table->string('type');
            $table->decimal('subtotal', 12, 2);
            foreach (['create_time', 'paid_time', 'delete_time', 'use_credit_limit', 'invoice_id', 'aff_commission_affiliate_id'] as $column) {
                $table->integer($column)->default(0);
            }
            $this->addCommissionColumns($table);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id')->index();
            $table->integer('rel_id');
            $table->string('type');
            $table->decimal('amount', 12, 2);
            $this->addCommissionColumns($table);
        });
        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->integer('invoice_id')->index();
            $table->decimal('amount_in', 12, 2)->default(0);
            $table->decimal('amount_out', 12, 2);
            $table->integer('refund')->default(0);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid')->index();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->integer('aff_refund')->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }

    private function addCommissionColumns(Blueprint $table): void
    {
        $table->integer('is_aff')->default(0);
        $table->integer('aff_sure_time')->default(0);
        $table->integer('aff_commmission_bates_type')->default(0);
        $table->decimal('aff_commission', 12, 2)->default(0);
        $table->decimal('aff_commmission_bates', 12, 2)->default(0);
    }
}
