<?php

namespace App\Services\Provisioning\Home;

use App\Services\Logic\HostUpstreamBinding;
use Closure;

final class ClientContent
{
    public function __construct(
        private readonly Closure $upstream,
    ) {}

	/**
	 * 时间 2020-07-01
	 * @title 获取自定义内容
	 * @desc 获取自定义内容
	 * @url /provision/custom/content
	 * @method  GET
	 * @param   .name:id type:int require:1 default: other: desc:hostid
	 * @param   .name:key type:string require:1 default: other: desc:module_client_area里面的key
	 * @param   .name:jwt type:string require:1 default:
	 * @return  html内容
	 * @author hh
	 */
	public function getClientAreaContent()
	{
		$userGetCookie = userGetCookie();
		if ($userGetCookie) {
			$jwt = $userGetCookie;
		} else {
			$jwt = input("get.jwt");
			$jwt = html_entity_decode($jwt);
		}
		$v10 = input("get.v10", false);
		try {
			if (empty($jwt) || $jwt == "null" || count(explode(".", $jwt)) != 3) {
				throw new \Exception("请登陆后再试");
			}
			$tmp = \think\facade\Cache::get("client_user_login_token_" . $jwt);
			if (!$tmp) {
				throw new \Exception("请登陆后再试");
			}
			$jwtAuth = json_encode(\App\Support\ClientJwt::decode($jwt));
			$authInfo = json_decode($jwtAuth, true);
			$msg = [];
			if (!empty($authInfo["userinfo"])) {
				$checkJwtToken = ["status" => 1001, "msg" => "Token验证通过", "id" => $authInfo["userinfo"]["id"], "nbf" => $authInfo["nbf"], "ip" => $authInfo["ip"], "contactid" => $authInfo["userinfo"]["contactid"] ?? 0, "username" => $authInfo["userinfo"]["username"]];
			} else {
				throw new \Exception("Token验证不通过,用户不存在");
			}
		} catch (\Firebase\JWT\SignatureInvalidException $e) {
			throw new \Exception("Token验证不通过,用户不存在");
		} catch (\Firebase\JWT\ExpiredException $e) {
			throw new \Exception("登录已过期");
		} catch (\think\Exception $e) {
			exit($e->getMessage());
		}
		$pass = \think\facade\Cache::get("client_user_update_pass_" . $tmp);
		if ($pass && $checkJwtToken["nbf"] < $pass) {
			return json(["status" => 405, "msg" => "密码已修改,请重新登陆"]);
		}
		$ip_check = configuration("home_ip_check");
		if (get_client_ip() !== $checkJwtToken["ip"] && $ip_check == 1) {
			return json(["status" => 405, "msg" => "登录失效,请重新登录"]);
		}
		if ($checkJwtToken["status"] == 1001 && $tmp == $checkJwtToken["id"]) {
		} else {
			return json(["status" => 405, "msg" => "请登陆后再试"]);
		}
		$id = input("get.id", 0, "int");
		$key = input("get.key", "");
		if (empty($id)) {
			return \think\Response::create("")->code(200);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.uid,a.dcimid,b.server_type,b.type,b.api_type,b.zjmf_api_id,c.email")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $id)->find();
		$host = $host === null ? null : HostUpstreamBinding::apply($host);
		if (empty($host)) {
			return \think\Response::create("")->code(200);
		}
		if ($checkJwtToken["id"] != $host["uid"]) {
			return \think\Response::create("")->code(200);
		}
		if ($host["api_type"] == "zjmf_api") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = request()->domain() . request()->rootUrl() . "/provision/custom/" . $id;
			$post_data["now_jwt"] = $jwt;
			$res = ($this->upstream)($host["zjmf_api_id"], "/zjmf_api/provision/custom/content?jwt=" . urlencode($jwt), $post_data);
			if ($res["status"] == 200) {
				$html = $res["data"]["html"];
			} else {
				$html = "";
			}
		} elseif ($host["api_type"] == "resource") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = request()->domain() . request()->rootUrl() . "/provision/custom/" . $id;
			$post_data["now_jwt"] = $jwt;
			$res = HostUpstreamBinding::resourceCall($host, "/zjmf_api/provision/custom/content?jwt=" . urlencode($jwt), $post_data);
			if ($res["status"] == 200) {
				$html = $res["data"]["html"];
			} else {
				$html = "";
			}
		} elseif ($host["type"] == "dcimcloud") {
			$dcimcloud = new \app\common\logic\DcimCloud();
			$html = $dcimcloud->moduleClientAreaDetail($id, $key, "", $v10);
			if ($v10) {
				return json($html);
			}
		} elseif ($host["type"] == "dcim") {
			$dcim = new \app\common\logic\Dcim();
			$html = $dcim->moduleClientAreaDetail($id, $key);
		} else {
			$provision = new \app\common\logic\Provision();
			$html = $provision->clientAreaDetail($id, $key);
		}
		return \think\Response::create($html)->code(200);
	}
	/**
	 * 时间 2020-08-06
	 * @title 获取自定义内容
	 * @desc 获取自定义内容
	 * @url /zjmf_api/provision/custom/content
	 * @method  POST
	 * @author hh
	 * @param   .name:id type:int require:1 default: other: desc:hostid
	 * @param   .name:key type:string require:1 default: other: desc:module_client_area里面的key
	 * @param   .name:api_url type:string require:1 default: other: desc:替换原来模板内的接口地址
	 * @return  html:html内容
	 */
	public function postClientAreaContent(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$key = input("post.key", "");
		$api_url = input("post.api_url", "");
		if (empty($id)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.uid,a.dcimid,b.server_type,b.type,b.api_type,b.zjmf_api_id")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id)->find();
		$host = $host === null ? null : HostUpstreamBinding::apply($host);
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		if ($uid != $host["uid"]) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		if ($host["api_type"] == "zjmf_api") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = $api_url;
			$post_data["now_jwt"] = input("post.now_jwt");
			$result = ($this->upstream)($host["zjmf_api_id"], "/zjmf_api/provision/custom/content?jwt=" . urlencode($post_data["now_jwt"]), $post_data);
		} elseif ($host["api_type"] == "resource") {
			$post_data["id"] = $host["dcimid"];
			$post_data["key"] = $key;
			$post_data["api_url"] = $api_url;
			$post_data["now_jwt"] = input("post.now_jwt");
			$result = HostUpstreamBinding::resourceCall($host, "/zjmf_api/provision/custom/content?jwt=" . urlencode($post_data["now_jwt"]), $post_data);
		} else {
			if ($host["type"] == "dcimcloud") {
				$dcimcloud = new \app\common\logic\DcimCloud();
				$html = $dcimcloud->moduleClientAreaDetail($id, $key, $api_url);
			} elseif ($host["type"] == "dcim") {
				$dcim = new \app\common\logic\Dcim();
				$html = $dcim->moduleClientAreaDetail($id, $key, $api_url);
			} else {
				$provision = new \app\common\logic\Provision();
				$html = $provision->clientAreaDetail($id, $key, $api_url);
			}
			$result = [];
			$result["status"] = 200;
			$result["data"]["html"] = $html;
		}
		return jsonrule($result);
	}
}
