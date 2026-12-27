<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;
use Tests\TestCase;

/**
 * The ePay family ships again (epay_alipay, epay_bank, epay_qqpay, epay_wxpay, epay_usdt).
 * These cases exercise the real plugin classes without any merchant credentials.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class EpayGatewayCompatibilityTest extends TestCase
{
    private const CONFIG = [
        'pid' => 'synthetic-merchant',
        'key' => 'synthetic-epay-key-do-not-use',
        'apiurl' => 'https://epay.example.invalid/',
    ];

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

        Schema::create('plugin', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('module');
            $table->integer('status');
            $table->text('config');
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        config(['return_url' => '/clientarea']);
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
        $this->assertSame('xiaorecheng', $info['author']);
    }

    #[DataProvider('gateways')]
    public function test_missing_or_incomplete_configuration_is_refused(string $directory, string $name, string $type, string $handle): void
    {
        $plugin = (new ReflectionClass('gateways\\'.$directory.'\\'.$name.'Plugin'))->newInstanceWithoutConstructor();

        $this->assertSame(['msg' => '请先将配置好商户信息', 'status' => 400], json_decode($plugin->config()->getContent(), true));

        DB::table('plugin')->insert(['name' => $name, 'config' => '{}']);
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
        DB::table('plugin')->insert(['name' => $name, 'config' => json_encode($config)]);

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
        $this->assertStringContainsString('/gateway/'.$directory.'/index/notifyHandle', $parameters['notify_url']);
        $this->assertStringContainsString('/gateway/'.$directory.'/index/returnHandle', $parameters['return_url']);

        $coreClass = 'gateways\\'.$directory.'\\lib\\EpayCore';
        $core = new $coreClass($config);
        $_GET = $parameters;
        $this->assertTrue($core->verifyNotify());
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
    public function test_signed_return_redirects_to_the_client_area_after_recording(string $directory, string $name, string $type = '', string $handle = ''): void
    {
        $this->seedPlugin($name);
        $query = $this->signedQuery($directory);
        $before = time();

        $this->sendCallback($directory, 'returnHandle', $query)->assertRedirect('/clientarea');

        $this->assertSame($query, $_GET);
        $this->assertRecordedPayment($name, $before);
    }

    public static function rejectedCallbacks(): iterable
    {
        foreach (self::gateways() as $label => [$directory, $name]) {
            yield "$label notify tampered amount" => [$directory, $name, 'notifyHandle', 'tampered', 'fail'];
            yield "$label return tampered amount" => [$directory, $name, 'returnHandle', 'tampered', '签名验证失败'];
            yield "$label notify without signature" => [$directory, $name, 'notifyHandle', 'missing', 'fail'];
            yield "$label return without signature" => [$directory, $name, 'returnHandle', 'missing', '签名验证失败'];
            yield "$label notify non-success status" => [$directory, $name, 'notifyHandle', 'pending', 'fail'];
        }
    }

    #[DataProvider('rejectedCallbacks')]
    public function test_invalid_callbacks_never_record_a_payment(
        string $directory, string $name, string $action, string $case, string $expected
    ): void {
        $this->seedPlugin($name);
        $query = $this->signedQuery($directory, $case === 'pending' ? 'WAIT_BUYER_PAY' : 'TRADE_SUCCESS');
        if ($case === 'tampered') {
            $query['money'] = '99.00';
        } elseif ($case === 'missing') {
            unset($query['sign']);
        }

        $this->sendCallback($directory, $action, $query)->assertOk()->assertContent($expected);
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

    private function seedPlugin(string $name): void
    {
        DB::table('plugin')->insert([
            'name' => $name, 'module' => 'gateways', 'status' => 1, 'config' => json_encode(self::CONFIG),
        ]);
    }

    private function signedQuery(string $directory, string $status = 'TRADE_SUCCESS'): array
    {
        $coreClass = 'gateways\\'.$directory.'\\lib\\EpayCore';
        $link = (new $coreClass(self::CONFIG))->getPayLink([
            'pid' => self::CONFIG['pid'],
            'trade_no' => 'synthetic-transaction',
            'out_trade_no' => '987654321',
            'type' => 'alipay',
            'name' => '合成测试服务费',
            'money' => '1.00',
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
            'invoice_id' => '987654321',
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

    public function orderPayHandle(array $payment): bool
    {
        self::$payments[] = $payment;

        return true;
    }
}
