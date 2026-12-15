<?php

namespace App\Services\Clients\OpenApi;

use App\Services\Captcha\CaptchaManager;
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

    public function phoneBind(\think\Request $request)
    {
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
        $validate = new \think\Validate(["code" => "require", "email" => "require|email"]);
        $data = $request->only(["email", "code"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $email = $data["email"];
        $id = $request->uid;
        $rel_code = Cache::get("verification_code_bind_email" . $email);
        if ($rel_code === null || $rel_code != $data["code"]) {
            return json(["status" => 400, "msg" => "Verification code error or expired"]);
        }
        unset($data["code"]);
        $clientsModel = new \app\home\model\ClientsModel();
        $res = $clientsModel->where("id", $id)->find();
        if (!$res || $res["email"] === $email) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $msg = empty($res["email"]) ? lang("SUCCESS MESSAGE") : "Mailbox modified successfully";
        $data["id"] = $id;
        $log = $clientsModel->where("id", $id)->update(["email" => $email]);
        if (!$log) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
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
