<?php

namespace App\Services\Billing\Home;

use App\Services\Billing\Core\InvoiceRefundDisplay;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class InvoiceLists
{
    public function __construct(private readonly mixed $request) {}

	/**
	 * @title 用户消费列表(产品)--订单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段(id,name,amount,create_time,paid_time,status,payment,type)
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:array require:0  other: desc:账单状态(Unpaid待支付，Paid已支付，Cancelled已取消)
	 * @param .name:keywords type:array require:0  other: desc:账单状态(Unpaid待支付，Paid已支付，Cancelled已取消)
	 * @return count:总数
	 * @return hosts:列表@
	 * @hosts  id:账单ID
	 * @hosts  hostid:产品ID
	 * @hosts  amount:金额
	 * @hosts  create_time:创建时间
	 * @hosts  paid_time:付款时间
	 * @hosts  status:状态
	 * @hosts  payment:支付方式
	 * @hosts  type:类型
	 * @throws
	 * @author wyh
	 * @url /invoices
	 * @method get
	 */
	public function index()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->only(["limit", "page", "order", "sort", "status", "keywords"]);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$status = !empty($params["status"]) ? $params["status"] : "";
		$keywords = !empty($params["keywords"]) ? $params["keywords"] : "";
		$data = [];
		$client_currency = getUserCurrency($uid);
		$suffix = $client_currency["suffix"];
		$data["currency"] = $client_currency;
		$matchedStatuses = [];
		$matchedTypes = [];
		if (isset($keywords[0])) {
			foreach (config("invoice_payment_status") as $k => $v) {
				if (strpos($v["name"], $keywords) !== false) {
					$matchedStatuses[] = $k;
				}
			}
			$tmp = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "升降级", "discount" => "客户折扣", "credit_limit" => "信用额"];
			foreach ($tmp as $k => $v) {
				if (strpos($v, $keywords) !== false) {
					$matchedTypes[] = $k;
				}
			}
			unset($tmp);
		}
		$keywordFilter = function (\think\db\Query $query) use($keywords, $matchedStatuses, $matchedTypes) {
			if (!isset($keywords[0])) {
				return;
			}
			$started = false;
			if (!empty($matchedStatuses)) {
				$query->whereIn("status", $matchedStatuses);
				$started = true;
			}
			if (!empty($matchedTypes)) {
				$started ? $query->whereOr("type", "in", $matchedTypes) : $query->whereIn("type", $matchedTypes);
				$started = true;
			}
			foreach (["id", "paid_time", "total"] as $col) {
				if ($started) {
					$query->whereOr($col, "like", "%{$keywords}%");
				} else {
					$query->where($col, "like", "%{$keywords}%");
					$started = true;
				}
			}
		};
		$gateways = gateway_list();
		$count = \App\Support\ThinkDbBridge::name("invoices")->field("id,paid_time,status,payment,subtotal as total,type as invoice_type,subtotal as sub,credit")->where("delete_time", 0)->where("is_delete", 0)->where("uid", $uid)->where(function (\think\db\Query $query) {
			$query->where("type", "product")->whereOr("type", "upgrade");
		})->where(function (\think\db\Query $query) use($status) {
			if (!empty($status)) {
				$query->where("status", $status);
			}
		})->where($keywordFilter)->count();
		$data["count"] = $count;
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,paid_time,status,payment,subtotal as total,type as invoice_type,subtotal as sub,credit,use_credit_limit")->where("delete_time", 0)->where("is_delete", 0)->where("uid", $uid)->where(function (\think\db\Query $query) {
			$query->where("type", "product")->whereOr("type", "upgrade");
		})->where(function (\think\db\Query $query) use($status) {
			if (!empty($status)) {
				$query->where("status", $status);
			}
		})->where($keywordFilter)->order($order, $sort)->order("id", "desc")->limit($limit)->page($page)->select()->toArray();
		foreach ($invoices as $k => $invoice) {
			if ($invoice["status"] == "Paid") {
				if ($invoice["use_credit_limit"] == 1) {
					return "信用额";
				} else {
					if ($invoice["sub"] == $invoice["credit"]) {
						$invoices[$k]["payment_zh"] = "余额支付";
					} else {
						if ($invoice["sub"] > $invoice["credit"] && $invoice["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $invoice["payment"]) {
									$invoices[$k]["payment_zh"] = "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $invoice["payment"]) {
									$invoices[$k]["payment_zh"] = $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $invoice["payment"]) {
						$invoices[$k]["payment_zh"] = $v["title"];
					}
				}
			}
			$invoices[$k]["status_zh"] = config("invoice_payment_status")[$invoice["status"]];
			$developer_app_product_type = array_keys(config("developer_app_product_type"));
			if ($invoice["invoice_type"] == "upgrade") {
				$items = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->field("a.id,c.id as hostid,a.invoice_id,d.name,c.domain,a.amount as total,c.create_time as paid_time,a.type,a.description as status,a.payment as payment_zh,c.dedicatedip,c.regdate,c.nextduedate,d.type as product_type")->join("upgrades b", "a.rel_id = b.id")->join("host c", "b.relid = c.id")->leftJoin("products d", "c.productid = d.id")->where("a.delete_time", 0)->where("a.type", "upgrade")->where("a.rel_id", "<>", 0)->where("a.invoice_id", $invoice["id"])->whereNotIn("d.type", $developer_app_product_type)->withAttr("id", function ($value) use($invoice) {
					return $invoice["id"] . "-" . $value;
				})->withAttr("invoice_id", function ($value) {
					return "items";
				})->withAttr("status", function ($value) use($invoice) {
					return $invoice["status"];
				})->withAttr("paid_time", function ($value) use($invoice) {
					return $invoice["paid_time"];
				})->withAttr("payment_zh", function ($value) use($invoice, $gateways) {
					if ($invoice["status"] == "Paid") {
						if ($invoice["use_credit_limit"] == 1) {
							return "信用额";
						} else {
							if ($invoice["sub"] == $invoice["credit"]) {
								return "余额支付";
							} else {
								if ($invoice["sub"] > $invoice["credit"] && $invoice["credit"] > 0) {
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
				})->withAttr("nextduedate", function ($value, $data) {
					if ($data["type"] == "setup" || $data["type"] == "promo") {
						return 0;
					} else {
						return $value;
					}
				})->withAttr("type", function ($value) {
					if ($value == "host") {
						return "产品";
					} elseif ($value == "upgrade") {
						return "升降级";
					} elseif ($value == "recharge") {
						return "充值";
					} elseif ($value == "discount") {
						return "客户折扣";
					} elseif ($value == "renew") {
						return "续费";
					} elseif ($value == "zjmf_reinstall_times") {
						return "重装";
					} elseif ($value == "zjmf_flow_packet") {
						return "流量包";
					} elseif ($value == "setup") {
						return "初装费";
					} elseif ($value == "promo") {
						return "优惠码";
					} elseif ($value == "contract") {
						return "合同邮费";
					} else {
						return "";
					}
				})->order("a.id", "desc")->select()->toArray();
			} else {
				$items = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->field("a.id,b.id as hostid,a.invoice_id,c.name,b.domain,a.amount as total,b.create_time as paid_time,a.type,a.description as status,a.payment as payment_zh,b.dedicatedip,b.regdate,b.nextduedate,c.type as product_type")->join("host b", "b.id = a.rel_id")->leftJoin("products c", "b.productid = c.id")->where("a.delete_time", 0)->where("a.type", "<>", "upgrade")->where("a.rel_id", "<>", 0)->where("a.invoice_id", $invoice["id"])->whereNotIn("c.type", $developer_app_product_type)->withAttr("id", function ($value) use($invoice) {
					return $invoice["id"] . "-" . $value;
				})->withAttr("invoice_id", function ($value) {
					return "items";
				})->withAttr("status", function ($value) use($invoice) {
					return $invoice["status"];
				})->withAttr("paid_time", function ($value) use($invoice) {
					return $invoice["paid_time"];
				})->withAttr("payment_zh", function ($value) use($invoice, $gateways) {
					if ($invoice["status"] == "Paid") {
						if ($invoice["use_credit_limit"] == 1) {
							return "信用额";
						} else {
							if ($invoice["sub"] == $invoice["credit"]) {
								return "余额支付";
							} else {
								if ($invoice["sub"] > $invoice["credit"] && $invoice["credit"] > 0) {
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
				})->withAttr("nextduedate", function ($value, $data) {
					if ($data["type"] == "setup" || $data["type"] == "promo") {
						return 0;
					} else {
						return $value;
					}
				})->withAttr("type", function ($value) {
					if ($value == "host") {
						return "产品";
					} elseif ($value == "upgrade") {
						return "升降级";
					} elseif ($value == "recharge") {
						return "充值";
					} elseif ($value == "renew") {
						return "续费";
					} elseif ($value == "discount") {
						return "客户折扣";
					} elseif ($value == "zjmf_reinstall_times") {
						return "重装";
					} elseif ($value == "zjmf_flow_packet") {
						return "流量包";
					} elseif ($value == "setup") {
						return "初装费";
					} elseif ($value == "promo") {
						return "优惠码";
					} elseif ($value == "credit_limit") {
						return "信用额";
					} elseif ($value == "contract") {
						return "合同邮费";
					} else {
						return "";
					}
				})->order("a.id", "desc")->select()->toArray();
			}
			if (!empty($items)) {
				$invoices[$k]["items"] = $items;
			} else {
				unset($invoices[$k]);
			}
		}
		$invoices = array_values($invoices);
		$data["invoices"] = app(InvoiceRefundDisplay::class)->append($invoices);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 账单
	 * @description 接口说明:账单
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段(id,name,amount,create_time,paid_time,status,payment,type)
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:array require:0  other: desc:账单状态(Unpaid待支付，Paid已支付,Refunded已退款) 全部就不传此字段
	 * @return  currency:货币
	 * @return  total:总数
	 * @return  invoices:账单@
	 * @invoices  id: 账单ID
	 * @invoices  invoice_num:
	 * @invoices  subtotal:
	 * @invoices  type:类型
	 * @invoices  paid_time:支付日期
	 * @invoices  due_time:逾期
	 * @invoices  status:支付状态
	 * @invoices  payment:支付方式
	 * @invoices  status_zh：
	 * @invoices  payment_zh
	 * @invoices  type_zh
	 * @throws
	 * @author wyh
	 * @time 2020-11-26
	 * @url /get_invoices
	 * @method GET
	 */
	public function getInvoices()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->only(["limit", "page", "order", "sort", "status"]);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$status = !empty($params["status"]) ? trim($params["status"]) : "";
		if (!in_array($order, ["id", "subtotal", "paid_time", "due_time", "status", "create_time", "type", "delete_time"])) {
			$order = "id";
		}
		$data = [];
		$client_currency = getUserCurrency($uid);
		$query = \App\Support\ThinkDbBridge::name("invoices")->alias("b")
			->where("b.delete_time", 0)->where("b.is_delete", 0)
			->where("b.status", "<>", "Cancelled")->where("b.uid", $uid);
		if (!empty($status)) {
			$query->where("b.status", $status);
		}
		$query->getBuilder()->whereExists(DB::table("invoice_items")->selectRaw("1")
			->whereColumn("invoice_items.invoice_id", DB::raw("b.id")));
		$total = $query->count();
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$invoice_type = config("invoice_type_all");
		$invoices = $query->field("b.id,b.invoice_num,b.subtotal,b.type,b.paid_time,b.due_time,b.status,b.use_credit_limit,b.subtotal as sub,
            b.payment,b.create_time as status_zh,b.payment as payment_zh,b.delete_time as type_zh,b.credit")->withAttr("status_zh", function ($value, $data) use($invoice_payment_status) {
			return $invoice_payment_status[$data["status"]] ?? "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额支付";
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
			return "";
		})->withAttr("type_zh", function ($value, $data) use($invoice_type) {
			return $invoice_type[$data["type"]] ?? "";
		})->order("b." . $order, $sort)->order("b.paid_time", "desc")->order("b.id", "desc")->limit($limit)->page($page)->select()->toArray();
		$data["currency"] = $client_currency;
		$data["total"] = $total;
		$data["invoices"] = app(InvoiceRefundDisplay::class)->append($invoices);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
