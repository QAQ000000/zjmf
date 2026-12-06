<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\IndexController;
use App\Services\Admin\Search\{ClientSearch, SearchContext, SearchMetadata};
use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminClientSearchBeforeBatch;
use Tests\Fixtures\AdminSearchMetadataBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminClientSearchBatchQueryTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'option', 'user', 'user_token', 'role', 'role_user', 'clients', 'client_groups',
            'certifi_company', 'certifi_person', 'wechat_user', 'host', 'customfields', 'customfieldsvalues',
            'products', 'product_groups', 'ticket_status', 'ticket_department', 'ticket_department_admin']);
        DB::statement('ALTER TABLE shd_host ADD KEY uid(uid)');
        DB::statement('ALTER TABLE shd_products ADD KEY gid(gid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('user')->insert(['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture seller',
            'is_sale' => 1, 'only_mine' => 1, 'user_nickname' => 'Seller &amp; two',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('customfields')->insert(['id' => 1, 'type' => 'client', 'fieldname' => 'Region']);
        DB::table('client_groups')->insert(['id' => 1, 'group_name' => 'Group', 'group_colour' => '#abc']);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open', 'color' => '#fff']);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support']);
        DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 1]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            foreach ([false, true] as $custom) {
                yield "$size custom=$custom" => [$size, $custom];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_real_authenticated_search_keeps_complete_json_with_one_page_host_aggregate(int $size, bool $custom): void
    {
        $this->seedClients($size);
        $input = ['table' => 'Client', 'key' => 'username', 'value' => 'Sample', 'limit' => $size];
        if ($custom) {
            $input['customfields'] = [1 => 'North'];
        }
        [$old, $oldQueries] = $this->read($input, true);
        [$actual, $queries] = $this->read($input);
        $this->assertSame($old->getContent(), $actual->getContent());
        $actual->assertJsonPath('total', $size)->assertJsonCount($size, 'list');
        $this->assertCount($size * 2, $this->reads($oldQueries, 'host'));
        $this->assertCount(1, $this->reads($queries, 'host'));
        $this->assertLessThanOrEqual(10, count($queries));
        foreach ($actual->json('list') as $row) {
            $this->assertSame('2(4)', $row['host_total']);
            $this->assertSame('Seller & two', $row['sale']);
            $this->assertSame('#/customer-view/abstract?id='.$row['id'], $row['url']);
        }
        fwrite(STDERR, "client search N=$size custom=$custom SQL ".count($oldQueries).' -> '.count($queries)."\n");
    }

    public function test_filtered_pages_duplicate_relations_and_hidden_host_statuses_match_the_old_response(): void
    {
        $this->seedClients(8);
        DB::table('certifi_company')->insert(['auth_user_id' => 3, 'status' => 1]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => 4, 'value' => 'North duplicate']);
        DB::table('clients')->where('id', 5)->update(['sale_id' => 999, 'username' => 'Sample &quot;five&quot;']);
        DB::table('host')->insert(['uid' => 6, 'domainstatus' => 'active']);
        DB::table('host')->where('uid', 7)->delete();
        foreach ([['page' => 2, 'limit' => 3], ['page' => 99, 'limit' => 3], ['limit' => 100, 'customfields' => [1 => 'North']],
            ['key' => 'ID', 'value' => 5, 'limit' => 1], ['value' => 'Missing']] as $input) {
            $input += ['table' => 'Client', 'key' => 'username', 'value' => 'Sample'];
            [$old] = $this->read($input, true);
            [$actual, $queries] = $this->read($input);
            $this->assertSame($old->getContent(), $actual->getContent());
            if ($actual->json('list') === []) {
                $this->assertCount(0, $this->reads($queries, 'host'));
            }
        }
    }

    public function test_anonymous_and_untrusted_scope_inputs_do_not_expand_sales_visibility(): void
    {
        $this->seedClients(4);
        DB::table('clients')->whereIn('id', [2, 4])->update(['sale_id' => 3]);
        foreach ([false, true] as $custom) {
            $input = ['table' => 'Client', 'key' => 'username', 'value' => 'Sample', 'limit' => 100,
                'uid' => 99, 'admin_id' => 1, 'only_mine' => 0];
            if ($custom) {
                $input['customfields'] = [1 => 'North'];
            }
            [$old] = $this->read($input, true, 2);
            [$actual, $queries] = $this->read($input, false, 2);
            $this->assertSame($old->getContent(), $actual->getContent());
            $actual->assertJsonPath('total', 2);
            $this->assertSame([3, 1], array_column($actual->json('list'), 'id'));
            $hostRead = $this->reads($queries, 'host')[0];
            $this->assertSame([3, 1], array_values($hostRead['bindings']));
        }
        $this->flushSession();
        $this->postJson('/admin/searchfornamelist', ['table' => 'Client', 'key' => 'username', 'value' => 'Sample'])
            ->assertOk()->assertJsonPath('status', 405);
    }

    public static function groupSizes(): array
    {
        return [[1], [20], [100]];
    }

    #[DataProvider('groupSizes')]
    public function test_search_form_group_metadata_has_one_product_read_and_matches_old(int $size): void
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            DB::table('products')->delete();
            DB::table('product_groups')->delete();
            DB::statement('ALTER TABLE shd_product_groups ENGINE='.$engine);
            DB::statement('ALTER TABLE shd_products ENGINE='.$engine);
            foreach (array_reverse(range(1, (int) $size)) as $id) {
                DB::table('product_groups')->insert(['id' => $id, 'name' => 'Group &quot;'.$id.'&quot;', 'hidden' => $id % 2]);
                DB::table('products')->insert(['id' => $id, 'gid' => $id, 'name' => 'Product &amp; '.$id,
                    'hidden' => $id % 2, 'retired' => $id % 2]);
            }
            [$old, $oldQueries] = $this->read([], true, 1, 'tablelist');
            [$actual, $queries] = $this->read([], false, 1, 'tablelist');
            $this->assertSame($old->getContent(), $actual->getContent());
            $this->assertCount((int) $size, $this->reads($oldQueries, 'products'));
            $this->assertCount(1, $this->reads($queries, 'products'));
            $actual->assertJsonCount((int) $size, 'search.product_list');
        }
    }

    public function test_search_form_preserves_empty_groups_and_multiple_hidden_or_retired_products(): void
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            DB::table('products')->delete();
            DB::table('product_groups')->delete();
            DB::statement('ALTER TABLE shd_product_groups ENGINE='.$engine);
            DB::statement('ALTER TABLE shd_products ENGINE='.$engine);
            DB::table('product_groups')->insert([
                ['id' => 3, 'name' => 'Multiple', 'hidden' => 0],
                ['id' => 1, 'name' => 'Hidden', 'hidden' => 1],
                ['id' => 2, 'name' => 'Empty', 'hidden' => 0],
            ]);
            DB::table('products')->insert([
                ['id' => 9, 'gid' => 3, 'name' => 'Inserted first', 'hidden' => 1, 'retired' => 0],
                ['id' => 2, 'gid' => 3, 'name' => 'Inserted second', 'hidden' => 0, 'retired' => 1],
                ['id' => 5, 'gid' => 1, 'name' => 'Both', 'hidden' => 1, 'retired' => 1],
                ['id' => 8, 'gid' => 999, 'name' => 'Orphan', 'hidden' => 0, 'retired' => 0],
            ]);
            [$old] = $this->read([], true, 1, 'tablelist');
            [$actual, $queries] = $this->read([], false, 1, 'tablelist');
            $this->assertSame($old->getContent(), $actual->getContent());
            $groups = array_column($actual->json('search.product_list'), 'clild', 'value');
            $this->assertCount(2, $groups[3]);
            $this->assertSame([5], array_column($groups[1], 'value'));
            $this->assertSame([], $groups[2]);
            $this->assertCount(1, $this->reads($queries, 'products'));
        }
    }

    private function seedClients(int $size): void
    {
        foreach (array_reverse(range(1, $size)) as $id) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Sample &amp; '.$id, 'sale_id' => 2,
                'groupid' => 1, 'status' => $id % 2, 'create_time' => 100 + $id]);
            DB::table('certifi_company')->insert(['auth_user_id' => $id, 'status' => 1]);
            DB::table('certifi_person')->insert(['auth_user_id' => $id, 'status' => 1]);
            DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => $id, 'value' => 'North']);
            foreach (['Active', 'Active', 'Suspended', 'Cancelled'] as $status) {
                DB::table('host')->insert(['uid' => $id, 'domainstatus' => $status]);
            }
        }
    }

    private function read(array $input, bool $legacy = false, int $adminId = 1, string $action = 'searchfornamelist'): array
    {
        $uri = '/admin/'.$action;
        $route = Route::getRoutes()->match(Request::create($uri, $action === 'tablelist' ? 'GET' : 'POST'));
        $original = $route->getAction();
        if ($legacy) {
            $handler = FrozenAdminClientSearchController::class.'@'.($action === 'tablelist' ? 'tableList' : 'searchfornameList');
            $route->setAction(array_replace($original, ['uses' => $handler, 'controller' => $handler]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $this->withSession(['ADMIN_ID' => $adminId, 'AUTH_ROLE_IDS_'.$adminId => [1]]);
            $response = $action === 'tablelist' ? $this->getJson($uri) : $this->postJson($uri, $input);
            $response->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($q) => str_contains($q['query'], 'from `shd_'.$table.'`')));
    }
}

class FrozenAdminClientSearchController extends IndexController
{
    public function searchfornameList()
    {
        $params = $this->request->param();
        $search = new AdminClientSearchBeforeBatch(new SearchContext($this->getUserCtol));
        $result = isset($params['customfields'])
            ? $search->searchClients_left_custom($params['page'] ?? 1, $params['limit'] ?? 10, $params['customfields'])
            : $search->searchClients_left($params['value'], [($params['key'] ?? '') === 'ID' ? 'cli.id' : 'cli.username'], ($params['key'] ?? '') === 'ID' ? 0 : 1, $params['page'] ?? 1, $params['limit'] ?? 10);
        return jsonrule(['status' => 200, 'total' => $result['total'], 'list' => $result['data']]);
    }

    public function tableList()
    {
        return (new AdminSearchMetadataBeforeBatch(new SearchContext($this->getUserCtol, $this->data, $this->data2)))->tableList();
    }
}
