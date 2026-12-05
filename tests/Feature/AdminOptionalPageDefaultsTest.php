<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminOptionalPageDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access',
            'activity_log', 'admin_log', 'express', 'promo_code', 'plugin', 'clients',
            'api_resource_log', 'api_user_product', 'host', 'products',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'optional-admin-fixture'],
            ['setting' => 'allow_resource_api', 'value' => '1'],
        ]);
        DB::table('user')->insert([
            'id' => 1, 'user_login' => 'Fixture administrator', 'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->withoutExceptionHandling();
    }

    public static function promotionOptions(): iterable
    {
        yield 'both optional values omitted' => [[], '', 0];
        yield 'notes omitted' => [['is_discount' => 1], '', 1];
        yield 'discount flag omitted' => [['notes' => 'Fixture note'], 'Fixture note', 0];
        yield 'explicit values preserved' => [['notes' => 'Retain this note', 'is_discount' => 1], 'Retain this note', 1];
        yield 'explicit empty values' => [['notes' => '', 'is_discount' => 0], '', 0];
    }

    #[DataProvider('promotionOptions')]
    public function test_promotion_add_saves_optional_values_and_preserves_duplicate_validation(array $options, string $notes, int $discount): void
    {
        $payload = array_replace([
            'code' => 'OPTIONAL_FIXTURE', 'type' => 'percent', 'value' => 12.5,
            'start_time' => 0, 'expiration_time' => 0,
        ], $options);
        $this->postJson('/admin/add_promo_code', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('promo_code', [
            'code' => 'OPTIONAL_FIXTURE', 'type' => 'percent', 'value' => 12.5,
            'notes' => $notes, 'is_discount' => $discount,
        ]);
        $this->postJson('/admin/add_promo_code', $payload)->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseCount('promo_code', 1);
        $this->assertDatabaseCount('activity_log', 1);
    }

    public function test_express_add_page_is_empty_and_edit_reads_the_requested_record(): void
    {
        DB::table('express')->insert(['id' => 11, 'name' => 'Fixture carrier', 'price' => 12.5]);
        $this->getJson('/admin/voucher/express')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.express', []);
        $this->getJson('/admin/voucher/express?id=11')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.express.name', 'Fixture carrier')->assertJsonPath('data.express.price', 12.5);
        $this->getJson('/admin/voucher/express?id=99')->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('express', 1);
    }

    public function test_oauth_uninstall_uses_the_installed_name_without_constructing_the_driver(): void
    {
        if (!class_exists('oauth\\optional_page_fixture\\OptionalPageFixture', false)) {
            class_alias(OptionalPageDefaultsOAuthDriver::class, 'oauth\\optional_page_fixture\\OptionalPageFixture');
        }
        DB::table('plugin')->insert([
            ['name' => 'OptionalPageFixture', 'module' => 'oauth', 'title' => 'Fixture login'],
            ['name' => 'OtherFixture', 'module' => 'oauth', 'title' => 'Other login'],
            ['name' => 'OptionalPageFixture', 'module' => 'sms', 'title' => 'Keep SMS'],
        ]);
        $this->postJson('/admin/oauth/active', ['dirName' => 'OptionalPageFixture'])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', 'Fixture login卸载成功');
        $this->assertDatabaseMissing('plugin', ['name' => 'OptionalPageFixture', 'module' => 'oauth']);
        $this->assertDatabaseHas('plugin', ['name' => 'OtherFixture', 'module' => 'oauth']);
        $this->assertDatabaseHas('plugin', ['name' => 'OptionalPageFixture', 'module' => 'sms']);
        $this->assertStringEndsWith('三方登录Fixture login卸载成功', DB::table('activity_log')->sole()->description);
        $this->postJson('/admin/oauth/active', ['dirName' => 'NonexistentOptionalFixture'])
            ->assertOk()->assertJsonPath('status', 400);
    }

    public static function closedApiTargets(): iterable
    {
        yield 'target omitted' => [''];
        yield 'target not found' => ['?uid=99'];
        yield 'target not enabled' => ['?uid=7'];
    }

    #[DataProvider('closedApiTargets')]
    public function test_missing_or_closed_customer_api_returns_the_existing_business_error(string $query): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'API not enabled', 'api_open' => 0]);
        $this->getJson('/admin/zjmf_finance_api/summary'.$query)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '暂未开通API功能');
    }

    public static function apiCounts(): iterable
    {
        yield 'all zero' => [0, 0, 0, '0%', 1];
        yield 'new traffic' => [2, 0, 0, '100%', 1];
        yield 'traffic falls to zero' => [0, 0, 2, '0%', 0];
        yield 'less traffic after an empty day' => [1, 0, 2, '100%', 0];
        yield 'normal comparison' => [3, 2, 1, '150%', 1];
    }

    #[DataProvider('apiCounts')]
    public function test_admin_summary_uses_the_authorized_target_and_handles_empty_comparison_counts(
        int $today, int $yesterday, int $before, string $ratio, int $up,
    ): void {
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Target customer', 'api_open' => 1, 'api_password' => aesPasswordEncode('target-fixture')],
            ['id' => 8, 'username' => 'Other customer', 'api_open' => 1, 'api_password' => aesPasswordEncode('other-fixture')],
        ]);
        foreach ([$today, $yesterday, $before] as $days => $count) {
            for ($i = 0; $i < $count; $i++) {
                DB::table('api_resource_log')->insert(['uid' => 7, 'pid' => 11, 'create_time' => strtotime('-'.$days.' days noon')]);
            }
        }
        DB::table('api_resource_log')->insert(['uid' => 8, 'pid' => 12, 'create_time' => strtotime('today noon')]);
        DB::table('products')->insert([['id' => 11, 'name' => 'Target product'], ['id' => 12, 'name' => 'Other product']]);
        DB::table('api_user_product')->insert([
            ['uid' => 7, 'pid' => 11, 'qty' => 2, 'ontrial' => 1],
            ['uid' => 8, 'pid' => 12, 'qty' => 9, 'ontrial' => 9],
        ]);
        $response = $this->getJson('/admin/zjmf_finance_api/summary?uid=7')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.client.api_password', 'target-fixture')
            ->assertJsonPath('data.client.api_count', $today)->assertJsonPath('data.client.ratio', $ratio)
            ->assertJsonPath('data.client.up', $up)->assertJsonCount(1, 'data.free_products')
            ->assertJsonPath('data.free_products.0.name', 'Target product')
            ->assertJsonPath('data.form_api', [0, 0, 0, 0, $before, $yesterday, $today]);
        $this->assertNull($this->app['request']->attributes->get('uid'));
        $response->assertJsonMissing(['api_password' => 'other-fixture']);
    }

    public function test_summary_preserves_sales_customer_scope(): void
    {
        DB::table('user')->insert([
            'id' => 2, 'user_login' => 'Fixture sales', 'user_status' => 1, 'last_login_time' => time(),
            'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0,
        ]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 2, 'user_id' => 2]);
        DB::table('auth_rule')->insert([
            'id' => 501, 'name' => 'app\\admin\\controller\\zjmffinanceapicontroller::summary',
            'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
        ]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 501]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owned customer', 'sale_id' => 2, 'api_open' => 1],
            ['id' => 8, 'username' => 'Other sales customer', 'sale_id' => 3, 'api_open' => 1],
        ]);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2]])
            ->getJson('/admin/zjmf_finance_api/summary?uid=8')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonMissingPath('data.client.api_password');
        $this->getJson('/admin/zjmf_finance_api/summary?uid=7')->assertOk()->assertJsonPath('status', 200);
        $this->assertNull($this->app['request']->attributes->get('uid'));
    }

    public function test_summary_respects_the_global_api_switch(): void
    {
        DB::table('clients')->insert(['id' => 7, 'api_open' => 1, 'api_password' => aesPasswordEncode('fixture-key')]);
        DB::table('configuration')->where('setting', 'allow_resource_api')->update(['value' => '0']);
        $this->getJson('/admin/zjmf_finance_api/summary?uid=7')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonMissingPath('data.client.api_password');
    }

    public static function authorizedAdminEndpoints(): iterable
    {
        yield 'promo' => ['POST', '/admin/add_promo_code'];
        yield 'express' => ['GET', '/admin/voucher/express'];
        yield 'summary' => ['GET', '/admin/zjmf_finance_api/summary?uid=7'];
    }

    #[DataProvider('authorizedAdminEndpoints')]
    public function test_existing_action_permissions_are_checked_before_optional_page_data(string $method, string $url): void
    {
        DB::table('user')->insert([
            'id' => 2, 'user_login' => 'Unprivileged fixture', 'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 2, 'user_id' => 2]);
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [2], 'AUTH_IDS_2' => '[]'])
            ->json($method, $url)->assertOk()->assertJsonPath('status', 401);
        $this->assertDatabaseEmpty('promo_code');
        $this->assertDatabaseEmpty('activity_log');
    }

    public static function adminEndpoints(): iterable
    {
        yield 'promo' => ['POST', '/admin/add_promo_code'];
        yield 'express' => ['GET', '/admin/voucher/express'];
        yield 'summary' => ['GET', '/admin/zjmf_finance_api/summary?uid=7'];
        yield 'oauth' => ['POST', '/admin/oauth/active'];
    }

    #[DataProvider('adminEndpoints')]
    public function test_all_affected_admin_routes_keep_the_login_boundary(string $method, string $url): void
    {
        $this->withSession(['ADMIN_ID' => null])->json($method, $url)->assertOk()->assertJsonPath('status', 405);
    }
}

final class OptionalPageDefaultsOAuthDriver
{
    public function __construct()
    {
        throw new \LogicException('Uninstall must not construct or invoke the driver');
    }
}
