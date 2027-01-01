<?php

namespace App\Services\Clients\Home;

use App\Support\ContactPermissions;

final class SystemMessageList
{
	public const MESSAGE_TYPES = [1 => "work_order_message", 2 => "product_news", 3 => "on_site_news", 4 => "event_news"];
	public function read(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'profile');
		$uid = (int) $request->uid;
		$params = $data = $request->param();
		if (array_key_exists("uid", $data)) {
			$data["uid"] = $uid;
		}
		$page = $params["page"] ?? config("page");
		$limit = $params["limit"] ?? config("limit");
		$list = \App\Support\ThinkDbBridge::name("system_message")->alias("sm")->join("clients c", "c.id = sm.uid")->where(function (\think\db\Query $query) use($params, $uid) {
			if (($params["type"] ?? 0) > 0) {
				$query->where("sm.type", $params["type"]);
			}
			$query->where("sm.delete_time", 0);
			$query->where("sm.uid", $uid);
		})->page($page)->limit($limit)->field("sm.*,c.username,c.phonenumber,c.email")->order("sm.id", "desc")->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("system_message")->alias("sm")->join("clients c", "c.id = sm.uid")->where(function (\think\db\Query $query) use($params, $uid) {
			if (($params["type"] ?? 0) > 0) {
				$query->where("sm.type", $params["type"]);
			}
			$query->where("sm.delete_time", 0);
			$query->where("sm.uid", $uid);
		})->count();
		if ($list) {
			foreach ($list as &$item) {
				$item["content"] = htmlspecialchars_decode(htmlspecialchars_decode($item["content"]));
				$item["create_time"] = date("Y-m-d H:i:s", $item["create_time"]);
				$item["type_text"] = self::MESSAGE_TYPES[$item["type"]];
				if ($item["attachment"]) {
					$attachment = explode(",", $item["attachment"]);
					$item["attachment"] = [];
					foreach ($attachment as &$attachment_item) {
						if ($item["type"] == "3") {
							$temp = [];
							$temp["path"] = ($_SERVER["REQUEST_SCHEME"] ?? request()->getScheme()) . "://" . $request->host() . config("system_message_url") . $attachment_item;
							$attachment_item = explode("^", $attachment_item);
							$temp["name"] = $attachment_item[1] ?? null;
							$item["attachment"][] = $temp;
						}
					}
				}
			}
		}
		$system_message_type = self::MESSAGE_TYPES;
		foreach ($system_message_type as $key => $type_item) {
			$temp_message["id"] = $key;
			$temp_message["name"] = $type_item;
			$temp_message["unread_num"] = \App\Support\ThinkDbBridge::name("system_message")->where("delete_time", 0)->where("read_time", 0)->where("type", $key)->where("uid", $uid)->count();
			$unread_count[] = $temp_message;
		}
		$data["list"] = $list;
		$data["count"] = $count;
		$data["unread_count"] = $unread_count;
		return jsonrule(["status" => 200, "msg" => "成功", "data" => $data]);
	}

	public function unread(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'profile');
		$uid = (int) $request->uid;
		$unread_count = [];
		$unread_count_num = 0;
		$system_message_type = self::MESSAGE_TYPES;
		foreach ($system_message_type as $key => $type_item) {
			$temp_message["id"] = $key;
			$temp_message["name"] = $type_item;
			$temp_message["unread_num"] = \App\Support\ThinkDbBridge::name("system_message")->where("delete_time", 0)->where("read_time", 0)->where("type", $key)->where("uid", $uid)->count();
			$unread_count_num += $temp_message["unread_num"];
			$unread_count[] = $temp_message;
		}
		return jsonrule(["status" => 200, "msg" => "成功", "data" => ["unread_nav" => $unread_count, "unread_num" => $unread_count_num]]);
	}
}
