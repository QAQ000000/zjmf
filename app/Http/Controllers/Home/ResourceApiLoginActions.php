<?php

namespace App\Http\Controllers\Home;

use App\Services\Security\ResourceApiLoginLimiter;

trait ResourceApiLoginActions
{
    /**
     * @title api接口登录、验证
     * @url /zjmf_api_login
     * @method post
     * @param .name:username type:string require:1 desc:手机号或邮箱
     * @param .name:password type:string require:1 desc:API密码
     */
    public function zjmfApiLogin()
    {
        if (!judgeApiIs()) {
            return jsons(['status' => 400, 'msg' => '无法访问']);
        }
        if (!$this->request->isPost()) {
            return jsons(['status' => 400, 'msg' => lang('ERROR MESSAGE')]);
        }
        $data = $this->request->param();
        $validate = new \think\Validate(['username' => 'require|length:4,20', 'password' => 'require']);
        if ((!is_string($data['username'] ?? null) && !is_int($data['username'] ?? null))
            || (!is_string($data['password'] ?? null) && !is_int($data['password'] ?? null))
            || !$validate->check($data)) {
            return jsons(['status' => 400, 'msg' => '鉴权失败']);
        }
        $username = trim((string) $data['username']);
        $password = trim((string) $data['password']);
        $ip = (string) request()->ip();
        $limiter = app(ResourceApiLoginLimiter::class);
        if (($retry = $limiter->retryAfter($username, $ip)) > 0) {
            return $this->resourceApiLoginLimited($retry);
        }
        $result = $this->checkApiUser($username);
        if (!$result) {
            return $this->resourceApiLoginFailure($username, $ip, lang('鉴权失败'));
        }
        if ($result['api_open'] != 1) {
            return $this->resourceApiLoginFailure($username, $ip, lang('供应商api功能已关闭'));
        }
        if (aesPasswordEncode($password) != $result['api_password']) {
            return $this->resourceApiLoginFailure($username, $ip, lang('鉴权失败'));
        }

        \App\Support\ThinkDbBridge::name('clients')->where('id', $result['id'])->update([
            'lastlogin' => time(), 'lastloginip' => $ip,
        ]);
        $userinfo = ['id' => $result['id'], 'username' => $result['username'], 'is_api' => 1];
        active_logs(sprintf($this->lang['User_api_login'], 'api鉴权登录', $username, $userinfo['id']), $userinfo['id'], 1);
        active_logs(sprintf($this->lang['User_api_login'], 'api鉴权登录', $username, $userinfo['id']), $userinfo['id'], 1, 2);
        $limiter->clearPair($username, $ip);
        return jsons(['jwt' => createJwt($userinfo), 'status' => 200, 'msg' => '鉴权成功']);
    }

    private function resourceApiLoginFailure(string $username, string $ip, string $message)
    {
        $retry = app(ResourceApiLoginLimiter::class)->recordFailure($username, $ip);
        return $retry > 0 ? $this->resourceApiLoginLimited($retry) : jsons(['status' => 400, 'msg' => $message]);
    }

    private function resourceApiLoginLimited(int $retry)
    {
        return jsons(['status' => 400, 'msg' => '尝试次数过多，请稍后重试', 'retry_after' => $retry]);
    }

    private function checkApiUser(string $username): array
    {
        $field = str_contains($username, '@') ? 'email' : 'phonenumber';
        return \App\Support\ThinkDbBridge::name('clients')->where($field, $username)->find() ?: [];
    }
}
