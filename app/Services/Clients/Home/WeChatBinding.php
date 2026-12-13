<?php

namespace App\Services\Clients\Home;

final class WeChatBinding
{
    public function __construct(
        private readonly \think\Request $request,
        private readonly mixed $lang,
        private readonly \Closure $registerBind,
    ) {}

    public function bind_wechat()
    {
        header("Content-type:text/html;charset=utf-8");
        $appid = config("appid");
        $type = $this->request->param();
        $redirect_uri = urlencode("http://f.test.idcsmart.com/bind_wechat_handle/" . $this->request->uid . "/");
        $state = md5(uniqid(rand(), true));
        session(["wx_state" => $state]);
        $wxlogin_url = "https://open.weixin.qq.com/connect/qrconnect?appid=" . $appid . "&redirect_uri={$redirect_uri}&response_type=code&scope=snsapi_login&state={$state}#wechat_redirect";
        return json(["status" => 200, "data" => $wxlogin_url, "msg" => ""]);
    }

    public function bind_wechat_handle(\think\Request $request)
    {
        $uid = $request->uid;
        $param = $request->only(["code", "state", "id"]);
        $wx_state = session("?wx_state");
        if (!$wx_state || $wx_state != $param["state"]) {
            return json(["status" => 400, "msg" => "无效的请求"]);
        }
        if (!isset($param["code"]) || !($param["id"] ?? null)) {
            return json(["status" => 400, "msg" => "错误的请求"]);
        }
        $appid = config("appid");
        $secret = config("secret");
        $url = "https://api.weixin.qq.com/sns/oauth2/access_token?appid=" . $appid . "&" . "secret=" . $secret . "&" . "code=" . $param["code"] . "&grant_type=authorization_code";
        $res = get_data($url);
        if (isset($res["unionid"])) {
            $wechat_id = db("wechat_user")->getFieldByUnionid($res["unionid"], "id");
            if (empty($wechat_id)) {
                return ($this->registerBind)($res, $appid, $param["id"]);
            } else {
                $cWhere = ["wechat_id" => $wechat_id, "id" => $uid];
                $flag = true;
                \App\Support\ThinkDbBridge::startTrans();
                try {
                    db("wechat_user")->where("id", $wechat_id)->delete();
                    db("clients")->where($cWhere)->setField("wechat_id", "");
                    \App\Support\ThinkDbBridge::commit();
                } catch (\Exception $e) {
                    $flag = false;
                    \App\Support\ThinkDbBridge::rollback();
                }
                if ($flag) {
                    active_logs(sprintf($this->lang["User_home_bind_wechat_handle_success"], $param["id"]), $uid);
                    active_logs(sprintf($this->lang["User_home_bind_wechat_handle_success"], $param["id"]), $uid, "", 2);
                    return json(["status" => 204, "msg" => "微信解绑成功！"]);
                } else {
                    return json(["status" => 400, "msg" => "微信解绑失败！"]);
                }
            }
        }
        return json(["status" => 400, "msg" => "获取信息错误"]);
    }

    public function wechat_regist_bind($res, $appid, $id)
    {
        $userinfo = model("clients")->where("id", $id)->find();
        if (!empty($userinfo["wechat_id"])) {
            return json(["status" => 400, "msg" => "该账户已有绑定微信"]);
        }
        $verify_url = "https://api.weixin.qq.com/sns/auth?access_token=" . $res["access_token"] . "&openid=" . $res["openid"];
        $verify_res = get_data($verify_url);
        if ($verify_res["errcode"] != 0) {
            $renewal_url = "https://api.weixin.qq.com/sns/oauth2/refresh_token?appid=" . $appid . "&grant_type=refresh_token&refresh_token=" . $res["refresh_token"];
            $renewal_res = get_data($renewal_url);
            if (isset($renewal_res["errcode"])) {
                return json(["status" => 400, "msg" => "access_token续期失败"]);
            } else {
                $res = $renewal_res;
            }
        }
        $url = "https://api.weixin.qq.com/sns/userinfo?access_token=" . $res["access_token"] . "&openid=" . $res["openid"];
        $get_user_info = get_data($url);
        $get_user_info["update_time"] = $get_user_info["create_time"] = time();
        $success = true;
        \App\Support\ThinkDbBridge::startTrans();
        try {
            $result_id = model("wechat_user")->strict(false)->insertGetId($get_user_info);
            $where = ["id" => $id];
            $data = ["wechat_id" => $result_id, "update_time" => time()];
            model("clients")->save($data, $where);
            \App\Support\ThinkDbBridge::commit();
        } catch (\Exception $e) {
            \App\Support\ThinkDbBridge::rollback();
            $success = false;
        }
        if (!$success) {
            return json(["status" => 400, "msg" => "微信绑定失败"]);
        }
        active_logs(sprintf($this->lang["User_home_wechat_regist_bind_success"], $appid));
        active_logs(sprintf($this->lang["User_home_wechat_regist_bind_success"], $appid), $id, "", 2);
        $email_logic = new \app\common\logic\Email();
        $email_logic->sendEmailBind($userinfo["email"], "bind wechat");
        $message_template_type = array_column(config("message_template_type"), "id", "name");
        $sms = new \app\common\logic\Sms();
        $client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
        if ($client) {
            $params = ["username" => $userinfo["username"], "epw_type" => "微信", "epw_account" => $result_id];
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
        return json(["status" => 203, "msg" => "绑定成功"]);
    }
}
