<?php

namespace App\Services\Bots;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BotAccountNotifications
{
    public function registered(int $uid): void
    {
        if ($uid <= 0) {
            return;
        }
        app(BotNotifications::class)->attempt(static fn () => app(BotPublisher::class)->publish(
            'account', '注册成功', 'general', $uid, 'client', $uid, 'account:registered:'.$uid, ['client_id' => $uid]));
    }

    public function accountBound(int $uid, string $action): void
    {
        if ($uid <= 0 || !in_array($action, ['bind email', 'bind phone', 'bing phone', 'bind wechat'], true)) {
            return;
        }
        app(BotNotifications::class)->attempt(static function () use ($uid, $action): void {
            $client = DB::table('clients')->where('id', $uid)->where('status', 1)->first();
            if (!$client) {
                return;
            }
            $action = $action === 'bing phone' ? 'bind phone' : $action;
            $account = match ($action) {
                'bind email' => $client->email, 'bind phone' => $client->phonenumber,
                default => $client->wechat_id > 0 ? DB::table('wechat_user')->where('id', $client->wechat_id)->value('nickname') : '',
            };
            $type = config('bind_email.'.$action) ?? match ($action) {
                'bind email' => '邮箱', 'bind phone' => '手机', default => '微信',
            };
            app(BotPublisher::class)->publish('security', '邮箱绑定通知', 'general', $uid, 'client', $uid,
                'account:bound:'.Str::uuid(), ['client_id' => $uid, 'variables' => [
                    '{EPW_TYPE}' => $type, '{EPW_ACCOUNT}' => (string) $account,
                ]]);
        });
    }

    public function loggedIn(string $ownerType, int $ownerId, string $ip, ?int $time = null): void
    {
        if (!in_array($ownerType, ['client', 'admin'], true) || $ownerId <= 0) {
            return;
        }
        app(BotNotifications::class)->attempt(function () use ($ownerType, $ownerId, $ip, $time): void {
            if ($ownerType === 'client' && DB::table('clients')->where('id', $ownerId)->where('usertype', 3)->exists()) {
                return;
            }
            $admin = $ownerType === 'admin';
            $context = [$admin ? 'admin_id' : 'client_id' => $ownerId, 'variables' => [
                $admin ? '{ADMIN_LOGIN_DATA_TIME}' : '{LOGIN_DATA_TIME}' => date('Y-m-d H:i:s', $time ?? time()),
                $admin ? '{ADMIN_ACTION_IP}' : '{ACTION_IP}' => $ip,
            ]];
            app(BotPublisher::class)->publish('security', $admin ? '【管理员】登录提醒' : '登录提醒',
                $admin ? 'admin' : 'general', $ownerId, $ownerType, $ownerId,
                'account:login:'.Str::uuid(), $context);
        });
    }

    public function loginFailed(int $adminId, string $ip, string $reason): void
    {
        if ($adminId <= 0) {
            return;
        }
        app(BotNotifications::class)->attempt(static function () use ($adminId, $ip, $reason): void {
            app(BotPublisher::class)->publish('security', '【管理员】登录失败提醒', 'admin', $adminId,
                'admin', $adminId, 'account:login-failed:'.Str::uuid(), ['admin_id' => $adminId, 'variables' => [
                    '{ADMIN_LOGIN_DATA_TIME}' => date('Y-m-d H:i:s'), '{ADMIN_ACTION_IP}' => $ip,
                    '{DESCRIPTION}' => $reason,
                ]]);
        });
    }
}
