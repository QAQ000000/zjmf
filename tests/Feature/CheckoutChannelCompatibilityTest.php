<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Services\Logic\CheckoutHostCreation;
use App\Services\Logic\ClientNotifications;
use App\Services\Logic\Email;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CheckoutChannelCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'run_maping', 'products', 'pricing', 'cart_session', 'host',
            'api_user_product', 'customfields', 'customfieldsvalues', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'orders', 'invoices', 'invoice_items', 'user',
            'plugin', 'hook', 'hook_plugin', 'certifi_person', 'certifi_company', 'activity_log',
            'activity_log_home', 'admin_log', 'affiliates', 'user_product_bates', 'user_products',
            'server_groups', 'servers', 'nav_group', 'nav_group_user', 'host_config_options', 'promo_code',
        ]);
        DB::statement('CREATE TABLE options (option_name TEXT, option_value TEXT)');
        foreach ([
            'cookie_clientarea_nmae' => 'checkout-channel-fixture',
            'shd_allow_email_send_queue' => '1',
            'shd_allow_auto_create_queue' => '1',
        ] as $key => $value) {
            updateConfiguration($key, $value);
        }
        config(['message_template_type' => []]);
        Queue::fake();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Checkout buyer', 'currency' => 1, 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Plan Alpha', 'qty' => 5, 'stock_control' => 1,
            'type' => 'other', 'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '10.25', 'msetupfee' => '1.30']);
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_split_lines_share_product_and_quota_reads_only_within_one_checkout(): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 3, 'upstream_pid' => 18]);
        $calls = 0;
        $callbacks = new \App\Services\Cart\CheckoutCallbacks(
            static function () use (&$calls) {
                $calls++;

                return ['status' => 200, 'data' => ['product' => ['qty' => 2]]];
            }, static fn () => true, static fn () => true, static fn () => null,
        );
        $eligibility = new \App\Services\Cart\CheckoutEligibility();
        DB::enableQueryLog();
        foreach ([7, 8] as $uid) {
            DB::flushQueryLog();
            $error = $eligibility->check($uid, ['products' => array_fill(0, 3, ['pid' => 11, 'qty' => 1])],
                ['phonenumber' => '1'], '', \App\Services\Cart\CheckoutChannel::OpenApi, $callbacks);
            $this->assertSame('Exceeds the amount customers can buy', $error['msg']);
            foreach (['products', 'api_user_product'] as $table) {
                $this->assertCount(1, array_filter(DB::getQueryLog(), static fn ($row) => str_contains($row['query'], $table)));
            }
        }
        $this->assertSame(2, $calls);
        $error = $eligibility->check(7, ['products' => array_fill(0, 3, ['pid' => 11, 'qty' => 1])],
            ['phonenumber' => '1'], '', \App\Services\Cart\CheckoutChannel::Home, $callbacks);
        $this->assertStringContainsString(DB::table('products')->where('id', 11)->value('name'), $error['msg']);
        $this->assertStringNotContainsString('%s', $error['msg']);
    }

    public static function channels(): array
    {
        return ['home' => ['home'], 'openapi' => ['openapi']];
    }

    #[DataProvider('channels')]
    public function test_combined_identity_and_phone_rejection_keeps_channel_messages_and_duplicate_names(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['is_truename' => 1, 'is_bind_phone' => 1]);
        $original = $this->saveCart([$this->line(), $this->line()]);
        $_COOKIE['shop_cookie'] = '{"products":[],"marker":"keep-browser-cart"}';

        $response = $this->checkout($channel);

        $this->assertSame(410, $response['status']);
        $this->assertSame($channel === 'home' ? ['status', 'msg', 'msg_phone', 'is_aff'] : ['status', 'msg', 'msg_phone'], array_keys($response));
        if ($channel === 'home') {
            $this->assertSame('您购买的 “Plan Alpha” 产品需要实名认证,请完成实名认证后进行购买', $response['msg']);
            $this->assertSame('您购买的 “Plan Alpha，Plan Alpha” 产品需要绑定手机,请绑定手机后进行购买', $response['msg_phone']);
        } else {
            $this->assertSame('The product you purchased requires real-name authentication, please complete the real-name authentication before purchasing', $response['msg']);
            $this->assertSame('The product you purchased needs to be bound with a mobile phone number, please bind the mobile phone number before purchasing', $response['msg_phone']);
        }
        $this->assertRejectedWithoutWrites($original);
        $this->assertSame('{"products":[],"marker":"keep-browser-cart"}', $_COOKIE['shop_cookie']);
    }

    public static function invalidCycles(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield $channel.' unknown cycle' => [$channel, 'unknown-cycle', $channel === 'home' ? 406 : 400];
            yield $channel.' known unavailable cycle' => [$channel, 'monthly', 400];
        }
    }

    #[DataProvider('invalidCycles')]
    public function test_cycle_errors_keep_the_distinct_legacy_status_codes(string $channel, string $cycle, int $status): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"free"}']);
        $original = $this->saveCart([$this->line(['billingcycle' => $cycle])]);

        $response = $this->checkout($channel);

        $this->assertSame($status, $response['status']);
        $this->assertSame($channel === 'home' ? lang('CART_SETTLE_PRO_BILL_ERROR') : 'Cycle is error', $response['msg']);
        $this->assertRejectedWithoutWrites($original);
    }

    public function test_retired_product_error_names_the_product_without_writing_an_order(): void
    {
        DB::table('products')->where('id', 11)->update(['retired' => 1]);
        $original = $this->saveCart([$this->line()]);
        $this->assertSame('产品Plan Alpha已下架', $this->checkout('home')['msg']);
        $this->assertRejectedWithoutWrites($original);
    }

    public static function cookieCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield $channel.' saved checkout' => [$channel, false];
            yield $channel.' direct checkout' => [$channel, true];
        }
    }

    #[DataProvider('cookieCases')]
    public function test_success_preserves_each_channel_cookie_and_response_contract(string $channel, bool $direct): void
    {
        $original = $this->saveCart([$this->line()]);
        $cookie = '{"products":[],"marker":"keep-browser-cart"}';
        $_COOKIE['shop_cookie'] = $cookie;

        $response = $this->checkout($channel, $direct ? ['cart_data' => $this->line()] : []);

        $this->assertSame(200, $response['status'], $response['msg']);
        $this->assertSame($channel === 'home' ? lang('CART_SETTLE_INCOICES_OK') : 'Successful purchase', $response['msg']);
        $invoice = DB::table('invoices')->sole();
        $this->assertSame(['invoiceid' => $invoice->id], $response['data']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertEquals(11.55, $invoice->total);
        $this->assertEquals(4, DB::table('products')->where('id', 11)->value('qty'));
        if ($channel === 'home' && !$direct) {
            $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
            $this->assertNull(app('request')->cookies->get('shop_cookie'));
        } else {
            $this->assertSame($cookie, $_COOKIE['shop_cookie']);
            $this->assertSame($cookie, app('request')->cookies->get('shop_cookie'));
        }
        // Omitting a selection preserves the existing empty-string cart representation.
        $this->assertSame($direct ? $original : '', DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_identity_rejection_precedes_gateway_validation_and_preserves_browser_cart(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['is_bind_phone' => 1]);
        $original = $this->saveCart([$this->line()]);
        $_COOKIE['shop_cookie'] = '{"products":[],"marker":"keep-browser-cart"}';

        $response = $this->checkout($channel, ['payment' => 'unavailable-gateway']);

        $this->assertSame(415, $response['status']);
        $this->assertSame($channel === 'home'
            ? '您购买的 “Plan Alpha” 产品需要绑定手机,请绑定手机后进行购买'
            : 'The product you purchased needs to be bound with a mobile phone number, please bind the mobile phone number before purchasing', $response['msg']);
        $this->assertArrayNotHasKey('msg_phone', $response);
        $this->assertArrayHasKey('shop_cookie', $_COOKIE);
        $this->assertRejectedWithoutWrites($original);
    }

    #[DataProvider('channels')]
    public function test_unavailable_resource_adapter_is_rejected_before_checkout(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => 'resource']);
        $original = $this->saveCart([$this->line()]);
        $response = $this->checkout($channel);
        $this->assertSame($channel === 'home' ? 406 : 400, $response['status']);
        $this->assertSame($channel === 'home' ? '资源池商品暂不可购买，请联系管理员'
            : 'Resource pool product is temporarily unavailable', $response['msg']);
        $this->assertRejectedWithoutWrites($original);
    }

    #[DataProvider('channels')]
    public function test_order_task_failure_rolls_back_checkout(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['auto_setup' => 'order', 'api_type' => 'normal']);
        $original = $this->saveCart([$this->line()]);
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_starts_with(strtolower($sql), 'insert') && str_contains($sql, 'run_maping')) {
                throw new \RuntimeException('synthetic task failure');
            }
        });
        $response = $this->checkout($channel);
        $this->assertSame($channel === 'home' ? 406 : 400, $response['status']);
        $this->assertSame('开通任务保存失败，请重试', $response['msg']);
        $this->assertRejectedWithoutWrites($original);
        $this->assertDatabaseEmpty('run_maping');
    }

    #[DataProvider('channels')]
    public function test_free_cart_recovers_only_after_the_dispatch_timeout(string $channel): void
    {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => 'payment', 'api_type' => 'normal', 'pay_type' => '{"pay_type":"free"}',
        ]);
        $this->saveCart([$this->line(['billingcycle' => 'free'])]);
        $response = $this->checkout($channel);
        $this->assertSame(1001, $response['status'], $response['msg'] ?? '');
        $this->assertDatabaseEmpty('invoices');
        $task = DB::table('run_maping')->sole();
        $orderId = (int) DB::table('orders')->sole()->id;
        $params = json_decode($task->active_type_param, true);
        $this->assertSame($orderId, $params['checkout_order_id']);
        $this->assertSame('waiting', $params['state']);
        Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, 1);

        // Simulate the first message never reaching a worker.
        Queue::fake();
        $recovery = app(\App\Services\Cron\CheckoutCreationRecovery::class);
        $recovery->run();
        Queue::assertNothingPushed();
        DB::table('run_maping')->update(['last_execute_time' => time() - 301]);
        $stale = DB::table('run_maping')->sole();
        $recovery->run();
        $this->assertNull(app(\App\Services\Logic\CheckoutHostCreation::class)->claimWaiting($stale, time() - 300));
        $recovery->run();
        Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, 1);
        Queue::assertPushed(\App\Jobs\LegacyThinkJob::class, static fn ($job, $queue, $data) =>
            $data['job'] === \app\queue\job\AutoCreate::class && $data['data']['hid'] === (int) $task->host_id
            && $data['data']['checkout_order_id'] === $orderId && $data['data']['ip'] === $params[1]);
    }

    #[DataProvider('channels')]
    public function test_failed_zero_invoice_registration_rolls_back_checkout(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
        DB::table('promo_code')->insert(['code' => 'ZERO', 'type' => 'fixed', 'value' => 11.55, 'appliesto' => '', 'cycles' => '']);
        $original = $this->saveCart([$this->line()], 'ZERO');
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::connection()->beforeExecuting(static function (string $sql): void {
            if (str_starts_with(strtolower($sql), 'insert') && str_contains($sql, 'paid_invoice_dispatches')) {
                throw new \RuntimeException('synthetic paid invoice registration failure');
            }
        });

        $response = $this->checkout($channel);

        $this->assertSame($channel === 'home' ? 406 : 400, $response['status']);
        $this->assertSame('synthetic paid invoice registration failure', $response['msg']);
        $this->assertRejectedWithoutWrites($original);
        $this->assertDatabaseHas('promo_code', ['code' => 'ZERO', 'used' => 0]);
        $this->assertDatabaseEmpty('paid_invoice_dispatches');
    }

    #[DataProvider('channels')]
    public function test_mixed_cart_delivers_each_free_host_once_after_payment(string $channel): void
    {
        $this->createProductEditTables(['dcim_buy_record', 'zjmf_pushhost']);
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        (require database_path('migrations/2026_12_02_000004_create_paid_invoice_effects_table.php'))->up();
        config(['message_template_type' => [
            ['id' => 1, 'name' => 'invoice_payment_confirmation'],
            ['id' => 2, 'name' => 'default_product_welcome'],
        ]]);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        $this->mock(Email::class)->shouldReceive('sendEmailBaseFinal')->twice()->andReturn(['status' => 'success']);
        $created = [];
        app(HostDriverDispatcher::class)->register('normal', ['create'], static function ($action, $host) use (&$created) {
            $created[] = (int) $host['id'];
            return ['status' => 200, 'msg' => 'fixture'];
        });
        DB::table('products')->update(['auto_setup' => 'payment', 'api_type' => 'normal']);
        DB::table('products')->insert([
            'id' => 12, 'name' => 'Bonus', 'allow_qty' => 1, 'qty' => 5, 'type' => 'other', 'api_type' => 'normal',
            'auto_setup' => 'payment', 'pay_type' => '{"pay_type":"free"}', 'host' => '{"show":0}', 'password' => '{"show":0}',
        ]);
        $free = $this->line(['pid' => 12, 'qty' => 2, 'billingcycle' => 'free']);
        $this->saveCart($channel === 'home' ? [$free, $this->line()] : [$this->line(), $free]);
        $result = $this->checkout($channel);
        $this->assertSame(200, $result['status'], $result['msg']);
        $invoice = DB::table('invoices')->sole();
        $this->assertEquals(11.55, $invoice->total);
        $this->assertEquals(11.55, DB::table('invoice_items')->sum('amount'));
        $freeIds = DB::table('host')->where('billingcycle', 'free')->pluck('id')->all();
        $this->assertCount(2, $freeIds);
        $this->assertEqualsCanonicalizing($freeIds, DB::table('invoice_items')->where('type', 'host')
            ->where('amount', 0)->where('invoice_id', $invoice->id)->pluck('rel_id')->all());
        $this->assertFalse(CheckoutHostCreation::freeHostEligible($freeIds[0]));
        $this->assertDatabaseEmpty('run_maping');
        Queue::assertNotPushed(\App\Jobs\LegacyThinkJob::class);
        $logic = new Invoices();
        $this->assertFalse($logic->processPaidInvoiceFinal($invoice->id));
        $this->assertSame([], $created);
        $paidTime = time();
        DB::table('invoices')->update(['status' => 'Paid', 'paid_time' => $paidTime]);
        DB::table('orders')->update(['status' => 'Cancelled']);
        $this->assertFalse(CheckoutHostCreation::freeHostEligible($freeIds[0], $invoice->id));
        DB::table('orders')->update(['status' => 'Pending']);
        $dispatch = app(PaidInvoiceDispatches::class)->record($invoice->id, true, false);
        for ($i = 0; $i < 2; $i++) {
            $this->assertTrue($logic->processPaidInvoiceFinal($invoice->id, true, $paidTime, $dispatch));
        }
        $this->assertEqualsCanonicalizing(DB::table('host')->pluck('id')->all(), $created);
        $this->assertSame(3, DB::table('host')->where('domainstatus', 'Active')->count());
        $this->assertSame(3, DB::table('paid_invoice_effects')->where('action', 'create')->where('status', 'completed')->count());
        $this->assertSame(1, DB::table('paid_invoice_effects')->where('action', 'host_dates')->count());
    }

    private function checkout(string $channel, array $input = []): array
    {
        $request = Request::create('/checkout-contract', 'POST', $input, $_COOKIE);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
        $this->app->instance('request', $request);
        $response = $channel === 'home'
            ? (new CartController())->settle(new ThinkRequest())
            : (new OpenApiCartController())->cartCheckout();

        return $response->getData(true);
    }

    private function line(array $overrides = []): array
    {
        return array_replace(['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []], $overrides);
    }

    private function saveCart(array $lines, string $promo = ''): string
    {
        $json = json_encode($promo === '' ? ['products' => $lines] : ['products' => $lines, 'promo' => $promo]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $json]);

        return $json;
    }

    private function assertRejectedWithoutWrites(string $original): void
    {
        $this->assertSame($original, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        foreach (['orders', 'invoices', 'invoice_items', 'host'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
        $this->assertEquals(5, DB::table('products')->where('id', 11)->value('qty'));
        Queue::assertNothingPushed();
        $this->assertSame(0, DB::transactionLevel());
    }
}
