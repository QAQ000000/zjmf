<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/**
 * The ePay family ships again (epay_alipay, epay_bank, epay_qqpay, epay_wxpay, epay_usdt).
 * These cases exercise the real plugin classes without any merchant credentials.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EpayGatewayCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private const CONFIG = [
        'pid' => 'synthetic-merchant',
        'key' => 'synthetic-epay-key-do-not-use',
        'apiurl' => 'https://epay.example.invalid/',
    ];

    private const DOMAIN = 'https://shop.example.test';

    private const INVOICE = 987654321;

    private array $originalGet;

    private array $originalPost;

    protected function setUp(): void
    {
        if ($this->name() !== 'test_the_real_legacy_payment_handler_resolves_to_the_migrated_order_controller'
            && $this->name() !== 'test_plugin_metadata_uses_the_project_author') {
            // Register before parent::setUp() boots the service provider, which only
            // installs the legacy alias when the class is still missing.
            class_alias(EpayCallbackPaymentRecorder::class, 'app\\home\\controller\\OrderController');
        }
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->originalGet = $_GET;
        $this->originalPost = $_POST;
        EpayCallbackPaymentRecorder::$payments = [];
        EpayCallbackPaymentRecorder::$result = true;

        $this->createProductEditTables(['plugin', 'configuration', 'invoices', 'clients', 'currencies', 'accounts']);
        DB::table('configuration')->insert(['setting' => 'domain', 'value' => self::DOMAIN]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'format' => '1', 'rate' => '1']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '0.00']);
        $this->insertInvoice(self::INVOICE, '1.00', '1.00');
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalGet)) {
            $_GET = $this->originalGet;
            $_POST = $this->originalPost;
        }
        parent::tearDown();
    }

    public static function gateways(): iterable
    {
        yield 'ePay Alipay' => ['epay_alipay', 'EpayAlipay', 'alipay', 'EpayAlipayHandle'];
        yield 'ePay Bank' => ['epay_bank', 'EpayBank', 'bank', 'EpayBankHandle'];
        yield 'ePay QQ Pay' => ['epay_qqpay', 'EpayQqpay', 'qqpay', 'EpayQqpayHandle'];
        yield 'ePay WeChat Pay' => ['epay_wxpay', 'EpayWxpay', 'wxpay', 'EpayWxpayHandle'];
        yield 'ePay USDT' => ['epay_usdt', 'EpayUsdt', 'usdt', 'EpayUsdtHandle'];
    }

    #[DataProvider('gateways')]
    public function test_plugin_class_and_payment_handler_resolve(string $directory, string $name, string $type, string $handle): void
    {
        $this->assertSame('gateways\\'.$directory.'\\'.$name.'Plugin', cmf_get_plugin_class_shd($name, 'gateways'));
        $this->assertTrue(class_exists('gateways\\'.$directory.'\\'.$name.'Plugin'));
        $info = getGatewayInfo($name);
        $this->assertSame('gateways\\'.$directory.'\\'.$name.'Plugin', $info['gateways_dir']);
        $this->assertSame($handle, $info['typename']);
        $this->assertTrue(method_exists($info['gateways_dir'], $handle));
    }

    #[DataProvider('gateways')]
    public function test_plugin_metadata_uses_the_project_author(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $class = 'gateways\\'.$directory.'\\'.$name.'Plugin';
        $info = (new ReflectionClass($class))->newInstanceWithoutConstructor()->info;

        $this->assertSame($name, $info['name']);
        $this->assertSame('gateways', $info['module']);
        $this->assertSame('XiaoTian', $info['author']);
    }

    #[DataProvider('gateways')]
    public function test_missing_or_incomplete_configuration_is_refused(string $directory, string $name, string $type, string $handle): void
    {
        $plugin = (new ReflectionClass('gateways\\'.$directory.'\\'.$name.'Plugin'))->newInstanceWithoutConstructor();

        $this->assertSame(['msg' => '请先将配置好商户信息', 'status' => 400], json_decode($plugin->config()->getContent(), true));

        DB::table('plugin')->insert(['name' => $name, 'module' => 'gateways', 'config' => '{}']);
        foreach ([[], ['pid' => '', 'key' => 'secret', 'apiurl' => self::CONFIG['apiurl']],
            ['pid' => 'merchant', 'key' => ' ', 'apiurl' => self::CONFIG['apiurl']],
            ['pid' => 'merchant', 'key' => 'secret', 'apiurl' => '']] as $configuration) {
            DB::table('plugin')->where('name', $name)->update(['config' => json_encode($configuration)]);
            foreach ([$plugin->config(), $plugin->{$handle}(['out_trade_no' => '101', 'product_name' => 'Fixture', 'total_fee' => '1.00'])] as $response) {
                $this->assertSame(['msg' => '请先将配置好商户信息', 'status' => 400], json_decode($response->getContent(), true));
            }
        }
    }

    #[DataProvider('gateways')]
    public function test_valid_configuration_builds_a_signed_jump_link(string $directory, string $name, string $type, string $handle): void
    {
        $plugin = (new ReflectionClass('gateways\\'.$directory.'\\'.$name.'Plugin'))->newInstanceWithoutConstructor();
        $config = self::CONFIG + ($directory === 'epay_usdt' ? ['paytype' => ''] : []);
        DB::table('plugin')->insert(['name' => $name, 'module' => 'gateways', 'config' => json_encode($config)]);

        $stored = $plugin->config();
        if ($directory !== 'epay_alipay') {
            $this->assertSame('MD5', $stored['sign_type']);
            $this->assertSame('utf-8', $stored['input_charset']);
        }

        $result = $plugin->{$handle}(['out_trade_no' => '101', 'product_name' => 'Fixture service', 'total_fee' => '1.25']);
        $this->assertSame('jump', $result['type']);
        $this->assertStringStartsWith('https://epay.example.invalid/submit.php?', $result['data']);
        parse_str((string) parse_url($result['data'], PHP_URL_QUERY), $parameters);
        $this->assertSame('synthetic-merchant', $parameters['pid']);
        $this->assertSame($type, $parameters['type']);
        $this->assertSame('101', $parameters['out_trade_no']);
        $this->assertSame('1.25', $parameters['money']);
        $this->assertSame('MD5', $parameters['sign_type']);
        $this->assertStringStartsWith(self::DOMAIN.'/gateway/', $parameters['notify_url']);
        $this->assertStringContainsString('/gateway/'.$directory.'/index/notifyHandle', $parameters['notify_url']);
        $this->assertStringContainsString('/gateway/'.$directory.'/index/returnHandle', $parameters['return_url']);

        $coreClass = 'gateways\\'.$directory.'\\lib\\EpayCore';
        $core = new $coreClass($config);
        $_GET = $parameters;
        $this->assertTrue($core->verifyNotify());
        // The comparison accepts the same signature in either case, never a different value.
        $_GET['sign'] = strtoupper($parameters['sign']);
        $this->assertTrue($core->verifyReturn());
        $parameters['money'] = '9.99';
        $_GET = $parameters;
        $this->assertFalse($core->verifyNotify());
    }

    #[DataProvider('gateways')]
    public function test_signed_notify_records_the_payment_once_and_echoes_success(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        $query = $this->signedQuery($directory);
        $before = time();

        $this->sendCallback($directory, 'notifyHandle', $query)->assertOk()->assertContent('success');

        $this->assertSame($query, $_GET);
        $this->assertRecordedPayment($name, $before);
    }

    #[DataProvider('gateways')]
    public function test_signed_return_redirects_to_the_invoice_after_recording(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        $query = $this->signedQuery($directory);
        $before = time();

        // The synchronous return never shows a bare "fail": the invoice page states the real outcome.
        $this->sendCallback($directory, 'returnHandle', $query)->assertRedirect(self::DOMAIN.'/viewbilling?id='.self::INVOICE);

        $this->assertSame($query, $_GET);
        $this->assertRecordedPayment($name, $before);
    }

    #[DataProvider('gateways')]
    public function test_return_still_redirects_when_the_async_notify_already_booked_the_invoice(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        EpayCallbackPaymentRecorder::$result = false;

        $this->sendCallback($directory, 'returnHandle', $this->signedQuery($directory))->assertRedirect(self::DOMAIN.'/viewbilling?id='.self::INVOICE);

        $this->assertCount(1, EpayCallbackPaymentRecorder::$payments);
    }

    #[DataProvider('gateways')]
    public function test_return_honours_a_configured_landing_page_and_falls_back_to_the_invoice_list(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name, ['return_url' => 'https://portal.example.test/thanks']);
        $this->sendCallback($directory, 'returnHandle', $this->signedQuery($directory))->assertRedirect('https://portal.example.test/thanks');

        $this->seedPlugin($name, ['return_url' => 'javascript:alert(1)']);
        $this->sendCallback($directory, 'returnHandle', $this->signedQuery($directory, 'TRADE_SUCCESS', '1.00', 42))
            ->assertRedirect(self::DOMAIN.'/invoicelist');
    }

    /** ePay has no partial payments: a callback below the cash still due must not reach the ledger. */
    #[DataProvider('gateways')]
    public function test_an_underpaid_callback_is_refused_without_recording(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        Log::spy();

        $this->sendCallback($directory, 'notifyHandle', $this->signedQuery($directory, money: '0.01'))->assertOk()->assertContent('fail');
        $this->sendCallback($directory, 'returnHandle', $this->signedQuery($directory, money: '0.01'))->assertRedirect(self::DOMAIN.'/viewbilling?id='.self::INVOICE);

        $this->assertSame([], EpayCallbackPaymentRecorder::$payments);
        Log::shouldHaveReceived('warning')->withArgs(static fn (string $message, array $context): bool =>
            str_contains($message, '金额低于应付金额') && $context['invoice_id'] === (string) self::INVOICE && $context['amount_in'] === '0.01');
    }

    #[DataProvider('gateways')]
    public function test_the_amount_due_follows_wallet_credit_and_currency_conversion_like_the_payment_handler(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        // Invoice 50: 10.00 due, of which 4.00 is covered by the client's wallet; the gateway collects 6.00.
        $this->insertInvoice(50, '10.00', '6.00');
        DB::table('clients')->where('id', 7)->update(['credit' => '5.00']);
        $this->sendCallback($directory, 'notifyHandle', $this->signedQuery($directory, 'TRADE_SUCCESS', '6.00', 50))->assertOk()->assertContent('success');
        $this->sendCallback($directory, 'notifyHandle', $this->signedQuery($directory, 'TRADE_SUCCESS', '5.99', 50))->assertOk()->assertContent('fail');

        // Invoice 60 is billed in USD: 13.00 USD is 100.00 CNY at the fixture rates.
        DB::table('clients')->where('id', 7)->update(['currency' => 2, 'credit' => '0.00']);
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'format' => '1', 'rate' => '0.13']);
        $this->insertInvoice(60, '13.00', '13.00');
        $this->sendCallback($directory, 'notifyHandle', $this->signedQuery($directory, 'TRADE_SUCCESS', '99.00', 60))->assertOk()->assertContent('fail');
        $this->sendCallback($directory, 'notifyHandle', $this->signedQuery($directory, 'TRADE_SUCCESS', '100.00', 60))->assertOk()->assertContent('success');

        $this->assertSame([['6.00', '50'], ['100.00', '60']],
            array_map(static fn (array $payment): array => [$payment['amount_in'], $payment['invoice_id']], EpayCallbackPaymentRecorder::$payments));
    }

    public static function rejectedCallbacks(): iterable
    {
        foreach (self::gateways() as $label => [$directory, $name]) {
            yield "$label notify tampered amount" => [$directory, $name, 'notifyHandle', 'tampered', 'fail'];
            yield "$label return tampered amount" => [$directory, $name, 'returnHandle', 'tampered', '签名验证失败'];
            yield "$label notify without signature" => [$directory, $name, 'notifyHandle', 'missing', 'fail'];
            yield "$label return without signature" => [$directory, $name, 'returnHandle', 'missing', '签名验证失败'];
            yield "$label notify non-success status" => [$directory, $name, 'notifyHandle', 'pending', 'fail'];
            yield "$label return non-success status" => [$directory, $name, 'returnHandle', 'pending', null];
        }
    }

    #[DataProvider('rejectedCallbacks')]
    public function test_invalid_callbacks_never_record_a_payment(
        string $directory, string $name, string $action, string $case, ?string $expected
    ): void {
        $this->seedPlugin($name);
        $query = $this->signedQuery($directory, $case === 'pending' ? 'WAIT_BUYER_PAY' : 'TRADE_SUCCESS');
        if ($case === 'tampered') {
            $query['money'] = '99.00';
        } elseif ($case === 'missing') {
            unset($query['sign']);
        }

        $response = $this->sendCallback($directory, $action, $query);
        if ($expected === null) {
            // Not a success: nothing is booked, and the customer is still taken back to the invoice.
            $response->assertRedirect(self::DOMAIN.'/viewbilling?id='.self::INVOICE);
        } elseif ($action === 'returnHandle') {
            $response->assertForbidden()->assertContent('签名验证失败');
        } else {
            $response->assertOk()->assertContent($expected);
        }
        $this->assertSame([], EpayCallbackPaymentRecorder::$payments);
    }

    public function test_post_callback_keeps_its_query_parameters_and_records_the_payment(): void
    {
        $this->seedPlugin('EpayAlipay');
        $query = $this->signedQuery('epay_alipay');
        $before = time();

        $this->sendCallback('epay_alipay', 'notifyHandle', $query, 'POST')->assertOk()->assertContent('success');

        $this->assertSame($query, $_GET);
        $this->assertSame(['transport_marker' => 'synthetic'], $_POST);
        $this->assertRecordedPayment('EpayAlipay', $before);
    }

    public function test_the_real_legacy_payment_handler_resolves_to_the_migrated_order_controller(): void
    {
        $this->assertTrue(class_exists('app\\home\\controller\\OrderController'));
        $legacy = new ReflectionClass('app\\home\\controller\\OrderController');
        $this->assertSame(\App\Http\Controllers\Home\OrderController::class, $legacy->getName());
        $this->assertInstanceOf(
            \App\Http\Controllers\Home\OrderController::class,
            $legacy->newInstanceWithoutConstructor(),
        );
        $this->assertTrue($legacy->getMethod('orderPayHandle')->isPublic());
    }

    private function seedPlugin(string $name, array $extra = []): void
    {
        DB::table('plugin')->where('name', $name)->delete();
        DB::table('plugin')->insert([
            'name' => $name, 'module' => 'gateways', 'status' => 1, 'config' => json_encode(self::CONFIG + $extra),
        ]);
        app(\App\Support\SiteDataCache::class)->clear();
    }

    /** The columns orderPayHandle() and the amount check read; everything else keeps its schema default. */
    private function insertInvoice(int $id, string $subtotal, string $total): void
    {
        DB::table('invoices')->insert([
            'id' => $id, 'uid' => 7, 'type' => 'product', 'status' => 'Unpaid', 'payment_status' => 'Unpaid',
            'subtotal' => $subtotal, 'credit' => '0.00', 'total' => $total, 'payment' => 'EpayAlipay', 'delete_time' => 0,
        ]);
    }

    private function signedQuery(string $directory, string $status = 'TRADE_SUCCESS', string $money = '1.00', int $invoice = self::INVOICE): array
    {
        $coreClass = 'gateways\\'.$directory.'\\lib\\EpayCore';
        $link = (new $coreClass(self::CONFIG))->getPayLink([
            'pid' => self::CONFIG['pid'],
            'trade_no' => 'synthetic-transaction',
            'out_trade_no' => (string) $invoice,
            'type' => 'alipay',
            'name' => '合成测试服务费',
            'money' => $money,
            'trade_status' => $status,
        ]);
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return $query;
    }

    private function sendCallback(string $directory, string $action, array $query, string $method = 'GET')
    {
        // Laravel's test client does not populate PHP superglobals like PHP-FPM.
        $_GET = $query;
        $_POST = $method === 'POST' ? ['transport_marker' => 'synthetic'] : [];

        return $this->call($method, '/gateway/'.$directory.'/index/'.$action.'?'.http_build_query($query), $_POST);
    }

    private function assertRecordedPayment(string $gateway, int $before): void
    {
        $this->assertCount(1, EpayCallbackPaymentRecorder::$payments);
        $payment = EpayCallbackPaymentRecorder::$payments[0];
        $paidAt = strtotime($payment['paid_time']);
        unset($payment['paid_time']);
        $this->assertSame([
            'invoice_id' => (string) self::INVOICE,
            'trans_id' => 'synthetic-transaction',
            'currency' => 'CNY',
            'payment' => $gateway,
            'amount_in' => '1.00',
        ], $payment);
        $this->assertGreaterThanOrEqual($before, $paidAt);
        $this->assertLessThanOrEqual(time(), $paidAt);
    }
}

class EpayCallbackPaymentRecorder
{
    public static array $payments = [];

    public static bool $result = true;

    public function orderPayHandle(array $payment): bool
    {
        self::$payments[] = $payment;

        return self::$result;
    }
}
