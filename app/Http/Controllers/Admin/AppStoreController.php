<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * @title 应用商店
 * @description 接口说明: 应用商店
 */
class AppStoreController extends BaseController
{
	public $market_url = "https://my.idcsmart.com";
	/**
	 * @time 2021-03-25
	 * @title 生成token
	 * @description 生成token
	 * @url /admin/app_store/set_token
	 * @method  GET
	 * @author xujin
	 * @version v1
	 */
	public function setToken()
	{
		$token = Cache::get("market_token");
		if (!is_string($token) || $token === "") {
			$token = Str::random(12);
			Cache::put("market_token", $token, 300);
		}
		$result = ["status" => 200, "market_url" => $this->market_url . "/market/index?from=" . request()->domain() . "/" . adminAddress() . "&token=" . $token . "&time=" . time()];
		return jsonrule($result);
	}
	/**
	 * @time 2021-03-25
	 * @title 校验token
	 * @description 校验token
	 * @url /admin/app_store/check_token
	 * @method  GET
	 * @author xujin
	 * @version v1
	 * @param   .name:token type:string require:1 desc:密钥
	 */
	public function checkToken()
	{
		$token = input("get.token", "");
		$expected = Cache::get("market_token");
		if (is_string($token) && $token !== "" && is_string($expected) && $expected !== "" && hash_equals($expected, $token)) {
			$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "license" => configuration("system_license")];
		} else {
			$result = ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		return jsonrule($result);
	}
	/**
	 * @time 2021-03-25
	 * @title 获取已购买应用最新版本
	 * @description 获取已购买应用最新版本
	 * @url /admin/app_store/new_version
	 * @method  GET
	 * @author xujin
	 * @version v1
	 * @param   .name:token type:string require:1 desc:密钥
	 */
	public function getNewVersion()
	{
		$res = commonCurl($this->market_url . "/market/app_version", ["request_time" => time(), "license" => configuration("system_license")], 30, "GET");
		if (($res["status"] ?? null) == 200 && is_array($res["data"] ?? null)) {
			foreach ($res["data"] as $key => $value) {
				if (is_array($value) && in_array(strtolower((string) ($value["app_type"] ?? "")), ["addons", "behavior"], true)) {
					unset($res["data"][$key]);
					continue;
				}
				if (!is_array($value) || !$this->appPathSegment($value["app_type"] ?? null) || !$this->appPathSegment($value["uuid"] ?? null)) {
					return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
				}
				if ($value["app_type"] == "templates") {
					$file = CMF_ROOT . "/public/themes";
				} else {
					$file = WEB_ROOT . "plugins/" . $value["app_type"];
				}
				$versionFile = $file . "/" . $value["uuid"] . "_version.txt";
				$old_version = is_file($versionFile) ? file_get_contents($versionFile) : false;
				$res["data"][$key]["old_version"] = !empty($old_version) ? $old_version : "1.0.0";
				$res["data"][$key]["app_version"] = !empty($value["app_version"]) ? str_replace("V", "", $value["app_version"]) : "1.0.0";
			}
			$res["data"] = array_values($res["data"]);
			$result = $res;
		} else {
			$result = ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		}
		return jsonrule($result);
	}
	/**
	 * @time 2020-10-13
	 * @title 安装应用
	 * @description 安装应用
	 * @url /admin/app_store/app/:id/install
	 * @method  POST
	 * @author xujin
	 * @version v1
	 */
	public function install($id)
	{
		if (!extension_loaded("ionCube Loader")) {
			return jsonrule(["status" => 400, "msg" => "未安装ionCube扩展不可安装应用"]);
		}
		// 授权检查已禁用：不再校验域名/ip/授权状态
		$res = commonCurl($this->market_url . "/market/app_detail", ["id" => $id, "request_time" => time()], 30, "GET");
		if (!empty($res["data"]["product"]["uuid"])) {
			$uuid = $res["data"]["product"]["uuid"];
			$appType = $res["data"]["product"]["app_type"] ?? "";
			if (is_string($appType) && in_array(strtolower($appType), ["addons", "behavior"], true)) {
				return jsonrule(["status" => 400, "msg" => "扩展插件已停用"]);
			}
			if (!$this->appPathSegment($uuid) || ($appType !== "" && !$this->appPathSegment($appType))) {
				return jsonrule(["status" => 400, "msg" => "应用目录名称无效"]);
			}
			if ($appType === "systems" || $appType === "") {
				return jsonrule(["status" => 200, "msg" => "应用安装成功"]);
			} else {
				if ($res["data"]["product"]["app_type"] == "templates") {
					$dir = "/public/themes/" . $res["data"]["product"]["uuid"] . ".zip";
					$content = curl_download($this->market_url . "/download/app_file?id={$id}&jwt=" . Cache::get("market_jwt"), $dir);
					if ($content) {
						$file = CMF_ROOT . "/public/themes";
						$version = str_replace("V", "", $res["data"]["product"]["last_version"]);
						$uuid = $res["data"]["product"]["uuid"];
						$app_type = $res["data"]["product"]["app_type"];
						$res = unzip(CMF_ROOT . $dir, $file);
						if ($res["status"] == 200) {
							file_put_contents($file . "/" . $uuid . "_version.txt", $version);
							unlink(CMF_ROOT . $dir);
							return jsonrule(["status" => 200, "msg" => "应用安装成功", "data" => $app_type]);
						} else {
							return jsonrule(["status" => 400, "msg" => "应用文件解压失败,失败code:" . $res["msg"] . ";请到网站目录下解压下载的文件" . $dir]);
						}
					} else {
						return jsonrule(["status" => 400, "msg" => "应用下载失败"]);
					}
				} else {
					$dir = "/public/plugins/" . $res["data"]["product"]["app_type"] . "/" . $res["data"]["product"]["uuid"] . ".zip";
					$content = curl_download($this->market_url . "/download/app_file?id={$id}&jwt=" . Cache::get("market_jwt"), $dir);
					if ($content) {
						$file = WEB_ROOT . "plugins/" . $res["data"]["product"]["app_type"];
						$version = str_replace("V", "", $res["data"]["product"]["last_version"]);
						$uuid = $res["data"]["product"]["uuid"];
						$app_type = $res["data"]["product"]["app_type"];
						$res = unzip(CMF_ROOT . $dir, $file);
						if ($res["status"] == 200) {
							file_put_contents($file . "/" . $uuid . "_version.txt", $version);
							unlink(CMF_ROOT . $dir);
							return jsonrule(["status" => 200, "msg" => "应用安装成功", "data" => $app_type]);
						} else {
							return jsonrule(["status" => 400, "msg" => "应用文件解压失败,失败code:" . $res["msg"] . ";请到网站目录下解压下载的文件" . $dir]);
						}
					} else {
						return jsonrule(["status" => 400, "msg" => "应用下载失败"]);
					}
				}
			}
		} else {
			return jsonrule(["status" => 400, "msg" => "应用未授权不可安装"]);
		}
		return jsonrule($result);
	}

