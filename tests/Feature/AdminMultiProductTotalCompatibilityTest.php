<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminMultiProductTotalCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->createTables();
        DB::table('user')->insert(['id' => 1]);
        DB::table('clients')->insert(['id' => 7, 'credit' => 25, 'currency' => 1, 'groupid' => 0]);
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'rate' => 1, 'default' => 1,
        ]);

        // Keep the real admin.check middleware and pricing logic; omit only the
        // legacy admin constructor, which loads unrelated dashboard resources.
        $controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(OrderController::class, 'allowSystem'))
            ->setValue($controller, config('allow_system'));
        $controller->lang = get_system_langs();
        $this->app->instance(OrderController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_add_order_form_can_omit_all_empty_optional_arrays_and_promotion_code(): void
    {
        $this->seedProduct(11, '月付云服务器', 100, 10);

        // AddOrder's qs.stringify omits the empty per-product option/field
        // arrays and undefined overrides/code; these are the resulting keys.
        $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [2],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('products.0.name', '月付云服务器')
            ->assertJsonPath('products.0.qty', '2')
            ->assertJsonPath('products.0.product_setup_fee', '10.00')
            ->assertJsonPath('products.0.product_price', '100.00')
            ->assertJsonPath('products.0.product_price_total_recurring', '100.00')
            ->assertJsonPath('products.0.child', [])
            ->assertJsonPath('subtotal', '220.00')->assertJsonPath('total', '220.00')
            ->assertJsonPath('discount', '0.00')->assertJsonPath('saleproducts', '0.00');
    }

    public function test_sparse_product_rows_keep_their_options_and_do_not_save_custom_fields(): void
    {
        $this->seedProduct(51, '第一台云服务器', 100, 10);
        $this->seedProduct(52, '第二台云服务器', 200, 15);
        $this->seedOption(31, 131, 1, 'memory|内存', 'large|大内存', 20, 2, 51);
        $this->seedOption(32, 132, 4, 'disk|磁盘', 'capacity|GB', 3, 1, 52);
        foreach ([51, 52] as $id) {
            // A field ID equal to its product ID exposes the old preview's
            // updateCustomValue(fieldId, productId, ...) accidental write.
            DB::table('customfields')->insert([
                'id' => $id, 'relid' => $id, 'type' => 'product',
                'fieldname' => '用途', 'fieldtype' => 'text',
            ]);
            DB::table('customfieldsvalues')->insert([
                'id' => $id + 100, 'fieldid' => $id, 'relid' => $id,
                'value' => '原有服务字段'.$id, 'create_time' => 100, 'update_time' => 200,
            ]);
        }
        $before = DB::table('customfieldsvalues')->orderBy('id')->get()->toArray();

        $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [2 => 51, 7 => 52],
            'billingcycle' => [2 => 'monthly', 7 => 'monthly'],
            'qty' => [2 => 2, 7 => 3],
            'configoption' => [2 => [31 => 131], 7 => [32 => 4]],
            'customfield' => [2 => [51 => '预览输入一'], 7 => [52 => '预览输入二']],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.name', '第一台云服务器')
            ->assertJsonPath('products.0.child.0.option_name', '内存')
            ->assertJsonPath('products.0.child.0.suboption_name', '大内存')
            ->assertJsonPath('products.0.product_price_total_recurring', '120.00')
            ->assertJsonPath('products.1.name', '第二台云服务器')
            ->assertJsonPath('products.1.child.0.option_name', '磁盘')
            ->assertJsonPath('products.1.child.0.qty', '4')
            ->assertJsonPath('products.1.product_price_total_recurring', '212.00')
            ->assertJsonPath('subtotal', '948.00')->assertJsonPath('total', '948.00');

        $this->assertEquals($before, DB::table('customfieldsvalues')->orderBy('id')->get()->toArray());
    }

    public static function overridePrices(): array
    {
        return [
            'empty first and renewal prices use catalog' => ['', '', '132.00', '120.00', '10.00', '100.00', '20'],
            'zero renewal is free renewal' => ['', '0', '132.00', '0.00', '10.00', '100.00', '20'],
            'decimal zero renewal is free renewal' => ['', '0.00', '132.00', '0.00', '10.00', '100.00', '20'],
            'positive renewal changes recurring only' => ['', '90.25', '132.00', '90.25', '10.00', '100.00', '20'],
            'negative overrides use catalog' => ['-1', '-2', '132.00', '120.00', '10.00', '100.00', '20'],
            'zero first price includes options and waives setup' => ['0', '', '0.00', '120.00', '0.00', '0', '0.00'],
            'positive first price includes options and waives setup' => ['80.50', '', '80.50', '120.00', '0.00', '80.5', '0.00'],
        ];
    }

    #[DataProvider('overridePrices')]
    public function test_empty_and_explicit_override_prices_keep_their_pricing_meaning(
        string $initial, string $renewal, string $total, string $recurring,
        string $setup, string $productPrice, string $optionPrice
    ): void {
        $this->seedProduct(11, '覆盖价云服务器', 100, 10);
        $this->seedOption(31, 131, 1, 'memory|内存', 'large|大内存', 20, 2);

        $response = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [1],
            'configoption' => [[31 => 131]],
            'price_override' => [$initial], 'price_override_renew' => [$renewal], 'code' => '',
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('products.0.product_setup_fee', $setup)
            ->assertJsonPath('products.0.product_price_total_recurring', $recurring)
            ->assertJsonPath('subtotal', $total)->assertJsonPath('total', $total);

        $this->assertSame($productPrice, (string) $response->json('products.0.product_price'));
        $this->assertSame($optionPrice, (string) $response->json('products.0.child.0.suboption_price'));
    }

    public static function unavailableProductPrices(): array
    {
        return [
            'no pricing row' => ['missing'],
            'pricing exists only for another currency' => ['other_currency'],
            'requested cycle is disabled' => ['disabled'],
        ];
    }

    #[DataProvider('unavailableProductPrices')]
    public function test_unavailable_paid_product_price_returns_a_business_error(string $kind): void
    {
        $this->seedProduct(11, '未定价云服务器', 100, 10);
        if ($kind === 'missing') {
            DB::table('pricing')->delete();
        } elseif ($kind === 'other_currency') {
            DB::table('pricing')->update(['currency' => 2]);
        } else {
            DB::table('pricing')->update(['monthly' => -1]);
        }

        $response = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [1],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->assertStringContainsString('未定价云服务器', $response->json('msg'));
        $this->assertStringContainsString('CNY', $response->json('msg'));
    }

    public static function freeAndZeroPrices(): array
    {
        return [
            'free product without a pricing row' => ['free', false],
            'free product with a pricing row' => ['free', true],
            'zero catalog recurring product' => ['monthly', true],
        ];
    }

    #[DataProvider('freeAndZeroPrices')]
    public function test_free_and_zero_prices_do_not_divide_by_zero_with_a_fixed_client_rebate(
        string $cycle, bool $hasPrice
    ): void {
        $this->seedProduct(11, '免费云服务器', 0, 0);
        if ($cycle === 'free') {
            DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"free"}']);
        }
        if (!$hasPrice) {
            DB::table('pricing')->delete();
        }
        $this->seedFixedClientRebate(11, 10);

        $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => [$cycle], 'qty' => [2],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('subtotal', '0.00')->assertJsonPath('total', '0.00')
            ->assertJsonPath('products.0.product_price_total_recurring', '0.00');
    }

    public function test_upstream_product_without_options_does_not_reuse_previous_product_option_state(): void
    {
        $this->seedProduct(11, '普通云服务器', 100, 10);
        $this->seedProduct(12, '上游云服务器', 100, 10);
        DB::table('products')->where('id', 12)->update([
            'api_type' => 'zjmf_api', 'upstream_pid' => 123, 'upstream_version' => 1,
            'upstream_price_type' => 'percent', 'upstream_price_value' => 150,
        ]);
        $this->seedOption(31, 131, 1, 'memory|内存', 'large|大内存', 20, 2);
        $this->seedFixedClientRebate(12, 10);

        $single = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [12], 'billingcycle' => ['monthly'], 'qty' => [1],
        ])->assertOk()->assertJsonPath('status', 200);
        $mixed = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [2 => 11, 7 => 12],
            'billingcycle' => [2 => 'monthly', 7 => 'monthly'], 'qty' => [2 => 1, 7 => 1],
            'configoption' => [2 => [31 => 131]],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('products.1.child', []);

        $this->assertSame($single->json('products.0'), $mixed->json('products.1'));
        $this->assertSame(bcadd($single->json('total'), '132.00', 2), $mixed->json('total'));
    }

    public static function optionalConfigurationContainers(): array
    {
        return [
            'blank top level configuration' => [''],
            'blank product configuration row' => [[0 => '']],
        ];
    }

    #[DataProvider('optionalConfigurationContainers')]
    public function test_blank_optional_configuration_containers_are_treated_as_no_options(mixed $options): void
    {
        $this->seedProduct(11, '空配置云服务器', 100, 10);

        $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [1],
            'configoption' => $options, 'customfield' => '',
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('products.0.child', [])->assertJsonPath('total', '110.00');
    }

    public static function unfilledInitialPrices(): array
    {
        return [
            'omitted initial override' => [null],
            'cleared initial override' => [''],
        ];
    }

    #[DataProvider('unfilledInitialPrices')]
    public function test_unfilled_initial_override_still_applies_client_group_discount(?string $initial): void
    {
        $this->seedProduct(11, '客户折扣云服务器', 100, 10);
        $this->seedOption(31, 131, 1, 'memory|内存', 'large|大内存', 20, 2);
        DB::table('user_product_bates')->insert([
            'type' => 1, 'bates' => 90, 'products' => 11, 'user' => 0,
        ]);
        DB::table('user_products')->insert(['gid' => 11, 'pid' => 11]);

        $payload = [
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [1],
            'configoption' => [[31 => 131]],
        ];
        if ($initial !== null) {
            $payload['price_override'] = [$initial];
        }
        $this->postReadOnlyForm($payload)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('subtotal', '132.00')->assertJsonPath('saleproducts', '13.20')
            ->assertJsonPath('total', '118.80')
            ->assertJsonPath('products.0.product_price_total_recurring', '108.00');
    }

    public static function selectedOptionTypes(): array
    {
        return [
            'selection option' => [1, 131],
            'quantity option' => [4, 4],
        ];
    }

    #[DataProvider('selectedOptionTypes')]
    public function test_paid_option_without_a_price_returns_a_business_error(int $type, int $value): void
    {
        $this->seedProduct(11, '配置未定价云服务器', 100, 10);
        $this->seedOption(31, 131, $type, '配置项', '配置子项', 20, 2);
        DB::table('pricing')->where('type', 'configoptions')->delete();

        $response = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly'], 'qty' => [1],
            'configoption' => [[31 => $value]],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->assertStringContainsString('配置子项', $response->json('msg'));
        $this->assertStringContainsString('CNY', $response->json('msg'));
    }

    public static function freeOptionTypes(): array
    {
        return self::selectedOptionTypes() + ['quantity stage option' => [15, 4]];
    }

    #[DataProvider('freeOptionTypes')]
    public function test_free_options_without_pricing_remain_free_and_accept_names_without_delimiters(
        int $type, int $value
    ): void {
        $this->seedProduct(11, '免费配置云服务器', 100, 10);
        DB::table('products')->where('id', 11)->update(['pay_type' => '{"pay_type":"free"}']);
        $this->seedOption(31, 131, $type, '配置项', '配置子项', 20, 2);
        DB::table('pricing')->delete();

        $response = $this->postReadOnlyForm([
            'uid' => 7, 'pid' => [11], 'billingcycle' => ['free'], 'qty' => [2],
            'configoption' => [[31 => $value]],
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('products.0.child.0.option_name', '配置项')
            ->assertJsonPath('products.0.child.0.suboption_name', '配置子项')
            ->assertJsonPath('subtotal', '0.00')->assertJsonPath('total', '0.00')
            ->assertJsonPath('products.0.product_price_total_recurring', '0.00');

        $this->assertSame(0.0, (float) $response->json('products.0.child.0.suboption_price'));
        $this->assertSame(0.0, (float) $response->json('products.0.child.0.suboption_setup_fee'));
    }

    private function postReadOnlyForm(array $payload): TestResponse
    {
        $encoded = http_build_query($payload, '', '&', PHP_QUERY_RFC3986);
        parse_str($encoded, $parameters);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => 1])->call(
                'POST', '/admin/get_total', $parameters, [], [],
                ['CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_ACCEPT' => 'application/json'],
                $encoded
            );
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function seedProduct(int $id, string $name, int $monthly, int $setup): void
    {
        DB::table('products')->insert([
            'id' => $id, 'name' => $name,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 0]),
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => $id, 'currency' => 1,
            'monthly' => $monthly, 'msetupfee' => $setup,
        ]);
    }

    private function seedOption(
        int $id, int $subId, int $type, string $name, string $subName, int $monthly, int $setup, int $pid = 11
    ): void {
        DB::table('product_config_links')->insert(['pid' => $pid, 'gid' => $id]);
        DB::table('product_config_options')->insert([
            'id' => $id, 'gid' => $id, 'option_type' => $type, 'option_name' => $name,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => $subId, 'config_id' => $id, 'option_name' => $subName,
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => $subId, 'currency' => 1,
            'monthly' => $monthly, 'msetupfee' => $setup,
        ]);
    }

    private function seedFixedClientRebate(int $pid, int $amount): void
    {
        DB::table('user_product_bates')->insert([
            'type' => 2, 'bates' => $amount, 'products' => $pid, 'user' => 0,
        ]);
        DB::table('user_products')->insert(['gid' => $pid, 'pid' => $pid]);
    }

    private function createTables(): void
    {
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->decimal('credit', 10, 2);
            $table->integer('currency');
            $table->integer('groupid');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['code', 'prefix', 'suffix'] as $column) {
                $table->string($column);
            }
            $table->decimal('rate', 10, 2);
            $table->integer('default');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['name', 'pay_type', 'api_type', 'upstream_price_type'] as $column) {
                $table->text($column)->default('');
            }
            $table->integer('upstream_version')->default(0);
            $table->integer('upstream_pid')->default(0);
            $table->decimal('upstream_price_value', 10, 2)->default(0);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(-1);
            $table->decimal('msetupfee', 10, 2)->default(0);
        });
        Schema::create('promo_code', function (Blueprint $table) {
            $table->string('code');
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            foreach (['type', 'products', 'user'] as $column) {
                $table->integer($column);
            }
            $table->decimal('bates', 10, 2);
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['gid', 'order', 'hidden'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->integer('option_type');
            $table->string('option_name');
            $table->integer('is_discount')->default(1);
            $table->integer('is_rebate')->default(1);
            $table->integer('qty_minimum')->default(1);
            $table->integer('qty_maximum')->default(100);
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('sort_order')->default(0);
            $table->integer('config_id');
            $table->string('option_name');
            $table->integer('qty_minimum')->default(1);
            $table->integer('qty_maximum')->default(100);
        });
        Schema::create('customfields', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('relid');
            foreach (['type', 'fieldname', 'description', 'fieldtype', 'fieldoptions', 'regexpr'] as $column) {
                $table->text($column)->default('');
            }
            $table->integer('required')->default(0);
            $table->integer('sortorder')->default(0);
        });
        Schema::create('customfieldsvalues', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('fieldid');
            $table->integer('relid');
            $table->text('value');
            $table->integer('create_time');
            $table->integer('update_time');
        });
    }
}
