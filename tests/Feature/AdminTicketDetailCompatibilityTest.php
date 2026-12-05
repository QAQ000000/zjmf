<?php

namespace Tests\Feature;

use App\Services\PluginManager;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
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
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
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

        $this->withSession(['ADMIN_ID' => 2, 'AUTH_ROLE_IDS_2' => '2'])
            ->json($method, '/admin/list_ticket/11')->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('msg', lang('TICKET_VIEW_NO_AUTH'));
        $this->assertSame(1, DB::table('ticket')->where('id', 11)->value('admin_unread'));
    }
}
