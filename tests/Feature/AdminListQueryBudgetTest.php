<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class AdminListQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Tests\Support\RenderedViewData::observe();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'zjmf.admin_prefix' => 'admin']);

        $this->createProductEditTables([
            'accounts', 'api_user_product', 'auth_rule', 'cancel_requests', 'certifi_company',
            'certifi_log', 'certifi_person', 'client_groups', 'clients', 'clients_level_rule',
            'configuration', 'credit', 'currencies', 'customfields', 'customfieldsvalues', 'host', 'host_config_options',
            'hook_plugin', 'invoices', 'invoice_items', 'orders', 'plugin', 'pricing', 'products',
            'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'product_groups', 'product_upgrade_products', 'role', 'role_user', 'sale_ladder', 'sale_products', 'sales_product_groups', 'servers', 'ticket',
            'ticket_department', 'ticket_department_admin', 'ticket_reply', 'ticket_status',
            'upgrades', 'user', 'user_token', 'wechat_user',
        ]);
        Schema::create('options', function (Blueprint $table): void {
            $table->id();
            $table->string('option_name');
            $table->text('option_value');
            $table->integer('autoload')->default(1);
        });

        DB::table('user')->insert([
            ['id' => 1, 'user_login' => 'admin', 'user_nickname' => 'Sales', 'is_sale' => 1, 'user_status' => 1, 'last_login_time' => time()],
        ]);
        DB::table('role')->insertOrIgnore(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('user_token')->insert(['user_id' => 1, 'device_type' => 'web', 'token' => 'list-query-budget', 'expire_time' => time() + 3600]);
        DB::table('configuration')->insert([
            ['setting' => 'per_page_limit', 'value' => '20'],
            ['setting' => 'language', 'value' => 'CN'],
            ['setting' => 'cancellation_time', 'value' => '1'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert(['id' => 5, 'name' => 'Query Fixture', 'gid' => 1, 'type' => 'other', 'api_type' => 'normal', 'host' => '{}', 'password' => '{}', 'pay_type' => '{"pay_type":"free"}']);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Query Group']);
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Support']);
        DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 3]);
        DB::table('ticket_status')->insert([
            ['id' => 2, 'title' => 'Replied', 'color' => '#f00'],
            ['id' => 3, 'title' => 'Inbound', 'color' => '#0f0'],
        ]);

        for ($id = 1; $id <= 20; $id++) {
            if ($id > 1) {
                DB::table('product_groups')->insert(['id' => $id, 'name' => 'Query Group '.$id, 'order' => $id]);
                DB::table('products')->insert([
                    'id' => $id + 100, 'gid' => $id, 'name' => 'Catalog '.$id, 'type' => 'other', 'api_type' => 'normal',
                ]);
            }
            DB::table('clients')->insert([
                'id' => $id, 'username' => 'Client '.$id, 'currency' => 1, 'sale_id' => 1, 'status' => 1,
            ]);
            DB::table('certifi_company')->insert(['auth_user_id' => $id, 'status' => 1]);
            DB::table('certifi_person')->insert(['auth_user_id' => $id, 'status' => 1]);
            DB::table('invoices')->insert([
                'id' => $id, 'uid' => $id, 'status' => 'Paid', 'type' => 'product',
                'subtotal' => 12.5, 'total' => 12.5, 'use_credit_limit' => 1,
            ]);
            DB::table('orders')->insert([
                'id' => $id, 'ordernum' => $id, 'uid' => $id, 'invoiceid' => $id,
                'amount' => 12.5, 'status' => 'Active', 'create_time' => 1700000000 + $id,
            ]);
            DB::table('host')->insert([
                'id' => $id, 'uid' => $id, 'orderid' => $id, 'productid' => 5,
                'billingcycle' => 'monthly', 'domainstatus' => 'Active', 'amount' => 12.5,
                'firstpaymentamount' => 15.5, 'assignedips' => '', 'suspendreason' => 'other-',
            ]);
            DB::table('ticket')->insert([
                'id' => $id, 'tid' => 1000 + $id, 'uid' => $id, 'dptid' => 3, 'status' => 3,
                'title' => 'Ticket &amp; '.$id, 'is_receive' => 1, 'last_reply_time' => 1700000000 + $id,
            ]);
            DB::table('ticket_reply')->insert([
                'tid' => $id, 'is_receive' => 1, 'source' => 0, 'create_time' => 1700000000 + $id,
            ]);
        }

        DB::table('ticket_reply')->insert(['tid' => 20, 'is_receive' => 1, 'source' => 1, 'create_time' => 100]);
        DB::table('upgrades')->insert([
            ['id' => 1, 'order_id' => 20, 'relid' => 19],
            ['id' => 2, 'order_id' => 20, 'relid' => 20],
        ]);
        DB::table('accounts')->insert([
            ['uid' => 20, 'amount_in' => 1.25, 'amount_out' => 0.5, 'delete_time' => 0],
            ['uid' => 20, 'amount_in' => 3.10, 'amount_out' => 1.25, 'delete_time' => 0],
            ['uid' => 20, 'amount_in' => 500, 'amount_out' => 100, 'delete_time' => 1],
        ]);
        DB::table('api_user_product')->insert([
            ['uid' => 20, 'pid' => 5, 'qty' => 1, 'ontrial' => 0],
            ['uid' => 20, 'pid' => 5, 'ontrial' => 1, 'qty' => 0],
            ['uid' => 20, 'pid' => 19, 'qty' => 0, 'ontrial' => 0],
        ]);
        DB::table('invoices')->insert(['id' => 21, 'uid' => 20, 'status' => 'Unpaid', 'type' => 'credit_limit', 'total' => 6.25, 'subtotal' => 6.25]);
        DB::table('invoice_items')->insert(['invoice_id' => 20, 'description' => 'Matching line item']);
    }

    public static function routes(): iterable
    {
        yield 'tickets' => ['/admin/list_ticket?limit=20', 15, ['ticket_reply' => 1]];
        yield 'filtered orders' => ['/admin/order/search?limit=20&pay_status=&product_name=Query%20Fixture', 15, ['host' => 1, 'products' => 0]];
        yield 'orders' => ['/admin/order/search?limit=20&pay_status=', 15, ['host' => 1]];
        yield 'filtered invoices' => ['/admin/invoice/index?limit=20&lineitem_desc=Matching', 14, ['invoices' => 2, 'invoice_items' => 0]];
        yield 'invoices' => ['/admin/invoice/index?limit=20', 14, ['invoices' => 2]];
        yield 'clients' => ['/admin/client_list?limit=20', 20, ['accounts' => 1, 'host' => 1, 'invoices' => 1, 'api_user_product' => 1]];
        yield 'services' => ['/admin/host/list?pagecount=20&page=1&uid=&name=&product_type=&server=&product=&payment=&billingcycle=&domainstatus=&domain=&ip=&start_time=', 14, ['host' => 3]];
        yield 'product groups' => ['/admin/clients_services/productlist', 12, ['product_groups' => 1, 'products' => 1]];
        yield 'service details' => ['/admin/clients_services?uid=1&hostselect=1', 35, ['products' => 3]];
        yield 'order page' => ['/admin/orders', 33, ['sale_ladder' => 2]];
        yield 'invoice page' => ['/admin/invoices', 20, ['invoices' => 2]];
        yield 'client page' => ['/admin/clients', 20, ['accounts' => 1, 'host' => 1, 'invoices' => 1, 'api_user_product' => 1]];
    }

    #[DataProvider('routes')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_list_query_budget(string $url, int $budget, array $queriesByTable): void
    {
        if ($url === '/admin/orders') {
            $_GET = array_fill_keys(['type', 'limit', 'order', 'sort', 'id', 'username', 'sale_id', 'start_time', 'endTime', 'status', 'amount', 'pay_status'], '');
            $_GET['page'] = '1';
            $_GET['startTime'] = '0';
        }

        if (in_array($url, ['/admin/orders', '/admin/invoices', '/admin/clients'], true)) {
            $directory = sys_get_temp_dir().'/admin-list-view-'.bin2hex(random_bytes(8));
            \Illuminate\Support\Facades\File::ensureDirectoryExists($directory.'/admin');
            $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($directory));
            file_put_contents($directory.'/admin/'.basename($url).'.blade.php', '<p>List fixture</p>');
            view()->getFinder()->prependLocation($directory);
        }

        DB::enableQueryLog();
        $response = $this->adminGet($url);
        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual($budget, count($queries), implode("\n", array_column($queries, 'query')));
        foreach ($queriesByTable as $table => $expectedQueries) {
            $this->assertSame($expectedQueries, $this->queryCount($table), $table);
        }

        if (str_contains($response->headers->get('Content-Type', ''), 'json')) {
            $response->assertJsonPath('status', 200);
            $this->assertListResult($url, $response);
            return;
        }

        // Legacy view routes prepare template data even when only plugin themes are installed.
        $templateData = \Tests\Support\RenderedViewData::first();
        match ($url) {
            '/admin/orders' => $this->assertCount(10, $templateData['datalist']),
            '/admin/invoices' => $this->assertSame(21, $templateData['total']),
            '/admin/clients' => $this->assertCount(10, $templateData['data']),
        };
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_admin_ticket_dictionary_is_shared_and_invalidated_on_write(): void
    {
        DB::enableQueryLog();
        $url = '/admin/list_ticket?limit=20';
        $this->adminGet($url)->assertJsonPath('data.ticket_status.1.title', 'Inbound');
        $this->assertSame(1, $this->queryCount('ticket_status'));

        DB::flushQueryLog();
        $this->adminGet($url)->assertJsonPath('data.ticket_status.1.title', 'Inbound');
        $this->assertSame(0, $this->queryCount('ticket_status'));

        DB::table('ticket_status')->where('id', 3)->update(['title' => 'Changed']);
        DB::flushQueryLog();
        $this->adminGet($url)->assertJsonPath('data.ticket_status.1.title', 'Changed');
        $this->assertSame(1, $this->queryCount('ticket_status'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_client_ticket_list_uses_one_statistics_query_and_latest_reply_time(): void
    {
        DB::table('ticket')->whereBetween('id', [1, 20])->update(['uid' => 1, 'create_time' => time()]);
        DB::table('ticket_reply')->where('tid', 1)->delete();
        DB::enableQueryLog();

        $response = $this->adminGet('/admin/client_ticket?uid=1&page=1&limit=20');
        $response->assertJsonPath('status', 200)->assertJsonPath('data.meta.total', 20)
            ->assertJsonPath('data.opened_this_month', 20)->assertJsonPath('data.opened_last_month', 0)
            ->assertJsonPath('data.ticket_data.0.last_replay', friend_date(1700000020))
            ->assertJsonPath('data.ticket_data.19.last_replay', '未回复');
        $this->assertSame(2, $this->queryCount('ticket'));
        $this->assertSame(1, $this->queryCount('ticket_reply'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_batch_client_totals_respect_the_current_sales_scope(): void
    {
        DB::table('user')->insert([
            'id' => 2, 'user_login' => 'seller', 'user_nickname' => 'Scoped Seller', 'is_sale' => 1,
            'user_status' => 1, 'only_mine' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 2]);
        DB::table('user_token')->insert(['user_id' => 2, 'device_type' => 'web', 'token' => 'scoped-sales-token', 'expire_time' => time() + 3600]);
        DB::table('clients')->where('id', 1)->update(['sale_id' => 2]);

        $url = '/admin/client_list?limit=20';
        $this->adminGet($url)->assertJsonCount(20, 'list');
        DB::enableQueryLog();
        $response = $this->adminGet($url, ['ADMIN_ID' => 2, 'token' => 'scoped-sales-token', 'AUTH_ROLE_IDS_2' => '1']);
        $response->assertJsonPath('status', 200)->assertJsonPath('total', 1)->assertJsonCount(1, 'list')
            ->assertJsonPath('list.0.id', 1)->assertJsonPath('list.0.sale', 'Scoped Seller')
            ->assertJsonPath('list.0.amount_in', 0)->assertJsonPath('list.0.credit_limit_used', 12.5);

        foreach (['accounts', 'host', 'invoices', 'api_user_product'] as $table) {
            $this->assertSame(1, $this->queryCount($table), $table);
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_client_list_preserves_closed_status_and_its_label(): void
    {
        DB::table('clients')->where('id', 20)->update(['status' => 2]);
        $this->adminGet('/admin/client_list?limit=20')->assertJsonPath('status', 200)
            ->assertJsonPath('list.0.id', 20)->assertJsonPath('list.0.status', 2)->assertJsonPath('list.0.client_status', '关闭');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_client_list_aggregates_balances_for_the_current_page(): void
    {
        DB::table('clients')->where('id', '>', 1)->update(['sale_id' => 0]);
        DB::enableQueryLog();

        $response = $this->adminGet('/admin/client_list_resource?limit=20');
        $response->assertJsonPath('status', 200)->assertJsonPath('total', 19)->assertJsonCount(19, 'list')
            ->assertJsonPath('list.0.id', 20)->assertJsonPath('list.0.amount_in', 4.35)
            ->assertJsonPath('list.18.id', 2)->assertJsonPath('list.18.amount_in', 0);
        $this->assertSame(1, $this->queryCount('accounts'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_order_and_invoice_associations_use_the_active_table_prefix(): void
    {
        $connection = DB::connection();
        $schema = $connection->getDriverName() === 'sqlite' ? 'main' : $connection->getDatabaseName();
        foreach (Schema::getTableListing($schema, schemaQualified: false) as $table) {
            Schema::rename($table, 'fixture_'.$table);
        }
        $connection->setTablePrefix('fixture_');

        $this->adminGet('/admin/order/search?limit=20&pay_status=&order=id&product_name=Query%20Fixture')
            ->assertJsonPath('status', 200)->assertJsonPath('list.0.hosts.0.hostid', 20)
            ->assertJsonPath('list.0.hosts.1.hostid', 19);
        $this->adminGet('/admin/invoice/index?limit=20&lineitem_desc=Matching')
            ->assertJsonPath('status', 200)->assertJsonPath('data.0.id', 20)
            ->assertJsonPath('page.total', 1);
    }

    private function assertListResult(string $url, TestResponse $response): void
    {
        $path = parse_url($url, PHP_URL_PATH);
        // MySQL preserves the DECIMAL scale when legacy responses concatenate currency symbols.
        $fraction = DB::connection()->getDriverName() === 'mysql' ? '50' : '5';
        if ($path === '/admin/list_ticket') {
            $response->assertJsonCount(20, 'data.list')->assertJsonPath('data.sum', 20)
                ->assertJsonPath('data.list.0.title', 'Ticket & 20')->assertJsonMissingPath('data.list.0.deliver_status')
                ->assertJsonPath('data.list.1.deliver_status', 1)->assertJsonPath('data.list.1.deliver_status_title', '下游已回复');
        } elseif ($path === '/admin/order/search') {
            $response->assertJsonPath('count', 20)->assertJsonPath('price_total_page', '250.00');
            $rows = $response->json('list');
            $this->assertCount(20, $rows);
            $orders = array_column($rows, null, 'id');
            $this->assertSame([20, 19], array_column($orders[20]['hosts'], 'hostid'));
            $this->assertSame(['upgrade', 'upgrade'], array_column($orders[20]['hosts'], 'invoice_type'));
            $this->assertSame(["¥15.{$fraction}元", "¥15.{$fraction}元"], array_column($orders[20]['hosts'], 'firstpaymentamount'));
            $this->assertSame('', $orders[19]['hosts'][0]['invoice_type']);
        } elseif ($path === '/admin/invoice/index') {
            $filtered = str_contains($url, 'lineitem_desc=');
            $response->assertJsonPath('page.total', $filtered ? 1 : 21)
                ->assertJsonPath('totalprice', $filtered ? '12.50' : '256.25')
                ->assertJsonPath('data.0.subtotal', $filtered ? "¥12.{$fraction}元" : '¥6.25元');
        } elseif ($path === '/admin/client_list') {
            $response->assertJsonCount(20, 'list')->assertJsonPath('list.0.id', 20)
                ->assertJsonPath('list.0.amount_in', 4.35)->assertJsonPath('list.0.amount_out', 1.75)
                ->assertJsonPath('list.0.host_total', '1(1)')->assertJsonPath('list.0.free_products', 2)
                ->assertJsonPath('list.0.amount_to_be_settled', 12.5)->assertJsonPath('list.0.credit_limit_used', 18.75);
        } elseif ($path === '/admin/host/list') {
            $response->assertJsonCount(20, 'data.list')->assertJsonPath('data.total', '¥250.00元')
                ->assertJsonPath('data.list.0.amount', "¥12.{$fraction}元")->assertJsonPath('data.list.0.assignedips', []);
        } elseif ($path === '/admin/clients_services/productlist') {
            $response->assertJsonCount(20, 'data.product_list')->assertJsonPath('data.product_list.0.product.0.id', 5)
                ->assertJsonPath('data.product_list.19.product.0.id', 120)->assertJsonMissingPath('data.product_list.0.product.0.gid');
        } elseif ($path === '/admin/clients_services') {
            $response->assertJsonPath('data.hostid', 1)->assertJsonPath('data.product.name', 'Query Fixture')
                ->assertJsonPath('data.product.api_type', 'normal')->assertJsonPath('data.host_data.assignedips', ['']);
        }
    }

    private function adminGet(string $url, array $session = []): TestResponse
    {
        Route::getRoutes()->match(Request::create($url))->flushController();
        return $this->withSession($session ?: ['ADMIN_ID' => 1, 'token' => 'list-query-budget', 'AUTH_ROLE_IDS_1' => '1'])
            ->withoutExceptionHandling()->getJson($url)->assertOk();
    }

    private function queryCount(string $table): int
    {
        return count(array_filter(DB::getQueryLog(), static fn (array $query): bool =>
            preg_match('/^select\b.*?\bfrom\s+[`"]?([a-z0-9_]+)/i', $query['query'], $match) === 1
            && $match[1] === $table));
    }
}
