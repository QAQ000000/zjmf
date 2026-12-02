<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupplierOrderCommissionTest extends TestCase
{
    private const ORDER_URL = '/admin/zjmf_finance_api/order';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::unprepared(<<<'SQL'
            CREATE TABLE orders (id INTEGER, uid INTEGER, invoiceid INTEGER, amount NUMERIC, delete_time INTEGER,
                create_time INTEGER, ordernum TEXT, status TEXT, payment TEXT, notes TEXT DEFAULT NULL);
            CREATE TABLE host (id INTEGER, orderid INTEGER, productid INTEGER, billingcycle TEXT, firstpaymentamount NUMERIC,
                uid INTEGER DEFAULT 1, initiative_renew INTEGER DEFAULT 0, domain TEXT DEFAULT '', dedicatedip TEXT DEFAULT '');
            CREATE TABLE cancel_requests (relid INTEGER);
            CREATE TABLE products (id INTEGER, name TEXT, zjmf_api_id INTEGER, upper_reaches_id INTEGER);
            CREATE TABLE clients (id INTEGER, sale_id INTEGER, currency INTEGER, username TEXT, companyname TEXT, notes TEXT);
            CREATE TABLE currencies (id INTEGER, prefix TEXT, suffix TEXT);
            CREATE TABLE user (id INTEGER, user_nickname TEXT, user_status INTEGER);
            CREATE TABLE invoices (id INTEGER, status TEXT, type TEXT, use_credit_limit INTEGER,
                subtotal NUMERIC DEFAULT 100, credit NUMERIC DEFAULT 0, delete_time INTEGER DEFAULT 0, payment TEXT DEFAULT '');
            CREATE TABLE zjmf_finance_api (id INTEGER, is_resource INTEGER);
            CREATE TABLE sale_products (pid INTEGER, gid INTEGER);
            CREATE TABLE sales_product_groups (id INTEGER, bates NUMERIC, renew_bates NUMERIC,
                upgrade_bates NUMERIC, is_renew INTEGER, updategrade INTEGER);
            CREATE TABLE upgrades (id INTEGER, relid INTEGER, order_id INTEGER);
            CREATE TABLE invoice_items (invoice_id INTEGER, rel_id INTEGER, type TEXT, amount NUMERIC);
            CREATE TABLE accounts (id INTEGER, invoice_id INTEGER, refund INTEGER, amount_out NUMERIC);
            CREATE TABLE plugin (id INTEGER, name TEXT, title TEXT, status INTEGER, module TEXT, "order" INTEGER);
            CREATE TABLE configuration (setting TEXT, value TEXT);

            INSERT INTO clients VALUES (1, 9, 1, 'Customer', '', ''), (2, 8, 1, 'Second', '', '');
            INSERT INTO user VALUES (1, 'Admin', 1), (9, 'Sales', 1);
            INSERT INTO currencies VALUES (1, '$', '');
            INSERT INTO zjmf_finance_api VALUES (1, 0), (2, 1), (3, 0);
            INSERT INTO products VALUES (1, 'Product', 1, 0), (2, 'Resource', 2, 0),
                (3, 'Local', 0, 0), (4, 'Other supplier', 0, 3);
            INSERT INTO sale_products VALUES (1, 1), (2, 1), (3, 1), (4, 1);
            INSERT INTO sales_product_groups VALUES (1, 10, 99, 20, 1, 1);
            INSERT INTO orders (id, uid, invoiceid, amount, delete_time, create_time, ordernum, status, payment)
                VALUES (1, 1, 10, 200.25, 0, 1, 'one', 'Active', ''),
                (2, 1, 20, 100, 0, 2, 'two', 'Active', ''),
                (3, 2, 0, 100, 0, 3, 'three', 'Active', ''),
                (4, 1, 0, 900, 0, 4, 'pool', 'Active', ''),
                (5, 1, 0, 1000, 0, 5, 'local', 'Active', '');
            INSERT INTO invoices (id, status, type, use_credit_limit)
                VALUES (10, 'Paid', 'product', 0), (20, 'Paid', 'upgrade', 0);
            INSERT INTO host (id, orderid, productid, billingcycle, firstpaymentamount)
                VALUES (1, 1, 1, 'monthly', 100), (2, 1, 1, 'monthly', 100),
                (3, 2, 1, 'monthly', 100), (4, 1, 1, 'monthly', 100),
                (5, 3, 4, 'monthly', 100), (6, 4, 2, 'monthly', 100), (7, 5, 3, 'monthly', 100),
                (8, 2, 3, 'monthly', 100), (9, 2, 2, 'monthly', 100),
                (10, 1, 1, 'monthly', 100), (11, 1, 1, 'monthly', 100);
            INSERT INTO upgrades VALUES (30, 3, 2), (40, 4, 2), (80, 8, 2), (90, 9, 2);
            INSERT INTO invoice_items VALUES
                (10, 1, 'host', 40), (10, 1, 'addon', 60), (10, 2, 'host', 100), (10, 2, 'renew', 999),
                (20, 1, 'host', 999), (20, 30, 'upgrade', 75), (21, 30, 'upgrade', 25),
                (20, 40, 'upgrade', 50), (20, 40, 'renew', 999), (20, 80, 'upgrade', 999), (20, 90, 'upgrade', 999);
            INSERT INTO accounts VALUES (1, 10, 1, 10), (2, 20, 1, 10), (3, 20, 0, 999);
            SQL);

        $controller = new class extends ZjmfFinanceApiController {
            public array $ladderCalls = [];

            public function initialize()
            {
                $this->user = ['id' => 1, 'is_sale' => 0];
            }

            public function getLadder($uid)
            {
                $this->ladderCalls[] = $uid;

                return ['turnover' => ['turnover' => 1, 'bates' => 5]];
            }
        };

        $this->app->instance(ZjmfFinanceApiController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
    }

    public function test_commission_batches_invoice_amounts_and_preserves_rates_and_refunds(): void
    {
        DB::enableQueryLog();
        try {
            $data = $this->postJson(self::ORDER_URL.'_commission', ['zjmf_api_id' => 1])->assertOk()->json();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame(200, $data['status']);
        $this->assertSame([9], $this->app->make(ZjmfFinanceApiController::class)->ladderCalls);
        foreach ($data['list'] as $row) {
            $this->assertTrue($row['flag']);
            $this->assertSame($row['id'] === 1 ? '$19.00' : '$28.00', $row['sum2']);
            $this->assertSame($row['id'] === 1 ? '$9.50' : '$7.00', $row['sum1']);
        }
        $this->assertSame([2, 1], array_column($data['list'], 'id'));

        $aggregates = array_filter(array_column($queries, 'query'), static fn (string $sql): bool =>
            str_contains($sql, 'SUM(amount) AS total'));
        $this->assertCount(2, $aggregates);
        foreach ($aggregates as $query) {
            $this->assertStringContainsStringIgnoringCase('group by', $query);
        }
    }

    public function test_order_list_and_commission_share_unique_pages_and_totals(): void
    {
        foreach ([
            [1, 2, [3, 2], '200.00'],
            [2, 2, [1], '200.25'],
            [3, 2, [], 0],
            [2, 1, [2], '100.00'],
        ] as [$page, $limit, $ids, $pageTotal]) {
            $filters = ['page' => $page, 'limit' => $limit, 'order' => 'id', 'sort' => 'desc'];
            $orders = $this->getJson(self::ORDER_URL.'?'.http_build_query($filters))->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('count', 3)
                ->assertJsonPath('price_total', 400.25)->assertJsonPath('price_total_page', $pageTotal);
            $commission = $this->postJson(self::ORDER_URL.'_commission', $filters)->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('totalprice', '400.25')
                ->assertJsonPath('price', $pageTotal);

            $this->assertSame($ids, array_column($orders->json('list'), 'id'));
            $this->assertSame($ids, array_column($commission->json('list'), 'id'));
        }
    }

    public function test_supplier_filters_apply_to_both_order_and_upgrade_host_relations(): void
    {
        $filters = ['zjmf_api_id' => 1, 'sale_id' => 9, 'pay_status' => 'Paid', 'username' => 'Customer'];
        $orders = $this->getJson(self::ORDER_URL.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('count', 2)->assertJsonPath('price_total', 300.25);
        $this->assertSame([4, 3], array_column($orders->json('list.0.hosts'), 'hostid'));
        $this->assertSame([11, 10, 4, 2, 1], array_column($orders->json('list.1.hosts'), 'hostid'));
        $this->assertSame(30, $orders->json('list.0.upid'));

        $this->postJson(self::ORDER_URL.'_commission', $filters)->assertOk()
            ->assertJsonPath('totalprice', '300.25')->assertJsonPath('list.0.sum2', '$28.00');
        $this->getJson(self::ORDER_URL.'?zjmf_api_id=2')->assertOk()->assertJsonPath('count', 0);
        $this->getJson(self::ORDER_URL.'?pay_status=0')->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('list.0.id', 3);
        $this->postJson(self::ORDER_URL.'_commission', ['pay_status' => 0])->assertOk()
            ->assertJsonPath('totalprice', '100.00')->assertJsonPath('list.0.id', 3);
    }
}
