<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminOrderConfigurationLoadTest extends TestCase
{
    private const CYCLES = [
        'free', 'onetime', 'hour', 'day', 'monthly', 'quarterly', 'semiannually',
        'annually', 'biennially', 'triennially', 'fourly', 'fively', 'sixly',
        'sevenly', 'eightly', 'ninely', 'tenly', 'ontrial',
    ];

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
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '元', 'default' => 1,
        ]);

        // Omit only the admin authentication constructor. The nested Home Cart
        // controller must be resolved and constructed normally by controller().
        $controller = (new \ReflectionClass(OrderController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(OrderController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function configurations(): array
    {
        return [
            'ordinary priced option and custom field' => ['ordinary'],
            'OS recognized by name with ordinary option type' => ['system'],
            'datacenter and quantity options' => ['datacenter'],
            'product without a configuration group' => ['empty'],
        ];
    }

    #[DataProvider('configurations')]
    public function test_product_configuration_loads_through_the_real_cart_controller(string $kind): void
    {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        if ($kind !== 'empty') {
            DB::table('product_config_groups')->insert(['id' => 21, 'name' => '配置组']);
            DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        }
        if ($kind === 'ordinary') {
            $this->seedOption(31, 1, 'memory|内存', 'memory|8 GB');
            DB::table('customfields')->insert([
                'id' => 51, 'type' => 'product', 'relid' => 11,
                'fieldname' => '用途', 'fieldtype' => 'dropdown',
                'fieldoptions' => '开发,测试', 'required' => 1,
            ]);
        } elseif ($kind === 'system') {
            // A type-5-only fix must not satisfy this regression.
            $this->seedOption(31, 1, 'system|操作系统', 'ubuntu|Ubuntu^22.04');
        } elseif ($kind === 'datacenter') {
            $this->seedOption(31, 12, 'location|机房', 'hongkong|CN^中国^香港');
            $this->seedOption(32, 4, 'disk|磁盘容量', 'disk|GB');
        }

        $response = $this->getReadOnly('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('product.id', 11)
            ->assertJsonPath('product.name', '配置测试产品')
            ->assertJsonPath('product.child.1.2.product_price', 10)
            ->assertJsonPath('product.child.1.2.billingcycle', 'monthly');
        $this->assertIsArray($response->json('option'));
        $this->assertIsArray($response->json('custom_fields'));

        if ($kind === 'empty') {
            $response->assertExactJsonStructure([
                'status', 'msg', 'product', 'option', 'custom_fields',
                'identify', 'action', 'is_sale', 'per_page_limit',
            ])->assertJsonPath('option', [])->assertJsonPath('custom_fields', []);
        } elseif ($kind === 'ordinary') {
            $response->assertJsonPath('option.0.option_type', 1)
                ->assertJsonPath('option.0.option_name', '内存')
                ->assertJsonPath('option.0.child.0.id', 131)
                ->assertJsonPath('option.0.child.0.option_name', '8 GB')
                ->assertJsonPath('option.0.child.0.child.1.monthly', 5)
                ->assertJsonPath('custom_fields.0.dropdown_option', ['开发', '测试']);
        } elseif ($kind === 'system') {
            $response->assertJsonPath('option.0.option_type', 1)
                ->assertJsonPath('option.0.option_name', '操作系统')
                ->assertJsonPath('option.0.child.ubuntu.system', 'ubuntu')
                ->assertJsonPath('option.0.child.ubuntu.child.0.id', 131)
                ->assertJsonPath('option.0.child.ubuntu.child.0.version', '22.04')
                ->assertJsonPath('option.0.child.ubuntu.child.0.child.1.monthly', 5);
        } else {
            $response->assertJsonCount(2, 'option')
                ->assertJsonPath('option.0.option_type', 12)
                ->assertJsonPath('option.0.child.中国.country_code', 'CN')
                ->assertJsonPath('option.0.child.中国.area.0.area_zh', '香港')
                ->assertJsonPath('option.1.option_type', 4)
                ->assertJsonPath('option.1.qty_minimum', 1)
                ->assertJsonPath('option.1.qty_maximum', 100)
                ->assertJsonPath('option.1.child.0.id', 132);
        }
    }

    public static function billingCycles(): array
    {
        return [
            'free product' => ['free', false, [], ['free']],
            'zero priced one time product' => ['onetime', false, ['onetime' => 0], ['onetime']],
            'recurring excludes negative prices and includes zero' => [
                'recurring', false, ['monthly' => 0, 'annually' => 120], ['monthly', 'annually'],
            ],
            'trial is appended to recurring periods' => [
                'recurring', true, ['monthly' => 10], ['monthly', 'ontrial'],
            ],
        ];
    }

    public static function optionLabels(): array
    {
        return [
            'no pipe' => ['内存', '8 GB', '内存', '8 GB'],
            'empty second segment' => ['memory|', 'ram||ignored', 'memory|', 'ram||ignored'],
            'zero second segment' => ['memory|0', 'ram|0|ignored', 'memory|0', 'ram|0|ignored'],
            'multiple pipes' => ['memory|内存|ignored', 'ram|8 GB|ignored', '内存', '8 GB'],
        ];
    }

    #[DataProvider('optionLabels')]
    public function test_ordinary_option_labels_preserve_legacy_pipe_fallback(
        string $name, string $subName, string $label, string $subLabel
    ): void {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        $this->seedConfigurationGroup();
        $this->seedOption(31, 1, $name, $subName);

        $response = $this->getReadOnly('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('option.0.option_name', $label)
            ->assertJsonPath('option.0.child.0.id', 131)
            ->assertJsonPath('option.0.child.0.option_name', $subLabel);
        $this->assertSame(5.0, (float) $response->json('option.0.child.0.child.1.monthly'));
        $this->assertSame($response->json('option.0.child'), $response->json('option.0.sub'));
    }

    public static function osLabels(): array
    {
        return [
            'no separators and known OS icon' => ['Ubuntu22.04', 'ubuntu', 'Ubuntu22.04', 3],
            'no caret and unknown OS icon' => ['custom|CustomOS', 'customos', 'CustomOS', 9],
            'empty caret segment' => ['ubuntu|Ubuntu^', 'ubuntu^', 'Ubuntu^', 9],
            'zero caret segment' => ['ubuntu|Ubuntu^0', 'ubuntu^', 'Ubuntu^0', 9],
            'multiple caret and pipe segments' => ['ubuntu|Ubuntu^22.04^ignored|ignored', 'ubuntu', '22.04', 3],
        ];
    }

    #[DataProvider('osLabels')]
    public function test_os_options_preserve_version_group_and_icon(
        string $subName, string $system, string $version, int $icon
    ): void {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        $this->seedConfigurationGroup();
        $this->seedOption(31, 5, '操作系统', $subName);
        $svg = file_get_contents(public_path("upload/common/system/{$icon}.svg"));
        $this->assertNotFalse($svg);

        $response = $this->getReadOnly('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('option.0.option_name', '操作系统')
            ->assertJsonPath("option.0.child.{$system}.system", $system)
            ->assertJsonPath("option.0.child.{$system}.ico_url", 'data:image/svg+xml;base64,'.base64_encode($svg))
            ->assertJsonPath("option.0.child.{$system}.child.0.id", 131)
            ->assertJsonPath("option.0.child.{$system}.child.0.version", $version)
            ->assertJsonMissingPath("option.0.child.{$system}.child.0.option_name");
        $this->assertSame(5.0, (float) $response->json("option.0.child.{$system}.child.0.child.1.monthly"));
        $this->assertSame($response->json('option.0.child'), $response->json('option.0.sub'));
    }

    public static function datacenterLabels(): array
    {
        return [
            'no separators' => ['香港', '', '', ''],
            'two caret fields' => ['hk|CN^中国', 'CN', '中国', ''],
            'empty region' => ['hk|CN^中国^', 'CN', '中国', ''],
            'zero region' => ['hk|CN^中国^0^ignored', 'CN', '中国', ''],
            'zero country label' => ['hk|CN^0', '', '', ''],
            'extra fields' => ['hk|CN^中国^香港^ignored|ignored', 'CN', '中国', '香港'],
        ];
    }

    #[DataProvider('datacenterLabels')]
    public function test_datacenter_options_preserve_legacy_country_and_area_group(
        string $subName, string $countryCode, string $countryLabel, string $area
    ): void {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        $this->seedConfigurationGroup();
        $this->seedOption(31, 12, '机房', $subName);

        $response = $this->getReadOnly('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('option.0.option_name', '机房');
        $group = $response->json('option.0.child')[$countryLabel];
        $this->assertSame($countryCode, $group['country_code']);
        $this->assertSame(131, $group['area'][0]['id']);
        $this->assertSame($countryCode, $group['area'][0]['country_code']);
        $this->assertSame($countryLabel, $group['area'][0]['option_name']);
        $this->assertSame($area, $group['area'][0]['area']);
        $this->assertSame($area, $group['area'][0]['area_zh']);
        $this->assertSame(5.0, (float) $group['area'][0]['child'][1]['monthly']);
        $this->assertSame($response->json('option.0.child'), $response->json('option.0.sub'));
    }

    public function test_missing_suboptions_and_prices_keep_the_existing_empty_option_shapes(): void
    {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        $this->seedConfigurationGroup();
        $this->seedOption(31, 1, '空配置', '已删除子项');
        $this->seedOption(32, 12, '机房', 'CN^中国^香港');
        $this->seedOption(33, 5, '操作系统', 'Ubuntu^22.04');
        DB::table('product_config_options_sub')->where('id', 131)->delete();
        DB::table('pricing')->where('type', 'configoptions')->whereIn('relid', [131, 132, 133])->delete();
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0]);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 133, 'currency' => 2, 'monthly' => 5]);

        $this->getReadOnly('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(3, 'option')
            ->assertJsonPath('option.0.sub', null)->assertJsonMissingPath('option.0.child')
            ->assertJsonPath('option.1.sub', null)->assertJsonMissingPath('option.1.child')
            ->assertJsonPath('option.2.sub', [])->assertJsonPath('option.2.child', []);
    }

    public function test_product_deleted_during_configuration_load_returns_product_not_found(): void
    {
        $this->seedProduct('recurring', false, ['monthly' => 10]);
        $removed = false;
        DB::listen(function (QueryExecuted $query) use (&$removed): void {
            if (!$removed && str_contains($query->sql, 'products') && preg_match('/^select\b/i', ltrim($query->sql))) {
                $removed = true;
                DB::table('products')->where('id', 11)->delete();
            }
        });

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('产品不存在'));
        $this->assertTrue($removed);
        $this->assertDatabaseMissing('products', ['id' => 11]);
    }

    #[DataProvider('billingCycles')]
    public function test_payment_period_response_preserves_frontend_labels_and_values(
        string $payType, bool $trial, array $prices, array $expectedCycles
    ): void {
        $this->seedProduct($payType, $trial, $prices);

        $response = $this->getReadOnly('/admin/order/create_page?pid=11&flag=1')->assertOk();

        $labels = [
            'free' => '免费', 'onetime' => '一次性', 'monthly' => '月付',
            'annually' => '年付', 'ontrial' => '试用',
        ];
        $this->assertSame(array_map(
            fn (string $cycle) => ['value' => $cycle, 'label' => $labels[$cycle]],
            $expectedCycles
        ), $response->json('data.product.cycle'));
    }

    public function test_base_order_page_accepts_an_omitted_flag(): void
    {
        foreach (['', '?flag=0', '?uid=7'] as $query) {
            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page'.$query)
                ->assertOk()->assertJsonPath('msg', lang('SUCCESS MESSAGE'))
                ->assertJsonPath('data.users', [])->assertJsonPath('data.default', []);
        }
    }

    public static function missingCycleSelections(): array
    {
        return [['?flag=1'], ['?flag=1&pid=0'], ['?flag=1&pid=999']];
    }

    #[DataProvider('missingCycleSelections')]
    public function test_cycle_lookup_rejects_a_missing_product_without_a_warning(string $query): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page'.$query)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '产品不存在');
    }

    public static function emptyPayTypes(): array
    {
        return [[''], ['{'], ['null'], ['[]'], ['"recurring"']];
    }

    #[DataProvider('emptyPayTypes')]
    public function test_cycle_lookup_rejects_an_unusable_billing_configuration(string $payType): void
    {
        $this->seedProduct();
        DB::table('products')->where('id', 11)->update(['pay_type' => $payType]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page?flag=1&pid=11')
            ->assertOk()->assertJsonPath('status', 400);
    }

    public function test_missing_pricing_does_not_offer_zero_price_paid_cycles(): void
    {
        $this->seedProduct();
        DB::table('pricing')->delete();
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/order/create_page?flag=1&pid=11')
            ->assertOk()->assertJsonPath('msg', lang('SUCCESS MESSAGE'))->assertJsonPath('data.product.cycle', []);
    }

    public function test_configuration_lookup_rejects_missing_records(): void
    {
        foreach (['', '?pid=999'] as $query) {
            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/orders/set_config'.$query)
                ->assertOk()->assertJsonPath('status', 400);
        }
        $this->seedProduct();
        DB::table('currencies')->delete();
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/orders/set_config?pid=11')
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '默认货币未配置');
    }

    public function test_empty_trial_requirements_return_an_empty_error_list(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['email', 'phonenumber', 'wechat_id'] as $column) {
                $table->string($column)->default('');
            }
        });
        $this->assertSame([], $this->app->make(OrderController::class)->checkProduct([], 7));
    }

    private function getReadOnly(string $url): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => 1])->getJson($url);
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }

    private function seedProduct(string $payType = 'recurring', bool $trial = false, array $prices = []): void
    {
        DB::table('products')->insert([
            'id' => 11, 'name' => '配置测试产品',
            'pay_type' => json_encode(['pay_type' => $payType, 'pay_ontrial_status' => (int) $trial]),
            'host' => json_encode(['rule' => 'test']), 'password' => '{}',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1,
            ...$prices,
        ]);
    }

    private function seedOption(int $id, int $type, string $name, string $subName): void
    {
        DB::table('product_config_options')->insert([
            'id' => $id, 'gid' => 21, 'option_type' => $type, 'option_name' => $name,
            'qty_minimum' => 1, 'qty_maximum' => 100,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => $id + 100, 'config_id' => $id, 'option_name' => $subName,
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => $id + 100, 'currency' => 1, 'monthly' => 5,
        ]);
    }

    private function seedConfigurationGroup(): void
    {
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => '配置组']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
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
        Schema::create('currencies', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['code', 'prefix', 'suffix'] as $column) {
                $table->string($column);
            }
            $table->integer('default');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id')->primary();
            foreach (['name', 'description', 'pay_type', 'host', 'password'] as $column) {
                $table->text($column)->default('');
            }
            $table->integer('allow_qty')->default(1);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            foreach (self::CYCLES as $column) {
                $table->decimal($column, 10, 2)->default(-1);
            }
            $table->decimal('msetupfee', 10, 2)->default(0);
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
        Schema::create('product_config_groups', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('description')->default('');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('option_type');
            $table->string('option_name');
            foreach (['order', 'hidden', 'linkage_pid', 'qty_minimum', 'qty_maximum'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name');
            $table->integer('sort_order')->default(0);
        });
    }
}
