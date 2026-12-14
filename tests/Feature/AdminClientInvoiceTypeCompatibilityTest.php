<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminClientInvoiceTypeCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        $this->withoutExceptionHandling();
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'clients',
            'invoices', 'invoice_items', 'host', 'upgrades', 'currencies', 'plugin', 'accounts', 'credit']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Synthetic admin', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 0, 'only_mine' => 0],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Synthetic sales', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1, 'only_mine' => 1],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'sale_id' => 2, 'currency' => 1], ['id' => 8, 'sale_id' => 3, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('plugin')->insert(['id' => 1, 'module' => 'gateways', 'name' => 'bank', 'title' => 'Bank', 'status' => 1]);
        DB::table('host')->insert(['id' => 30, 'uid' => 7]);
        foreach ([101 => '', 102 => 'legacy_removed_type', 103 => 'product'] as $id => $type) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'type' => $type, 'status' => 'Unpaid',
                'subtotal' => '12.34', 'total' => '12.34', 'payment' => 'bank', 'paid_time' => 1700000000]);
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'uid' => 7, 'type' => 'host', 'rel_id' => 30, 'amount' => '12.34']);
        }
        DB::table('invoices')->insert(['id' => 104, 'uid' => 8, 'type' => '', 'status' => 'Unpaid']);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }

    public static function lists(): iterable
    {
        yield 'customer invoice list' => ['user_invoice'];
        yield 'product invoice list' => ['user_productinvoice'];
    }

    #[DataProvider('lists')]
    public function test_empty_unknown_and_known_types_render_without_changing_records_or_amounts(string $route): void
    {
        $before = DB::table('invoices')->orderBy('id')->get()->toArray();
        $response = $this->getJson('/admin/'.$route.'?uid=7&hid=30&order=id&sort=asc&limit=100')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 3)->assertJsonCount(3, 'invocies');
        $rows = $response->json('invocies');
        $this->assertSame([101, 102, 103], array_column($rows, 'id'));
        $this->assertSame(['', 'legacy_removed_type', '产品'], array_column($rows, 'type'));
        foreach ($rows as $row) {
            $this->assertSame('¥12.34元', $row['subtotal']);
            $this->assertSame('Bank', $row['payment']);
            $this->assertSame('', $row['paid_time']);
        }
        $this->assertEquals($before, DB::table('invoices')->orderBy('id')->get()->toArray());
    }

    public function test_global_invoice_directory_handles_the_same_empty_and_unknown_types(): void
    {
        $response = $this->getJson('/admin/invoice/index?uid=7&order=id&sort=asc&limit=100&page=1')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('page.total', 3)->assertJsonCount(3, 'data');
        $this->assertSame(['', 'legacy_removed_type', '产品'], array_column($response->json('data'), 'type'));
        $this->assertSame(['¥12.34元', '¥12.34元', '¥12.34元'], array_column($response->json('data'), 'subtotal'));
    }

    public function test_mixed_types_keep_customer_page_count_and_order(): void
    {
        foreach ([1 => 101, 2 => 102, 3 => 103] as $page => $id) {
            $this->getJson('/admin/user_invoice?uid=7&hid=30&order=id&sort=asc&limit=1&page='.$page)
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 3)
                ->assertJsonCount(1, 'invocies')->assertJsonPath('invocies.0.id', $id);
        }
        $this->getJson('/admin/user_invoice?uid=7&hid=30&order=id&sort=asc&limit=1&page=4')
            ->assertOk()->assertJsonPath('count', 3)->assertJsonCount(0, 'invocies');
    }

    #[DataProvider('lists')]
    public function test_sales_scope_and_input_identity_remain_enforced(string $route): void
    {
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => [1]]);
        $this->getJson('/admin/'.$route.'?uid=8&admin_id=1')->assertOk()->assertJsonPath('status', 409);
        $this->getJson('/admin/'.$route.'?uid=7&hid=30')->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 3);
        $this->flushSession();
        $this->getJson('/admin/'.$route.'?uid=7&admin_id=1')->assertOk()->assertJsonPath('status', 405);
    }
}
