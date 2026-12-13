<?php

namespace Tests\Feature;

use App\Support\AdminOrderHostAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminOrderHostPaginationTest extends TestCase
{
    use ProductEditDatabase;

    private const ORDERS = '/admin/order/search';
    private const ORDER_HOSTS = '/admin/order/hosts';
    private const SUPPLIER_ORDERS = '/admin/zjmf_finance_api/order';
    private const SUPPLIER_ORDER_HOSTS = '/admin/zjmf_finance_api/order_hosts';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        $this->createProductEditTables([
            'auth_access', 'auth_rule', 'cancel_requests', 'clients', 'configuration', 'currencies',
            'host', 'invoices', 'option', 'orders', 'plugin', 'products', 'role', 'role_user', 'upgrades',
            'user', 'user_token', 'zjmf_finance_api',
        ]);
        DB::table('auth_rule')->insert([
            ['id' => 2, 'name' => 'order', 'url' => '/order-list', 'is_display' => 1],
            ['id' => 15, 'name' => 'app\admin\controller\OrderController', 'url' => '/order-list', 'is_display' => 1],
            ['id' => 2127, 'name' => 'supplier-orders', 'url' => '/supplier-order-list', 'is_display' => 1],
        ]);
        $this->migration()->up();
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'is_sale' => 0, 'only_mine' => 0],
            ['id' => 9, 'user_status' => 1, 'last_login_time' => time(), 'is_sale' => 1, 'only_mine' => 1],
            ['id' => 10, 'user_status' => 1, 'last_login_time' => time(), 'is_sale' => 1, 'only_mine' => 1],
        ]);
        DB::unprepared(<<<'SQL'
            INSERT INTO role (id,status) VALUES (1,1), (3,1), (4,1);
            INSERT INTO role_user (user_id,role_id) VALUES (1,1), (9,3), (10,4);
            INSERT INTO clients (id,sale_id,currency,username) VALUES (1,9,1,'First customer'), (2,10,1,'Other customer');
            INSERT INTO currencies (id,prefix,suffix) VALUES (1,'$','');
            INSERT INTO zjmf_finance_api (id,is_resource) VALUES (1,0),(2,1),(3,0);
            INSERT INTO products (id,name,zjmf_api_id,upper_reaches_id) VALUES
                (1,'First supplier',1,0),(2,'Resource pool',2,0),(3,'Local',0,0),(4,'Second supplier',0,3);
            INSERT INTO invoices (id,uid,type,status,subtotal) VALUES
                (1,1,'product','Paid',200.25),(2,1,'upgrade','Paid',42.75),(3,1,'zjmf_flow_packet','Paid',7.25),
                (4,1,'zjmf_reinstall_times','Paid',12.25),(5,2,'product','Paid',10),(6,1,'product','Paid',4);
            INSERT INTO orders (id,uid,invoiceid,amount,status) VALUES
                (1,1,1,200.25,'Active'),(2,1,2,42.75,'Active'),(3,1,3,7.25,'Active'),(4,1,4,12.25,'Active'),
                (5,2,5,10,'Active'),(6,1,6,4,'Active'),(7,1,0,0,'Active');
            INSERT INTO host (id,uid,orderid,productid,billingcycle,firstpaymentamount) VALUES
                (1,1,1,1,'monthly',25),(2,1,1,4,'monthly',26),(3,1,1,2,'monthly',27),(4,1,1,3,'monthly',28),
                (5,1,2,1,'monthly',30),(6,1,3,1,'monthly',32),(7,1,4,1,'monthly',32),(8,2,5,1,'monthly',32),
                (9,1,6,3,'monthly',30);
            INSERT INTO upgrades (id,order_id,relid) VALUES (1,2,1),(2,2,1),(3,2,5),(4,2,2),(5,2,3),(6,2,90000);
            INSERT INTO cancel_requests (id,relid,type,reason,status,delete_time) VALUES
                (1,5,'Immediate','old cancellation',0,0),
                (2,5,'Endofbilling','latest valid cancellation',2,0),
                (3,5,'Immediate','deleted cancellation',0,100),
                (4,5,'Immediate','invalid cancellation',1,0);
            SQL);
        $this->withSession(['ADMIN_ID' => 1]);
    }

    public function test_both_lists_keep_full_hosts_by_default_and_bound_a_large_order_in_summary(): void
    {
        $hosts = [];
        foreach (range(10, 259) as $id) {
            $hosts[] = ['id' => $id, 'uid' => 1, 'orderid' => 1, 'productid' => 1, 'billingcycle' => 'monthly',
                'firstpaymentamount' => '19.50', 'domain' => "host-{$id}.example.test", 'dedicatedip' => '192.0.2.31', 'initiative_renew' => 1];
        }
        DB::table('host')->insert($hosts);

        foreach ([self::ORDERS => 254, self::SUPPLIER_ORDERS => 252] as $url => $expectedCount) {
            $full = $this->getJson($url.'?order=id')->assertOk()->assertJsonPath('status', 200);
            $summary = $this->getJson($url.'?order=id&hosts_mode=summary&hosts_preview_limit=200')->assertOk()
                ->assertJsonPath('status', 200);
            $fullOrders = array_column($full->json('list'), null, 'id');
            $summaryOrders = array_column($summary->json('list'), null, 'id');
            $this->assertCount($expectedCount, $fullOrders[1]['hosts']);
            $this->assertArrayNotHasKey('hosts_count', $fullOrders[1]);
            $this->assertArrayNotHasKey('hosts_has_more', $fullOrders[1]);
            $this->assertSame($expectedCount, $summaryOrders[1]['hosts_count']);
            $this->assertTrue($summaryOrders[1]['hosts_has_more']);
            $this->assertSame(array_slice($fullOrders[1]['hosts'], 0, 20), $summaryOrders[1]['hosts']);
            $this->assertSame('host-259.example.test', $summaryOrders[1]['hosts'][0]['domain']);
            $default = $this->getJson($url.'?order=id&hosts_mode=summary')->assertOk();
            $this->assertSame([$fullOrders[1]['hosts'][0]], array_column($default->json('list'), null, 'id')[1]['hosts']);
            $this->assertLessThan(strlen($full->getContent()) / 6, strlen($default->getContent()));
            $this->assertSame($full->json('count'), $summary->json('count'));
            $this->assertSame($full->json('price_total'), $summary->json('price_total'));
        }
    }

    public function test_previews_and_page_results_deduplicate_upgrade_hosts_and_match_supplier_scope(): void
    {
        foreach ([
            [self::ORDERS, self::ORDER_HOSTS, '', [5, 3, 2, 1]],
            [self::SUPPLIER_ORDERS, self::SUPPLIER_ORDER_HOSTS, '&zjmf_api_id=1', [5, 1]],
            [self::SUPPLIER_ORDERS, self::SUPPLIER_ORDER_HOSTS, '&zjmf_api_id=3', [2]],
        ] as [$listing, $detail, $scope, $ids]) {
            $orders = $this->getJson($listing.'?id=2&hosts_mode=summary&hosts_preview_limit=2'.$scope)->assertOk()
                ->assertJsonPath('list.0.hosts_count', count($ids))->json('list.0');
            $this->assertSame(array_slice($ids, 0, 2), array_column($orders['hosts'], 'hostid'));
            $this->assertSame(count($ids) > 2, $orders['hosts_has_more']);
            $details = $this->getJson($detail.'?id=2&limit=1'.$scope)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.count', count($ids))->assertJsonPath('data.page', 1)->assertJsonPath('data.limit', 1)
                ->assertJsonPath('data.list.0.invoice_type', 'upgrade')->json('data.list.0');
            $expected = $orders['hosts'][0];
            if ($ids[0] === 5) {
                $expected['cancel_list'] = ['type' => '到期时停用', 'reason' => 'latest valid cancellation'];
            }
            $this->assertSame($expected, $details);
            $this->getJson($detail.'?id=2&limit=1&page=2'.$scope)->assertOk()
                ->assertJsonPath('data.count', count($ids))->assertJsonPath('data.page', 2)
                ->assertJsonPath('data.list.0.hostid', $ids[1] ?? null);
        }
        $this->getJson(self::SUPPLIER_ORDER_HOSTS.'?id=2&zjmf_api_id=2')->assertOk()->assertJsonPath('status', 404);
        $this->getJson(self::SUPPLIER_ORDER_HOSTS.'?id=6')->assertOk()->assertJsonPath('status', 404);
        $this->getJson(self::ORDER_HOSTS.'?id=not-an-order')->assertOk()->assertJsonPath('status', 406);
    }

    public function test_special_billings_and_empty_orders_keep_their_display_rows(): void
    {
        foreach ([[self::ORDERS, self::ORDER_HOSTS], [self::SUPPLIER_ORDERS, self::SUPPLIER_ORDER_HOSTS]] as [$listing, $detail]) {
            foreach ([3 => ['流量包', '$7.25'], 4 => ['重装次数', '$12.25']] as $id => [$name, $amount]) {
                $legacy = ['hostid' => 0, 'name' => $name, 'firstpaymentamount' => $amount, 'billingcycle' => ' -'];
                $this->getJson($listing.'?id='.$id)->assertOk()->assertJsonPath('list.0.hosts.0', $legacy);
                $summary = $this->getJson($listing.'?hosts_mode=summary&id='.$id)->assertOk()
                    ->assertJsonPath('list.0.hosts_count', 1)->assertJsonPath('list.0.hosts_has_more', false)->json('list.0.hosts.0');
                $this->assertSame($legacy, array_intersect_key($summary, $legacy));
                $this->assertSame('', $summary['domain']);
                $this->getJson($detail.'?id='.$id)->assertOk()->assertJsonPath('data.list.0', $summary)->assertJsonPath('data.count', 1);
                $this->getJson($detail.'?id='.$id.'&page=2')->assertOk()->assertJsonPath('data.count', 1)->assertJsonCount(0, 'data.list');
            }
        }
        $this->getJson(self::ORDERS.'?id=7&hosts_mode=summary')->assertOk()->assertJsonPath('list.0.hosts_count', 0)
            ->assertJsonPath('list.0.hosts_has_more', false)->assertJsonCount(0, 'list.0.hosts');
        $this->getJson(self::ORDER_HOSTS.'?id=7')->assertOk()->assertJsonPath('data.count', 0)->assertJsonCount(0, 'data.list');
    }

    public function test_admin_session_role_grants_and_sales_scope_are_checked_separately(): void
    {
        session()->forget('ADMIN_ID');
        foreach ([self::ORDER_HOSTS, self::SUPPLIER_ORDER_HOSTS] as $index => $endpoint) {
            $rule = $index === 0 ? AdminOrderHostAccess::ORDER_RULE : AdminOrderHostAccess::SUPPLIER_ORDER_RULE;
            $this->getJson($endpoint.'?id=1&admin_id=1')->assertOk()->assertJsonPath('status', 405);
            $this->withSession(['ADMIN_ID' => 9])->getJson($endpoint.'?id=1')->assertOk()->assertJsonPath('status', 401);
            DB::table('auth_access')->insert(['role_id' => 3, 'rule_id' => DB::table('auth_rule')->where('name', $rule)->value('id')]);
            $this->getJson($endpoint.'?id=1')->assertOk()->assertJsonPath('status', 200);
            $this->getJson($endpoint.'?id=5&uid=1')->assertOk()->assertJsonPath('status', 404)->assertJsonMissingPath('data.list');
            DB::table('role')->where('id', 3)->update(['status' => 0]);
            Route::getRoutes()->match(Request::create($endpoint))->flushController();
            $this->getJson($endpoint.'?id=1')->assertOk()->assertJsonPath('status', 401);
            DB::table('role')->where('id', 3)->update(['status' => 1]);
            session()->forget('ADMIN_ID');
        }
    }

    public function test_permission_migration_adds_hidden_children_and_is_repeatable(): void
    {
        $migration = $this->migration();
        $migration->up();
        $rules = DB::table('auth_rule')->whereIn('name', [AdminOrderHostAccess::ORDER_RULE, AdminOrderHostAccess::SUPPLIER_ORDER_RULE])
            ->orderBy('id')->get();
        $this->assertSame([15, 2127], $rules->pluck('pid')->all());
        $this->assertSame([0, 0], $rules->pluck('is_display')->all());
        DB::table('auth_access')->insert(['role_id' => 3, 'rule_id' => $rules[0]->id]);
        $migration->down();
        $migration->down();
        $this->assertSame(3, DB::table('auth_rule')->count());
        $this->assertSame(0, DB::table('auth_access')->count());
        DB::table('auth_rule')->where('id', 2127)->delete();
        $migration->up();
        $this->assertDatabaseMissing('auth_rule', ['name' => AdminOrderHostAccess::SUPPLIER_ORDER_RULE]);
        DB::table('auth_rule')->insert(['id' => 2127, 'url' => '/supplier-order-list', 'is_display' => 1]);
        $migration->up();
        $this->assertSame(5, DB::table('auth_rule')->count());
    }

    public function test_sales_summary_and_details_exclude_hosts_transferred_out_of_scope(): void
    {
        DB::table('host')->whereIn('id', [1, 5])->update(['uid' => 2]);
        DB::table('auth_access')->insert(DB::table('auth_rule')
            ->whereIn('name', [AdminOrderHostAccess::ORDER_RULE, AdminOrderHostAccess::SUPPLIER_ORDER_RULE])
            ->pluck('id')->map(static fn ($id) => ['role_id' => 3, 'rule_id' => $id])->all());

        $this->withSession(['ADMIN_ID' => 9]);
        foreach ([
            [self::ORDERS, self::ORDER_HOSTS, [5, 3, 2, 1], [3, 2]],
            [self::SUPPLIER_ORDERS, self::SUPPLIER_ORDER_HOSTS, [5, 2, 1], [2]],
        ] as [$listing, $detail, $historicalIds, $visibleIds]) {
            // The fixture grants detail access explicitly. Open the legacy list using role 1
            // while keeping the same sales identity and customer scope.
            DB::table('role_user')->where('user_id', 9)->update(['role_id' => 1]);

            $full = $this->getJson($listing.'?id=2')->assertOk()->assertJsonPath('status', 200);
            $summary = $this->getJson($listing.'?id=2&hosts_mode=summary&hosts_preview_limit=1')->assertOk()
                ->assertJsonPath('list.0.hosts_count', count($visibleIds))
                ->assertJsonPath('list.0.hosts_has_more', count($visibleIds) > 1);
            $this->assertSame($historicalIds, array_column($full->json('list.0.hosts'), 'hostid'));
            $this->assertSame([$visibleIds[0]], array_column($summary->json('list.0.hosts'), 'hostid'));

            DB::table('role_user')->where('user_id', 9)->update(['role_id' => 3]);
            $details = $this->getJson($detail.'?id=2')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.count', count($visibleIds));
            $this->assertSame($visibleIds, array_column($details->json('data.list'), 'hostid'));
            $this->assertSame($summary->json('list.0.hosts.0'), $details->json('data.list.0'));
        }

    }

    public function test_sales_with_no_customers_cannot_open_order_hosts(): void
    {
        DB::table('clients')->where('sale_id', 9)->update(['sale_id' => 10]);
        DB::table('auth_access')->insert([
            'role_id' => 3,
            'rule_id' => DB::table('auth_rule')->where('name', AdminOrderHostAccess::ORDER_RULE)->value('id'),
        ]);

        $this->withSession(['ADMIN_ID' => 9])->getJson(self::ORDER_HOSTS.'?id=2')
            ->assertOk()->assertJsonPath('status', 404);
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require database_path('migrations/2026_12_02_000003_add_admin_order_host_permissions.php');
    }
}
