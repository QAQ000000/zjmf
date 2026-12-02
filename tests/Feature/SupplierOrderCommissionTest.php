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
                uid INTEGER DEFAULT 1, initiative_renew INTEGER DEFAULT 0, domain TEXT DEFAULT '', dedicatedip TEXT DEFAULT '',
                assignedips TEXT DEFAULT '', nextduedate INTEGER DEFAULT 0, amount NUMERIC DEFAULT 100, upstream_cost TEXT DEFAULT '');
            CREATE TABLE cancel_requests (relid INTEGER);
            CREATE TABLE products (id INTEGER, name TEXT, zjmf_api_id INTEGER, upper_reaches_id INTEGER);
            CREATE TABLE clients (id INTEGER, sale_id INTEGER, currency INTEGER, username TEXT, companyname TEXT, notes TEXT);
            CREATE TABLE currencies (id INTEGER, prefix TEXT, suffix TEXT);
            CREATE TABLE user (id INTEGER, user_nickname TEXT, user_status INTEGER);
            CREATE TABLE invoices (id INTEGER, status TEXT, type TEXT, use_credit_limit INTEGER, uid INTEGER DEFAULT 1, paid_time INTEGER DEFAULT 0,
                subtotal NUMERIC DEFAULT 100, credit NUMERIC DEFAULT 0, delete_time INTEGER DEFAULT 0, payment TEXT DEFAULT '');
            CREATE TABLE zjmf_finance_api (id INTEGER, is_resource INTEGER);
            CREATE TABLE sale_products (pid INTEGER, gid INTEGER);
            CREATE TABLE sales_product_groups (id INTEGER, bates NUMERIC, renew_bates NUMERIC,
                upgrade_bates NUMERIC, is_renew INTEGER, updategrade INTEGER);
            CREATE TABLE upgrades (id INTEGER, relid INTEGER, order_id INTEGER);
            CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, rel_id INTEGER, type TEXT, amount NUMERIC);
            CREATE TABLE renew_cycle (id INTEGER PRIMARY KEY, relid INTEGER, new_cycle TEXT, delete_time INTEGER);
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
            INSERT INTO invoice_items (invoice_id, rel_id, type, amount) VALUES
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
            $this->assertSame($row['id'] === 1 ? '$28.50' : '$35.00', $row['sum']);
        }
        $this->assertSame([2, 1], array_column($data['list'], 'id'));

        $aggregates = array_filter(array_column($queries, 'query'), static fn (string $sql): bool =>
            str_contains($sql, 'invoice_items') && str_contains($sql, 'SUM('));
        $this->assertCount(2, $aggregates);
        foreach ($aggregates as $query) {
            $this->assertStringContainsStringIgnoringCase('group by', $query);
        }
        $refunds = array_filter(array_column($queries, 'query'), static fn (string $sql): bool =>
            str_contains($sql, 'SUM(amount_out)') && str_contains($sql, 'accounts'));
        $this->assertCount(1, $refunds);
        $this->assertStringContainsStringIgnoringCase('group by', reset($refunds));
    }

    public function test_a_large_supplier_order_keeps_the_same_query_budget_and_filters_ineligible_hosts(): void
    {
        $commissions = self::ORDER_URL.'_commission';
        $filter = ['id' => 1, 'zjmf_api_id' => 1];
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->postJson($commissions, $filter)->assertOk()->assertJsonPath('list.0.sum', '$28.50');
            $smallQueryCount = count($this->commissionQueries());

            foreach (array_chunk(range(100, 356), 100) as $ids) {
                DB::table('host')->insert(array_map(static fn (int $id) => [
                    'id' => $id, 'orderid' => 1, 'productid' => 1,
                ], $ids));
                DB::table('invoice_items')->insert(array_map(static fn (int $id) => [
                    'invoice_id' => 10, 'rel_id' => $id, 'type' => 'host', 'amount' => '1.25',
                ], $ids));
            }
            DB::table('invoice_items')->insert([
                ['invoice_id' => 10, 'rel_id' => 100, 'type' => 'renew', 'amount' => 499],
                ['invoice_id' => 10, 'rel_id' => 5, 'type' => 'host', 'amount' => 499],
                ['invoice_id' => 10, 'rel_id' => 6, 'type' => 'host', 'amount' => 499],
                ['invoice_id' => 11, 'rel_id' => 100, 'type' => 'host', 'amount' => 499],
            ]);
            DB::flushQueryLog();
            $this->postJson($commissions, $filter)->assertOk()
                ->assertJsonPath('price', '200.25')->assertJsonPath('totalprice', '200.25')
                ->assertJsonPath('list.0.sum2', '$51.13')->assertJsonPath('list.0.sum1', '$25.56')
                ->assertJsonPath('list.0.sum', '$76.69')->assertJsonPath('list.0.flag', true);
            $this->assertSame($smallQueryCount, count($this->commissionQueries()));
            $this->assertSame(3, $smallQueryCount);
        } finally {
            DB::disableQueryLog();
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

    public function test_supplier_commission_preserves_paid_credit_limit_and_unpaid_invoice_flags(): void
    {
        DB::table('invoices')->where('id', 10)->update(['status' => 'Unpaid']);
        DB::table('invoices')->where('id', 20)->update(['use_credit_limit' => 1]);
        $this->postJson(self::ORDER_URL.'_commission', ['zjmf_api_id' => 1])->assertOk()
            ->assertJsonPath('list.0.invoice_id', 20)->assertJsonPath('list.0.flag', true)
            ->assertJsonPath('list.0.sum', '$35.00')->assertJsonPath('list.1.flag', false)
            ->assertJsonPath('list.1.sum', '$0.00')->assertJsonMissingPath('list.1.sum1')
            ->assertJsonMissingPath('list.1.sum2');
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

    public function test_upgrade_only_supplier_orders_are_counted_once_and_share_the_commission_page(): void
    {
        DB::unprepared(<<<'SQL'
            INSERT INTO orders (id, uid, invoiceid, amount, delete_time, create_time, ordernum, status, payment)
                VALUES (6, 1, 60, 100, 0, 6, 'upgrade', 'Active', ''), (7, 1, 70, 42, 0, 7, 'resource upgrade', 'Active', '');
            INSERT INTO invoices (id, status, type, use_credit_limit) VALUES (60, 'Paid', 'upgrade', 0), (70, 'Paid', 'upgrade', 0);
            INSERT INTO upgrades VALUES (61, 1, 6), (62, 2, 6), (71, 6, 7);
            INSERT INTO invoice_items (invoice_id, rel_id, type, amount) VALUES (60, 61, 'upgrade', 60), (60, 62, 'upgrade', 40);
            SQL);

        $filters = ['zjmf_api_id' => 1, 'limit' => 2, 'order' => 'id', 'sort' => 'desc'];
        $first = $this->getJson(self::ORDER_URL.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('count', 3)->assertJsonPath('price_total', 400.25)
            ->assertJsonPath('price_total_page', '200.00');
        $this->assertSame([6, 2], array_column($first->json('list'), 'id'));
        $this->assertSame([2, 1], array_column($first->json('list.0.hosts'), 'hostid'));

        $commission = $this->postJson(self::ORDER_URL.'_commission', $filters)->assertOk()
            ->assertJsonPath('totalprice', '400.25')->assertJsonPath('price', '200.00')
            ->assertJsonPath('list.0.sum', '$25.00');
        $this->assertSame([6, 2], array_column($commission->json('list'), 'id'));

        $secondPage = $filters + ['page' => 2];
        $this->getJson(self::ORDER_URL.'?'.http_build_query($secondPage))->assertOk()
            ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 1);
        $this->postJson(self::ORDER_URL.'_commission', $secondPage)->assertOk()
            ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 1);
    }

    public function test_refund_selects_the_rate_of_each_current_host_and_combines_decimal_commissions(): void
    {
        DB::unprepared(<<<'SQL'
            INSERT INTO orders (id, uid, invoiceid, amount, delete_time, create_time, ordernum, status, payment)
                VALUES (6, 1, 60, 85.75, 0, 6, 'mixed refund', 'Active', '');
            INSERT INTO invoices (id, status, type, use_credit_limit) VALUES (60, 'Paid', 'upgrade', 0);
            INSERT INTO products VALUES (5, 'Without commission', 1, 0);
            INSERT INTO sale_products VALUES (5, 2);
            INSERT INTO sales_product_groups VALUES (2, 0, 0, 0, 1, 1);
            UPDATE host SET orderid = 6, productid = 5 WHERE id = 1;
            INSERT INTO upgrades VALUES (61, 2, 6);
            INSERT INTO invoice_items (invoice_id, rel_id, type, amount) VALUES (60, 61, 'upgrade', 75.75), (60, 1, 'host', 10);
            INSERT INTO accounts VALUES (4, 60, 1, 10);
            SQL);

        $this->postJson(self::ORDER_URL.'_commission', ['id' => 6])->assertOk()
            ->assertJsonPath('list.0.sum2', '$13.15')
            ->assertJsonPath('list.0.sum1', '$3.79')
            ->assertJsonPath('list.0.sum', '$16.94');
    }

    public function test_renewals_page_by_line_with_one_qualifying_supplier_and_include_navigation_ids(): void
    {
        DB::unprepared(<<<'SQL'
            UPDATE products SET upper_reaches_id = 3 WHERE id = 1;
            UPDATE products SET zjmf_api_id = 2 WHERE id = 4;
            UPDATE invoices SET uid = 2, paid_time = 10 WHERE id = 10;
            DELETE FROM invoice_items;
            INSERT INTO invoice_items (id, invoice_id, rel_id, type, amount) VALUES
                (1, 10, 1, 'renew', 100), (2, 10, 1, 'renew', 100), (3, 10, 5, 'renew', 100),
                (4, 10, 6, 'renew', 100), (5, 10, 7, 'renew', 100), (6, 10, 2, 'host', 100);
            SQL);

        $url = '/admin/zjmf_finance_api/renew';
        $response = $this->getJson($url)->assertOk()->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.lists.0.id', 10)->assertJsonPath('data.lists.0.uid', 2);
        $this->assertSame([5, 1, 1], array_column($response->json('data.lists'), 'hostid'));

        $first = $this->getJson($url.'?limit=2&order=id&sort=asc')->assertOk()->assertJsonPath('data.count', 3);
        $this->assertSame([1, 1], array_column($first->json('data.lists'), 'hostid'));
        $this->getJson($url.'?page=2&limit=2&order=id&sort=asc')->assertOk()
            ->assertJsonPath('data.count', 3)->assertJsonCount(1, 'data.lists')->assertJsonPath('data.lists.0.hostid', 5);
        $this->getJson($url.'?zjmf_api_id=1')->assertOk()->assertJsonPath('data.count', 2);
        $this->getJson($url.'?zjmf_api_id=3&status=Paid&start_time=10&end_time=10')->assertOk()->assertJsonPath('data.count', 3);
        $this->getJson($url.'?zjmf_api_id=2')->assertOk()->assertJsonPath('data.count', 0)->assertJsonPath('data.lists', []);
        $this->getJson($url.'?status=Unpaid')->assertOk()->assertJsonPath('data.count', 0);
    }

    public function test_renewal_rows_project_historical_amount_cycle_and_recorded_cost(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE paid_upstream_renewals (invoice_item_id INTEGER PRIMARY KEY, cost TEXT NOT NULL DEFAULT '');
            ALTER TABLE invoices ADD COLUMN cost NUMERIC DEFAULT 0;
            ALTER TABLE invoices ADD COLUMN supplier_invoiceid INTEGER DEFAULT 0;
            UPDATE host SET amount = 999.99, billingcycle = 'annually', upstream_cost = '989.99' WHERE id = 1;
            UPDATE invoices SET type = 'renew', cost = 20.25, supplier_invoiceid = 75, paid_time = 10;
            DELETE FROM invoice_items;
            INSERT INTO invoice_items (id, invoice_id, rel_id, type, amount) VALUES
                (1, 10, 1, 'renew', 14.37), (2, 10, 1, 'renew', 16.42), (3, 20, 1, 'renew', 22.87);
            INSERT INTO renew_cycle VALUES (1, 1, 'monthly', 0), (2, 1, 'quarterly', 0), (3, 1, 'semiannually', 20);
            INSERT INTO paid_upstream_renewals (invoice_item_id, cost) VALUES (1, '0.00');
            SQL);

        $this->getJson('/admin/zjmf_finance_api/renew?order=amount&sort=asc')->assertOk()
            ->assertJsonPath('data.count', 3)
            ->assertJsonPath('data.lists.0.id', 10)->assertJsonPath('data.lists.0.uid', 1)
            ->assertJsonPath('data.lists.0.hostid', 1)->assertJsonPath('data.lists.0.amount', 14.37)
            ->assertJsonPath('data.lists.0.cycle', config('billing_cycle.quarterly'))
            ->assertJsonPath('data.lists.0.cost', '0.00')
            ->assertJsonPath('data.lists.1.amount', 16.42)
            ->assertJsonPath('data.lists.1.cycle', config('billing_cycle.annually'))
            ->assertJsonPath('data.lists.1.cost', '-')
            ->assertJsonPath('data.lists.2.amount', 22.87)->assertJsonPath('data.lists.2.cost', 20.25)
            ->assertJsonMissingPath('data.lists.0.invoice_item_id')
            ->assertDontSee('989.99')->assertDontSee('999.99');
    }

    private function commissionQueries(): array
    {
        return array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool =>
            preg_match('/["`](?:invoice_items|sale_products|accounts)["`]/', $query) === 1);
    }
}
