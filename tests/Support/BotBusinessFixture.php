<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

trait BotBusinessFixture
{
    use BotNotificationFixture;

    private function businessFixture(): void
    {
        $this->createBotNotificationFixture();
        $this->createProductEditTables(['auth_rule', 'auth_access', 'role', 'role_user', 'ticket_department',
            'ticket_department_admin', 'cancel_requests', 'activity_log', 'admin_log',
            'plugin', 'message_template', 'message_template_link', 'server_groups', 'servers', 'zjmf_finance_api',
            'dcim_buy_record', 'zjmf_pushhost', 'option']);
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'bots_business']);
        DB::table('products')->where('id', 2)->update(['api_type' => 'normal', 'type' => 'other']);
        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        foreach ([2, 3, 4] as $id) {
            DB::table('user')->insert(['id' => $id, 'user_login' => 'Admin '.$id, 'user_type' => 1,
                'user_status' => 1, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0, 'only_oneself_notice' => 1]);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => 2]);
        }
        foreach (['OrderController::read', 'TicketController::ticketDetail', 'ClientsServicesController::index'] as $action) {
            $id = DB::table('auth_rule')->insertGetId(['name' => 'app\\admin\\controller\\'.$action,
                'app' => 'admin', 'type' => 'admin_url', 'status' => 1]);
            DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $id]);
        }
        DB::table('ticket_department')->insert(['id' => 8, 'name' => 'Support']);
        DB::table('ticket')->insert(['id' => 9, 'uid' => 7, 'dptid' => 8, 'tid' => '100009', 'title' => 'Question']);
        DB::table('ticket_reply')->insert(['id' => 11, 'tid' => 9, 'content' => '<p>First reply</p>', 'create_time' => time()]);
        DB::table('ticket_department_admin')->insert([
            ['admin_id' => 1, 'dptid' => 8], ['admin_id' => 2, 'dptid' => 8], ['admin_id' => 3, 'dptid' => 8],
        ]);
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('bot_bindings')->insert(['channel_id' => $this->channelId, 'owner_type' => 'admin',
                'owner_id' => $id, 'external_id' => (string) (2000 + $id), 'chat_id' => (string) (2000 + $id),
                'display_name' => 'Admin '.$id, 'preferences' => json_encode(['order' => true, 'ticket' => true, 'product' => true]),
                'created_at' => time(), 'updated_at' => time()]);
        }
        foreach ([
            ['invoice', '付款成功提醒'], ['invoice', '【管理员】订单支付完成提示'],
            ['support', '工单创建成功'], ['support', '工单已回复提醒'],
            ['admin', '【管理员】新工单提示'], ['admin', '【管理员】工单回复提示'],
            ['product', 'Service_Suspension_Notification'], ['product', 'Service_Unsuspension_Notification'],
            ['invoice', '产品到期续费提示(第二次)'], ['invoice', '订单未支付提示(第一次)'],
            ['invoice', '订单未支付提示(第二次)'], ['invoice', '订单未支付提示(第三次)'],
        ] as [$type, $name]) {
            DB::table('email_templates')->insert(['type' => $type, 'name' => $name, 'subject' => $name,
                'message' => '{USERNAME}|{INVOICE_ID}|{INVOICE_TOTAL_FEE}|{TICKET_REPLY}|{PRODUCT_NAME}', 'disabled' => 1]);
        }
        Queue::fake();
        Http::preventStrayRequests();
    }
}
