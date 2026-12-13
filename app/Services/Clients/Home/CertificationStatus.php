<?php

namespace App\Services\Clients\Home;

final class CertificationStatus
{
	public static function imagePath(\think\Request $request): string
	{
		return $request->host() . "/upload/home/certification/image/";
	}

	public function read(\think\Request $request)
	{
		$imagePath = self::imagePath($request);
		$uid = $request->uid;
		$data = ["type" => "certifi_company", "status" => 0, "certifi_person_status" => 0, "certifi_is_upload" => configuration("certifi_is_upload") ?? 1];
		$arr = [];
		$param = $request->param();
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "DESC")->find();
		if (isset($param["action"])) {
			$action = $param["action"];
			if ($action == "personal") {
				$data["type"] = "certifi_person";
			}
		} else {
			if (($log["type"] ?? null) == "1") {
				$data["type"] = "certifi_person";
				$action = "personal";
			} else {
				$action = "enterprises";
			}
		}
		if ($action) {
			$all_plugins = getPluginsList("certification", $action);
			if (empty($all_plugins[0])) {
				$arr[] = ["name" => "人工审核", "value" => "artificial", "custom_fields" => []];
			} else {
				foreach ($all_plugins as $all_plugin) {
					$arr[] = ["name" => $all_plugin["title"], "value" => $all_plugin["name"], "custom_fields" => $all_plugin["custom_fields"] ?: []];
				}
			}
		}
		$default = ($log["certifi_type"] ?? "") ?: ($arr[0]["value"] ?? "artificial");
		if (!isset($log["id"])) {
			$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"])) {
				$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
			}
		} else {
			$certifi = \App\Support\ThinkDbBridge::name($data["type"])->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"]) || $certifi["status"] == 2 && ($param["status"] ?? "") == "closed") {
				$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
				$certifi["type"] = "certifi_person";
			}
		}
		if (!isset($certifi["id"])) {
			$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
		}
		$certifi["auth_real_name"] = mb_substr($certifi["auth_real_name"], 0, 1) . "**";
		$certifi["auth_card_number"] = mb_substr($certifi["auth_card_number"], 0, 1) . str_repeat("*", strlen($certifi["auth_card_number"]) - 2) . mb_substr($certifi["auth_card_number"], strlen($certifi["auth_card_number"]) - 1, 1);
		$data = array_merge($data, $certifi);
		if (!isset($data["img_four"])) {
			$data["img_four"] = "";
		}
		if (!empty($data["img_one"])) {
			$data["img_one"] = $imagePath . $data["img_one"];
		}
		if (!empty($data["img_two"])) {
			$data["img_two"] = $imagePath . $data["img_two"];
		}
		if (!empty($data["img_three"])) {
			$data["img_three"] = $imagePath . $data["img_three"];
		}
		if (!empty($data["img_four"])) {
			$data["img_four"] = $imagePath . $data["img_four"];
		}
		unsuspendAfterCertify($uid);
		$return = ["certifi_message" => $data, "certifi_select" => $arr, "default" => $default];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
	}
}
