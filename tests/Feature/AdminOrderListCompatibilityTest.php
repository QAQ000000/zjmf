<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminOrderListCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private const ORDERS = '/admin/order/search';
    private const COMMISSION = '/admin/order/order_commission';

    private OrderController $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->createProductEditTables([
            'accounts', 'clients', 'configuration', 'currencies', 'host',
            'invoice_items', 'invoices', 'orders', 'plugin', 'products',
            'sale_products', 'sales_product_groups', 'upgrades', 'user',
        ]);

        DB::unprepared(<<<'SQL'
            INSERT INTO user (id, user_nickname, user_status) VALUES
                (1, 'Admin', 1), (9, 'Sales One', 1), (10, 'Sales Two', 1);
            INSERT INTO currencies (id, prefix) VALUES (1, '$');
            INSERT INTO clients (id, username, currency, sale_id) VALUES
                (1, 'Customer One', 1, 9), (2, 'Customer Two', 1, 10);
            INSERT INTO products (id, name) VALUES (1, 'Exact Product'), (2, 'Exact Product Plus');
            INSERT INTO orders (id, uid, invoiceid, ordernum, amount, status, create_time, delete_time) VALUES
                (1, 1, 1, 'first', 10.25, 'Active', 10, 0),
                (2, 1, 2, 'similar-name', 20.75, 'Active', 10, 0),
                (3, 2, 3, 'other-customer', 10.25, 'Active', 10, 0),
                (4, 1, 0, 'no-invoice', 2.15, 'Active', 10, 0),
                (5, 1, 5, 'same-price', 10.25, 'Active', 10, 0),
                (6, 1, 6, 'deleted', 600, 'Active', 10, 1);
            INSERT INTO invoices (id, uid, status, type, credit) VALUES
                (1, 1, 'Paid', 'product', 1),
                (2, 1, 'Unpaid', 'product', 0),
                (3, 2, 'Unpaid', 'product', 0),
                (5, 1, 'Unpaid', 'upgrade', 0);
            INSERT INTO host (id, uid, orderid, productid, billingcycle) VALUES
                (1, 1, 1, 1, 'monthly'), (10, 1, 1, 1, 'monthly'),
                (2, 1, 2, 2, 'monthly'), (3, 2, 3, 1, 'monthly'),
                (4, 1, 4, 1, 'monthly'), (5, 1, 5, 1, 'monthly'),
                (6, 1, 6, 1, 'monthly');
            INSERT INTO upgrades (id, order_id, relid) VALUES (30, 5, 5), (31, 5, 1);
            INSERT INTO sale_products (pid, gid) VALUES (1, 1);
            INSERT INTO sales_product_groups (id, bates, upgrade_bates) VALUES (1, 10, 20);
            INSERT INTO invoice_items (invoice_id, rel_id, type, amount) VALUES
                (1, 1, 'host', 7.25), (1, 10, 'host', 3.05), (1, 1, 'renew', 999);
            INSERT INTO accounts (invoice_id, refund, amount_out) VALUES (1, 1, 0.10);
            SQL);

        $this->orders = new class extends OrderController
        {
            public function initialize()
            {
                $this->user = ['id' => 1, 'is_sale' => 0];
            }

            public function getLadder($uid)
            {
                return ['turnover' => ['turnover' => 1, 'bates' => 5]];
            }
        };
        $this->app->instance(OrderController::class, $this->orders);
        $this->withSession(['ADMIN_ID' => 1]);
    }

    public function test_order_and_commission_apply_the_same_exact_product_and_customer_filters(): void
    {
        foreach ([[1, 5, '10.25'], [2, 4, '2.15'], [3, 1, '10.25'], [4, null, 0]] as [$page, $id, $subtotal]) {
            $filters = [
                'product_name' => 'Exact Product',
                'uid' => 1,
                'order' => 'create_time',
                'sort' => 'desc',
                'limit' => 1,
                'page' => $page,
            ];
            $list = $this->getJson(self::ORDERS.'?'.http_build_query($filters))->assertOk()
                ->assertJsonPath('count', 3)->assertJsonPath('price_total', 22.65)
                ->assertJsonPath('price_total_page', $subtotal);
            $commission = $this->postJson(self::COMMISSION, $filters)->assertOk()
                ->assertJsonPath('totalprice', '22.65')->assertJsonPath('price', $subtotal);
            $expectedIds = $id === null ? [] : [$id];
            $this->assertSame($expectedIds, array_column($list->json('list'), 'id'));
            $this->assertSame($expectedIds, array_column($commission->json('list'), 'id'));
        }
    }

    public function test_absent_or_empty_payment_status_and_zero_have_distinct_behaviors(): void
    {
        $warnings = [];
        $previous = set_error_handler(static function (int $severity, string $message, string $file, int $line) use (&$warnings, &$previous): bool {
            if ($severity === E_WARNING && basename($file) === 'OrderController.php') {
                $warnings[] = $message;
                return true;
            }
            return $previous !== null && $previous($severity, $message, $file, $line);
        });
        try {
            $list = $this->getJson(self::ORDERS)->assertOk()->assertJsonPath('count', 5);
            $all = $this->postJson(self::COMMISSION, [])->assertOk()->assertJsonPath('totalprice', '53.65');
            $this->assertSame([5, 4, 3, 2, 1], array_column($list->json('list'), 'id'));
            $this->assertSame([5, 4, 3, 2, 1], array_column($all->json('list'), 'id'));
        } finally {
            restore_error_handler();
        }
        $this->assertSame([], $warnings);

        $this->getJson(self::ORDERS.'?pay_status=')->assertOk()->assertJsonPath('count', 5);
        $this->postJson(self::COMMISSION, ['pay_status' => ''])->assertOk()->assertJsonCount(5, 'list');
        $this->getJson(self::ORDERS.'?pay_status=0')->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('list.0.id', 4);
        $this->postJson(self::COMMISSION, ['pay_status' => 0])->assertOk()->assertJsonCount(1, 'list')
            ->assertJsonPath('list.0.id', 4)->assertJsonPath('totalprice', '2.15');
    }

    public function test_order_status_sort_credit_filter_and_commission_totals_preserve_cents(): void
    {
        $filters = ['order' => 'status', 'pay_status' => 'Paid', 'payment' => 'creditPay'];
        $this->getJson(self::ORDERS.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('list.0.id', 1);
        $this->postJson(self::COMMISSION, $filters)->assertOk()
            ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 1)
            ->assertJsonPath('price', '10.25')->assertJsonPath('totalprice', '10.25')
            ->assertJsonPath('list.0.sum2', '$1.02')->assertJsonPath('list.0.sum1', '$0.51')
            ->assertJsonPath('list.0.sum', '$1.53');
    }

    public function test_customer_filters_cannot_expand_the_sales_scope(): void
    {
        $this->orders->user = ['id' => 9, 'is_sale' => 1];
        $this->orders->str = [1];

        $this->getJson(self::ORDERS.'?uid=2')->assertOk()->assertJsonPath('count', 0);
        $this->postJson(self::COMMISSION, ['uid' => 2])->assertOk()
            ->assertJsonCount(0, 'list')->assertJsonPath('totalprice', 0);

        $this->orders->str = [];
        $this->getJson(self::ORDERS)->assertOk()->assertJsonPath('count', 0)->assertJsonCount(0, 'list');
        $this->postJson(self::COMMISSION, [])->assertOk()
            ->assertJsonCount(0, 'list')->assertJsonPath('totalprice', 0);
    }

    public function test_commission_batches_a_large_order_and_preserves_credit_and_payment_flags(): void
    {
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->postJson(self::COMMISSION, [])->assertOk()
                ->assertJsonPath('list.4.sum', '$1.53');
            $smallQueryCount = count($this->commissionQueries());

            foreach (array_chunk(range(100, 356), 100) as $ids) {
                DB::table('host')->insert(array_map(static fn (int $id) => [
                    'id' => $id, 'uid' => 1, 'orderid' => 1, 'productid' => 1,
                ], $ids));
                DB::table('invoice_items')->insert(array_map(static fn (int $id) => [
                    'invoice_id' => 1, 'rel_id' => $id, 'type' => 'host', 'amount' => '2.05',
                ], $ids));
            }
            DB::table('invoice_items')->insert([
                ['invoice_id' => 1, 'rel_id' => 100, 'type' => 'renew', 'amount' => 400],
                ['invoice_id' => 2, 'rel_id' => 100, 'type' => 'host', 'amount' => 500],
                ['invoice_id' => 2, 'rel_id' => 2, 'type' => 'host', 'amount' => 100],
                ['invoice_id' => 3, 'rel_id' => 3, 'type' => 'host', 'amount' => 100],
            ]);
            DB::table('invoices')->where('id', 2)->update(['status' => 'Paid', 'use_credit_limit' => 1, 'invoice_id' => 0]);
            DB::table('invoices')->where('id', 3)->update(['status' => 'Paid', 'use_credit_limit' => 1, 'invoice_id' => 80]);
            DB::flushQueryLog();

            $this->postJson(self::COMMISSION, [])->assertOk()
                ->assertJsonPath('price', '53.65')->assertJsonPath('totalprice', '53.65')
                ->assertJsonPath('list.0.flag', false)->assertJsonPath('list.0.sum', '$0.00')
                ->assertJsonPath('list.2.flag', true)->assertJsonPath('list.2.sum', '$15.00')
                ->assertJsonPath('list.3.flag', false)->assertJsonPath('list.3.sum', '$0.00')
                ->assertJsonPath('list.4.sum2', '$53.71')->assertJsonPath('list.4.sum1', '$26.85')
                ->assertJsonPath('list.4.sum', '$80.56');
            $this->assertSame($smallQueryCount, count($this->commissionQueries()));
            $this->assertSame(3, $smallQueryCount);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_upgrade_commission_keeps_legacy_host_links_and_refund_rate_selection(): void
    {
        DB::table('invoices')->where('id', 5)->update(['status' => 'Paid']);
        DB::table('sales_product_groups')->where('id', 1)->update(['updategrade' => 1]);
        DB::table('upgrades')->where('id', 31)->delete();
        DB::table('upgrades')->insert(['id' => 32, 'order_id' => 6, 'relid' => 5]);
        DB::table('host')->where('id', 1)->update(['orderid' => 5, 'productid' => 2]);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 5, 'rel_id' => 30, 'type' => 'upgrade', 'amount' => '30.00'],
            ['invoice_id' => 6, 'rel_id' => 30, 'type' => 'upgrade', 'amount' => '45.75'],
            ['invoice_id' => 5, 'rel_id' => 32, 'type' => 'upgrade', 'amount' => '20.00'],
            ['invoice_id' => 5, 'rel_id' => 32, 'type' => 'renew', 'amount' => 700],
            ['invoice_id' => 5, 'rel_id' => 1, 'type' => 'host', 'amount' => 10],
        ]);
        DB::table('accounts')->insert(['invoice_id' => 5, 'refund' => 1, 'amount_out' => 10]);

        $this->postJson(self::COMMISSION, ['id' => 5])->assertOk()
            ->assertJsonPath('price', '10.25')->assertJsonPath('totalprice', '10.25')
            ->assertJsonPath('list.0.flag', true)->assertJsonPath('list.0.sum2', '$18.15')
            ->assertJsonPath('list.0.sum1', '$4.79')->assertJsonPath('list.0.sum', '$22.94');
    }

    public function test_sales_order_aggregate_keeps_cents(): void
    {
        $this->getJson('/admin/order/saleorder')->assertOk()
            ->assertJsonPath('sum', '53.65');
    }

    private function commissionQueries(): array
    {
        return array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool =>
            preg_match('/["`](?:invoice_items|sale_products|accounts)["`]/', $query) === 1);
    }
}
