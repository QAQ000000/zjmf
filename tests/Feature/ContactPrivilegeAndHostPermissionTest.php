<?php

namespace Tests\Feature;

use App\Http\Controllers\OpenApi\HostController as OpenApiHostController;
use App\Http\Controllers\OpenApi\ProductController as OpenApiProductController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ContactPrivilegeAndHostPermissionTest extends TestCase
{
    use ProductEditDatabase;

    private const ROOT_SECRET = 'root-secret-fixture-value';
    private const API_KEY = 'Fixture-Api-Key-2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'affiliates', 'affiliates_withdraw', 'api_resource_log', 'api_user_product',
            'cancel_requests', 'certifi_company', 'certifi_person', 'client_groups', 'clients',
            'configuration', 'contacts', 'currencies', 'customfields', 'customfieldsvalues',
            'dcim_servers', 'developer', 'downloads', 'host', 'host_config_options', 'invoice_items',
            'invoices', 'nav', 'nav_group', 'orders', 'plugin', 'pricing', 'product_config_groups',
            'product_config_links', 'product_config_options', 'product_config_options_sub',
            'product_downloads', 'product_groups', 'products', 'servers', 'zjmf_finance_api',
        ]);

        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'contact-priv-test-cookie'],
            ['setting' => 'affiliate_enabled', 'value' => '1'],
            ['setting' => 'allow_login_phone', 'value' => '1'],
            ['setting' => 'allow_resource_api', 'value' => '1'],
            ['setting' => 'is_captcha', 'value' => '0'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
            ['setting' => 'second_verify_home', 'value' => '0'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'owner', 'email' => 'owner@example.test', 'status' => 1, 'currency' => 1, 'defaultgateway' => 'balance'],
            ['id' => 8, 'username' => 'other', 'email' => 'other@example.test', 'status' => 1, 'currency' => 1, 'defaultgateway' => 'balance'],
        ]);
        DB::table('contacts')->insert([
            ['id' => 40, 'uid' => 7, 'username' => 'zero', 'email' => 'zero@example.test', 'status' => 1, 'permissions' => ''],
            ['id' => 41, 'uid' => 7, 'username' => 'contacts-only', 'email' => 'contacts@example.test', 'status' => 1, 'permissions' => 'contacts'],
            ['id' => 42, 'uid' => 7, 'username' => 'products-only', 'email' => 'products@example.test', 'status' => 1, 'permissions' => 'products'],
            ['id' => 43, 'uid' => 7, 'username' => 'manage-only', 'email' => 'manage@example.test', 'status' => 1, 'permissions' => 'products,manageproducts'],
            ['id' => 44, 'uid' => 7, 'username' => 'profile-only', 'email' => 'profile@example.test', 'status' => 1, 'permissions' => 'profile'],
            ['id' => 45, 'uid' => 7, 'username' => 'disabled', 'email' => 'disabled@example.test', 'status' => 0, 'permissions' => 'profile,products,manageproducts,contacts'],
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Default Group']);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Compute']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 1, 'groupid' => 1, 'type' => 'cloud', 'api_type' => 'normal',
            'name' => 'Fixture Cloud', 'pay_method' => 'prepayment',
            'pay_type' => json_encode(['pay_type' => 'recurring'], JSON_THROW_ON_ERROR),
        ]);
        DB::table('orders')->insert(['id' => 51, 'uid' => 7, 'invoiceid' => 61, 'ordernum' => 'ORD-51']);
        DB::table('invoices')->insert(['id' => 61, 'uid' => 7, 'status' => 'Paid', 'payment_status' => 'Paid']);
        DB::table('host')->insert([
            'id' => 5, 'uid' => 7, 'productid' => 11, 'orderid' => 51, 'domainstatus' => 'Active',
            'billingcycle' => 'monthly', 'domain' => 'srv5.example.test', 'dedicatedip' => '192.0.2.5',
            'username' => 'root', 'password' => cmf_encrypt(self::ROOT_SECRET), 'remark' => 'original-remark',
            'suspendreason' => '', 'amount' => '10.00', 'firstpaymentamount' => '10.00',
            'regdate' => time() - 86400, 'nextduedate' => time() + 86400 * 30,
        ]);
        DB::table('affiliates')->insert(['uid' => 7, 'balance' => 15]);
        DB::table('api_resource_log')->insert(['uid' => 7, 'pid' => 11, 'create_time' => strtotime('yesterday noon')]);
    }

    public function test_contact_cannot_self_escalate_create_or_delete_contacts_even_with_contacts_permission(): void
    {
        foreach ([40, 41, 45] as $contactId) {
            $token = $this->token($contactId);
            $writes = [];
            DB::listen(static function (QueryExecuted $query) use (&$writes): void {
                if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                    $writes[] = $query->sql;
                }
            });

            $this->withToken($token)->postJson('/contacts/save', [
                'cid' => 40,
                'email' => 'zero@example.test',
                'username' => 'escalated',
                'permissions' => ['profile', 'contacts', 'products', 'manageproducts', 'invoices', 'tickets'],
            ])->assertOk()->assertJsonPath('status', 403);

            $this->withToken($token)->postJson('/contacts/save', [
                'email' => 'rogue-new@example.test',
                'username' => 'rogue',
                'permissions' => ['profile', 'products'],
            ])->assertOk()->assertJsonPath('status', 403);

            $this->withToken($token)->deleteJson('/contacts/del', ['cid' => 40])
                ->assertOk()->assertJsonPath('status', 403);

            $this->assertSame([], $writes);
        }

        $this->withToken($this->token(40))->getJson('/contacts/index')
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertSame('', DB::table('contacts')->where('id', 40)->value('permissions'));
        $this->assertDatabaseMissing('contacts', ['email' => 'rogue-new@example.test']);
    }

    public function test_owner_can_manage_contacts_and_invalid_permissions_or_types_are_rejected(): void
    {
        $ownerToken = $this->token(0);

        $this->withToken($ownerToken)->postJson('/contacts/save', [
            'cid' => 'abc',
            'email' => 'valid@example.test',
        ])->assertOk()->assertJsonPath('status', 400);

        $this->withToken($ownerToken)->postJson('/contacts/save', [
            'email' => 'valid@example.test',
            'username' => str_repeat('a', 101),
            'permissions' => ['products'],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->withToken($ownerToken)->postJson('/contacts/save', [
            'email' => 'valid@example.test',
            'username' => 'validuser',
            'permissions' => ['products', 'nonexistent_perm'],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->withToken($ownerToken)->postJson('/contacts/save', [
            'cid' => 40,
            'email' => ['nested' => 'bad@example.test'],
        ])->assertOk()->assertJsonPath('status', 400);

        $this->withToken($ownerToken)->postJson('/contacts/save', [
            'cid' => 40,
            'email' => 'zero@example.test',
            'username' => 'zero_updated',
            'permissions' => ['products', 'tickets'],
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('products,tickets', DB::table('contacts')->where('id', 40)->value('permissions'));
    }

    public static function profileProtectedRoutes(): iterable
    {
        yield 'openapi user read' => ['GET', '/openapi/user'];
        yield 'openapi user write' => ['POST', '/openapi/user', ['username' => 'pwned']];
        yield 'openapi security info' => ['GET', '/openapi/security_info'];
        yield 'openapi phone bind' => ['PUT', '/openapi/phone_bind', ['phone' => '13800138000', 'code' => '1234', 'phone_code' => '86']];
        yield 'openapi email bind' => ['PUT', '/openapi/email_bind', ['email' => 'pwned@example.test', 'code' => '1234']];
        yield 'openapi login notice' => ['PUT', '/openapi/login_notice', ['type' => 'email', 'status' => 1]];
        yield 'openapi realname' => ['GET', '/openapi/real_name_auth'];
        yield 'home user info read' => ['GET', '/user_info'];
        yield 'home user info update' => ['PUT', '/user_info', ['username' => 'pwned']];
        yield 'home second verify' => ['POST', '/toggle_second_verify', ['second_verify' => 1]];
        yield 'home api pwd' => ['POST', '/modify_api_pwd', ['api_password' => 'secret123']];
    }

    #[DataProvider('profileProtectedRoutes')]
    public function test_contact_without_profile_permission_is_rejected_without_writes(string $method, string $uri, array $payload = []): void
    {
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->withToken($this->token(40))->json($method, $uri, $payload)
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertSame([], $writes);
        $this->assertSame('owner', DB::table('clients')->where('id', 7)->value('username'));
    }

    public function test_profile_contact_can_read_openapi_user_while_affiliate_routes_require_affiliates_permission(): void
    {
        $this->withToken($this->token(44))->getJson('/openapi/user')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.client.username', 'owner');

        foreach (['/openapi/affiliates', '/openapi/affiliates/withdraw_record', '/openapi/affiliates/record', '/openapi/affiliates/user'] as $uri) {
            $this->withToken($this->token(40))->getJson($uri)
                ->assertOk()->assertJsonPath('status', 403);
        }
    }

    public function test_profile_contact_gets_user_info_without_the_main_account_api_key(): void
    {
        DB::table('clients')->where('id', 7)->update([
            'api_open' => 1,
            'api_password' => aesPasswordEncode(self::API_KEY),
        ]);

        $this->withToken($this->token(0))->getJson('/user_info')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('user.api_password', self::API_KEY);

        $response = $this->withToken($this->token(44))->getJson('/user_info?contactid=0')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('user.api_password', '');
        $this->assertStringNotContainsString(self::API_KEY, (string) $response->getContent());
    }

    public static function apiKeyRoutes(): iterable
    {
        yield 'read' => ['GET', '/get_api_pwd'];
        yield 'set' => ['POST', '/modify_api_pwd', ['api_password' => 'Other-Key-2026']];
        yield 'generate' => ['GET', '/auto_api_pwd'];
        yield 'reset' => ['POST', '/zjmf_finance_api/reset'];
        yield 'enable' => ['POST', '/zjmf_finance_api/open', ['api_open' => 1]];
        yield 'summary' => ['GET', '/zjmf_finance_api/summary'];
        yield 'cart summary' => ['GET', '/cart/summary'];
    }

    #[DataProvider('apiKeyRoutes')]
    public function test_profile_contact_cannot_read_or_manage_the_main_account_api_key(string $method, string $uri, array $payload = []): void
    {
        $storedKey = aesPasswordEncode(self::API_KEY);
        DB::table('clients')->where('id', 7)->update(['api_open' => 1, 'api_password' => $storedKey]);
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $response = $this->withToken($this->token(44))->json($method, $uri, $payload)
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertStringNotContainsString(self::API_KEY, (string) $response->getContent());
        $this->assertSame([], $writes);
        $this->assertDatabaseHas('clients', ['id' => 7, 'api_open' => 1, 'api_password' => $storedKey]);
    }

    public function test_main_account_can_set_and_read_its_api_key(): void
    {
        $this->withToken($this->token(0))->postJson('/modify_api_pwd', ['api_password' => self::API_KEY])
            ->assertOk()->assertJsonPath('status', 200);

        $this->getJson('/get_api_pwd')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data', self::API_KEY);

        $this->postJson('/zjmf_finance_api/open', ['api_open' => 1])->assertOk()->assertJsonPath('status', 200);
        foreach (['/zjmf_finance_api/summary', '/cart/summary'] as $uri) {
            $this->getJson($uri)->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('data.client.api_password', self::API_KEY);
        }
    }

    public static function hostReadRoutes(): iterable
    {
        yield 'openapi hosts list' => ['GET', '/openapi/hosts'];
        yield 'openapi host detail' => ['GET', '/openapi/hosts/5'];
        yield 'openapi host logs' => ['GET', '/openapi/hosts/5/logs'];
        yield 'openapi host downloads' => ['GET', '/openapi/hosts/5/downloads'];
        yield 'openapi host renew quote' => ['GET', '/openapi/hosts/5/renew'];
        yield 'openapi host cancel quote' => ['GET', '/openapi/hosts/5/cancel'];
        yield 'openapi host upgrade config quote' => ['GET', '/openapi/hosts/5/actions/upgradeconfig'];
        yield 'openapi host upgrade product quote' => ['GET', '/openapi/hosts/5/actions/upgrade'];
        yield 'openapi products list' => ['GET', '/openapi/products/cates/1'];
        yield 'openapi product detail' => ['GET', '/openapi/products/5'];
        yield 'openapi product renew quote' => ['GET', '/openapi/products/5/renew'];
        yield 'home host list' => ['GET', '/host/list'];
        yield 'home host cancel page' => ['GET', '/host/cancelpage?host_id=5'];
    }

    #[DataProvider('hostReadRoutes')]
    public function test_contact_without_products_permission_cannot_read_hosts_or_root_password(string $method, string $uri): void
    {
        $response = $this->withToken($this->token(40))->json($method, $uri)
            ->assertOk()->assertJsonPath('status', 403);
        $this->assertStringNotContainsString(self::ROOT_SECRET, (string) $response->getContent());
    }

    public function test_direct_controller_host_and_product_detail_enforce_contact_view_permission(): void
    {
        $request = Request::create('/openapi/hosts/5', 'GET');
        $request->attributes->set('uid', 7);
        $request->attributes->set('contactid', 40);
        $this->app->instance('request', $request);

        $hostController = new OpenApiHostController();
        $hostResult = json_decode((string) $hostController->getHostDetail(5)->getContent(), true);
        $this->assertSame(400, $hostResult['status']);
        $this->assertStringNotContainsString(self::ROOT_SECRET, json_encode($hostResult));

        $productController = new OpenApiProductController();
        $productResult = json_decode((string) $productController->getProductDetail(5)->getContent(), true);
        $this->assertSame(400, $productResult['status']);
        $this->assertStringNotContainsString(self::ROOT_SECRET, json_encode($productResult));
    }

    public static function hostMutationRoutes(): iterable
    {
        yield 'openapi host renew' => ['POST', '/openapi/hosts/5/renew', ['billingcycle' => 'monthly']];
        yield 'openapi host autorenew' => ['PUT', '/openapi/hosts/5/renew', ['initiative_renew' => 0]];
        yield 'openapi host cancel' => ['POST', '/openapi/hosts/5/cancel', ['type' => 'Endofbilling', 'reason' => 'test']];
        yield 'openapi host delete cancel' => ['DELETE', '/openapi/hosts/5/cancel'];
        yield 'openapi product renew' => ['POST', '/openapi/products/5/renew', ['billingcycle' => 'monthly']];
        yield 'openapi product autorenew' => ['PUT', '/openapi/products/5/renew', ['initiative_renew' => 0]];
        yield 'home host remark' => ['POST', '/host/remark', ['id' => 5, 'remark' => 'tampered']];
        yield 'home host autorenew' => ['POST', '/host/autorenew', ['id' => 5, 'initiative_renew' => 0]];
        yield 'home host renew' => ['POST', '/host/renew', ['hostid' => 5, 'billingcycle' => 'monthly']];
        yield 'home host cancel' => ['POST', '/host/cancel', ['id' => 5, 'type' => 'Endofbilling']];
    }

    #[DataProvider('hostMutationRoutes')]
    public function test_products_only_contact_can_read_detail_but_cannot_mutate_hosts(string $method, string $uri, array $payload = []): void
    {
        $this->withToken($this->token(42))->getJson('/openapi/hosts/5')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.host.password', self::ROOT_SECRET);

        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->withToken($this->token(42))->json($method, $uri, $payload)
            ->assertOk()->assertJsonPath('status', 403);

        $this->assertSame([], $writes);
        $this->assertSame('original-remark', DB::table('host')->where('id', 5)->value('remark'));
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_manageproducts_contact_can_update_host_remark(): void
    {
        $this->withToken($this->token(43))->postJson('/host/remark', [
            'id' => 5,
            'remark' => 'authorized-update',
        ])->assertOk()->assertJsonPath('status', 200);

        $this->assertSame('authorized-update', DB::table('host')->where('id', 5)->value('remark'));
    }

    public function test_openapi_login_scalar_phone_payload_returns_validation_400_instead_of_type_error(): void
    {
        $this->postJson('/openapi/login', ['phone' => '1'])
            ->assertOk()->assertJsonPath('status', 400);
    }

    public function test_no_ambiguous_cache_helper_calls_remain_and_explicit_cache_reads_work(): void
    {
        Cache::put('market_jwt', 'explicit-market-jwt', 60);
        $this->assertSame('explicit-market-jwt', Cache::get('market_jwt'));
        $this->assertNull(Cache::get('missing_cache_key_for_isset_check'));
    }

    private function token(int $contactId): string
    {
        return createJwt(['id' => 7, 'username' => 'owner', 'contactid' => $contactId]);
    }
}
