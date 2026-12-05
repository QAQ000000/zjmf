<?php

namespace Tests\Feature;

use App\Services\Theme\WebProductNavigation;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class WebProductNavigationQueryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['product_first_groups', 'product_groups', 'products']);
        config(['product_type_web_tpl' => ['other' => 'custom', 'dcimcloud' => 'cloud']]);
        DB::table('product_first_groups')->insert([['id' => 2, 'name' => 'Second'], ['id' => 1, 'name' => 'First']]);
        DB::table('product_groups')->insert([
            ['id' => 3, 'gid' => 1, 'name' => 'Empty'],
            ['id' => 2, 'gid' => 1, 'name' => 'Two'],
            ['id' => 1, 'gid' => 2, 'name' => 'One'],
        ]);
        DB::table('products')->insert([
            ['id' => 9, 'gid' => 2, 'name' => 'Later', 'type' => 'dcimcloud', 'hidden' => 0],
            ['id' => 8, 'gid' => 2, 'name' => 'First product', 'type' => 'other', 'hidden' => 1],
        ]);
    }

    public function test_top_and_group_navigation_keep_filtering_order_empty_groups_and_first_product_urls(): void
    {
        $navigation = app(WebProductNavigation::class);
        $groups = $navigation->groups(['custom' => 'selected', 'relid' => '3,2']);
        $this->assertSame([2, 3], array_column($groups, 'id'));
        $this->assertSame([8, 9], array_column($groups[0]['son'], 'id'));
        $this->assertSame(['/custom.html', '/cloud.html'], array_column($groups[0]['son'], 'url'));
        $this->assertSame([], $groups[1]['son']);
        $top = $navigation->groups(['custom' => 'all'], true);
        $this->assertSame([1, 2], array_column($top, 'id'));
        $this->assertSame([2, 3], array_column($top[0]['son'], 'id'));
        $this->assertSame(['/custom.html', '/'], array_column($top[0]['son'], 'url'));
        $this->assertSame([], $navigation->groups(['custom' => 'selected', 'relid' => [999]], true));
    }

    public function test_1_20_and_100_navigation_entries_share_three_cold_queries_and_observe_writes(): void
    {
        $navigation = app(WebProductNavigation::class);
        foreach ([1, 20, 100] as $count) {
            app(SiteDataCache::class)->clear();
            DB::enableQueryLog();
            DB::flushQueryLog();
            for ($index = 0; $index < $count; $index++) {
                $navigation->groups(['custom' => 'all'], $index % 2 === 0);
            }
            $this->assertCount(3, DB::getQueryLog());
            DB::disableQueryLog();
        }
        DB::table('products')->where('id', 8)->update(['type' => 'dcimcloud']);
        $this->assertSame('/cloud.html', $navigation->groups(['custom' => 'all'], true)[0]['son'][0]['url']);
        DB::table('product_groups')->where('id', 2)->update(['gid' => 2]);
        $this->assertSame([3], array_column($navigation->groups(['custom' => 'all'], true)[0]['son'], 'id'));
        DB::table('product_first_groups')->where('id', 1)->update(['name' => 'Changed']);
        $this->assertSame('Changed', $navigation->groups(['custom' => 'all'], true)[0]['name']);
    }
}
