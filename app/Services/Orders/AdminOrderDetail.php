<?php

namespace App\Services\Orders;

final class AdminOrderDetail
{
	public function read(mixed $id, callable $mayAccessClientId)
	{
		$id = filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$gateways = gateway_list("gateways", 0);
		$row = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "c.id=o.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("invoices i", "o.invoiceid = i.id AND o.uid = i.uid")->field("o.notes as order_notes")->field("i.subtotal,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,i.payment as i_payment,c.username,c.ip,c.country,o.id,o.uid,o.status,o.create_time,o.amount,o.promo_code,o.payment,i.id as invoiceid,cu.prefix,cu.suffix")->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("payment", function ($value, $data) use($gateways) {
			$i_value = $data["i_payment"] ?: $value;
			if ($data["i_status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额支付";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $i_value) {
						return $v["title"];
					}
				}
			}
		})->where("o.delete_time", 0)->where("o.id", $id)->find();
		if (!$row || !$mayAccessClientId((int) $row["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$row["invoiceid"] = (int) ($row["invoiceid"] ?? 0);
		if ($row["invoiceid"] === 0) {
			$row["invoiceid_zh"] = lang("NO_INVOICE");
		} else {
			$row["invoiceid_zh"] = $row["invoiceid"];
		}
		$row["order_notes"] = $row["order_notes"] ?: "";
		$row["promo_code"] = promoShow($row["promo_code"]);
		$currency = \App\Support\ThinkDbBridge::name("clients")->alias("a")->join("currencies b", "a.currency = b.id")->field("b.prefix,b.suffix")->where("a.id", $row["uid"])->find();
		$servers = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")->join("orders o", "o.id = h.orderid")->distinct(true)->field("h.id,h.billingcycle,h.firstpaymentamount as amount,h.serverid,h.username,p.type,p.name,p.description,p.welcome_email,h.domainstatus,o.invoiceid as invoice_id")->withAttr("billingcycle", function ($value) {
			return config("billing_cycle")[$value];
		})->withAttr("description", function ($value) {
			return "";
		})->where("o.id", $id)->where("h.uid", $row["uid"])->select()->toArray();
		$upgrades_product = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id = b.id")->leftJoin("host c", "a.relid = c.id")->leftJoin("products d", "a.new_value = d.id")->distinct(true)->field("d.type,d.welcome_email,a.type as up_type,c.id,b.invoiceid as invoice_id,a.amount,a.new_cycle as billingcycle,c.serverid,c.username,d.name,a.description,a.status as domainstatus")->where("b.id", $id)->where("c.uid", $row["uid"])->where("a.type", "product")->withAttr("name", function ($value, $data) {
			if ($data["up_type"] == "product") {
				return "升降级产品";
			} elseif ($data["up_type"] == "configoptions") {
				return "升降级可配置项";
			} else {
				return "";
			}
		})->withAttr("billingcycle", function ($value) {
			if ($value) {
				return config("billing_cycle")[$value];
			} else {
				return "";
			}
		})->select()->toArray();
		$upgrades_configoptions = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id = b.id")->leftJoin("host c", "a.relid = c.id")->leftJoin("products d", "c.productid = d.id")->distinct(true)->field("d.type,d.welcome_email,a.type as up_type,c.id,b.invoiceid as invoice_id,a.amount,a.new_cycle as billingcycle,c.serverid,c.username,d.name,a.description,a.status as domainstatus")->where("b.id", $id)->where("c.uid", $row["uid"])->where("a.type", "configoptions")->withAttr("name", function ($value, $data) {
			if ($data["up_type"] == "product") {
				return "升降级产品";
			} elseif ($data["up_type"] == "configoptions") {
				return "升降级可配置项";
			} else {
				return "";
			}
		})->withAttr("billingcycle", function ($value) {
			if ($value) {
				return config("billing_cycle")[$value];
			} else {
				return "";
			}
		})->select()->toArray();
		if (!empty($upgrades_product[0]) || !empty($upgrades_configoptions[0])) {
			$servers = !empty($upgrades_product[0]) ? $upgrades_product : $upgrades_configoptions;
		}
		$total = 0;
		foreach ($servers as $k => $v) {
			$total = bcadd($total, $v["amount"], 2);
			$servers[$k]["invoice_id"] = config("invoice_payment_status")[$row["i_status"] ?? ""]
				?? ["name" => lang("NO_INVOICE"), "color" => "#000000"];
			$servers[$k]["amount"] = $currency["prefix"] . $v["amount"] . $currency["suffix"];
			$upgrad_status = ["Pending" => "待核验", "Completed" => "已完成"];
			$servers[$k]["domainstatus"] = config("domainstatus")[$servers[$k]["domainstatus"]] ?? $upgrad_status[$servers[$k]["domainstatus"]];
			$servers[$k]["runcreate"] = false;
			$servers[$k]["sendwolcome"] = false;
			if (empty($v["serverid"])) {
				$servers[$k]["server_group"] = "";
			} else {
				$gid = \App\Support\ThinkDbBridge::name("servers")->where("id", $v["serverid"])->value("gid");
				$servers[$k]["server_group"] = db("servers")->field("id,name")->where("gid", $gid)->select();
			}
		}
		$row["server"] = $servers;
		$row["total"] = $currency["prefix"] . $total . $currency["suffix"];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $row, "currency" => $currency, "order_status" => config("order_status")]);
	}

	public function notes(array $params, callable $mayAccessClientId, string $logMessage)
	{
		$id = intval($params["id"] ?? 0);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$validate = new \app\admin\validate\OrderValidate();
		if (!$validate->check($params)) {
			return jsonrule($validate->getError(), 400);
		}
		if (!array_key_exists("notes", $params)) {
			return jsonrule(["status" => 400, "msg" => "缺少备注参数"]);
		}
		$res = \App\Support\ThinkDbBridge::name("orders")->field("notes,uid")->where("id", $id)->where("delete_time", 0)->find();
		if ($res && !$mayAccessClientId((int) $res["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if (!$res) {
			return jsonrule(["status" => 400, "msg" => lang("订单不存在")]);
		}
		\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->where("uid", $res["uid"])->update(["notes" => $params["notes"]]);
		active_log(sprintf($logMessage, $id, $res["notes"], $params["notes"]), $res["uid"]);
		active_log(sprintf($logMessage, $id, $res["notes"], $params["notes"]), $res["uid"], "", 2);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "notes" => $params["notes"]]);
	}
}
