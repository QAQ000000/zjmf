<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireContactPermission;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ContactRoutePermissionsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'cancel_requests', 'clients', 'clients_oauth', 'configuration', 'contacts',
            'currencies', 'host', 'host_category', 'invoice_items', 'invoices', 'nav_group', 'orders', 'plugin', 'pricing',
            'product_config_groups', 'product_config_links', 'products', 'renew_cycle', 'user_product_bates', 'user_products',
        ]);

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'contact-route-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'owner', 'status' => 1, 'currency' => 1]);
        DB::table('contacts')->insert([
            ['id' => 40, 'uid' => 7, 'status' => 1, 'permissions' => 'profile'],
            ['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 42, 'uid' => 7, 'status' => 1, 'permissions' => 'manageproducts'],
            ['id' => 43, 'uid' => 7, 'status' => 1, 'permissions' => 'orders'],
        ]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Fixture product', 'cancel_control' => 1, 'api_type' => 'normal',
            'pay_method' => 'prepayment',
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day'], JSON_THROW_ON_ERROR),
        ]);
        DB::table('host')->insert([
            'id' => 5, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'billingcycle' => 'monthly',
            'amount' => '18.25', 'regdate' => 1735689600, 'nextduedate' => 1767225600,
        ]);
    }

    public function test_oauth_requires_profile_on_the_effective_route(): void
    {
        DB::table('clients_oauth')->insert(['uid' => 7, 'type' => 'fixture', 'oauth' => '{}']);

        $this->postJson('/oauthBind/untie/fixture', [], $this->authorization(41))->assertOk()->assertJsonPath('status', 403);
        $this->getJson('/oauthBind', $this->authorization(41))->assertOk()->assertJsonPath('status', 403);
        $this->assertDatabaseHas('clients_oauth', ['uid' => 7, 'type' => 'fixture']);

        $this->getJson('/oauthBind', $this->authorization(40))->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/oauthBind/untie/fixture', [], $this->authorization(40))->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseMissing('clients_oauth', ['uid' => 7, 'type' => 'fixture']);
    }

    public function test_order_permission_authorizes_cancellation_on_home_and_both_api_prefixes(): void
    {
        $payload = ['id' => 5, 'type' => 'Endofbilling', 'reason' => 'Request from authorized contact'];
        foreach (['/host/cancel', '/openapi/hosts/5/cancel'] as $route) {
            $this->postJson($route, $payload, $this->authorization(42))->assertOk()->assertJsonPath('status', 403);
            $this->assertDatabaseEmpty('cancel_requests');

            $this->postJson($route, $payload, $this->authorization(43))->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('cancel_requests', ['relid' => 5, 'type' => 'Endofbilling']);
            $this->deleteJson($route, ['id' => 5], $this->authorization(42))->assertOk()->assertJsonPath('status', 403);
            $this->assertDatabaseHas('cancel_requests', ['relid' => 5, 'type' => 'Endofbilling']);
            $this->deleteJson($route, ['id' => 5], $this->authorization(43))->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseEmpty('cancel_requests');
        }
    }

    public function test_products_permission_authorizes_batch_renewal_preview_without_write(): void
    {
        $pricing = ['relid' => 11, 'type' => 'product', 'currency' => 1];
        foreach (config('price_type') as [$price, $setup]) {
            $pricing[$price] = -1;
            $pricing[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($pricing, ['monthly' => 22]));
        $host = DB::table('host')->where('id', 5)->first();

        $this->postJson('/host/batchrenewpage', ['host_ids' => [5]], $this->authorization(42))
            ->assertOk()->assertJsonPath('status', 403);
        $this->postJson('/host/batchrenewpage', ['host_ids' => [5]], $this->authorization(41))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', '18.25');
        foreach (['openapi/hosts', 'openapi/products'] as $prefix) {
            $path = '/'.$prefix.'/renew/batch?ids[]=5';
            $this->getJson($path, $this->authorization(42))->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
            $this->getJson($path, $this->authorization(41))
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', '18.25');
        }
        $this->assertEquals($host, DB::table('host')->where('id', 5)->first());
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('renew_cycle');
    }

    public function test_orders_permission_allows_upgrade_selection_and_quote_without_management_permission(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));
        }
        $this->createProductEditTables([
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'product_groups',
            'product_upgrade_products', 'promo_code',
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture plans']);
        DB::table('products')->insert([
            ['id' => 12, 'gid' => 1, 'name' => 'Current plan', 'pay_type' => '{"pay_type":"onetime"}'],
            ['id' => 20, 'gid' => 1, 'name' => 'Upgrade target', 'pay_type' => '{"pay_type":"onetime"}'],
        ]);
        DB::table('product_upgrade_products')->insert(['product_id' => 12, 'upgrade_product_id' => 20]);
        DB::table('host')->insert([
            'id' => 6, 'uid' => 7, 'productid' => 12, 'billingcycle' => 'onetime',
            'regdate' => time(), 'firstpaymentamount' => 100, 'domainstatus' => 'Active',
        ]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 20, 'currency' => 1, 'onetime' => 200]);

        $homePayload = ['hid' => 6, 'pid' => 20, 'billingcycle' => 'onetime', 'currencyid' => 1];
        $apiPayload = ['product_id' => 20, 'billingcycle' => 'onetime', 'currencyid' => 1];
        $draftKey = 'upgrade_down_product_7_6';
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $this->postJson('/upgrade/upgrade_product_post', $homePayload, $this->authorization(42))
            ->assertOk()->assertJsonPath('status', 403);
        foreach (['openapi'] as $prefix) {
            $this->postJson('/'.$prefix.'/hosts/6/actions/upgrade', $apiPayload, $this->authorization(42))
                ->assertOk()->assertJsonPath('status', 403);
        }
        $this->assertSame([], $writes);
        $this->assertNull(Cache::get($draftKey));

        $this->postJson('/upgrade/upgrade_product_post', $homePayload, $this->authorization(43))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($homePayload, Cache::get($draftKey));
        foreach (['openapi'] as $prefix) {
            $this->postJson('/'.$prefix.'/hosts/6/actions/upgrade', $apiPayload, $this->authorization(43))
                ->assertOk()->assertJson(['status' => 200])->assertJsonPath('data.amount_total', '100.00');
        }
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseHas('host', ['id' => 6, 'productid' => 12]);
    }

    public function test_management_permission_allows_remarks_categories_and_auto_renew_without_orders_permission(): void
    {
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $actions = [
            ['POST', '/host/remark', ['id' => 5, 'remark' => 'New remark']],
            ['POST', '/host/savecate', ['cate_name' => 'Managed services']],
            ['POST', '/host/autorenew', ['hostid' => 5, 'initiative_renew' => 1]],
            ['PUT', '/openapi/hosts/5/renew', ['initiative_renew' => 0]],
            ['PUT', '/openapi/products/5/renew', ['initiative_renew' => 1]],
        ];

        foreach ($actions as [$method, $path, $payload]) {
            $this->json($method, $path, $payload, $this->authorization(43))->assertOk()->assertJsonPath('status', 403);
        }
        $this->assertSame([], $writes);

        foreach ($actions as [$method, $path, $payload]) {
            $this->json($method, $path, $payload, $this->authorization(42))->assertOk()->assertJsonPath('status', 200);
            if (isset($payload['initiative_renew'])) {
                $this->assertDatabaseHas('host', ['id' => 5, 'initiative_renew' => $payload['initiative_renew']]);
            }
        }
        $this->assertDatabaseHas('host', ['id' => 5, 'remark' => 'New remark']);
        $this->assertDatabaseHas('host_category', ['uid' => 7, 'name' => 'Managed services']);
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_module_routes_distinguish_product_reads_and_controls_on_both_prefixes(): void
    {
        $writes = [];
        DB::listen(static function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(?:insert|update|delete)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });

        $controls = ['repassword', 'reinstall', 'on', 'off', 'reboot', 'hard_off', 'hard_reboot', 'bmc', 'kvm', 'ikvm', 'vnc', 'rescue'];
        foreach (['openapi'] as $prefix) {
            $module = '/'.$prefix.'/hosts/5/module';
            foreach ($controls as $action) {
                $this->putJson($module.'/'.$action, [], $this->authorization(41))
                    ->assertOk()->assertJsonPath('status', 403);
            }
            foreach (['reinstall_buy', 'flow_packet_buy'] as $action) {
                $this->postJson($module.'/'.$action, [], $this->authorization(41))
                    ->assertOk()->assertJsonPath('status', 403);
            }
            foreach (['', '/reinstall', '/charts', '/status'] as $action) {
                $this->getJson($module.$action, $this->authorization(42))->assertOk()->assertJsonPath('status', 403);
            }
        }

        $this->assertSame([], $writes);
    }

    public function test_resolved_route_middleware_distinguishes_placing_orders_from_managing_hosts(): void
    {
        foreach ([
            ['GET', '/oauthBind', 'profile'],
            ['POST', '/oauthBind/untie/fixture', 'profile'],
            ['POST', '/zjmf_finance_api/reset', 'profile'],
            ['POST', '/zjmf_finance_api/open', 'profile'],
            ['GET', '/zjmf_finance_api/summary', 'profile'],
            ['GET', '/interflow/accountbind', 'profile'],
            ['POST', '/interflow/accountbind', 'profile'],
            ['POST', '/mccert/consent', 'profile'],
            ['POST', '/mccert/verify', 'profile'],
            ['POST', '/host/renew', 'orders'],
            ['POST', '/host/batchrenewpage', 'products'],
            ['POST', '/provision/upstream-info', 'products'],
            ['POST', '/host/batchrenew', 'orders'],
            ['POST', '/host/hourdayrenew', 'orders'],
            ['POST', '/host/cycletomonyear', 'orders'],
            ['GET', '/host/cancel', 'products'],
            ['POST', '/host/cancel', 'orders'],
            ['DELETE', '/host/cancel', 'orders'],
            ['GET', '/upgrade/index/5', 'products'],
            ['GET', '/upgrade/upgrade_config_page', 'products'],
            ['GET', '/upgrade/upgrade_product/5', 'products'],
            ['GET', '/upgrade/upgrade_product_page', 'products'],
            ['POST', '/upgrade/upgrade_config_post', 'orders'],
            ['POST', '/upgrade/add_promo_code', 'orders'],
            ['POST', '/upgrade/remove_promo_code', 'orders'],
            ['POST', '/upgrade/checkout_config_upgrade', 'orders'],
            ['POST', '/upgrade/upgrade_product_post', 'orders'],
            ['POST', '/upgrade/add_promo_code_product', 'orders'],
            ['POST', '/upgrade/remove_promo_code_product', 'orders'],
            ['POST', '/upgrade/checkout_upgrade_product', 'orders'],
            ['POST', '/host/autorenew', 'manageproducts'],
            ['POST', '/host/remark', 'manageproducts'],
            ['POST', '/host/savecate', 'manageproducts'],
            ['POST', '/host/transfercate', 'manageproducts'],
            ['DELETE', '/host/cate', 'manageproducts'],
        ] as [$method, $path, $permission]) {
            $this->assertRoutePermission($method, $path, $permission);
        }

        foreach (['openapi'] as $prefix) {
            foreach (['hosts', 'products'] as $type) {
                $path = '/'.$prefix.'/'.$type;
                $this->assertRoutePermission('POST', $path.'/renew/batch', 'orders');
                $this->assertRoutePermission('POST', $path.'/5/renew', 'orders');
                $this->assertRoutePermission('PUT', $path.'/5/renew', 'manageproducts');
                $this->assertRoutePermission('GET', $path.'/5/actions/upgradeconfig', 'products');
                $this->assertRoutePermission('POST', $path.'/5/actions/upgradeconfig', 'orders');
                $this->assertRoutePermission('PUT', $path.'/5/actions/upgradeconfig/promo', 'orders');
                $this->assertRoutePermission('DELETE', $path.'/5/actions/upgradeconfig/promo', 'orders');
                $this->assertRoutePermission('POST', $path.'/5/actions/upgradeconfig/checkout', 'orders');
            }
            $host = '/'.$prefix.'/hosts/5';
            $this->assertRoutePermission('GET', $host.'/cancel', 'products');
            $this->assertRoutePermission('POST', $host.'/cancel', 'orders');
            $this->assertRoutePermission('DELETE', $host.'/cancel', 'orders');
            $this->assertRoutePermission('GET', $host.'/actions/upgrade', 'products');
            $this->assertRoutePermission('POST', $host.'/actions/upgrade', 'orders');
            $this->assertRoutePermission('PUT', $host.'/actions/upgrade/promo', 'orders');
            $this->assertRoutePermission('DELETE', $host.'/actions/upgrade/promo', 'orders');
            $this->assertRoutePermission('POST', $host.'/actions/upgrade/checkout', 'orders');
        }
    }

    private function assertRoutePermission(string $method, string $path, string $permission): void
    {
        $route = app('router')->getRoutes()->match(Request::create($path, $method));

        $this->assertContains(RequireContactPermission::class.':'.$permission, $route->gatherMiddleware(), $method.' '.$path);
    }

    private function authorization(int $contactId): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'owner', 'contactid' => $contactId])];
    }
}
