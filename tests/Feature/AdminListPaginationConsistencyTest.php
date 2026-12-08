<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminListPaginationConsistencyTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        $this->createProductEditTables(['configuration', 'option', 'user', 'user_token', 'role_user']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }

    public function test_transaction_pages_and_currency_totals_share_the_payment_date_and_filters(): void
    {
        $this->createProductEditTables(['accounts', 'clients', 'invoices', 'plugin', 'currencies']);
        DB::table('clients')->insert([['id' => 10, 'username' => 'Customer'], ['id' => 20, 'username' => 'Other']]);
        DB::table('invoices')->insert(['id' => 1, 'type' => 'product']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'default' => 1]);
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0]);
        $base = ['uid' => 10, 'invoice_id' => 1, 'currency' => 'CNY', 'create_time' => 10,
            'pay_time' => 55, 'amount_in' => '12.25', 'amount_out' => '0.00', 'fees' => '0.25',
            'gateway' => 'bank', 'description' => 'Filtered receipt', 'delete_time' => 0];
        DB::table('accounts')->insert([
            ['id' => 1] + $base,
            ['id' => 2, 'amount_in' => 0, 'amount_out' => '12.25'] + $base,
            ['id' => 3, 'uid' => 20, 'amount_in' => 0, 'amount_out' => '12.25'] + $base,
            ['id' => 4, 'delete_time' => 1, 'amount_in' => 0, 'amount_out' => '12.25'] + $base,
            ['id' => 5, 'create_time' => 55, 'pay_time' => 90] + $base,
            ['id' => 6, 'gateway' => 'other', 'amount_in' => 0, 'amount_out' => '12.25'] + $base,
        ]);
        $filters = ['uid' => 10, 'start_time' => 50, 'end_time' => 60, 'gateway' => 'bank',
            'description' => 'Filtered', 'type' => 'host', 'amount' => '12.25', 'limit' => 1];

        foreach ([1 => 2, 2 => 1] as $page => $id) {
            $this->getJson('/admin/accounts?'.http_build_query($filters + ['page' => $page]))
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('page.total', 2)
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
                ->assertJsonPath('count.CNY.amount_in', '¥12.25')->assertJsonPath('count.CNY.amount_out', '¥12.25')
                ->assertJsonPath('count.CNY.fees', '¥0.50')->assertJsonPath('count.CNY.surplus', '¥-0.50')
                ->assertJsonPath('count.USD.amount_in', '$0.00');
        }
    }

    public function test_product_filter_applies_to_invoice_and_transaction_results_on_every_page(): void
    {
        $this->createProductEditTables(['accounts', 'clients', 'invoices', 'invoice_items', 'upgrades', 'plugin', 'currencies', 'host', 'orders']);
        DB::table('clients')->insert([['id' => 10, 'currency' => 1], ['id' => 20, 'currency' => 1]]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1]);
        DB::table('upgrades')->insert(['id' => 7, 'uid' => 10, 'relid' => 30]);
        foreach ([
            [1, 'host', 30, 10, 12.5],
            [2, 'upgrade', 7, 10, 5.5],
            [3, 'host', 40, 10, 90],
            [4, 'contract', 30, 10, 20],
            [5, 'host', 30, 20, 24],
        ] as [$id, $itemType, $relation, $uid, $amount]) {
            DB::table('invoices')->insert([
                'id' => $id, 'uid' => $uid, 'type' => $itemType === 'host' ? 'product' : $itemType,
                'status' => 'Paid', 'subtotal' => $amount,
            ]);
            DB::table('invoice_items')->insert(['invoice_id' => $id, 'uid' => $uid, 'type' => $itemType, 'rel_id' => $relation]);
            DB::table('accounts')->insert([
                'id' => $id, 'invoice_id' => $id, 'uid' => $uid, 'currency' => 'CNY',
                'pay_time' => 55, 'description' => 'Product item', 'amount_in' => $amount,
            ]);
        }
        DB::table('invoice_items')->insert([
            ['invoice_id' => 1, 'uid' => 10, 'type' => 'setup', 'rel_id' => 30, 'delete_time' => 0],
            ['invoice_id' => 3, 'uid' => 10, 'type' => 'host', 'rel_id' => 30, 'delete_time' => 1],
        ]);
        DB::table('orders')->insert(['id' => 50, 'invoiceid' => 6, 'uid' => 10]);
        DB::table('host')->insert(['id' => 30, 'orderid' => 50, 'uid' => 10]);
        DB::table('accounts')->insert([
            'id' => 6, 'invoice_id' => 6, 'uid' => 10, 'currency' => 'CNY',
            'pay_time' => 55, 'description' => 'Original order transaction', 'amount_in' => 4,
        ]);

        foreach ([1 => 2, 2 => 1] as $page => $id) {
            $filter = '?uid=10&hid=30&order=id&sort=desc&limit=1&page='.$page;
            $this->getJson('/admin/user_invoice'.$filter)->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('count', 2)->assertJsonCount(1, 'invocies')->assertJsonPath('invocies.0.id', $id);
            $this->getJson('/admin/accounts'.$filter.'&description=Product%20item')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('page.total', 2)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id)
                ->assertJsonPath('count.CNY.amount_in', '¥18.00');
        }
        $this->getJson('/admin/user_invoice?uid=10&hid=30&subtotal_big=10.00')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('count', 1)->assertJsonPath('invocies.0.id', 2);
        $this->getJson('/admin/accounts?uid=10&hid=30&description=Original%20order')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('page.total', 1)
            ->assertJsonPath('data.0.id', 6)->assertJsonPath('count.CNY.amount_in', '¥4.00');
    }

    public function test_contract_uses_its_own_customer_and_a_deterministic_default_post(): void
    {
        $this->createProductEditTables(['clients', 'host', 'products', 'orders', 'invoices', 'contract', 'contract_pdf', 'voucher_post']);
        Schema::table('contract_pdf', static function (Blueprint $table) {
            $table->integer('is_post')->default(0);
            $table->string('express_company')->default('');
            $table->string('express_order')->default('');
        });
        DB::table('clients')->insert([['id' => 10, 'username' => 'Contract owner'], ['id' => 20, 'username' => 'Host owner']]);
        DB::table('host')->insert(['id' => 30, 'uid' => 20, 'domainstatus' => 'Active']);
        DB::table('contract_pdf')->insert([
            ['id' => 1, 'uid' => 10, 'host_id' => 30, 'status' => 0],
            ['id' => 2, 'uid' => 10, 'host_id' => 0, 'status' => 0],
            ['id' => 3, 'uid' => 10, 'host_id' => 30, 'status' => 1],
        ]);
        DB::table('voucher_post')->insert([
            ['id' => 1, 'uid' => 10, 'default' => 0, 'username' => 'Non-default'],
            ['id' => 2, 'uid' => 10, 'default' => 1, 'username' => 'Selected'],
            ['id' => 3, 'uid' => 10, 'default' => 1, 'username' => 'Duplicate'],
        ]);

        $this->getJson('/admin/contract/contract?keyword=Contract%20owner&limit=1&page=2&status=0')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', 2)
            ->assertJsonCount(1, 'data.contracts')->assertJsonPath('data.contracts.0.id', 1)
            ->assertJsonPath('data.contracts.0.vp_username', 'Selected');
        $this->getJson('/admin/contract/contract?keyword=Contract%20owner')
            ->assertOk()->assertJsonPath('data.total', 3)->assertJsonCount(3, 'data.contracts');
    }

    public function test_resource_pool_host_count_and_order_count_use_their_entity_grain(): void
    {
        $this->createProductEditTables(['zjmf_finance_api', 'products', 'host', 'invoice_items', 'invoices',
            'currencies', 'plugin', 'orders', 'upgrades', 'clients']);
        $endpoint = 'https://pool.example.test';
        config(['zjmf.resource_pool_url' => $endpoint]);
        DB::table('zjmf_finance_api')->insert([
            'id' => 6, 'hostname' => $endpoint, 'is_resource' => 1, 'is_using' => 1, 'password' => aesPasswordEncode('fixture'),
        ]);
        $order = ['hosts' => [['hostid' => 12]], 'invoice_type' => 'product',
            'amount' => '5.25', 'current_rate' => '1.00', 'prefix' => '¥', 'suffix' => ''];
        Cache::put('zjmf_finance_jwt_6', 'fixture-token');
        $this->mock(LegacyHttpClient::class, static function ($client) use ($endpoint, $order) {
            $client->shouldReceive('request')->with($endpoint.'/resource/agentproductsarray', [], 30, 'GET',
                ['Authorization: Bearer fixture-token'])->twice()->andReturn(['status' => 200, 'data' => [['pid' => 50, 'percent' => 25]]]);
            $client->shouldReceive('request')->with($endpoint.'/resource/agentorders', ['page' => '2'], 30, 'GET',
                ['Authorization: Bearer fixture-token'])->once()->andReturn(['status' => 200, 'data' => ['count' => 50, 'rows' => [$order]]]);
            $client->shouldReceive('request')->with($endpoint.'/resource/agentorders', [], 30, 'GET',
                ['Authorization: Bearer fixture-token'])->once()->andReturn(['status' => 200, 'data' => ['rows' => [$order]]]);
            $client->shouldReceive('request')->with($endpoint.'/resource/agentorders', ['page' => '3'], 30, 'GET',
                ['Authorization: Bearer fixture-token'])->once()->andReturn(['status' => 200, 'data' => ['count' => 0, 'rows' => []]]);
        });
        DB::table('products')->insert(['id' => 5, 'api_type' => 'zjmf_api', 'zjmf_api_id' => 6, 'upstream_pid' => 50]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => '', 'default' => 1]);
        DB::table('clients')->insert(['id' => 10, 'username' => 'Customer']);
        DB::table('orders')->insert(['id' => 1, 'uid' => 10, 'invoiceid' => 1]);
        DB::table('host')->insert([
            ['id' => 30, 'productid' => 5, 'billingcycle' => 'monthly', 'orderid' => 1, 'uid' => 10, 'dcimid' => 12],
            ['id' => 31, 'productid' => 5, 'billingcycle' => 'monthly', 'orderid' => 0, 'uid' => 10, 'dcimid' => 13],
        ]);
        DB::table('invoice_items')->insert([
            ['id' => 1, 'rel_id' => 30, 'invoice_id' => 1, 'type' => 'host'],
            ['id' => 2, 'rel_id' => 30, 'invoice_id' => 2, 'type' => 'host'],
            ['id' => 3, 'rel_id' => 31, 'invoice_id' => 2, 'type' => 'host'],
        ]);
        DB::table('invoices')->insert([['id' => 1, 'paid_time' => 100], ['id' => 2, 'paid_time' => 200]]);
        foreach ([1 => 31, 2 => 30] as $page => $id) {
            $this->getJson('/admin/agent/hostlists?limit=1&page='.$page)->assertOk()
                ->assertJsonPath('data.count', 2)->assertJsonCount(1, 'data.rows')
                ->assertJsonPath('data.rows.0.id', $id)->assertJsonPath('data.rows.0.paid_time', 200);
        }
        $this->getJson('/admin/agent/order?page=2')->assertOk()->assertJsonPath('data.count', 50)
            ->assertJsonCount(1, 'data.rows')->assertJsonPath('data.rows.0.local_hostid', 30);
        $this->getJson('/admin/agent/order')->assertOk()->assertJsonPath('data.count', 1);
        $this->getJson('/admin/agent/order?page=3')->assertOk()->assertJsonPath('data.count', 0);
    }

    public function test_care_filters_share_the_request_page_size_and_count(): void
    {
        $this->createProductEditTables(['client_care', 'email_templates', 'message_template']);
        config(['app.page_size' => null]);
        foreach (['selected' => 3, 'other' => 2] as $trigger => $quantity) {
            for ($i = 0; $i < $quantity; $i++) {
                DB::table('client_care')->insert(['name' => 'matched', 'trigger' => $trigger]);
            }
        }
        DB::table('client_care')->insert(['name' => 'excluded', 'trigger' => 'selected']);

        $this->getJson('/admin/client_care/care_list?name=matched&trigger=selected&page=1&limit=2')
            ->assertOk()->assertJsonPath('total', 3)->assertJsonCount(2, 'care_list')
            ->assertJsonPath('care_list.0.care_id', 3);
        $this->getJson('/admin/client_care/care_list?name=matched&trigger=selected&page=2&limit=2')
            ->assertOk()->assertJsonPath('total', 3)->assertJsonCount(1, 'care_list')
            ->assertJsonPath('care_list.0.care_id', 1);
        $this->getJson('/admin/client_care/care_list')->assertOk()->assertJsonPath('total', 6)
            ->assertJsonCount(6, 'care_list');
    }

    public function test_sales_records_paginate_upgrades_with_the_same_filters_and_totals_as_other_invoices(): void
    {
        $this->createProductEditTables(['accounts', 'clients', 'currencies', 'host', 'invoice_items',
            'invoices', 'products', 'sale_ladder', 'sales_product_groups', 'upgrades']);
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction('find_in_set', static fn ($id, $ids) => in_array((string) $id, explode(',', $ids), true), 2);
        }
        DB::table('clients')->insert([
            ['id' => 10, 'sale_id' => 1, 'username' => 'Matched customer'],
            ['id' => 20, 'sale_id' => 1, 'username' => 'Other customer'],
        ]);
        DB::table('products')->insert([['id' => 10, 'name' => 'Matched plan'], ['id' => 20, 'name' => 'Other plan']]);
        DB::table('host')->insert([['id' => 30, 'productid' => 10], ['id' => 40, 'productid' => 20]]);
        DB::table('upgrades')->insert([['id' => 50, 'relid' => 30], ['id' => 60, 'relid' => 40]]);
        foreach ([1 => ['product', 10], 2 => ['upgrade', 10], 3 => ['upgrade', 20], 4 => ['upgrade', 10]] as $id => [$type, $uid]) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => $uid, 'type' => $type,
                'status' => 'Paid', 'subtotal' => '10.25', 'paid_time' => time()]);
        }
        DB::table('invoice_items')->insert([
            ['invoice_id' => 1, 'type' => 'host', 'rel_id' => 30, 'amount' => '10.25'],
            ['invoice_id' => 2, 'type' => 'upgrade', 'rel_id' => 50, 'amount' => '5.25'],
            ['invoice_id' => 2, 'type' => 'upgrade', 'rel_id' => 50, 'amount' => '5.00'],
            ['invoice_id' => 3, 'type' => 'upgrade', 'rel_id' => 50, 'amount' => '10.25'],
            ['invoice_id' => 4, 'type' => 'upgrade', 'rel_id' => 60, 'amount' => '10.25'],
        ]);
        $filters = ['name' => 'Matched', 'pname' => 'Matched', 'limit' => 1, 'order' => 'invoice_id', 'sort' => 'asc'];
        foreach ([1 => 1, 2 => 2] as $page => $id) {
            $this->postJson('/admin/sale/sale_records', $filters + ['page' => $page])->assertOk()
                ->assertJsonPath('status', 200)->assertJsonPath('total', 2)->assertJsonCount(1, 'record')
                ->assertJsonPath('record.0.invoice_id', $id)->assertJsonPath('this_month_sale_total', '20.50');
        }
        $this->postJson('/admin/sale/sale_records', $filters + ['type' => 'upgrade'])->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('record.0.invoice_id', 2)
            ->assertJsonCount(2, 'record.0.child')->assertJsonPath('this_month_sale_total', '10.25');
    }

    public function test_admin_and_sales_lists_show_one_row_per_user_and_keep_contact_masking(): void
    {
        $this->createProductEditTables(['role', 'ticket_department', 'ticket_department_admin']);
        Schema::table('user', static function (Blueprint $table) {
            $table->string('other_contact_type')->default('');
            $table->string('other_contact')->default('');
        });
        DB::table('role')->insert([['id' => 1, 'name' => 'Primary'], ['id' => 2, 'name' => 'Secondary']]);
        DB::table('user')->insert([
            ['id' => 2, 'user_login' => 'match-first', 'mobile' => '13800001111', 'other_contact_type' => 'text', 'other_contact' => 'private'],
            ['id' => 3, 'user_login' => 'match-second', 'mobile' => '', 'other_contact_type' => '', 'other_contact' => ''],
        ]);
        DB::table('role_user')->insert([['user_id' => 3, 'role_id' => 2], ['user_id' => 3, 'role_id' => 1]]);
        foreach (['/admin/adminuser', '/admin/sale/adminlist'] as $url) {
            $this->getJson($url.'?search=match&limit=1&page=1')->assertOk()->assertJsonPath('count', 2)
                ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 3)->assertJsonPath('list.0.role', 'Primary');
            $page = $this->getJson($url.'?search=match&limit=1&page=2')->assertOk()
                ->assertJsonPath('count', 2)->assertJsonPath('list.0.id', 2);
            if ($url === '/admin/adminuser') {
                $page->assertJsonPath('list.0.mobile', '****1111')
                    ->assertJsonMissingPath('list.0.other_contact_configured')->assertJsonMissingPath('list.0.other_contact_type')->assertJsonMissingPath('list.0.other_contact');
            }
        }
    }
}
