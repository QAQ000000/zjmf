<?php

namespace Tests\Feature;

use App\Services\Client\HostBilling;
use App\Services\Client\HostCategoryManager;
use App\Services\Client\HostTransferService;
use App\Services\Client\TicketReadModel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/**
 * The suite runs on sqlite without a table prefix, while production uses `shd_`.
 * Laravel only prefixes table names it builds itself, so hand-written aliases in
 * orderByRaw/selectRaw silently keep the bare alias and fail only on MySQL.
 * This test renames the fixtures to their prefixed names and runs the affected
 * services with the production prefix applied.
 */
final class ClientPrefixedRawSqlTest extends TestCase
{
    use ProductEditDatabase;

    private const TABLES = [
        'transfer', 'host', 'products', 'clients', 'accounts', 'credit',
        'invoices', 'invoice_items', 'host_category', 'ticket',
        'ticket_department', 'ticket_status', 'plugin', 'currencies',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(self::TABLES);
        foreach (self::TABLES as $table) {
            DB::statement('ALTER TABLE "'.$table.'" RENAME TO "shd_'.$table.'"');
        }
        DB::connection()->setTablePrefix('shd_');
    }

    protected function tearDown(): void
    {
        DB::connection()->setTablePrefix('');
        parent::tearDown();
    }

    public function test_ticket_listing_orders_by_the_prefixed_status_column(): void
    {
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Support', 'hidden' => 0, 'order' => 1]);
        DB::table('ticket_status')->insert([
            ['id' => 1, 'title' => 'Open', 'color' => '#00f'],
            ['id' => 4, 'title' => 'Closed', 'color' => '#999'],
        ]);
        DB::table('ticket')->insert([
            ['id' => 1, 'uid' => 7, 'dptid' => 3, 'merged_ticket_id' => 0, 'status' => 1, 'title' => 'open', 'last_reply_time' => 100],
            ['id' => 2, 'uid' => 7, 'dptid' => 3, 'merged_ticket_id' => 0, 'status' => 4, 'title' => 'closed', 'last_reply_time' => 200],
        ]);

        $listing = app(TicketReadModel::class)->listing(7, 1, 20);

        // Closed tickets sort last regardless of their newer reply time.
        $this->assertSame([1, 2], array_column($listing['list'], 'id'));
        $this->assertSame('Open', $listing['list'][0]['status_label']);
    }

    public function test_host_categories_count_uses_the_prefixed_host_column(): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'Owner', 'status' => 1]);
        DB::table('host_category')->insert([['id' => 11, 'uid' => 7, 'name' => 'Mine'], ['id' => 12, 'uid' => 7, 'name' => 'Empty']]);
        DB::table('host')->insert([
            ['id' => 71, 'uid' => 7, 'user_cate_id' => 11, 'productid' => 11, 'domainstatus' => 'Active'],
            ['id' => 72, 'uid' => 7, 'user_cate_id' => 11, 'productid' => 11, 'domainstatus' => 'Active'],
        ]);

        $listing = app(HostCategoryManager::class)->listing(7, 71);

        $this->assertSame(11, $listing['current_category']);
        $this->assertSame(
            [['id' => 11, 'name' => 'Mine', 'host_count' => 2], ['id' => 12, 'name' => 'Empty', 'host_count' => 0]],
            $listing['categories'],
        );
    }

    public function test_transfer_listing_uses_the_prefixed_host_columns(): void
    {
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1],
            ['id' => 8, 'username' => 'Receiver', 'status' => 1],
        ]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Plan', 'pay_method' => 'prepayment']);
        DB::table('host')->insert(['id' => 71, 'uid' => 7, 'productid' => 11, 'domain' => 'example.test', 'dedicatedip' => '192.0.2.1']);
        DB::table('transfer')->insert([
            'id' => 1, 'uid' => 7, 'transfer_uid' => 8, 'host_id' => 71, 'status' => 0, 'remarks' => 'moving', 'create_time' => 100,
        ]);

        $listing = app(HostTransferService::class)->listing(7, 'all', 1, 20);

        $this->assertSame(1, $listing['total']);
        $this->assertSame('example.test', $listing['list'][0]['domain']);
        $this->assertSame('192.0.2.1', $listing['list'][0]['dedicatedip']);
        $this->assertSame('outgoing', $listing['list'][0]['direction']);
    }

    public function test_host_billing_unions_payments_through_the_prefixed_columns(): void
    {
        DB::table('clients')->insert(['id' => 7, 'username' => 'Owner', 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'Balance', 'title' => '余额支付', 'status' => 1, 'module' => 'gateways']);
        DB::table('invoices')->insert([
            'id' => 8001, 'uid' => 7, 'delete_time' => 0, 'is_delete' => 0, 'status' => 'Paid',
        ]);
        DB::table('invoice_items')->insert([
            'id' => 9001, 'invoice_id' => 8001, 'uid' => 7, 'rel_id' => 71, 'type' => 'host', 'amount' => '16.00', 'delete_time' => 0,
        ]);
        DB::table('accounts')->insert([
            'id' => 5001, 'uid' => 7, 'invoice_id' => 8001, 'delete_time' => 0, 'trans_id' => 'T-1',
            'pay_time' => 1700000000, 'gateway' => 'Balance', 'refund' => 0, 'amount_out' => '0.00',
        ]);

        $listing = app(HostBilling::class)->listing(7, 71, 1, 20);

        $this->assertSame(1, $listing['total']);
        $this->assertSame('account', $listing['list'][0]['source']);
        $this->assertSame('产品', $listing['list'][0]['type_label']);
        $this->assertSame(16.0, (float) $listing['list'][0]['amount_in']);
    }
}
