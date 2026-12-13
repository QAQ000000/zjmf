<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AdminSession
{
    public static function isActive(Request $request, int $adminId): bool
    {
        if ((int) (AdminRequestRecord::read($adminId)['user_status'] ?? 0) !== 1) {
            return false;
        }
        $token = $request->session()->get('token');
        if ($token === null) {
            return true;
        }
        $current = AdminRequestRecord::webToken($adminId);

        return is_string($token) && is_string($current) && hash_equals($current, $token);
    }

    public static function revokeWebToken(int $adminId): void
    {
        ThinkDbBridge::name('user_token')->where('user_id', $adminId)->where('device_type', 'web')
            ->update(['token' => bin2hex(random_bytes(32)), 'expire_time' => 0]);
    }

    public static function logout(Request $request): bool
    {
        $adminId = (int) $request->session()->get('ADMIN_ID', 0);
        if (!$adminId) {
            return false;
        }

        try {
            admin_log1();
        } catch (\Throwable $error) {
            report($error);
        } finally {
            self::clear($request, $adminId);
        }

        return true;
    }

    public static function clear(Request $request, int $adminId): void
    {
        $session = $request->session();
        $session->forget([
            'ADMIN_ID', 'name', 'admin_login_info', 'token', 'AUTH_IDS_'.$adminId, 'AUTH_ROLE_IDS_'.$adminId,
            '__LOGIN_BY_CMF_ADMIN_PW__', '__SP_ADMIN_LOGIN_PAGE_SHOWED_SUCCESS__',
        ]);
        $session->regenerate(true);
        $request->attributes->remove('admin_id');
    }
}
