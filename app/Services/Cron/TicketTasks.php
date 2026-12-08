<?php

namespace App\Services\Cron;



final class TicketTasks
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function ticket($config)
	{
		$hour = $config["cron_ticket_close_time"];
		if ($hour > 0) {
			$tickets = \App\Support\ThinkDbBridge::name("ticket")->field("tid,id,uid")->where("status", "<>", 4)->where("status", 2)->where("last_reply_time", ">", 0)->where("last_reply_time", "<=", CronEffects::time() - $hour * 3600)->select()->toArray();
			$id = array_column($tickets, "id") ?: [];
			if (!empty($id)) {
				$closedAt = CronEffects::time();
				$result = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $id)->update(["status" => 4, "update_time" => $closedAt]);
				if ($result) {
					foreach ($id as $v) {
						app(\App\Services\Bots\BotNotifications::class)->ticketClosed((int) $v, $closedAt);
						$email_logic = new \app\common\logic\Email();
						$email_logic->sendEmailBase($v, "工单自动关闭提醒", "support", true);
					}
					foreach ($tickets as $key => $value) {
						CronEffects::active_log_final("关闭工单:工单未回复,自动关闭成功#Ticket ID:" . $value["tid"] . " - User ID:" . $value["uid"], $value["uid"], 5);
						$this->context->audit(9, 0, 1);
					}
				} else {
					CronEffects::active_log_final("自动关闭工单 - 关闭工单" . implode(",", $id) . "失败", 0, 5);
				}
			} else {
				CronEffects::active_log_final("账单逾期提醒 - 无需要关闭工单", 0, 5);
			}
		}
	}
	public function autoReply()
	{
		$ticket = \App\Support\ThinkDbBridge::name("ticket")->where("is_auto_reply", 0)->select()->toArray();
		foreach ($ticket as $key => $value) {
			$ticket_deliver = \App\Support\ThinkDbBridge::name("ticket_deliver")->alias("a")->leftJoin("ticket_deliver_products b", "b.tdid = a.id")->leftJoin("ticket_deliver_department c", "c.tdid=b.tdid")->leftJoin("ticket d", "d.dptid=c.dptid")->leftJoin("host e", "e.id=d.host_id")->leftJoin("products f", "f.id=e.productid")->leftJoin("ticket_department_upstream g", "g.dptid=c.dptid AND f.zjmf_api_id=g.api_id")->field("a.is_open_auto_reply,a.bz,a.id")->whereRaw("e.productid=b.pid")->where("d.id", $value["id"])->getBuilder()->limit(1);
			$department = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $value["dptid"])->getBuilder()->limit(1);
			$config = \Illuminate\Support\Facades\DB::query()->fromRaw("(SELECT 1) AS seed")
				->leftJoinSub($ticket_deliver, "reply_route", fn ($join) => $join->whereRaw("1=1"))
				->leftJoinSub($department, "reply_department", fn ($join) => $join->whereRaw("1=1"))
				->select("reply_department.*", "reply_route.id AS route_id", "reply_route.is_open_auto_reply AS route_auto_reply", "reply_route.bz AS route_bz")->first();
			$td = $config->id === null ? null : (array) $config;
			if (!empty($config->route_id)) {
				$td["is_open_auto_reply"] = $config->route_auto_reply;
				$td["bz"] = $config->route_bz;
			}
			if ($td["is_open_auto_reply"] == 1) {
				if ($td["time_type"] == 1) {
					$td["minutes"] = $td["minutes"] * 60;
				}
				if ($value["create_time"] + $td["minutes"] <= CronEffects::time()) {
					$data["tid"] = $value["id"];
					$data["uid"] = intval($value["uid"]);
					$data["create_time"] = CronEffects::time();
					$data["content"] = $td["bz"];
					$data["admin_id"] = 1;
					$data["admin"] = "admin";
					$data["attachment"] = "";
					$replyId = \App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
					\App\Support\ThinkDbBridge::name("ticket")->where("id", $data["tid"])->update(["is_auto_reply" => 1, "admin_unread" => 1, "last_reply_time" => CronEffects::time()]);
					app(\App\Services\Bots\BotNotifications::class)->ticketReplied((int) $data["tid"], (int) $replyId, true);
					CronEffects::active_log_final(sprintf("自动回复工单成功#User ID:%d - Ticket ID:%s - %s", $value["uid"], $value["tid"], $value["title"]), $value["uid"], 5);
				}
			}
		}
	}
}
