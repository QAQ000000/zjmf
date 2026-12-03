<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Cart;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CartServiceMissingDataCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'products', 'pricing', 'currencies', 'host', 'cart_session',
            'api_user_product', 'product_config_options', 'product_config_groups', 'product_config_links',
            'product_config_options_sub', 'zjmf_finance_api',
        ]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Catalog fixture', 'type' => 'other',
            'host' => '', 'password' => '',
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_num":2}',
        ]);
        $this->withoutExceptionHandling();
    }

    public static function catalogMethods(): array
    {
        return [['getProductCycle'], ['getProductPricing'], ['getProductPriceArea'], ['getProductPriceArea1']];
    }

    #[DataProvider('catalogMethods')]
    public function test_deleted_products_have_no_catalog_or_price_result(string $method): void
    {
        $this->assertSame([], (new Cart())->$method(404, 1));
    }

    public static function paidTypes(): array
    {
        return [['recurring'], ['onetime'], ['recurring', true]];
    }

    #[DataProvider('paidTypes')]
    public function test_missing_prices_never_become_free_or_available_cycles(string $type, bool $trial = false): void
    {
        DB::table('products')->where('id', 11)->update([
            'pay_type' => json_encode(['pay_type' => $type, 'pay_ontrial_status' => (int) $trial]),
        ]);
        $cart = new Cart();
        $this->assertSame([], $cart->getProductCycle(11, 1)['cycle']);
        $this->assertSame([], $cart->getProductPricing(11, 1)['child']);
        $this->assertSame(['0.00', lang('PRICE_NO_CONFIG')], $cart->getProductPriceArea(11));
        $this->assertSame([], $cart->getProductPriceArea1(11));
    }

    public static function absentInputSettings(): array
    {
        return [[''], ['[]'], ['"legacy scalar"'], ['invalid JSON']];
    }

    #[DataProvider('absentInputSettings')]
    public function test_catalog_displays_tolerate_absent_or_invalid_input_json(string $raw): void
    {
        DB::table('products')->where('id', 11)->update(['host' => $raw, 'password' => $raw]);
        foreach (['getProductCycle', 'getProductPricing'] as $method) {
            $result = (new Cart())->$method(11, 1);
            $this->assertIsArray($result['host']);
            $this->assertIsString($result['host']['host']);
            $this->assertSame('', $result['password']['password']);
        }
    }

    public function test_zero_and_positive_prices_keep_their_cycle_and_setup_amounts(): void
    {
        DB::table('products')->where('id', 11)->update([
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":7}',
        ]);
        $this->seedPrice(['monthly' => '0.00', 'msetupfee' => '1.30', 'annually' => '12.25', 'asetupfee' => '2.15', 'ontrial' => '2.05', 'ontrialfee' => '0.55']);
        $cycles = (new Cart())->getProductCycle(11, 1)['cycle'];
        $this->assertSame(['ontrial', 'monthly', 'annually'], array_column($cycles, 'billingcycle'));
        $this->assertEquals(['2.05', '0.00', '12.25'], array_column($cycles, 'product_price'));
        $this->assertEquals(['0.55', '1.30', '2.15'], array_column($cycles, 'setup_fee'));
        $this->assertSame(7, $cycles[0]['pay_ontrial_cycle']);
    }

    public function test_free_catalog_semantics_do_not_require_a_pricing_record(): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"free"}']);
        $cart = new Cart();
        $this->assertSame('free', $cart->getProductCycle(11, 1)['cycle'][0]['billingcycle']);
        $this->assertSame(['0.00', lang('FREE')], $cart->getProductPriceArea(11));
        $this->assertSame(['0.00', '0.00'], $cart->getProductPriceArea1(11));
    }

    public function test_a_configured_price_range_keeps_setup_fees(): void
    {
        $this->seedPrice(['monthly' => '12.25', 'msetupfee' => '1.30']);
        $this->assertSame(['13.55', '13.55'], (new Cart())->getProductPriceArea1(11));
    }

    public function test_a_price_range_with_an_unpriced_required_option_is_unavailable(): void
    {
        $this->seedPrice(['monthly' => '12.25', 'msetupfee' => '1.30']);
        DB::table('product_config_groups')->insert(['id' => 21]);
        DB::table('product_config_links')->insert(['gid' => 21, 'pid' => 11]);
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 21, 'option_type' => 1, 'hidden' => 0]);
        $this->assertSame([], (new Cart())->getProductPriceArea1(11));
    }

    public function test_sparse_hostname_rules_keep_prefix_and_exact_length_constraints(): void
    {
        DB::table('products')->where('id', 11)->update([
            'host' => '{"show":1,"prefix":"srv","rule":{"len_num":4}}',
        ]);
        foreach (['getProductCycle', 'getProductPricing'] as $method) {
            $host = (new Cart())->$method(11, 1)['host']['host'];
            $this->assertMatchesRegularExpression('/^srv[A-Za-z0-9]{4}$/', $host);
        }
        $this->assertSame(200, verifyHostname(11, 'srvAa12')['status']);
        $this->assertSame(400, verifyHostname(11, 'badAa12')['status']);
        $this->assertSame(400, verifyHostname(11, 'srvAa123')['status']);
        $this->assertSame(400, verifyHostname(404, 'srvAa12')['status']);
        DB::table('products')->where('id', 11)->update(['host' => 'invalid JSON']);
        $this->assertSame(400, verifyHostname(11, 'srvAa12')['status']);
    }

    public function test_explicit_hostname_character_requirements_still_apply(): void
    {
        DB::table('products')->where('id', 11)->update([
            'host' => '{"prefix":"srv","rule":{"len_num":4,"upper":1,"lower":1,"num":1}}',
        ]);
        $this->assertSame(200, verifyHostname(11, 'srvAa12')['status']);
        // The legacy validator applies character rules to the whole hostname,
        // so the lower-case prefix also satisfies the lower-case requirement.
        $this->assertSame(200, verifyHostname(11, 'srvAA12')['status']);
        $this->assertSame(400, verifyHostname(11, 'srvaaaa')['status']);
        DB::table('products')->where('id', 11)->update([
            'host' => '{"prefix":"SRV","rule":{"len_num":4,"upper":1,"lower":1,"num":1}}',
        ]);
        $this->assertSame(400, verifyHostname(11, 'SRVAA12')['status']);
    }

    public function test_trial_counts_ignore_only_the_edited_existing_line_and_never_create_phantom_lines(): void
    {
        $cart = json_encode(['products' => [['pid' => 11, 'billingcycle' => 'ontrial', 'qty' => 1]]]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
        $this->assertFalse(judgeOntrialNum(404, 7, 1));
        $this->assertTrue(judgeOntrialNum(11, 7, 1));
        $this->assertFalse(judgeOntrialNum(11, 7, 2));
        $this->assertTrue(judgeOntrialNum(11, 7, 2, false, false, 0));
        $this->assertFalse(judgeOntrialNum(11, 7, 2, false, false, 4));
        $this->assertSame($cart, DB::table('cart_session')->value('cart_data'));
        DB::table('cart_session')->update(['cart_data' => json_encode(['products' => [['qty' => 1]]])]);
        $this->assertFalse(judgeOntrialNum(11, 7, 1));
    }

    public static function upstreamTrialResponses(): array
    {
        return [
            'empty override keeps local limit' => [['status' => 200, 'data' => ['product' => []]], 2, true],
            'resource stock does not override trial quota' => [['status' => 200, 'data' => ['product' => ['api_type' => 'resource', 'qty' => 100]]], 3, false],
            'explicit trial quota is enforced' => [['status' => 200, 'data' => ['product' => ['ontrial' => '1']]], 2, false],
            'explicit zero forbids trial' => [['status' => 200, 'data' => ['product' => ['ontrial' => 0]]], 1, false],
            'partial product is not unlimited' => [['status' => 200, 'data' => ['product' => ['qty' => 5]]], 1, false],
            'missing product is rejected' => [['status' => 200, 'data' => []], 1, false],
            'upstream failure is rejected' => [['status' => 500, 'msg' => 'failure'], 1, false],
        ];
    }

    #[DataProvider('upstreamTrialResponses')]
    public function test_upstream_trial_responses_preserve_limits_instead_of_ignoring_or_bypassing_them(array $response, int $quantity, bool $expected): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_pid' => 51]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://fixture.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-jwt', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn($response);
        $this->assertSame($expected, judgeOntrialNum(11, 7, $quantity));
        $this->assertSame(0, DB::table('host')->count());
        $this->assertSame(0, DB::table('cart_session')->count());
    }

    private function seedPrice(array $overrides): void
    {
        $row = ['type' => 'product', 'relid' => 11, 'currency' => 1];
        foreach (config('price_type') as [$cycle, $fee]) {
            $row[$cycle] = -1;
            $row[$fee] = 0;
        }
        DB::table('pricing')->insert(array_replace($row, $overrides));
    }
}
