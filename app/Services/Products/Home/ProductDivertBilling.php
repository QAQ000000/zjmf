<?php

namespace App\Services\Products\Home;

final class ProductDivertBilling
{
	public function createInvoice(int $uid, int $transferId, string $direction, array $divert): array
	{
		if ($direction == "PUSH") {
			$divert_cost = $divert["push_cost"];
			$invoice_obj = "push_invoice_id";
		} elseif ($direction == "PULL") {
			$divert_cost = $divert["pull_cost"];
			$invoice_obj = "pull_invoice_id";
		} else {
			throw new \think\Exception("账单创建方式不存在");
		}
		$inc_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $divert_cost, "total" => $divert_cost, "status" => "Unpaid", "type" => "transfer_fee"];
		$item_data = ["uid" => $uid, "rel_id" => $divert["hostid"], "type" => "transfer_fee", "description" => "描述", "amount" => $divert_cost, "due_time" => strtotime("+365 day")];
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$inc_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($inc_data);
			$item_data["invoice_id"] = $inc_id;
			\App\Support\ThinkDbBridge::name("invoice_items")->insert($item_data);
			\App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $transferId])->update([$invoice_obj => $inc_id]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			throw new \think\Exception($e->getMessage());
		}
		return ["status" => 200, "data" => 0];
	}

	public function completePaidTransfer(int $uid, int $transferId): int
	{
		$res = \App\Support\ThinkDbBridge::name("product_divert")->alias("p")->leftJoin("invoices i", "p.pull_invoice_id=i.id")->where(["p.id" => $transferId, "p.pull_userid" => $uid])->field("i.status as pay_status,p.hostid")->find();
		if (($res["pay_status"] ?? "") !== "Paid") {
			return 0;
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("product_divert")->where(["id" => $transferId, "pull_userid" => $uid])->update(["status" => 2]);
			\App\Support\ThinkDbBridge::name("host")->where(["id" => $res["hostid"]])->update(["uid" => $uid]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
		}
		return 1;
	}
}
