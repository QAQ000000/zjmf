<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\DownController;
use App\Http\Controllers\OpenApi\DownloadsController;
use App\Http\LegacyRequest;
use App\Services\Logic\Cart;
use App\Services\Logic\Product;
use App\Services\Logic\ProductDisplayCycle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class ProductDisplayCycleTest extends TestCase
{
    use ProductEditDatabase;

    private const FEES = [
        'hour' => 'hsetupfee', 'day' => 'dsetupfee', 'monthly' => 'msetupfee',
        'quarterly' => 'qsetupfee', 'semiannually' => 'ssetupfee', 'annually' => 'asetupfee',
        'biennially' => 'bsetupfee', 'triennially' => 'tsetupfee', 'fourly' => 'foursetupfee',
        'fively' => 'fivesetupfee', 'sixly' => 'sixsetupfee', 'sevenly' => 'sevensetupfee',
        'eightly' => 'eightsetupfee', 'ninely' => 'ninesetupfee', 'tenly' => 'tensetupfee',
    ];

    public static function cycles(): iterable
    {
        foreach (self::FEES as $cycle => $fee) {
            yield $cycle => [$cycle, $fee];
        }
    }

    #[DataProvider('cycles')]
    public function test_each_display_cycle_takes_its_matching_fee_and_keeps_decimal_types(string $cycle, string $fee): void
    {
        $pricing = array_replace(array_fill_keys(array_keys(self::FEES), '-1.00'), [$cycle => '0.00']);
        $pricing[$fee] = '1.25';

        $this->assertSame([
            'product_price' => '0.00', 'setup_fee' => '1.25',
            'billingcycle' => $cycle, 'billingcycle_zh' => lang(strtoupper($cycle)),
        ], ProductDisplayCycle::select($pricing, includeShortCycles: true));
    }

    public function test_selection_stops_at_the_first_match_and_does_not_read_excluded_columns(): void
    {
        $short = ['hour' => '0.00', 'hsetupfee' => '2.50'];
        $monthly = ['monthly' => 0, 'msetupfee' => 2];

        $this->assertSame('hour', ProductDisplayCycle::select($short + $monthly, includeShortCycles: true)['billingcycle']);
        $this->assertSame([
            'product_price' => 0, 'setup_fee' => 2,
            'billingcycle' => 'monthly', 'billingcycle_zh' => lang('MONTHLY'),
        ], ProductDisplayCycle::select($monthly, includeShortCycles: false));
        $this->assertNull(ProductDisplayCycle::select(array_fill_keys(array_keys(self::FEES), -1), includeShortCycles: true));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_all_ten_call_paths_keep_their_display_price_and_download_response_contracts(): void
    {
        require __DIR__.'/../Fixtures/product-display-agent-pricing.php';

        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'currencies', 'products', 'product_groups',
            'product_first_groups', 'pricing', 'product_config_links', 'product_config_groups',
            'product_config_options', 'host', 'client_groups', 'user_products', 'user_product_bates',
            'zjmf_finance_api', 'downloads', 'product_downloads',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::table('products', function (Blueprint $table) {
            $table->string('icon')->default('');
            $table->string('info')->default('');
        });
        config([
            'zjmf.resource_pool_url' => 'https://resource.example.test',
            'product_type.fixture_app' => 'Fixture application',
            'developer_app_product_type' => ['fixture_app' => 'Fixture application'],
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'catalog_fixture']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 2]);
        DB::table('currencies')->insert([
            ['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元'],
            ['id' => 2, 'default' => 0, 'code' => 'USD', 'prefix' => '$', 'suffix' => 'USD'],
        ]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 3, 'name' => 'Fixture supplier', 'hostname' => 'https://resource.example.test',
            'is_resource' => 1, 'is_using' => 1,
        ]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Fixture first', 'is_upstream' => 1]);
        DB::table('product_groups')->insert([
            ['id' => 1, 'gid' => 1, 'name' => 'Plans', 'order_frm_tpl' => '', 'hidden' => 0],
            ['id' => 2, 'gid' => 1, 'name' => 'Apps', 'order_frm_tpl' => 'uuid', 'hidden' => 0],
        ]);

        $standard = [
            'gid' => 1, 'type' => 'hostingaccount', 'api_type' => 'zjmf_api', 'upstream_pid' => 41,
            'hidden' => 0, 'retired' => 0, 'zjmf_api_id' => 3,
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0}',
        ];
        $this->seedProduct(11, 'Zero hourly', $standard, [
            'hour' => '0.00', 'hsetupfee' => '2.50', 'day' => '3.00',
            'monthly' => '4.25', 'msetupfee' => '0.75',
        ]);
        $this->seedProduct(12, 'Day after disabled hour', $standard, [
            'day' => '3.00', 'dsetupfee' => '1.50', 'monthly' => '2.25',
        ]);
        $this->seedProduct(13, 'All disabled', $standard, []);
        DB::table('products')->insert(['id' => 14, 'name' => 'No pricing row'] + $standard);
        $this->seedProduct(15, 'Annual application override', ['type' => 'fixture_app'] + $standard, [
            'hour' => '1.50', 'hsetupfee' => '0.25', 'annually' => '30.00', 'asetupfee' => '1.25',
        ]);
        $this->seedProduct(16, 'Legacy app entry', ['gid' => 2, 'p_uid' => 7, 'icon' => 'icon.png'] + $standard, [
            'hour' => '0.00', 'hsetupfee' => '2.50', 'monthly' => '4.25', 'msetupfee' => '0.75',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 2, 'hour' => 6.25, 'hsetupfee' => 0.50,
        ]);
        DB::table('downloads')->insert(['id' => 1, 'clientsonly' => 0, 'productdownload' => 1]);
        DB::table('product_downloads')->insert(['product_id' => 11, 'download_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);

        $finance = $this->callAction(ZjmfFinanceApiController::class, 'apiProducts', '/admin/api/products');
        $agent = $this->callAction(AgentController::class, 'getProducts', '/admin/agent/products');
        $search = $this->callAction(CartController::class, 'globalSearch', '/cart/global_search', ['keywords' => 'Zero', 'currencyid' => 2]);
        $cart = $this->callAction(CartController::class, 'index', '/cart/index', ['gid' => 1, 'currencyid' => 1]);
        $apps = $this->legacyAppResponses();
        $list = (new Product())->getList([11, 12, 13, 14, 15, 16]);

        $this->assertSame(200, $finance['status']);
        $this->assertSame(200, $agent['status']);
        foreach ([$finance['data']['products']['Fixture first']['Plans'], $agent['data']['products']['Fixture first']['Plans'], $list] as $rows) {
            $rows = array_column($rows, null, 'id');
            $this->assertDisplay($rows[11], 'hour', '2.50', 2.5);
            $this->assertDisplay($rows[12], 'day', '4.50', 1.5);
            $this->assertDisplay($rows[13], '', '0.00', 0, 'PRICE_CONFIG_ERROR');
            $this->assertDisplay($rows[14], '', '0.00', 0, 'PRICE_NO_CONFIG');
            $this->assertDisplay($rows[15], 'annually', '31.25', 1.25);
        }
        $this->assertSame(200, $cart['status']);
        $cartRows = array_column($cart['products'], null, 'id');
        $this->assertSame([11, 12, 15], array_keys($cartRows));
        $this->assertDisplay($cartRows[11], 'hour', '2.50', 2.5);
        $this->assertDisplay($cartRows[12], 'day', '4.50', 1.5);
        $this->assertDisplay($cartRows[15], 'annually', '31.25', 1.25);
        $this->assertSame(200, $search['status']);
        $this->assertSame('USD', $search['default_currency']['code']);
        $this->assertDisplay($search['products'][0], 'hour', '6.75', 0.5);
        $this->assertDisplay($apps['indexAppHome']['data']['products'][0], 'hour', '2.50', 2.5);
        $this->assertDisplay($apps['indexAppHomeOrigin']['data']['products'][0], 'monthly', '5.00', 0.75);
        $this->assertSame(['2.50', lang('HOUR')], (new Cart())->getProductPriceArea(11));
        $this->assertSame(['31.25', lang('ANNUALLY')], (new Cart())->getProductPriceArea(15));

        foreach ([DownController::class => ['productFile', 406], DownloadsController::class => ['downloads', 400]] as $controller => [$method, $status]) {
            $response = $this->callAction($controller, $method, '/downloads/1', ['id' => 1, 'type' => 1]);
            $expected = [
                'status' => $status, 'msg' => '您需要购买并激活产品Zero hourly才能下载此文件',
                'type' => 2, 'pid' => 11, 'cylcle' => 'monthly',
            ];
            if ($controller === DownController::class) {
                $expected['is_aff'] = configuration('affiliate_enabled');
            }
            $this->assertSame($expected, $response);
        }
    }

    private function seedProduct(int $id, string $name, array $product, array $prices): void
    {
        DB::table('products')->insert(['id' => $id, 'name' => $name] + $product);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => $id, 'currency' => 1] + $prices
            + array_fill_keys(array_keys(self::FEES), -1) + array_fill_keys(self::FEES, 0));
    }

    private function callAction(string $class, string $method, string $path, array $query = []): array
    {
        $request = LegacyRequest::create($path, 'GET', $query);
        $this->app->instance('request', $request);
        $action = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $request = new Request($request);
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($action, $request);
        $response = $action->{$method}($request);
        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());

        return $response->getData(true);
    }

    private function assertDisplay(array $product, string $cycle, string $price, int|float $setupFee, ?string $label = null): void
    {
        $this->assertSame($cycle, $product['billingcycle']);
        $this->assertSame($price, $product['product_price']);
        $this->assertSame($setupFee, $product['setup_fee']);
        $this->assertSame(lang($label ?? strtoupper($cycle)), $product['billingcycle_zh']);
    }

    private function legacyAppResponses(): array
    {
        $warnings = [];
        $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$previous, &$warnings): bool {
            // These old entry points omit type and API fields from their SELECT. The first also omits a local uid.
            if ($level === E_WARNING && $file === app_path('Services/Cart/Home/DeveloperCatalogue.php') && in_array($message, [
                'Undefined array key "type"', 'Undefined array key "api_type"', 'Undefined variable $uid',
            ], true)) {
                $warnings[] = $message;
                return true;
            }

            return $previous($level, $message, $file, $line);
        });
        try {
            $apps = [];
            foreach (['indexAppHome', 'indexAppHomeOrigin'] as $method) {
                $apps[$method] = $this->callAction(CartController::class, $method, '/cart/app', ['limit' => 5]);
                $this->assertSame(200, $apps[$method]['status']);
            }
        } finally {
            restore_error_handler();
        }
        $this->assertSame([
            'Undefined array key "type"', 'Undefined array key "api_type"', 'Undefined variable $uid',
            'Undefined array key "type"', 'Undefined array key "api_type"',
        ], $warnings);

        return $apps;
    }
}
