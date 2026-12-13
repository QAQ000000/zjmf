<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;

final class EmailBinding
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
    ) {}

    public function bind_email(\think\Request $request)
    {
        return app(CaptchaManager::class)->track("allow_email_bind_captcha", fn () => $this->attemptBindEmail($request), clearOnSuccess: false);
    }

    private function attemptBindEmail(\think\Request $request)
    {
        if (configuration("shd_allow_email_send") == 0) {
            return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
        }
        $id = $request->uid;
        $data = $this->request->param();
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_email_bind_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $key = "home_client_" . $id;
        if (\think\facade\Cache::has($key)) {
            return json(["status" => 200, "msg" => "发送中，请稍等"]);
        }
        \think\facade\Cache::set($key, 1, 5);
        $data = $request->only("email", "post");
        $validate = new \think\Validate(["email" => "email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $clientsModel = new \app\home\model\ClientsModel();
        $res = $clientsModel->where("email", $data["email"])->find();
        if (!empty($res)) {
            if ($res["id"] != $id) {
                return json(["status" => 400, "msg" => "该邮箱已被他人绑定，请检查"]);
            }
            if ($res["email"] == $data["email"]) {
                return json(["status" => 400, "msg" => "你已绑定该邮箱，无需重复操作"]);
            }
        }
        $email = $data["email"];
        $code = mt_rand(100000, 999999);
        if (!\think\facade\Cache::get("bind_time" . $email)) {
            $email_logic = new \app\common\logic\Email();
            $result = $email_logic->sendEmailCode($email, $code, "bind email");
            if ($result) {
                \think\facade\Cache::set("bind_time" . $email, 1, 60);
                tp_cache("bind_email" . $email, $code, 600);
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
            return json(["status" => 400, "msg" => "请勿频繁发送"]);
        }
    }

    public function bind_email_handle(\think\Request $request)
    {
        $validate = new \think\Validate(["code" => "require", "email" => "email"]);
        $validate->message(["code.require" => "验证码不能为空", "email" => "email格式错误"]);
        $data = $request->only(["email", "code", "captcha"]);
        if (!$validate->check($data)) {
            return json(["error" => $validate->getError()]);
        }
        $email = $data["email"];
        $id = $request->uid;
        $rel_code = tp_cache("bind_email" . $email);
        if ($rel_code != $data["code"]) {
            return json(["status" => 400, "msg" => "验证码错误或已过期"]);
        }
        unset($data["code"]);
        unset($data["captcha"]);
        $clientsModel = new \app\home\model\ClientsModel();
        $res = $clientsModel->where("id", $id)->find();
        $msg = "绑定成功";
        if (!empty($res["email"])) {
            $msg = "修改邮箱成功";
        }
        $data["id"] = $id;
        $log = $clientsModel->where("id", $id)->update($data);
        if (!$log) {
            return json(["status" => 400, "msg" => "绑定出错啦"]);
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

    public function change_email(\think\Request $request)
    {
        return app(CaptchaManager::class)->track("allow_email_bind_captcha", fn () => $this->attemptChangeEmail($request), clearOnSuccess: false);
    }

    private function attemptChangeEmail(\think\Request $request)
    {
        if (configuration("shd_allow_email_send") == 0) {
            return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
        }
        $type = $request->type ?? 1;
        $id = $request->uid;
        $data = $this->request->param();
        if (!app(CaptchaManager::class)->verifyIfRequired("allow_email_bind_captcha")) {
            return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
        }
        $key = "home_client_" . $id;
        if (\think\facade\Cache::has($key)) {
            return json(["status" => 200, "msg" => "发送中，请稍等"]);
        }
        \think\facade\Cache::set($key, 1, 5);
        $data = $request->only("email", "post");
        $validate = new \think\Validate(["email" => "require|email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check($data)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $clientsModel = new \app\home\model\ClientsModel();
        $data["id"] = $id;
        $name = "ori_email_";
        $email = $data["email"];
        if ($type == 1) {
            $res = $clientsModel->where($data)->find();
            if (empty($res)) {
                return json(["status" => 400, "msg" => "你没有绑定该邮箱"]);
            }
            $code = mt_rand(100000, 999999);
            if (!\think\facade\Cache::get("bindtime" . $email)) {
                $email_logic = new \app\common\logic\Email();
                $result = $email_logic->sendEmailCode($email, $code, "bind email");
                if ($result) {
                    \think\facade\Cache::set("bindtime" . $email, 1, 60);
                    tp_cache($name . $email, $code, 600);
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
                return json(["status" => 400, "msg" => "请勿频繁发送"]);
            }
        } else {
            $status = tp_cache("email_change_" . $id . "_status");
            if (!$status) {
                return json(["status" => 400, "msg" => " 过期的请求，请重新验证"]);
            }
            $name = "new_email_";
            $res = $clientsModel->where("email", $data["email"])->find();
            if (!empty($res)) {
                return json(["status" => 400, "msg" => "该邮箱已被他人绑定，请检查"]);
            }
            $code = mt_rand(100000, 999999);
            if (!\think\facade\Cache::get("bindtime2" . $email)) {
                $email_logic = new \app\common\logic\Email();
                $result = $email_logic->sendEmailCode($email, $code, "bind email");
                if ($result) {
                    \think\facade\Cache::set("bindtime2" . $email, time(), 60);
                    tp_cache($name . $email, $code, 600);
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
                return json(["status" => 400, "msg" => "请勿频繁发送"]);
            }
        }
    }

    public function change_email_handle(\think\Request $request)
    {
        $email = $request->email;
        $id = $request->uid;
        $code = $request->code;
        $type = $request->type ?? 1;
        $validate = new \think\Validate(["email" => "require|email"]);
        $validate->message(["email" => "邮箱格式错误"]);
        if (!$validate->check(["email" => $email])) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $data = $this->request->param();
        $name = "ori_email_";
        if ($type == 2) {
            $name = "new_email_";
            $status = tp_cache("email_change_" . $id . "_status");
            if (!$status) {
                return json(["status" => 400, "msg" => "过期的验证"]);
            }
        }
        $rel_code = tp_cache($name . $email);
        if (!isset($rel_code)) {
            return json(["status" => 400, "msg" => "过期的验证"]);
        }
        if ($code != $rel_code) {
            return json(["status" => 400, "msg" => "验证码错误"]);
        }
        if ($type == 2) {
            $data = ["email" => $email];
            $User = \app\home\model\ClientsModel::get($id);
            $where = ["id" => $id];
            $res = $User->save($data, $where);
            if ($res) {
                tp_cache("email_change_" . $id . "_status", true, 600);
                active_logs(sprintf($this->lang["User_home_change_email_handle_success"], $email), $id);
                active_logs(sprintf($this->lang["User_home_change_email_handle_success"], $email), $id, "", 2);
                $email_logic = new \app\common\logic\Email();
                $email_logic->sendEmailBind($email, "bind email");
                $message_template_type = array_column(config("message_template_type"), "id", "name");
                $sms = new \app\common\logic\Sms();
                $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
                if ($client) {
                    $params = ["username" => $User["username"], "epw_type" => "邮箱", "epw_account" => $data["email"]];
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
            session(["bind_email_change" => 1]);
        } else {
            session()->forget("bind_email_change");
        }
        tp_cache("email_change_" . $id . "_status", true, 600);
        return json(["status" => 200, "msg" => "ok"]);
    }
}
