<?php

namespace App\Services\Admin;

final class TicketDepartmentOrder
{
	public function move(int $id, bool $down): array
	{
		$info = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,order")->where("id", $id)->find();
		if (empty($info)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$neighbor = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,order")->where("order", $down ? ">" : "<", $info["order"])->order("order", $down ? "asc" : "desc")->find();
		if (empty($neighbor)) {
			$result["status"] = 200;
			$result["msg"] = "操作成功";
			return $result;
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$r1 = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $id)->update(["order" => $neighbor["order"]]);
			$r2 = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $neighbor["id"])->update(["order" => $info["order"]]);
			if ($r1 && $r2) {
				\App\Support\ThinkDbBridge::commit();
				$result["status"] = 200;
				$result["msg"] = "操作成功";
			} else {
				\App\Support\ThinkDbBridge::rollback();
				$result["status"] = 200;
				$result["msg"] = "操作失败";
			}
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			$result["status"] = 200;
			$result["msg"] = "操作失败";
		}
		return $result;
	}
}
