<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminHostClientPaginationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutExceptionHandling();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'zjmf.admin_prefix' => 'admin']);

        $this->createProductEditTables([
            'accounts', 'activity_log', 'api_user_product', 'auth_rule', 'cancel_requests', 'certifi_company',
            'certifi_log', 'certifi_person', 'client_groups', 'clients', 'clients_level_rule', 'configuration',
            'currencies', 'customfields', 'customfieldsvalues', 'hook_plugin', 'host', 'invoices', 'invoice_items',
            'orders', 'plugin', 'product_groups', 'products', 'role_user', 'sale_ladder', 'sale_products',
            'sales_product_groups', 'servers', 'server_groups', 'upgrades', 'user', 'user_token', 'wechat_user',
        ]);
        Schema::create('options', static function (Blueprint $table): void {
            $table->id();
            $table->string('option_name');
            $table->text('option_value');
            $table->integer('autoload')->default(1);
        });
        DB::connection()->getPdo()->sqliteCreateFunction('substring_index', static function ($value, $delimiter, $count) {
            return $delimiter === '' ? '' : implode($delimiter, array_slice(explode($delimiter, (string) $value), 0, $count));
        }, 3);

        DB::table('user')->insert([
            'id' => 1, 'user_login' => 'admin', 'user_nickname' => 'Admin', 'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('user_token')->insert(['user_id' => 1, 'device_type' => 'web', 'token' => 'list-pagination', 'expire_time' => time() + 3600]);
        DB::table('configuration')->insert([
            ['setting' => 'NumRecordstoDisplay', 'value' => '30'],
            ['setting' => 'language', 'value' => 'CN'],
            ['setting' => 'cancellation_time', 'value' => '1'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1, 'rate' => 1]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Services']);
        DB::table('products')->insert(['id' => 5, 'gid' => 1, 'name' => 'Plan', 'type' => 'other']);
        for ($id = 1; $id <= 4; $id++) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Sample '.$id, 'currency' => 1, 'status' => 1]);
        }
        foreach ([1 => 12.75, 2 => 25.50, 3 => 7.25] as $id => $amount) {
            DB::table('host')->insert([
                'id' => $id, 'uid' => $id, 'productid' => 5, 'domain' => 'shared-'.$id.'.example.test',
                'billingcycle' => $id === 1 ? 'onetime' : 'monthly', 'domainstatus' => 'Active',
                'amount' => $id === 1 ? 0 : $amount, 'firstpaymentamount' => $amount,
            ]);
        }
    }

    public function test_host_lists_use_one_latest_valid_cancellation_and_the_requested_page_size(): void
    {
        DB::table('cancel_requests')->insert([
            ['relid' => 2, 'type' => 'Immediate', 'reason' => 'older valid', 'delete_time' => 0, 'status' => 0],
            ['relid' => 2, 'type' => 'Endofbilling', 'reason' => 'latest valid', 'delete_time' => 0, 'status' => 0],
            ['relid' => 2, 'type' => 'Immediate', 'reason' => 'soft deleted', 'delete_time' => time(), 'status' => 0],
            ['relid' => 2, 'type' => '', 'reason' => 'invalid', 'delete_time' => 0, 'status' => 0],
            ['relid' => 3, 'type' => 'Endofbilling', 'reason' => 'completed', 'delete_time' => 0, 'status' => 1],
        ]);

        $this->adminRequest('GET', '/admin/host/list')->assertJsonPath('data.pagination.count', 3)
            ->assertJsonPath('data.pagination.pagecount', 30)->assertJsonPath('data.total', '¥45.50');
        $this->adminRequest('GET', '/admin/host/list?pagecount=2&nextduedate=5')->assertJsonCount(2, 'data.list')
            ->assertJsonPath('data.pagination.total_page', 2)->assertJsonPath('data.list.0.id', 3)
            ->assertJsonMissingPath('data.list.0.cancel_list')->assertJsonPath('data.list.1.id', 2)
            ->assertJsonPath('data.list.1.cancel_list.reason', 'latest valid')->assertJsonPath('data.page_total', '¥32.75');
        $this->adminRequest('GET', '/admin/host/list?pagecount=2&page=2')->assertJsonCount(1, 'data.list')
            ->assertJsonPath('data.list.0.id', 1)->assertJsonPath('data.page_total', '¥12.75');

        $search = ['table' => 'Products', 'key' => 'domain', 'value' => 'shared', 'limit' => 2];
        $this->adminRequest('POST', '/admin/searchfornamelist', $search)->assertJsonCount(2, 'data.list')
            ->assertJsonPath('data.pagination.count', 3)->assertJsonPath('data.pagination.pagecount', 2)
            ->assertJsonPath('data.pagination.total_page', 2)->assertJsonPath('data.list.0.id', 3)
            ->assertJsonPath('data.list.1.id', 2)->assertJsonPath('data.list.1.cancel_list.reason', 'latest valid')
            ->assertJsonPath('data.total', '¥45.50')->assertJsonPath('data.page_total', '¥32.75');
        $this->adminRequest('POST', '/admin/searchfornamelist', $search + ['page' => 2])
            ->assertJsonCount(1, 'data.list')->assertJsonPath('data.list.0.id', 1)->assertJsonPath('data.page_total', '¥12.75');
    }

    public function test_client_custom_filters_share_the_count_and_list_predicates(): void
    {
        DB::table('customfields')->insert([
            ['id' => 11, 'type' => 'client', 'fieldname' => 'Region'],
            ['id' => 12, 'type' => 'client', 'fieldname' => 'Contact'],
            ['id' => 13, 'type' => 'product', 'fieldname' => 'Product option'],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 11, 'relid' => 1, 'value' => 'North'],
            ['fieldid' => 11, 'relid' => 2, 'value' => 'North'],
            ['fieldid' => 12, 'relid' => 1, 'value' => 'email'],
            ['fieldid' => 12, 'relid' => 2, 'value' => 'phone'],
            ['fieldid' => 13, 'relid' => 1, 'value' => 'email'],
        ]);
        $this->adminRequest('GET', '/admin/client_list?custom[11]=North&custom[12]=email')
            ->assertJsonPath('total', 1)->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 1);
        $this->adminRequest('GET', '/admin/client_list?custom[11]=North&custom[13]=email')
            ->assertJsonPath('total', 0)->assertJsonCount(0, 'list');
    }

    public function test_host_list_sorts_by_the_display_id_and_keeps_the_requested_currency(): void
    {
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD', 'prefix' => '$', 'default' => 0, 'rate' => 1]);
        DB::table('host')->insert(['id' => 10, 'uid' => 1, 'productid' => 5, 'billingcycle' => 'monthly', 'amount' => 9]);

        $this->adminRequest('GET', '/admin/hostbyuid?uid=1&currency=2&order=hid&sort=asc&limit=1')
            ->assertJsonPath('total', 2)->assertJsonPath('hosts.0.hid', 1)->assertJsonPath('hosts.0.amount', '$12.75');
        $this->adminRequest('GET', '/admin/hostbyuid?uid=1&currency=2&order=hid&sort=desc&limit=1')
            ->assertJsonPath('total', 2)->assertJsonPath('hosts.0.hid', 10);
        $this->adminRequest('GET', '/admin/hostbyuid?uid=1&order=h.hid&sort=asc&limit=1&page=2')
            ->assertJsonPath('total', 2)->assertJsonPath('hosts.0.hid', 10);
    }

    public function test_invoice_amount_bounds_filter_both_lists_and_preserve_zero(): void
    {
        foreach (['product', 'credit_limit'] as $index => $type) {
            foreach ([0, 12.25, 30] as $offset => $amount) {
                DB::table('invoices')->insert([
                    'id' => 10 * $index + $offset + 1, 'uid' => $index + 1, 'type' => $type,
                    'subtotal' => $amount, 'status' => 'Unpaid',
                ]);
            }
        }

        foreach ([
            ['/admin/user_invoice?uid=1&', 'invocies', 0],
            ['/admin/credit_limit/user_invoice?', 'invoices', 10],
        ] as [$url, $rows, $idOffset]) {
            foreach ([
                'subtotal_big=12.25' => [1, 2],
                'subtotal_small=0&subtotal_big=12.25' => [1, 2],
                'subtotal_small=12.25' => [2, 3],
                'subtotal_small=12.25&subtotal_big=20' => [2],
                'subtotal_big=0' => [1],
            ] as $bounds => $ids) {
                $response = $this->adminRequest('GET', $url.$bounds.'&sort=asc')->assertJsonPath('count', count($ids));
                $this->assertSame(array_map(static fn (int $id): int => $id + $idOffset, $ids), array_column($response->json($rows), 'id'));
            }
        }
    }

    public function test_credit_repayment_paid_amount_sorts_before_pagination(): void
    {
        DB::table('invoices')->insert([
            ['id' => 11, 'uid' => 1, 'type' => 'credit_limit', 'status' => 'Paid', 'subtotal' => 100, 'credit_limit_prepayment' => 1],
            ['id' => 12, 'uid' => 1, 'type' => 'credit_limit', 'status' => 'Unpaid', 'subtotal' => 500, 'credit_limit_prepayment' => 0],
            ['id' => 13, 'uid' => 1, 'type' => 'credit_limit', 'status' => 'Paid', 'subtotal' => 12.25, 'credit_limit_prepayment' => 0],
        ]);
        $url = '/admin/credit_limit/user_invoice?order=paid_amount&limit=1';

        $this->adminRequest('GET', $url.'&sort=desc')->assertJsonPath('count', 3)->assertJsonPath('invoices.0.id', 11)
            ->assertJsonPath('invoices.0.paid_amount', 100)->assertJsonPath('invoices.0.payment_status', 'Prepayment');
        $this->adminRequest('GET', $url.'&sort=desc&page=2')->assertJsonPath('invoices.0.id', 13)
            ->assertJsonPath('invoices.0.paid_amount', 12.25);
        $this->adminRequest('GET', $url.'&sort=asc')->assertJsonPath('invoices.0.id', 12)
            ->assertJsonPath('invoices.0.paid_amount', '0.00');
    }

    public function test_server_form_returns_normal_server_groups_under_data(): void
    {
        DB::table('server_groups')->insert([
            ['id' => 3, 'name' => 'General modules', 'type' => 'cpanel', 'system_type' => 'normal'],
            ['id' => 4, 'name' => 'DCIM interfaces', 'type' => 'dcim', 'system_type' => 'dcim'],
        ]);
        $this->adminRequest('GET', '/admin/servers_add')
            ->assertJsonPath('data.groups', [['id' => 3, 'name' => 'General modules', 'type' => 'cpanel']])
            ->assertJsonStructure(['data' => ['modules']]);
    }

    public function test_level_filter_applies_legacy_rules_before_paginating(): void
    {
        $recent = time();
        $window = json_encode(['min' => 0, 'max' => 2, 'day' => 7]);
        DB::table('clients_level_rule')->insert(['id' => 1, 'level_name' => 'Earlier', 'expense' => '{"min":0,"max":15.25}']);
        DB::table('clients_level_rule')->insert([
            'id' => 2, 'level_name' => 'Later', 'expense' => '{"min":0,"max":50.45}', 'buy_num' => '{"min":0,"max":3}',
            'login_times' => '{"min":0,"max":3}', 'last_login_times' => $window,
            'renew_times' => '{"min":0,"max":3}', 'last_renew_times' => $window,
        ]);
        foreach ([1 => 15.25, 2 => 15.26, 3 => 30, 4 => 40] as $client => $paid) {
            DB::table('accounts')->insert(['uid' => $client, 'amount_in' => $paid]);
            DB::table('activity_log')->insert(['uid' => $client, 'type' => 1, 'create_time' => $recent]);
            DB::table('invoices')->insert(['id' => $client, 'uid' => $client, 'status' => 'Paid', 'paid_time' => $recent]);
            DB::table('invoice_items')->insert(['invoice_id' => $client, 'uid' => $client, 'type' => 'renew']);
        }

        $this->adminRequest('GET', '/admin/client_list?level=2&limit=1')->assertJsonPath('total', 2)
            ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 3);
        $this->adminRequest('GET', '/admin/client_list?level=2&limit=1&page=2')->assertJsonPath('total', 2)
            ->assertJsonCount(1, 'list')->assertJsonPath('list.0.id', 2);
        $this->adminRequest('GET', '/admin/client_list?level=999&limit=2')->assertJsonPath('total', 4)->assertJsonCount(2, 'list');
        $this->adminRequest('GET', '/admin/client_list?level=123&limit=2')->assertJsonPath('total', 0)->assertJsonCount(0, 'list');
    }

    public function test_client_amount_order_uses_non_deleted_receipts_and_has_a_stable_tiebreaker(): void
    {
        DB::table('accounts')->insert([
            ['uid' => 2, 'amount_in' => 6.10, 'amount_out' => 5, 'delete_time' => 0],
            ['uid' => 2, 'amount_in' => 3.24, 'amount_out' => 0, 'delete_time' => 0],
            ['uid' => 3, 'amount_in' => 9.34, 'amount_out' => 3, 'delete_time' => 0],
            ['uid' => 4, 'amount_in' => 100, 'amount_out' => 100, 'delete_time' => time()],
        ]);
        $this->adminRequest('GET', '/admin/client_list?order=amount_in&sort=desc&limit=1')
            ->assertJsonPath('list.0.id', 3)->assertJsonPath('list.0.amount_in', 9.34);
        $this->adminRequest('GET', '/admin/client_list?order=amount_in&sort=desc&limit=1&page=2')
            ->assertJsonPath('list.0.id', 2)->assertJsonPath('list.0.amount_in', 9.34);
        $this->adminRequest('GET', '/admin/client_list?order=amount_out&sort=DESC&limit=1')
            ->assertJsonPath('list.0.id', 2);
    }

    public function test_advanced_order_lists_and_commission_share_pages_and_decimal_totals(): void
    {
        DB::table('orders')->insert([
            ['id' => 1, 'uid' => 1, 'amount' => 2.17, 'status' => 'Active', 'create_time' => 100, 'delete_time' => 0],
            ['id' => 2, 'uid' => 2, 'amount' => 3.92, 'status' => 'Active', 'create_time' => 100, 'delete_time' => 0],
            ['id' => 3, 'uid' => 3, 'amount' => 100, 'status' => 'Active', 'create_time' => 100, 'delete_time' => 1],
        ]);

        $search = ['table' => 'Orders', 'key' => 'username', 'value' => 'Sample', 'limit' => 1];
        $this->adminRequest('POST', '/admin/searchfornamelist', $search)->assertJsonPath('count', 2)
            ->assertJsonPath('list.0.id', 2)->assertJsonPath('price_total_page', '3.92')->assertJsonPath('price_total', 6.09);
        $this->adminRequest('POST', '/admin/searchfornamelist', $search + ['flag' => 1])
            ->assertJsonPath('list.0.id', 2)->assertJsonPath('price', '3.92')->assertJsonPath('totalprice', '6.09');
        $this->adminRequest('POST', '/admin/searchfornamelist', $search + ['page' => 2])->assertJsonPath('list.0.id', 1);
        $this->adminRequest('POST', '/admin/searchfornamelist', $search + ['flag' => 1, 'page' => 2])
            ->assertJsonPath('list.0.id', 1)->assertJsonPath('price', '2.17')->assertJsonPath('totalprice', '6.09');
    }

    private function adminRequest(string $method, string $url, array $input = [])
    {
        Route::getRoutes()->match(Request::create($url, $method))->flushController();

        return $this->withSession(['ADMIN_ID' => 1, 'token' => 'list-pagination', 'AUTH_ROLE_IDS_1' => '1'])
            ->json($method, $url, $input)->assertOk()->assertJsonPath('status', 200);
    }
}
