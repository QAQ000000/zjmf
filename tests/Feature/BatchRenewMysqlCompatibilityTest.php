<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsServicesController;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class BatchRenewMysqlCompatibilityTest extends TestCase
{
    public function test_pricing_and_zero_price_renewal_with_legacy_mysql_schema(): void
    {
        $this->withLegacySchema(function (): void {
            Queue::fake();
            $this->exerciseZeroPriceBatch();
            $this->exerciseUpgradePricing();
        });
    }

    public function test_concurrent_single_and_batch_replacements_refund_only_once(): void
    {
        $this->withLegacySchema(function (PDO $mysql, array $connection): void {
            DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '30.00', 'defaultgateway' => 'balance']);
            DB::table('products')->insert([
                'id' => 11, 'name' => 'Monthly host fixture', 'pay_method' => 'prepayment',
                'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
            ]);
            DB::table('host')->insert([
                'id' => 21, 'uid' => 7, 'productid' => 11, 'domain' => 'host.example.test', 'domainstatus' => 'Active',
                'billingcycle' => 'monthly', 'amount' => '10.00', 'payment' => 'balance', 'nextduedate' => strtotime('+3 days'),
            ]);
            DB::table('invoices')->insert([
                'id' => 71, 'uid' => 7, 'type' => 'renew', 'status' => 'Unpaid',
                'subtotal' => '10.00', 'credit' => '1.25', 'total' => '8.75',
            ]);
            DB::table('invoice_items')->insert(['id' => 91, 'invoice_id' => 71, 'uid' => 7, 'type' => 'renew', 'rel_id' => 21]);
            DB::table('renew_cycle')->insert(['relid' => 91, 'uid' => 7, 'new_cycle' => 'monthly']);

            $workers = [];
            try {
                DB::transaction(function () use ($mysql, $connection, &$workers): void {
                    DB::table('clients')->where('id', 7)->lockForUpdate()->first();
                    foreach (['single', 'batch'] as $mode) {
                        $worker = $this->startReplacementWorker($connection, $mode);
                        $workers[] = $worker;
                        $this->assertWaitingForCustomer($mysql, $worker);
                    }
                });

                $results = [];
                foreach ($workers as $worker) {
                    $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                    $result = json_decode(explode("\n", $worker->getOutput())[1], true, flags: JSON_THROW_ON_ERROR);
                    $this->assertSame(0, $result['transaction_level']);
                    $results[$result['status']] = $result;
                }
                $this->assertArrayHasKey(200, $results, json_encode($results));
                $this->assertSame('续费账单已变化，请刷新后重试', $results[400]['msg'] ?? null);
            } finally {
                foreach ($workers as $worker) {
                    $worker->stop(0.2);
                }
            }

            $this->assertDatabaseMissing('invoices', ['id' => 71]);
            $invoice = DB::table('invoices')->sole();
            $this->assertSame('Unpaid', $invoice->status);
            $this->assertSame($invoice->id, $results[200]['data']['invoice_id']);
            $item = DB::table('invoice_items')->sole();
            $this->assertSame($invoice->id, $item->invoice_id);
            $this->assertSame($item->id, DB::table('renew_cycle')->sole()->relid);
            $this->assertSame('31.25', DB::table('clients')->find(7)->credit);
            $refund = DB::table('credit')->sole();
            $this->assertSame($invoice->id, $refund->relid);
            $this->assertSame('1.25', $refund->amount);
            $this->assertSame('31.25', $refund->balance);
        });
    }

    private function withLegacySchema(callable $test): void
    {
        $socket = getenv('ZJMF_BILLING_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_BILLING_TEST_MYSQL_SOCKET to a disposable MySQL 5.7 instance.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $user = getenv('ZJMF_BILLING_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_BILLING_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_batch_renew_'.bin2hex(random_bytes(8));
        $connection = 'batch_renew_mysql';
        $original = config('database.default');
        $mysql->exec('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        try {
            $databaseConfig = [
                'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
            ];
            config(['database.default' => $connection, 'database.connections.'.$connection => $databaseConfig]);
            $mysql->exec('USE '.$database);
            $dump = $mysql->query(file_get_contents(database_path('legacy/mysql-schema.sql')));
            while ($dump->nextRowset()) {
                // Consume all results so PDO checks errors from every statement.
            }
            $dump->closeCursor();
            (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();

            $test($mysql, $databaseConfig);
        } finally {
            DB::purge($connection);
            config(['database.default' => $original]);
            $mysql->exec('DROP DATABASE '.$database);
        }
    }

    private function startReplacementWorker(array $connection, string $mode): Process
    {
        $input = json_encode(['connection' => $connection, 'mode' => $mode], JSON_THROW_ON_ERROR);
        $worker = new Process([PHP_BINARY, base_path('tests/Fixtures/renew_replacement_mysql_worker.php')], base_path(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        ], $input."\n", 25);
        $worker->start();

        return $worker;
    }

    private function assertWaitingForCustomer(PDO $mysql, Process $worker): void
    {
        $deadline = microtime(true) + 8;
        $query = $mysql->prepare(
            "SELECT trx_query FROM information_schema.innodb_trx WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT'"
        );
        do {
            $header = json_decode(explode("\n", $worker->getOutput())[0], true);
            if (isset($header['thread'])) {
                $query->execute([$header['thread']]);
                $statement = $query->fetchColumn();
                $query->closeCursor();
                if (is_string($statement)) {
                    $this->assertStringContainsString('`shd_clients`', $statement);
                    $this->assertStringContainsString('for update', strtolower($statement));
                    return;
                }
            }
            usleep(100_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        $this->fail('Renewal worker did not wait for the customer lock. '.$worker->getErrorOutput().' '.$worker->getOutput());
    }

    private function exerciseZeroPriceBatch(): void
    {
        DB::table('configuration')->updateOrInsert(
            ['setting' => 'shd_allow_email_send_queue'], ['value' => '1'],
        );
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'defaultgateway' => 'balance']);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Monthly host fixture', 'type' => 'other', 'api_type' => 'normal',
            'pay_method' => 'prepayment', 'pay_type' => '{"pay_type":"recurring"}',
        ]);
        $due = strtotime('+3 days', strtotime('today'));
        foreach ([21, 22] as $id) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => 7, 'productid' => 11, 'domain' => 'host'.$id.'.example.test',
                'billingcycle' => 'monthly', 'domainstatus' => 'Active', 'amount' => '0.00',
                'payment' => 'balance', 'nextduedate' => $due, 'nextinvoicedate' => $due,
            ]);
        }

        // Keep the real route and middleware while avoiding dashboard setup.
        $controller = (new \ReflectionClass(ClientsServicesController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(ClientsServicesController::class, $controller);
        $this->withoutExceptionHandling();

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/host_batch_renew', [
            'uid' => 7, 'host_ids' => [21, 22], 'amount' => [], 'cycles' => [21 => 'monthly'],
        ])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame([$due, $due], DB::table('host')->orderBy('id')->pluck('nextduedate')->map(fn ($value) => (int) $value)->all());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/clients_services/host_batch_renew', [
            'uid' => 7, 'host_ids' => [21, 22, 21], 'amount' => [],
            'cycles' => [21 => 'monthly', 22 => 'monthly'],
        ])->assertOk()->assertJsonPath('status', 1001)->assertJsonPath('data.invoice_id', 0);

        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('renew_cycle')->count());
        $nextDue = strtotime('+1 month', $due);
        foreach ([21, 22] as $id) {
            $host = DB::table('host')->find($id);
            $this->assertSame($nextDue, (int) $host->nextduedate);
            $this->assertSame($nextDue, (int) $host->nextinvoicedate);
            $this->assertSame('0.00', $host->amount);
            $this->assertSame(1, DB::table('activity_log')->where('type_data_id', $id)
                ->where('description', 'like', '%产品续费成功%')->count());
            $this->assertSame(1, DB::table('activity_log')->where('type_data_id', $id)
                ->where('description', 'like', '%续费成功 - User ID:%')->count());
            $this->assertSame(0, DB::table('activity_log')->where('type_data_id', $id)
                ->where('description', 'like', '%Invoice ID:%')->count());
        }
    }
    private function exerciseUpgradePricing(): void
    {
        DB::table('product_config_groups')->insert(['id' => 31, 'name' => 'Fixture options']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 31]);
        DB::table('product_config_options')->insert([
            'id' => 41, 'gid' => 31, 'option_type' => 1, 'option_name' => 'Memory', 'upgrade' => 1,
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 51, 'config_id' => 41, 'option_name' => '8 GB'],
            ['id' => 52, 'config_id' => 41, 'option_name' => '16 GB'],
        ]);
        DB::table('host_config_options')->insert(['relid' => 21, 'configid' => 41, 'optionid' => 51, 'qty' => 0]);
        DB::table('host')->where('id', 21)->update(['regdate' => strtotime('-10 days')]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '10.00'],
            ['type' => 'configoptions', 'relid' => 52, 'currency' => 1, 'monthly' => '5.00'],
        ]);

        $upgrade = new Upgrade();
        $quote = $upgrade->upgradeConfigCommon(21, [41 => 52], 1, admin: true);
        $this->assertSame(200, $quote['status'], json_encode($quote));
        $this->assertSame('Memory', $quote['data']['alloption'][0]['option_name']);
        $this->assertSame('8 GB', $quote['data']['alloption'][0]['old_suboption_name']);
        $this->assertSame('16 GB', $quote['data']['alloption'][0]['suboption_name']);
        $this->assertEquals(5, $quote['data']['alloption'][0]['upgrade_item']['recurring_change']);

        DB::table('pricing')->delete();
        $invalid = $upgrade->upgradeConfigCommon(21, [41 => 52], 1, admin: true);
        $this->assertSame(400, $invalid['status']);
        DB::table('host')->where('id', 21)->update(['billingcycle' => 'free']);
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"free"}']);
        $free = $upgrade->upgradeConfigCommon(21, [41 => 52], 1, admin: true);
        $this->assertSame(200, $free['status'], json_encode($free));
        $this->assertSame('0.00', $free['data']['total']);
        $this->assertDatabaseHas('host_config_options', ['relid' => 21, 'optionid' => 51]);
    }

}
