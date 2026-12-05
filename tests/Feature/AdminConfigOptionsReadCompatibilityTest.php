<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConfigOptionsController;
use App\Services\ProductOptions\Admin\GroupCatalogue;
use App\Support\ThinkCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionProperty;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminConfigOptionsReadCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tables = ['configuration', 'user', 'products', 'product_groups', 'product_config_groups',
            'product_config_links', 'product_config_options', 'product_config_options_sub', 'pricing', 'currencies'];
        $this->createProductEditTables($tables);
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        DB::connection()->getPdo()->sqliteCreateFunction('concat', static fn (...$parts) => in_array(null, $parts, true) ? null : implode('', $parts));
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('product_groups')->insert(['id' => 2, 'name' => 'Product group', 'type' => 1]);
        DB::table('products')->insert(['id' => 7, 'gid' => 2, 'name' => 'Product', 'type' => 'other', 'pay_type' => '{"pay_type":"onetime"}']);
        DB::table('product_config_groups')->insert(['id' => 11, 'name' => 'Group &amp; detail', 'description' => 'Description', 'global' => 1]);
        DB::table('product_config_links')->insert(['gid' => 11, 'pid' => 7]);
    }

    public function test_group_forms_keep_collections_decoding_and_existing_product_labels(): void
    {
        DB::table('product_config_options')->insert([
            ['id' => 31, 'gid' => 11, 'option_name' => 'Root', 'linkage_pid' => 0, 'linkage_top_pid' => 0],
            ['id' => 32, 'gid' => 11, 'option_name' => 'Child', 'linkage_pid' => 31, 'linkage_top_pid' => 31],
        ]);
        $queries = app(GroupCatalogue::class);
        DB::enableQueryLog();

        $created = $queries->createGroups(['type' => 1]);
        $edited = $queries->editGroups(['gid' => 11, 'type' => 1]);
        $duplicated = $queries->duplicateGroups();
        $listed = $queries->groupsList(['keywords' => 'Group']);

        $this->assertInstanceOf(ThinkCollection::class, $created['products']);
        $this->assertSame('Product group：Product', $created['products'][0]['link']);
        $this->assertSame('Group & detail', $edited['group']['name']);
        $this->assertInstanceOf(ThinkCollection::class, $edited['options']);
        $this->assertSame([31], array_column($edited['options']->toArray(), 'id'));
        $this->assertSame([['pid' => 7]], $edited['pid']->toArray());
        $this->assertInstanceOf(ThinkCollection::class, $duplicated['groups']);
        $this->assertSame('Group &amp; detail--Description', $duplicated['groups'][0]['links']);
        $this->assertStringContainsString('#/edit-product?id=7', $listed['list'][0]['products']);
        $this->assertArrayNotHasKey('dcim', $listed['type']);
        $this->assertArrayNotHasKey('dcimcloud', $queries->searchPage()['type']);
        $this->assertReadsOnly();
    }

    public function test_option_form_keeps_selected_price_columns_and_the_protected_linkage_override(): void
    {
        DB::table('product_config_options')->insert(['id' => 31, 'gid' => 11, 'option_name' => 'Enabled', 'option_type' => 3]);
        DB::table('product_config_options_sub')->insert([
            ['id' => 91, 'config_id' => 31, 'option_name' => 'Later', 'sort_order' => 2],
            ['id' => 92, 'config_id' => 31, 'option_name' => 'First', 'sort_order' => 1],
        ]);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 92, 'currency' => 1, 'osetupfee' => 2, 'onetime' => 8]);
        $controller = $this->controller(['cid' => 31, 'pid' => 7, 'sub_id' => 91]);
        DB::enableQueryLog();

        $result = $controller->editConfig()->getData(true);

        $this->assertSame(200, $result['status']);
        $this->assertSame([['cid' => 31, 'sub_id' => 0]], $controller->linkageCalls);
        $this->assertSame(['override' => 31], $result['link_age_list']);
        $this->assertSame([92], array_column($result['suboptions'], 'id'));
        $this->assertSame(['code', 'currency', 'osetupfee', 'onetime'], array_keys($result['suboptions'][0]['child'][0]));
        $this->assertEquals(8, $result['suboptions'][0]['child'][0]['onetime']);
        $this->assertSame([], $result['suboptions'][0]['cost']);
        $this->assertSame('onetime', $result['pay_type']);
        $this->assertSame('other', $result['products_type']);
        $this->assertReadsOnly();
    }

    public function test_invalid_edit_reference_returns_before_resetting_the_shared_request(): void
    {
        $controller = $this->controller(['cid' => '', 'sub_id' => 91]);
        $this->assertSame(400, $controller->editConfig()->getData(true)['status']);
        $this->assertSame([], $controller->linkageCalls);
        $this->assertSame(91, $controller->currentSubId());

        $page = $this->controller(['gid' => 11])->addOptionsPage()->getData(true);
        $this->assertSame('', $page['data']['paytype']);
        $this->assertSame('', $page['data']['pay_ontrial_status']);
        $this->assertSame([], $page['data']['cycle']);
    }

    private function controller(array $params): ConfigOptionsController
    {
        $request = Request::create('/admin/options/edit_config/31', 'GET', $params);
        $this->app->instance('request', $request);
        $controller = new class extends ConfigOptionsController
        {
            public array $linkageCalls = [];

            public function __construct() {}

            protected function getLinkAgeList($cid)
            {
                $this->linkageCalls[] = ['cid' => $cid, 'sub_id' => $this->request->sub_id];
                return ['override' => $cid];
            }

            public function currentSubId()
            {
                return $this->request->sub_id;
            }
        };
        (new ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request($request));
        return $controller;
    }

    private function assertReadsOnly(): void
    {
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
        }
    }
}
