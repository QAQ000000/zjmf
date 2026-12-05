<?php

namespace Tests\Feature;

use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminTicketDetailCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access',
            'clients', 'ticket', 'ticket_note', 'ticket_reply', 'ticket_transfer_log',
            'ticket_department', 'ticket_department_admin', 'customfields', 'customfieldsvalues',
        ]);
        DB::table('user')->insert([
            'id' => 1, 'user_login' => 'Fixture administrator', 'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 1, 'user_id' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client']);
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Support']);
        DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 3]);
        DB::table('ticket')->insert([
            'id' => 11, 'tid' => '100011', 'uid' => 7, 'dptid' => 3, 'title' => 'Fixture ticket',
            'content' => 'Synthetic test content', 'host_id' => 0, 'admin_unread' => 1,
        ]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function ticketStates(): iterable
    {
        $states = [
            'ordinary open' => [1, 0, 0, null, null, null],
            'ordinary answered' => [2, 0, 0, null, null, null],
            'ordinary customer reply' => [3, 0, 0, null, null, null],
            'ordinary closed' => [4, 0, 0, null, null, null],
            'downstream without replies' => [3, 1, 0, null, null, null],
            'upstream without replies' => [2, 0, 1, null, null, null],
            'downstream unrelated reply' => [3, 1, 0, [0, 0], null, null],
            'upstream unrelated reply' => [2, 0, 1, [0, 0], null, null],
            'downstream reply from another source' => [3, 1, 0, [1, 1], null, null],
            'upstream reply from another source' => [2, 0, 1, [1, 0], null, null],
            'downstream API reply' => [3, 1, 0, [1, 0], 1, '下游已回复'],
            'upstream API reply' => [2, 0, 1, [1, 1], 2, '上游已回复'],
        ];
        foreach (['GET', 'POST'] as $method) {
            foreach ($states as $name => $state) {
                yield $method.' '.$name => [$method, ...$state];
            }
        }
    }

    #[DataProvider('ticketStates')]
    public function test_ticket_detail_handles_optional_delivery_status_and_preserves_reply_states(
        string $method, int $status, int $receive, int $deliver, ?array $reply,
        ?int $deliveryStatus, ?string $deliveryTitle,
    ): void {
        DB::table('ticket')->where('id', 11)->update([
            'status' => $status, 'is_receive' => $receive, 'is_deliver' => $deliver,
        ]);
        if ($reply !== null) {
            DB::table('ticket_reply')->insert([
                'id' => 21, 'tid' => 11, 'uid' => 7, 'admin_id' => 1, 'admin' => 'Fixture administrator',
                'is_receive' => $reply[0], 'source' => $reply[1],
                'content' => 'Synthetic reply', 'create_time' => 100,
            ]);
        }
        $response = $this->json($method, '/admin/list_ticket/11')->assertOk()->assertJsonPath('status', 200);
        $ticket = $response->json('data.ticket');
        $this->assertArrayHasKey('deliver_status', $ticket);
        $this->assertArrayHasKey('deliver_status_title', $ticket);
        $this->assertSame($deliveryStatus, $ticket['deliver_status']);
        $this->assertSame($deliveryTitle, $ticket['deliver_status_title']);
        $this->assertSame($method === 'POST' ? 0 : 1, DB::table('ticket')->where('id', 11)->value('admin_unread'));
    }

    public static function requestMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'POST' => ['POST'];
    }

    #[DataProvider('requestMethods')]
    public function test_department_access_is_checked_before_marking_a_ticket_read(string $method): void
    {
        $rule = 'app\\admin\\controller\\ticketcontroller::ticketdetail';
        DB::table('user')->insert([
            'id' => 2, 'user_login' => 'Restricted administrator', 'user_status' => 1, 'last_login_time' => time(),
        ]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 2, 'user_id' => 2]);
        DB::table('auth_rule')->insert([
            'id' => 501, 'name' => $rule, 'status' => 1, 'app' => 'admin', 'type' => 'admin_url',
        ]);
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => 501]);
        $this->assertFalse(AdminAccess::isSuperAdmin(2));
        $this->assertTrue(AdminAccess::allows(2, $rule));

        DB::enableQueryLog();
        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => '2'])
            ->json($method, '/admin/list_ticket/11')->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('msg', lang('TICKET_VIEW_NO_AUTH'));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach (['clients', 'ticket_note', 'ticket_reply', 'ticket_transfer_log', 'ticket_department'] as $table) {
            $this->assertEmpty($this->selectsFrom($queries, $table));
        }
        $this->assertSame(1, DB::table('ticket')->where('id', 11)->value('admin_unread'));
    }

    public static function historySizes(): iterable
    {
        yield 'one entry' => [1];
        yield 'twenty entries' => [20];
        yield 'one hundred entries' => [100];
    }

    #[DataProvider('historySizes')]
    public function test_detail_author_and_department_queries_do_not_grow_with_history(int $size): void
    {
        DB::table('user')->where('id', 1)->update(['user_nickname' => 'Current nickname']);
        DB::table('ticket')->where('id', 11)->update(['admin_id' => 1, 'handle' => 1, 'status' => 3, 'is_receive' => 1]);
        foreach (range(1, $size) as $i) {
            DB::table('user')->insert(['id' => 10 + $i, 'user_login' => 'Login '.$i, 'user_nickname' => 'Nickname '.$i]);
            DB::table('clients')->insert(['id' => 500 + $i, 'username' => 'Client '.$i]);
            DB::table('ticket_department')->insert(['id' => 200 + $i, 'name' => 'Department '.$i]);
            DB::table('ticket_note')->insert(['tid' => 11, 'admin' => 'Note author '.$i, 'content' => 'Note '.$i, 'create_time' => 100 + $i]);
            DB::table('ticket_reply')->insert([
                'tid' => 11, 'uid' => 500 + $i, 'admin_id' => 10 + $i, 'admin' => 'Reply author '.$i,
                'content' => 'Reply '.$i, 'create_time' => 200 + $i, 'is_receive' => 1, 'source' => 0,
            ]);
            DB::table('ticket')->insert([
                'id' => 1000 + $i, 'merged_ticket_id' => 11, 'uid' => 500 + $i, 'dptid' => 200 + $i,
                'content' => 'Merged '.$i, 'create_time' => 300 + $i,
            ]);
            DB::table('ticket_transfer_log')->insert([
                'tid' => 11, 'mode' => 1, 'handle' => 10 + $i, 'old_handle' => 1,
                'dptid' => 200 + $i, 'old_dptid' => 3, 'create_time' => 400 + $i,
            ]);
        }
        DB::enableQueryLog();
        $response = $this->getJson('/admin/list_ticket/11')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.ticket.deliver_status', 1)->assertJsonCount(1 + 4 * $size, 'data.list');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach (['clients', 'ticket_department', 'ticket_note', 'ticket_reply', 'ticket_transfer_log'] as $table) {
            $this->assertCount(1, $this->selectsFrom($queries, $table), $table);
        }
        $this->assertCount(2, $this->selectsFrom($queries, 'ticket'));
        $this->assertLessThanOrEqual(3, count($this->selectsFrom($queries, 'user')));
        $list = collect($response->json('data.list'));
        $this->assertSame('Nickname '.$size, $list->firstWhere('content', 'Reply '.$size)['user']);
        $this->assertSame('Client '.$size, $list->firstWhere('content', 'Merged '.$size)['user']);
        $this->assertSame('Current nickname', $list->firstWhere('content', 'Note '.$size)['realname']);
        $this->assertSame('Support(Fixture administrator)', $list->where('type', 'log')->first()['to']);
        $this->assertSame(1, DB::table('ticket')->where('id', 11)->value('admin_unread'));
    }

    public function test_history_keeps_deleted_authors_fallbacks_and_does_not_include_unrelated_replies(): void
    {
        DB::table('ticket')->where('id', 11)->update(['status' => 3, 'is_receive' => 1]);
        DB::table('ticket_reply')->insert([
            ['id' => 21, 'tid' => 11, 'uid' => 999, 'admin_id' => 999, 'admin' => 'Deleted administrator', 'content' => 'Missing admin', 'create_time' => 200, 'is_receive' => 1, 'source' => 0],
            ['id' => 22, 'tid' => 11, 'uid' => 999, 'admin_id' => 0, 'admin' => '', 'content' => 'Missing client', 'create_time' => 100, 'is_receive' => 0, 'source' => 0],
            ['id' => 23, 'tid' => 999, 'uid' => 7, 'admin_id' => 1, 'admin' => 'Other ticket', 'content' => 'Unrelated', 'create_time' => 300, 'is_receive' => 1, 'source' => 0],
        ]);
        $response = $this->getJson('/admin/list_ticket/11')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.ticket.deliver_status', null)->assertJsonCount(3, 'data.list');
        $list = collect($response->json('data.list'));
        $this->assertSame('Deleted administrator', $list->firstWhere('content', 'Missing admin')['user']);
        $this->assertSame('', $list->firstWhere('content', 'Missing admin')['realname']);
        $this->assertSame('', $list->firstWhere('content', 'Missing client')['user']);
        $this->assertSame([0, 100, 200], $list->pluck('time')->all());
        DB::table('configuration')->insert(['setting' => 'ticket_reply_order', 'value' => 'desc']);
        $this->assertSame([200, 100, 0], array_column($this->getJson('/admin/list_ticket/11')
            ->assertOk()->json('data.list'), 'time'));
    }

    public function test_statistics_aggregate_inclusive_dates_ratings_zero_admins_and_legacy_tie_order(): void
    {
        foreach (range(2, 6) as $id) {
            DB::table('user')->insert(['id' => $id, 'user_login' => 'Administrator '.$id, 'user_nickname' => 'Name '.$id]);
            if ($id !== 6) {
                DB::table('ticket_department_admin')->insert(['admin_id' => $id, 'dptid' => 3]);
            }
        }
        DB::table('ticket_department_admin')->insert([['admin_id' => 2, 'dptid' => 4], ['admin_id' => 99, 'dptid' => 3]]);
        foreach ([[2, 4, 100], [2, 1, 200], [4, 4, 150], [5, 4, 150], [6, 4, 150], [2, 4, 99], [2, 4, 201]] as $i => [$admin, $status, $time]) {
            DB::table('ticket')->insert(['id' => 21 + $i, 'handle' => $admin, 'status' => $status, 'create_time' => $time]);
        }
        foreach ([[2, 1, 100], [2, 2, 200], [2, 5, 150], [2, 0, 150], [2, -1, 150], [2, 6, 150], [4, 3, 150], [5, 3, 150], [6, 5, 150], [2, 5, 99], [2, 5, 201]] as [$admin, $star, $time]) {
            DB::table('ticket_reply')->insert(['tid' => 11, 'admin_id' => $admin, 'star' => $star, 'create_time' => $time]);
        }
        $expected = [];
        foreach (range(1, 5) as $id) {
            $expected[] = [
                'id' => $id, 'user_login' => $id === 1 ? 'Fixture administrator' : 'Administrator '.$id,
                'user_nickname' => $id === 1 ? '' : 'Name '.$id,
                'ticket_count' => $id === 2 ? 2 : (int) ($id >= 4),
                'ticket_close' => (int) in_array($id, [2, 4, 5]), 'ticket_star_count' => 0,
                'ticket_star_sum' => $id === 2 ? 13 : ($id >= 4 ? 3 : 0),
                'ticket_star_1' => (int) ($id === 2), 'ticket_star_2' => (int) ($id === 2),
                'ticket_star_3' => (int) ($id >= 4), 'ticket_star_4' => 0, 'ticket_star_5' => (int) ($id === 2),
            ];
        }
        foreach (['ticket_count', 'ticket_star_sum', 'ticket_star_1', 'ticket_star_2', 'ticket_star_3', 'ticket_star_4', 'ticket_star_5', 'invalid'] as $order) {
            foreach (['asc', 'desc'] as $sort) {
                $rows = $expected;
                $column = array_column($rows, $order === 'invalid' ? 'ticket_count' : $order);
                array_multisort($column, $sort === 'desc' ? SORT_DESC : SORT_ASC, $rows);
                DB::flushQueryLog();
                DB::enableQueryLog();
                $response = $this->getJson('/admin/ticket_statistics?'.http_build_query([
                    'start' => 100, 'end' => 200, 'limit' => 2, 'page' => 2, 'order' => $order, 'sort' => $sort,
                ]))->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.sum', 5)
                    ->assertJsonPath('data.max_page', 3);
                $queries = DB::getQueryLog();
                DB::disableQueryLog();
                $this->assertSame(array_slice($rows, 2, 2), $response->json('data.list'), $order.' '.$sort);
                $statistics = array_filter($queries, static fn (array $query): bool =>
                    str_starts_with($query['query'], 'select') && str_contains($query['query'], '`ticket_department_admin`'));
                $this->assertCount(2, $statistics);
                $this->assertEmpty($this->selectsFrom($queries, 'ticket'));
                $this->assertEmpty($this->selectsFrom($queries, 'ticket_reply'));
            }
        }
        $this->getJson('/admin/ticket_statistics?start=300&end=200')->assertOk()
            ->assertJsonPath('data.list.0.ticket_count', 0)->assertJsonPath('data.list.0.ticket_star_sum', 0)
            ->assertJsonPath('data.sum', 5);
        DB::table('ticket_department_admin')->delete();
        $this->getJson('/admin/ticket_statistics?start=100&end=200')->assertOk()
            ->assertJsonPath('data.list', [])->assertJsonPath('data.sum', 0)->assertJsonPath('data.max_page', 0);
    }

    #[DataProvider('historySizes')]
    public function test_statistics_queries_stay_constant_as_admins_and_history_grow(int $size): void
    {
        foreach (range(1, $size) as $i) {
            $admin = 10 + $i;
            DB::table('user')->insert(['id' => $admin, 'user_login' => 'Administrator '.$i]);
            DB::table('ticket_department_admin')->insert(['admin_id' => $admin, 'dptid' => 3]);
            DB::table('ticket')->insert(['handle' => $admin, 'create_time' => 100, 'status' => 4]);
            DB::table('ticket_reply')->insert(['admin_id' => $admin, 'create_time' => 100, 'star' => 5]);
        }
        foreach (Schema::getTables(DB::connection()->getDatabaseName()) as $table) {
            Schema::rename($table['name'], 'shd_'.$table['name']);
        }
        DB::connection()->setTablePrefix('shd_');
        DB::enableQueryLog();
        $this->getJson('/admin/ticket_statistics?start=100&end=200&limit=1')->assertOk()
            ->assertJsonPath('data.sum', $size + 1)->assertJsonCount(1, 'data.list')
            ->assertJsonPath('data.list.0.id', 11)->assertJsonPath('data.list.0.ticket_count', 1)
            ->assertJsonPath('data.list.0.ticket_close', 1)->assertJsonPath('data.list.0.ticket_star_sum', 5);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $statistics = array_filter($queries, static fn (array $query): bool =>
            str_starts_with($query['query'], 'select') && str_contains($query['query'], '`shd_ticket_department_admin`'));
        $this->assertCount(2, $statistics);
        $this->assertEmpty($this->selectsFrom($queries, 'shd_ticket'));
        $this->assertEmpty($this->selectsFrom($queries, 'shd_ticket_reply'));
    }

    private function selectsFrom(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            preg_match('/^select\b.*?\bfrom\s+[`"]?(\w+)[`"]?(?:\s|$)/is', $query['query'], $match) === 1
                && $match[1] === $table));
    }
}
