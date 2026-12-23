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

final class CheckoutOrderMysqlConcurrencyTest extends TestCase
{
    private const CONNECTION = 'checkout_mysql_test';

    private const CART_BEFORE = '{"products":[{"pid":11}],"promo":"FIXTURE2"}';

    private const CART_AFTER = '{"products":[],"promo":""}';

    private ?PDO $admin = null;

    private ?string $database = null;

    private array $connection = [];

    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $socket = getenv('ZJMF_CHECKOUT_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_CHECKOUT_TEST_MYSQL_SOCKET to run isolated MySQL checkout concurrency tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $user = getenv('ZJMF_CHECKOUT_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_CHECKOUT_TEST_MYSQL_PASSWORD');
        $password = $password === false ? '' : $password;
        $this->admin = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $database = 'zjmf_checkout_test_'.bin2hex(random_bytes(8));
        $this->admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->database = $database;
        $this->connection = [
            'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true, 'engine' => 'InnoDB',
        ];
        config(['database.default' => self::CONNECTION, 'database.connections.'.self::CONNECTION => $this->connection]);
        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'checkout_mysql_test']);
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'Last available item', 'qty' => 1, 'stock_control' => 1],
            ['id' => 12, 'name' => 'Separate stocked item', 'qty' => 1, 'stock_control' => 1],
        ]);
        foreach ([7, 8] as $uid) {
            DB::table('cart_session')->insert(['uid' => $uid, 'cart_data' => self::CART_BEFORE, 'update_time' => 123]);
        }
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

    public static function races(): array
    {
        return [
            'last upstream unit' => [true, null, false, 1, 'is out of stock', true],
            'last stock unit' => [true, null, false, 1, 'is out of stock'],
            'last promo use' => [false, 1, true, 1, '优惠码不可用'],
            'unlimited promo' => [false, 0, true, 2, null],
            'unapplied promo' => [false, 1, false, 2, null],
        ];
    }

    #[DataProvider('races')]
    public function test_concurrent_orders_only_commit_when_all_reservations_succeed(
        bool $sameProduct,
        ?int $maxPromoUses,
        bool $applied,
        int $expectedOrders,
        ?string $errorMessage,
        bool $supplier = false,
    ): void {
        if ($supplier) {
            DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'stock_control' => 0, 'upstream_stock_control' => 1, 'upstream_qty' => 1]);
        }
        if ($maxPromoUses !== null) {
            DB::table('promo_code')->insert(['id' => 1, 'max_times' => $maxPromoUses, 'used' => 0]);
        }
        [$first, $firstInput] = $this->startWorker(7, 11, $maxPromoUses !== null, $applied);
        [$second, $secondInput] = $this->startWorker(8, $sameProduct ? 11 : 12, $maxPromoUses !== null, $applied);
        $firstRead = $this->awaitEvent($first, 'read');
        $secondRead = $this->awaitEvent($second, 'read');
        $this->assertNotSame($firstRead['thread'], $secondRead['thread']);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 1]);

        foreach ([$firstInput, $secondInput] as $input) {
            $input->write("continue\n");
            $input->close();
        }
        foreach ([$first, $second] as $worker) {
            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
        }
        $results = [$this->awaitEvent($first, 'done'), $this->awaitEvent($second, 'done')];
        $committed = array_values(array_filter($results, static fn (array $result) => isset($result['invoice'])));
        $rejected = array_values(array_filter($results, static fn (array $result) => isset($result['error'])));
        $this->assertCount($expectedOrders, $committed, json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame([0, 0], array_column($results, 'transaction_level'));
        if ($errorMessage !== null) {
            $this->assertCount(1, $rejected);
            $this->assertStringContainsString($errorMessage, $rejected[0]['error']);
            $this->assertDatabaseHas('cart_session', ['uid' => $rejected[0]['uid'], 'cart_data' => self::CART_BEFORE, 'update_time' => 123]);
        }

        $ownerIds = array_column($committed, 'uid');
        sort($ownerIds);
        foreach (['orders', 'invoices', 'host'] as $table) {
            $this->assertSame($ownerIds, DB::table($table)->orderBy('uid')->pluck('uid')->all());
        }
        foreach ($committed as $result) {
            $this->assertDatabaseHas('cart_session', ['uid' => $result['uid'], 'cart_data' => self::CART_AFTER]);
            $this->assertDatabaseHas('orders', ['uid' => $result['uid'], 'promo_code' => $applied ? 'FIXTURE2' : '']);
            $this->assertDatabaseHas('host', ['uid' => $result['uid'], 'promoid' => $applied ? 1 : 0]);
        }
        $this->assertDatabaseCount('host_config_options', $expectedOrders);
        $this->assertDatabaseCount('customfieldsvalues', $expectedOrders);
        $this->assertDatabaseCount('invoice_items', $expectedOrders * ($applied ? 2 : 1));
        $this->assertDatabaseCount('activity_log', $expectedOrders);
        foreach ([11, 12] as $product) {
            $sold = DB::table('host')->where('productid', $product)->count();
            $this->assertDatabaseHas('products', ['id' => $product, ($supplier && $product === 11 ? 'upstream_qty' : 'qty') => 1 - $sold]);
        }
        if ($maxPromoUses !== null) {
            $this->assertDatabaseHas('promo_code', ['id' => 1, 'used' => $applied ? $expectedOrders : 0]);
        }
    }

    private function startWorker(int $uid, int $product, bool $includePromo, bool $applied): array
    {
        $input = new InputStream();
        $input->write(json_encode([
            'connection' => $this->connection, 'uid' => $uid, 'product' => $product,
            'include_promo' => $includePromo, 'applied' => $applied,
        ], JSON_THROW_ON_ERROR)."\n");
        $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/checkout_order_mysql_worker.php')], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ], $input, 20);
        $this->workers[] = $worker;
        $worker->start();

        return [$worker, $input];
    }

    private function awaitEvent(Process $worker, string $event): array
    {
        $deadline = microtime(true) + 6;
        do {
            foreach (explode("\n", $worker->getOutput()) as $line) {
                $message = json_decode($line, true);
                if (($message['event'] ?? null) === $event) {
                    return $message;
                }
            }
            usleep(20_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Worker did not emit '.$event.'. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->integer('qty');
            $table->boolean('stock_control');
            $table->boolean('upstream_stock_control')->default(false);
            $table->integer('upstream_qty')->default(0);
            $table->string('name');
            $table->string('host')->default('{"prefix":"","rule":[],"show":0}');
            $table->string('api_type')->default('normal');
            $table->string('auto_setup')->default('');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->id();
            $table->integer('max_times');
            $table->integer('used');
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $field) {
                $table->integer($field);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoiceid', 'create_time', 'update_time'] as $field) {
                $table->integer($field);
            }
            foreach (['ordernum', 'status', 'payment', 'promo_code', 'promo_type'] as $field) {
                $table->string($field)->default('');
            }
            $table->decimal('amount', 10, 2);
            $table->decimal('promo_value', 10, 2)->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'productid', 'orderid', 'serverid', 'promoid'] as $field) {
                $table->integer($field);
            }
            foreach (['billingcycle', 'domain', 'password', 'payment'] as $field) {
                $table->string($field);
            }
            $table->decimal('firstpaymentamount', 10, 2);
            $table->decimal('amount', 10, 2);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->id();
            foreach (['uid', 'invoice_id', 'rel_id'] as $field) {
                $table->integer($field);
            }
            $table->string('type');
            $table->decimal('amount', 10, 2);
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->id();
            $table->integer('relid');
            $table->integer('fieldid');
            $table->integer('create_time');
            $table->string('value');
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->integer('uid')->primary();
            $table->text('cart_data');
            $table->integer('update_time');
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->string($field);
            }
        });
    }
}
