<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;

final class PhoneBinding
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function checkOriginPhone()
    {
        $data = [];
        $uid = request()->uid;
        $phone = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email")->where("id", $uid)->where("status", 1)->find();
        $data["tel"] = $phone;
        $data["country_code"] = getCountryCode();
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function bind_phone_send()
    {
        return app(CaptchaManager::class)->track("allow_phone_bind_captcha", $this->attemptBindPhoneSend(...), clearOnSuccess: false);
    }

    private function attemptBindPhoneSend()
    {
        $agent = $this->request->header("user-agent");
        if (strpos($agent, "Mozilla") === false) {
            return json(["status" => 400, "msg" => "短信发送失败1"]);
        }
        if ($this->request->isPost()) {
            $validate = new \think\Validate(["phone" => "require"]);
            $data = $this->request->param();
            if (!app(CaptchaManager::class)->verifyIfRequired("allow_phone_bind_captcha")) {
                return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
            }
            if (!$validate->check($data)) {
                return jsons(["status" => 400, "msg" => $validate->getError()]);
            }
            $id = $this->request->uid;
            $clientsModel = new \app\home\model\ClientsModel();
            $res = $clientsModel->where("phonenumber", $data["phone"])->find();
            if (!empty($res)) {
                if ($res["phonenumber"] == $data["phone"]) {
                    return jsons(["status" => 400, "msg" => "该手机号已绑定，无需重复操作"]);
                }
                if ($res["id"] != $id) {
                    return jsons(["status" => 400, "msg" => "绑定失败"]);
                }
            }
            $phone_code = trim($data["phone_code"]);
            $mobile = trim($data["phone"]);
            $rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
            if ($rangeTypeCheck["status"] == 400) {
                return jsonrule($rangeTypeCheck);
            }
            $prefix = "bind_phone";
            $result = $this->sendPhoneCode($phone_code, $mobile, $prefix, $id);
            return $result;
        }
        return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
    }

    public function bind_phone_handle()
    {
        $validate = new \think\Validate(["phone_code" => "require", "phone" => "require", "code" => "require"]);
        $data = $this->request->param();
        if (!$validate->check($data)) {
            return jsons(["status" => 400, "msg" => $validate->getError()]);
        }
        $mobile = $data["phone"];
        $id = $this->request->uid;
        $clientsModel = new \app\home\model\ClientsModel();
        $res = $clientsModel->where("phonenumber", $data["phone"])->find();
        if (!empty($res)) {
            if ($res["id"] != $id) {
                return jsons(["status" => 400, "msg" => "该手机号已被他人绑定，请检查"]);
            }
            if ($res["phonenumber"] == $data["phone"]) {
                return jsons(["status" => 400, "msg" => "你已绑定该手机号，无需重复操作"]);
            }
        }
        $code = $data["code"];
        $rel_code = tp_cache("bind_phone" . $mobile);
        if (!isset($rel_code)) {
            return json(["status" => 400, "msg" => "过期的验证"]);
        }
        if ($code != $rel_code) {
            return json(["status" => 400, "msg" => "验证码错误"]);
        }
        $User = \app\home\model\ClientsModel::get($id);
        $where = ["id" => $id];
        $res = $User->save(["phonenumber" => $mobile, "phone_code" => $data["phone_code"]], $where);
        if ($res) {
            \think\facade\Cache::rm("bind_phone" . $mobile);
            $email_logic = new \app\common\logic\Email();
            $email_logic->sendEmailBind($res["email"] ?? "", "bind phone");
            $message_template_type = array_column(config("message_template_type"), "id", "name");
            $sms = new \app\common\logic\Sms();
            $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
            if ($client) {
                $params = ["username" => $User["username"], "epw_type" => "手机", "epw_account" => $mobile];
                $ret = sendmsglimit($client["phonenumber"]);
                if ($ret["status"] == 400) {
                    return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
                }
                $ret = $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
                if ($ret["status"] == 200) {
                    $data = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
                    \App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
                }
            }
            active_logs(sprintf($this->lang["User_home_bind_phone_handle_success"], substr_replace($mobile, "****", 3, 4)), $id);
            active_logs(sprintf($this->lang["User_home_bind_phone_handle_success"], substr_replace($mobile, "****", 3, 4)), $id, "", 2);
            return jsons(["status" => 200, "msg" => "绑定成功！"]);
        }
        return jsons(["status" => 400, "msg" => "绑定失败"]);
    }

    public function bind_phone_code(\think\Request $request)
    {
        return app(CaptchaManager::class)->track("allow_phone_bind_captcha", fn () => $this->attemptBindPhoneCode($request), clearOnSuccess: false);
    }

    private function attemptBindPhoneCode(\think\Request $request)
    {
        $agent = $this->request->header("user-agent");
        if (strpos($agent, "Mozilla") === false) {
            return json(["status" => 400, "msg" => "短信发送失败"]);
        }
        $data = $this->request->param();
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_phone_bind_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $id = $request->uid;
        $client = db("clients")->find($id);
        if (isset($data["type"]) && $data["type"] == 2) {
            $validate = new \think\Validate(["tel" => "require|mobile"]);
            if (!$validate->check($data)) {
                return json(["status" => 400, "msg" => $validate->getError()]);
            }
            $type = 2;
        } else {
            $data = ["tel" => $client["phonenumber"], "phone_code" => $client["phone_code"], "code" => $data["code"]];
            $type = 1;
        }
        $phone_code = $data["phone_code"];
        $tel = $data["tel"];
        $rangeTypeCheck = rangeTypeCheck($phone_code . $tel);
        if ($rangeTypeCheck["status"] == 400) {
            return jsonrule($rangeTypeCheck);
        }
        if ($type == 1) {
            if (!isset($client["phonenumber"][0])) {
                return json(["status" => 400, "msg" => "没有绑定手机号"]);
            }
            if ($client["phonenumber"] != $tel) {
                return json(["status" => 400, "msg" => "原手机号吗错误"]);
            }
            $prefix = "ori_phone" . $id . "_";
            $result = $this->sendPhoneCode($phone_code, $tel, $prefix, $id);
            return $result;
        }
        $status = tp_cache("bind_change" . $id . "_status") ?? 0;
        if (!$status) {
            return json(["status" => 400, "msg" => "绑定错误，请重新操作"]);
        }
        if ($client["phonenumber"] == $tel) {
            return json(["status" => 400, "msg" => "手机号没有变化"]);
        }
        $tmp = db("clients")->where([["phonenumber", "=", $tel], ["id", "<>", $id]])->find();
        if (isset($tmp["id"])) {
            return json(["status" => 400, "msg" => "该手机号已被他人绑定，请检查"]);
        }
        $prefix = "new_phone" . $id . "_";
        $result = $this->sendPhoneCode($phone_code, $tel, $prefix, $id);
        return $result;
    }

    private function sendPhoneCode($phone_code, $mobile, $prefix = "", $uid = 0)
    {
        if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
            $phone = $mobile;
        } else {
            if (substr($phone_code, 0, 1) == "+") {
                $phone = substr($phone_code, 1) . "-" . $mobile;
            } else {
                $phone = $phone_code . "-" . $mobile;
            }
        }
        $code = mt_rand(100000, 999999);
        if (!\think\facade\Cache::get("bindtime" . $mobile)) {
            $params = ["code" => $code];
            $sms = new \app\common\logic\Sms();
            $ret = sendmsglimit($phone);
            if ($ret["status"] == 400) {
                return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
            }
            $result = $sms->sendSms(8, $phone, $params, false, $uid);
            if ($result["status"] == "200") {
                $data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
                \App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
                \think\facade\Cache::set("bindtime" . $mobile, 1, 60);
                tp_cache($prefix . $mobile, $code, 300);
                trace("new_phone_code:" . $code, "info");
                return json(["status" => 200, "msg" => "验证码发送成功"]);
            } else {
                $msg = lang("CODE_SEND_FAIL");
                $tmp = config()["public"]["ali_sms_error_code"];
                if (isset($tmp[$result["data"]["Code"]])) {
                    $msg = $tmp[$result["data"]["Code"]];
                }
                return json(["status" => 400, "msg" => $msg]);
            }
        } else {
            return json(["status" => 400, "msg" => "验证码已发送，请一分钟后再试"]);
        }
    }

    public function bind_phone_change(\think\Request $request)
    {
        $data = $this->request->param();
        $id = $request->uid;
        $client = db("clients")->find($id);
        if (isset($data["type"]) && $data["type"] == 2) {
            $validate = new \think\Validate(["tel" => "require|mobile"]);
            if (!$validate->check($data)) {
                return json(["status" => 400, "msg" => $validate->getError()]);
            }
            $type = 2;
        } else {
            $data = ["tel" => $client["phonenumber"], "code" => $data["code"]];
            $type = 1;
        }
        $phone_code = $data["phone_code"];
        $tel = $data["tel"];
        $code = $data["code"];
        $data = ["phonenumber" => $tel, "code" => $code, "type" => $type];
        $rule = ["phonenumber" => "require|max:25", "code" => "integer|length:6", "type" => "integer|length:1"];
        $validate = \think\Validate::make($rule);
        if ($validate->check($data) !== true) {
            return json(["msg" => $validate->getError(), "status" => 400]);
        }
        $name = "ori_phone";
        if ($type == 2) {
            $name = "new_phone";
        }
        $rel_code = tp_cache($name . $id . "_" . $tel);
        if (!isset($rel_code)) {
            return json(["status" => 400, "msg" => "过期的验证"]);
        }
        if ($code != $rel_code) {
            return json(["status" => 400, "msg" => "验证码错误", "code" => $code, "rel_code" => $rel_code]);
        }
        if ($type == 2) {
            $User = \app\home\model\ClientsModel::get($id);
            if ($User["phonenumber"] == $tel) {
                return json(["status" => 400, "msg" => "手机号没有变化"]);
            }
            $data = ["phonenumber" => $tel, "phone_code" => $phone_code];
            $where = ["id" => $id];
            $res = $User->save($data, $where);
            if ($res) {
                \think\facade\Cache::rm("bind_change" . $id . "_status");
                \think\facade\Cache::rm($name . $id . "_" . $tel);
                active_logs(sprintf($this->lang["User_home_bind_phone_change_success"], substr_replace($tel, "****", 3, 4)), $id);
                active_logs(sprintf($this->lang["User_home_bind_phone_change_success"], substr_replace($tel, "****", 3, 4)), $id, "", 2);
                $email_logic = new \app\common\logic\Email();
                $email_logic->sendEmailBind($User["email"], "bind phone");
                $message_template_type = array_column(config("message_template_type"), "id", "name");
                $sms = new \app\common\logic\Sms();
                $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
                if ($client) {
                    $params = ["username" => $User["username"], "epw_type" => "手机", "epw_account" => $tel];
                    $ret = sendmsglimit($client["phonenumber"]);
                    if ($ret["status"] == 400) {
                        return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
                    }
                    $ret = $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
                    if ($ret["status"] == 200) {
                        $data = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
                        \App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
                    }
                }
                return json(["status" => 200, "msg" => "更绑成功！"]);
            }
            return json(["status" => 400, "msg" => "绑定失败"]);
        }
        if ($type == 1) {
            session(["bind_phone_change" => 1]);
        } else {
            session()->forget("bind_phone_change");
        }
        tp_cache("bind_change" . $id . "_status", true, 600);
        return json(["status" => 200, "msg" => "ok"]);
    }
}
