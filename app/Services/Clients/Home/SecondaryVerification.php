<?php

namespace App\Services\Clients\Home;

use App\Support\ClientRequestRecord;

final class SecondaryVerification
{
    public function __construct(
        private readonly \think\Request $request,
    ) {}

    private function secondVerify()
    {
        $action = request()->action();
        if ($action == "modifypassword") {
            $action = "modify_password";
        } elseif ($action == "getapipwd") {
            $action = "get_api_pwd";
        } elseif ($action == "modifyapipwd") {
            $action = "modify_api_pwd";
        }
        return secondVerifyResultHome($action);
    }

    public function toggleSecondVerify()
    {
        $param = $this->request->param();
        $second_verify = intval($param["second_verify"] ?? -1);
        if (!in_array($second_verify, [0, 1])) {
            return jsons(["status" => 400, "msg" => "参数错误"]);
        }
        if (!configuration("second_verify_home")) {
            return jsons(["status" => 400, "msg" => "未开启二次验证功能"]);
        }
        $uid = request()->uid;
        $client = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber,email,second_verify")->where("id", $uid)->find();
        if (empty($client)) {
            return jsons(["status" => 400, "msg" => "非法操作"]);
        }
        if ($client["second_verify"] == 0 && $second_verify == 0) {
            return jsons(["status" => 400, "msg" => "不可重复操作"]);
        }
        if ($client["second_verify"] == 1 && $second_verify == 1) {
            return jsons(["status" => 400, "msg" => "不可重复操作"]);
        }
        if (empty($client["phonenumber"]) && empty($client["email"]) && $second_verify == 1) {
            return jsons(["status" => 400, "msg" => "未绑定手机或邮箱,无法开启二次验证"]);
        }
        if ($second_verify == 0 && in_array("closed", explode(",", configuration("second_verify_action_home")))) {
            $code = $param["code"] ? trim($param["code"]) : "";
            $type = $param["type"] ? trim($param["type"]) : "";
            if (empty($code)) {
                return jsons(["status" => 400, "msg" => "请输入验证码"]);
            }
            if (!in_array($type, explode(",", configuration("second_verify_action_home_type")))) {
                return jsons(["status" => 400, "msg" => "发送方式错误"]);
            }
            $action = "closed";
            $mobile = $client["phonenumber"];
            $email = $client["email"];
            if ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email)) {
                return jsons(["status" => 400, "msg" => "验证码错误"]);
            } else {
                tp_cache($action . "_" . $mobile, null);
                tp_cache($action . "_" . $email, null);
            }
        }
        $up = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["second_verify" => $second_verify, "update_time" => time()]);
        if ($up) {
            return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        } else {
            return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
    }

    public function getSecondVerifyPage()
    {
        $uid = request()->uid;
        $type = explode(",", configuration("second_verify_action_home_type"));
        $all_type = config("second_verify_action_home_type");
        $client = ClientRequestRecord::read((int) $uid);
        $allow_type = [];
        foreach ($all_type as $v) {
            foreach ($type as $vv) {
                if ($vv == $v["name"]) {
                    if ($v["name"] == "email") {
                        $v["account"] = !empty($client["email"]) ? str_replace(substr($client["email"], 3, 4), "****", $client["email"]) : "未绑定邮箱";
                    } elseif ($v["name"] == "phone") {
                        $v["account"] = !empty($client["phonenumber"]) ? str_replace(substr($client["phonenumber"], 3, 4), "****", $client["phonenumber"]) : "未绑定手机";
                    }
                    $allow_type[] = $v;
                }
            }
        }
        $data = ["allow_type" => $allow_type];
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function secondVerifySend()
    {
        $params = $this->request->param();
        $type = $params["type"] ? trim($params["type"]) : "";
        $allow_type = explode(",", configuration("second_verify_action_home_type"));
        if (!in_array($type, $allow_type)) {
            return jsons(["status" => 400, "msg" => "发送方式错误"]);
        }
        $action = $params["action"] ? trim($params["action"]) : "";
        if (!in_array($action, array_column(config("second_verify_action_home"), "name"))) {
            return jsons(["status" => 400, "msg" => "非法操作"]);
        }
        $uid = request()->uid;
        $client = \App\Support\ThinkDbBridge::name("clients")->field("id,phone_code,phonenumber,email")->where("id", $uid)->find();
        $code = mt_rand(100000, 999999);
        if ($type == "phone") {
            if (empty($client["phonenumber"])) {
                return jsons(["status" => 400, "msg" => "短信发送失败"]);
            }
            $agent = $this->request->header("user-agent");
            if (strpos($agent, "Mozilla") === false) {
                return jsons(["status" => 400, "msg" => "短信发送失败"]);
            }
            $phone_code = trim($client["phone_code"]);
            $mobile = trim($client["phonenumber"]);
            $rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
            if ($rangeTypeCheck["status"] == 400) {
                return jsonrule($rangeTypeCheck);
            }
            if (\think\facade\Cache::has($action . "_" . $mobile . "_time")) {
                return jsons(["status" => 400, "msg" => lang("CODE_SENDED")]);
            }
            if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
                $phone = $mobile;
            } else {
                if (substr($phone_code, 0, 1) == "+") {
                    $phone = substr($phone_code, 1) . "-" . $mobile;
                } else {
                    $phone = $phone_code . "-" . $mobile;
                }
            }
            $params = ["code" => $code];
            $sms = new \app\common\logic\Sms();
            $result = $sms->sendSms(8, $phone, $params, false, $client["id"]);
            if ($result["status"] == 200) {
                tp_cache($action . "_" . $mobile, $code, 300);
                \think\facade\Cache::set($action . "_" . $mobile . "_time", $code, 60);
                return jsons(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
            } else {
                return jsons(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
            }
        } elseif ($type == "email") {
            if (configuration("shd_allow_email_send") == 0) {
                return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
            }
            if (empty($client["email"])) {
                return jsons(["status" => 400, "msg" => "发送失败"]);
            }
            $email = $client["email"];
            if (!\think\facade\Cache::has($action . "_" . $email . "_time")) {
                $email_logic = new \app\common\logic\Email();
                $result = $email_logic->sendEmailCode($email, $code);
                if ($result) {
                    tp_cache($action . "_" . $email, $code, 300);
                    \think\facade\Cache::set($action . "_" . $email . "_time", $code, 60);
                    return jsons(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
                } else {
                    return jsons(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
                }
            } else {
                return jsons(["status" => 400, "msg" => lang("CODE_SENDED")]);
            }
        } else {
            return jsons(["status" => 400, "msg" => "发送失败"]);
        }
    }

    public function getApiPwd()
    {
        if ((int) $this->request->contactid > 0) {
            return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
        }
        if (!judgeApiIs()) {
            return jsons(["status" => 400, "msg" => "未开启API设置"]);
        }
        $res = $this->secondVerify();
        if ($res["status"] != 200) {
            return jsons($res);
        }
        $uid = request()->uid;
        $user = \App\Support\ThinkDbBridge::name("clients")->where("id", intval($uid))->find();
        $api_password = $user["api_password"] ? htmlspecialchars_decode(aesPasswordDecode($user["api_password"])) : "";
        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $api_password]);
    }

    public function modifyApiPwd()
    {
        if ((int) $this->request->contactid > 0) {
            return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
        }
        if (!judgeApiIs()) {
            return jsons(["status" => 400, "msg" => "未开启API设置"]);
        }
        $res = $this->secondVerify();
        if ($res["status"] != 200) {
            return jsons($res);
        }
        $params = $this->request->param();
        $api_password = $params["api_password"] ?? "";
        if (empty($api_password)) {
            return json(["status" => 400, "msg" => "密钥不能为空"]);
        }
        if (preg_match("/[\\x{4e00}-\\x{9fa5}]+/u", $api_password)) {
            return json(["status" => 400, "msg" => "密钥不能包含中文"]);
        }
        if (!preg_match("/(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9])(?=.*[\\W_]).{8,32}/", $api_password)) {
            return json(["status" => 400, "msg" => "密钥由大小写字母、数字、特殊字符组成"]);
        }
        $uid = request()->uid;
        $up = ["api_password" => aesPasswordEncode($api_password)];
        \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update($up);
        return jsons(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
    }

    public function autoApiPwd()
    {
        if ((int) $this->request->contactid > 0) {
            return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
        }
        $data = ["api_password" => randStrToPass(12, 0)];
        return jsons(["status" => 200, "msg" => lang("UPDATE SUCCESS"), "data" => $data]);
    }
}
