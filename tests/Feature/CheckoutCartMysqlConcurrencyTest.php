<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CheckoutCartMysqlConcurrencyTest extends TestCase
{
    use ProductEditDatabase;

    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run with scripts/test-mysql57.sh on the isolated MySQL instance.');
        }
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'pricing', 'cart_session', 'host',
            'api_user_product', 'customfields', 'customfieldsvalues', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'orders', 'invoices', 'invoice_items', 'user',
            'plugin', 'hook', 'hook_plugin', 'certifi_person', 'certifi_company', 'activity_log',
            'activity_log_home', 'admin_log', 'affiliates', 'user_product_bates', 'user_products',
            'server_groups', 'servers', 'nav_group', 'nav_group_user', 'host_config_options',
            'accounts', 'credit',
        ]);
        DB::statement('CREATE TABLE options (option_name TEXT, option_value TEXT)');
        DB::statement('CREATE INDEX uid ON cart_session (uid(100))');
        DB::statement('CREATE INDEX uid ON orders (uid)');
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        foreach ([
            'cookie_clientarea_nmae' => 'checkout-mysql-client',
            'domain' => 'http://localhost',
            'shd_allow_email_send_queue' => '1',
            'shd_allow_auto_create_queue' => '1',
            'shd_process_paid_invoice' => '1',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Buyer', 'currency' => 1, 'status' => 1, 'credit' => '30.00']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        foreach ([11, 12, 13] as $id) {
            DB::table('products')->insert([
                'id' => $id, 'name' => 'Test product '.$id, 'qty' => 5, 'stock_control' => 1,
                'type' => 'other', 'api_type' => 'normal', 'auto_setup' => '', 'host' => '{"show":0}',
                'password' => '{"show":0}', 'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
            ]);
            DB::table('pricing')->insert(['type' => 'product', 'relid' => $id, 'currency' => 1, 'monthly' => '10.00', 'msetupfee' => '0.00']);
        }
    }

    protected function tearDown(): void
    {
        try {
            foreach ($this->workers as $worker) {
                $worker->stop(0.2);
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function selections(): iterable
    {
        foreach (['home', 'openapi', 'page'] as $channel) {
            yield $channel.' full' => [$channel, $channel, false];
            yield $channel.' partial' => [$channel, $channel, true];
        }
        yield 'mixed partial' => ['home', 'openapi', true];
    }

    #[DataProvider('selections')]
    public function test_same_cart_is_consumed_once(string $first, string $second, bool $partial): void
    {
        $cart = $this->cart($partial ? [11, 12] : [11]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
        [$firstProcess, $secondProcess] = $this->startRace($first, $second, $partial);
        $this->assertSame($cart, DB::table('cart_session')->where('uid', '7')->value('cart_data'));
        $this->assertDatabaseEmpty('orders');

        $this->release($firstProcess[1]);
        $this->release($secondProcess[1]);
        $results = [$this->workerResult($firstProcess[0]), $this->workerResult($secondProcess[0])];
        $winner = isset($results[0]['data']['invoiceid']) || $results[0]['status'] === 302 ? 0 : 1;
        $success = $results[$winner];
        $invoice = DB::table('invoices')->sole();
        $this->assertSame($first === 'page' ? 302 : 200, $success['status']);
        $this->assertSame($this->rejection([$first, $second][1 - $winner]), $results[1 - $winner]);
        if ($first === 'page') {
            $this->assertStringContainsString('/viewbilling?id='.$invoice->id.'&wakeup=1', $success['location']);
            $this->assertSame('Paid', $invoice->status);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '20.00']);
            $this->assertDatabaseHas('credit', ['uid' => 7, 'amount' => '10.00', 'relid' => $invoice->id]);
            $this->assertDatabaseCount('credit', 1);
            $this->assertDatabaseCount('paid_invoice_dispatches', 1);
        } else {
            $this->assertSame((int) $invoice->id, $success['data']['invoiceid']);
            $this->assertSame('Unpaid', $invoice->status);
            $this->assertSame('10.00', $invoice->total);
            $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '30.00']);
            $this->assertDatabaseEmpty('credit');
        }
        $this->assertSingleOrder($partial ? $this->cart([12]) : '');
    }

    public function test_identical_readd_can_be_purchased_by_a_new_request(): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $this->cart([11]), 'update_time' => 123]);
        $original = (array) DB::table('cart_session')->sole();
        [$first, $oldRequest] = $this->startRace('home', 'openapi', false);
        $firstResult = $this->finish(...$first);
        $this->assertSame(200, $firstResult['status']);

        // Restore byte-for-byte cart data with the same timestamp as the old snapshot.
        DB::table('cart_session')->where('id', $original['id'])->update($original);
        $this->assertSame($this->rejection('openapi'), $this->finish(...$oldRequest));
        $this->assertSingleOrder($this->cart([11]));

        $newRequest = $this->startWorker('openapi', 'c', false, '');
        $this->awaitEvent($newRequest[0], 'read');
        $newResult = $this->finish(...$newRequest);
        $this->assertSame(200, $newResult['status']);
        $this->assertNotSame($firstResult['data']['invoiceid'], $newResult['data']['invoiceid']);
        foreach (['orders', 'invoices', 'host'] as $table) {
            $this->assertDatabaseCount($table, 2);
        }
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 3]);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => '']);
    }

    public static function guestCarts(): iterable
    {
        yield 'no stored row' => [false];
        yield 'empty stored row' => [true];
    }

    #[DataProvider('guestCarts')]
    public function test_guest_cart_is_consumed_once(bool $hasStoredRow): void
    {
        if ($hasStoredRow) {
            DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '']);
        }
        [$first, $second] = $this->startRace('home', 'home', false, $this->cart([11]));
        $this->assertSame(200, $this->finish(...$first)['status']);
        $this->assertSame($this->rejection('home'), $this->finish(...$second));
        $this->assertSingleOrder('');
    }

    public function test_two_customers_cannot_both_purchase_the_last_stock_unit(): void
    {
        DB::table('clients')->insert(['id' => 8, 'username' => 'Second buyer', 'currency' => 1, 'status' => 1]);
        $cart = $this->cart([11]);
        DB::table('cart_session')->insert([['uid' => 7, 'cart_data' => $cart], ['uid' => 8, 'cart_data' => $cart]]);
        DB::table('products')->where('id', 11)->update(['qty' => 1]);
        $first = $this->startWorker('home', 'a', false, '');
        $second = $this->startWorker('home', 'b', false, '', uid: 8);
        $this->assertNotSame($this->awaitEvent($first[0], 'read')['connection'], $this->awaitEvent($second[0], 'read')['connection']);
        $this->release($first[1]);
        $this->release($second[1]);
        $results = [$this->workerResult($first[0]), $this->workerResult($second[0])];
        $winner = $results[0]['status'] === 200 ? 7 : 8;
        $loser = $winner === 7 ? 8 : 7;
        $this->assertSame(200, $results[$winner - 7]['status']);
        $this->assertSame(406, $results[$loser - 7]['status']);
        $this->assertStringContainsString('库存不足', $results[$loser - 7]['msg']);
        foreach (['orders', 'invoices', 'host'] as $table) {
            $this->assertDatabaseCount($table, 1);
            $this->assertDatabaseHas($table, ['uid' => $winner]);
        }
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 0]);
        $this->assertDatabaseHas('cart_session', ['uid' => $winner, 'cart_data' => '']);
        $this->assertDatabaseHas('cart_session', ['uid' => $loser, 'cart_data' => $cart]);
    }

    public static function directChannels(): iterable
    {
        foreach (['home', 'openapi', 'page'] as $channel) {
            yield $channel => [$channel];
        }
    }

    #[DataProvider('directChannels')]
    public function test_direct_purchase_preserves_concurrently_modified_cart_and_guest_cookie(string $channel): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $this->cart([11, 12])]);
        $guest = $this->cart([12]);
        [$worker, $input] = $this->startWorker($channel, 'a', true, $guest, direct: true);
        $this->awaitEvent($worker, 'read');

        // A different connection modifies the original cart while C is being priced.
        DB::table('cart_session')->where('uid', '7')->update(['cart_data' => $this->cart([12, 11, 12]), 'update_time' => 123]);
        $updated = (array) DB::table('cart_session')->sole();
        $result = $this->finish($worker, $input);
        $this->assertSame($channel === 'page' ? 302 : 200, $result['status']);
        $this->assertSame($guest, $this->awaitEvent($worker, 'done')['guest']);
        $this->assertSame($updated, (array) DB::table('cart_session')->sole());
        foreach (['orders', 'invoices', 'host'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseHas('host', ['uid' => 7, 'productid' => 13]);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 5]);
        $this->assertDatabaseHas('products', ['id' => 12, 'qty' => 5]);
        $this->assertDatabaseHas('products', ['id' => 13, 'qty' => 4]);
    }

    private function assertSingleOrder(string $remaining): void
    {
        foreach (['orders', 'invoices', 'host', 'cart_session'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertDatabaseHas('host', ['uid' => 7, 'productid' => 11]);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 4]);
        $this->assertDatabaseHas('products', ['id' => 12, 'qty' => 5]);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => $remaining]);
    }

    private function cart(array $ids): string
    {
        return json_encode(['products' => array_map(static fn (int $id): array => [
            'pid' => $id, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => [],
        ], $ids), 'promo' => ''], JSON_THROW_ON_ERROR);
    }

    private function rejection(string $channel): array
    {
        return match ($channel) {
            'page' => ['status' => 200, 'msg' => '购物车已变更，请刷新后重试'],
            'home' => ['status' => 406, 'msg' => '购物车已变更，请刷新后重试'],
            'openapi' => ['status' => 400, 'msg' => 'Cart has changed. Refresh and try again.'],
        };
    }

    private function startRace(string $first, string $second, bool $partial, string $guest = ''): array
    {
        $workers = [$this->startWorker($first, 'a', $partial, $guest), $this->startWorker($second, 'b', $partial, $guest)];
        $reads = array_map(fn (array $worker): array => $this->awaitEvent($worker[0], 'read'), $workers);
        $this->assertNotSame($reads[0]['connection'], $reads[1]['connection']);
        $this->assertNotSame($reads[0]['session'], $reads[1]['session']);
        $this->assertSame([0, 0], array_column($reads, 'transaction'));

        return $workers;
    }

    private function startWorker(string $channel, string $session, bool $partial, string $guest, bool $direct = false, int $uid = 7): array
    {
        $input = new InputStream();
        $connection = DB::connection()->getConfig();
        $input->write(json_encode(compact('channel', 'session', 'partial', 'guest', 'connection', 'direct', 'uid'), JSON_THROW_ON_ERROR)."\n");
        $process = new Process([
            PHP_BINARY, '-d', 'disable_functions=curl_exec,curl_multi_exec', '-d', 'opcache.enable_cli=0',
            base_path('tests/Fixtures/cart_checkout_mysql_worker.php'),
        ], base_path(), null, $input, 25);
        $this->workers[] = $process;
        $process->start();

        return [$process, $input];
    }

    private function finish(Process $process, InputStream $input): array
    {
        $this->release($input);

        return $this->workerResult($process);
    }

    private function release(InputStream $input): void
    {
        $input->write("continue\n");
        $input->close();
    }

    private function workerResult(Process $process): array
    {
        $this->assertSame(0, $process->wait(), $process->getErrorOutput().$process->getOutput());
        $done = $this->awaitEvent($process, 'done');
        $this->assertSame(0, $done['transaction']);

        return $done['result'];
    }

    private function awaitEvent(Process $process, string $event): array
    {
        $deadline = microtime(true) + 12;
        do {
            foreach (explode("\n", $process->getOutput()) as $line) {
                $message = json_decode($line, true);
                if (($message['event'] ?? null) === $event) {
                    return $message;
                }
            }
            usleep(20_000);
        } while ($process->isRunning() && microtime(true) < $deadline);

        $this->fail('Checkout worker did not report '.$event.'. '.$process->getErrorOutput().$process->getOutput());
    }
}
