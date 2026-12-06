<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminSalesStatisticsLabelTest extends TestCase
{
    public function test_profile_text_is_returned_with_separate_typed_route_destinations(): void
    {
        $this->assertIsolatedTestDatabase();

        DB::unprepared(<<<'SQL'
            CREATE TABLE `option` (option_name TEXT, option_value TEXT);
            CREATE TABLE configuration (setting TEXT, value TEXT);
            CREATE TABLE plugin (id INTEGER, name TEXT, title TEXT, status INTEGER, module TEXT, url TEXT, author_url TEXT, `order` INTEGER);
            CREATE TABLE user (id INTEGER PRIMARY KEY, user_login TEXT, user_status INTEGER, last_login_time INTEGER, last_act_time INTEGER,
                is_sale INTEGER DEFAULT 0, sale_is_use INTEGER DEFAULT 0, only_mine INTEGER DEFAULT 0, all_sale INTEGER DEFAULT 0, cat_ownerless INTEGER DEFAULT 0);
            CREATE TABLE role_user (role_id INTEGER, user_id INTEGER);
            CREATE TABLE user_token (user_id INTEGER, device_type TEXT, token TEXT);
            CREATE TABLE clients (id INTEGER PRIMARY KEY, status INTEGER, sale_id INTEGER, username TEXT, companyname TEXT,
                phone_code TEXT, phonenumber TEXT, email TEXT, qq TEXT, country TEXT, province TEXT, city TEXT, region TEXT,
                address1 TEXT, defaultgateway TEXT, marketing_emails_opt_in INTEGER, credit INTEGER);
            CREATE TABLE invoices (id INTEGER PRIMARY KEY, uid INTEGER, subtotal NUMERIC(20,8), type TEXT, paid_time INTEGER, status TEXT, delete_time INTEGER);
            CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, rel_id INTEGER, type TEXT, amount NUMERIC(20,8), delete_time INTEGER);
            CREATE TABLE host (id INTEGER PRIMARY KEY, productid INTEGER, domain TEXT);
            CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE upgrades (id INTEGER PRIMARY KEY, relid INTEGER);
            CREATE TABLE accounts (invoice_id INTEGER, currency TEXT, refund INTEGER, amount_out NUMERIC(20,8) DEFAULT 0);
            CREATE TABLE currencies (code TEXT, prefix TEXT, suffix TEXT, `default` INTEGER);
            CREATE TABLE sale_ladder (turnover NUMERIC(20,8), bates NUMERIC(20,8));
            CREATE TABLE sales_product_groups (pids TEXT);
            SQL);
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('find_in_set', static fn ($id, $ids) => in_array($id, explode(',', $ids), true), 2);
        }
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'sales-fixture-session']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('clients')->insert(['id' => 27, 'status' => 1, 'sale_id' => 1, 'username' => 'Fixture customer']);
        DB::table('products')->insert(['id' => 41, 'name' => 'Product & "Options"']);
        DB::table('host')->insert(['id' => 19, 'productid' => 41, 'domain' => 'Host <mark>text</mark>']);
        DB::table('invoices')->insert([
            'id' => 35, 'uid' => 27, 'subtotal' => '20.00', 'type' => 'product',
            'paid_time' => time(), 'status' => 'Paid', 'delete_time' => 0,
        ]);
        DB::table('invoice_items')->insert([
            ['id' => 1, 'invoice_id' => 35, 'rel_id' => 19, 'type' => 'host', 'amount' => '12.50', 'delete_time' => 0],
            ['id' => 2, 'invoice_id' => 35, 'rel_id' => 19, 'type' => 'renew', 'amount' => '7.50', 'delete_time' => 0],
        ]);
        DB::table('currencies')->insert(['code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('accounts')->insert(['invoice_id' => 35, 'currency' => 'CNY', 'refund' => 0]);

        $username = 'Customer <mark>text</mark>';
        $company = 'Company & "Partners"';
        $token = createJwt(['id' => 27, 'username' => 'Fixture customer']);
        $this->postJson('/openapi/user', ['username' => $username, 'companyname' => $company], ['Authorization' => 'JWT '.$token])
            ->assertOk()
            ->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 27, 'username' => $username, 'companyname' => $company]);

        $reporting = error_reporting();
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
                ->postJson('/admin/sale/sale_records', ['time' => 0, 'start_time' => [], 'page' => 1, 'limit' => 10])
                ->assertOk()
                ->assertJsonPath('status', 200);
        } finally {
            error_reporting($reporting);
        }

        $record = $response->json('record.0');
        $hostLabel = [
            'text' => 'Product & "Options"(Host <mark>text</mark>)',
            'to' => ['path' => '/customer-view/product-innerpage', 'query' => ['hid' => 19, 'id' => 27]],
        ];
        $this->assertSame([
            'text' => $username.'('.$company.')',
            'to' => ['path' => '/customer-view/abstract', 'query' => ['id' => 27]],
        ], $record['username']);
        $this->assertSame($hostLabel, $record['name']);
        $this->assertSame($hostLabel, $record['child'][0]['type']);
        $this->assertSame(['text' => '续费', 'to' => null], $record['child'][1]['type']);
        $this->assertEquals(20, $record['amount']);
        $this->assertEquals(12.50, $record['child'][0]['amount']);
        $this->assertEquals(7.50, $record['child'][1]['amount']);
    }
}
