<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShoppingCartCookieCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $this->originalCookies = $_COOKIE;
        unset($_COOKIE['shop_cookie']);
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_a_guest_without_a_cookie_has_an_empty_cart(): void
    {
        $this->assertSame([], (new Shop(0))->getShoppingCart());
    }

    public function test_guest_cookie_is_read_and_changes_survive_a_new_shop_instance(): void
    {
        $cart = ['products' => [['pid' => 11, 'qty' => 2]], 'promo' => 'SYNTHETIC'];
        $this->app->instance('request', Request::create('/cart', 'GET', [], [
            'shop_cookie' => json_encode($cart),
        ]));

        $shop = new Shop(0);
        $this->assertSame($cart, $shop->getShoppingCart());
        $this->assertSame('success', $shop->removePromo()['status']);
        $cart['promo'] = '';
        $this->assertSame($cart, json_decode($_COOKIE['shop_cookie'], true));
        $this->assertSame($cart, (new Shop(0))->getShoppingCart());
    }

    public static function guestCookieSources(): array
    {
        return ['superglobal' => [false], 'Laravel request' => [true]];
    }

    #[DataProvider('guestCookieSources')]
    public function test_guest_cart_is_merged_into_an_existing_account_and_cookie_is_cleared(bool $fromRequest): void
    {
        $this->createCartTable();
        $existing = ['uid' => 7, 'products' => [['pid' => 10, 'qty' => 1]], 'promo' => 'OLD'];
        DB::table('cart_session')->insert([
            'uid' => 7, 'cart_data' => json_encode($existing), 'status' => 1,
        ]);
        $guest = json_encode([
            'products' => [['pid' => 11, 'qty' => 2]], 'promo' => 'NEW',
        ]);
        if ($fromRequest) {
            $this->app->instance('request', Request::create('/cart', 'GET', [], ['shop_cookie' => $guest]));
        } else {
            $_COOKIE['shop_cookie'] = $guest;
        }

        $shop = new Shop(7);
        $expected = ['uid' => 7, 'products' => [
            ['pid' => 10, 'qty' => 1], ['pid' => 11, 'qty' => 2],
        ], 'promo' => 'NEW'];
        $this->assertSame($expected, $shop->getShoppingCart());
        $this->assertSame($expected,
            json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true));
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $this->assertSame($expected, (new Shop(7))->getShoppingCart());
        $this->assertSame(1, DB::table('cart_session')->count());
    }

    public function test_first_account_cart_imports_guest_items_without_creating_another_session(): void
    {
        $this->createCartTable();
        $_COOKIE['shop_cookie'] = json_encode([
            'products' => [['pid' => 11, 'qty' => 2]], 'promo' => '',
        ]);
        $expected = ['uid' => 7, 'products' => [['pid' => 11, 'qty' => 2]], 'promo' => ''];

        $this->assertSame($expected, (new Shop(7))->getShoppingCart());
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $this->assertSame($expected,
            json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true));
        $this->assertSame($expected, (new Shop(7))->getShoppingCart());
        $this->assertSame(1, DB::table('cart_session')->count());
    }

    private function createCartTable(): void
    {
        Schema::create('cart_session', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->text('cart_data');
            $table->integer('status');
            foreach (['create_time', 'update_time', 'expire_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
    }
}
