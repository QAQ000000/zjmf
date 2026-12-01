<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\ViewCartController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartCompatibilityTest extends TestCase
{
    public function test_selected_product_is_shared_between_legacy_requests(): void
    {
        $request = Request::create('/cart', 'GET', ['pid' => 0, 'uid' => 42]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $pageRequest = new ThinkRequest();
        $controllerRequest = new ThinkRequest();

        $pageRequest->pid = 173;
        $pageRequest->first_gid = 1;
        $this->assertSame(173, $controllerRequest->param('pid'));
        $this->assertSame(173, request()->param()['pid']);
        $this->assertSame(1, $controllerRequest->first_gid);
        $this->assertTrue(isset($pageRequest->pid));
        $this->assertFalse(isset($pageRequest->missing));
        $this->assertSame(7, $controllerRequest->uid);
        $pageRequest->uid = 8;
        $this->assertSame(8, $controllerRequest->uid);
        $this->assertSame(42, $request->input('uid'));
        $this->app->instance('request', Request::create('/cart'));
        $this->assertNull((new ThinkRequest())->param('pid'));
    }

    public function test_missing_product_configuration_returns_a_business_error(): void
    {
        define('VIEW_TEMPLATE_RETURN_ARRAY', true);
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id');
        });
        $this->app->instance('request', Request::create('/cart/set_config', 'GET', ['pid' => 999]));

        $this->assertSame(['status' => 400, 'msg' => '商品不存在'], (new CartController())->setConfig());
    }

    public function test_non_recurring_cycles_do_not_divide_by_zero_and_recurring_discounts_remain(): void
    {
        $controller = (new \ReflectionClass(ViewCartController::class))->newInstanceWithoutConstructor();
        foreach (['free', 'onetime', 'ontrial'] as $cycle) {
            $data = ['CartConfig' => ['product' => ['cycle' => [
                ['billingcycle' => $cycle, 'product_price' => 0],
            ]]]];
            $result = $controller->preferentialPeriod($data)['CartConfig']['product']['cycle'][0];
            $this->assertSame(0, $result['discount']);
            $this->assertSame($cycle === 'ontrial' ? 0 : 1, $result['is_checked']);
        }
        $data = ['CartConfig' => ['product' => ['cycle' => [
            ['billingcycle' => 'monthly', 'product_price' => 10],
            ['billingcycle' => 'annually', 'product_price' => 100],
        ]]]];
        $cycles = $controller->preferentialPeriod($data)['CartConfig']['product']['cycle'];
        $this->assertSame(0, $cycles[0]['discount']);
        $this->assertSame(1, $cycles[1]['discount']);
    }

    public function test_cart_template_lookup_uses_default_without_a_setting_constant(): void
    {
        define('VIEW_TEMPLATE_DEFAULT', 'default');
        $this->assertFalse(defined('VIEW_TEMPLATE_SETTING_NAME'));
        $this->assertNull(\App\Services\Theme\ThemeSelection::bladePath('cart', 'qrccart', 'missing-template'));
    }
}
