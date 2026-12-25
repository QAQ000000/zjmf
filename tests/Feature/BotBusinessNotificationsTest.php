<?php

namespace Tests\Feature;

use App\Jobs\SendBotJob;
use App\Services\Bots\BotNotifications;
use App\Services\Logic\Host;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Invoices;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\Renew;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

final class BotBusinessNotificationsTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
    }

    public function test_real_paid_dispatch_records_one_whole_invoice_notification_without_mail_and_replay_is_idempotent(): void
    {
        $dispatches = app(PaidInvoiceDispatches::class);
        $dispatches->record(4, false, false);
        $dispatches->record(4, false, false);
        $this->assertDatabaseCount('paid_invoice_dispatches', 1);
        $this->assertDatabaseCount('bot_deliveries', 3);
        $client = DB::table('bot_deliveries')->where('owner_type', 'client')->sole();
        $this->assertSame('invoice:paid:4:1700000000', $client->event_key);
        $this->assertStringContainsString('￥20.66元', Crypt::decryptString($client->content));
        $this->assertSame([1, 2], DB::table('bot_deliveries')->where('owner_type', 'admin')->orderBy('owner_id')->pluck('owner_id')->all());
        Queue::assertPushed(SendBotJob::class, 3);
        Http::assertNothingSent();
    }

    public function test_rolled_back_payment_has_no_robot_records_or_jobs(): void
    {
        DB::beginTransaction();
        app(PaidInvoiceDispatches::class)->record(4, false, false);
        $this->assertDatabaseCount('bot_deliveries', 3);
        Queue::assertNothingPushed();
        DB::rollBack();
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->assertDatabaseCount('paid_invoice_dispatches', 0);
        Queue::assertNothingPushed();
    }

    public function test_technical_combined_parent_never_duplicates_business_invoice_payment(): void
    {
        DB::table('invoices')->insert(['id' => 40, 'uid' => 7, 'status' => 'Paid', 'paid_time' => 1700000001,
            'type' => 'combine', 'total' => '20.66']);
        app(PaidInvoiceDispatches::class)->record(40, false, false);
        $this->assertDatabaseCount('bot_deliveries', 0);
        app(PaidInvoiceDispatches::class)->record(4, false, false);
        $this->assertDatabaseCount('bot_deliveries', 3);
        $context = app(BotNotifications::class)->invoiceContext(DB::table('invoices')->find(4));
        $this->assertSame('3', $context['variables']['{ORDER_ID}']);
        $this->assertSame(3, $context['order_id']);
    }

    public function test_draft_zero_and_paid_invoices_do_not_generate_new_payable_invoice_messages(): void
    {
        $notifications = app(BotNotifications::class);
        $notifications->invoiceCreated(4);
        DB::table('invoices')->where('id', 4)->update(['status' => 'Unpaid', 'total' => '0']);
        $notifications->invoiceCreated(4);
        $this->assertDatabaseCount('bot_deliveries', 0);
        DB::table('invoices')->where('id', 4)->update(['total' => '20.66']);
        $notifications->invoiceCreated(4);
        $notifications->invoiceCreated(4);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertStringContainsString('￥20.66元', Crypt::decryptString(DB::table('bot_deliveries')->sole()->content));
    }

    public function test_ticket_recipient_direction_department_and_exact_reply_are_preserved(): void
    {
        $notifications = app(BotNotifications::class);
        $notifications->ticketCreated(9);
        $this->assertSame(['admin:1', 'admin:2', 'client:7'], $this->recipients());
        DB::table('bot_deliveries')->delete();
        DB::table('ticket_reply')->insert(['id' => 12, 'tid' => 9, 'content' => '<p>Newer reply</p>', 'create_time' => time()]);
        $notifications->ticketReplied(9, 11, true);
        $this->assertSame(['client:7'], $this->recipients());
        $content = Crypt::decryptString(DB::table('bot_deliveries')->sole()->content);
        $this->assertStringContainsString('First reply', $content);
        $this->assertStringNotContainsString('Newer reply', $content);
        DB::table('bot_deliveries')->delete();
        $notifications->ticketReplied(9, 12, false);
        $this->assertSame(['admin:1', 'admin:2'], $this->recipients());
        DB::table('bot_deliveries')->delete();
        $notifications->ticketCreated(9, true);
        $this->assertSame(['client:7'], $this->recipients());
    }

    public function test_real_local_suspend_and_unsuspend_ignore_email_switch_and_repeated_state_is_silent(): void
    {
        $host = new Host();
        $host->is_admin = true;
        $this->assertSame(200, $host->suspend(5, 'other', 'Fixture reason', 0)['status']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Suspended']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame(200, $host->suspend(5, 'other', 'Repeated', 0)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame(200, $host->unsuspend(5, 0)['status']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertDatabaseCount('bot_deliveries', 2);
        Http::assertNothingSent();
    }

    public function test_real_create_waiting_retry_failure_and_activation_have_distinct_notifications(): void
    {
        DB::table('host')->where('id', 5)->update(['domainstatus' => 'Pending']);
        app(HostDriverDispatcher::class)->register('normal', ['create'], static fn () => ['status' => 400, 'msg' => 'Waiting', 'retryable' => true]);
        $host = new Host();
        $host->is_admin = true;
        $this->assertSame(400, $host->createFinal(5)['status']);
        $this->assertDatabaseCount('bot_deliveries', 0);
        app(HostDriverDispatcher::class)->register('normal', ['create'], static fn () => ['status' => 400, 'msg' => 'Provider rejected']);
        $this->assertSame(406, $host->createFinal(5)['status']);
        $this->assertSame(['admin:1', 'admin:2'], $this->recipients());
        DB::table('bot_deliveries')->delete();
        app(HostDriverDispatcher::class)->register('normal', ['create'], static fn () => ['status' => 200, 'msg' => 'Created']);
        $this->assertSame(200, $host->createFinal(5)['status']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Active']);
        $this->assertSame(['client:7'], $this->recipients());
        $this->assertSame(200, $host->createFinal(5)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        Http::assertNothingSent();
    }

    public function test_paid_renewal_only_notifies_after_module_completion_and_replay_is_silent(): void
    {
        $this->createProductEditTables(['renew_cycle', 'run_maping']);
        DB::table('invoice_items')->insert(['id' => 15, 'invoice_id' => 4, 'uid' => 7, 'type' => 'renew', 'rel_id' => 5]);
        DB::table('renew_cycle')->insert(['uid' => 7, 'relid' => 15, 'new_cycle' => 'monthly', 'paid' => 'Y', 'status' => 'Pending']);
        $renewal = new Renew();
        $renewal->is_admin = true;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], static fn () => ['status' => 406, 'msg' => 'Rejected']);
        $this->assertSame(406, $renewal->completePaidRenewal(15, 5)['status']);
        $this->assertDatabaseCount('bot_deliveries', 0);
        app(HostDriverDispatcher::class)->register('normal', ['renew'], static fn () => ['status' => 200, 'msg' => 'Renewed']);
        $this->assertSame(200, $renewal->completePaidRenewal(15, 5)['status']);
        $this->assertDatabaseHas('renew_cycle', ['relid' => 15, 'status' => 'Completed']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame(200, $renewal->completePaidRenewal(15, 5)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        Http::assertNothingSent();
    }

    public function test_uncertain_module_renewal_does_not_replay_or_send_a_success_notice(): void
    {
        $this->createProductEditTables(['renew_cycle', 'run_maping']);
        DB::table('invoice_items')->insert(['id' => 15, 'invoice_id' => 4, 'uid' => 7, 'type' => 'renew', 'rel_id' => 5]);
        DB::table('renew_cycle')->insert(['uid' => 7, 'relid' => 15, 'new_cycle' => 'monthly', 'paid' => 'Y', 'status' => 'Pending']);
        $renewal = new Renew();
        $renewal->is_admin = true;
        app(HostDriverDispatcher::class)->register('normal', ['renew'], static fn () => ['status' => 409, 'msg' => 'Waiting']);
        $this->assertSame(409, $renewal->completePaidRenewal(15, 5)['status']);
        app(HostDriverDispatcher::class)->register('normal', ['renew'], fn () => $this->fail('Uncertain renewal replayed'));
        $this->assertSame(409, $renewal->completePaidRenewal(15, 5)['status']);
        $this->assertDatabaseHas('renew_cycle', ['relid' => 15, 'status' => 'Pending']);
        $this->assertDatabaseCount('bot_deliveries', 0);
    }

    public function test_real_termination_notifies_after_persisting_deleted_state_without_repeating_or_forwarding_credentials(): void
    {
        $host = new Host();
        $host->is_admin = true;
        $this->assertSame(200, $host->terminate(5)['status']);
        $this->assertDatabaseHas('host', ['id' => 5, 'domainstatus' => 'Deleted']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $text = Crypt::decryptString(DB::table('bot_deliveries')->sole()->content);
        $this->assertStringContainsString('终止', $text);
        $this->assertStringNotContainsString('p<a>', $text);
        $this->assertSame(200, $host->terminate(5)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        Http::assertNothingSent();
    }

    public function test_credit_statement_creation_uses_the_same_invoice_channel_without_sending_email(): void
    {
        DB::table('invoices')->where('id', 4)->update(['use_credit_limit' => 1, 'invoice_id' => 0]);
        $result = (new Invoices())->createCreditLimitPrepayment(7);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $context = json_decode(Crypt::decryptString(DB::table('bot_deliveries')->sole()->payload), true);
        $this->assertSame($result['invoiceid'], $context['invoice_id']);
        $this->assertSame('￥20.66元', $context['variables']['{INVOICE_TOTAL_FEE}']);
        Http::assertNothingSent();
    }

    private function recipients(): array
    {
        return DB::table('bot_deliveries')->orderBy('owner_type')->orderBy('owner_id')->get()
            ->map(static fn ($row) => $row->owner_type.':'.$row->owner_id)->all();
    }

    public function test_syncing_a_suspended_product_back_to_active_is_not_a_new_opening(): void
    {
        app(BotNotifications::class)->hostChanged(5, 'created', 'sync:5', ['uid' => 7, 'domainstatus' => 'Suspended']);
        $this->assertDatabaseCount('bot_deliveries', 0);
        Queue::assertNothingPushed();
    }
}
