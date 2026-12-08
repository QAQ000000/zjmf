<?php

namespace Tests\Feature;

use App\Jobs\SendBotJob;
use App\Services\Cron\CronTaskContext;
use App\Services\Cron\TicketTasks;
use App\Support\TicketReplySyncSignature;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotTicketNotificationParityTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->createProductEditTables(['customfields', 'customfieldsvalues', 'ticket_status', 'ticket_deliver',
            'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream', 'system_log']);
        (require database_path('migrations/2026_11_28_000013_add_upstream_event_key_to_ticket_replies.php'))->up();
        (require database_path('migrations/2026_12_02_000006_create_ticket_reply_sync_nonces_table.php'))->up();
        DB::table('ticket')->where('id', 9)->update(['host_id' => 0, 'token' => 'fixture-ticket-token', 'upstream_tid' => '8123']);
        require __DIR__.'/../Fixtures/bot_ticket_mail_boundary.php';
        $this->withoutExceptionHandling();
    }

    public function test_openapi_creation_notifies_the_owner_and_allowed_department_administrators_without_email(): void
    {
        $this->withToken(createJwt(['id' => 7, 'username' => '测试客户']))
            ->postJson('/openapi/tickets', ['department_id' => 8, 'title' => 'API question', 'content' => 'Question body'])
            ->assertOk()->assertJsonPath('status', 200);
        $ticketId = (int) DB::table('ticket')->where('title', 'API question')->value('id');
        $this->assertSame(['admin:1', 'admin:2', 'client:7'], $this->recipients());
        $this->assertSame(['ticket:created:'.$ticketId], DB::table('bot_deliveries')->distinct()->pluck('event_key')->all());
        $this->postJson('/openapi/tickets', ['department_id' => 999, 'title' => 'Invalid', 'content' => 'Ignored'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 3);
        Http::assertNothingSent();
    }

    public function test_openapi_client_reply_uses_the_exact_saved_reply_and_only_notifies_administrators(): void
    {
        $this->withToken(createJwt(['id' => 7, 'username' => '测试客户']))
            ->postJson('/openapi/tickets/100009/reply', ['content' => '<p>Actual API reply</p>'])
            ->assertOk()->assertJsonPath('status', 200);
        $replyId = (int) DB::table('ticket_reply')->where('tid', 9)->max('id');
        $this->assertSame(['admin:1', 'admin:2'], $this->recipients());
        foreach (DB::table('bot_deliveries')->get() as $delivery) {
            $this->assertSame('ticket:reply:'.$replyId, $delivery->event_key);
            $this->assertStringContainsString('Actual API reply', Crypt::decryptString($delivery->content));
            $this->assertStringNotContainsString('First reply', Crypt::decryptString($delivery->content));
        }
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_home_and_openapi_immediate_auto_replies_notify_the_client_with_each_saved_reply(): void
    {
        DB::table('ticket_department')->where('id', 8)->update(['is_open_auto_reply' => 1,
            'minutes' => 0, 'time_type' => 0, 'bz' => '<p>Immediate answer</p>']);
        $this->withToken(createJwt(['id' => 7, 'username' => '测试客户']));
        foreach ([['/openapi/tickets', 'department_id'], ['/ticket/create', 'dptid']] as [$url, $departmentKey]) {
            $this->postJson($url, [$departmentKey => 8, 'title' => 'Immediate '.$url, 'content' => 'Question'])
                ->assertOk()->assertJsonPath('status', 200);
            $ticketId = (int) DB::table('ticket')->where('title', 'Immediate '.$url)->value('id');
            $replyId = (int) DB::table('ticket_reply')->where('tid', $ticketId)->value('id');
            $delivery = DB::table('bot_deliveries')->where('event_key', 'ticket:reply:'.$replyId)->sole();
            $this->assertSame('client', $delivery->owner_type);
            $this->assertSame(7, $delivery->owner_id);
            $this->assertStringContainsString('Immediate answer', Crypt::decryptString($delivery->content));
        }
    }

    public function test_signed_upstream_retries_notify_once_and_cannot_notify_for_a_bad_signature(): void
    {
        DB::table('ticket')->where('id', 9)->update(['host_id' => 5]);
        DB::table('host')->where('id', 5)->update(['stream_info' => json_encode(['token' => 'fixture-upstream'])]);
        $payload = TicketReplySyncSignature::sign(['id' => 5, 'tid' => '8123', 'rid' => 701,
            'content' => 'Upstream response', 'attachment' => []], 'fixture-upstream');
        $this->postJson('/api/ticket_reply/sync', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/api/ticket_reply/sync', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['client:7'], $this->recipients());
        $replyId = (int) DB::table('ticket_reply')->where('upstream_event_key', '<>', '')->value('id');
        $delivery = DB::table('bot_deliveries')->sole();
        $this->assertSame('ticket:reply:'.$replyId, $delivery->event_key);
        $this->assertStringContainsString('Upstream response', Crypt::decryptString($delivery->content));
        $this->postJson('/api/ticket_reply/sync', array_replace($payload, ['content' => 'Tampered']))
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseCount('bot_deliveries', 1);
        Queue::assertPushed(SendBotJob::class, 1);
    }

    public function test_legacy_upstream_reply_notifies_only_after_authentication_and_commit(): void
    {
        $this->postJson('/api/ticket_reply', ['id' => 9, 'token' => 'invalid', 'content' => 'Ignored'])
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->postJson('/api/ticket_reply', ['id' => 9, 'token' => 'fixture-ticket-token', 'content' => 'Legacy response'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(['client:7'], $this->recipients());
        $this->assertStringContainsString('Legacy response', Crypt::decryptString(DB::table('bot_deliveries')->sole()->content));
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_cron_closure_notifies_once_after_the_closed_state_is_saved(): void
    {
        DB::table('email_templates')->insert(['type' => 'support', 'name' => '工单自动关闭提醒', 'subject' => 'Closed',
            'message' => '{TICKETNUMBER_TICKETTITLE}|{TICKET_REPLY_TIME}', 'disabled' => 1]);
        DB::table('ticket')->where('id', 9)->update(['status' => 2, 'last_reply_time' => time() - 7200]);
        $tasks = new TicketTasks(new CronTaskContext(static fn () => null));
        $tasks->ticket(['cron_ticket_close_time' => 1]);
        $tasks->ticket(['cron_ticket_close_time' => 1]);
        $ticket = DB::table('ticket')->find(9);
        $this->assertSame(4, $ticket->status);
        $this->assertSame(['client:7'], $this->recipients());
        $delivery = DB::table('bot_deliveries')->sole();
        $this->assertSame('ticket:closed:9:'.$ticket->update_time, $delivery->event_key);
        $this->assertStringContainsString(date('Y-m-d H:i:s', $ticket->update_time), Crypt::decryptString($delivery->content));
        Http::assertNothingSent();
    }

    public function test_scheduled_auto_reply_uses_its_new_reply_id_and_respects_the_ticket_subscription(): void
    {
        DB::table('ticket_department')->where('id', 8)->update(['is_open_auto_reply' => 1, 'minutes' => 0,
            'time_type' => 0, 'bz' => '<p>Automatic response</p>']);
        DB::table('ticket')->where('id', 9)->update(['is_auto_reply' => 0, 'create_time' => time() - 100]);
        $tasks = new TicketTasks(new CronTaskContext(static fn () => null));
        $tasks->autoReply();
        $tasks->autoReply();
        $replyId = (int) DB::table('ticket_reply')->where('tid', 9)->max('id');
        $this->assertSame(['client:7'], $this->recipients());
        $delivery = DB::table('bot_deliveries')->sole();
        $this->assertSame('ticket:reply:'.$replyId, $delivery->event_key);
        $this->assertStringContainsString('Automatic response', Crypt::decryptString($delivery->content));
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"ticket":false}']);
        DB::table('ticket')->where('id', 9)->update(['is_auto_reply' => 0]);
        $tasks->autoReply();
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame($replyId + 1, (int) DB::table('ticket_reply')->where('tid', 9)->max('id'));
    }

    private function recipients(): array
    {
        return DB::table('bot_deliveries')->orderBy('owner_type')->orderBy('owner_id')->get()
            ->map(static fn ($row) => $row->owner_type.':'.$row->owner_id)->all();
    }
}
