<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Http\LegacyRequest as Request;
use App\Services\Cart\Home\CartItems;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductCatalogue;
use App\Services\Cart\Home\ProductConfiguration;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CartDelegationOverridesTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'currencies', 'clients', 'products', 'pricing', 'cart_session',
            'product_groups', 'product_first_groups', 'product_groups_customfields',
            'product_first_groups_customfields', 'customfields', 'customfieldsvalues',
            'product_config_links', 'product_config_groups', 'product_config_options',
            'product_config_options_sub', 'product_config_options_links', 'host',
            'plugin', 'hook', 'hook_plugin',
        ]);
        updateConfiguration('cookie_clientarea_nmae', 'cart-override-fixture');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'status' => 1]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First']);
        DB::table('product_groups')->insert(['id' => 21, 'gid' => 1, 'name' => 'Second', 'order_frm_tpl' => 'fixture-theme', 'tpl_type' => 'custom']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 21, 'name' => 'Override product', 'type' => 'other',
            'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '12.00', 'msetupfee' => 0]);
    }

    public function test_catalogue_still_calls_view_model_and_controller_theme_url_promotion_and_display_overrides(): void
    {
        $request = $this->request('POST');
        $page = $this->page();
        $cart = new class {
            public function index(): array
            {
                return ['first_groups' => [['id' => 1]], 'products' => [], 'default_currency' => ['id' => 1]];
            }
            public function addToShop($request): array
            {
                return ['status' => 400, 'msg' => 'Original add rejection'];
            }
        };

        $this->app->bind(ProductCatalogue::class, fn () => $cart);
        $this->app->bind(CartItems::class, fn () => $cart);
        $data = $page->catalogue($request, HomeCartContext::forRequest($request), ['gid' => 21, 'fid' => 1, 'pid' => 0, 'keywords' => '', 'promocode' => 'OVERRIDE']);

        $this->assertSame(1, $page->ViewModel->calls);
        $this->assertSame([
            ['theme', 'fixture-theme', 'custom'], ['url', 'OVERRIDE'], ['promotion', 'OVERRIDE'], ['discount'],
        ], $page->events);
        $this->assertSame('Original add rejection', $data['ErrorMsg']);
        $this->assertSame('Second', $data['Cart']['product_groups_checked']['name']);
        $this->assertTrue($data['override']);
    }

    public function test_configuration_keeps_protected_entry_and_discount_override_and_additional_parameters(): void
    {
        $request = $this->request('GET');
        $page = $this->page();
        $page->addParam_data = ['source' => 'original-controller'];
        $cart = new class {
            public function setConfig(): array
            {
                return [
                    'status' => 200, 'product' => ['id' => 11, 'cycle' => [['billingcycle' => 'free']]],
                    'option' => [], 'custom_fields' => [], 'hosts' => [], 'links' => [],
                    'dafault_currencyid' => 1, 'currency' => [['id' => 1, 'code' => 'CNY', 'default' => 1]],
                ];
            }
        };

        $this->app->bind(ProductConfiguration::class, fn () => $cart);
        $data = $page->configuration($request, HomeCartContext::forRequest($request), ['pid' => 11]);

        $this->assertSame([['theme', '', ''], ['discount']], $page->events);
        $this->assertSame(['source' => 'original-controller'], $data['addParam']);
        $this->assertSame(['id' => 1, 'code' => 'CNY'], $data['CartConfig']['currency']);
        $this->assertTrue($data['override']);
    }

    public function test_openapi_configuration_and_edit_page_use_controller_linkage_and_tree_overrides(): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]])]);
        $this->request('GET', ['pid' => 11, 'position' => 0]);
        $controller = new class extends OpenApiCartController {
            public array $events = [];
            public function handleLinkAgeLevel($data)
            {
                $this->events[] = ['level', $data];
                return [['id' => 'level-override']];
            }
            public function handleTreeArr($data)
            {
                $this->events[] = ['tree', $data];
                return [['id' => 'tree-override']];
            }
        };

        foreach (['goodsConfig', 'cartEditPage'] as $method) {
            $data = $controller->$method()->getData(true);
            $this->assertSame(200, $data['status'], $method.': '.json_encode($data));
            $this->assertSame([['id' => 'tree-override']], $data['data']['option']);
            $this->assertSame([], $data['data']['links']);
        }
        $this->assertSame([
            ['level', []], ['tree', [['id' => 'level-override']]],
            ['level', []], ['tree', [['id' => 'level-override']]],
        ], $controller->events);
    }

    public function test_openapi_product_configuration_keeps_the_public_subpricing_override(): void
    {
        DB::table('product_config_groups')->insert(['id' => 31, 'name' => 'Configuration']);
        DB::table('product_config_links')->insert(['gid' => 31, 'pid' => 11]);
        DB::table('product_config_options')->insert(['id' => 41, 'gid' => 31, 'option_type' => 1, 'option_name' => 'Memory']);
        DB::table('product_config_options_sub')->insert(['id' => 51, 'config_id' => 41, 'option_name' => 'Large']);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 51, 'currency' => 1, 'monthly' => 5, 'msetupfee' => 2]);
        $this->request('GET', ['product_id' => 11]);
        $controller = new class extends OpenApiCartController {
            public array $calls = [];
            public function subPricing($configoptions_cycle, $pricings)
            {
                $this->calls[] = [$configoptions_cycle, $pricings];
                return ['override' => 'controller-subpricing'];
            }
        };

        $data = $controller->productsConfig()->getData(true);

        $this->assertSame(200, $data['status']);
        $this->assertCount(1, $controller->calls);
        $this->assertContains('monthly', $controller->calls[0][0]);
        $this->assertCount(1, $controller->calls[0][1]);
        $this->assertSame(['override' => 'controller-subpricing'], $data['data']['first_group'][0]['group'][0]['products'][0]['configoptions'][0]['sub'][0]['pricing'][0]);
    }

    private function request(string $method, array $input = []): ThinkRequest
    {
        $request = Request::create('/cart-override', $method, $input);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        return new ThinkRequest();
    }

    private function page(): ViewCartController
    {
        return new class extends ViewCartController {
            public array $events = [];
            public function __construct()
            {
                $this->ViewModel = new class {
                    public int $calls = 0;
                    public string $domain = 'http://fixture.invalid';
                    public function secondGroups($first, $second): array
                    {
                        $this->calls++;
                        return [['id' => 21, 'gid' => 1, 'name' => 'Second', 'headline' => '', 'tagline' => '', 'order_frm_tpl' => 'fixture-theme', 'tpl_type' => 'custom']];
                    }
                };
            }
            public function catalogue($request, $cart, $param): array
            {
                return $this->productFun($request, $cart, $param, []);
            }
            public function configuration($request, $cart, $param): array
            {
                return $this->confProductFun($request, $cart, $param);
            }
            public function cartGroupTpl(\think\Request $request, $order_frm_tpl = '', $tpl_type = '')
            {
                $this->events[] = ['theme', $order_frm_tpl, $tpl_type];
            }
            public function setCustomParam($param)
            {
                $this->events[] = ['url', $param['promocode']];
                return '&from=controller-override';
            }
            public function addPromoToShop(ThinkRequest $request)
            {
                $this->events[] = ['promotion', $request->promo];
                return ['status' => 200];
            }
            public function preferentialPeriod($data)
            {
                $this->events[] = ['discount'];
                return $data + ['override' => true];
            }
        };
    }
}
