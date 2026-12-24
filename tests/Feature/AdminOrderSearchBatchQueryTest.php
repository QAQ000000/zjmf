<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminOrderSearchControllerBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminOrderSearchBatchQueryTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private int $adminId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Use scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['option', 'configuration', 'customfields', 'clients', 'user', 'user_token', 'role', 'role_user',
            'currencies', 'orders', 'invoices', 'invoice_items', 'host', 'products', 'upgrades', 'cancel_requests', 'sale_products',
            'sales_product_groups', 'sale_ladder', 'accounts', 'plugin']);
        DB::statement('ALTER TABLE shd_invoices ADD KEY uid(uid)');
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_host ADD KEY orderid(orderid), ADD KEY uid(uid)');
        DB::statement('ALTER TABLE shd_upgrades ADD KEY order_id(order_id), ADD KEY relid(relid)');
        DB::statement('ALTER TABLE shd_cancel_requests ADD KEY relid(relid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 0],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture seller', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert(['id' => 8, 'username' => 'Matched buyer', 'companyname' => 'Company & <mark>text</mark>', 'sale_id' => 2, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => 'CNY', 'default' => 1]);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('sales_product_groups')->insert(['id' => 1, 'bates' => '12.37', 'is_renew' => 1, 'renew_bates' => '5.17', 'updategrade' => 1, 'upgrade_bates' => '19.03']);
        DB::table('sale_ladder')->insert([
            ['id' => 1, 'turnover' => 0, 'bates' => '0.03'], ['id' => 2, 'turnover' => 1, 'bates' => '2.17'],
            ['id' => 3, 'turnover' => 9999999, 'bates' => '3.19'],
        ]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*\(*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public function test_commission_endpoint_sums_only_upgrade_items_with_prefixed_tables(): void
    {
        $this->order(1, ['type' => 'upgrade']);
        $this->host(11, 1);
        DB::table('upgrades')->insert(['id' => 90, 'order_id' => 1, 'relid' => 11]);
        $this->item(1, 90, 'upgrade', '40.00');
        $this->item(2, 90, 'upgrade', '60.00');
        $this->item(1, 90, 'renew', '50.00');

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
            ->postJson('/admin/order/order_commission?languagesys=CN', ['id' => 1])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'list')
            ->assertJsonPath('list.0.sum2', 'Y19.03CNY');
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([false, true] as $upgraded) {
                foreach ([0, 1] as $commission) {
                    yield "$engine upgraded=$upgraded commission=$commission" => [$engine, $upgraded, $commission];
                }
            }
        }
    }

    #[DataProvider('populations')]
    public function test_full_authenticated_search_response_matches_frozen_logic_with_fixed_queries(
        string $engine, bool $upgraded, int $commission
    ): void {
        $this->engine($engine, $upgraded);
        foreach (range(1, 100) as $id) {
            $this->order($id);
            foreach ([1, 2, 3] as $offset) {
                $this->host($id * 10 + $offset, $id);
                $this->item($id, $id * 10 + $offset, 'host', '13.18');
                $this->item($id, $id * 10 + $offset, 'discount', '-0.03');
            }
            DB::table('accounts')->insert(['invoice_id' => $id, 'refund' => 1, 'amount_out' => '0.07']);
        }
        $counts = [];
        foreach ([1, 20, 100] as $limit) {
            $input = ['limit' => $limit, 'flag' => $commission];
            [$before, $oldQueries] = $this->read($input, true);
            [$actual, $queries] = $this->read($input);
            $this->assertSame($before, $actual);
            $this->assertCount($limit, $actual['list']);
            $this->assertCount($commission ? 0 : 1, $this->reads($queries, 'host'));
            $this->assertLessThanOrEqual($commission ? 20 : 12, count($queries));
            $counts[] = count($queries);
            fwrite(STDERR, "order search $engine upgraded=$upgraded commission=$commission page_rows=$limit SQL ".count($oldQueries).' -> '.count($queries)."\n");
        }
        $this->assertCount(1, array_unique($counts));
    }

    public static function engines(): iterable
    {
        yield 'native InnoDB' => ['InnoDB', false];
        yield 'native MyISAM' => ['MyISAM', false];
        yield 'upgraded InnoDB' => ['InnoDB', true];
    }

    #[DataProvider('engines')]
    public function test_upgrades_duplicate_cancellations_null_rules_missing_relations_and_refunds_keep_all_fields(
        string $engine, bool $upgraded
    ): void {
        $this->engine($engine, $upgraded);
        foreach (range(1, 8) as $id) {
            $this->order($id, ['type' => match ($id) {2 => 'upgrade', 3 => 'zjmf_flow_packet', 4 => 'zjmf_reinstall_times', 5 => 'renew', default => 'product'},
                'status' => $id === 6 ? 'Unpaid' : 'Paid', 'delete_time' => $id === 7 ? 1 : 0]);
            $this->host($id * 10 + 1, $id);
            $this->host($id * 10 + 2, $id);
            $this->item($id, $id * 10 + 1, 'host', '13.18');
            $this->item($id, $id * 10 + 1, 'setup', '0.07');
            $this->item($id, $id * 10 + 2, 'discount', '-0.03');
            $this->item($id, $id * 10 + 2, 'renew', '99.99'); // Excluded only by the existing commission SUM.
        }
        DB::table('upgrades')->insert([
            ['id' => 90, 'order_id' => 2, 'relid' => 11],
            ['id' => 4, 'order_id' => 2, 'relid' => 21],
            ['id' => 6, 'order_id' => 99, 'relid' => 21],
            ['id' => 5, 'order_id' => 1, 'relid' => 9999],
        ]);
        $this->item(2, 90, 'upgrade', '10.17');
        $this->item(999, 90, 'upgrade', '20.37'); // Upgrade sums intentionally span invoices.
        $this->item(2, 4, 'upgrade', '-0.03');
        $this->item(2, 4, 'RENEW ', '100.00');
        DB::table('cancel_requests')->insert([
            ['relid' => 11, 'type' => 'Immediate', 'reason' => 'First'],
            ['relid' => 11, 'type' => 'Immediate', 'reason' => 'First'],
            ['relid' => 11, 'type' => 'EndOfPeriod', 'reason' => 'Second'],
        ]);
        DB::table('sales_product_groups')->insert(['id' => 2, 'bates' => null, 'is_renew' => null, 'updategrade' => 0]);
        DB::table('sale_products')->insert(['pid' => 21, 'gid' => 2]);
        $this->item(1, 9999, 'host', '99.99');
        DB::table('host')->where('id', 12)->update(['productid' => 9999]);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Matched no currency', 'sale_id' => 2, 'currency' => 9999]);
        $this->order(9, ['uid' => 9]);
        $this->host(91, 9);
        $this->item(9, 91, 'host', '19.03');
        DB::table('accounts')->insert([
            ['invoice_id' => 1, 'refund' => 1, 'amount_out' => '0.07', 'delete_time' => 99],
            ['invoice_id' => 1, 'refund' => 1, 'amount_out' => '0.09', 'delete_time' => 0],
            ['invoice_id' => 1, 'refund' => 0, 'amount_out' => '999.00', 'delete_time' => 0],
            ['invoice_id' => 9, 'refund' => 1, 'amount_out' => '999.00', 'delete_time' => 0],
        ]);
        DB::table('orders')->insert(['id' => 99, 'uid' => 8, 'invoiceid' => 99999, 'amount' => '1.11', 'status' => 'Pending']);
        foreach ([0, 1] as $flag) {
            foreach ([['limit' => 100], ['limit' => 2, 'page' => 2], ['limit' => 2, 'page' => 99],
                ['key' => 'ID', 'value' => 1], ['key' => 'saleID', 'value' => [2]]] as $input) {
                [$before] = $this->read($input + ['flag' => $flag], true);
                [$actual] = $this->read($input + ['flag' => $flag]);
                $this->assertSame($before, $actual);
            }
        }
    }

    #[DataProvider('engines')]
    public function test_equal_ladder_thresholds_and_repeated_product_rules_keep_native_first_and_last_rates(string $engine, bool $upgraded): void
    {
        $this->engine($engine, $upgraded);
        DB::table('sale_ladder')->delete();
        DB::table('sale_ladder')->insert([
            ['id' => 90, 'turnover' => 10, 'bates' => '9.17'],
            ['id' => 1, 'turnover' => 10, 'bates' => '2.37'],
            ['id' => 80, 'turnover' => 100000, 'bates' => '19.03'],
            ['id' => 2, 'turnover' => 100000, 'bates' => '4.23'],
        ]);
        DB::table('sales_product_groups')->insert(['id' => 2, 'bates' => '23.57', 'is_renew' => 1, 'updategrade' => 1, 'upgrade_bates' => '29.03']);
        $this->order(1);
        $this->host(11, 1);
        $this->item(1, 11, 'host', '13.18');
        DB::table('sale_products')->insert(['pid' => 11, 'gid' => 2]);
        DB::table('cancel_requests')->insert([
            ['relid' => 11, 'type' => 'Immediate', 'reason' => 'Last native cancellation'],
            ['relid' => 11, 'type' => 'EndOfPeriod', 'reason' => 'First native cancellation'],
        ]);
        DB::table('accounts')->insert(['invoice_id' => 1, 'refund' => 1, 'amount_out' => '0.99']);
        foreach ([0, 1] as $flag) {
            [$before] = $this->read(['flag' => $flag], true);
            [$actual] = $this->read(['flag' => $flag]);
            $this->assertSame($before, $actual);
        }
    }

    public function test_one_hundred_distinct_sellers_use_one_shared_ladder_aggregation_without_changing_currency_rules(): void
    {
        foreach (range(1, 100) as $id) {
            $seller = 1000 + $id;
            DB::table('user')->insert(['id' => $seller, 'is_sale' => 1, 'user_login' => 'Seller '.$id]);
            DB::table('clients')->insert(['id' => 1000 + $id, 'username' => 'Matched buyer '.$id, 'sale_id' => $seller,
                'currency' => $id % 2 ? 1 : 999]);
            $this->order($id, ['uid' => 1000 + $id]);
            $this->host($id * 10 + 1, $id);
            $this->item($id, $id * 10 + 1, 'host', '13.18');
            DB::table('accounts')->insert(['invoice_id' => $id, 'refund' => 1, 'amount_out' => '1.11']);
        }
        [$before, $oldQueries] = $this->read(['flag' => 1, 'limit' => 100], true);
        [$actual, $queries] = $this->read(['flag' => 1, 'limit' => 100]);
        $this->assertSame($before, $actual);
        $this->assertLessThanOrEqual(20, count($queries));
        $this->assertCount(2, $this->reads($queries, 'sale_ladder'));
        fwrite(STDERR, '100 sellers order search SQL '.count($oldQueries).' -> '.count($queries)."\n");
    }

    public function test_shared_invoice_rows_across_five_hundred_orders_are_not_accumulated_twice(): void
    {
        $this->order(1);
        $this->host(11, 1);
        $this->item(1, 11, 'host', '13.18');
        foreach (range(2, 501) as $id) {
            DB::table('orders')->insert(['id' => $id, 'uid' => 8, 'invoiceid' => 1, 'amount' => '13.18',
                'status' => 'Active', 'create_time' => $id, 'payment' => 'bank']);
        }
        [$before] = $this->read(['flag' => 1, 'limit' => 501], true);
        [$actual, $queries] = $this->read(['flag' => 1, 'limit' => 501]);
        $this->assertSame($before, $actual);
        $this->assertCount(501, $actual['list']);
        $this->assertCount(1, array_unique(array_column($actual['list'], 'sum')));
        $this->assertLessThanOrEqual(20, count($queries));
    }

    public function test_empty_scope_and_current_page_relations_preserve_permissions_and_filters(): void
    {
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Matched foreign', 'sale_id' => 1, 'currency' => 1]);
        $this->order(1);
        $this->order(2, ['uid' => 9]);
        $this->host(11, 1);
        $this->host(21, 2);
        $this->item(1, 11, 'host', '10.00');
        $this->item(2, 21, 'host', '10.00');
        $this->adminId = 2;
        foreach ([0, 1] as $flag) {
            [$before] = $this->read(['flag' => $flag, 'limit' => 1], true);
            [$actual] = $this->read(['flag' => $flag, 'limit' => 1]);
            $this->assertSame($before, $actual);
            $this->assertSame([1], array_column($actual['list'], 'id'));
        }
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        foreach ([0, 1] as $flag) {
            [$before] = $this->read(['flag' => $flag], true);
            [$actual, $queries] = $this->read(['flag' => $flag]);
            $this->assertSame($before, $actual);
            $this->assertSame([], $actual['list']);
            $this->assertCount(0, $this->reads($queries, 'host'));
        }
    }

    private function engine(string $engine, bool $upgraded): void
    {
        foreach (['orders', 'invoices', 'invoice_items', 'host', 'upgrades', 'cancel_requests', 'sale_products', 'sales_product_groups', 'sale_ladder', 'accounts'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($upgraded) {
            DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(20) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup(uid,delete_time,status,id)");
            DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoice_item_subject_lookup(rel_id,type,invoice_id)');
            DB::statement('ALTER TABLE shd_sale_products ADD KEY idx_sale_products_pid_gid(pid,gid)');
        }
    }

    private function order(int $id, array $invoice = []): void
    {
        $uid = $invoice['uid'] ?? 8;
        DB::table('orders')->insert(['id' => $id, 'uid' => $uid, 'invoiceid' => $id, 'amount' => '13.18',
            'status' => 'Active', 'create_time' => $id, 'payment' => 'bank']);
        DB::table('invoices')->insert(array_replace(['id' => $id, 'uid' => $uid, 'status' => 'Paid', 'type' => 'product',
            'subtotal' => '13.18', 'paid_time' => time(), 'payment' => 'bank'], $invoice));
    }

    private function host(int $id, int $order): void
    {
        DB::table('products')->insertOrIgnore(['id' => $id, 'name' => 'Product & "'.$id.'"']);
        DB::table('sale_products')->insert(['pid' => $id, 'gid' => 1]);
        DB::table('host')->insert(['id' => $id, 'uid' => 8, 'orderid' => $order, 'productid' => $id,
            'billingcycle' => 'monthly', 'firstpaymentamount' => '13.18', 'domain' => 'fixture.invalid', 'dedicatedip' => '192.0.2.1']);
    }

    private function item(int $invoice, int $host, string $type, string $amount): void
    {
        DB::table('invoice_items')->insert(['invoice_id' => $invoice, 'rel_id' => $host, 'type' => $type, 'amount' => $amount]);
    }

    private function read(array $input, bool $legacy = false): array
    {
        $uri = '/admin/searchfornamelist';
        $route = Route::getRoutes()->match(Request::create($uri, 'POST'));
        $original = $route->getAction();
        if ($legacy) {
            $uses = AdminOrderSearchControllerBeforeBatch::class.'@searchfornameList';
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $this->adminId, 'AUTH_ROLE_IDS_'.$this->adminId => [1]])
                ->postJson($uri, $input + ['table' => 'Orders', 'key' => 'username', 'value' => 'Matched'])
                ->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
