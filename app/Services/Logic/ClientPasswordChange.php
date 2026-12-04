<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class ClientPasswordChange
{
    public static function account(Request $request): ?array
    {
        $uid = (int) $request->attributes->get('uid', 0);
        if ($uid <= 0 || (int) $request->attributes->get('contactid', 0) > 0
            || (int) $request->attributes->get('is_api', 0) !== 0
            || $request->attributes->get('auth_credential_can_change_password') !== true) {
            return null;
        }

        return ThinkDbBridge::name('clients')->field('id,password')->where('id', $uid)->where('status', 1)->find();
    }

    public static function save(array $account, string $password): bool
    {
        $uid = $account['id'];
        $changed = ThinkDbBridge::name('clients')->where('id', $uid)->where('status', 1)
            ->where('password', $account['password'])->update(['password' => cmf_password($password)]);
        if ($changed !== 1) {
            return false;
        }

        self::mark($uid);

        return true;
    }

    public static function mark(int $uid): void
    {
        // Legacy client sessions can stay valid for seven days.
        Cache::put('client_user_update_pass_'.$uid, time(), 604800);
    }
}
