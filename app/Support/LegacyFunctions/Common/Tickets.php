<?php

function ticketContent($content)
{
	$_content = "";
	$content = explode("\r\n", (string) ($content ?? ""));
	foreach ($content as $val) {
		if (!empty($val)) {
			$_content .= "<p>" . $val . "</p>";
		}
	}
	return $_content;
}

function autoTicket($uid)
{
	$ticket = \App\Support\ThinkDbBridge::name("ticket")->where("uid", $uid)->where("is_auto_reply", 0)->select()->toArray();
	foreach ($ticket as $key => $value) {
		$td = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $value["dptid"])->find();
		if ($td["is_open_auto_reply"] == 1) {
			if ($td["time_type"] == 1) {
				$td["minutes"] = $td["minutes"] * 60;
			}
			if ($value["create_time"] + $td["minutes"] <= time()) {
				$data["tid"] = $value["id"];
				$data["uid"] = intval($uid);
				$data["create_time"] = time();
				$data["content"] = $td["bz"];
				$data["admin_id"] = 1;
				$data["admin"] = "admin";
				$data["attachment"] = "";
				\App\Support\ThinkDbBridge::startTrans();
				try {
					$r1 = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
					$r2 = \App\Support\ThinkDbBridge::name("ticket")->where("id", $data["tid"])->update(["is_auto_reply" => 1, "admin_unread" => 1, "last_reply_time" => time()]);
					if ($r1 && $r2) {
						active_logs(sprintf("回复工单#User ID:%d - Ticket ID:%s - %s", $uid, $value["tid"], $value["title"]), $uid);
						active_logs(sprintf("回复工单#User ID:%d - Ticket ID:%s - %s", $uid, $value["tid"], $value["title"]), $uid, "", 2);
						\App\Support\ThinkDbBridge::commit();
					} else {
						\App\Support\ThinkDbBridge::rollback();
					}
				} catch (Exception $e) {
					var_dump($e->getMessage());
					\App\Support\ThinkDbBridge::rollback();
				}
			}
		}
	}
}

function ticketDeliver($id)
{
	return app(\App\Services\Logic\UpstreamTicketDelivery::class)->deliver((int) $id);
}

function ticketReplyDeliver($id)
{
	return app(\App\Services\Logic\UpstreamTicketDelivery::class)->reply((int) $id);
}
