<?php

namespace Tests\Fixtures;

/** Frozen product report from 626ccd1, for full JSON parity on small fixtures. */
final class LegacyProductIncomeReport extends \App\Http\Controllers\Admin\ReportsController
{
	public function productIncome()
	{
		$param = $this->request->param();
		$year = isset($param["year"]) && $param["year"] ? $param["year"] : date("Y");
		$month = isset($param["month"]) && $param["month"] ? $param["month"] : date("m");
		$limit = input("get.limit", 50, "int");
		$page = input("get.page", 1, "int");
		$start_time = strtotime($year . "-" . $month . "-01");
		$end_time = strtotime($year . "-" . $month . "-" . date("t", $start_time) . " 23:59:59");
		$default_currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->find();
		$product_groups = \App\Support\ThinkDbBridge::name("product_groups")->where("hidden", 0)->field("id,name")->order("order", "ASC")->page($page)->limit($limit)->select()->toArray();
		$product_groups_counts = \App\Support\ThinkDbBridge::name("product_groups")->where("hidden", 0)->field("id,name")->order("order", "ASC")->count();
		if ($product_groups) {
			foreach ($product_groups as &$item) {
				$products = \App\Support\ThinkDbBridge::name("products")->field("id,name")->where("hidden", 0)->where("gid", $item["id"])->order("create_time", "desc")->order("order", "desc")->select()->toArray();
				if ($products) {
					foreach ($products as &$p_item) {
						$new_order_amount = 0;
						$new_order_num = 0;
						$renew_order_amount = 0;
						$renew_order_num = 0;
						$new_order = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("invoice_items im", "im.rel_id = h.id")->leftJoin("invoices i", "im.invoice_id = i.id")->whereIn("i.status", ["Paid", "Refunded"])->where("i.type", "product")->where("h.productid", $p_item["id"])->where("i.paid_time", "between", [$start_time, $end_time])->fieldRaw("sum(im.amount) as amount,count(distinct h.id) as num,group_concat(distinct i.id) as ids ")->find();
						$new_order_amount = $new_order["amount"];
						$new_order_num = $new_order["num"];
						if ($new_order["ids"]) {
							$ids = array_unique(explode(",", $new_order["ids"]));
							$new_order_refund = \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", "in", $ids)->where("refund", ">", 0)->sum("amount_out");
							$credit_refund = \App\Support\ThinkDbBridge::name("credit")->whereIn("relid", $ids)->where("description", "like", "%Credit Removed from Invoice #%")->sum("amount");
							$new_order_refund = bcsub($new_order_refund, $credit_refund);
							$new_order_amount = bcsub($new_order_amount, $new_order_refund, 2);
						}
						$renew = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("invoice_items im", "im.rel_id = h.id")->leftJoin("invoices i", "im.invoice_id = i.id")->leftJoin("products p", "p.id = h.productid")->where("i.status", "Paid")->where("i.type", "renew")->where("im.type", "renew")->where("p.id", $p_item["id"])->whereBetweenTime("paid_time", $start_time, $end_time)->fieldRaw("count( distinct im.id) as num,group_concat( distinct i.id) as ids ")->find();
						$ids = array_unique(explode(",", $renew["ids"]));
						$renew_order_amount = \App\Support\ThinkDbBridge::name("invoices")->where("id", "in", $ids)->sum("subtotal");
						$renew_order_num = $renew["num"];
						if ($renew["ids"]) {
							$renew_order_refund = \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", "in", $ids)->where("refund", ">", 0)->sum("amount_out");
							$renew_order_amount = bcsub($renew_order_amount, $renew_order_refund, 2);
						}
						$p_item["new_order_amount"] = $new_order_amount ?? 0;
						$p_item["new_order_num"] = $new_order_num ?? 0;
						$p_item["renew_order_amount"] = $renew_order_amount ?? 0;
						$p_item["renew_order_num"] = $renew_order_num ?? 0;
						$p_item["total_amount"] = bcadd($p_item["renew_order_amount"], $p_item["new_order_amount"], 2);
						$p_item["new_order_prefix"] = $new_order[0]["prefix"] ?? $default_currency["prefix"];
						$p_item["new_order_suffix"] = $new_order[0]["suffix"] ?? $default_currency["suffix"];
						$p_item["renew_order_prefix"] = $renew[0]["prefix"] ?? $default_currency["prefix"];
						$p_item["renew_order_suffix"] = $renew[0]["suffix"] ?? $default_currency["suffix"];
					}
				}
				$item["products"] = $products;
			}
		}
		$year = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("invoices i", "i.id = o.invoiceid")->where("i.status", "Paid")->where("i.delete_time", 0)->order("i.create_time", "asc")->group("year")->fieldRaw("FROM_UNIXTIME(i.create_time,'%Y') as year")->value('year');
		$years = [];
		$now_year = date("Y");
		if ($year) {
			for ($i = $year; $i <= $now_year; $i++) {
				$temp["label"] = $i . "年";
				$temp["value"] = $i;
				$years[] = $temp;
			}
		} else {
			$temp["label"] = $now_year . "年";
			$temp["value"] = $now_year;
			$years[] = $temp;
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "years" => $years, "groups_count" => $product_groups_counts, "data" => $product_groups]);
	}
}
