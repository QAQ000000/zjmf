<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopEmptyCartCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $this->app->instance('request', Request::create('/viewbilling'));

        Schema::create('cart_session', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->text('cart_data')->nullable();
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->originalCookies)) {
            $_COOKIE = $this->originalCookies;
        }
        parent::tearDown();
    }

    public static function storedCarts(): array
    {
        $populated = [
            'uid' => 7,
            'products' => [[
                'pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly',
                'configoptions' => [31 => 131], 'customfield' => [41 => 'synthetic value'],
            ]],
            'promo' => 'SYNTHETIC-25',
        ];

        return [
            'cleared cart stored as empty string' => ['', []],
            'legacy JSON null cart' => ['null', []],
            'nullable cart column' => [null, []],
            'empty array cart' => ['[]', []],
            'empty products envelope' => ['{"products":[]}', ['products' => []]],
            'products and promotion remain intact' => [json_encode($populated), $populated],
        ];
    }

    #[DataProvider('storedCarts')]
    public function test_existing_cart_is_an_array_and_preserves_its_contents(?string $stored, array $expected): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $stored]);

        $cart = (new Shop(7))->getShoppingCart();

        $this->assertIsArray($cart);
        $this->assertSame($expected, $cart);
        $this->assertSame(count($expected), count($cart));
        $persisted = DB::table('cart_session')->where('uid', 7)->value('cart_data');
        $this->assertSame($expected, json_decode($persisted, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($expected, (new Shop(7))->getShoppingCart());
        $this->assertSame(1, DB::table('cart_session')->count());
    }

    public function test_client_without_a_cart_receives_the_original_empty_cart_envelope(): void
    {
        $expected = ['uid' => 7, 'products' => [], 'promo' => ''];

        $this->assertSame($expected, (new Shop(7))->getShoppingCart());
        $this->assertSame($expected, json_decode(
            DB::table('cart_session')->where('uid', 7)->value('cart_data'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
        $this->assertSame(1, DB::table('cart_session')->count());
    }

    public function test_guest_products_and_promotion_merge_into_a_previously_cleared_client_cart(): void
    {
        $products = [['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => []]];
        $cookie = json_encode(['products' => $products, 'promo' => 'SYNTHETIC-25']);
        $_COOKIE['shop_cookie'] = $cookie;
        request()->cookies->set('shop_cookie', $cookie);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '']);

        $cart = (new Shop(7))->getShoppingCart();

        $this->assertSame($products, $cart['products']);
        $this->assertSame('SYNTHETIC-25', $cart['promo']);
        $this->assertSame($cart, json_decode(
            DB::table('cart_session')->where('uid', 7)->value('cart_data'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ));
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $this->assertFalse(request()->cookies->has('shop_cookie'));
        $this->assertSame(1, DB::table('cart_session')->count());
    }

    public function test_guest_without_a_cookie_has_an_empty_cart_without_creating_a_client_cart(): void
    {
        $this->assertSame([], (new Shop(0))->getShoppingCart());
        $this->assertSame(0, DB::table('cart_session')->count());
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
    }
}
