<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\NewsController;
use App\Http\LegacyRequest;
use App\Services\Theme\ContentViewData;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ContentCategoriesBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class ContentCategoryBatchReadTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'currencies', 'news_type', 'news_menu', 'news', 'user']);
        DB::statement('ALTER TABLE shd_news_menu ADD KEY push_time(push_time), ADD KEY parent_id_hidden(hidden,parent_id)');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'category-query-fixture']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Category reader', 'currency' => 1, 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY']);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*\(*\s*select\b/i', $sql);
            }
        });
        $this->bind();
        $this->withoutExceptionHandling();
    }

    public static function rootsAndSizes(): iterable
    {
        foreach ([1, 2] as $root) {
            foreach ([1, 20, 100] as $size) {
                yield "root $root categories $size" => [$root, $size];
            }
        }
    }

    #[DataProvider('rootsAndSizes')]
    public function test_visible_category_counts_match_the_old_rows_with_fixed_queries(int $root, int $size): void
    {
        $this->seedCategories($root, $size);
        [$old, $before] = $this->measure(fn () => (new ContentCategoriesBeforeBatch())->cateList($root));
        [$actual, $queries] = $this->measure(fn () => (new ContentViewData())->cateList($root));
        $this->assertSame($old, $actual);
        $this->assertCount($size, $actual);
        $this->assertSame(range(100 + $size, 101), array_column($actual, 'id'));
        $this->assertCount($size + 1, $before);
        $this->assertCount(2, $queries);
        foreach ($actual as $row) {
            $this->assertSame(7, $row['count']);
            $this->assertIsInt($row['count']);
        }
    }

    public function test_category_counts_keep_hidden_status_direct_parent_and_missing_body_rules(): void
    {
        $this->seedCategories(1, 3);
        DB::table('news_type')->where('id', 102)->update(['hidden' => 1]);
        DB::table('news_menu')->where('parent_id', 103)->delete();
        DB::table('news_type')->insert(['id' => 999, 'parent_id' => 101, 'title' => 'Grandchild']);
        DB::table('news_menu')->insert(['id' => 9999, 'parent_id' => 999, 'hidden' => 0, 'title' => 'Nested article']);
        DB::table('news_menu')->insert(['id' => 9998, 'parent_id' => 101, 'hidden' => 0, 'title' => 'Missing body']);
        DB::table('news_menu')->insert(['id' => 9997, 'parent_id' => 99999, 'hidden' => 0, 'title' => 'Orphan']);

        $old = (new ContentCategoriesBeforeBatch())->cateList(1);
        $actual = (new ContentViewData())->cateList(1);
        $this->assertSame($old, $actual);
        $this->assertSame([103, 101], array_column($actual, 'id'));
        $this->assertSame([0, 8], array_column($actual, 'count'));
        $this->assertSame(0, $actual[1]['status']);
    }

    public static function categoryFilters(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            foreach ([[], ['status' => 0], ['parent_id' => 1], ['parent_id' => 99999]] as $filters) {
                yield "$size ".json_encode($filters) => [$size, $filters];
            }
        }
    }

    #[DataProvider('categoryFilters')]
    public function test_category_tree_counts_all_articles_and_preserves_existing_tree_projection(int $size, array $filters): void
    {
        $this->seedCategories(1, $size);
        $this->bind($filters);
        $controller = new NewsController();
        $legacy = new ContentCategoriesBeforeBatch(new Request());
        $legacy->getCateList(); // Exclude existing response metadata reads from the service budget.
        [$old, $before] = $this->measure(fn () => $legacy->getCateList()->getContent());
        [$actual, $queries] = $this->measure(fn () => $controller->getCateList()->getContent());
        $this->assertSame($old, $actual);
        $this->assertCount($filters === ['parent_id' => 99999] ? 1 : 2, $queries);
        if ($filters === []) {
            $rows = json_decode($actual, true)['data'];
            $this->assertCount(2, $rows);
            $byId = array_column($rows, null, 'id');
            $this->assertCount(1, $byId[1]['list']);
            $this->assertSame(8, $byId[1]['list'][0]['count']);
        }
        $this->assertGreaterThanOrEqual(count($queries), count($before));
    }

    public static function noticePopulations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([1, 20, 100] as $size) {
                yield "$engine $size" => [$engine, $size];
            }
        }
    }

    #[DataProvider('noticePopulations')]
    public function test_top_five_notices_keep_each_original_query_order_and_a_bounded_result(string $engine, int $size): void
    {
        DB::statement('ALTER TABLE shd_news_menu CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci, ENGINE='.$engine);
        $this->seedCategories(2, $size);
        DB::select('ANALYZE TABLE shd_news_menu');
        $controller = new NewsController();
        $legacy = new ContentCategoriesBeforeBatch(new Request());
        [$old, $before] = $this->measure(fn () => $legacy->getNotice(new Request())->getContent());
        [$actual, $queries] = $this->measure(fn () => $controller->getNotice(new Request())->getContent());
        $this->assertSame($old, $actual);
        $this->assertCount($size + 1, $before);
        $this->assertCount(2, $queries);
        foreach (json_decode($actual, true)['data'] as $category) {
            $this->assertCount(5, $category['list']);
            foreach ($category['list'] as $article) {
                $this->assertSame($category['id'], $article['parent_id']);
                $this->assertSame('0', $article['hidden']);
            }
        }
        $this->assertSame($size - 1, substr_count(strtolower($queries[1]['query']), 'union all'));
        $this->assertSame($size, substr_count(strtolower($queries[1]['query']), 'limit 5'));
    }

    public function test_empty_categories_skip_related_reads_and_later_calls_refresh_counts_and_notices(): void
    {
        [$empty, $queries] = $this->measure(fn () => (new ContentViewData())->cateList(2));
        $this->assertSame([], $empty);
        $this->assertCount(1, $queries);
        $controller = new NewsController();
        [$emptyNotice, $queries] = $this->measure(fn () => $controller->getNotice(new Request())->getContent());
        $this->assertSame([], json_decode($emptyNotice, true)['data']);
        $this->assertCount(1, $queries);

        $this->seedCategories(2, 1);
        DB::table('news_menu')->delete();
        $service = new ContentViewData();
        $this->assertSame(0, $service->cateList(2)[0]['count']);
        $this->assertSame([], $controller->getNotice(new Request())->getData(true)['data'][0]['list']);
        DB::table('news_menu')->insert(['id' => 1, 'parent_id' => 101, 'hidden' => 0, 'title' => 'New article']);
        $this->assertSame(1, $service->cateList(2)[0]['count']);
        $this->assertSame('New article', $controller->getNotice(new Request())->getData(true)['data'][0]['list'][0]['title']);
        $this->assertSame([], ContentViewData::categoryCounts([]));
    }

    public static function publicContentRoutes(): array
    {
        return [['news', 1], ['knowledgebase', 2]];
    }

    #[DataProvider('publicContentRoutes')]
    public function test_actual_openapi_routes_keep_category_shapes_and_constant_query_counts(string $route, int $root): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $this->clearContent();
            $this->seedCategories($root, $size);
            app(SiteDataCache::class)->clear();
            [$response, $queries] = $this->measure(fn () => $this->getJson('/openapi/'.$route.'?limit=1', $this->identity()));
            $response->assertOk()->assertJsonPath('status', 200)->assertJsonCount($size, 'data.cate');
            $expected = (new ContentCategoriesBeforeBatch())->cateList($root);
            foreach ($expected as &$category) {
                foreach (['parent_id', 'status', 'hidden', 'sort'] as $column) {
                    unset($category[$column]);
                }
            }
            $this->assertSame($expected, $response->json('data.cate'));
            $this->assertSame($size * 7, $response->json('data.total'));
            $this->assertCount(1, $response->json('data.'.$route));
            $counts[] = count($queries);
        }
        $this->assertSame([7, 7, 7], $counts);
    }

    public function test_actual_category_routes_keep_counts_notice_limits_and_authentication(): void
    {
        $this->seedCategories(2, 20);
        foreach (['/news/notice', '/news/catelist'] as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonPath('status', 200);
            app(SiteDataCache::class)->clear();
            [$response, $queries] = $this->measure(fn () => $this->getJson($uri, $this->identity()));
            $response->assertOk()->assertJsonPath('status', 200);
            $this->assertLessThan(8, count($queries));
        }
        $this->getJson('/news/notice', $this->identity())->assertJsonCount(20, 'data')->assertJsonCount(5, 'data.0.list');
    }

    public function test_public_detail_search_and_category_routes_respect_publication_and_section(): void
    {
        $this->seedCategories(1, 2);
        DB::table('news_menu')->where('id', 1011)->update(['title' => 'draft-marker']);
        DB::table('news_menu')->where('id', 1021)->update(['title' => 'draft-marker hidden category']);
        DB::table('news_type')->where('id', 102)->update(['hidden' => 1]);
        DB::table('news')->insert(['relid' => 1011, 'content' => '<p>Test publication</p>']);

        foreach (['/news/content?id=1011', '/notice/content?id=1011', '/news/noticecontent?id=1011'] as $path) {
            $this->getJson($path)->assertOk()->assertJsonPath('data.new_content.title', 'draft-marker');
        }
        $this->getJson('/openapi/news/1011', $this->identity())->assertOk()->assertJsonPath('data.title', 'draft-marker');
        $this->getJson('/openapi/knowledgebase/1011', $this->identity())->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/openapi/knowledgebase?cate=101', $this->identity())->assertOk()->assertJsonPath('status', 400);

        DB::table('news_menu')->where('id', 1011)->update(['hidden' => 1]);
        foreach (['/news/content?id=1011', '/notice/content?id=1011', '/news/noticecontent?id=1021'] as $path) {
            $this->getJson($path)->assertOk()->assertJsonPath('status', 406)->assertJsonMissingPath('data');
        }
        $this->getJson('/openapi/news/1011', $this->identity())->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/openapi/news?keywords=draft-marker', $this->identity())->assertOk()->assertJsonPath('data.news', []);
        $this->getJson('/news/list?parent_id=102&search=draft-marker')->assertOk()->assertJsonPath('data.list', []);
        $this->getJson('/notice/list?search=draft-marker')->assertOk()->assertJsonPath('data.list', []);

        DB::table('news_menu')->where('id', 1011)->update(['hidden' => 0]);
        DB::table('news_type')->where('id', 1)->update(['hidden' => 1]);
        $this->getJson('/news/content?id=1011')->assertOk()->assertJsonPath('status', 406);
    }

    private function seedCategories(int $root, int $size): void
    {
        DB::table('news_type')->insert([
            ['id' => 1, 'parent_id' => 0, 'title' => 'News root', 'hidden' => 0],
            ['id' => 2, 'parent_id' => 0, 'title' => 'Help root', 'hidden' => 0],
        ]);
        foreach (range(1, $size) as $number) {
            $category = 100 + $number;
            DB::table('news_type')->insert(['id' => $category, 'parent_id' => $root, 'title' => 'Category '.$number, 'status' => $number % 2 ? 0 : 1, 'sort' => (string) ($size - $number)]);
            foreach ([8, 3, 1, 7, 4, 2, 6, 5] as $position) {
                DB::table('news_menu')->insert(['id' => $category * 10 + $position, 'parent_id' => $category,
                    'hidden' => $position === 8 ? 1 : 0, 'title' => 'Article '.$number.'-'.$position, 'push_time' => 1700000000 + $position,
                    'create_time' => 1700000000, 'update_time' => 1700000000]);
            }
        }
    }

    private function clearContent(): void
    {
        foreach (['news', 'news_menu', 'news_type'] as $table) {
            DB::table($table)->delete();
        }
    }

    private function bind(array $parameters = []): void
    {
        $request = LegacyRequest::create('/news/catelist', 'GET', $parameters);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
    }

    private function measure(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            return [$callback(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function identity(): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Category reader'])];
    }
}
