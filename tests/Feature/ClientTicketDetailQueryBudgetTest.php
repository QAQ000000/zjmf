<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientTicketDetailQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'ticket', 'ticket_reply',
            'ticket_department', 'ticket_status', 'user', 'host', 'products',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'ticket-detail-query-fixture'],
            ['setting' => 'nologin_send_ticket', 'value' => '0'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1],
            ['id' => 8, 'username' => 'Reply customer', 'status' => 1],
        ]);
        DB::table('user')->insert([
            ['id' => 3, 'user_nickname' => 'Support A'],
            ['id' => 4, 'user_nickname' => 'Support B'],
        ]);
        DB::table('ticket_department')->insert(['id' => 1, 'name' => 'Support', 'hidden' => 0]);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open']);
        DB::table('ticket')->insert([
            'id' => 101, 'tid' => 101, 'uid' => 7, 'dptid' => 1, 'status' => 1,
            'name' => 'Stored owner', 'title' => 'Owned ticket', 'content' => 'Original',
            'create_time' => 10, 'priority' => 'medium', 'client_unread' => 1,
        ]);
        config(['zjmf.jwt_key' => str_repeat('ticket-detail-query-fixture', 2)]);
        $this->login();
        $this->withoutExceptionHandling();
    }

    private function login(int $uid = 7, int $contactId = 0): void
    {
        $this->withHeader('Authorization', 'Bearer '.createJwt([
            'id' => $uid, 'username' => $uid === 7 ? 'Owner' : 'Reply customer', 'contactid' => $contactId,
        ]));
    }

    public static function channels(): iterable
    {
        yield 'frontend' => ['home'];
        yield 'OpenAPI' => ['openapi'];
    }

    private function url(string $channel, string $extra = ''): string
    {
        return ($channel === 'home' ? '/ticket/detail?tid=101' : '/openapi/tickets/101?fixture=1').$extra;
    }

    private function history(string $channel, array $payload): array
    {
        return $payload['data'][$channel === 'home' ? 'list' : 'reply'];
    }

    /** @return array{array, array} */
    private function measure(string $channel): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->getJson($this->url($channel))->assertOk()->assertJsonPath('status', 200)->json();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $writes = array_values(array_filter($queries, static fn ($query) => !preg_match('/^select\b/i', $query['query'])));
        $this->assertCount(1, $writes);
        $scope = $channel === 'openapi' ? ' and `uid` = ?' : '';
        $this->assertSame('update `shd_ticket` set `client_unread` = ? where `id` = ?'.$scope, strtolower($writes[0]['query']));
        $this->assertEquals($channel === 'openapi' ? [0, 101, 7] : [0, 101], $writes[0]['bindings']);
        return [$response, $queries];
    }

    public function test_public_number_matching_another_primary_key_cannot_mix_histories_or_mark_it_read(): void
    {
        DB::table('ticket')->where('id', 101)->update(['tid' => '901', 'host_id' => 999]);
        DB::table('ticket')->insert(['id' => 901, 'tid' => '902', 'uid' => 8, 'dptid' => 1, 'client_unread' => 1]);
        foreach ([101 => 'owned', 901 => 'unrelated'] as $id => $label) {
            $uid = $id === 101 ? 7 : 8;
            DB::table('ticket_reply')->insert(['tid' => $id, 'uid' => $uid, 'content' => $label.' reply', 'create_time' => 12]);
            DB::table('ticket')->insert(['tid' => (string) ($id + 10), 'uid' => $uid, 'merged_ticket_id' => $id,
                'content' => $label.' merge', 'create_time' => 18]);
        }
        $response = $this->getJson('/openapi/tickets/901')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(2, 'data.reply')->assertJsonPath('data.ticket.host', '');
        $this->assertSame('901', (string) $response->json('data.ticket.id'));
        $this->assertArrayNotHasKey('internal_id', $response->json('data.ticket'));
        $this->assertSame(['<p>owned reply</p>', '<p>owned merge</p>'], array_column($response->json('data.reply'), 'content'));
        $this->getJson('/openapi/tickets/902')->assertJsonPath('status', 400);
        $this->assertDatabaseHas('ticket', ['id' => 101, 'client_unread' => 0]);
        $this->assertDatabaseHas('ticket', ['id' => 901, 'client_unread' => 1]);
    }

    #[DataProvider('channels')]
    public function test_ticket_detail_only_shows_the_current_owners_host(string $channel): void
    {
        DB::table('ticket')->where('id', 101)->update(['host_id' => 51]);
        DB::table('host')->insert(['id' => 51, 'productid' => 11, 'uid' => 7, 'domain' => 'fixture']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Plan']);
        $this->getJson($this->url($channel))->assertOk()->assertJsonPath('data.ticket.host', 'Plan-fixture');
        DB::table('host')->where('id', 51)->update(['uid' => 8]);
        $this->getJson($this->url($channel))->assertOk()->assertJsonPath('data.ticket.host', '')
            ->assertJsonPath('data.ticket.host_id', 0);
    }

    #[DataProvider('channels')]
    public function test_empty_history_is_valid_and_keeps_the_channel_specific_response(string $channel): void
    {
        [$payload] = $this->measure($channel);
        $history = $this->history($channel, $payload);
        $this->assertCount($channel === 'home' ? 1 : 0, $history);
        $this->assertSame('Owned ticket', $payload['data']['ticket']['title']);
        if ($channel === 'home') {
            $this->assertSame('t', $history[0]['type']);
            $this->assertSame('Owner', $history[0]['user']);
            $this->assertSame('<p>Original</p>', $history[0]['content']);
        } else {
            $this->assertSame('Open', $payload['data']['ticket']['status']);
        }
        $this->assertSame(0, DB::table('ticket')->where('id', 101)->value('client_unread'));
    }

    public static function histories(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            foreach (['asc', 'desc'] as $order) {
                yield "$channel $order" => [$channel, $order];
            }
        }
    }

    #[DataProvider('histories')]
    public function test_mixed_replies_and_merged_tickets_preserve_order_authors_and_display(string $channel, string $order): void
    {
        DB::table('configuration')->insert(['setting' => 'ticket_reply_order', 'value' => $order]);
        foreach ([
            ['id' => 1, 'create_time' => 20, 'admin' => 'Stored admin A', 'admin_id' => 3, 'uid' => 7, 'content' => '&lt;b&gt;Admin reply&lt;/b&gt;', 'attachment' => 'one.txt,two.txt'],
            ['id' => 2, 'create_time' => 25, 'admin' => '', 'admin_id' => 0, 'uid' => 8, 'content' => 'Customer reply', 'attachment' => ''],
            ['id' => 3, 'create_time' => 22, 'admin' => 'Missing admin', 'admin_id' => 999, 'uid' => 0, 'content' => 'Missing admin reply', 'attachment' => ''],
            ['id' => 4, 'create_time' => 23, 'admin' => '', 'admin_id' => 0, 'uid' => 999, 'content' => 'Missing customer reply', 'attachment' => ''],
        ] as $reply) {
            DB::table('ticket_reply')->insert($reply + ['tid' => 101]);
        }
        foreach ([
            ['id' => 201, 'create_time' => 30, 'uid' => 8, 'admin_id' => 0, 'admin' => '', 'name' => 'Stored customer', 'content' => 'Merged customer'],
            ['id' => 202, 'create_time' => 15, 'uid' => 7, 'admin_id' => 4, 'admin' => 'Stored admin B', 'name' => '', 'content' => '&lt;i&gt;Merged admin&lt;/i&gt;'],
            ['id' => 203, 'create_time' => 35, 'uid' => 999, 'admin_id' => 0, 'admin' => '', 'name' => 'Missing merged customer', 'content' => 'Missing merged customer'],
        ] as $ticket) {
            DB::table('ticket')->insert($ticket + ['merged_ticket_id' => 101]);
        }
        [$payload] = $this->measure($channel);
        $history = $this->history($channel, $payload);
        $times = array_column($history, $channel === 'home' ? 'time' : 'create_time');
        $expected = $channel === 'home' ? [10, 15, 20, 22, 23, 25, 30, 35] : [15, 20, 22, 23, 25, 30, 35];
        $this->assertSame($order === 'asc' ? $expected : array_reverse($expected), $times);
        $rows = array_column($history, null, $channel === 'home' ? 'time' : 'create_time');
        $this->assertSame('<b>Admin reply</b>', $rows[20]['content']);
        $this->assertSame('Support A', $rows[20]['user']);
        $this->assertSame('Missing admin', $rows[22]['user']);
        $this->assertSame($channel === 'home' ? 'Reply customer' : 'Owner', $rows[25]['user']);
        $this->assertSame($channel === 'home' ? '' : 'Owner', $rows[23]['user']);
        $this->assertSame('Reply customer', $rows[30]['user']);
        $this->assertSame('Support B', $rows[15]['user']);
        $this->assertSame('<i>Merged admin</i>', $rows[15]['content']);
        $this->assertSame('Missing merged customer', $rows[35]['user']);
        $this->assertCount(2, $rows[20]['attachment']);
        $this->assertStringEndsWith(config('ticket_url').'one.txt', $rows[20]['attachment'][0]);
        if ($channel === 'home') {
            $this->assertSame('Support A', $rows[20]['realname']);
            $this->assertSame('Reply customer', $rows[25]['realname']);
            $this->assertSame(lang('ADMIN'), $rows[20]['user_type']);
            $this->assertSame(lang('USER'), $rows[25]['user_type']);
        } else {
            $this->assertArrayNotHasKey('admin_id', $rows[20]);
            $this->assertArrayNotHasKey('admin', $rows[20]);
            $this->assertArrayNotHasKey('time', $rows[20]);
            $this->assertSame('admin', $rows[20]['user_type']);
            $this->assertSame('user', $rows[25]['user_type']);
        }
    }

    #[DataProvider('histories')]
    public function test_equal_timestamps_retain_the_legacy_secondary_sort(string $channel, string $order): void
    {
        DB::table('configuration')->insert(['setting' => 'ticket_reply_order', 'value' => $order]);
        foreach (['ordinary', 'merged'] as $kind) {
            DB::table('ticket_reply')->delete();
            foreach ([1 => 'Z', 2 => 'A'] as $id => $content) {
                $row = ['admin' => 'Stored support', 'admin_id' => 3, 'create_time' => 20, 'content' => $content];
                if ($kind === 'merged') {
                    DB::table('ticket')->insert($row + ['id' => 200 + $id, 'merged_ticket_id' => 101]);
                } else {
                    DB::table('ticket_reply')->insert($row + ['id' => $id, 'tid' => 101]);
                }
            }
            [$payload] = $this->measure($channel);
            $history = array_filter($this->history($channel, $payload), static fn ($row) => ($row['create_time'] ?? $row['time']) === 20);
            // Equal timestamps retain array_multisort's secondary array ordering:
            // Home/merged records compare id first; OpenAPI ordinary replies compare content.
            $this->assertSame($channel === 'openapi' && $kind === 'ordinary' ? ['A', 'Z'] : ['Z', 'A'], array_column($history, 'content'));
        }
    }

    public static function budgetShapes(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            foreach (['same', 'distinct', 'merged'] as $authors) {
                yield "$channel $authors" => [$channel, $authors];
            }
        }
    }

    #[DataProvider('budgetShapes')]
    public function test_author_queries_stay_constant_as_history_grows(string $channel, string $shape): void
    {
        $budgets = [];
        foreach ([1, 20, 100] as $size) {
            DB::table('ticket_reply')->delete();
            DB::table('ticket')->where('merged_ticket_id', 101)->delete();
            for ($index = 1; $index <= $size; $index++) {
                $adminId = $shape === 'same' ? 3 : 1000 + $index;
                if ($adminId !== 3) {
                    DB::table('user')->updateOrInsert(['id' => $adminId], ['user_nickname' => 'Support '.$index]);
                }
                $row = ['admin' => 'Stored support', 'admin_id' => $adminId, 'content' => 'Reply '.$index, 'create_time' => 100 + $index];
                if ($shape === 'merged') {
                    DB::table('ticket')->insert($row + ['id' => 1000 + $index, 'merged_ticket_id' => 101]);
                } else {
                    DB::table('ticket_reply')->insert($row + ['tid' => 101]);
                }
            }
            [$payload, $queries] = $this->measure($channel);
            $this->assertCount($size + ($channel === 'home' ? 1 : 0), $this->history($channel, $payload));
            $authorQueries = array_filter($queries, static fn ($query) => preg_match('/^select .* from `shd_user`/i', $query['query']));
            $this->assertCount(1, $authorQueries);
            $budgets[] = count($queries);
        }
        $this->assertSame($budgets[0], $budgets[1]);
        $this->assertSame($budgets[0], $budgets[2]);
        $this->assertLessThanOrEqual(13, $budgets[0]);
    }

    #[DataProvider('channels')]
    public function test_foreign_or_hidden_ticket_is_rejected_before_reading_authors_or_marking_read(string $channel): void
    {
        foreach (['foreign', 'hidden'] as $reason) {
            DB::table('ticket')->where('id', 101)->update(['uid' => $reason === 'foreign' ? 8 : 7, 'client_unread' => 1]);
            DB::table('ticket_department')->where('id', 1)->update(['hidden' => $reason === 'hidden' ? 1 : 0]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->getJson($this->url($channel, '&uid=8'))->assertOk();
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $response->assertJsonPath('status', $channel === 'home' ? 406 : 400);
            $this->assertSame(1, DB::table('ticket')->where('id', 101)->value('client_unread'));
            $this->assertCount(0, array_filter($queries, static fn ($query) => preg_match('/^(?:update|insert|delete)|from `shd_user`/i', $query['query'])));
        }
    }

    public function test_openapi_contact_requires_ticket_permission_before_marking_read(): void
    {
        DB::table('contacts')->insert(['id' => 17, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->login(contactId: 17);
        $this->getJson($this->url('openapi'))->assertOk()->assertJsonPath('status', 403);
        $this->assertSame(1, DB::table('ticket')->where('id', 101)->value('client_unread'));
        DB::table('contacts')->where('id', 17)->update(['permissions' => 'products,tickets']);
        $this->getJson($this->url('openapi'))->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(0, DB::table('ticket')->where('id', 101)->value('client_unread'));
    }
}
