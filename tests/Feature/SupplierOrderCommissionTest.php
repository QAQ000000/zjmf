<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SupplierOrderCommissionTest extends TestCase
{
    public function test_commission_batches_invoice_amounts_and_preserves_rates_and_refunds(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::unprepared(<<<'SQL'
            CREATE TABLE orders (id INTEGER, uid INTEGER, invoiceid INTEGER, amount NUMERIC, delete_time INTEGER,
                create_time INTEGER, ordernum TEXT, status TEXT, payment TEXT);
            CREATE TABLE host (id INTEGER, orderid INTEGER, productid INTEGER, billingcycle TEXT, firstpaymentamount NUMERIC);
            CREATE TABLE products (id INTEGER, name TEXT, zjmf_api_id INTEGER, upper_reaches_id INTEGER);
            CREATE TABLE clients (id INTEGER, sale_id INTEGER, currency INTEGER, username TEXT);
            CREATE TABLE currencies (id INTEGER, prefix TEXT, suffix TEXT);
            CREATE TABLE user (id INTEGER);
            CREATE TABLE invoices (id INTEGER, status TEXT, type TEXT, use_credit_limit INTEGER);
            CREATE TABLE zjmf_finance_api (id INTEGER, is_resource INTEGER);
            CREATE TABLE sale_products (pid INTEGER, gid INTEGER);
            CREATE TABLE sales_product_groups (id INTEGER, bates NUMERIC, renew_bates NUMERIC,
                upgrade_bates NUMERIC, is_renew INTEGER, updategrade INTEGER);
            CREATE TABLE upgrades (id INTEGER, relid INTEGER, order_id INTEGER);
            CREATE TABLE invoice_items (invoice_id INTEGER, rel_id INTEGER, type TEXT, amount NUMERIC);
            CREATE TABLE accounts (id INTEGER, invoice_id INTEGER, refund INTEGER, amount_out NUMERIC);
            CREATE TABLE plugin (id INTEGER, name TEXT, title TEXT, status INTEGER, module TEXT, "order" INTEGER);
            CREATE TABLE configuration (setting TEXT, value TEXT);

            INSERT INTO clients VALUES (1, 9, 1, 'Customer');
            INSERT INTO user VALUES (9);
            INSERT INTO currencies VALUES (1, '$', '');
            INSERT INTO zjmf_finance_api VALUES (1, 0);
            INSERT INTO products VALUES (1, 'Product', 1, 0);
            INSERT INTO sale_products VALUES (1, 1);
            INSERT INTO sales_product_groups VALUES (1, 10, 99, 20, 1, 1);
            INSERT INTO orders VALUES (1, 1, 10, 200, 0, 1, 'one', 'Active', ''),
                (2, 1, 20, 100, 0, 2, 'two', 'Active', '');
            INSERT INTO invoices VALUES (10, 'Paid', 'product', 0), (20, 'Paid', 'upgrade', 0);
            INSERT INTO host VALUES (1, 1, 1, 'monthly', 100), (2, 1, 1, 'monthly', 100),
                (3, 2, 1, 'monthly', 100), (4, 1, 1, 'monthly', 100);
            INSERT INTO upgrades VALUES (30, 3, 2), (40, 4, 2);
            INSERT INTO invoice_items VALUES
                (10, 1, 'host', 40), (10, 1, 'addon', 60), (10, 2, 'host', 100), (10, 2, 'renew', 999),
                (20, 1, 'host', 999), (20, 30, 'upgrade', 75), (21, 30, 'upgrade', 25),
                (20, 40, 'upgrade', 50), (20, 40, 'renew', 999);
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

        DB::enableQueryLog();
        try {
            $data = $controller->apiOrderCom()->getData(true);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame(200, $data['status']);
        $this->assertSame([9], $controller->ladderCalls);
        foreach ($data['list'] as $row) {
            $this->assertTrue($row['flag']);
            $this->assertSame($row['id'] === 1 ? '$19.00' : '$28.00', $row['sum2']);
            $this->assertSame($row['id'] === 1 ? '$9.50' : '$7.00', $row['sum1']);
        }
        $this->assertEqualsCanonicalizing([1, 2], array_values(array_unique(array_column($data['list'], 'id'))));

        $aggregates = array_filter(array_column($queries, 'query'), static fn (string $sql): bool =>
            str_contains($sql, 'SUM(amount) AS total'));
        // Duplicate list rows share their order’s grouped commission query.
        $this->assertCount(2, $aggregates);
        foreach ($aggregates as $query) {
            $this->assertStringContainsStringIgnoringCase('group by', $query);
        }
    }
}
