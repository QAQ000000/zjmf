<?php

namespace App\Services\Billing\Admin;

final class LegacyInvoiceSettlement
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 生成续费账单
	 * @description 生成续费账单
	 * @param .name:id type:int require:0  other: desc:hostid
	 * @author huanghao
	 * @url /admin/invoices_createnew
	 * @method POST
	 */
	public function createRenew()
	{
		$id = intval(input("post.id"), 0);
		$invoices = new \app\common\logic\Invoices();
		$invoices->is_admin = true;
		$result = $invoices->createRenew($id);
		return jsonrule($result, 201);
	}

	public function invoicePayAfterHandle($invoiceId)
	{
		$invoiceInfo = db("invoices")->where("id", $invoiceId)->where("delete_time", 0)->find();
		$items = db("invoice_items")->where("invoice_id", $invoiceId)->select();
		foreach ($items as $k => $v) {
			if ($v["type"] == "host") {
				if ($this->context->get_product_condition($v["rel_id"]) == "payment") {
					$Host = new \app\common\logic\Host();
					$Host->is_admin = true;
					$result = $Host->create($v["rel_id"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $v["rel_id"];
					$data_i["active_type_param"] = [$v["rel_id"], ""];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 账单付款后 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 200, 1, 1);
						}
					} else {
						$data_i["description"] = " 账单付款后 - 开通 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 200, 1, 1);
						}
					}
				}
			} elseif ($v["type"] == "renew") {
				$this->renewHandle($v["rel_id"]);
			} elseif ($v["type"] == "recharge") {
				$res4 = db("clients")->where("id", $invoiceId)->setInc("credit", $invoiceInfo["total"]);
				$lang = $this->context->get_system_lang();
				$this->context->credit_log(["uid" => $invoiceInfo["uid"], "desc" => sprintf($lang["recharge_ok"], $invoiceId), "amount" => $invoiceInfo["total"], "relid" => $invoiceId, "operation_type" => "recharge", "invoice_id" => $invoiceId]);
			} elseif ($v["type"] == "upgrade") {
				$cart = new \app\common\logic\Cart();
				$cart->doUpgrade($v["rel_id"]);
			}
		}
	}

	public function renewHandle($id)
	{
		if ($this->context->get_product_condition($id) == "payment") {
			$Host = new \app\common\logic\Host();
			$Host->is_admin = true;
			$res = db("host")->field("id,")->where("id", $id)->find();
			if ($res == "Suspended") {
				$result = $Host->unsuspend($id);
				$logic_run_map = new \app\common\logic\RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $id;
				$data_i["active_type_param"] = [$id, 0, "", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 成功续费产品 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 300, 3);
					}
				} else {
					$data_i["description"] = " 成功续费产品 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 300, 3);
					}
				}
				$nextTime = $this->context->getNextTime($res["billingcycle"]);
				$data = ["nextduedate" => $nextTime, "nextinvoicedate" => $nextTime, "update_time" => $this->context->time(), "id" => $res["id"]];
				$up = db("host")->update($data);
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_renewHandle"], $res["uid"], $id), $res["uid"], 6, $id);
				if (empty($up)) {
					$this->context->trace("续费产品失败", "info");
				}
			}
		}
	}

}
