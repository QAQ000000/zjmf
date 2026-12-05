<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TicketController;
use App\Services\PluginManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminTicketUseCasesCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private TicketController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'ticket', 'ticket_note', 'ticket_reply', 'ticket_department',
            'ticket_department_admin', 'ticket_status', 'system_log', 'activity_log', 'admin_log',
            'customfields', 'customfieldsvalues',
        ]);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture administrator'],
            ['id' => 2, 'user_status' => 1, 'user_login' => 'Restricted administrator'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client']);
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Support']);
        DB::table('ticket_department_admin')->insert(['admin_id' => 1, 'dptid' => 3]);
        DB::table('ticket')->insert([
            'id' => 11, 'tid' => '100011', 'uid' => 7, 'dptid' => 3, 'title' => 'Fixture ticket',
            'attachment' => 'first^one.txt,second^two.txt',
        ]);
        DB::table('ticket_note')->insert(['id' => 21, 'tid' => 11, 'attachment' => 'note^one.txt,note^two.txt']);
        DB::table('ticket_reply')->insert(['id' => 31, 'tid' => 11, 'attachment' => 'reply^one.txt,reply^two.txt']);
        $this->controller = new class extends TicketController {
            public array $removed = [];
            public array $accessChecks = [];

            public function __construct()
            {
                $this->request = new \think\Request();
                $this->lang = get_system_langs();
            }

            protected function deleteAttachments($attachment = [])
            {
                $this->removed[] = $attachment;
            }

            protected function mayAccessClientId(int $uid, bool $lock = false): bool
            {
                $this->accessChecks[] = [$uid, $lock];
                return false;
            }
        };
        $this->app->instance(TicketController::class, $this->controller);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_attachment_removal_keeps_the_original_protected_callback_and_attachment_index(): void
    {
        $this->postJson('/admin/delete_ticket_attachment', ['id' => 11, 'type' => 't', 'index' => 1])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['second^two.txt'], $this->controller->removed);
        $this->assertDatabaseHas('ticket', ['id' => 11, 'attachment' => 'first^one.txt']);
        $this->postJson('/admin/delete_ticket_attachment', ['id' => 11, 'type' => 't', 'index' => 99])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', lang('TICKET_ATTACHMENT_NOT_EXIST'));
        $this->assertSame(['second^two.txt'], $this->controller->removed);
    }

    public static function childRecords(): iterable
    {
        yield 'note' => ['/admin/delete_ticket_note', 'ticket_note', 21, ['note^one.txt', 'note^two.txt']];
        yield 'reply' => ['/admin/delete_ticket_reply', 'ticket_reply', 31, ['reply^one.txt', 'reply^two.txt']];
    }

    #[DataProvider('childRecords')]
    public function test_child_removal_keeps_department_checks_before_files_and_the_protected_callback(
        string $endpoint,
        string $table,
        int $id,
        array $attachments,
    ): void {
        $this->withSession(['ADMIN_ID' => 2])->postJson($endpoint, ['id' => $id])
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame([], $this->controller->removed);
        $this->assertDatabaseHas($table, ['id' => $id]);

        $this->withSession(['ADMIN_ID' => 1])->postJson($endpoint, ['id' => $id])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([$attachments], $this->controller->removed);
        $this->assertDatabaseMissing($table, ['id' => $id]);
    }

    public function test_customer_reads_keep_overridden_scope_checks(): void
    {
        foreach (['client_ticket', 'ticket_detail_host'] as $endpoint) {
            $this->getJson('/admin/'.$endpoint.'?uid=7')->assertOk()->assertJsonPath('status', 400)
                ->assertJsonPath('msg', lang('NOT_USER_ID'));
        }
        $this->assertSame([[7, false], [7, false]], $this->controller->accessChecks);
    }

    public function test_ticket_delete_failure_rolls_back_children_before_removing_files(): void
    {
        $fail = true;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$fail): void {
            if ($fail && preg_match('/^delete\s+from\s+["`]?ticket_reply["`]?\b/i', $sql)) {
                throw new \RuntimeException('Synthetic ticket reply delete failure');
            }
        });
        try {
            $this->postJson('/admin/delete_ticket', ['id' => [11]])->assertOk()
                ->assertJsonPath('status', 406)->assertJsonPath('msg', lang('DELETE FAIL'));
        } finally {
            $fail = false;
        }
        $this->assertSame([], $this->controller->removed);
        $this->assertDatabaseHas('ticket', ['id' => 11]);
        $this->assertDatabaseHas('ticket_note', ['id' => 21]);
        $this->assertDatabaseHas('ticket_reply', ['id' => 31]);
        $this->assertSame(0, DB::transactionLevel());
    }
}