	private function appPathSegment(mixed $value): bool
	{
		return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,127}\z/', $value) === 1;
	}
	/**
	 * @time 2020-10-13
	 * @title 卸载应用
	 * @description 卸载应用
	 * @url /admin/app_store/app/:id/uninstall
	 * @method  DELETE
	 * @author xujin
	 * @version v1
	 */
	private function marketRequest($app = "", $data = [], $timeout = 30, $method = "POST")
	{
		if (!Cache::has("market_jwt")) {
			return ["status" => 400, "msg" => "未登录应用商店无法操作"];
		}
		$data["request_time"] = time();
		$result = commonCurl($this->market_url . "/" . $app, $data, $timeout, $method, ["Authorization: JWT " . Cache::get("market_jwt")]);
		if ($result["status"] == 405) {
			$username = Cache::get("market_username");
			$password = Cache::get("market_password");
			if (cmf_check_mobile($username)) {
				$res = commonCurl($this->market_url . "/market/login_pass_phone", ["phone_code" => "+86", "phone" => $username, "password" => $password, "license" => configuration("system_license"), "request_time" => time()]);
			} else {
				$res = commonCurl($this->market_url . "/market/login_pass_email", ["email" => $username, "password" => $password, "license" => configuration("system_license"), "request_time" => time()]);
			}
			if ($res["status"] == 200) {
				Cache::put("market_username", $username, 604800);
				Cache::put("market_password", $password, 604800);
				Cache::put("market_hostid", $res["hostid"], 604800);
				Cache::put("market_jwt", $res["jwt"], 604800);
				Cache::put("market_uname", $res["username"], 604800);
				unset($res["jwt"]);
				unset($res["hostid"]);
				$result = commonCurl($this->market_url . "/" . $app, $data, $timeout, $method, ["Authorization: JWT " . Cache::get("market_jwt")]);
			} else {
				Cache::forget("market_username");
				Cache::forget("market_password");
				Cache::forget("market_hostid");
				Cache::forget("market_jwt");
				Cache::forget("market_uname");
				return ["status" => 400, "msg" => "未登录应用商店无法操作"];
			}
		}
		if ($result["status"] == 405) {
			$result["status"] = 400;
		}
		return $result;
	}
}
