<?php

namespace app\home\model;

use Illuminate\Http\JsonResponse;

/**
 * @title 绑定账户、解绑账户
 * @description 三方登录绑定账户、解绑账户
 */
class OauthModel extends \think\Model
{
	public function bindCheck($params)
	{
		if (!$params["type"] || !$params["uid"]) {
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		$clients_uid = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "uid" => $params["uid"]])->find();
		if (!empty($clients_uid["id"])) {
			return ["status" => 400, "msg" => lang("账号已经绑定" . $params["type"])];
		}
		$clients_oauth = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "openid" => $params["openid"]])->find();
		if (!empty($clients_oauth["id"])) {
			return ["status" => 400, "msg" => lang($params["type"] . "已经绑定")];
		}
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
	}
	public function bind($params)
	{
		if (!$params["type"] || !$params["uid"]) {
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		$clients_uid = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "uid" => $params["uid"]])->find();
		if (!empty($clients_uid["id"])) {
			return ["status" => 400, "msg" => lang("账号已经绑定" . $params["type"])];
		}
		$clients_oauth = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "openid" => $params["openid"]])->find();
		if (empty($clients_oauth["id"])) {
			$oauth = ["type" => $params["type"], "uid" => $params["uid"], "openid" => $params["openid"], "oauth" => json_encode($params["oauth"])];
			\App\Support\ThinkDbBridge::name("clients_oauth")->insert($oauth);
			$data = [];
			foreach (["username", "province", "city", "avatar"] as $field) {
				if (!empty($params["new_data"][$field])) {
					$data[$field] = $params["new_data"][$field];
				}
			}
			if ($data) {
				\App\Support\ThinkDbBridge::name("clients")->where(["id" => $params["uid"]])->update($data);
			}
		} else {
			return ["status" => 400, "msg" => lang($params["type"] . "已经绑定")];
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->where(["id" => $params["uid"]])->find();
		$sms = new \app\common\logic\Sms();
		$ret = $sms->sendSms(39, $clients["phone_code"] . $clients["phonenumber"], $params, false, $clients["id"]);
		$ret = $ret instanceof JsonResponse ? $ret->getData(true) : $ret;
		if (($ret["status"] ?? 400) == 200) {
			$data = ["ip" => get_client_ip6(), "phone" => $clients["phonenumber"], "time" => time()];
			\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
		}
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
	}
	public function untie($params)
	{
		$clients_uid = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "uid" => $params["uid"]])->find();
		if (empty($clients_uid["id"])) {
			return ["status" => 400, "msg" => lang("参数错误")];
		}
		\App\Support\ThinkDbBridge::name("clients_oauth")->where(["type" => $params["type"], "uid" => $params["uid"]])->delete();
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
	}
}
