<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Services\Cart\CheckoutLinePricing;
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
        if ($socket) {
            $socket = realpath($socket);
            $this->assertIsString($socket);
            $this->assertStringNotContainsString(';', $socket);
            $this->assertSame('socket', filetype($socket));
            $server = ['unix_socket' => $socket];
            $dsn = 'unix_socket='.$socket;
            $user = getenv('ZJMF_INSTALL_TEST_MYSQL_USER') ?: 'root';
            $password = getenv('ZJMF_INSTALL_TEST_MYSQL_PASSWORD') ?: '';
        } elseif (getenv('ZJMF_TEST_MYSQL') === '1') {
            $server = ['host' => config('database.connections.mysql.host'), 'port' => config('database.connections.mysql.port')];
            $dsn = 'host='.$server['host'].';port='.$server['port'];
            $user = config('database.connections.mysql.username');
            $password = config('database.connections.mysql.password');
        } else {
            $this->markTestSkipped('Run scripts/test-mysql57.sh or set a disposable MySQL 5.7 socket.');
        }
        $mysql = new PDO('mysql:'.$dsn.';charset=utf8mb4', $user, $password);
        $this->assertStringStartsWith('5.7.', $mysql->query('SELECT VERSION()')->fetchColumn());
        $database = 'zjmf_test_'.bin2hex(random_bytes(12));
        $connection = 'admin_add_order_mysql';
        $original = config('database.default');
        $mysql->exec('CREATE DATABASE '.$database.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        try {
            config([
                'database.default' => $connection,
                'database.connections.'.$connection => [
                    'driver' => 'mysql', 'database' => $database,
                    'username' => $user, 'password' => $password, 'charset' => 'utf8mb4',
                    'collation' => 'utf8mb4_unicode_ci', 'prefix' => 'shd_', 'strict' => true,
                    'modes' => ['STRICT_TRANS_TABLES', 'ONLY_FULL_GROUP_BY', 'NO_ENGINE_SUBSTITUTION'],
                ] + $server,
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
            $this->exerciseCachedSupplierStock();
            $this->exerciseAddOrder();
            $this->exerciseDiscountedInvoice();
            $this->exercisePromotionPrices();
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

    private function exerciseCachedSupplierStock(): void
    {
        $product = DB::table('products')->where('id', 11);
        $stock = ['api_type' => 'zjmf_api', 'upstream_stock_control' => 1, 'upstream_qty' => 1, 'stock_control' => 1, 'qty' => 5];
        $original = (array) $product->first(array_keys($stock));
        $product->update($stock);

        $line = ['pid' => 11, 'billingcycle' => 'fourly', 'qty' => 1];
        $order = ['uid' => 7, 'payment' => 'FixturePay', 'status' => 'Pending', 'admingenerateinvoice' => 1];
        foreach ([[array_replace($line, ['qty' => 2])], [$line, $line]] as $lines) {
            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', $order + ['ops' => $lines])
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '产品Fixture four year product库存不足');
        }

        foreach (['orders', 'invoices', 'host'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertDatabaseHas('products', ['id' => 11] + $stock);
        $product->update($original);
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
    private function exerciseDiscountedInvoice(): void
    {
        DB::table('clients')->where('id', 7)->update(['groupid' => 678]);
        DB::table('products')->where('id', 11)->update([
            'api_type' => 'zjmf_api', 'upstream_pid' => 801, 'upstream_version' => 0,
            'upstream_price_type' => 'percent', 'upstream_price_value' => '200.00',
        ]);
        DB::table('user_products')->insert(['pid' => 11, 'gid' => 789]);
        DB::table('user_product_bates')->insert(['type' => 1, 'bates' => '50.00', 'products' => 789, 'user' => 678]);
        DB::table('product_config_options')->where('id', 41)->update(['is_rebate' => 1, 'is_discount' => 1]);
        DB::table('pricing')->where('currency', 2)->whereIn('relid', [11, 51])->update(['fourly' => '0.03', 'foursetupfee' => '0.00']);
        $promotion = ['code' => 'CENTS', 'type' => 'percent', 'value' => '50.00', 'one_time' => 1, 'recurring' => 1,
            'cycles' => '', 'appliesto' => '', 'requires' => '', 'upgrade_config' => '', 'notes' => ''];
        $promotionId = DB::table('promo_code')->insertGetId($promotion);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/get_total', [
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['fourly'], 'qty' => [2], 'configoption' => [[41 => 51]], 'code' => 'CENTS',
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('subtotal', '0.12')
            ->assertJsonPath('saleproducts', '0.06')->assertJsonPath('discount', '0.01')->assertJsonPath('total', '0.05')
            ->assertJsonPath('products.0.product_price_total_recurring', '0.02');

        $checkout = new CheckoutLinePricing();
        $line = $checkout->calculate((array) DB::table('products')->find(11), ['fourly' => '0.03', 'foursetupfee' => '0.00'], 'fourly', 2, 7, [41 => 51]);
        $oneTimeApplied = false;
        $frontPromo = $checkout->promotion($line, $promotion + ['is_discount' => 1], 11, 'fourly', $oneTimeApplied);
        $this->assertSame('0.03', $line['sale_total']);
        $this->assertSame(['amount' => '0.01', 'recurring' => '0.02'], $frontPromo);

        $saved = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', [
            'uid' => 7, 'payment' => 'FixturePay', 'status' => 'Pending', 'admingenerateinvoice' => 1, 'promo_code' => 'CENTS',
            'ops' => [['pid' => 11, 'billingcycle' => 'fourly', 'qty' => 2, 'configoptions' => [41 => 51]]],
        ])->assertOk();
        $this->assertSame(200, $saved->json('status'), (string) $saved->json('msg'));
        $order = DB::table('orders')->find($saved->json('data.orderid'));
        $invoice = DB::table('invoices')->find($order->invoiceid);
        $hosts = DB::table('host')->where('orderid', $order->id)->orderBy('id')->get();
        $this->assertSame('0.05', $order->amount);
        $this->assertSame('0.05', $invoice->subtotal);
        $this->assertSame('0.05', $invoice->total);
        $this->assertSame('0.05', DB::table('invoice_items')->where('invoice_id', $invoice->id)->sum('amount'));
        $this->assertSame(['0.02', '0.03'], $hosts->pluck('firstpaymentamount')->all());
        $this->assertSame(['0.02', '0.03'], $hosts->pluck('amount')->all());
        $this->assertSame(1, DB::table('promo_code')->where('id', $promotionId)->value('used'));
    }

    private function exercisePromotionPrices(): void
    {
        DB::table('clients')->where('id', 7)->update(['groupid' => 0]);
        DB::table('pricing')->where('currency', 2)->where('relid', 11)->where('type', 'product')
            ->update(['fourly' => '100.00', 'foursetupfee' => '15.00']);

        foreach ([
            ['fixed', '20.00', '95.00', '80.00', 1],
            ['override', '120.00', '115.00', '100.00', 0],
            ['override', '80.00', '80.00', '80.00', 1],
        ] as $index => [$type, $value, $first, $renewal, $used]) {
            $code = 'PROMO-'.$index;
            $promotion = DB::table('promo_code')->insertGetId([
                'code' => $code, 'type' => $type, 'value' => $value, 'recurring' => 1,
                'cycles' => '', 'appliesto' => '', 'requires' => '', 'upgrade_config' => '', 'notes' => '',
            ]);
            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/get_total', [
                'uid' => 7, 'pid' => [11], 'billingcycle' => ['fourly'], 'qty' => [1], 'code' => $code,
            ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('total', $first)
                ->assertJsonPath('products.0.product_price_total_recurring', $renewal);

            $saved = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/order/create', [
                'uid' => 7, 'payment' => 'FixturePay', 'status' => 'Pending', 'admingenerateinvoice' => 1, 'promo_code' => $code,
                'ops' => [['pid' => 11, 'billingcycle' => 'fourly', 'qty' => 1]],
            ])->assertOk();
            $this->assertSame(200, $saved->json('status'), (string) $saved->json('msg'));
            $order = DB::table('orders')->find($saved->json('data.orderid'));
            $host = DB::table('host')->where('orderid', $order->id)->sole();
            $this->assertSame($first, $order->amount);
            $this->assertSame($first, $host->firstpaymentamount);
            $this->assertSame($renewal, $host->amount);
            $this->assertSame($used ? $promotion : 0, $host->promoid);
            $this->assertSame($used, DB::table('promo_code')->where('id', $promotion)->value('used'));
            $this->assertSame($first, DB::table('invoices')->where('id', $order->invoiceid)->value('total'));
            $this->assertSame($first, DB::table('invoice_items')->where('invoice_id', $order->invoiceid)->sum('amount'));
        }
    }

}
