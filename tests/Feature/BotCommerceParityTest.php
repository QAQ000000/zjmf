<?php

namespace Tests\Feature;

use App\Services\Bots\BotCommerceNotifications;
use App\Services\Bots\BotDelivery;
use App\Services\Bots\BotReminders;
use App\Services\Bots\BotTrafficNotifications;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

final class BotCommerceParityTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->createProductEditTables(['accounts', 'credit', 'upgrades', 'run_maping', 'affiliates', 'affiliates_user', 'user_token']);
        DB::table('user')->where('id', 1)->update(['last_login_time' => time()]);
        foreach ([['invoice', '新订单通知'], ['invoice', '【管理员】新订单通知'], ['invoice', '账单退款提醒'],
            ['invoice', '信用额账单已生成'], ['invoice', '信用额账单逾期提醒']] as [$type, $name]) {
            DB::table('email_templates')->insert(['type' => $type, 'name' => $name, 'subject' => $name,
                'message' => '{USERNAME}|{INVOICE_ID}|{INVOICE_TOTAL_FEE}|{ORDER_TOTAL_FEE}|{REFUND_AMOUNT}', 'disabled' => 1]);
        }
    }

    public function test_new_order_is_independent_of_mail_and_scoped_to_authorized_administrators_without_duplicate_replays(): void
    {
        $service = app(BotCommerceNotifications::class);
        $service->orderCreated(5);$service->orderCreated(5);
        $this->assertSame(['admin:1', 'admin:2', 'client:7'], DB::table('bot_deliveries')->orderBy('owner_type')->orderBy('owner_id')
            ->get()->map(fn ($row) => $row->owner_type.':'.$row->owner_id)->all());
        $row = DB::table('bot_deliveries')->where('owner_type', 'client')->sole();
        $this->assertStringContainsString('4|￥20.66元', Crypt::decryptString($row->content));
        $this->assertSame('order:created:3:5', $row->event_key);
        DB::table('bot_deliveries')->delete();
        DB::table('host')->where('id', 5)->update(['billingcycle' => 'free']);
        $service->orderCreated(5);$this->assertDatabaseCount('bot_deliveries', 0);
        Http::assertNothingSent();
    }

    public function test_cli_default_refresh_preserves_all_existing_mail_and_robot_overrides_and_never_dispatches_notifications(): void
    {
        DB::table('email_templates')->where('name', '【管理员】登录失败提醒')->delete();
        DB::table('email_templates')->where('name', '产品升降级成功')->update(['bot_message' => 'Custom upgrade', 'bot_disabled' => 1]);
        $before = DB::table('email_templates')->orderBy('id')->get()->keyBy('id');
        $this->artisan('zjmf:bots:templates')->assertSuccessful();
        $this->artisan('zjmf:bots:templates')->assertSuccessful();
        foreach ($before as $id => $template) {
            $this->assertEquals($template, DB::table('email_templates')->where('id', $id)->first());
        }
        $this->assertSame($before->count() + 1, DB::table('email_templates')->count());
        $this->assertDatabaseHas('email_templates', ['name' => '【管理员】登录失败提醒', 'disabled' => 1, 'bot_disabled' => 0]);
        Queue::assertNothingPushed();Http::assertNothingSent();
    }

    public function test_new_order_amount_preserves_the_order_total_when_the_invoice_cash_due_is_reduced_by_credit(): void
    {
        DB::table('invoices')->where('id', 4)->update(['total' => '8.32', 'credit' => '12.34']);
        app(BotCommerceNotifications::class)->orderCreated(5);
        $row = DB::table('bot_deliveries')->where('owner_type', 'client')->sole();
        $text = Crypt::decryptString($row->content);
        $this->assertStringContainsString('4|￥8.32元|￥20.66元', $text);
        DB::table('bot_deliveries')->delete();
        DB::table('orders')->where('id', 3)->update(['invoiceid' => 0, 'create_time' => 1700000000]);
        DB::table('email_templates')->where('name', '新订单通知')->update(['message' => '{ORDER_ID}|{ORDER_TOTAL_FEE}|{ORDER_CREATE_TIME}']);
        app(BotCommerceNotifications::class)->orderCreated(5);
        $text = Crypt::decryptString(DB::table('bot_deliveries')->where('owner_type', 'client')->sole()->content);
        $this->assertStringContainsString('3|￥20.66元|'.date('Y-m-d H:i:s', 1700000000), $text);
    }

    public function test_real_partial_refund_sends_the_exact_noninteger_refund_once_even_when_email_is_off(): void
    {
        DB::table('accounts')->insert(['id' => 50, 'uid' => 7, 'invoice_id' => 4, 'currency' => 1, 'amount_in' => '20.66']);
        DB::table('currencies')->insert(['id' => 2, 'prefix' => '$', 'suffix' => 'USD']);
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/invoice/refund',
            ['id' => 50, 'amount' => '7.34', 'type' => 'only', 'email' => 0])->assertOk()->assertJsonPath('status', 200);
        $refund = DB::table('accounts')->where('refund', 50)->sole();
        $this->assertSame('7.34', (string) $refund->amount_out);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertStringContainsString('￥7.34元|￥7.34元', Crypt::decryptString($row->content));
        app(BotCommerceNotifications::class)->invoiceRefunded($refund->id);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->postJson('/admin/invoice/refund', ['id' => 50, 'amount' => '19.00', 'type' => 'only'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 1);
        DB::table('accounts')->where('id', $refund->id)->update(['delete_time' => 1]);
        app(BotDelivery::class)->deliver($row->id);
        $this->assertDatabaseHas('bot_deliveries', ['id' => $row->id, 'status' => 'skipped']);
        Http::assertNothingSent();
    }

    public function test_upgrade_notification_waits_for_real_fulfillment_and_honors_the_product_template_and_channel_switch(): void
    {
        DB::table('upgrades')->insert(['id' => 81, 'uid' => 7, 'relid' => 5, 'type' => 'configoptions', 'paid' => 'Y', 'status' => 'Pending']);
        (new \App\Services\Logic\RunMap())->saveMap(['host_id' => 5, 'description' => 'Pending fixture upgrade', 'paid_operation_id' => 81,
            'active_type_param' => [[], 1, 0]], 0, 100, 6);
        $service = app(BotCommerceNotifications::class);
        $service->upgradeCompleted(81, 5);$this->assertDatabaseCount('bot_deliveries', 0);
        app(HostDriverDispatcher::class)->register('normal', ['changePackage'], static fn () => ['status' => 200, 'msg' => 'Completed']);
        $result = (new Upgrade())->completePaidUpgrade(81, 5, true);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame(200, (new Upgrade())->completePaidUpgrade(81, 5, true)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        DB::table('bot_deliveries')->delete();
        DB::table('products')->where('id', 2)->update(['upgrade_email' => 100]);
        $service->upgradeCompleted(81, 5);
        $this->assertStringContainsString('密码：p<a>', Crypt::decryptString(DB::table('bot_deliveries')->sole()->content));
        DB::table('bot_deliveries')->delete();
        DB::table('email_templates')->where('id', 100)->update(['bot_disabled' => 1]);
        $service->upgradeCompleted(81, 5);$this->assertDatabaseCount('bot_deliveries', 0);
        Http::assertNothingSent();
    }

    public function test_credit_reminders_use_their_own_schedule_keep_currency_and_never_increment_email_progress(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));
        DB::table('invoices')->where('id', 4)->update(['type' => 'credit_limit', 'status' => 'Unpaid',
            'payment_status' => '', 'due_time' => now()->startOfDay()->subDays(2)->timestamp, 'due_email_times' => 0]);
        $settings = ['cron_invoice_first_overdue_email' => 2, 'cron_credit_limit_invoice_first_overdue_email' => 2];
        app(BotReminders::class)->run($settings);app(BotReminders::class)->run($settings);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame('信用额账单逾期提醒', $row->template_name);
        $this->assertStringContainsString('￥20.66元', Crypt::decryptString($row->content));
        $this->assertDatabaseHas('invoices', ['id' => 4, 'due_email_times' => 0]);
        DB::table('bot_deliveries')->delete();
        app(BotReminders::class)->run(['cron_invoice_first_overdue_email' => 2]);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->travel(2)->days();
        app(BotReminders::class)->run($settings);app(BotReminders::class)->run($settings);
        $this->assertDatabaseCount('bot_deliveries', 1);
        Http::assertNothingSent();
    }

    public function test_specific_suspension_templates_replace_the_generic_notice_without_changing_reason_or_repeating(): void
    {
        foreach (['未实名暂停提示', '信用额账单未支付暂停产品'] as $name) {
            DB::table('email_templates')->insert(['type' => 'product', 'name' => $name, 'subject' => $name, 'message' => '{DESCRIPTION}', 'disabled' => 1]);
        }
        $host = new \App\Services\Logic\Host();$host->is_admin = true;
        $this->assertSame(200, $host->suspend(5, 'uncertifi', '未实名认证')['status']);
        $this->assertSame('未实名暂停提示', DB::table('bot_deliveries')->sole()->template_name);
        DB::table('bot_deliveries')->delete();
        DB::table('host')->where('id', 5)->update(['domainstatus' => 'Active']);
        $this->assertSame(200, $host->suspend(5, 'due', '信用额逾期', 0, '信用额账单未支付暂停产品')['status']);
        $this->assertSame('信用额账单未支付暂停产品', DB::table('bot_deliveries')->sole()->template_name);
        $this->assertDatabaseHas('host', ['id' => 5, 'suspendreason' => 'due-信用额逾期']);
        $this->assertSame(200, $host->suspend(5, 'due', '重复', 0, '信用额账单未支付暂停产品')['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
    }

    public function test_missed_credit_reminders_advance_one_due_stage_per_run_without_borrowing_the_mail_counter(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));
        DB::table('invoices')->where('id', 4)->update(['type' => 'credit_limit', 'status' => 'Unpaid',
            'payment_status' => '', 'due_time' => now()->startOfDay()->subDays(10)->timestamp, 'due_email_times' => 0]);
        $settings = ['cron_credit_limit_invoice_first_overdue_email' => 2, 'cron_credit_limit_invoice_second_overdue_email' => 5,
            'cron_credit_limit_invoice_third_overdue_email' => 10];
        foreach (['first_overdue', 'second_overdue', 'third_overdue'] as $index => $stage) {
            app(BotReminders::class)->run($settings);
            $this->assertDatabaseCount('bot_deliveries', $index + 1);
            $this->assertStringEndsWith(':'.$stage, DB::table('bot_deliveries')->orderByDesc('id')->first()->event_key);
        }
        app(BotReminders::class)->run($settings);$this->assertDatabaseCount('bot_deliveries', 3);
        $this->assertDatabaseHas('invoices', ['id' => 4, 'due_email_times' => 0]);
    }

    public function test_traffic_crossing_is_independent_of_mail_and_can_recur_after_usage_is_reset(): void
    {
        $service = app(BotTrafficNotifications::class);
        $before = ['id' => 5, 'uid' => 7, 'bwusage' => 70, 'bwlimit' => 100, 'lastupdate' => 1000];
        DB::table('host')->where('id', 5)->update(['bwusage' => 95, 'bwlimit' => 100]);
        $service->crossed($before, 100, 80);$service->crossed($before, 100, 80);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $service->crossed(array_replace($before, ['bwusage' => 95, 'lastupdate' => 1001]), 100, 80);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $service->crossed(array_replace($before, ['bwusage' => 0, 'lastupdate' => 2000]), 100, 80);
        $this->assertDatabaseCount('bot_deliveries', 2);
        $service->crossed($before + ['serverid' => 99, 'dcimid' => 99], 100, 80);
        $this->assertDatabaseCount('bot_deliveries', 2);
        DB::table('host')->where('id', 5)->update(['uid' => 8]);
        $service->crossed(array_replace($before, ['lastupdate' => 3000]), 100, 80);
        $this->assertDatabaseCount('bot_deliveries', 2);
        Http::assertNothingSent();
    }
}
