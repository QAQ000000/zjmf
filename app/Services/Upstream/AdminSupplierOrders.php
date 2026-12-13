<?php

namespace App\Services\Upstream;

use App\Http\Requests\Admin\OrderHostsRequest;
use App\Services\Orders\AdminOrderCommissionCalculator;
use App\Services\Orders\AdminOrderHosts;
use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminSupplierOrders
{
	/**
	 * @title 订单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:uid type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @param .name:sale_id type:int require:0  other: desc:1,
	 * @param .name:zjmf_api_id type:int require:0  other: desc:魔方api ID(接口里传此值)
	 * @return  list:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  ordernum：订单号
	 * @list  create_time:
	 * @list  username:
	 * @list  payment:付款方式
	 * @list  amount:总计
	 * @list  pay_status:付款状态
	 * @list  status:状态
	 * @author wyh
	 * @url admin/zjmf_finance_api/order
	 * @method get
	 */
	public function apiOrder(array $params, $page, $limit, $order, $sort, ?array $orderClientIds, ?array $hostOwners)
	{
		$query = $this->supplierOrderQuery($params, $orderClientIds);
		$totals = (clone $query->getBuilder())->selectRaw("COUNT(*) AS order_count, SUM(o.amount) AS amount")->first();
		$gateways = gateway_list1("gateways", 0);
		$query->field("o.notes as order_notes,i.type,i.subtotal,c.username,c.companyname,c.notes,o.id,o.uid,c.sale_id,o.status,o.ordernum,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,o.create_time,o.invoiceid,o.amount,o.amount as am,o.payment,cu.prefix,cu.suffix,u.user_nickname,i.delete_time,i.payment as i_payment");
		$query->getBuilder()->selectSub(DB::table("upgrades")->selectRaw("MIN(id)")
			->whereColumn("order_id", DB::raw("o.id")), "upid");
		$rows = $query->withAttr("payment", function ($value, $data) use($gateways) {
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
		})->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->page($page)->limit($limit)->order([$this->supplierOrderSortColumn($order) => $sort, "o.id" => $sort])->select()->toArray();
		$orderHosts = app(AdminOrderHosts::class);
		$previewLimit = $orderHosts->previewLimit($params);
		$hostsByOrder = $orderHosts->listing($rows, $previewLimit, $this->supplierOrderProducts($params), $hostOwners);
		$order_status = config("order_status");
		$invoice_payment_status = config("invoice_payment_status");
		$price_total_page = 0;
		foreach ($rows as &$row) {
			$row["order_notes"] = $row["order_notes"] ?: "";
			$price_total_page = bcadd($row["am"], $price_total_page, 2);
			$invoice_status = $row["i_status"];
			$hosts = $hostsByOrder[$row["id"]];
			$row["hosts"] = $hosts["list"];
			if ($previewLimit !== null) {
				$row["hosts_count"] = $hosts["count"];
				$row["hosts_has_more"] = $hosts["count"] > count($hosts["list"]);
			}
			$row["order_status"] = $order_status[$row["status"]];
			if (empty($row["invoiceid"]) || empty($invoice_status)) {
				$row["pay_status"] = ["name" => lang("NO_INVOICE"), "color" => "#808080"];
				$row["pay_status_tmp"] = "0";
			} else {
				if ($row["delete_time"] > 0) {
					$row["pay_status"] = ["name" => lang("账单已删除"), "color" => "#808080"];
					$row["pay_status_tmp"] = "0";
				} else {
					$row["pay_status"] = $invoice_payment_status[$invoice_status];
					$row["pay_status_tmp"] = $invoice_status;
				}
			}
		}
		unset($row);
		$arr = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows,
			"count" => (int) $totals->order_count, "price_total" => (float) ($totals->amount ?? 0), "price_total_page" => $price_total_page];
		return jsonrule($arr);
	}

	public function apiOrderHosts(OrderHostsRequest $request, AdminOrderHosts $hosts, ?array $orderClientIds, ?array $hostOwners)
	{
		$params = $request->safe()->only(["zjmf_api_id"]);
		$query = $this->supplierOrderQuery($params, $orderClientIds)->where("o.id", $request->orderId())
			->field("o.id,o.uid,i.type,i.subtotal,cu.prefix,cu.suffix");
		$query->getBuilder()->selectSub(DB::table("upgrades")->selectRaw("MIN(id)")
			->whereColumn("order_id", DB::raw("o.id")), "upid");
		$order = $query->find();
		if ($order === null) {
			return jsonrule(["status" => 404, "msg" => lang("ID_ERROR")]);
		}

		return jsonrule(["status" => 200, "data" => $hosts->page($order, $request->page(), $request->limit(),
			$this->supplierOrderProducts($params), $hostOwners)]);
	}

	/**
	 * @title 订单提成
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:username type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @return  rows:列表@
	 * @list  sum:提成
	 * @author wyh
	 * @url admin/zjmf_finance_api/order_commission
	 * @method post
	 */
	public function apiOrderCom(array $params, $page, $limit, $order, $sort, ?array $orderClientIds, callable $getLadder)
	{
		$query = $this->supplierOrderQuery($params, $orderClientIds);
		$sums1 = bcadd((clone $query->getBuilder())->sum(DB::raw("o.amount")), "0", 2);
		$rows = $query->field("i.status,i.type,o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount as am,i.use_credit_limit,i.id as invoice_id")
			->page($page)->limit($limit)->order([$this->supplierOrderSortColumn($order) => $sort, "o.id" => $sort])->select()->toArray();
		$commissions = app(AdminOrderCommissionCalculator::class)->calculate($rows, $getLadder, $this->supplierOrderProducts($params));
		session_write_close();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")] + $commissions + ["totalprice" => $sums1]);
	}

	private function supplierOrderQuery(array $params, ?array $orderClientIds): ThinkQueryBuilder
	{
		$query = ThinkDbBridge::name("orders")->alias("o")
			->leftJoin("clients c", "o.uid=c.id")->leftJoin("currencies cu", "cu.id=c.currency")
			->leftJoin("user u", "u.id=c.sale_id")->leftJoin("invoices i", "o.invoiceid=i.id")
			->where("o.delete_time", 0)
			->where("o.create_time", ">=", $params["start_time"] ?? 0)
			->where("o.create_time", "<=", $params["end_time"] ?? time());

		$ordered = DB::table("host")->selectRaw("1")
			->whereColumn("orderid", DB::raw("o.id"))
			->whereIn("productid", $this->supplierOrderProducts($params));
		$upgraded = DB::table("upgrades as up")->selectRaw("1")
			->join("host as h", "h.id", "=", "up.relid")
			->whereColumn("up.order_id", DB::raw("o.id"))
			->whereIn("h.productid", $this->supplierOrderProducts($params));
		$query->getBuilder()->where(static fn (Builder $orders) =>
			$orders->whereExists($ordered)->orWhereExists($upgraded));

		foreach (["id" => "o.id", "username" => "c.username", "ordernum" => "o.ordernum", "amount" => "o.amount", "status" => "o.status"] as $param => $column) {
			if (isset($params[$param]) && $params[$param] !== "") {
				$query->where($column, "like", "%{$params[$param]}%");
			}
		}
		foreach (["uid" => "c.id", "sale_id" => "c.sale_id"] as $param => $column) {
			if (!empty($params[$param])) {
				$query->where($column, $params[$param]);
			}
		}
		if (!empty($params["payment"])) {
			match ($params["payment"]) {
				"creditLimitPay" => $query->where("i.use_credit_limit", 1),
				"creditPay" => $query->where("i.credit", ">", 0),
				default => $query->where("o.payment", $params["payment"]),
			};
		}
		$payStatus = $params["pay_status"] ?? "";
		if ($payStatus === "0" || $payStatus === 0) {
			$query->where("o.invoiceid", 0);
		} elseif ($payStatus !== "") {
			$query->where("i.status", $payStatus);
		}
		if ($orderClientIds !== null) {
			$query->whereIn("c.id", $orderClientIds);
		}

		return $query;
	}

	private function supplierOrderProducts(array $params): Builder
	{
		$products = DB::table("products as p")->select("p.id")
			->join("zjmf_finance_api as d", function ($join) {
				$join->on("p.zjmf_api_id", "=", "d.id")->orOn("p.upper_reaches_id", "=", "d.id");
			})->where("d.is_resource", 0)->where("d.id", ">", 0);
		if (!empty($params["zjmf_api_id"])) {
			$products->where("d.id", $params["zjmf_api_id"]);
		}

		return $products;
	}

	private function supplierOrderSortColumn(?string $order): string
	{
		return $order === "client_id" ? "o.uid" : "o." . ($order ?: "id");
	}

	/**
	 * @title 续费订单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:zjmf_api_id type:int require:0  other: desc:智简魔方api ID
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:status type:int require:0  other: desc:支付状态
	 * @return  list:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  ordernum：订单号
	 * @list  create_time:
	 * @list  username:
	 * @list  payment:付款方式
	 * @list  amount:总计
	 * @list  status:状态
	 * @author wyh
	 * @url admin/zjmf_finance_api/renew
	 * @method get
	 */
	public function getRenew(array $param, ?array $clientIds)
	{
		$page = ($param["page"] ?? 0) ?: config("page");
		$limit = ($param["limit"] ?? 0) ?: config("limit");
		$order = match ($param["order"] ?? "") {
			"id" => "a.id",
			"amount" => "d.amount",
			"nextduedate" => "e.nextduedate",
			"paid_time", "" => "a.paid_time",
			default => $param["order"],
		};
		$sort = ($param["sort"] ?? "") ?: "desc";
		$query = ThinkDbBridge::name("invoices")->alias("a")
			->leftJoin("clients b", "a.uid=b.id")->leftJoin("currencies c", "b.currency=c.id")
			->join("invoice_items d", "a.id=d.invoice_id")->join("host e", "d.rel_id=e.id")
			->join("products f", "f.id=e.productid")->where("d.type", "renew")
			->where("a.paid_time", ">=", ($param["start_time"] ?? 0) ?: 0)
			->where("a.paid_time", "<=", ($param["end_time"] ?? 0) ?: time());
		// A renewal line matches a supplier once even when its product has two bindings.
		$query->getBuilder()->whereIn(DB::raw("f.id"), $this->supplierOrderProducts($param));
		if (!empty($param["status"])) {
			$query->where("a.status", $param["status"]);
		}
		if ($clientIds !== null) {
			$query->whereIn("a.uid", $clientIds)->whereIn("e.uid", $clientIds);
		}
		$count = $query->count("d.id");
		$gateways = gateway_list1("gateways", 0);
		$query->field("a.id,a.uid,e.id as hostid,b.username,b.companyname,f.name,e.domain,e.dedicatedip,e.assignedips,e.nextduedate,d.amount,
			a.payment,c.prefix,c.suffix,a.use_credit_limit,a.credit,a.subtotal as sub,a.status,d.id as invoice_item_id,e.billingcycle");
		if (Schema::hasTable("paid_upstream_renewals")) {
			$query->leftJoin("paid_upstream_renewals r", "r.invoice_item_id=d.id")->field("r.cost as recorded_cost");
		}
		if (Schema::hasColumns("invoices", ["cost", "supplier_invoiceid"])) {
			// An old invoice-level cost belongs to the row only if it has a single renewal line.
			$otherRenewals = DB::table("invoice_items")->selectRaw("1")
				->whereColumn("invoice_id", DB::raw("a.id"))->whereColumn("id", "<>", DB::raw("d.id"))
				->where("type", "renew");
			$query->fieldRaw("CASE WHEN a.type = ? AND a.supplier_invoiceid > 0 AND NOT EXISTS (" . $otherRenewals->toSql()
				. ") THEN a.cost END AS legacy_cost", ["renew", ...$otherRenewals->getBindings()]);
		}
		$rows = $query->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $value) {
						return $v["title"];
					}
				}
			}
		})->page($page)->limit($limit)->order($order, $sort)->order("d.id", $sort)->select()->toArray();
		$renewalCycles = DB::table("renew_cycle")->whereIn("relid", array_column($rows, "invoice_item_id"))
			->where("delete_time", 0)->orderBy("id")->pluck("new_cycle", "relid");
		$cycleLabels = config("billing_cycle");
		foreach ($rows as &$row) {
			$cycle = ($renewalCycles[$row["invoice_item_id"]] ?? "") ?: $row["billingcycle"];
			$row["cycle"] = $cycleLabels[$cycle] ?? $cycle;
			$recordedCost = $row["recorded_cost"] ?? "";
			$row["cost"] = $recordedCost !== "" ? $recordedCost : ($row["legacy_cost"] ?? "-");
			unset($row["invoice_item_id"], $row["billingcycle"], $row["recorded_cost"], $row["legacy_cost"]);
		}
		unset($row);
		$arr = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["lists" => $rows, "count" => $count]];
		return jsonrule($arr);
	}
}
