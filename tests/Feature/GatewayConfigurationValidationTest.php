<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

final class GatewayConfigurationValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('plugin', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('config');
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
    }

    public static function gateways(): iterable
    {
        yield 'ePay Alipay' => ['epay_alipay', 'EpayAlipay', false];
        yield 'ePay Bank' => ['epay_bank', 'EpayBank', false];
        yield 'ePay QQ Pay' => ['epay_qqpay', 'EpayQqpay', false];
        yield 'ePay WeChat Pay' => ['epay_wxpay', 'EpayWxpay', false];
        yield 'Xunhupay Alipay' => ['hpj_alipay_pay', 'HpjAlipayPay', true];
        yield 'Xunhupay WeChat Pay' => ['hpj_wechat_pay', 'HpjWechatPay', true];
    }

    #[DataProvider('gateways')]
    public function test_incomplete_credentials_reject_requests_and_callback_signatures(string $directory, string $name, bool $xunhu): void
    {
        $coreClass = $this->coreClass($directory, $xunhu);
        $previousGet = $_GET;
        try {
            foreach ($this->invalidConfigurations($xunhu) as $configuration) {
                $core = new $coreClass($configuration);
                $this->assertFalse($coreClass::validConfig($configuration));
                if ($xunhu) {
                    $event = $this->signedEvent(true, is_string($configuration['secret_key'] ?? null) ? $configuration['secret_key'] : '');
                    $this->assertFalse($core->verify($event));
                    foreach (['do_payment', 'query_payment'] as $method) {
                        $this->assertConfigurationFailure(fn () => $core->{$method}([]));
                    }
                    $this->assertConfigurationFailure(fn () => $core->execute('/payment/do.html', []));
                } else {
                    $_GET = $this->signedEvent(false, is_string($configuration['key'] ?? null) ? $configuration['key'] : '');
                    $this->assertFalse($core->verifyNotify());
                    $this->assertFalse($core->verifyReturn());
                    foreach (['pagePay', 'getPayLink', 'apiPay'] as $method) {
                        $this->assertConfigurationFailure(fn () => $core->{$method}([]));
                    }
                    $this->assertConfigurationFailure(fn () => $core->queryOrder('fixture-trade'));
                    $this->assertConfigurationFailure(fn () => $core->orderStatus('fixture-trade'));
                    $this->assertConfigurationFailure(fn () => $core->refund('fixture-trade', '1.00'));
                }
            }
        } finally {
            $_GET = $previousGet;
        }
    }

    #[DataProvider('gateways')]
    public function test_plugin_configuration_and_payment_entry_return_the_existing_configuration_error(string $directory, string $name, bool $xunhu): void
    {
        $pluginClass = 'gateways\\'.$directory.'\\'.$name.'Plugin';
        $plugin = (new ReflectionClass($pluginClass))->newInstanceWithoutConstructor();
        DB::table('plugin')->insert(['name' => $name, 'config' => '{}']);
        foreach ($this->invalidConfigurations($xunhu) as $configuration) {
            DB::table('plugin')->where('name', $name)->update(['config' => json_encode($configuration)]);
            foreach ([$plugin->config(), $plugin->{$name.'Handle'}([])] as $response) {
                $this->assertSame(['msg' => '请先将配置好商户信息', 'status' => 400], json_decode($response->getContent(), true));
            }
        }
        DB::table('plugin')->where('name', $name)->update(['config' => json_encode($this->configuration($xunhu))]);
        $expected = $this->configuration($xunhu);
        if (in_array($directory, ['epay_bank', 'epay_qqpay', 'epay_wxpay'], true)) {
            $expected += ['sign_type' => 'MD5', 'input_charset' => 'utf-8'];
        }
        $this->assertSame($expected, $plugin->config());
    }

    #[DataProvider('gateways')]
    public function test_callbacks_reject_a_signature_created_without_a_merchant_secret(string $directory, string $name, bool $xunhu): void
    {
        $configuration = $this->configuration($xunhu);
        $configuration[$xunhu ? 'secret_key' : 'key'] = '';
        DB::table('plugin')->insert(['name' => $name, 'config' => json_encode($configuration)]);
        $previousGet = $_GET;
        $previousPost = $_POST;
        try {
            $event = $this->signedEvent($xunhu, '');
            $_GET = $xunhu ? [] : $event;
            $_POST = $xunhu ? $event : [];
            $controllerClass = 'gateways\\'.$directory.'\\controller\\IndexController';
            $controller = new $controllerClass();
            $this->assertSame($xunhu ? 'sign_fail' : 'fail', $controller->notifyHandle());
            if (!$xunhu) {
                $this->assertSame('签名验证失败', $controller->returnHandle());
            }
        } finally {
            $_GET = $previousGet;
            $_POST = $previousPost;
        }
    }

    #[DataProvider('gateways')]
    public function test_valid_credentials_keep_existing_signatures_and_payment_links(string $directory, string $name, bool $xunhu): void
    {
        $configuration = $this->configuration($xunhu);
        $coreClass = $this->coreClass($directory, $xunhu);
        $core = new $coreClass($configuration);
        $this->assertTrue($coreClass::validConfig($configuration));
        $event = $this->signedEvent($xunhu, $configuration[$xunhu ? 'secret_key' : 'key']);
        if ($xunhu) {
            $this->assertTrue($core->verify($event));
            $event['total_fee'] = '2.00';
            $this->assertFalse($core->verify($event));
            return;
        }
        $previousGet = $_GET;
        try {
            $_GET = $event;
            $this->assertTrue($core->verifyNotify());
            $this->assertTrue($core->verifyReturn());
            $url = $core->getPayLink(['pid' => 'merchant-fixture', 'money' => '1.25']);
            $this->assertStringStartsWith('https://gateway.example.invalid/submit.php?', $url);
            parse_str(parse_url($url, PHP_URL_QUERY), $parameters);
            $this->assertSame('merchant-fixture', $parameters['pid']);
            $this->assertSame('1.25', $parameters['money']);
            $_GET['money'] = '2.00';
            $this->assertFalse($core->verifyNotify());
        } finally {
            $_GET = $previousGet;
        }
    }

    private function configuration(bool $xunhu): array
    {
        return $xunhu
            ? ['api_key' => 'merchant-fixture', 'secret_key' => 'fixture-secret']
            : ['pid' => 'merchant-fixture', 'key' => 'fixture-secret', 'apiurl' => 'https://gateway.example.invalid/'];
    }

    private function invalidConfigurations(bool $xunhu): iterable
    {
        yield [];
        yield null;
        yield true;
        yield 123;
        yield 'invalid configuration';
        foreach ([$xunhu ? 'api_key' : 'pid', $xunhu ? 'secret_key' : 'key'] as $field) {
            foreach ([null, '', '  ', [], 123, true] as $value) {
                yield array_replace($this->configuration($xunhu), [$field => $value]);
            }
            $configuration = $this->configuration($xunhu);
            unset($configuration[$field]);
            yield $configuration;
        }
        if ($xunhu) {
            yield array_replace($this->configuration(true), ['gateway' => []]);
        } else {
            foreach ([null, '', ' ', []] as $apiurl) {
                yield array_replace($this->configuration(false), ['apiurl' => $apiurl]);
            }
        }
    }

    private function coreClass(string $directory, bool $xunhu): string
    {
        return 'gateways\\'.$directory.'\\lib\\'.($xunhu ? 'XunhupayClient' : 'EpayCore');
    }

    private function signedEvent(bool $xunhu, string $key): array
    {
        $event = $xunhu
            ? ['status' => 'OD', 'total_fee' => '1.25', 'trade_order_id' => '101', 'transaction_id' => 'fixture-trade']
            : ['pid' => 'merchant-fixture', 'out_trade_no' => '101', 'trade_no' => 'fixture-trade', 'trade_status' => 'TRADE_SUCCESS', 'money' => '1.25'];
        ksort($event);
        $event[$xunhu ? 'hash' : 'sign'] = md5(http_build_query($event).$key);
        return $event;
    }

    private function assertConfigurationFailure(callable $request): void
    {
        try {
            $request();
            $this->fail('A gateway without complete merchant credentials must not prepare or send a payment request.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('请先将配置好商户信息', $error->getMessage());
        }
    }
}
