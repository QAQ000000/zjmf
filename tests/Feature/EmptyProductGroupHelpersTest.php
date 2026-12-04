<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class EmptyProductGroupHelpersTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['product_groups', 'products', 'sale_products', 'user_products']);
    }

    public function test_empty_groups_are_lists_including_the_sales_group_product_picker(): void
    {
        $this->assertSame([], get_product_groups());
        $this->assertSame([], get_product_group());
        $this->assertSame([], getProductListss(7));
    }

    public function test_nonempty_group_helpers_keep_labels_order_and_html_decoding(): void
    {
        DB::table('product_groups')->insert([
            ['id' => 1, 'name' => 'First &amp; last', 'headline' => 'A &lt; B', 'tagline' => '&quot;Tag&quot;', 'order' => 2],
            ['id' => 2, 'name' => 'Second', 'headline' => '', 'tagline' => '', 'order' => 1],
        ]);

        $this->assertSame([
            ['id' => 2, 'name' => 'Second', 'headline' => '', 'tagline' => '', 'order' => 1],
            ['id' => 1, 'name' => 'First & last', 'headline' => 'A < B', 'tagline' => '"Tag"', 'order' => 2],
        ], get_product_groups());
        $this->assertSame([['id' => 1, 'name' => 'First & last'], ['id' => 2, 'name' => 'Second']], get_product_group());
    }

    public static function productPickers(): iterable
    {
        yield 'new sales group' => ['getProductLists', [true, 12], 'sale_products', [11, 11, 13], [12], true];
        yield 'new user group' => ['getuserProductLists', [], 'user_products', [12, 12, 13], [11, 14], false];
        yield 'edit sales group' => ['getProductListss', [7], 'sale_products', [13], [11, 12, 14], false];
        yield 'edit user group' => ['getUserProductListss', [7], 'user_products', [13], [11, 12, 14], false];
        yield 'edit sales group zero' => ['getProductListss', [0], 'sale_products', [11, 11, 13], [12, 14], false];
        yield 'edit user group null' => ['getUserProductListss', [null], 'user_products', [], [11, 12, 13, 14], false];
    }

    #[DataProvider('productPickers')]
    public function test_product_picker_keeps_children_and_legacy_exclusion_bindings(
        string $picker, array $arguments, string $table, array $excluded, array $available, bool $includesType,
    ): void {
        DB::table('product_groups')->insert([
            ['id' => 1, 'name' => 'First &amp; last'],
            ['id' => 2, 'name' => 'Empty group'],
        ]);
        foreach ([11 => 0, 12 => 12, 13 => 0, 14 => 14] as $id => $resourceId) {
            DB::table('products')->insert([
                'id' => $id, 'gid' => 1, 'name' => 'Product '.$id,
                'type' => 'hostingaccount', 'resource_pid' => $resourceId,
            ]);
        }
        $attached = $table === 'sale_products' ? 11 : 12;
        DB::table($table)->insert([
            ['gid' => 7, 'pid' => $attached], ['gid' => 7, 'pid' => $attached], ['gid' => 8, 'pid' => 13],
        ]);
        DB::connection()->enableQueryLog();
        $result = $picker(...$arguments);
        $queries = DB::connection()->getQueryLog();
        DB::connection()->disableQueryLog();
        DB::connection()->flushQueryLog();

        $children = array_map(static function (int $id) use ($includesType): array {
            $child = ['id' => $id, 'pid' => 1, 'name' => 'Product '.$id];
            return $includesType ? $child + ['type' => 'hostingaccount'] : $child;
        }, $available);
        $this->assertSame([
            ['id' => 1, 'name' => 'First & last', 'pid' => 0, 'children' => $children],
            ['id' => 2, 'name' => 'Empty group', 'pid' => 0, 'children' => []],
        ], $result);
        $this->assertCount(4, $queries);
        $this->assertStringContainsString('from "'.DB::getTablePrefix().$table.'"', $queries[1]['query']);
        if (in_array($picker, ['getProductListss', 'getUserProductListss'], true)) {
            $this->assertSame([$arguments[0] ?? 'neq'], $queries[1]['bindings']);
        }
        foreach ([1, 2] as $groupId) {
            $query = $queries[$groupId + 1];
            $this->assertStringContainsString('"id" not in ('.implode(', ', array_fill(0, count($excluded) + 1, '?')).')', $query['query']);
            $bindings = [$groupId, '', ...array_map('strval', $excluded)];
            if ($includesType) {
                array_push($bindings, 0, 12);
            }
            $this->assertSame($bindings, $query['bindings']);
        }
    }

    public function test_empty_exclusions_keep_a_single_empty_string_binding_and_exception_fallback(): void
    {
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Group']);
        DB::table('products')->insert(['id' => 11, 'gid' => 1, 'name' => 'Available']);

        foreach ([
            'getProductLists' => [], 'getuserProductLists' => [],
            'getProductListss' => [7], 'getUserProductListss' => [7],
        ] as $picker => $arguments) {
            DB::connection()->enableQueryLog();
            $this->assertSame(11, $picker(...$arguments)[0]['children'][0]['id']);
            $query = DB::connection()->getQueryLog()[2];
            DB::connection()->disableQueryLog();
            DB::connection()->flushQueryLog();
            $this->assertStringContainsString('"id" not in (?)', $query['query']);
            $this->assertSame([1, ''], $query['bindings']);
        }

        Schema::drop('sale_products');
        Schema::drop('user_products');
        $this->assertSame('', getProductLists());
        $this->assertSame('', getProductListss(7));
        $this->assertSame('', getuserProductLists());
        $this->assertSame('', getUserProductListss(7));
    }
}
