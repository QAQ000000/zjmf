<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Services\Logic\Invoices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PDO;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminAddOrderMysqlContractTest extends TestCase
{
    public function test_currency_cycle_quote_and_persisted_order_agree_with_legacy_mysql_schema(): void
    {
        $socket = getenv('ZJMF_INSTALL_TEST_MYSQL_SOCKET');
        if (!$socket) {
            $this->markTestSkipped('Set ZJMF_INSTALL_TEST_MYSQL_SOCKET to a disposable MySQL 5.7 instance.');
        }
        $socket = realpath($socket);
        $this->assertIsString($socket);
        $this->assertStringNotContainsString(';', $socket);
        $this->assertSame('socket', filetype($socket));
        $user = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        $mysql = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', $user, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_admin_add_order_'.bin2hex(random_bytes(8));
        $connection = 'admin_add_order_mysql';
        $original = config('database.default');
        $mysql->exec('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'unix_socket' => $socket, 'database' => $database,
                    'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
                ],
            ]);
            $mysql->exec('USE '.$database);
            $dump = $mysql->query(file_get_contents(database_path('legacy/mysql-schema.sql')));
            while ($dump->nextRowset()) {
                // Consume all results so PDO checks errors from every statement.
            }
            $dump->closeCursor();
            foreach (glob(database_path('migrations/*.php')) as $migration) {
                (require $migration)->up();
            }

            Queue::fake();
            $this->seedOrderCatalogue();
            $this->bindOrderController();
            $this->exerciseAddOrder();
        } finally {
            DB::purge($connection);
            config(['database.default' => $original]);
            $mysql->exec('DROP DATABASE '.$database);
        }
    }

    private function bindOrderController(): void
    {
        // Run real admin middleware and the nested cart controller.
        $controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(OrderController::class, 'allowSystem'))
            ->setValue($controller, config('allow_system'));
        $controller->lang = get_system_langs();
        $this->app->instance(OrderController::class, $controller);
        $this->withoutExceptionHandling();
        $this->assertSame(1, (int) (\App\Support\AdminRequestRecord::read(1)['user_status'] ?? 0));
    }

    private function seedOrderCatalogue(): void
    {
        foreach ([
            'domain' => 'http://127.0.0.1:1',
            'shd_allow_email_send_queue' => '1',
            'shd_allow_sms_send_queue' => '1',
            'shd_allow_auto_create_queue' => '1',
        ] as $setting => $value) {
            DB::table('configuration')->updateOrInsert(['setting' => $setting], ['value' => $value]);
        }
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('clients')->insert([
            ['id' => 7, 'currency' => 2],
            ['id' => 8, 'currency' => 99],
        ]);
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'rate' => 1]);
        DB::table('plugin')->insert([
            'id' => 411, 'name' => 'FixturePay', 'title' => 'Fixture gateway',
            'status' => 1, 'module' => 'gateways',
        ]);
        DB::table('product_groups')->insert(['id' => 21, 'name' => 'Fixture group']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 21, 'name' => 'Fixture four year product', 'type' => 'legacy-fixture',
            'pay_method' => 'prepayment', 'pay_type' => '{"pay_type":"recurring","pay_hour_cycle":6}',
            'host' => 'invalid JSON', 'password' => '{}',
        ]);
        DB::table('product_config_groups')->insert(['id' => 31, 'name' => 'Options']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 31]);
        DB::table('product_config_options')->insert(['id' => 41, 'gid' => 31, 'option_type' => 1, 'option_name' => 'Memory']);
        DB::table('product_config_options_sub')->insert(['id' => 51, 'config_id' => 41, 'option_name' => '16 GB']);
        $unavailable = array_fill_keys(array_keys(config('price_type')), -1);
        DB::table('pricing')->insert([
            $this->pricing($unavailable, 'product', 11, 1, ['monthly' => 10]),
            $this->pricing($unavailable, 'product', 11, 2, ['hour' => 4, 'fourly' => 48, 'foursetupfee' => '1.25']),
            $this->pricing($unavailable, 'configoptions', 51, 2, ['fourly' => 5]),
            $this->pricing($unavailable, 'configoptions', 51, 1, ['monthly' => 2, 'fourly' => 99]),
        ]);
    }

    private function pricing(array $unavailable, string $type, int $id, int $currency, array $price): array
    {
        return ['type' => $type, 'relid' => $id, 'currency' => $currency]
            + array_replace($unavailable, ['foursetupfee' => 0], $price);
    }

    private function exerciseAddOrder(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/common/get_product_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('client_groups.0.product.0.type', null);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page?flag=1&pid=11')->assertOk()->assertJsonMissingPath('status')
            ->assertJsonPath('data.product.cycle.0.value', 'monthly');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page?flag=1&pid=11&uid=7')->assertOk()
            ->assertJsonPath('data.product.cycle.0.value', 'hour')
            ->assertJsonPath('data.product.cycle.1.value', 'fourly');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/orders/set_config?pid=11&uid=7&billingcycle=fourly')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('product.child.2.8.billingcycle', 'fourly')
            ->assertJsonPath('option.0.child.0.child.2.fee', '5.00');
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/orders/set_config?pid=11&uid=7&billingcycle=monthly')->assertOk()
            ->assertJsonPath('status', 400);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page?flag=1&pid=11&uid=8')->assertOk()->assertJsonPath('status', 400);

        $quote = [
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['fourly'], 'qty' => [1],
            'configoption' => [[41 => 51]],
        ];
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/get_total', $quote)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('currency.code', 'USD')->assertJsonPath('total', '54.25');
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/get_total', $quote + ['price_override' => [0], 'price_override_renew' => [0]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', '0.00')
            ->assertJsonPath('products.0.product_price_total_recurring', '0.00');

        $order = [
            'uid' => 7, 'payment' => 'FixturePay', 'status' => 'Pending',
            'admingenerateinvoice' => 1,
            'ops' => [['pid' => 11, 'billingcycle' => 'fourly', 'qty' => 1, 'configoptions' => [41 => 51]]],
        ];
        $saved = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', $order)->assertOk();
        $this->assertSame(200, $saved->json('status'), (string) $saved->json('msg'));
        $id = $saved->json('data.orderid');
        $invoice = DB::table('orders')->where('id', $id)->value('invoiceid');
        $host = DB::table('host')->where('orderid', $id)->first();
        $this->assertSame('fourly', $host->billingcycle);
        $this->assertSame('54.25', $host->firstpaymentamount);
        $this->assertSame('53.00', $host->amount);
        $this->assertNotSame('', $host->domain);
        $this->assertSame('54.25', DB::table('invoices')->where('id', $invoice)->value('total'));
        $this->assertSame(51, DB::table('host_config_options')->where('relid', $host->id)->value('optionid'));

        $paidAt = strtotime('2026-12-04 09:15:00');
        DB::table('invoices')->where('id', $invoice)->update(['status' => 'Paid', 'paid_time' => $paidAt]);
        $this->assertTrue((new Invoices())->processPaidInvoiceFinal($invoice, false));
        $host = DB::table('host')->find($host->id);
        $this->assertSame($paidAt, $host->regdate);
        $this->assertSame(strtotime('+4 years', $paidAt), $host->nextduedate);
        $this->assertSame($host->nextduedate, $host->nextinvoicedate);

        $order['ops'][0]['interior_price'] = $order['ops'][0]['interior_price_renew'] = 0;
        $order['admingenerateinvoice'] = 0;
        $zero = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', $order)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('0.00', DB::table('orders')->where('id', $zero->json('data.orderid'))->value('amount'));
        $this->assertSame('0.00', DB::table('host')->where('orderid', $zero->json('data.orderid'))->value('amount'));

        $order['ops'][0]['billingcycle'] = 'monthly';
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', $order)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(2, DB::table('orders')->count());
    }
}
