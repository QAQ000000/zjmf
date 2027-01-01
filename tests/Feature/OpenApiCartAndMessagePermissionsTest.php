<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireContactPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiCartAndMessagePermissionsTest extends TestCase
{
    use ProductEditDatabase;

    private const ROUTES = [
        'orders' => [
            'GET cart', 'POST cart/goods', 'GET cart/goods/0', 'PUT cart/goods/0',
            'DELETE cart/goods/0', 'PUT cart/goods/0/qty', 'POST cart/products',
            'GET cart/products/0', 'PUT cart/products/0', 'DELETE cart/products/0',
            'PUT cart/products/0/qty', 'POST cart/promo', 'DELETE cart/promo',
            'DELETE cart/clear', 'POST cart/checkout',
        ],
        'profile' => [
            'GET message', 'PUT message/1', 'DELETE message/1',
            'GET log/system', 'GET log/login', 'GET log/api',
        ],
    ];

    private const CART = '{"products":[],"promo":""}';

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'cart_session', 'plugin',
            'system_message', 'activity_log', 'api_resource_log',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi_cart_fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert([
            'id' => 7, 'status' => 1, 'username' => 'owner', 'email' => 'owner@example.test',
            'address1' => 'Private address', 'phonenumber' => '12345678901', 'credit' => '30.66', 'currency' => 1,
        ]);
        DB::table('contacts')->insert([
            ['id' => 40, 'uid' => 7, 'status' => 1, 'permissions' => ''],
            ['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'orders'],
            ['id' => 42, 'uid' => 7, 'status' => 1, 'permissions' => 'profile'],
            ['id' => 43, 'uid' => 7, 'status' => 1, 'permissions' => 'orders,profile'],
            ['id' => 44, 'uid' => 7, 'status' => 1, 'permissions' => 'orders,invoices'],
            ['id' => 45, 'uid' => 7, 'status' => 1, 'permissions' => 'orders, profile, invoices'],
            ['id' => 46, 'uid' => 7, 'status' => 0, 'permissions' => 'orders,profile'],
            ['id' => 47, 'uid' => 8, 'status' => 1, 'permissions' => 'orders,profile'],
        ]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => self::CART]);
        DB::table('system_message')->insert([
            'id' => 1, 'uid' => 7, 'type' => 3, 'title' => 'Private', 'content' => 'Owner message',
            'read_time' => 0, 'delete_time' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_each_route_declares_its_permission(): void
    {
        $routes = app('router')->getRoutes();
        foreach (self::ROUTES as $permission => $cases) {
            foreach ($cases as $case) {
                [$method, $path] = explode(' ', $case);
                $route = $routes->match(Request::create('/openapi/'.$path, $method));
                $this->assertContains(RequireContactPermission::class.':'.$permission, $route->middleware(), $case);
            }
        }
    }

    public function test_empty_permissions_block_all_reads_and_writes(): void
    {
        $this->assertDeniedWithoutChanges();
    }

    public function test_handlers_also_deny_access_before_cart_initialization_or_message_changes(): void
    {
        $this->withoutMiddleware(RequireContactPermission::class);
        $this->assertDeniedWithoutChanges();
    }

    private function assertDeniedWithoutChanges(): void
    {
        $headers = $this->authorization(40);
        DB::flushQueryLog();
        DB::enableQueryLog();
        foreach (self::ROUTES as $cases) {
            foreach ($cases as $case) {
                [$method, $path] = explode(' ', $case);
                $input = $method === 'GET' ? [] : [
                    'pid' => 11, 'product_id' => 11, 'billingcycle' => 'monthly', 'qty' => 1, 'promo' => 'DEMO',
                ];
                $this->json($method, '/openapi/'.$path.'?uid=8&contactid=0', $input, $headers)
                    ->assertOk()->assertExactJson([
                        'status' => 403, 'msg' => 'This contact does not have permission for this action',
                    ]);
            }
        }
        DB::disableQueryLog();
        $writes = array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^\s*(?:insert|update|delete|replace)\b/i', $query['query']) === 1);
        $this->assertSame([], $writes);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => self::CART]);
        $this->assertDatabaseHas('system_message', ['id' => 1, 'read_time' => 0, 'delete_time' => 0]);
    }

    public function test_cart_projects_profile_and_balance_independently(): void
    {
        $profile = ['username', 'email', 'address1', 'phonenumber'];
        $all = [...$profile, 'credit'];
        foreach ([41 => [], 43 => $profile, 44 => ['credit'], 45 => $all, 0 => $all] as $id => $fields) {
            $response = $this->getJson('/openapi/cart', $this->authorization($id))->assertOk()->assertJsonPath('status', 200);
            if (!$fields) {
                $response->assertJsonMissingPath('data.client');
                continue;
            }
            $this->assertEqualsCanonicalizing($fields, array_keys($response->json('data.client')));
            if (in_array('credit', $fields, true)) {
                $this->assertSame('30.66', (string) $response->json('data.client.credit'));
            }
            if (in_array('email', $fields, true)) {
                $response->assertJsonPath('data.client.email', 'owner@example.test');
            }
        }
    }

    public function test_quantity_response_only_includes_credit_with_invoice_permission(): void
    {
        $this->createProductEditTables([
            'products', 'pricing', 'product_config_options', 'product_config_links', 'customfields',
            'user_products', 'user_product_bates', 'nav_group', 'product_groups', 'promo_code',
        ]);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Services']);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Product', 'type' => 'other', 'groupid' => 1,
            'api_type' => 'normal', 'allow_qty' => 1, 'pay_type' => '{"pay_type":"recurring"}',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '12.34']);
        DB::table('cart_session')->where('uid', 7)->update(['cart_data' => json_encode([
            'products' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]], 'promo' => '',
        ])]);
        $this->putJson('/openapi/cart/goods/0/qty', ['qty' => 2], $this->authorization(43))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonMissingPath('data.client');
        $response = $this->putJson('/openapi/cart/products/0/qty', ['qty' => 3], $this->authorization(45))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['credit'], array_keys($response->json('data.client')));
        $this->assertSame('30.66', (string) $response->json('data.client.credit'));
    }

    public function test_only_the_assigned_permission_on_an_active_linked_contact_works(): void
    {
        foreach ([42, 46, 47] as $id) {
            $this->getJson('/openapi/cart', $this->authorization($id))->assertOk()->assertJsonPath('status', 403);
        }
        foreach ([41, 46, 47] as $id) {
            $this->getJson('/openapi/message', $this->authorization($id))->assertOk()->assertJsonPath('status', 403);
            $this->getJson('/openapi/log/system', $this->authorization($id))->assertOk()->assertJsonPath('status', 403);
        }
        $profile = $this->authorization(42);
        $this->getJson('/openapi/message', $profile)->assertOk()->assertJsonPath('data.message.0.content', 'Owner message');
        foreach (['system', 'login', 'api'] as $log) {
            $this->getJson('/openapi/log/'.$log, $profile)->assertOk()->assertJsonStructure(['data' => ['log', 'total']]);
        }
        $this->putJson('/openapi/message/1', [], $profile)->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(0, DB::table('system_message')->where('id', 1)->value('read_time'));
        DB::table('contacts')->where('id', 42)->update(['permissions' => '']);
        $this->deleteJson('/openapi/message/1', [], $profile)->assertOk()->assertJsonPath('status', 403);
        $this->assertDatabaseHas('system_message', ['id' => 1, 'delete_time' => 0]);
        $this->deleteJson('/openapi/cart/clear', [], $this->authorization(41))->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => '']);
    }

    public function test_guest_cart_stays_separate_and_account_actions_require_login(): void
    {
        $this->getJson('/openapi/cart?uid=7')->assertOk()->assertJsonPath('status', 200)->assertJsonMissingPath('data.client');
        $this->deleteJson('/openapi/cart/clear')->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/openapi/cart/checkout')->assertOk()->assertJsonPath('status', 405);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => self::CART]);
    }

    private function authorization(int $contact): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'owner', 'contactid' => $contact])];
    }
}
