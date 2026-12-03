<?php

namespace Tests\Feature;

use App\Services\Logic\Contract;
use App\Services\Logic\Pricing;
use App\Services\Logic\Product;
use App\Services\Logic\Sms;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ServiceMissingRecordCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'host', 'products', 'clients', 'currencies', 'pricing',
            'host_config_options', 'product_config_options', 'product_config_groups', 'product_config_links',
            'product_config_options_sub', 'client_groups', 'user_product_bates', 'user_products',
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Customer', 'currency' => 1]);
        DB::table('products')->insert([
            'id' => 1, 'name' => 'Product', 'type' => 'other', 'hidden' => 0, 'retired' => 0,
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1}',
        ]);
    }

    public function test_contract_replacement_aborts_before_producing_markup_for_a_deleted_host(): void
    {
        $this->assertBusinessError(fn () => (new Contract())->replaceArg('must not become signed content', 404), '合同关联产品不存在');
    }

    public function test_contract_replacement_aborts_for_a_deleted_customer(): void
    {
        $this->assertBusinessError(fn () => (new Contract())->replaceArg('must not become signed content', 0, 1, 404), '合同关联客户不存在');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_abort_responses_remain_responses_when_legacy_template_mode_returns_arrays(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->assertIsArray(json(['probe' => true]));
        $this->assertBusinessError(fn () => (new Contract())->replaceArg('content', 404), '合同关联产品不存在');
        $this->assertBusinessError(fn () => (new Contract())->replaceArg('content', 0, 1, 404), '合同关联客户不存在');
        $this->assertBusinessError(fn () => (new Pricing())->calculatedPrice(404), '产品不存在');
    }

    public function test_sms_template_test_defaults_are_safe_without_any_customer_or_product_context(): void
    {
        $params = (new Sms())->templateParam();
        foreach (['username', 'register_time', 'hostname', 'product_name', 'product_mainip', 'product_passwd', 'admin_account_name', 'order_id', 'invoiceid'] as $name) {
            $this->assertSame('', $params[$name], $name);
        }
        $this->assertIsInt($params['code']);
        $this->assertGreaterThanOrEqual(100000, $params['code']);
    }

    public function test_sms_template_null_records_and_unknown_cycle_keep_empty_display_fields(): void
    {
        $params = (new Sms())->templateParam(null, ['billingcycle' => 'retired-cycle'], null);
        $this->assertSame('', $params['username']);
        $this->assertSame('', $params['product_binlly_cycle']);
        $this->assertSame('', $params['invoiceid']);
    }

    public function test_sms_template_populated_fields_and_admin_are_not_shifted_or_lost(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Operator', 'last_act_time' => 1700000000, 'last_login_ip' => '192.0.2.10']);
        session(['ADMIN_ID' => 1]);
        $params = (new Sms())->templateParam(
            ['username' => 'Customer', 'phonenumber' => '13800000000', 'create_time' => 1700000000],
            ['name' => 'Cloud', 'domain' => 'example.test', 'dedicatedip' => '192.0.2.1', 'port' => 2222,
                'password' => aesPasswordEncode('Synthetic123!'), 'billingcycle' => 'monthly'],
            ['id' => 71, 'invoiceid' => 81, 'amount' => '13.55', 'subtotal' => '13.55']
        );
        $this->assertSame('Operator', $params['admin_account_name']);
        $this->assertSame(date('Y-m-d H:i:s', 1700000000), $params['admin_login_data_time']);
        $this->assertSame('192.0.2.10', $params['admin_action_ip']);
        $this->assertSame('Customer(13800000000)', $params['account']);
        $this->assertSame('192.0.2.1:2222', $params['product_mainip']);
        $this->assertSame('Synthetic123!', $params['product_passwd']);
        $this->assertSame(81, $params['invoiceid']);
        $this->assertSame('13.55', $params['total']);
    }

    public function test_missing_product_prices_disable_trial_and_keep_an_unconfigured_cycle(): void
    {
        foreach (['recurring', 'onetime'] as $type) {
            DB::table('products')->where('id', 1)->update(['pay_type' => json_encode(['pay_type' => $type, 'pay_ontrial_status' => 1])]);
            $row = (new Product())->getList([1])[1];
            $this->assertSame(0, $row['ontrial']);
            $this->assertSame('', $row['billingcycle']);
            $this->assertSame(lang('PRICE_NO_CONFIG'), $row['billingcycle_zh']);
            $this->assertArrayNotHasKey('ontrial_price', $row);
        }
    }

    public function test_real_trial_and_recurring_product_prices_are_preserved(): void
    {
        $this->seedPrice(['monthly' => '12.25', 'msetupfee' => '1.30', 'ontrial' => '2.05', 'ontrialfee' => '0.55']);
        DB::table('products')->where('id', 1)->update(['pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":7}']);
        $row = (new Product())->getList([1])[1];
        $this->assertSame('monthly', $row['billingcycle']);
        $this->assertSame('13.55', $row['product_price']);
        $this->assertSame(1, $row['ontrial']);
        $this->assertEquals('2.05', $row['ontrial_price']);
        $this->assertEquals('0.55', $row['ontrial_setup_fee']);
        $this->assertSame('day', $row['ontrial_cycle_type']);
    }

    public function test_pricing_missing_host_or_price_aborts_instead_of_returning_a_number(): void
    {
        $this->assertBusinessError(fn () => (new Pricing())->calculatedPrice(404), '产品不存在');
        $this->seedHost();
        $this->assertBusinessError(fn () => (new Pricing())->calculatedPrice(3), '错误的购买周期');
        $this->assertBusinessError(fn () => (new Pricing())->calculatedPrice(3, 'retired-cycle'), '错误的购买周期');
    }

    public function test_real_recurring_and_free_host_prices_remain_numeric(): void
    {
        $this->seedHost();
        $this->seedPrice(['monthly' => '12.25', 'msetupfee' => '1.30']);
        $this->assertSame(12.25, (new Pricing())->calculatedPrice(3));
        DB::table('host')->where('id', 3)->update(['billingcycle' => 'free']);
        $this->assertSame(0.0, (new Pricing())->calculatedPrice(3));
    }

    private function seedHost(): void
    {
        DB::table('host')->insert(['id' => 3, 'uid' => 7, 'productid' => 1, 'billingcycle' => 'monthly']);
    }

    private function seedPrice(array $overrides): void
    {
        $row = ['type' => 'product', 'relid' => 1, 'currency' => 1];
        foreach (config('price_type') as [$cycle, $fee]) {
            $row[$cycle] = -1;
            $row[$fee] = 0;
        }
        DB::table('pricing')->insert(array_replace($row, $overrides));
    }

    private function assertBusinessError(callable $action, string $message): void
    {
        try {
            $action();
        } catch (HttpResponseException $exception) {
            $this->assertSame(200, $exception->getResponse()->getStatusCode());
            $body = json_decode($exception->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(['status' => 400, 'msg' => $message], $body);

            return;
        }
        $this->fail('Missing record must stop rendering or price calculation.');
    }
}
