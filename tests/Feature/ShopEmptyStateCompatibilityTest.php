<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ShopEmptyStateCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $this->app->instance('request', Request::create('/cart'));
        Schema::create('promo_code', static function (Blueprint $table): void {
            $table->increments('id');
            $table->string('code');
            foreach (['max_times', 'used', 'start_time', 'expiration_time', 'only_new_client', 'only_old_client', 'once_per_client', 'one_time'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
        });
        Schema::create('products', static function (Blueprint $table): void {
            $table->increments('id');
            $table->text('host')->nullable();
            $table->text('password')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_removing_from_an_empty_guest_cart_is_idempotent(): void
    {
        $shop = new Shop(0, false);
        $this->assertSame([], $shop->getShoppingCart());
        $this->assertSame(['status' => 'success'], $shop->removeProduct([0]));
        $this->assertSame(['status' => 'success'], $shop->removeProduct(0));
        $this->assertEmpty($shop->getShoppingCart());
    }

    public function test_an_empty_removal_selection_preserves_existing_cart_lines(): void
    {
        $shop = $this->cart(['products' => [['pid' => 7, 'qty' => 2]], 'promo' => 'KEEP']);
        $this->assertSame(['status' => 'success'], $shop->removeProduct([]));
        $this->assertSame(['products' => [['pid' => 7, 'qty' => 2]], 'promo' => 'KEEP'], $shop->getShoppingCart());
    }

    public function test_removing_a_selected_line_preserves_and_reindexes_the_remaining_lines(): void
    {
        $shop = $this->cart(['products' => [['pid' => 7, 'qty' => 2], ['pid' => 8, 'qty' => 1]]]);
        $this->assertSame(['status' => 'success'], $shop->removeProduct([0]));
        $this->assertSame([['pid' => 8, 'qty' => 1]], $shop->getShoppingCart()['products']);
    }

    public function test_editing_a_stale_cart_position_returns_the_existing_product_error(): void
    {
        foreach ([[], ['products' => []], ['products' => [['pid' => 7, 'qty' => 2]]]] as $cart) {
            $shop = $this->cart($cart);
            $result = $shop->editProduct(3, 'monthly', 0, [], [], 1, 1, [], '', '', 0);
            $this->assertSame(['status' => 'error', 'msg' => '产品不存在'], $result);
            $this->assertSame($cart, $shop->getShoppingCart());
        }
    }

    public function test_unknown_promo_codes_return_the_existing_validation_message(): void
    {
        $shop = new Shop(0, false);
        $this->assertSame('您输入的优惠码不存在', $shop->checkPromoCode('MISSING'));
        $this->assertSame(['status' => 'error', 'msg' => '您输入的优惠码不存在'], $shop->addPromo('MISSING'));
    }

    public function test_existing_promo_eligibility_and_expiration_are_preserved(): void
    {
        DB::table('promo_code')->insert([
            ['code' => 'AVAILABLE', 'expiration_time' => 0],
            ['code' => 'EXPIRED', 'expiration_time' => time() - 60],
        ]);
        $shop = new Shop(0, false);
        $this->assertSame(1, $shop->checkPromoCode('AVAILABLE'));
        $this->assertSame('优惠码已过期', $shop->checkPromoCode('EXPIRED'));
    }

    public static function inputValidators(): array
    {
        return [
            'hostname' => ['checkHostName', 'host'],
            'password' => ['checkHostPassword', 'password'],
            'legacy password' => ['checkHostPassword1', 'password'],
        ];
    }

    #[DataProvider('inputValidators')]
    public function test_absent_or_disabled_product_input_settings_have_no_optional_restrictions(string $method, string $column): void
    {
        $shop = new Shop(0, false);
        foreach ([null, '', '{}', '{"show":0}'] as $raw) {
            DB::table('products')->delete();
            DB::table('products')->insert(['id' => 1, $column => $raw]);
            $this->assertSame(['status' => 200], $shop->$method('Valid123!', 1));
        }
    }

    #[DataProvider('inputValidators')]
    public function test_deleted_products_and_invalid_nonempty_input_configuration_are_business_errors(string $method, string $column): void
    {
        $shop = new Shop(0, false);
        $this->assertSame(400, $shop->$method('Valid123!', 404)['status']);
        foreach (['invalid JSON', 'null', '5', '{"show":1,"rule":null}'] as $raw) {
            DB::table('products')->delete();
            DB::table('products')->insert(['id' => 1, $column => $raw]);
            $this->assertSame(400, $shop->$method('Valid123!', 1)['status']);
        }
    }

    public function test_enabled_hostname_and_password_restrictions_still_apply(): void
    {
        DB::table('products')->insert([
            'id' => 1, 'host' => '{"show":1,"rule":{"len_num":5}}',
            'password' => '{"show":1,"rule":{"num":1}}',
        ]);
        $shop = new Shop(0, false);
        $this->assertSame(400, $shop->checkHostName('four', 1)['status']);
        $this->assertSame(200, $shop->checkHostName('valid-host', 1)['status']);
        foreach (['checkHostPassword', 'checkHostPassword1'] as $method) {
            $this->assertSame(400, $shop->$method('Ab1!', 1)['status']);
            $this->assertSame(200, $shop->$method('Valid123!', 1)['status']);
        }
    }

    private function cart(array $data): Shop
    {
        $shop = new Shop(0, false);
        (new \ReflectionProperty(Shop::class, 'cart_data'))->setValue($shop, $data);

        return $shop;
    }
}
