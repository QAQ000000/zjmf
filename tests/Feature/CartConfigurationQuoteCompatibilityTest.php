<?php

namespace Tests\Feature;

use App\Services\Cart\CheckoutCallbacks;
use App\Services\Cart\CheckoutChannel;
use App\Services\Cart\CheckoutProductItems;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductConfiguration;
use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Models\Product;
use App\Services\Logic\Cart;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartConfigurationQuoteCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        $this->app->instance('request', Request::create('/cart/get_total', 'POST'));

        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('option_type');
            $table->string('option_name');
            $table->string('unit')->default('');
            foreach (['hidden', 'order', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name');
            foreach (['hidden', 'sort_order', 'qty_minimum', 'qty_maximum'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('code');
            $table->string('prefix');
            $table->string('suffix');
            $table->integer('default');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['name', 'description', 'host', 'password', 'pay_type', 'api_type', 'upstream_price_type'] as $column) {
                $table->text($column)->default('');
            }
            foreach (['allow_qty', 'upstream_price_value', 'upstream_version', 'hidden', 'stock_control', 'qty'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2);
            $table->decimal('msetupfee', 10, 2);
            foreach (['hour', 'day', 'ontrial', 'quarterly'] as $column) {
                $table->decimal($column, 10, 2)->default(-1);
            }
            foreach (['hsetupfee', 'dsetupfee', 'ontrialfee', 'qsetupfee'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('groupid');
            $table->integer('currency')->default(1);
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            $table->integer('type');
            $table->decimal('bates', 10, 2);
            $table->integer('products');
            $table->integer('user');
        });
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1,
        ]);
        DB::table('products')->insert([
            'id' => 11, 'name' => '合成报价测试产品',
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1]),
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1,
            'monthly' => '10.25', 'msetupfee' => '2.25',
        ]);
    }

    public function test_quote_filter_accepts_omitted_configuration_for_a_product_without_options(): void
    {
        $this->assertSame([], (new ConfigOptions())->filterConfigOptions(11, null));
    }

    public static function shortCycles(): iterable
    {
        yield 'hour product' => ['hour', 'hour', ['pay_hour_cycle' => '2'], true];
        yield 'day product' => ['day', 'day', ['pay_day_cycle' => 2], true];
        yield 'free base with valid trial and fallback unit' => ['free', 'ontrial', ['pay_ontrial_cycle' => 2, 'pay_ontrial_status' => 1], true];
        yield 'one-time base with valid trial' => ['onetime', 'ontrial', ['pay_ontrial_cycle' => 2, 'pay_ontrial_status' => 1, 'pay_ontrial_cycle_type' => 'hour'], true];
        yield 'missing hours' => ['recurring', 'hour', [], false];
        yield 'zero days' => ['recurring', 'day', ['pay_day_cycle' => 0], false];
        yield 'invalid trial unit' => ['recurring', 'ontrial', ['pay_ontrial_cycle' => 2, 'pay_ontrial_status' => 1, 'pay_ontrial_cycle_type' => 'week'], false];
        yield 'invalid trial conditions' => ['recurring', 'ontrial', ['pay_ontrial_cycle' => 2, 'pay_ontrial_status' => 1, 'pay_ontrial_condition' => 'email'], false];
        yield 'disabled trial' => ['recurring', 'ontrial', ['pay_ontrial_cycle' => 2, 'pay_ontrial_status' => 0], false];
    }

    #[DataProvider('shortCycles')]
    public function test_short_cycle_display_and_both_purchase_quotes_agree(
        string $payType, string $cycle, array $settings, bool $available
    ): void {
        DB::table('products')->where('id', 11)->update(['pay_type' => json_encode(['pay_type' => $payType, ...$settings])]);
        DB::table('pricing')->where('relid', 11)->update([$cycle => 5]);

        $this->assertSame($available, (new Product())->checkProductPrice(11, $cycle, 1));
        $this->assertSame($available, in_array($cycle, array_column((new Cart())->getProductCycle(11, 1)['cycle'], 'billingcycle'), true));
        $home = $this->quote(['billingcycle' => $cycle]);
        $request = Request::create('/openapi/products/total', 'POST', ['product_id' => 11, 'billingcycle' => $cycle]);
        $this->app->instance('request', $request);
        $api = (new OpenApiCartController())->productsTotal();
        $this->assertSame($available ? 200 : 400, $home['status']);
        $this->assertSame($available ? 200 : 400, $api['status']);
        if ($available) {
            $this->assertSame('5.00', $home['products']['total']);
            $this->assertGreaterThan(0, $home['products']['duration']);
        }
    }

    public function test_shared_calendar_rejects_invalid_short_cycles_and_keeps_calendar_months(): void
    {
        $start = strtotime('2026-06-01 01:00:00');
        $this->assertSame(strtotime('2026-06-03 01:00:00'), getNextTime('ontrial', 2, $start, ''));
        $this->assertSame(strtotime('2026-07-01 01:00:00'), getNextTime('monthly', 0, $start));
        $this->assertSame(0, getNextTime('free', 0, $start));
        $this->assertFalse(getNextTime('hour', 0, $start));
        $this->assertFalse(getNextTime('day', '1.5', $start));
        $this->assertFalse(getNextTime('ontrial', 2, $start, 'week'));
    }

    public function test_ssr_skips_empty_first_choices_and_does_not_divide_by_a_zero_base_price(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('pricing')->where('relid', 11)->update(['monthly' => 0, 'msetupfee' => 0, 'quarterly' => 15]);
        $product = (new Cart())->getProductCycle(11, 1);
        $request = Request::create('/cart?action=configureproduct', 'GET', ['pid' => 11, 'currencyid' => 1]);
        $request->attributes->set('uid', 0);
        $this->app->instance('request', $request);

        $cart = new class($product) {
            public function __construct(private array $product) {}

            public function setConfig()
            {
                return [
                    'status' => 200, 'product' => $this->product, 'custom_fields' => [], 'hosts' => [],
                    'links' => [['sub_id' => null]], 'dafault_currencyid' => 1, 'currency' => [['id' => 1]],
                    'option' => [
                        ['id' => 31, 'option_type' => 12, 'sub' => [['area' => []]]],
                        ['id' => 32, 'option_type' => 4, 'sub' => []],
                        ['id' => 33, 'option_type' => 1, 'sub' => []],
                        ['id' => 34, 'option_type' => 5],
                    ],
                ];
            }
        };
        $view = new class extends ViewCartController {
            public function __construct() {}

            public function cartGroupTpl(\think\Request $request, $order_frm_tpl = "", $tpl_type = "") {}

            public function configure($request, $cart): array
            {
                return $this->confProductFun($request, $cart, ['pid' => 11]);
            }
        };
        $this->app->bind(ProductConfiguration::class, fn () => $cart);
        $input = new \think\Request();
        $data = $view->configure($input, HomeCartContext::forRequest($input));

        $this->assertSame(['0.00', '15.00'], array_column($data['CartConfig']['product']['cycle'], 'total'));
        $this->assertSame([], array_column($data['CartConfig']['product']['cycle'], 'cycle_discount'));
        $this->assertArrayNotHasKey('ErrorMsg', $data);
    }

    public function test_direct_cart_filter_accepts_omitted_configuration_for_a_product_without_options(): void
    {
        $this->assertSame([], (new Shop(0))->configfilter(11, null));
    }

    public function test_quote_filter_does_not_add_unsubmitted_options_when_default_options_exist(): void
    {
        $this->seedOptions();
        $filter = new ConfigOptions();

        $this->assertSame([], $filter->filterConfigOptions(11, null));
        $this->assertSame([], $filter->filterConfigOptions(11, []));
        $this->assertSame([31 => '131'], $filter->filterConfigOptions(11, [31 => '131']));
    }

    public function test_direct_cart_filter_preserves_existing_defaults_for_omitted_configuration(): void
    {
        $this->seedOptions();
        $filter = new Shop(0);

        $expected = [31 => 131, 32 => '', 33 => 2];
        $this->assertSame($expected, $filter->configfilter(11, []));
        $this->assertSame($expected, $filter->configfilter(11, null));
    }

    public static function omittedConfigurations(): array
    {
        return [
            'missing field' => [[]],
            'null field' => [['configoption' => null]],
            'empty array' => [['configoption' => []]],
        ];
    }

    #[DataProvider('omittedConfigurations')]
    public function test_real_home_quote_accepts_no_configuration_for_a_product_without_options(array $input): void
    {
        $quote = $this->quote($input);

        $this->assertSame(200, $quote['status']);
        $this->assertSame([], $quote['products']['child']);
        $this->assertSame('10.25', $quote['products']['product_price']);
        $this->assertSame('2.25', $quote['products']['product_setup_fee']);
        $this->assertSame('12.50', $quote['products']['total']);
        $this->assertSame('2.25', $quote['products']['setupfee_total']);
    }

    public function test_cart_options_keep_the_selected_os_icon_and_unknown_fallback(): void
    {
        Schema::create('product_config_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('description');
        });
        Schema::table('product_config_options', fn (Blueprint $table) => $table->integer('linkage_pid')->default(0));
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => 'OS', 'description' => '']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 21, 'option_type' => 5, 'option_name' => 'os|OS']);
        foreach ([131 => 'win|Windows^2022', 132 => 'rocky|Rocky^9'] as $id => $label) {
            DB::table('product_config_options_sub')->insert(['id' => $id, 'config_id' => 31, 'option_name' => $label]);
            DB::table('pricing')->insert([
                'type' => 'configoptions', 'relid' => $id, 'currency' => 1, 'monthly' => '0.00', 'msetupfee' => '0.00',
            ]);
        }
        config(['system' => '/upload/common/system/', 'allow_system' => ['os']]);
        $icons = (new CartController())->getOptions(11, 1)[0]['child'];

        $windows = svgBase64EncodeImage(public_path('upload/common/system/1.svg'));
        $fallback = svgBase64EncodeImage(public_path('upload/common/system/9.svg'));
        $this->assertNotEmpty($windows);
        $this->assertNotEmpty($fallback);
        $this->assertNotSame($windows, $fallback);
        $this->assertSame($windows, $icons['windows']['ico_url']);
        $this->assertSame($fallback, $icons['rocky']['ico_url']);
    }

    public function test_real_home_quote_keeps_valid_selected_option_prices_and_omits_other_options(): void
    {
        $this->seedOptions();

        $quote = $this->quote(['configoption' => [31 => '131'], 'qty' => 2]);

        $this->assertSame(200, $quote['status']);
        $this->assertCount(1, $quote['products']['child']);
        $option = $quote['products']['child'][0];
        $this->assertSame('内存', $option['option_name']);
        $this->assertSame('8 GB', $option['suboption_name']);
        $this->assertSame('4.50', $option['suboption_price']);
        $this->assertSame('1.25', $option['suboption_setup_fee']);
        $this->assertSame('5.75', $option['suboption_price_total']);
        $this->assertSame('36.50', $quote['products']['total']);
        $this->assertSame('7.00', $quote['products']['setupfee_total']);
        $this->assertSame('14.75', $quote['products']['signal_price']);
        $this->assertSame('3.50', $quote['products']['signal_setupfee']);
    }

    public function test_quote_and_checkout_preserve_the_callers_decimal_scale(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('type')->default('');
            $table->integer('p_uid')->default(0);
        });
        Schema::create('customfields', function (Blueprint $table) {
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder');
        });
        DB::table('clients')->insert(['id' => 7, 'groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 1, 'bates' => '80.00', 'products' => 5, 'user' => 5]);
        $unused = static function (): never {
            throw new \LogicException('Unexpected checkout callback');
        };
        $originalScale = bcscale(0);
        try {
            $quote = $this->quote(['qty' => 2]);
            $this->assertSame('25.00', $quote['products']['total']);
            $this->assertSame(0, bcscale());

            $checkout = app(CheckoutProductItems::class)->prepare(
                7, ['products' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2]]],
                ['currency' => 1], 'balance', 0, false, CheckoutChannel::Home,
                new CheckoutCallbacks($unused, $unused, $unused, $unused)
            );
            $this->assertSame('20.00', $checkout['total']);
            $discount = array_column($checkout['product_items'][0]['invoices_items'], 'amount', 'type');
            $this->assertSame('-2.50', $discount['discount']);
            $this->assertSame(0, bcscale());
        } finally {
            bcscale($originalScale);
        }
    }

    public static function suppliers(): iterable
    {
        yield 'already priced legacy ZJMF' => ['zjmf_api', 0, 12.50];
        yield 'ZJMF percentage' => ['zjmf_api', 1, 18.75];
        yield 'resource grade' => ['resource', 0, 10.00];
    }

    #[DataProvider('suppliers')]
    public function test_three_product_quotes_use_the_same_supplier_pricing(string $driver, int $version, float $expected): void
    {
        require_once __DIR__.'/../Fixtures/cart-resource-pricing.php';
        DB::table('products')->where('id', 11)->update([
            'api_type' => $driver, 'upstream_version' => $version, 'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
        ]);

        $home = $this->quote([]);
        $request = Request::create('/openapi/products/total', 'POST', [
            'product_id' => 11, 'pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1,
        ]);
        $this->app->instance('request', $request);
        $products = (new OpenApiCartController())->productsTotal();
        $goods = (new OpenApiCartController())->goodsTotal();

        $this->assertSame(200, $home['status']);
        $this->assertSame(200, $products['status']);
        $this->assertSame(200, $goods['status']);
        $this->assertEquals($expected, $home['products']['total']);
        $this->assertEquals($expected, $products['data']['total']);
        $this->assertEquals($expected, $goods['data']['products']['total']);
        $this->assertArrayHasKey('currency', $home);
        $this->assertArrayHasKey('duration', $home['products']);
        $this->assertArrayNotHasKey('currency', $goods['data']);
        $this->assertArrayNotHasKey('duration', $goods['data']['products']);
        $this->assertSame(['total', 'sale_total'], array_keys($products['data']));
    }

    private function quote(array $input): array
    {
        $request = Request::create('/cart/get_total', 'POST', array_replace([
            'pid' => 11, 'billingcycle' => 'monthly', 'currencyid' => 1, 'qty' => 1,
        ], $input));
        $request->attributes->set('uid', 0);
        $this->app->instance('request', $request);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            // Exercise the actual controller and pricing/filtering services.
            return (new CartController())->getTotal();
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function seedOptions(): void
    {
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        foreach ([31 => 1, 32 => 3, 33 => 4, 34 => 20] as $id => $type) {
            DB::table('product_config_options')->insert([
                'id' => $id, 'gid' => 21, 'option_type' => $type,
                'option_name' => $id === 31 ? 'memory|内存' : 'unsubmitted|未提交配置',
                'qty_minimum' => 2, 'qty_maximum' => 10,
            ]);
            DB::table('product_config_options_sub')->insert([
                'id' => $id + 100, 'config_id' => $id,
                'option_name' => $id === 31 ? 'memory|8 GB' : '未提交子项',
            ]);
            DB::table('pricing')->insert([
                'type' => 'configoptions', 'relid' => $id + 100, 'currency' => 1,
                'monthly' => $id === 31 ? '4.50' : '99.00', 'msetupfee' => '1.25',
            ]);
        }
    }
}
