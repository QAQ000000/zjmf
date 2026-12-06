<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminProductSearchControllerBeforeCatalogueReuse;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminProductSearchCatalogueQueryTest extends TestCase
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
        $this->createProductEditTables(['option', 'configuration', 'customfields', 'clients', 'user', 'user_token',
            'role', 'role_user', 'currencies', 'host', 'products', 'product_groups', 'cancel_requests', 'servers', 'plugin']);
        DB::statement('ALTER TABLE shd_products ADD KEY gid(gid)');
        DB::statement('ALTER TABLE shd_host ADD KEY uid(uid), ADD KEY productid(productid)');
        DB::statement('ALTER TABLE shd_cancel_requests ADD KEY relid(relid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        foreach ([1, 2] as $id) {
            DB::table('user')->insert(['id' => $id, 'user_status' => 1, 'user_login' => 'Fixture admin '.$id,
                'is_sale' => $id === 2 ? 1 : 0, 'only_mine' => 1,
                'last_login_time' => time(), 'last_act_time' => time()]);
        }
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert(['id' => 8, 'username' => 'Buyer', 'currency' => 1, 'sale_id' => 2]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => 'Y', 'suffix' => '元', 'default' => 1]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([1, 20, 100] as $size) {
                yield "$engine $size" => [$engine, $size];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_real_product_search_reuses_the_same_full_catalogue_for_all_groups(string $engine, int $size): void
    {
        $this->engine($engine);
        $this->catalogue($size);
        $this->host(1, 8);
        $this->read(); // Complete framework initialization before comparing HTTP counts.
        [$before, $oldQueries] = $this->read(legacy: true);
        [$actual, $queries] = $this->read();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertCount($size, $this->catalogueReads($oldQueries));
        $this->assertCount(1, $this->catalogueReads($queries));
        $this->assertSame($size - 1, count($oldQueries) - count($queries));
        $this->assertLessThanOrEqual(16, count($queries));
        $groups = $actual->json('data.base.product_list');
        $this->assertCount($size, $groups);
        foreach ($groups as $group) {
            $this->assertSame($groups[0]['clild'], $group['clild']);
            $this->assertCount($size, $group['clild']);
            $this->assertSame(['id', 'productname'], array_keys($group['clild'][0]));
        }
        fwrite(STDERR, "product search $engine groups=$size SQL ".count($oldQueries).' -> '.count($queries)
            .'; catalogue result rows '.($size * $size).' -> '.$size."\n");
    }

    public function test_empty_groups_skip_catalogue_read_and_missing_products_keep_empty_lists(): void
    {
        DB::table('products')->insert(['id' => 101, 'name' => 'Orphan &amp; product', 'gid' => 999]);
        [$before] = $this->read(legacy: true);
        [$actual, $queries] = $this->read();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([], $actual->json('data.base.product_list'));
        $this->assertCount(0, $this->catalogueReads($queries));
        DB::table('products')->delete();
        DB::table('product_groups')->insert([['id' => 1, 'name' => 'Empty'], ['id' => 2, 'name' => 'Also empty']]);
        [$before] = $this->read(legacy: true);
        [$actual, $queries] = $this->read();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([[], []], array_column($actual->json('data.base.product_list'), 'clild'));
        $this->assertCount(1, $this->catalogueReads($queries));
    }

    public function test_filters_amounts_pages_and_restricted_sales_preserve_the_complete_response(): void
    {
        $this->catalogue(3);
        DB::table('products')->insert(['id' => 1, 'gid' => 999, 'name' => 'Orphan &quot;raw&quot;', 'hidden' => 1, 'retired' => 1]);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Other buyer', 'sale_id' => 1, 'currency' => 999]);
        foreach ([1, 2, 3] as $id) {
            $this->host($id, $id === 2 ? 9 : 8);
        }
        DB::table('host')->where('id', 3)->update(['billingcycle' => 'onetime', 'amount' => '99.99', 'firstpaymentamount' => '0.17']);
        DB::table('cancel_requests')->insert(['relid' => 1, 'type' => 'Immediate', 'reason' => 'Reason &amp; raw']);
        foreach ([['limit' => 1], ['page' => 2, 'limit' => 1], ['page' => 99], ['key' => 'ID', 'value' => 3],
            ['key' => 'domain', 'value' => 'Matched'], ['key' => 'domain', 'value' => "'); SELECT 1; --"]] as $input) {
            [$before] = $this->read($input, true);
            [$actual] = $this->read($input);
            $this->assertSame($before->getContent(), $actual->getContent());
        }
        [$before] = $this->read(legacy: true, adminId: 2);
        [$actual] = $this->read(adminId: 2);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([3, 1], array_column($actual->json('data.list'), 'id'));
        // Existing filter metadata includes hidden, retired and ungrouped products for all groups.
        $this->assertCount(4, $actual->json('data.base.product_list.0.clild'));
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        [$before] = $this->read(legacy: true, adminId: 2);
        [$actual] = $this->read(adminId: 2);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([], $actual->json('data.list'));
        $this->flushSession();
        $this->postJson('/admin/searchfornamelist', ['table' => 'Products', 'key' => 'ID', 'value' => 1, 'admin_id' => 1])
            ->assertOk()->assertJsonPath('status', 405);
    }

    public function test_subsequent_requests_read_fresh_catalogue_values_without_shared_group_mutation(): void
    {
        $this->catalogue(2);
        [$first] = $this->read();
        DB::table('products')->where('id', 101)->update(['name' => 'Updated &amp; raw']);
        DB::table('product_groups')->insert(['id' => 3, 'name' => 'New']);
        [$before] = $this->read(legacy: true);
        [$actual] = $this->read();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertNotSame($first->getContent(), $actual->getContent());
        $this->assertSame('Updated &amp; raw', $actual->json('data.base.product_list.0.clild.0.productname'));
        $this->assertSame($actual->json('data.base.product_list.0.clild'), $actual->json('data.base.product_list.2.clild'));
    }

    private function engine(string $engine): void
    {
        foreach (['products', 'product_groups'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function catalogue(int $size): void
    {
        foreach (array_reverse(range(1, $size)) as $id) {
            DB::table('product_groups')->insert(['id' => $id, 'name' => 'Group &amp; '.$id, 'hidden' => $id % 2]);
            DB::table('products')->insert(['id' => 100 + $id, 'gid' => $id, 'name' => 'Product &quot;'.$id.'&quot;',
                'hidden' => $id % 2, 'retired' => $id % 2]);
        }
    }

    private function host(int $id, int $uid): void
    {
        DB::table('host')->insert(['id' => $id, 'uid' => $uid, 'productid' => 101, 'domain' => 'Matched '.$id,
            'billingcycle' => 'monthly', 'domainstatus' => 'Active', 'amount' => '13.18', 'firstpaymentamount' => '15.17', 'create_time' => $id]);
    }

    private function read(array $input = [], bool $legacy = false, int $adminId = 1): array
    {
        $uri = '/admin/searchfornamelist';
        $route = Route::getRoutes()->match(Request::create($uri, 'POST'));
        $original = $route->getAction();
        if ($legacy) {
            $handler = AdminProductSearchControllerBeforeCatalogueReuse::class.'@searchfornameList';
            $route->setAction(array_replace($original, ['uses' => $handler, 'controller' => $handler]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $adminId, 'AUTH_ROLE_IDS_'.$adminId => [1]])
                ->postJson($uri, $input + ['table' => 'Products', 'key' => 'status', 'value' => 'Active', 'uid' => 99, 'admin_id' => 1])
                ->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function catalogueReads(array $queries): array
    {
        return array_values(array_filter($queries, static fn ($q) => str_contains($q['query'], 'from `shd_products`')));
    }
}
