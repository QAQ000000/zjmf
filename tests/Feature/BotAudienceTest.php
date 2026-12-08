<?php

namespace Tests\Feature;

use App\Services\Bots\BotAudience;
use App\Services\Bots\BotDelivery;
use App\Services\Bots\BotNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

final class BotAudienceTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
    }

    public function test_admin_scope_permission_status_and_department_remain_independent(): void
    {
        $audience = app(BotAudience::class);
        $context = ['client_id' => 7, 'host_id' => 5];
        $this->assertTrue($audience->allows('admin', 2, 'product', $context));
        $this->assertFalse($audience->allows('admin', 3, 'product', $context));
        DB::table('clients')->where('id', 7)->update(['sale_id' => 0]);
        $this->assertFalse($audience->allows('admin', 2, 'product', $context));
        DB::table('user')->where('id', 2)->update(['cat_ownerless' => 1]);
        $this->assertTrue($audience->allows('admin', 2, 'product', $context));
        DB::table('user')->where('id', 2)->update(['user_status' => 0]);
        $this->assertFalse($audience->allows('admin', 2, 'product', $context));
        DB::table('user')->where('id', 2)->update(['user_status' => 1]);
        DB::table('auth_access')->delete();
        $this->assertFalse($audience->allows('admin', 2, 'product', $context));
        $this->assertTrue($audience->allows('admin', 1, 'product', $context));
    }

    public function test_ticket_membership_and_only_self_notice_are_rechecked(): void
    {
        $audience = app(BotAudience::class);
        $context = ['client_id' => 7, 'ticket_id' => 9, 'reply_id' => 11];
        $this->assertTrue($audience->allows('admin', 2, 'ticket', $context));
        DB::table('ticket_department_admin')->where('admin_id', 2)->delete();
        $this->assertFalse($audience->allows('admin', 2, 'ticket', $context));
        DB::table('user')->where('id', 4)->update(['is_sale' => 0]);
        $this->assertFalse($audience->allows('admin', 4, 'ticket', $context));
        DB::table('ticket_department_admin')->insert(['admin_id' => 4, 'dptid' => 8]);
        $this->assertFalse($audience->allows('admin', 4, 'ticket', $context));
        DB::table('user')->where('id', 4)->update(['only_oneself_notice' => 0]);
        $this->assertTrue($audience->allows('admin', 4, 'ticket', $context));
        DB::table('ticket_reply')->where('id', 11)->update(['tid' => 123]);
        $this->assertFalse($audience->allows('admin', 4, 'ticket', $context));
    }

    public function test_client_ownership_and_queued_administrator_read_permissions_cannot_drift(): void
    {
        $audience = app(BotAudience::class);
        $context = ['client_id' => 7, 'host_id' => 5];
        $this->assertTrue($audience->allows('client', 7, 'product', $context));
        $this->assertFalse($audience->allows('client', 8, 'product', $context));
        app(BotNotifications::class)->hostCreateFailed(5, 'failure:1', 'Fixture error');
        $id = DB::table('bot_deliveries')->where('owner_type', 'admin')->where('owner_id', 2)->value('id');
        $this->assertNotNull($id);
        DB::table('clients')->where('id', 7)->update(['sale_id' => 3]);
        app(BotDelivery::class)->deliver($id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $id, 'status' => 'skipped']);
        DB::table('host')->where('id', 5)->update(['uid' => 8]);
        $this->assertFalse($audience->allows('client', 7, 'product', $context));
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        $this->assertFalse($audience->allows('client', 7, 'test', []));
        $this->assertTrue($audience->allows('admin', 2, 'test', []));
        Http::assertNothingSent();
    }
}
