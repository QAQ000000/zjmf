<?php

namespace Tests\Feature;

use App\Services\Admin\Search\GlobalSearch;
use App\Services\Admin\Search\SearchContext;
use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\GlobalSearchBeforeBatch;
use Tests\Fixtures\GlobalSearchControllerBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminGlobalSearchBatchQueryTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;
    private int $adminId = 1;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Use scripts/test-mysql57.sh against isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['option', 'configuration', 'customfields', 'customfieldsvalues', 'certifi_log',
            'clients', 'user', 'user_token', 'role', 'role_user', 'products', 'product_groups', 'host', 'promo_code',
            'ticket', 'ticket_department', 'ticket_status', 'invoices']);
        DB::statement('ALTER TABLE shd_host ADD KEY uid(uid), ADD KEY productid(productid)');
        DB::statement('ALTER TABLE shd_ticket ADD KEY uid(uid), ADD KEY dptid(dptid)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 0],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture seller', 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert([
            ['id' => 8, 'sale_id' => 2, 'username' => 'Owner', 'status' => 1],
            ['id' => 9, 'sale_id' => 1, 'username' => 'Other owner', 'status' => 1],
        ]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Group']);
        DB::table('products')->insert(['id' => 11, 'gid' => 1, 'name' => 'Product &amp; <mark>name</mark>']);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Department']);
        DB::table('ticket_status')->insert([
            ['id' => 1, 'title' => 'Pending', 'color' => '#FF00FF'],
            ['id' => 2, 'title' => 'Answered', 'color' => ''],
        ]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*\(*\s*select\b/i', $sql);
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
    public function test_authenticated_global_search_preserves_complete_json_with_three_relation_reads(string $engine, int $size): void
    {
        $this->engine($engine);
        foreach (array_reverse(range(1, $size)) as $id) {
            $this->host($id);
            $this->ticket($id, ['status' => $id % 2 + 1]);
        }
        [$before, $oldQueries] = $this->read('Matched', true);
        foreach ([true, false] as $cold) {
            [$actual, $queries] = $this->read('Matched', cold: $cold);
            $this->assertFirstPage($before, $actual);
            $this->assertCount(min(20, $size), $actual['data'][0]['Products']['list']);
            $this->assertCount(min(20, $size), $actual['data'][0]['Tickets']['list']);
            $this->assertCount($size + 1, $this->reads($oldQueries, 'host'));
            $this->assertCount($size + 1, $this->reads($oldQueries, 'ticket'));
            $this->assertCount($size, $this->reads($oldQueries, 'ticket_status'));
            foreach (['host', 'ticket', 'ticket_status'] as $table) {
                $this->assertCount($table === 'ticket_status' ? 1 : 2, $this->reads($queries, $table));
            }
            foreach ($actual['data'][0]['Tickets']['list'] as $row) {
                $this->assertSame(['id', 'url', 'values2', 'status', 'title', 'values3', 'values1', 'status_color'], array_keys($row));
                $this->assertIsInt($row['id']);
                $this->assertIsString($row['url']);
            }
            fwrite(STDERR, "global search $engine n=$size cold=".(int) $cold.' SQL '.count($oldQueries).' -> '.count($queries)."\n");
        }
    }

    #[DataProvider('populations')]
    public function test_products_and_tickets_services_support_direct_keys_flags_and_empty_results_without_loop_reads(string $engine, int $size): void
    {
        $this->engine($engine);
        foreach (range(1, $size) as $id) {
            $this->host($id);
            $this->ticket($id);
        }
        $scope = new SearchContext((object) ['user' => ['id' => 1, 'is_sale' => 0], 'str' => []]);
        foreach ([['Matched', '', 0], [1, 'h.id', 0], ['192.0.2.', '', ['h.dedicatedip']], ['Missing', '', 0]] as $args) {
            $this->assertSame((new GlobalSearchBeforeBatch($scope))->searchProducts(...$args), (new GlobalSearch($scope))->searchProducts(...$args));
        }
        foreach ([['Matched', '', 0], [1, 't.id', 0], ['Ticket', '', ['t.title']], ['Missing', '', 0]] as $args) {
            $this->assertSame((new GlobalSearchBeforeBatch($scope))->searchTickets(...$args), (new GlobalSearch($scope))->searchTickets(...$args));
        }
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_orphans_repeated_titles_external_identifiers_hidden_products_and_status_values_keep_the_old_projection(string $engine): void
    {
        $this->engine($engine);
        foreach ([90, 2, 75, 1, 4] as $id) {
            $this->host($id, ['uid' => $id === 4 ? 9 : 8]);
            $this->ticket($id, ['uid' => $id === 4 ? 9 : 8, 'tid' => 'Same <&> identifier', 'title' => 'Matched repeated title', 'status' => 2]);
        }
        DB::table('host')->where('id', 75)->update(['productid' => 999]);
        DB::table('host')->where('id', 2)->update(['uid' => 999]);
        DB::table('products')->insert(['id' => 22, 'gid' => 999, 'name' => 'Orphan group']);
        $this->host(101, ['productid' => 22]);
        $this->ticket(102, ['uid' => 999]);
        $this->ticket(103, ['dptid' => 999]);
        DB::table('products')->where('id', 11)->update(['hidden' => 1, 'retired' => 1]);
        foreach (['Matched', 'Same <&>', 'Ticket', '%', '_', "'); SELECT 1; --", 'missing', '', '0'] as $value) {
            [$before] = $this->read($value, true);
            [$actual] = $this->read($value);
            $this->assertFirstPage($before, $actual);
        }
        [$actual] = $this->read('Matched');
        $this->assertSame([8, 8, 9], array_column($actual['data'][0]['Products']['list'], 'id'));
        $this->assertCount(5, $actual['data'][0]['Tickets']['list']);
        $this->assertCount(5, array_unique(array_column($actual['data'][0]['Tickets']['list'], 'url')));
        foreach ($actual['data'][0]['Tickets']['list'] as $row) {
            $this->assertStringContainsString('&tid=Same <&> identifier', $row['url']);
            $this->assertSame('Same <&> identifier-Matched repeated title', $row['values2']);
            $this->assertSame('', $row['status_color']);
        }
    }

    public function test_restricted_sales_and_empty_scope_keep_owner_visibility_and_input_cannot_override_authentication(): void
    {
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        $this->host(1);
        $this->host(2, ['uid' => 9]);
        $this->ticket(1);
        $this->ticket(2, ['uid' => 9]);
        $this->adminId = 2;
        [$before] = $this->read('Matched', true);
        [$actual] = $this->read('Matched');
        $this->assertFirstPage($before, $actual);
        $this->assertSame([8], array_column($actual['data'][0]['Products']['list'], 'id'));
        $this->assertSame([8], array_column($actual['data'][0]['Tickets']['list'], 'id'));
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        [$before] = $this->read('Matched', true);
        [$actual, $queries] = $this->read('Matched');
        $this->assertFirstPage($before, $actual);
        $this->assertSame([], $actual['data'][0]['Products']['list']);
        $this->assertSame([], $actual['data'][0]['Tickets']['list']);
        $this->assertCount(0, $this->reads($queries, 'ticket_status'));
        $this->flushSession();
        $this->getJson('/admin/searchlist?value=Matched&admin_id=1&uid=8')->assertOk()->assertJsonPath('status', 405);
    }

    public static function salesPolicies(): iterable
    {
        foreach ([0, 1] as $onlyMine) {
            foreach ([0, 1] as $ownerless) {
                yield "only_mine=$onlyMine ownerless=$ownerless" => [$onlyMine, $ownerless];
            }
        }
    }

    #[DataProvider('salesPolicies')]
    public function test_paged_sales_policy_matches_the_original_scope_for_all_five_categories(int $onlyMine, int $ownerless): void
    {
        DB::table('user')->where('id', 2)->update(['only_mine' => $onlyMine, 'cat_ownerless' => $ownerless]);
        DB::table('clients')->insert(['id' => 10, 'sale_id' => 0, 'username' => 'Matched unassigned', 'status' => 1]);
        DB::table('customfields')->insert(['id' => 1, 'type' => 'client', 'fieldname' => 'Reference']);
        foreach ([8, 9, 10] as $id) {
            $this->host($id, ['uid' => $id]);
            $this->ticket($id, ['uid' => $id]);
            DB::table('invoices')->insert(['id' => $id, 'uid' => $id, 'status' => 'Unpaid']);
            DB::table('customfieldsvalues')->insert(['fieldid' => 1, 'relid' => $id, 'value' => 'Matched reference']);
        }
        $this->adminId = 2;
        [$before] = $this->read('%', true);
        [$actual] = $this->read('%');
        $this->assertFirstPage($before, $actual);
        foreach (array_keys($before['data'][0]) as $category) {
            [$page] = $this->read('%', input: ['category' => $category, 'page' => 1]);
            $this->assertSame($actual['data'][0][$category], $page['data'][0][$category]);
        }
    }

    public function test_each_http_request_observes_current_host_owner_ticket_identifier_and_status(): void
    {
        $this->host(1);
        $this->ticket(1);
        [$first] = $this->read('Matched');
        DB::table('host')->where('id', 1)->update(['uid' => 9]);
        DB::table('ticket')->where('id', 1)->update(['tid' => 'Changed ID', 'status' => 2]);
        DB::table('ticket_status')->where('id', 2)->update(['title' => 'Changed title', 'color' => '#000000']);
        [$before] = $this->read('Matched', true);
        [$second] = $this->read('Matched', cold: false);
        $this->assertFirstPage($before, $second);
        $this->assertNotSame($first, $second);
        $this->assertStringEndsWith('&id=9', $second['data'][0]['Products']['list'][0]['url']);
        $this->assertStringEndsWith('&tid=Changed ID', $second['data'][0]['Tickets']['list'][0]['url']);
        $this->assertSame('Changed title', $second['data'][0]['Tickets']['list'][0]['status']);
    }

    public function test_missing_ticket_status_preserves_the_existing_failure_instead_of_silently_changing_response_contract(): void
    {
        $this->ticket(1, ['status' => 99]);
        foreach ([true, false] as $legacy) {
            try {
                $this->read('Matched', $legacy);
                $this->fail('Missing status must follow the existing PHP error path.');
            } catch (\ErrorException $exception) {
                $this->assertStringContainsString('Trying to access array offset on', $exception->getMessage());
            }
        }
    }

    #[DataProvider('engines')]
    public function test_custom_field_pages_keep_the_original_first_match_and_deduplicate_before_paging(string $engine): void
    {
        $this->engine($engine);
        foreach (['customfields', 'customfieldsvalues'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        DB::statement('ALTER TABLE shd_customfields ADD KEY serviceid(relid)');
        DB::statement('ALTER TABLE shd_customfieldsvalues ADD KEY fieldid_relid(fieldid,relid)');
        DB::table('customfields')->insert([
            ['id' => 90, 'type' => 'client', 'fieldname' => 'Third field'],
            ['id' => 2, 'type' => 'client', 'fieldname' => 'First field'],
            ['id' => 10, 'type' => 'client', 'fieldname' => 'Second field'],
        ]);
        foreach (array_reverse(range(100, 124)) as $id) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Owner '.$id, 'status' => 1]);
            foreach ([90, 2, 10] as $index => $field) {
                DB::table('customfieldsvalues')->insert(['id' => $id * 10 + $index, 'fieldid' => $field,
                    'relid' => $id, 'value' => 'Matched value '.$id.' field '.$field]);
            }
        }
        foreach ([false, true] as $indexed) {
            if ($indexed) {
                DB::statement('ALTER TABLE shd_customfieldsvalues ADD UNIQUE KEY customfield_subject_unique(fieldid,relid)');
            }
            DB::statement('ANALYZE TABLE shd_clients, shd_customfields, shd_customfieldsvalues');
            [$before] = $this->read('Matched', true);
            foreach ([1, 2] as $page) {
                [$actual] = $this->read('Matched', input: ['category' => 'Customfields', 'page' => $page]);
                $group = $actual['data'][0]['Customfields'];
                $this->assertSame(['Customfields'], array_keys($actual['data'][0]));
                $this->assertSame(array_slice($before['data'][0]['Customfields']['list'], ($page - 1) * 20, 20), $group['list']);
                $this->assertSame($page === 1, $group['has_more']);
                $this->assertSame($page, $group['page']);
                $this->assertSame(20, $group['page_size']);
            }
        }
    }

    #[DataProvider('engines')]
    public function test_all_category_pages_follow_the_old_bytewise_url_order_and_certification_matches(string $engine): void
    {
        $this->engine($engine);
        foreach (array_reverse(range(100, 124)) as $id) {
            DB::table('clients')->insert(['id' => $id, 'username' => 'Matched owner '.$id, 'status' => 1]);
            DB::table('invoices')->insert(['id' => $id, 'uid' => $id % 2 ? 8 : 9, 'status' => 'Unpaid']);
            $this->host($id, ['uid' => $id % 2 ? 8 : 9]);
            $this->ticket($id, ['uid' => $id % 2 ? 8 : 9]);
        }
        DB::table('certifi_log')->insert([
            ['uid' => 8, 'certifi_name' => 'Matched legal name', 'status' => 1],
            ['uid' => 9, 'certifi_name' => 'Matched legal name', 'status' => 2],
        ]);
        DB::statement('ANALYZE TABLE shd_clients, shd_host, shd_ticket, shd_invoices');
        [$before] = $this->read('%', true);
        foreach (['Client', 'Products', 'Tickets', 'Invoice'] as $key) {
            foreach ([1, 2] as $page) {
                [$actual] = $this->read('%', input: ['category' => $key, 'page' => $page]);
                $this->assertSame(array_slice($before['data'][0][$key]['list'], ($page - 1) * 20, 20), $actual['data'][0][$key]['list']);
            }
        }
        [$before] = $this->read('Matched legal name', true);
        [$actual, $queries] = $this->read('Matched legal name');
        $this->assertFirstPage($before, $actual);
        $this->assertSame([8], array_column($actual['data'][0]['Client']['list'], 'id'));
        $this->assertEmpty(array_filter($queries, static fn ($query) => preg_match('/^select\b.*?from `shd_certifi_log`/i', explode(' in (select ', $query['query'])[0]) === 1));
    }

    private function assertFirstPage(array $before, array $actual): void
    {
        if (($before['status'] ?? null) === 200) {
            foreach ($before['data'][0] as &$category) {
                $hasMore = count($category['list']) > 20;
                $category['list'] = array_slice($category['list'], 0, 20);
                $category += ['page' => 1, 'page_size' => 20, 'has_more' => $hasMore,
                    'next_page' => $hasMore ? 2 : null, 'prev_page' => null];
            }
            unset($category);
        }
        $this->assertSame($before, $actual);
    }

    private function engine(string $engine): void
    {
        foreach (['host', 'ticket', 'ticket_status', 'products', 'product_groups', 'clients', 'ticket_department'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function host(int $id, array $overrides = []): void
    {
        DB::table('host')->insert(array_replace(['id' => $id, 'uid' => 8, 'productid' => 11, 'domain' => 'Matched host '.$id,
            'dedicatedip' => '192.0.2.'.$id, 'domainstatus' => 'Active'], $overrides));
    }

    private function ticket(int $id, array $overrides = []): void
    {
        DB::table('ticket')->insert(array_replace(['id' => $id, 'uid' => 8, 'dptid' => 1, 'tid' => 'T-'.$id,
            'title' => 'Matched Ticket '.$id, 'status' => 1], $overrides));
    }

    private function read(string $value, bool $legacy = false, bool $cold = true, array $input = []): array
    {
        $uri = '/admin/searchlist';
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy) {
            $uses = GlobalSearchControllerBeforeBatch::class.'@search';
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $this->adminId, 'AUTH_ROLE_IDS_'.$this->adminId => [1]])
                ->getJson($uri.'?'.http_build_query(['value' => $value, 'admin_id' => 999, 'uid' => 999] + $input))->assertOk();
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
