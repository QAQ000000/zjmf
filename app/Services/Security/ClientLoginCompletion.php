<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\DB;

class ClientLoginCompletion
{
    public function complete(array $account): array
    {
        session(['user' => $account]);
        $ip = (string) request()->ip();
        DB::table('clients')->where('id', $account['id'])->where('status', 1)
            ->update(['lastlogin' => time(), 'lastloginip' => $ip]);
        login_sms_remind($account);
        active_log_final('客户登录成功', $account['id'], 1, 0, 2);
        updateUgp($account['id']);
        $jwt = createJwt(['id' => $account['id'], 'username' => $account['username']], clientPassword: $account['password']);
        userSetCookie($jwt);

        return ['status' => 200, 'msg' => '登录成功', 'jwt' => $jwt, 'data' => ['redirect' => '/clientarea']];
    }
}
