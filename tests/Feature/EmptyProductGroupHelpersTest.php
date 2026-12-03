<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class EmptyProductGroupHelpersTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['product_groups', 'products', 'sale_products']);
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
}
