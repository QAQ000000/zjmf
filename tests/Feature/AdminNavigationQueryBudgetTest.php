<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminNavigationBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminNavigationQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'menus', 'menu_active',
            'nav', 'products', 'product_groups', 'product_first_groups']);
        DB::statement('ALTER TABLE shd_products ADD KEY gid(gid)');
        DB::statement('ALTER TABLE shd_product_groups ADD KEY `order`(`order`)');
        DB::statement('ALTER TABLE shd_product_first_groups ADD KEY `order`(`order`)');
        DB::statement('ALTER TABLE shd_nav ADD KEY pid(pid), ADD KEY menuid(menuid)');
        DB::table('configuration')->insert([
            ['setting' => 'cancellation_time', 'value' => '1'],
            ['setting' => 'domain', 'value' => 'https://fixture.example.test'],
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('menu_active')->insert([
            ['id' => 1, 'type' => 'client', 'menuid' => 1],
            ['id' => 2, 'type' => 'www_top', 'menuid' => 2],
            ['id' => 3, 'type' => 'www_bottom', 'menuid' => 3],
        ]);
        config(['product_type_web_tpl' => ['other' => 'custom', 'dcimcloud' => 'cloud']]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*\(*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function engines(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            yield $engine => [$engine];
        }
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([1, 20, 100] as $size) {
                foreach ([1, 2] as $navType) {
                    yield "$engine $size groups type=$navType" => [$engine, $size, 1, $navType];
                }
            }
            yield "$engine 100 nodes 20 groups" => [$engine, 20, 100, 2];
        }
    }

    #[DataProvider('populations')]
    public function test_website_editor_matches_old_json_with_fixed_cold_and_hot_catalogue_queries(
        string $engine, int $groups, int $nodes, int $navType
    ): void {
        $this->engine($engine);
        foreach (range(1, $groups) as $id) {
            DB::table('product_first_groups')->insert(['id' => $id, 'name' => 'First '.$id, 'order' => $groups - $id]);
            DB::table('product_groups')->insert(['id' => $id, 'gid' => $id, 'name' => 'Group '.$id, 'order' => $groups - $id]);
            DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Product '.$id, 'type' => 'other']);
        }
        $tree = [];
        foreach (range(1, $nodes) as $id) {
            $this->nav($id, $navType);
            $tree[] = ['id' => $id, 'custom' => 'all'];
        }
        $this->menu(1, 2, $tree);
        foreach ([true, false] as $cold) {
            [$actual, $queries] = $this->read('getMenu', ['menu_id' => 1], $cold);
            $this->assertSame($this->legacy('getMenu'), $actual);
            $this->assertCount($nodes, $actual['data']['nav_list']);
            $this->assertCount(1, $this->reads($queries, 'products'));
            $this->assertCount(1, $this->reads($queries, 'product_groups'));
            $this->assertCount($navType === 1 ? 1 : 0, $this->reads($queries, 'product_first_groups'));
            $this->assertCount(($cold ? 8 : 6) + ($navType === 1 ? 1 : 0), $queries);
            fwrite(STDERR, "admin navigation $engine groups=$groups nodes=$nodes type=$navType cold=".(int) $cold.
                ': HTTP='.count($queries)."\n");
        }
    }

    #[DataProvider('engines')]
    public function test_selected_groups_hidden_products_empty_groups_and_generated_identifiers_match_the_old_response(string $engine): void
    {
        $this->engine($engine);
        foreach ([8, 2, 15, 1] as $id) {
            DB::table('product_first_groups')->insert(['id' => $id, 'name' => 'First '.$id, 'order' => 30 - $id]);
        }
        foreach ([[6, 8], [3, 2], [9, 8], [1, 2], [40, 15]] as [$id, $gid]) {
            DB::table('product_groups')->insert(['id' => $id, 'gid' => $gid, 'name' => 'Group &amp; '.$id,
                'hidden' => 1, 'order' => 60 - $id]);
        }
        foreach ([[100, 6, 'dcimcloud'], [21, 6, 'other'], [56, 3, 'unknown'], [52, 1, 'other'], [1, 9, 'other']] as [$id, $gid, $type]) {
            DB::table('products')->insert(['id' => $id, 'gid' => $gid, 'name' => 'Hidden &amp; '.$id,
                'type' => $type, 'hidden' => 1]);
        }
        $tree = [];
        foreach ([1 => 1, 2 => 2, 3 => 1, 4 => 2, 5 => 1, 6 => 2, 7 => 3] as $id => $type) {
            $this->nav($id, $type);
            $tree[] = ['id' => $id, 'custom' => $id <= 2 ? 'all' : 'selected',
                'relid' => match ($id) {3 => ['15', '02', '2', '999'], 4 => '9,3', default => []},
                'name' => 'Node '.$id, 'url' => 'https://fixture.example.test/a?b=1&amp;c=2',
                'lang' => ['english' => 'Name '.$id], 'fa_icon' => 'fa-server', 'senior' => 1,
                'preserved' => ['value' => $id]];
        }
        $this->nav(8, 1);
        $tree[6]['son'] = [['id' => 8, 'nav_type' => 1, 'custom' => 'selected', 'relid' => [1]]];
        $tree[] = ['id' => 999, 'nav_type' => 2]; // Missing core nav is not rendered.
        $this->menu(1, 3, $tree);
        [$actual, $queries] = $this->read('getMenu', ['menu_id' => 1]);
        $this->assertSame($this->legacy('getMenu'), $actual);
        $this->assertCount(1, $this->reads($queries, 'products'));
        $rows = array_column($actual['data']['nav_list'], null, 'id');
        $this->assertSame([], $rows[5]['son']);
        $this->assertSame([], $rows[6]['son']);
        $groups = array_column($rows[1]['son'], null, 'id');
        $this->assertSame([], $groups['0-1']['son']);
        $this->assertSame('', $groups['0-15']['son'][0]['url']);
        foreach ($groups as $group) {
            foreach ($group['son'] as $child) {
                $this->assertStringNotContainsString('/', $child['url']);
            }
        }
        $allGroups = array_column($rows[2]['son'], null, 'id');
        $this->assertSame('Group &amp; 6', $allGroups['8-6']['name']);
        $this->assertSame($engine === 'InnoDB' ? ['0-6-21', '0-6-100'] : ['0-6-100', '0-6-21'],
            array_column($allGroups['8-6']['son'], 'id'));
        $this->assertSame(['value' => 2], $rows[2]['preserved']);
    }

    #[DataProvider('engines')]
    public function test_selected_only_loading_and_mysql_id_comparison_do_not_read_unrelated_catalogue(string $engine): void
    {
        $this->engine($engine);
        foreach (range(1, 100) as $id) {
            DB::table('product_first_groups')->insert(['id' => $id, 'name' => 'First '.$id]);
            DB::table('product_groups')->insert(['id' => $id, 'gid' => $id, 'name' => 'Group '.$id]);
            DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Product '.$id, 'type' => 'other']);
        }
        $this->nav(1, 1);
        $this->nav(2, 2);
        $this->menu(1, 2, [
            ['id' => 1, 'custom' => 'selected', 'relid' => ['011', '11x', '1.1e1', '11.5']],
            ['id' => 2, 'custom' => 'selected', 'relid' => ['099', '99x', '9.9e1', '99.5']],
        ]);
        [$actual, $queries] = $this->read('getMenu', ['menu_id' => 1]);
        $this->assertSame($this->legacy('getMenu'), $actual);
        $this->assertSame(['0-11'], array_column($actual['data']['nav_list'][0]['son'], 'id'));
        $this->assertSame(['99-99'], array_column($actual['data']['nav_list'][1]['son'], 'id'));
        $products = $this->reads($queries, 'products');
        $this->assertCount(1, $products);
        $this->assertEqualsCanonicalizing([11, 99], $products[0]['bindings']);
    }

    #[DataProvider('engines')]
    public function test_selected_order_matches_old_reads_when_another_node_requests_all_groups(string $engine): void
    {
        $this->engine($engine);
        foreach (array_merge([99, 11], array_values(array_diff(range(1, 100), [11, 99]))) as $id) {
            DB::table('product_groups')->insert(['id' => $id, 'gid' => 1, 'name' => 'Group '.$id]);
            DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Product '.$id]);
        }
        $this->nav(1, 2);
        $this->nav(2, 2);
        $this->menu(1, 2, [
            ['id' => 1, 'custom' => 'selected', 'relid' => [99, 11]],
            ['id' => 2, 'custom' => 'all'],
        ]);
        [$actual] = $this->read('getMenu', ['menu_id' => 1]);
        $this->assertSame($this->legacy('getMenu'), $actual);
    }

    public function test_empty_catalogue_missing_and_default_menus_and_client_navigation_remain_compatible(): void
    {
        foreach ([[], ['menu_id' => 99]] as $input) {
            [$actual] = $this->read('getMenu', $input);
            $this->assertSame($this->legacy('getMenu'), $actual);
            $this->assertSame([], $actual['data']);
        }
        $this->nav(1, 1);
        $this->menu(2, 2, [['id' => 1]]);
        $this->menu(40, 3, []);
        foreach ([[], ['menu_id' => 2], ['menu_id' => 40], ['menu_id' => 99], ['menu_id' => '02']] as $input) {
            [$actual, $queries] = $this->read('getMenu', $input);
            $this->assertSame($this->legacy('getMenu'), $actual);
            if (($input['menu_id'] ?? null) === 2) {
                $menu = $this->reads($queries, 'menus');
                $this->assertCount(1, $menu);
                $this->assertStringContainsString('where `id` = ? limit 1', $menu[0]['query']);
                $this->assertSame([2], $menu[0]['bindings']);
            }
        }
        DB::table('menus')->where('id', 2)->update(['type' => 1]);
        [$client, $queries] = $this->read('getMenu', ['menu_id' => 2]);
        $this->assertSame($this->legacy('getMenu'), $client);
        foreach (['product_first_groups', 'product_groups', 'products'] as $table) {
            $this->assertCount(0, $this->reads($queries, $table));
        }
    }

    public function test_each_request_reads_current_product_names_and_types(): void
    {
        $this->nav(1, 1);
        $this->nav(2, 2);
        $this->menu(1, 2, [['id' => 1], ['id' => 2]]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First']);
        DB::table('product_groups')->insert(['id' => 1, 'gid' => 1, 'name' => 'Group']);
        DB::table('products')->insert(['id' => 1, 'gid' => 1, 'name' => 'Before', 'type' => 'other']);
        [$before] = $this->read('getMenu', ['menu_id' => 1]);
        DB::table('products')->where('id', 1)->update(['name' => 'After', 'type' => 'dcimcloud']);
        [$after] = $this->read('getMenu', ['menu_id' => 1], false);
        $this->assertSame('custom.html', $before['data']['nav_list'][0]['son'][0]['son'][0]['url']);
        $this->assertSame('cloud.html', $after['data']['nav_list'][0]['son'][0]['son'][0]['url']);
        $this->assertSame('After', $after['data']['nav_list'][1]['son'][0]['son'][0]['name']);
    }

    #[DataProvider('engines')]
    public function test_menu_listing_matches_old_sort_pagination_and_count_without_writes_or_cache_invalidation(string $engine): void
    {
        DB::statement('ALTER TABLE shd_menus ENGINE='.$engine);
        foreach (range(1, 65) as $id) {
            $this->menu($id, $id % 3 + 1, []);
            DB::table('menus')->where('id', $id)->update(['sort' => 9 - $id]);
        }
        DB::table('menu_active')->where('id', 1)->update(['menuid' => 1]);
        DB::table('menu_active')->where('id', 2)->update(['menuid' => 52]);
        foreach ([[], ['page' => 2, 'limit' => 2], ['nav_type' => 2, 'limit' => 100],
            ['page' => 999, 'limit' => 10], ['page' => 0, 'limit' => 0]] as $input) {
            $sorts = DB::table('menus')->pluck('sort', 'id')->all();
            $loads = 0;
            $cache = app(SiteDataCache::class);
            $cache->clear();
            $load = static function () use (&$loads): int { return ++$loads; };
            $this->assertSame(1, $cache->remember('menus:listing-probe', $load));
            [$actual, $queries] = $this->read('getMenuList', $input, false);
            $this->assertSame($sorts, DB::table('menus')->pluck('sort', 'id')->all());
            $this->assertSame(1, $cache->remember('menus:listing-probe', $load));
            $this->assertSame(65, $actual['data']['count']); // Existing count intentionally precedes type filtering.
            $this->assertSame($this->legacy('getMenuList'), $actual);
            foreach ($sorts as $id => $sort) {
                DB::table('menus')->where('id', $id)->update(['sort' => $sort]);
            }
            $this->assertCount(2, $this->reads($queries, 'menus'));
        }
        DB::table('menu_active')->update(['menuid' => 0]);
        [$actual] = $this->read('getMenuList', ['limit' => 2]);
        $this->assertSame($this->legacy('getMenuList'), $actual);
        $this->assertSame([65, 64], array_column($actual['data']['list'], 'id'));
        $this->assertSame([0, 0], array_column($actual['data']['list'], 'sort'));
    }

    private function engine(string $engine): void
    {
        foreach (['product_first_groups', 'product_groups', 'products'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function nav(int $id, int $navType): void
    {
        DB::table('nav')->insert(['id' => $id, 'name' => 'Nav '.$id, 'nav_type' => $navType,
            'menu_type' => 2, 'plugin' => '', 'url' => '/fixture?a=1&amp;b=2', 'lang' => '']);
    }

    private function menu(int $id, int $type, array $tree): void
    {
        DB::table('menus')->insert(['id' => $id, 'name' => 'Menu '.$id, 'type' => $type,
            'nav_list' => json_encode($tree, JSON_THROW_ON_ERROR)]);
    }

    private function read(string $action, array $input, bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])
                ->postJson('/admin/menus/'.$action, $input)->assertOk();
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function legacy(string $action): array
    {
        return (new AdminNavigationBeforeBatch())->{$action}()->getData(true);
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
