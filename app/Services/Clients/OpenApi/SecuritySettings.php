<?php

namespace App\Services\Clients\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\EmailBindingVerification;
use App\Services\Clients\PhoneBindingVerification;
use App\Services\Logic\ClientPasswordChange;
use Illuminate\Support\Facades\Cache;

final class SecuritySettings
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function password()
    {
        $account = ClientPasswordChange::account(request());
        if (!$account) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }

        return app(CaptchaManager::class)->track("allow_resetpwd_captcha", fn () => $this->changePassword($account));
    }

    private function changePassword(array $account)
    {
        $data = $this->request->param();
        $hasPassword = (string) $account["password"] !== "";
        if ($error = app(CaptchaManager::class)->openApiError("allow_resetpwd_captcha", $data, "client:" . $account["id"])) {
            return json($error);
        }
        $rules = ["new_password" => "require|min:6|max:32"];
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
        $password = $data["new_password"];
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
            return json($verification);
        }
        if (!ClientPasswordChange::save($account, $password)) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"]);
        active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"], "", 2);
        return json(["status" => 200, "msg" => lang("LOGIN_UPDATE")]);
    }

    private function secondaryChallenge(string $action): ?array
    {
        $actions = explode(',', (string) configuration('second_verify_action_home'));
        if (!configuration('second_verify_home') || !array_intersect([$action, \Illuminate\Support\Str::snake($action)], $actions)) {
            return null;
        }
        $client = \App\Support\ThinkDbBridge::name('clients')->field('phone_code,phonenumber,email,second_verify')
            ->where('id', $this->request->uid)->find();
        if (empty($client['second_verify'])) {
            return null;
        }
        $enabled = explode(',', (string) configuration('second_verify_action_home_type'));
        $methods = [];
        foreach (config('second_verify_action_home_type') as $method) {
            $name = $method['name'];
            if (!in_array($name, $enabled, true)) {
                continue;
            }
            $account = $name === 'phone' ? $client['phonenumber'] : $client['email'];
            if ($account === '') {
                continue;
            }
            $key = $name === 'phone' ? $client['phone_code'].$account : $account;
            if (Cache::get('verification_success'.$key)) {
                return null;
            }
            $method['account'] = substr_replace($account, '****', 3, 4);
            $methods[] = $method;
        }
        return ['status' => 400, 'data' => ['second_verify' => $methods], 'msg' => 'This operation requires secondary verification'];
    }

    public function phoneBind(\think\Request $request)
    {
        if ($challenge = $this->secondaryChallenge(__FUNCTION__)) {
            return json($challenge);
        }
        $data = $this->request->param();
        $validate = new \think\Validate(['phone_code' => 'require', 'phone' => 'require', 'code' => 'require']);
        if (!$validate->check($data)) {
            return json(['status' => 400, 'msg' => $validate->getError()]);
        }
        $number = PhoneBindingVerification::number($data['phone_code'], $data['phone']);
        $id = (int) $request->uid;
        $client = \App\Support\ThinkDbBridge::name('clients')->find($id);
        if (!$client || $client['phonenumber'] !== '') {
            return json(['status' => 400, 'msg' => 'Please use the phone change workflow for a bound account']);
        }
        if (!$number || PhoneBindingVerification::targetInUse($id, $number)) {
            return json(['status' => 400, 'msg' => 'Please enter an available phone number']);
        }
        $verification = app(PhoneBindingVerification::class);
        if (!$verification->consume($id, 'openapi-bind', $number, $data['code'])) {
            return json(['status' => 400, 'msg' => 'Verification code error or expired']);
        }
        if (!$verification->replace($id, $client, $number)) {
            return json(['status' => 400, 'msg' => lang('ERROR MESSAGE')]);
        }
        $description = sprintf($this->lang['User_home_bind_phone_handle_success'], substr_replace($number['phone'], '****', 3, 4));
        active_logs($description, $id);
        active_logs($description, $id, '', 2);
        PhoneBindingVerification::notify($client, $number['phone']);

        return json(['status' => 200, 'msg' => lang('SUCCESS MESSAGE')]);
    }

    public function emailBind(\think\Request $request)
    {
        if ($challenge = $this->secondaryChallenge(__FUNCTION__)) {
            return json($challenge);
        }
        $validate = new \think\Validate(["code" => "require", "email" => "require|email"]);
        $data = $request->only(["email", "code"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $email = $data["email"];
        $id = $request->uid;
        $current = \App\Support\ThinkDbBridge::name('clients')->where('id', $id)->value('email');
        if ($current !== '') {
            return json(['status' => 400, 'msg' => $current === $email ? lang('ERROR MESSAGE') : 'Please use the email change workflow for a bound account']);
        }
        if (!EmailBindingVerification::consume('verification_code_bind_email'.$email, $data['code'])) {
            return json(['status' => 400, 'msg' => 'Verification code error or expired']);
        }
        if (!EmailBindingVerification::replace((int) $id, '', $email)) {
            return json(['status' => 400, 'msg' => lang('ERROR MESSAGE')]);
        }
        $data = ['email' => $email, 'id' => $id];
        $msg = lang('SUCCESS MESSAGE');
        $email_logic = new \app\common\logic\Email();
        $email_logic->sendEmailBind($email, "bind email");
        $User = \app\home\model\ClientsModel::get($id);
        $message_template_type = array_column(config("message_template_type"), "id", "name");
        $sms = new \app\common\logic\Sms();
        $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
        if ($client) {
            $params = ["username" => $User["username"], "epw_type" => "邮箱", "epw_account" => $data["email"]];
            $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
        }
        active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id);
        active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id, "", 2);
        return json(["data" => $data, "status" => 200, "msg" => $msg]);
    }

    public function loginNotice()
    {
        if ($challenge = $this->secondaryChallenge(__FUNCTION__)) {
            return json($challenge);
        }
        $type = $this->request->post("type");
        $status = \intval($this->request->post("status", 0));
        $code = \intval($this->request->post("code", 0));
        if ($status !== 0 && $status !== 1) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        if ($type == "email") {
            $user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
            if (!isset($user["email"][0])) {
                return json(["status" => 400, "msg" => "Please bind mailbox"]);
            }
            $data = $this->request->param();
            if ($status === 0) {
                if ($code <= 0) {
                    return json(["status" => 400, "msg" => "Incorrect verification code"]);
                }
                $tmp = \intval(Cache::get("verification_code_login_notice_email" . $user["email"]));
                if ($code !== $tmp) {
                    return json(["status" => 400, "msg" => "Incorrect verification code"]);
                }
            }
            $res = \App\Support\ThinkDbBridge::name("clients")->where("id", $this->request->uid)->update(["email_remind" => $status]);
            if ($res) {
                if ($status == 1) {
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid);
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid, "", 2);
                } else {
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid);
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid, "", 2);
                }
                return json(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
            } else {
                return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
        } else {
            $user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
            if (!isset($user["phonenumber"][0])) {
                return json(["status" => 400, "msg" => "Please bind mobile number"]);
            }
            $data = $this->request->param();
            if ($status === 0) {
                if ($code <= 0) {
                    return json(["status" => 400, "msg" => "Incorrect verification code"]);
                }
                $tmp = \intval(Cache::get("verification_code_login_notice_phone" . $user["phone_code"] . $user["phonenumber"]));
                if ($code !== $tmp) {
                    return json(["status" => 400, "msg" => "Incorrect verification code"]);
                }
            }
            $res = \App\Support\ThinkDbBridge::name("clients")->where("id", $this->request->uid)->update(["is_login_sms_reminder" => $status]);
            if ($res) {
                if ($status == 1) {
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid);
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid, "", 2);
                } else {
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid);
                    active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid, "", 2);
                }
                return json(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
            } else {
                return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
            }
        }
    }
}
