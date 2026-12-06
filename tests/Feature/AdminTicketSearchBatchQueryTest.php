<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminTicketSearchControllerBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminTicketSearchBatchQueryTest extends TestCase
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
        $this->createProductEditTables(['option', 'configuration', 'customfields', 'clients', 'user', 'user_token',
            'role', 'role_user', 'ticket', 'ticket_department', 'ticket_status']);
        DB::statement('ALTER TABLE shd_ticket ADD KEY tid_c(tid), ADD KEY userid(uid), ADD KEY date(create_time),
            ADD KEY did(dptid), ADD KEY merged_ticket_id(merged_ticket_id,id), ADD KEY status(status)');
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin', 'user_nickname' => 'Admin', 'is_sale' => 0,
                'last_login_time' => time(), 'last_act_time' => time()],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Fixture seller', 'user_nickname' => 'Seller', 'is_sale' => 1,
                'last_login_time' => time(), 'last_act_time' => time()],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert([
            ['id' => 8, 'username' => 'Matched buyer', 'sale_id' => 2],
            ['id' => 9, 'username' => 'Other buyer', 'sale_id' => 1],
        ]);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Department']);
        DB::table('ticket_status')->insert([
            ['id' => 1, 'title' => 'Pending', 'color' => '#112233'],
            ['id' => 2, 'title' => 'Answered', 'color' => ''],
        ]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function engines(): iterable
    {
        yield 'InnoDB' => ['InnoDB'];
        yield 'MyISAM' => ['MyISAM'];
    }

    #[DataProvider('engines')]
    public function test_authenticated_pages_match_frozen_json_without_per_ticket_reads(string $engine): void
    {
        $this->engine($engine);
        foreach (array_reverse(range(1, 100)) as $id) {
            $this->ticket($id);
        }
        $this->read(['limit' => 1]); // Compare both implementations after framework initialization.
        foreach ([1, 20, 100] as $limit) {
            [$before, $oldQueries] = $this->read(['limit' => $limit], true);
            [$actual, $queries] = $this->read(['limit' => $limit]);
            $this->assertSame($before, $actual);
            $this->assertCount($limit, $actual['data']);
            $this->assertSame(100, $actual['sum']);
            $this->assertCount($limit + 2, $this->reads($oldQueries, 'ticket'));
            $this->assertCount(2, $this->reads($queries, 'ticket'));
            $this->assertCount(1, $this->reads($queries, 'ticket_status'));
            $this->assertSame($limit * 2 + 1, $this->returnedRows($oldQueries));
            $this->assertSame($limit + 1, $this->returnedRows($queries));
            $this->assertSame($this->reads($oldQueries, 'ticket')[0]['query'], $this->reads($queries, 'ticket')[0]['query']);
            $this->assertSame($this->reads($oldQueries, 'ticket')[0]['bindings'], $this->reads($queries, 'ticket')[0]['bindings']);
            foreach ($actual['data'] as $row) {
                $this->assertSame('#/support-ticket-detail?id='.$row['id'].'&tid='.$row['tid'], $row['url']);
                $this->assertIsInt($row['id']);
                $this->assertIsString($row['tid']);
            }
            fwrite(STDERR, "ticket search $engine page=$limit HTTP SQL ".count($oldQueries).' -> '.count($queries)
                .', ticket result rows '.($limit * 2 + 1).' -> '.($limit + 1)."\n");
        }
    }

    #[DataProvider('engines')]
    public function test_exact_like_multiselect_pagination_orphans_and_guest_projection_keep_all_fields(string $engine): void
    {
        $this->engine($engine);
        foreach ([90, 2, 75, 1, 4, 6] as $id) {
            $this->ticket($id, ['uid' => match ($id) {2 => 0, 75 => 999, 4 => 9, default => 8},
                'tid' => match ($id) {90 => 'Repeated &tid=<mark>', 2 => '', 75 => '0', 1 => 'Repeated &tid=<mark>', default => 'External '.$id},
                'flag' => $id === 4 ? 999 : ($id === 6 ? 0 : 2),
                'dptid' => $id === 4 ? 999 : 1, 'status' => $id === 6 ? 999 : ($id % 2 + 1)]);
        }
        foreach ([['limit' => 100], ['limit' => 2, 'page' => 2], ['page' => 99],
            ['key' => 'TID', 'value' => 'Repeated &tid=<mark>'], ['key' => 'status', 'value' => [1, 2]],
            ['key' => 'CID', 'value' => [1]], ['key' => 'username', 'value' => 'Matched'],
            ['key' => 'title', 'value' => '%'], ['key' => 'title', 'value' => '_'],
            ['key' => 'title', 'value' => "O'Reilly'); SELECT 1; --"], ['key' => 'title', 'value' => 'missing']] as $input) {
            [$before] = $this->read($input, true);
            [$actual, $queries] = $this->read($input);
            $this->assertSame($before, $actual);
            $this->assertCount(2, $this->reads($queries, 'ticket'));
        }
        [$actual] = $this->read(['limit' => 100]);
        $rows = array_column($actual['data'], null, 'id');
        $this->assertSame('Guest 2', $rows[2]['user_name']);
        $this->assertSame('#/support-ticket-detail?id=2&tid=', $rows[2]['url']);
        $this->assertSame('#/support-ticket-detail?id=75&tid=0', $rows[75]['url']);
        $this->assertNull($rows[75]['user_name']);
        $this->assertNull($rows[4]['department_name']);
        $this->assertSame('', $rows[4]['flag_admin']);
        $this->assertNull($rows[6]['statusColor']);
        $this->assertNull($rows[6]['status_title']);
        [$empty] = $this->read(['key' => 'TID', 'value' => 'missing']);
        $this->assertSame([], $empty['data']);
        $this->assertSame(0, $empty['sum']);
        $this->assertSame(0, $empty['max_page']);
        $this->assertCount(2, $empty['ticket_status']);
    }

    #[DataProvider('engines')]
    public function test_real_sales_scope_filters_both_count_and_page_and_input_cannot_expand_visibility(string $engine): void
    {
        $this->engine($engine);
        DB::table('user')->where('id', 2)->update(['only_mine' => 1, 'cat_ownerless' => 0]);
        $this->ticket(1);
        $this->ticket(2, ['uid' => 9]);
        $this->ticket(3, ['uid' => 0]);
        $this->adminId = 2;
        foreach ([['admin_id' => 1, 'uid' => 9], ['page' => 2, 'limit' => 1], ['key' => 'username', 'value' => 'Other']] as $input) {
            [$before] = $this->read($input, true);
            [$actual] = $this->read($input);
            $this->assertSame($before, $actual);
        }
        [$actual] = $this->read(['admin_id' => 1, 'uid' => 9]);
        $this->assertSame([1], array_column($actual['data'], 'id'));
        $this->assertSame(1, $actual['sum']);
        DB::table('clients')->where('id', 8)->update(['sale_id' => 1]);
        [$before] = $this->read([], true);
        [$actual, $queries] = $this->read([]);
        $this->assertSame($before, $actual);
        $this->assertSame([], $actual['data']);
        $this->assertSame(0, $actual['sum']);
        $this->assertCount(2, $this->reads($queries, 'ticket'));
    }

    private function engine(string $engine): void
    {
        foreach (['ticket', 'ticket_department', 'ticket_status', 'clients'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function ticket(int $id, array $attributes = []): void
    {
        DB::table('ticket')->insert(array_replace(['id' => $id, 'tid' => 'TICKET-'.$id, 'uid' => 8, 'dptid' => 1,
            'title' => 'Matched ticket '.$id, 'name' => 'Guest '.$id, 'status' => 1, 'flag' => 2,
            'create_time' => $id, 'last_reply_time' => 1700000000 + $id], $attributes));
    }

    private function read(array $input, bool $legacy = false): array
    {
        $uri = '/admin/searchfornamelist';
        $route = Route::getRoutes()->match(Request::create($uri, 'POST'));
        $original = $route->getAction();
        if ($legacy) {
            $uses = AdminTicketSearchControllerBeforeBatch::class.'@searchfornameList';
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $this->adminId, 'AUTH_ROLE_IDS_'.$this->adminId => [1]])
                ->postJson($uri, $input + ['table' => 'Tickets', 'key' => 'title', 'value' => 'Matched'])
                ->assertOk()->assertJsonPath('status', 200);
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

    private function returnedRows(array $queries): int
    {
        return array_sum(array_map(static fn ($query) => count(DB::select($query['query'], $query['bindings'])), $this->reads($queries, 'ticket')));
    }
}
