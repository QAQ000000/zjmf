<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Http\LegacyRequest;
use App\Services\Cart\CartCredentials;
use App\Services\Logic\Shop;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CartCredentialsTest extends TestCase
{
    use ProductEditDatabase;

    private const ACCOUNT_PASSWORD = 'Synthetic-Cart-Account!';

    private const GUEST_PASSWORD = 'Synthetic-Cart-Guest!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Queue::fake();
        $_COOKIE = [];
        $this->bindRequest();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_groups', 'pricing', 'cart_session', 'host',
            'api_user_product', 'customfields', 'customfieldsvalues', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub', 'product_config_options_links',
            'orders', 'invoices', 'invoice_items', 'user', 'plugin', 'hook', 'hook_plugin', 'certifi_person', 'certifi_company',
            'activity_log', 'activity_log_home', 'admin_log', 'affiliates', 'user_product_bates', 'user_products',
            'server_groups', 'servers', 'nav_group', 'nav_group_user', 'host_config_options', 'promo_code',
        ]);
        DB::statement('CREATE TABLE options (option_name TEXT, option_value TEXT)');
        updateConfiguration('cookie_clientarea_nmae', 'synthetic-cart');
        updateConfiguration('shd_allow_email_send_queue', '1');
        updateConfiguration('shd_allow_auto_create_queue', '1');
        config(['message_template_type' => []]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Cart fixture', 'currency' => 1, 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Cart fixture', 'type' => 'other', 'allow_qty' => 1,
            'host' => '{"show":0}', 'password' => '{"show":0}', 'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1}',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '10.25', 'msetupfee' => '1.30']);
    }

    public function test_migration_preserves_legacy_structure_and_is_idempotent(): void
    {
        $legacy = '{"uid":999,"meta":{},"products":{"4":{"pid":11,"password":"Synthetic-Cart-Account!","customfield":{}},"6":{"pid":11,"password":""},"9":{"pid":11}}}';
        $migrated = CartCredentials::migrate($legacy, 7);
        $this->assertStringNotContainsString(self::ACCOUNT_PASSWORD, $migrated);
        $this->assertStringContainsString('"meta":{}', $migrated);
        $this->assertStringContainsString('"customfield":{}', $migrated);
        $this->assertSame(json_decode($legacy, true), CartCredentials::decodeAccount($migrated, 7));
        $this->assertSame($migrated, CartCredentials::migrate($migrated, 7));
        foreach (['', 'null', ' {"products":[{"pid":11,"password":""}]} '] as $unchanged) {
            $this->assertSame($unchanged, CartCredentials::migrate($unchanged, 7));
        }
        $mixed = json_decode($migrated, true);
        $mixed['products'][8] = $this->line(self::GUEST_PASSWORD);
        $rewritten = CartCredentials::migrate(json_encode($mixed, JSON_THROW_ON_ERROR), 7);
        $this->assertSame($mixed['products'][4], json_decode($rewritten, true)['products'][4]);
        $this->assertSame(self::GUEST_PASSWORD, CartCredentials::decodeAccount($rewritten, 7)['products'][8]['password']);
    }

    public function test_legacy_account_password_is_read_and_encrypted_on_cart_mutation(): void
    {
        $cart = ['products' => [$this->line(self::ACCOUNT_PASSWORD)], 'promo' => 'SYNTHETIC'];
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode($cart, JSON_THROW_ON_ERROR)]);
        $shop = new Shop(7, false);
        $this->assertSame($cart, $shop->getShoppingCart());
        $shop->removePromo();
        $this->assertStringNotContainsString(self::ACCOUNT_PASSWORD, $this->storedAccountCart());
        $this->assertSame(self::ACCOUNT_PASSWORD, (new Shop(7, false))->getProductSession(0)['password']);
    }

    public function test_migration_reports_invalid_json(): void
    {
        $this->expectException(JsonException::class);
        CartCredentials::migrate('{', 7);
    }

    public static function invalidCredentialCopies(): array
    {
        return ['another account' => [8, 11, 0], 'another product' => [7, 12, 0], 'another line' => [7, 11, 1]];
    }

    #[DataProvider('invalidCredentialCopies')]
    public function test_account_ciphertext_cannot_move_to_another_context(int $uid, int $pid, int $position): void
    {
        $encoded = CartCredentials::encodeAccount(['products' => [$this->line(self::ACCOUNT_PASSWORD)]], 7);
        $cart = json_decode($encoded, true);
        $cart['products'] = [$position => array_replace($cart['products'][0], ['pid' => $pid])];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Cart credentials cannot be read');
        CartCredentials::decodeAccount(json_encode($cart, JSON_THROW_ON_ERROR), $uid);
    }

    public function test_home_guest_cookie_is_encrypted_and_merges_into_an_account_with_its_own_context(): void
    {
        $session = new Store('test', new ArraySessionHandler(120));
        $this->bindRequest($this->line(self::GUEST_PASSWORD) + ['currencyid' => 1], session: $session);
        $response = (new CartController)->addToShop(new ThinkRequest);
        $this->assertSame(200, $response->getData(true)['status']);
        $cookie = $_COOKIE['shop_cookie'];
        $this->assertStringNotContainsString(self::GUEST_PASSWORD, $cookie);
        $this->assertSame(self::GUEST_PASSWORD, (new Shop(0))->getProductSession(0)['password']);

        $other = new Store('test', new ArraySessionHandler(120));
        $this->bindRequest(session: $other);
        $this->assertSame([], (new Shop(0))->getShoppingCart());

        $this->storeAccountCart([$this->line(self::ACCOUNT_PASSWORD)]);
        $session->regenerate();
        $this->bindRequest(uid: 7, session: $session);
        $account = new Shop(7);
        $this->assertSame(self::ACCOUNT_PASSWORD, $account->getProductSession(0)['password']);
        $this->assertSame(self::GUEST_PASSWORD, $account->getProductSession(1)['password']);
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $stored = $this->storedAccountCart();
        $this->assertStringNotContainsString(self::GUEST_PASSWORD, $stored);
        $this->assertStringNotContainsString(self::ACCOUNT_PASSWORD, $stored);
        $this->assertSame(['', ''], array_column(CartCredentials::decodeGuest($stored)['products'], 'password'));
        $this->assertSame($account->getShoppingCart(), (new Shop(7))->getShoppingCart());
        $this->assertSame($stored, $this->storedAccountCart());
        $_COOKIE['shop_cookie'] = $cookie;
        $this->assertSame([], (new Shop(0))->getShoppingCart());
    }

    public function test_large_guest_cart_stores_only_an_opaque_cookie_and_encrypted_session_payload(): void
    {
        $session = new Store('test', new ArraySessionHandler(120));
        $this->bindRequest(session: $session);
        $cart = ['products' => array_fill(0, 70, $this->line(self::GUEST_PASSWORD))];
        $cookie = CartCredentials::encodeGuest($cart);
        $this->assertLessThan(100, strlen($cookie));
        $this->assertStringNotContainsString(self::GUEST_PASSWORD, serialize($session->all()));
        $this->assertSame($cart, CartCredentials::decodeGuest($cookie));
        $next = CartCredentials::encodeGuest($cart);
        $this->assertNotSame($cookie, $next);
        $this->assertSame([], CartCredentials::decodeGuest($cookie));
        $this->assertSame($cart, CartCredentials::decodeGuest($next));
    }

    public function test_legacy_guest_input_cannot_inject_an_encrypted_password_object(): void
    {
        $encoded = CartCredentials::encodeAccount(['products' => [$this->line(self::ACCOUNT_PASSWORD)]], 7);
        $wrapper = json_decode($encoded, true)['products'][0]['password'];
        $_COOKIE['shop_cookie'] = json_encode(['products' => [
            $this->line($wrapper), $this->line(current($wrapper)), $this->line(self::GUEST_PASSWORD),
        ]], JSON_THROW_ON_ERROR);
        $this->assertSame(['', current($wrapper), self::GUEST_PASSWORD], array_column((new Shop(7))->getShoppingCart()['products'], 'password'));
        $this->assertSame(['', current($wrapper), self::GUEST_PASSWORD], array_column((new Shop(7))->getShoppingCart()['products'], 'password'));
        $this->assertStringNotContainsString(self::GUEST_PASSWORD, $this->storedAccountCart());
    }

    public function test_openapi_add_and_edit_treat_ciphertext_shaped_input_as_a_literal(): void
    {
        $this->bindRequest($this->line(self::ACCOUNT_PASSWORD) + ['product_id' => 11], 7);
        $this->assertSame(200, (new OpenApiCartController)->addProducts()->getData(true)['status']);
        $stored = json_decode($this->storedAccountCart(), true);
        $ciphertext = current($stored['products'][0]['password']);
        $this->assertTrue(CredentialCipher::isEncrypted($ciphertext));
        $this->assertSame(self::ACCOUNT_PASSWORD, (new Shop(7, false))->getProductSession(0)['password']);

        $this->bindRequest($this->line($ciphertext) + ['position' => 0], 7, method: 'PUT');
        $this->assertSame(200, (new OpenApiCartController)->cartEdit()->getData(true)['status']);
        $this->assertSame($ciphertext, (new Shop(7, false))->getProductSession(0)['password']);
        $this->assertStringNotContainsString($ciphertext, $this->storedAccountCart());
    }

    public static function checkoutChannels(): array
    {
        return ['home' => [true], 'OpenAPI' => [false]];
    }

    #[DataProvider('checkoutChannels')]
    public function test_partial_checkout_decrypts_selected_password_and_encrypts_remaining_cart(bool $home): void
    {
        $guest = $home ? new Store('test', new ArraySessionHandler(120)) : null;
        $this->bindRequest(session: $guest);
        $remaining = $this->line(self::GUEST_PASSWORD);
        $cookie = $home ? CartCredentials::encodeGuest(['products' => [$remaining]]) : null;
        if ($cookie !== null) {
            $_COOKIE['shop_cookie'] = $cookie;
        }
        $this->storeAccountCart($home ? [$this->line(self::ACCOUNT_PASSWORD)] : [$this->line(self::ACCOUNT_PASSWORD), $remaining]);
        $this->bindRequest([($home ? 'pos' : 'position') => [0]], 7, $guest);
        $response = $this->settle($home);
        $this->assertSame(200, $response['status'], $response['msg']);
        $this->assertSame(self::ACCOUNT_PASSWORD, $this->orderedHostPassword());
        $stored = $this->storedAccountCart();
        $this->assertStringNotContainsString(self::GUEST_PASSWORD, $stored);
        $this->assertSame([$remaining], CartCredentials::decodeAccount($stored, 7)['products']);
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        if ($cookie !== null) {
            $this->assertSame([], CartCredentials::decodeGuest($cookie));
        }
    }

    #[DataProvider('checkoutChannels')]
    public function test_direct_checkout_keeps_literal_ciphertext_and_does_not_change_stored_cart(bool $home): void
    {
        $this->storeAccountCart([$this->line(self::ACCOUNT_PASSWORD)]);
        $before = $this->storedAccountCart();
        $wrapper = json_decode($before, true)['products'][0]['password'];
        $this->bindRequest(['cart_data' => $this->line($wrapper)], 7);
        $this->assertContains($this->settle($home)['status'], [400, 406]);
        $this->assertDatabaseEmpty('host');

        $this->bindRequest(['cart_data' => $this->line(current($wrapper))], 7);
        $response = $this->settle($home);
        $this->assertSame(200, $response['status'], $response['msg']);
        $this->assertSame(current($wrapper), $this->orderedHostPassword());
        $this->assertSame($before, $this->storedAccountCart());
    }

    private function line(mixed $password): array
    {
        return ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'password' => $password];
    }

    private function bindRequest(array $input = [], int $uid = 0, ?Store $session = null, string $method = 'POST'): void
    {
        $request = LegacyRequest::create('/synthetic-cart', $method, $input, $_COOKIE);
        $request->attributes->set('uid', $uid);
        if ($session !== null) {
            $request->setLaravelSession($session);
        }
        $this->app->instance('request', $request);
    }

    private function storeAccountCart(array $lines): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => CartCredentials::encodeAccount(['products' => $lines], 7)]);
    }

    private function storedAccountCart(): string
    {
        return DB::table('cart_session')->where('uid', 7)->value('cart_data');
    }

    private function settle(bool $home): array
    {
        return ($home ? (new CartController)->settle(new ThinkRequest) : (new OpenApiCartController)->cartCheckout())->getData(true);
    }

    private function orderedHostPassword(): string
    {
        $stored = (string) DB::table('host')->sole()->password;

        return CredentialCipher::isEncrypted($stored) ? CredentialCipher::decrypt($stored, 'host') : cmf_decrypt($stored);
    }
}
