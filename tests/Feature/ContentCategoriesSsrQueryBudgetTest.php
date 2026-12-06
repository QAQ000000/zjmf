<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\ContentCategoriesBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\Support\RenderedViewData;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContentCategoriesSsrQueryBudgetTest extends TestCase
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
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'system_message', 'plugin', 'certifi_person', 'certifi_company',
            'client_groups', 'customfields', 'customfieldsvalues', 'user', 'menu_active', 'menus', 'nav', 'friendly_links',
            'cart_session', 'products', 'product_first_groups', 'product_groups', 'news_type', 'news_menu', 'news',
        ]);
        DB::statement('ALTER TABLE shd_news_type ADD KEY parent_id(parent_id)');
        DB::statement('ALTER TABLE shd_news_menu ENGINE=MyISAM, CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci,
            ADD KEY parent_id_hidden(hidden,parent_id), ADD KEY push_time(push_time), ADD KEY admin_id(admin_id)');
        foreach ([
            'cookie_clientarea_nmae' => 'content-ssr-fixture', 'order_page_style' => 'area', 'language' => 'chinese',
            'clientarea_default_themes' => 'QRuser', 'domain' => 'http://localhost', 'company_name' => 'Content cloud',
            'second_verify_action_home' => '', 'second_verify_action_home_type' => '', 'clients_profoptional' => '',
            'company_email' => '', 'company_profile' => '', 'main_address' => '', 'main_phone' => '', 'company_qq' => '',
            'beta_version' => 'fixture',
        ] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Content owner', 'currency' => 1, 'status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        RenderedViewData::observe();
        Queue::fake();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function pages(): iterable
    {
        yield 'news page' => ['news', 1, 'NewsCate', 'NewsList'];
        yield 'help page' => ['knowledgebase', 2, 'HelpCate', 'HelpList'];
    }

    #[DataProvider('pages')]
    public function test_actual_qruser_pages_keep_categories_counts_and_articles_with_fixed_queries(
        string $page, int $root, string $categoryKey, string $articleKey,
    ): void {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedContent($root, $size);
            app(SiteDataCache::class)->clear();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->measuring = true;
            try {
                $response = $this->get('/'.$page.'?limit=20', [
                    'Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Content owner']),
                ])->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                $this->measuring = false;
                DB::disableQueryLog();
            }
            $counts[] = count($queries);
            $data = RenderedViewData::first();
            $this->assertSame((new ContentCategoriesBeforeBatch())->cateList($root), $data[$categoryKey]);
            $this->assertCount($size, $data[$categoryKey]);
            $this->assertSame(range(100 + $size, 101), array_column($data[$categoryKey], 'id'));
            $this->assertCount(20, $data[$articleKey]);
            $this->assertSame(20, $data['Total']);
            $this->assertSame(range(1020, 1001), array_column($data[$articleKey], 'id'));
            $this->assertSame('Article <literal> 20', $data[$articleKey][0]['title']);
            $this->assertCount(1, array_filter($queries, static fn (array $query): bool =>
                str_contains($query['query'], 'COUNT(*) as article_count')));

            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $categories = '//a[starts-with(@href, "./'.$page.'?cate=")]';
            $this->assertCount($size, $xpath->query($categories));
            $this->assertCount(20, $xpath->query('//li[contains(concat(" ", normalize-space(@class), " "), " event-list ")]'));
            foreach ($data[$categoryKey] as $category) {
                $link = $xpath->query('//a[@href="./'.$page.'?cate='.$category['id'].'"]');
                $this->assertCount(1, $link);
                $this->assertSame((string) $category['count'], trim($xpath->query('./span', $link->item(0))->item(0)->textContent));
                $this->assertStringContainsString($category['title'], $link->item(0)->textContent);
            }
            $this->assertCount(0, $xpath->query('//literal'));
            $this->assertCount(1, $xpath->query('//*[@id="page-topbar"]'));
            $response->assertDontSee('Hidden category')->assertDontSee('Hidden article')->assertDontSee('Grandchild article')
                ->assertDontSee('Other root article');
            $this->assertSame(0, DB::table('news_menu')->sum('read'));
            Queue::assertNothingPushed();
        }
        $this->assertCount(1, array_unique($counts), json_encode($counts));
        $this->assertSame([15, 15, 15], $counts);
    }

    private function seedContent(int $root, int $size): void
    {
        foreach (['news_type', 'news_menu', 'news'] as $table) {
            DB::table($table)->delete();
        }
        foreach (range(1, $size) as $index) {
            DB::table('news_type')->insert(['id' => 100 + $index, 'parent_id' => $root,
                'title' => 'Category <literal> '.$index, 'hidden' => 0, 'status' => $index % 2]);
            DB::table('news_menu')->insert(['id' => 2000 + $index, 'parent_id' => 100 + $index,
                'title' => 'Hidden article '.$index, 'hidden' => 1]);
        }
        foreach (range(1, 20) as $index) {
            $category = 101 + (($index - 1) % min($size, 20));
            DB::table('news_menu')->insert(['id' => 1000 + $index, 'parent_id' => $category,
                'title' => 'Article <literal> '.$index, 'hidden' => 0, 'push_time' => 1700000000 + $index,
                'create_time' => 1700000000 + $index]);
            DB::table('news')->insert(['relid' => 1000 + $index, 'content' => 'Article body '.$index]);
        }
        DB::table('news_type')->insert([
            ['id' => 8000, 'parent_id' => $root, 'title' => 'Hidden category', 'hidden' => 1],
            ['id' => 8001, 'parent_id' => 101, 'title' => 'Grandchild category', 'hidden' => 0],
            ['id' => 8002, 'parent_id' => $root === 1 ? 2 : 1, 'title' => 'Other root category', 'hidden' => 0],
        ]);
        DB::table('news_menu')->insert([
            ['id' => 8000, 'parent_id' => 8000, 'title' => 'Hidden category article', 'hidden' => 0],
            ['id' => 8001, 'parent_id' => 8001, 'title' => 'Grandchild article', 'hidden' => 0],
            ['id' => 8002, 'parent_id' => 8002, 'title' => 'Other root article', 'hidden' => 0],
        ]);
        DB::select('ANALYZE TABLE shd_news_type,shd_news_menu');
    }
}
