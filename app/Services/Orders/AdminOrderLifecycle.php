<?php

namespace App\Services\Orders;

use App\Support\ThinkDbBridge;

final class AdminOrderLifecycle
{
	public function check(array $ids, callable $mayAccessClientIds, string $logMessage)
	{
		if ($ids === []) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		try {
			[$invoiceids, $hosts, $update] = ThinkDbBridge::transaction(function () use ($ids, $mayAccessClientIds): array {
				$orders = ThinkDbBridge::name("orders")->field("invoiceid,id,uid")
					->where("delete_time", 0)->whereIn("id", $ids)->order("id")->lock()->select()->toArray();
				$linkedInvoices = array_filter(array_column($orders, "invoiceid"));
				$invoiceOwners = ThinkDbBridge::name("invoices")->whereIn("id", $linkedInvoices)->column("uid");
				$hosts = ThinkDbBridge::name("invoice_items")->alias("a")->field("b.id,b.uid,c.auto_setup")
					->join("host b", "a.rel_id = b.id")->leftJoin("products c", "b.productid = c.id")
					->where("a.type", "host")->where("a.delete_time", 0)->whereIn("a.invoice_id", $linkedInvoices)
					->order("b.id")->lock()->select()->toArray();
				if (count($orders) !== count($ids) || !$mayAccessClientIds(array_merge(
					array_column($orders, "uid"), $invoiceOwners, array_column($hosts, "uid"),
				), true)) {
					throw new \DomainException(lang("NOT_USER_ID"));
				}
				$updated = ThinkDbBridge::name("orders")->whereIn("id", $ids)
					->where("delete_time", 0)->update(["status" => "Active"]);
				return [$orders, $hosts, $updated];
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
		if ($update) {
			foreach ($hosts as $host) {
				if ($host["auto_setup"] == "on") {
					$host_logic = new \app\common\logic\Host();
					$host_logic->is_admin = true;
					$result = $host_logic->create($host["id"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $host["id"];
					$data_i["active_type_param"] = [$host["id"], ""];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 手动审核后 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 200, 1, 1);
						}
					} else {
						$data_i["description"] = " 手动审核后 - 开通 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 200, 1, 1);
						}
					}
				}
			}
		}
		foreach ($invoiceids as $ids1) {
			active_log(sprintf($logMessage, $ids1["uid"], $ids1["id"]), $ids1["uid"]);
		}
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}

	public function active(array $params, callable $mayAccessClientId, string $logMessage)
	{
		$order_status = $params["status"] ?? "";
		if (!in_array($order_status, array_keys(config("domainstatus")))) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态有误")]);
		}
		$id = intval($params["id"] ?? 0);
		$hosts = $params["host"] ?? [];
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!is_array($hosts)) {
			return jsonrule(["status" => 400, "msg" => "实例参数错误"]);
		}
		try {
			[$order, $hostsToCreate] = \App\Support\ThinkDbBridge::transaction(function () use ($id, $hosts, $mayAccessClientId): array {
				$order = \App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$order) {
					throw new \DomainException(lang("订单不存在"));
				}
				if (!$mayAccessClientId((int) $order["uid"], true)) {
					throw new \DomainException(lang("NOT_USER_ID"));
				}
				$hostsToCreate = [];
				foreach ($hosts as $host) {
					$hostId = is_array($host) ? filter_var($host["id"] ?? null, FILTER_VALIDATE_INT) : false;
					if (!$hostId || $hostId < 0) {
						throw new \DomainException("实例参数错误");
					}
					$ownership = ["id" => $hostId, "orderid" => $id, "uid" => $order["uid"]];
					$hostData = \App\Support\ThinkDbBridge::name("host")->where($ownership)->lock()->find();
					if (!$hostData) {
						throw new \DomainException("实例不属于该订单");
					}
					$update = ["username" => $host["username"] ?? $hostData["username"], "serverid" => $host["server"] ?? $hostData["serverid"]];
					if (isset($host["password"]) && is_string($host["password"])) {
						$update["password"] = cmf_encrypt($host["password"]);
					}
					ThinkDbBridge::name("host")->where($ownership)->update($update);
					if (!empty($host["runcreate"]) && \App\Support\ThinkDbBridge::name("products")->where("id", $hostData["productid"])->value("auto_setup") === "on") {
						$hostsToCreate[$hostId] = $hostId;
					}
				}
				\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->update(["status" => "Active", "update_time" => time()]);
				return [$order, $hostsToCreate];
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
		$st = config("order_status");
		active_log(sprintf($logMessage, $id, $order["uid"], $st["Active"]["name"]), $order["uid"]);
		active_log(sprintf($logMessage, $id, $order["uid"], $st["Active"]["name"]), $order["uid"], "", 2);
		foreach ($hostsToCreate as $hostId) {
			$host_model = new \app\common\logic\Host();
			$result = $host_model->create($hostId);
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = ["host_id" => $hostId, "active_type_param" => [$hostId, ""]];
			$is_zjmf = $model_host->isZjmfApi($hostId);
			if ($result["status"] == 200) {
				$data_i["description"] = " 手动审核后 - 开通 Host ID:{$hostId}的产品成功";
				$logic_run_map->saveMap($data_i, 1, $is_zjmf ? 400 : 200, 1, 1);
			} else {
				$data_i["description"] = " 手动审核后 - 开通 Host ID:{$hostId}的产品失败：{$result["msg"]}";
				$logic_run_map->saveMap($data_i, 0, $is_zjmf ? 400 : 200, 1, 1);
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("审核通过")]);
	}

	public function changeStatus(array $params, callable $mayAccessClientId, string $logMessage)
	{
		$id = intval($params["id"] ?? 0);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$orderss = \App\Support\ThinkDbBridge::name("orders")->field("uid,status,update_time")->where("id", $id)->where("delete_time", 0)->find();
		if ($orderss && !$mayAccessClientId((int) $orderss["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if (!$orderss) {
			return jsonrule(["status" => 400, "msg" => lang("订单不存在")]);
		}
		$status = $params["status"] ?? "";
		$st = config("order_status");
		if (!isset(config("order_status")[$status])) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态错误")]);
		}
		\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->where("uid", $orderss["uid"])->update(["status" => $status, "update_time" => time()]);
		active_log(sprintf($logMessage, $id, $orderss["uid"], $st[$status]["name"]), $orderss["uid"]);
		active_log(sprintf($logMessage, $id, $orderss["uid"], $st[$status]["name"]), $orderss["uid"], "", 2);
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
}
