<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostListQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() === 'mysql') {
            // This legacy navigation fixture deliberately uses the reserved zero ID.
            DB::statement("SET SESSION sql_mode = CONCAT_WS(',', @@SESSION.sql_mode, 'NO_AUTO_VALUE_ON_ZERO')");
        }

        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'plugin', 'hook_plugin', 'host', 'products', 'product_groups',
            'orders', 'cancel_requests', 'dcim_servers', 'nav_group', 'menu_active', 'menus', 'nav', 'certssl_orderinfo',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'product_config_links',
            'product_config_groups', 'product_config_options_links', 'pricing', 'customfields', 'customfieldsvalues',
            'downloads', 'product_downloads', 'servers',
        ]);
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'host-query-budget'],
            ['setting' => 'clientarea_default_themes', 'value' => 'default'],
            ['setting' => 'second_verify_action_home', 'value' => ''],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'currency' => 1],
            ['id' => 8, 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1]);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Cloud']);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert([
            'id' => 1,
            'nav_list' => json_encode([['id' => 0, 'templatePage' => 'service', 'relid' => '21,22']]),
        ]);
        DB::table('nav')->insert(['id' => 0, 'url' => 'service', 'nav_type' => 2, 'plugin' => '']);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Servers']);
        DB::table('products')->insert([
            ['id' => 21, 'name' => 'Cloud node', 'type' => 'other', 'api_type' => 'normal', 'gid' => 1, 'groupid' => 1, 'pay_type' => '{"pay_type":"recurring"}'],
            ['id' => 22, 'name' => 'Certificate', 'type' => 'ssl', 'api_type' => 'normal', 'gid' => 1, 'groupid' => 1, 'pay_type' => '{"pay_type":"recurring"}'],
        ]);
        DB::table('dcim_servers')->insert(['serverid' => 31, 'auth' => '{"on":"on"}']);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['gid' => 1, 'pid' => 21]);
        DB::table('product_config_options')->insert([
            ['id' => 41, 'gid' => 1, 'option_name' => 'memory|Memory^GB'],
            ['id' => 42, 'gid' => 1, 'option_name' => 'cpu|CPU^Cores'],
        ]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 51, 'config_id' => 41, 'option_name' => '4|4 GB'],
            ['id' => 52, 'config_id' => 42, 'option_name' => '2|2 cores'],
        ]);
        DB::table('product_config_groups')->insert(['id' => 2]);
        DB::table('product_config_links')->insert(['gid' => 2, 'pid' => 21]);
        for ($id = 101; $id <= 118; $id++) {
            DB::table('product_config_options')->insert([
                'id' => $id, 'gid' => 2, 'option_name' => 'feature-'.$id.'|Feature '.$id,
            ]);
            DB::table('product_config_options_sub')->insert([
                'id' => $id + 100, 'config_id' => $id, 'option_name' => 'default|Default '.$id,
            ]);
        }
        for ($id = 1; $id <= 21; $id++) {
            $uid = $id === 21 ? 8 : 7;
            DB::table('host')->insert([
                'id' => $id, 'uid' => $uid, 'productid' => $id === 2 ? 22 : 21, 'orderid' => $id, 'regdate' => $id,
                'serverid' => 31, 'billingcycle' => 'monthly', 'domainstatus' => 'Active',
                'domain' => 'node-'.$id, 'remark' => 'Test &amp; Demo', 'username' => 'root', 'suspendreason' => 'other-maintenance',
                'assignedips' => '192.0.2.10,192.0.2.11', 'firstpaymentamount' => 9, 'amount' => 7,
            ]);
            DB::table('orders')->insert(['id' => $id, 'uid' => $uid, 'invoiceid' => 100 + $id]);
            DB::table('host_config_options')->insert([
                ['relid' => $id, 'configid' => 41, 'optionid' => 51],
                ['relid' => $id, 'configid' => 42, 'optionid' => 52],
            ]);
        }
        DB::table('cancel_requests')->insert([
            ['relid' => 1, 'type' => 'Immediate', 'reason' => 'Migration'],
            ['relid' => 1, 'type' => 'Endofbilling', 'reason' => 'Duplicate legacy row'],
            ['relid' => 21, 'type' => 'Endofbilling', 'reason' => 'Other customer'],
        ]);
        DB::table('certssl_orderinfo')->insert([
            'hostid' => 2, 'domainNames' => "example.test\nexample.org\n", 'used_domainNames' => 'example.test',
        ]);
        for ($id = 61; $id <= 80; $id++) {
            DB::table('customfields')->insert([
                'id' => $id, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Field '.$id, 'adminonly' => $id === 80 ? 1 : 0,
            ]);
            if ($id !== 79) {
                DB::table('customfieldsvalues')->insert(['fieldid' => $id, 'relid' => 1, 'value' => 'Value '.$id]);
            }
        }
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 61, 'relid' => 1, 'value' => 'Duplicate legacy value'],
            ['fieldid' => 79, 'relid' => 21, 'value' => 'Other customer'],
        ]);
    }

    public static function listRoutes(): iterable
    {
        yield 'Home' => ['/host/list', 'list', 16];
        yield 'OpenAPI hosts' => ['/openapi/hosts', 'host', 14];
        yield 'OpenAPI products' => ['/openapi/products/cates/0', 'list', 16];
    }

    #[DataProvider('listRoutes')]
    public function test_host_list_query_count_does_not_grow_with_page_size(string $route, string $key, int $budget): void
    {
        $headers = $this->headers();
        [$smallCount, $small] = $this->measure($route.'?page=1&limit=1&orderby=regdate&sort=asc&cate=0&cate_id=0&keywords=', $headers);
        [$pageCount, $page, $queries] = $this->measure($route.'?page=1&limit=20&orderby=regdate&sort=asc&cate=0&cate_id=0&keywords=', $headers);
        $rows = $page['data'][$key];

        $this->assertSame(range(1, 20), array_column($rows, 'id'));
        $this->assertSame($small['data'][$key][0], $rows[0]);
        $this->assertSame(20, $page['data'][$route === '/host/list' ? 'sum' : 'total']);
        $this->assertSame(1, $this->countReads($queries, 'cancel_requests'));
        $this->assertSame('Migration', $rows[0]['host_cancel']['reason']);
        $this->assertSame($route === '/openapi/hosts' ? 'Immediate' : '立即停用', $rows[0]['host_cancel']['type']);
        $this->assertSame($route === '/host/list' ? '' : [], $rows[1]['host_cancel']);
        if ($route === '/openapi/hosts') {
            $this->assertSame('Test & Demo', $rows[0]['remark']);
            $this->assertArrayNotHasKey('options', $rows[0]);
        } else {
            $this->assertSame('Test & Demo', $rows[0]['notes']);
            $this->assertSame(101, $rows[0]['invoice_id']);
            $this->assertSame('4 GB', $rows[0]['memory']);
            $this->assertSame('2 cores', $rows[0]['cpu']);
            $this->assertSame(['Memory' => '4 GB', 'CPU' => '2 cores'], $rows[0]['options']);
            $this->assertSame(['example.test', 'example.org'], $rows[1]['domainNames_arr']);
            foreach (['certssl_orderinfo', 'host_config_options', 'orders'] as $table) {
                $this->assertSame(1, $this->countReads($queries, $table));
            }
        }
        $this->assertLessThanOrEqual($smallCount + 1, $pageCount);
        $this->assertLessThanOrEqual($budget, $pageCount);
        $this->getJson($route, $headers)->assertOk()->assertJsonPath('data.'.$key.'.0.id', 20);
    }

    public static function detailRoutes(): iterable
    {
        yield 'Home' => ['/host/details?host_id=1', 'data.custom_field_data', 'fieldname', 'data.config_options', 24];
        yield 'OpenAPI hosts' => ['/openapi/hosts/1', 'data.host.custom_field', 'name', 'data.host.config_option', 18];
        yield 'OpenAPI products' => ['/openapi/products/1', 'data.custom_field_data', 'fieldname', 'data.config_options', 18];
    }

    #[DataProvider('detailRoutes')]
    public function test_details_batch_options_and_fields_without_cross_host_values(
        string $route,
        string $fieldKey,
        string $nameKey,
        string $optionKey,
        int $budget,
    ): void {
        [$queryCount, $body, $queries] = $this->measure($route, $this->headers());
        $fields = data_get($body, $fieldKey);

        $this->assertCount(19, $fields);
        $this->assertSame(['id' => 61, $nameKey => 'Field 61', 'value' => 'Value 61'], $fields[0]);
        $this->assertSame(['id' => 79, $nameKey => 'Field 79', 'value' => ''], $fields[18]);
        $options = data_get($body, $optionKey);
        $valueKey = $nameKey === 'name' ? 'value' : 'sub_name';
        $this->assertCount(20, $options);
        $this->assertSame('4 GB', $options[0][$valueKey]);
        $this->assertSame('Default 118', $options[19][$valueKey]);
        $this->assertSame(1, $this->countReads($queries, 'customfieldsvalues'));
        $this->assertSame(1, $this->countReads($queries, 'product_config_options_sub'));
        $metadata = DB::connection()->getDriverName() === 'mysql'
            ? array_filter($queries, static fn (array $query): bool => preg_match('/\bfrom\s+information_schema\.columns\b/i', $query['query']) === 1)
            : array_filter($queries, static fn (array $query): bool => str_contains($query['query'], 'pragma_table_xinfo'));
        $this->assertCount(2, $metadata);
        $this->assertLessThanOrEqual($budget, $queryCount);
    }

    public function test_product_summary_keeps_legacy_fields_for_deleted_orders_and_orphaned_selections(): void
    {
        DB::table('orders')->where('id', 1)->delete();
        DB::table('host_config_options')->where('relid', 1)->where('configid', 42)->delete();
        DB::table('host_config_options')->where('relid', 1)->update(['optionid' => 999]);

        foreach (['/host/list', '/openapi/products/cates/0'] as $route) {
            $this->getJson($route.'?limit=1&sort=asc', $this->headers())
                ->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.list.0.id', 1)
                ->assertJsonPath('data.list.0.invoice_id', null)
                ->assertJsonPath('data.list.0.memory', '')
                ->assertJsonPath('data.list.0.options', ['os' => '', 'Memory' => '', 'DiskSpace' => '', 'CPU' => '']);
        }
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'query-budget'])];
    }

    private function measure(string $path, array $headers): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->getJson($path, $headers)->assertOk()->assertJsonPath('status', 200);
            $queries = DB::getQueryLog();

            return [count($queries), $response->json(), $queries];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function countReads(array $queries, string $table): int
    {
        return count(array_filter($queries, static fn (array $query): bool =>
            preg_match('/^select\b.*\bfrom\s+["`]?'.$table.'\b/is', $query['query']) === 1));
    }
}
