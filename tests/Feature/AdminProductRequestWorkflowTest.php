<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\AdminProductEditFixtures;
use Tests\TestCase;

final class AdminProductRequestWorkflowTest extends TestCase
{
    use AdminProductEditFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminProductEdit();
        $this->createProductEditTables(['product_first_groups', 'host']);
    }

    public function test_product_list_keeps_group_order_and_host_counts_in_a_fixed_query_budget(): void
    {
        for ($id = 1; $id <= 8; $id++) {
            DB::table('product_first_groups')->insert(['id' => $id, 'name' => 'Category '.$id, 'order' => 9 - $id]);
            DB::table('product_groups')->insert(['id' => 10 + $id, 'gid' => $id, 'name' => 'Group '.$id, 'order' => 1]);
            $this->seedEditProduct(20 + $id, overrides: ['gid' => 10 + $id, 'name' => 'Needle '.$id]);
        }
        DB::table('host')->insert([
            ['productid' => 28, 'domainstatus' => 'Active'],
            ['productid' => 28, 'domainstatus' => 'Suspended'],
        ]);

        DB::enableQueryLog();
        $response = $this->asProductEditor()->getJson('/admin/product_list_page?keywords=Needle')
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('total', 8);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(range(8, 1), array_column($response->json('data'), 'id'));
        $this->assertSame([
            'count' => 2,
            'id' => 28,
            'name' => 'Needle 8',
            'gid' => 18,
            'type' => 'other',
            'type_zh' => config('product_type.other'),
            'pay_type' => config('product_paytype.free'),
            'qty' => 0,
            'auto_setup' => '',
            'hidden' => 0,
            'api_name' => null,
            'zjmf_api_id' => 0,
            'stock_control' => 0,
            'count_active' => 1,
        ], $response->json('data.0.groups.0.products.0'));
        $response->assertJsonPath('data.1.groups.0.products.0.count', 0)
            ->assertJsonPath('data.1.groups.0.products.0.count_active', 0);

        $catalogQueries = array_filter(array_column($queries, 'query'), static fn (string $query): bool => preg_match(
            '/\b(?:product_first_groups|product_groups|products|host)\b/',
            $query,
        ) === 1);
        $this->assertCount(3, $catalogQueries);
    }

    public function test_native_product_requests_preserve_first_error_and_json_metadata(): void
    {
        $this->asProductEditor();
        $this->assertProductError($this->postJson('/admin/create_product', ['gid' => -1]), 406,
            lang('PRODUCT_TYPE_CANNOT_BE_EMPTY'), 'create');
        $this->assertProductError($this->postJson('/admin/create_product', ['type' => 'other', 'gid' => '1.2']), 406,
            lang('PRODUCT_GROUP_MUST_BE_A_NUMBER'), 'create');
        $this->assertProductError($this->postJson('/admin/edit_product', ['id' => 'bad']), 406,
            lang('THERE_MUST_BE_A_VALID_PERIOD'), 'edit');
        $this->assertProductError($this->postJson('/admin/edit_product', $this->editProductPayload(['gid' => 99])), 406,
            '该产品组未找到', 'edit');
        $this->assertProductError($this->postJson('/admin/product_manage_downloads', ['id' => 4, 'adddl' => '-2']), 406,
            lang('ASSOCIATION_ID_MUST_BE_A_NUMBE'), 'managedownloads');
        $this->assertDatabaseEmpty('products');
        $this->assertDatabaseEmpty('product_downloads');
    }

    public function test_product_inventory_update_preserves_local_and_upstream_boundaries(): void
    {
        $this->seedEditProduct(overrides: ['qty' => 9]);
        $this->seedEditProduct(5, overrides: ['qty' => 5, 'api_type' => 'zjmf_api', 'upstream_pid' => 123]);
        $this->asProductEditor();

        $this->postJson('/admin/edit_stock?id=5', ['id' => 4, 'qty' => 7])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '修改库存成功');
        $this->assertProductError($this->postJson('/admin/edit_stock', ['id' => 5, 'qty' => 2]), 400,
            '不可修改库存', 'editStock');
        $this->assertDatabaseHas('products', ['id' => 4, 'qty' => 7]);
        $this->assertDatabaseHas('products', ['id' => 5, 'qty' => 5]);
    }

    private function assertProductError(TestResponse $response, int $status, string $message, string $action): void
    {
        $response->assertOk()->assertContent(json([
            'status' => $status, 'msg' => $message,
            'identify' => 'http:', 'action' => $action,
            'is_sale' => 0, 'per_page_limit' => 50,
        ])->getContent());
    }
}
