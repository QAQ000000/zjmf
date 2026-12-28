<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class DcimAddOnMysqlConcurrencyTest extends TestCase
{
    private const CONNECTION = 'dcim_add_on_mysql_test';

    private ?PDO $admin = null;

    private ?string $database = null;

    private array $connection = [];

    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $socket = getenv('ZJMF_DCIM_ADD_ON_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_DCIM_ADD_ON_TEST_MYSQL_SOCKET to opt in to disposable MySQL tests.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));

        $user = getenv('ZJMF_DCIM_ADD_ON_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_DCIM_ADD_ON_TEST_MYSQL_PASSWORD');
        $password = $password === false ? '' : $password;
        $this->admin = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $database = 'zjmf_dcim_test_'.bin2hex(random_bytes(8));
        $this->admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->database = $database;
        $this->connection = [
            'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
            'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => false,
        ];
        config(['database.default' => self::CONNECTION, 'database.connections.'.self::CONNECTION => $this->connection]);
        $this->createTables();

        DB::table('configuration')->updateOrInsert(['setting' => 'cookie_clientarea_nmae'], ['value' => 'dcim_mysql_test']);
        DB::table('configuration')->updateOrInsert(['setting' => 'second_verify_action_home'], ['value' => '']);
        DB::table('products')->insert(['id' => 21, 'name' => 'Fixture DCIM', 'type' => 'dcim', 'api_type' => 'normal', 'config_option1' => 'rent']);
        DB::table('servers')->insert(['id' => 4, 'server_type' => 'dcim']);
        DB::table('dcim_servers')->insert(['serverid' => 4, 'auth' => '{"reinstall":"on"}']);
        foreach ([7 => 11, 8 => 12] as $uid => $hostId) {
            DB::table('clients')->insert(['id' => $uid, 'status' => 1, 'defaultgateway' => 'fixture']);
            DB::table('host')->insert([
                'id' => $hostId, 'uid' => $uid, 'productid' => 21, 'serverid' => 4, 'dcimid' => 80 + $hostId,
                'domainstatus' => 'Active', 'bwlimit' => 100,
            ]);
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

    public static function stockCases(): iterable
    {
        yield 'last unit through two Home requests' => [1, 'home', [200, 400]];
        yield 'last unit shared by Home and OpenAPI' => [1, 'openapi', [200, 400]];
        yield 'unlimited units shared by Home and OpenAPI' => [0, 'openapi', [200, 200]];
    }

    #[DataProvider('stockCases')]
    public function test_concurrent_flow_packet_orders_share_inventory(int $stock, string $secondEntry, array $expected): void
    {
        DB::table('dcim_flow_packet')->insert([
            'id' => 6, 'name' => '25 GB', 'capacity' => 25, 'price' => '12.50', 'allow_products' => '21',
            'status' => 1, 'stock' => $stock, 'sale_times' => 0,
        ]);
        $results = DB::transaction(function () use ($stock, $secondEntry): array {
            DB::table('dcim_flow_packet')->where('id', 6)->lockForUpdate()->first();
            $first = $this->startWorker('home', ['uid' => 7, 'host_id' => 11]);
            $second = $this->startWorker($secondEntry, ['uid' => 8, 'host_id' => 12]);
            $threads = $this->workerThreads($first, $second);
            if ($stock > 0) {
                foreach ([$first, $second] as $index => $worker) {
                    $this->awaitContentionOrExit($worker, $threads[$index]);
                }
            }

            return [$first, $second];
        });

        $responses = array_map($this->finishWorker(...), $results);
        $this->assertSame([200, 200], array_column($responses, 'http'), json_encode($responses));
        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame($expected, $statuses, json_encode($responses));

        $invoices = array_column(array_filter($responses, static fn (array $result): bool => $result['status'] === 200), 'invoice_id');
        sort($invoices);
        foreach (['invoices' => 'id', 'invoice_items' => 'invoice_id', 'orders' => 'invoiceid', 'dcim_buy_record' => 'invoiceid'] as $table => $key) {
            $this->assertSame($invoices, DB::table($table)->orderBy($key)->pluck($key)->all(), $table);
        }
        $this->assertDatabaseCount('activity_log', count($invoices));
        if ($stock > 0) {
            $this->assertDatabaseHas('dcim_flow_packet', ['id' => 6, 'sale_times' => 1]);
            $this->assertDatabaseHas('dcim_buy_record', ['invoiceid' => $invoices[0], 'status' => 0, 'stock_reserved' => 1]);
        }
    }

    public function test_concurrent_paid_workers_create_and_pay_one_upstream_invoice(): void
    {
        $this->seedInvoice('Paid', true);
        $workers = DB::transaction(function (): array {
            DB::table('dcim_buy_record')->where('id', 41)->lockForUpdate()->first();
            $first = $this->startWorker('deliver', ['invoice_id' => 31]);
            $second = $this->startWorker('deliver', ['invoice_id' => 31]);
            // The invoice advisory lock admits just one worker to the purchase row lock.
            $waiting = 0;
            foreach ($this->workerThreads($first, $second) as $index => $thread) {
                $waiting += (int) ($this->awaitContentionOrExit([$first, $second][$index], $thread) !== null);
            }
            $this->assertSame(1, $waiting);

            return [$first, $second];
        });

        $results = array_map($this->finishWorker(...), $workers);
        $this->assertSame(1, array_sum(array_column($results, 'busy')));
        $calls = array_merge(...array_column($results, 'calls'));
        $this->assertSame([
            ['operation' => 'buy', 'data' => ['id' => 91]],
            ['operation' => 'pay', 'data' => ['invoiceid' => 501, 'use_credit' => 1]],
        ], $calls);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'status' => 1, 'delivery_status' => 'delivered', 'upstream_invoice_id' => 501]);
    }

    public function test_concurrent_reinstall_orders_return_the_same_invoice(): void
    {
        DB::table('dcim_servers')->where('serverid', 4)->update([
            'buy_times' => 1, 'reinstall_times' => 1, 'reinstall_price' => '9.50',
        ]);
        DB::table('host')->where('id', 11)->update(['reinstall_info' => json_encode(['num' => 1, 'date' => date('Y-m-d')])]);
        $workers = DB::transaction(function (): array {
            DB::table('host')->where('id', 11)->lockForUpdate()->first();
            $first = $this->startWorker('reinstall-home', ['uid' => 7, 'host_id' => 11]);
            $second = $this->startWorker('reinstall-openapi', ['uid' => 7, 'host_id' => 11]);
            foreach ($this->workerThreads($first, $second) as $index => $thread) {
                $this->awaitContentionOrExit([$first, $second][$index], $thread);
            }

            return [$first, $second];
        });

        $responses = array_map($this->finishWorker(...), $workers);
        $this->assertSame([200, 200], array_column($responses, 'http'), json_encode($responses));
        $this->assertSame([200, 200], array_column($responses, 'status'), json_encode($responses));
        $this->assertSame($responses[0]['invoice_id'], $responses[1]['invoice_id']);
        $this->assertDatabaseHas('dcim_buy_record', [
            'invoiceid' => $responses[0]['invoice_id'], 'type' => 'reinstall_times', 'capacity' => 1,
        ]);
        foreach (['invoices', 'invoice_items', 'orders', 'dcim_buy_record'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_home_and_openapi_share_the_last_reinstall_allowance(): void
    {
        DB::table('products')->where('id', 21)->update(['type' => 'dcimcloud', 'server_group' => 5]);
        DB::table('servers')->where('id', 4)->update(['server_type' => 'dcimcloud', 'hostname' => 'cloud.example.invalid']);
        DB::table('dcim_servers')->where('serverid', 4)->update(['reinstall_times' => 1]);
        DB::table('product_config_links')->insert(['pid' => 21, 'gid' => 20]);
        DB::table('product_config_options')->insert(['id' => 21, 'gid' => 20, 'option_type' => 5, 'option_name' => 'os|Operating system']);
        DB::table('product_config_options_sub')->insert(['id' => 22, 'config_id' => 21, 'option_name' => '92|linux^Fixture Linux']);
        DB::table('product_config_options')->insert(['id' => 23, 'gid' => 20, 'option_type' => 13, 'option_name' => 'system_disk_size|Disk']);
        DB::table('product_config_options_sub')->insert(['id' => 24, 'config_id' => 23, 'option_name' => '40,7|Disk']);
        DB::table('host_config_options')->insert(['relid' => 11, 'configid' => 23, 'optionid' => 24]);
        $workers = DB::transaction(function (): array {
            DB::table('host')->where('id', 11)->lockForUpdate()->first();
            $first = $this->startWorker('reinstall-execute-home', ['uid' => 7, 'host_id' => 11]);
            $second = $this->startWorker('reinstall-execute-openapi', ['uid' => 7, 'host_id' => 11]);
            foreach ($this->workerThreads($first, $second) as $index => $thread) {
                $this->awaitContentionOrExit([$first, $second][$index], $thread);
            }

            return [$first, $second];
        });

        $responses = array_map($this->finishWorker(...), $workers);
        $this->assertSame([200, 200], array_column($responses, 'http'), json_encode($responses));
        $statuses = array_column($responses, 'status');
        sort($statuses);
        $this->assertSame([200, 406], $statuses, json_encode($responses));
        $this->assertSame([
            ['operation' => 'reinstall', 'data' => ['os' => '92', 'format_data_disk' => 1, 'system_disk_size' => 40]],
        ], array_merge(...array_column($responses, 'calls')));
        $this->assertSame(['num' => 1, 'date' => date('Y-m-d')], json_decode(DB::table('host')->where('id', 11)->value('reinstall_info'), true));
        $this->assertDatabaseHas('host_config_options', ['relid' => 11, 'configid' => 21, 'optionid' => 22]);
    }

    public function test_admin_delete_cannot_remove_a_payment_awaiting_the_paid_worker(): void
    {
        $this->seedInvoice('Unpaid');
        DB::table('user')->updateOrInsert(['id' => 1], ['user_login' => 'fixture-admin', 'last_login_time' => time()]);
        $admin = DB::transaction(function (): Process {
            $this->assertSame(1, DB::table('invoices')->where('id', 31)->where('status', 'Unpaid')->update([
                'status' => 'Paid', 'payment_status' => 'Paid', 'paid_time' => time(),
            ]));
            $admin = $this->startWorker('delete', ['record_id' => 41]);
            $thread = $this->awaitEvent($admin, 'started')['thread'];
            $statement = $this->awaitContentionOrExit($admin, $thread);
            $this->assertIsString($statement);
            $this->assertStringContainsString('`shd_invoices`', $statement);

            return $admin;
        });

        $paid = $this->startWorker('deliver', ['invoice_id' => 31]);
        $response = $this->finishWorker($admin);
        $this->finishWorker($paid);

        $this->assertSame(200, $response['http']);
        $this->assertContains($response['status'], [400, 406], json_encode($response));
        $this->assertDatabaseHas('invoices', ['id' => 31, 'status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 31]);
        $this->assertDatabaseHas('orders', ['invoiceid' => 31]);
        $this->assertDatabaseHas('dcim_buy_record', ['id' => 41, 'status' => 1, 'delivery_status' => 'delivered']);
    }

    private function seedInvoice(string $status, bool $upstream = false): void
    {
        if ($upstream) {
            DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://supplier.example.invalid']);
            DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        }
        $type = 'zjmf_reinstall_times';
        DB::table('invoices')->insert([
            'id' => 31, 'uid' => 7, 'type' => $type, 'status' => $status, 'payment_status' => $status,
            'subtotal' => '10.00', 'total' => '10.00', 'paid_time' => $status === 'Paid' ? time() : 0,
        ]);
        DB::table('invoice_items')->insert(['uid' => 7, 'invoice_id' => 31, 'type' => $type, 'rel_id' => 11, 'amount' => '10.00']);
        DB::table('orders')->insert(['uid' => 7, 'invoiceid' => 31, 'status' => 'Pending']);
        DB::table('dcim_buy_record')->insert([
            'id' => 41, 'uid' => 7, 'invoiceid' => 31, 'hostid' => 11, 'type' => 'reinstall_times', 'capacity' => 1,
        ]);
    }

    private function createTables(): void
    {
        $schema = file_get_contents(database_path('legacy/mysql-schema.sql'));
        $tables = [
            'accounts', 'activity_log', 'admin_log', 'clients', 'configuration', 'contacts', 'dcim_buy_record',
            'dcim_flow_packet', 'dcim_servers', 'host', 'host_config_options', 'invoice_items', 'invoices', 'option', 'orders', 'plugin',
            'products', 'product_config_links', 'product_config_options', 'product_config_options_links', 'product_config_options_sub',
            'customfields', 'customfieldsvalues', 'role_user', 'servers', 'user', 'user_token', 'zjmf_finance_api',
        ];
        foreach ($tables as $table) {
            $this->assertSame(1, preg_match('/^CREATE TABLE `shd_'.$table.'` \(.*?^\).*?;/ms', $schema, $definition), $table);
            DB::unprepared($definition[0]);
        }
        $columns = [
            'activity_log' => ['port', 'type_data_id'],
            'clients' => ['second_verify'],
            'host' => ['os_url', 'stream_info'],
            'dcim_servers' => ['is_certifi'], 'invoices' => ['payment_status', 'is_delete'], 'plugin' => ['order'],
            'products' => ['api_type', 'zjmf_api_id', 'location_version', 'upstream_price_type', 'upstream_price_value'],
            'product_config_options' => ['upgrade'],
            'servers' => ['type', 'server_type'],
            'user' => ['all_sale', 'cat_ownerless'], 'zjmf_finance_api' => ['is_resource'],
        ];
        foreach ($columns as $table => $names) {
            foreach ($names as $name) {
                $pattern = '/^ALTER TABLE `shd_'.$table.'`\s+(?:ADD|MODIFY) COLUMN `'.$name.'` .*?;\h*\r?$/m';
                $this->assertSame(1, preg_match($pattern, $schema, $definition), $table.'.'.$name);
                DB::unprepared($definition[0]);
            }
        }

        (require database_path('migrations/2026_11_28_000006_track_dcim_add_on_delivery.php'))->up();
    }

    private function startWorker(string $mode, array $parameters): Process
    {
        $input = new InputStream;
        $input->write(json_encode(['connection' => $this->connection] + $parameters, JSON_THROW_ON_ERROR)."\n");
        $input->close();
        $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/dcim_add_on_mysql_worker.php'), $mode], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'zjmf_test_sentinel',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'SESSION_SERIALIZATION' => 'php',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'ZJMF_ADMIN_PREFIX' => 'admin',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ], $input, 30);
        $this->workers[] = $worker;
        $worker->start();

        return $worker;
    }

    private function workerThreads(Process $first, Process $second): array
    {
        $threads = [$this->awaitEvent($first, 'started')['thread'], $this->awaitEvent($second, 'started')['thread']];
        $this->assertNotSame(...$threads);

        return $threads;
    }

    private function awaitContentionOrExit(Process $worker, int $thread): ?string
    {
        $query = $this->admin->prepare(
            "SELECT trx_query FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'"
        );
        $deadline = microtime(true) + 8;
        do {
            $query->execute([$thread]);
            $statement = $query->fetchColumn();
            $query->closeCursor();
            if (is_string($statement)) {
                return $statement;
            }
            // MySQL 5.7 keeps a short-lived snapshot of INNODB_TRX.
            usleep(150_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        return null;
    }

    private function finishWorker(Process $worker): array
    {
        $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().' '.$worker->getOutput());

        return $this->awaitEvent($worker, 'done');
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
            usleep(20_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Worker did not emit '.$event.'. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }
}
