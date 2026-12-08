<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BotNotificationDefaults
{
    public function ensure(): void
    {
        $columns = array_flip(Schema::getColumnListing('email_templates'));
        foreach ([
            ['invoice', '账单已生成', '账单 #{INVOICE_ID} 已生成', '尊敬的 {USERNAME}，账单 #{INVOICE_ID} 已生成，应付金额：{INVOICE_TOTAL_FEE}。请登录 {SYSTEM_WEB_URL} 查看。'],
            ['product', '产品开通成功', '{PRODUCT_NAME} 已开通', '{USERNAME}，您的 {PRODUCT_NAME}（{HOSTNAME}）已开通。请登录 {SYSTEM_WEB_URL} 查看。'],
            ['product', '产品终止通知', '{PRODUCT_NAME} 已终止', '{USERNAME}，您的 {PRODUCT_NAME}（{HOSTNAME}）已终止。请登录 {SYSTEM_WEB_URL} 查看。'],
            ['product', '产品续费成功', '{PRODUCT_NAME} 续费成功', '{USERNAME}，您的 {PRODUCT_NAME}（{HOSTNAME}）续费成功，到期时间：{PRODUCT_END_TIME}。'],
            ['product', '产品升降级成功', '{PRODUCT_NAME} 升降级成功', '{USERNAME}，您的 {PRODUCT_NAME}（{HOSTNAME}）升降级已完成，请登录 {SYSTEM_WEB_URL} 查看。'],
            ['product', '【管理员】产品开通失败', '{PRODUCT_NAME} 开通失败', '客户 {USERNAME} 的 {PRODUCT_NAME}（{HOSTNAME}）开通失败：{DESCRIPTION}。请登录后台查看。'],
            ['admin', '【管理员】登录失败提醒', '管理员账号登录失败', '{ADMIN_ACCOUNT_NAME}，您的账号在 {ADMIN_LOGIN_DATA_TIME} 从 {ADMIN_ACTION_IP} 登录失败：{DESCRIPTION}。'],
        ] as [$type, $name, $subject, $message]) {
            if (!DB::table('email_templates')->where('type', $type)->where('name', $name)->exists()) {
                DB::table('email_templates')->insert(array_intersect_key([
                    'type' => $type, 'name' => $name, 'subject' => $subject, 'message' => $message,
                    'attachments' => '', 'fromname' => '', 'fromemail' => '', 'copyto' => '', 'blind_copy_to' => '',
                    'disabled' => 1, 'bot_disabled' => 0, 'custom' => 0, 'language' => '', 'plaintext' => 0,
                    'create_time' => time(), 'update_time' => 0,
                ], $columns));
            }
        }
    }
}
