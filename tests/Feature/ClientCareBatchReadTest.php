<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ClientCareBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientCareBatchReadTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'client_care',
            'client_care_product_links', 'product_groups', 'products', 'email_templates', 'message_template']);
        DB::statement('ALTER TABLE shd_products ADD KEY gid(gid)');
        DB::statement('ALTER TABLE shd_product_groups ADD KEY `order`(`order`)');
        DB::statement('ALTER TABLE shd_email_templates ADD KEY name(name(64))');
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('client_care')->insert(['id' => 1, 'name' => 'Care &quot;A&quot; &amp; B',
            'trigger' => 'product_after_order', 'method' => 'email,message', 'time' => 7,
            'email_template_id' => 1, 'message_template_id' => 1]);
        DB::table('email_templates')->insert([
            ['id' => 1, 'name' => 'Product Care &amp; fixture'],
            ['id' => 2, 'name' => 'Unrelated template'],
        ]);
        DB::table('message_template')->insert(['id' => 1, 'title' => 'SMS &amp; fixture']);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function catalogueShapes(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([1, 20, 100] as $groups) {
                foreach ([1, 20] as $perGroup) {
                    yield "$engine $groups groups x $perGroup products" => [$engine, $groups, $perGroup];
                }
            }
        }
    }

    #[DataProvider('catalogueShapes')]
    public function test_authenticated_forms_keep_the_complete_old_response_with_one_product_read(string $engine, int $groups, int $perGroup): void
    {
        foreach (['product_groups', 'products', 'client_care', 'client_care_product_links'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        $this->seedCatalogue($groups, $perGroup);
        DB::select('ANALYZE TABLE shd_products,shd_product_groups');
        foreach (['createCare' => '/admin/client_care/create_care', 'editCare' => '/admin/client_care/edit_care/1'] as $method => $uri) {
            [$before, $beforeQueries] = $this->legacyResponse($uri, $method);
            [$actual, $queries] = $this->measure($uri, true);
            [$warm, $warmQueries] = $this->measure($uri, false);
            $this->assertSame($before->getContent(), $actual->getContent());
            $this->assertSame($actual->getContent(), $warm->getContent());
            $actual->assertOk()->assertJsonPath('status', 200)->assertJsonCount($groups, 'products');
            foreach ($actual->json('products') as $group) {
                $this->assertSame(['id', 'name', 'child'], array_keys($group));
                $this->assertIsInt($group['id']);
                $this->assertStringContainsString('"A" & B', $group['name']);
                $this->assertCount($perGroup, $group['child']);
                foreach ($group['child'] as $product) {
                    $this->assertSame(['id', 'name'], array_keys($product));
                    $this->assertIsInt($product['id']);
                    $this->assertStringContainsString('"A" & B', $product['name']);
                }
            }
            $this->assertCount($groups, $this->productQueries($beforeQueries));
            $this->assertCount(1, $this->productQueries($queries));
            $this->assertCount(1, $this->productQueries($warmQueries));
            $this->assertLessThanOrEqual($method === 'createCare' ? 7 : 9, count($queries));
            $this->assertLessThanOrEqual($method === 'createCare' ? 5 : 7, count($warmQueries));
            if ($method === 'editCare') {
                $this->assertSame('Care "A" & B', $actual->json('care.name'));
                $this->assertSame(['email', 'message'], $actual->json('care.method'));
                $this->assertSame([1, 1, 999999], $actual->json('link_products'));
            }
            fwrite(STDERR, "$engine $method G=$groups P=$perGroup before=".count($beforeQueries)
                .' after='.count($queries).' hot='.count($warmQueries)."\n");
        }
    }

    public function test_empty_groups_hidden_groups_orphans_and_unfiltered_products_keep_the_old_shape(): void
    {
        $this->seedCatalogue(2, 20);
        DB::table('products')->where('gid', 2)->delete();
        DB::table('products')->insert(['id' => 999998, 'gid' => 88888, 'name' => 'Orphan']);
        foreach (['createCare' => '/admin/client_care/create_care', 'editCare' => '/admin/client_care/edit_care/1'] as $method => $uri) {
            [$before] = $this->legacyResponse($uri, $method);
            [$actual] = $this->measure($uri, true);
            $this->assertSame($before->getContent(), $actual->getContent());
            $byGroup = array_column($actual->json('products'), null, 'id');
            $this->assertSame([], $byGroup[2]['child']);
            $this->assertCount(20, $byGroup[1]['child']);
            $this->assertSame([1, 2], array_keys($byGroup));
        }
        DB::table('product_groups')->where('hidden', 0)->update(['hidden' => 1]);
        foreach (['createCare' => '/admin/client_care/create_care', 'editCare' => '/admin/client_care/edit_care/999'] as $method => $uri) {
            [$before] = $this->legacyResponse($uri, $method);
            [$actual, $queries] = $this->measure($uri, true);
            $this->assertSame($before->getContent(), $actual->getContent());
            $this->assertSame([], $actual->json('products'));
            $this->assertCount(0, $this->productQueries($queries));
            if ($method === 'editCare') {
                $this->assertSame([], $actual->json('care'));
                $this->assertSame([], $actual->json('link_products'));
            }
        }
    }

    public function test_missing_care_retains_a_catalogue_and_later_requests_refresh_products(): void
    {
        $this->seedCatalogue(1, 1);
        [$before] = $this->legacyResponse('/admin/client_care/edit_care/999', 'editCare');
        [$actual] = $this->measure('/admin/client_care/edit_care/999', true);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([], $actual->json('care'));
        $actual->assertJsonCount(1, 'products');
        DB::table('products')->where('id', 1)->update(['name' => 'Updated &amp; current']);
        [$fresh] = $this->measure('/admin/client_care/edit_care/999', false);
        $this->assertSame('Updated & current', $fresh->json('products.0.child.0.name'));
    }

    public function test_actual_form_routes_require_an_authenticated_admin(): void
    {
        foreach (['/admin/client_care/create_care', '/admin/client_care/edit_care/1'] as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('products');
        }
    }

    private function seedCatalogue(int $groups, int $perGroup): void
    {
        $groupRows = $productRows = [];
        foreach (array_reverse(range(1, $groups)) as $gid) {
            $groupRows[] = ['id' => $gid, 'name' => 'Group '.$gid.' &quot;A&quot; &amp; B', 'order' => $groups - $gid];
        }
        DB::table('product_groups')->insert($groupRows);
        DB::table('product_groups')->insert(['id' => 99999, 'name' => 'Hidden group', 'hidden' => 1]);
        // Reverse explicit IDs and interleave groups to compare the original native/index scan order.
        foreach (array_reverse(range(1, $perGroup)) as $position) {
            foreach (array_reverse(range(1, $groups)) as $gid) {
                $id = ($gid - 1) * $perGroup + $position;
                $productRows[] = ['id' => $id, 'gid' => $gid, 'name' => 'Product '.$id.' &quot;A&quot; &amp; B',
                    'hidden' => $position % 2, 'retired' => $position % 3 === 0 ? 1 : 0, 'order' => $position % 3];
            }
        }
        foreach (array_chunk($productRows, 500) as $rows) {
            DB::table('products')->insert($rows);
        }
        DB::table('products')->insert(['id' => 999999, 'gid' => 99999, 'name' => 'Hidden group product']);
        DB::table('client_care_product_links')->insert([
            ['care_id' => 1, 'product_id' => 1], ['care_id' => 1, 'product_id' => 1],
            ['care_id' => 1, 'product_id' => 999999], ['care_id' => 2, 'product_id' => 2],
        ]);
    }

    private function legacyResponse(string $uri, string $method): array
    {
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        $legacy = ClientCareBeforeBatch::class.'@'.$method;
        $route->setAction(array_replace($original, ['uses' => $legacy, 'controller' => $legacy]));
        $route->flushController();
        try {
            return $this->measure($uri, true);
        } finally {
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function measure(string $uri, bool $cold): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson($uri);
            $response->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function productQueries(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_products`')));
    }
}
