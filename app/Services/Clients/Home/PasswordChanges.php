<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Logic\ClientPasswordChange;

final class PasswordChanges
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function modifyPassword()
    {
        $account = ClientPasswordChange::account(request());
        if (!$this->request->isPost() || !$account) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }

        $data = $this->request->param();
        $hasPassword = (string) $account["password"] !== "";
        $captchaAction = $hasPassword ? "allow_resetpwd_captcha" : "allow_setpwd_captcha";
        return app(CaptchaManager::class)->track($captchaAction, fn () => $this->changePassword($account, $data, $hasPassword, $captchaAction));
    }

    private function changePassword(array $account, array $data, bool $hasPassword, string $captchaAction)
    {
        if (!app(CaptchaManager::class)->verifyIfRequired($captchaAction)) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $rules = ["password" => "require|min:6|max:32", "re_password" => "require|min:6|max:32"];
        if ($hasPassword) {
            $rules["old_password"] = "require|min:6|max:32";
        }
        foreach (array_keys($rules) as $field) {
            if (!is_string($data[$field] ?? null)) {
                return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
            }
        }
        $validate = new \think\Validate($rules);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $password = $data["password"];
        if ($password !== $data["re_password"]) {
            return json(["status" => 400, "msg" => lang("两次输入密码不一致")]);
        }
        if ($hasPassword && !cmf_compare_password($data["old_password"], $account["password"])) {
            return json(["status" => 400, "msg" => lang("LOGIN_NO")]);
        }
        if ($hasPassword && cmf_compare_password($password, $account["password"])) {
            return json(["status" => 400, "msg" => lang("LOGIN_NEW_SAME")]);
        }
        if (!is_string($data["code"] ?? "") && !is_int($data["code"])) {
            return json(["status" => 400, "msg" => "验证码错误"]);
        }
        $verification = secondVerifyResultHome("modify_password");
        if ($verification["status"] !== 200) {
            return jsons($verification);
        }
        if (!ClientPasswordChange::save($account, $password)) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"]);
        active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"], "", 2);
        return json(["status" => 200, "msg" => lang("LOGIN_UPDATE")]);
    }
}
