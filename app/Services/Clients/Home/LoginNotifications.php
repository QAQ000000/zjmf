<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;

final class LoginNotifications
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function loginSmsReminder()
    {
        $status = \intval($this->request->post("status", 0));
        $code = \intval($this->request->post("code", 0));
        if ($status !== 0 && $status !== 1) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
        if (!isset($user["phonenumber"][0]) && !isset($user["email"][0])) {
            return json(["status" => 400, "msg" => "请先绑定手机号"]);
        }
        $data = $this->request->param();
        if ($status === 0) {
            if ($code <= 0) {
                return json(["status" => 400, "msg" => "验证码不正确"]);
            }
            $tmp = \intval(tp_cache("remind_" . $user["phone_code"] . "-" . $user["phonenumber"]));
            if ($code !== $tmp) {
                return json(["status" => 400, "msg" => "验证码不正确"]);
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
        }
        return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
    }

    public function remindSend()
    {
        return app(CaptchaManager::class)->track("allow_cancel_sms_captcha", $this->attemptRemindSend(...), clearOnSuccess: false);
    }

    private function attemptRemindSend()
    {
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_cancel_sms_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $client = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
        $mobile = $client["phone_code"] . "-" . $client["phonenumber"];
        if ($client["phone_code"] == "+86" || $client["phone_code"] == "86") {
            $phone = $client["phonenumber"];
        } else {
            if (substr($client["phone_code"], 0, 1) == "+") {
                $phone = substr($client["phone_code"], 1) . "-" . $client["phonenumber"];
            } else {
                $phone = $client["phone_code"] . "-" . $client["phonenumber"];
            }
        }
        if (\think\facade\Cache::has("remind_" . $mobile . "_time")) {
            return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
        }
        $code = mt_rand(100000, 999999);
        $params = ["code" => $code];
        $sms = new \app\common\logic\Sms();
        $ret = sendmsglimit($phone);
        if ($ret["status"] == 400) {
            return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
        }
        $result = $sms->sendSms(8, $phone, $params, false, $client["id"]);
        if ($result["status"] == 200) {
            $data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
            \App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
            tp_cache("remind_" . $mobile, $code, 300);
            \think\facade\Cache::set("remind_" . $mobile . "_time", $code, 60);
            return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
        } else {
            $msg = lang("CODE_SEND_FAIL");
            $tmp = config()["public"]["ali_sms_error_code"];
            if (isset($tmp[$result["data"]["Code"]])) {
                $msg = $tmp[$result["data"]["Code"]];
            }
            return json(["status" => 400, "msg" => $msg]);
        }
    }

    public function remindEmailSend()
    {
        return app(CaptchaManager::class)->track("allow_cancel_email_captcha", $this->attemptRemindEmailSend(...), clearOnSuccess: false);
    }

    private function attemptRemindEmailSend()
    {
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_cancel_email_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $data = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
        $validate = new \think\Validate(["email" => "require"]);
        $validate->message(["email.require" => "邮箱不能为空"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $email = trim($data["email"]);
        if (\think\facade\Validate::isEmail($email)) {
            $code = mt_rand(100000, 999999);
            if (time() - session("email_remind" . $email) >= 60) {
                $email_logic = new \app\common\logic\Email();
                $result = $email_logic->sendEmailCode($email, $code);
                session("email_remind" . $email, time());
                if ($result) {
                    tp_cache("email_remind" . $email, $code, 600);
                    return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
                } else {
                    return json(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
                }
            } else {
                return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
            }
        } else {
            return json(["status" => 400, "msg" => lang("EMAIL_ERROR")]);
        }
    }

    public function loginEmailReminder()
    {
        $status = \intval($this->request->post("status", 0));
        $code = \intval($this->request->post("code", 0));
        if ($status !== 0 && $status !== 1) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
        if (!isset($user["phonenumber"][0]) && !isset($user["email"][0])) {
            return json(["status" => 400, "msg" => "请先绑定邮箱"]);
        }
        $data = $this->request->param();
        if ($status === 0) {
            if ($code <= 0) {
                return json(["status" => 400, "msg" => "验证码不正确"]);
            }
            $tmp = \intval(tp_cache("email_remind" . $user["email"]));
            if ($code !== $tmp) {
                return json(["status" => 400, "msg" => "验证码不正确"]);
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
        }
        return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
    }
}
