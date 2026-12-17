<?php

/**
 * 时间 2020/6/22 16:42
 * @title 更新推荐关系
 * @desc  更新推荐关系
 * @param int $uid - 用户uid require
 * @author lgd
 * @version v1.03
 */
function update_aff($uid, $type = 0)
{
	$affi = think_cookie("AffiliateID");
	$is_open = configuration("affiliate_enabled");
	if ($is_open) {
		if (!empty($affi)) {
			$af = db("affiliates")->field("id")->where("url_identy", $affi)->find();
			$au = \App\Support\ThinkDbBridge::name("affiliates_user")->field("id")->where("uid", $uid)->find();
			if (empty($au)) {
				$data = ["affid" => $af["id"], "uid" => $uid, "create_time" => time()];
				\App\Support\ThinkDbBridge::name("affiliates_user")->insertGetId($data);
				if ($type == 1) {
					db("affiliates")->where("id", $af["id"])->setInc("registcount", 1);
					if (configuration("affiliate_invited")) {
						$affiliate_invited_money = configuration("affiliate_invited_money") ?: 0;
						\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->setInc("credit", $affiliate_invited_money);
						credit_log(["uid" => $uid, "desc" => "Promotion program activity reward", "amount" => $affiliate_invited_money]);
					}
				} elseif ($type == 2) {
					db("affiliates")->where("id", $af["id"])->setInc("payamount", 1);
				}
			} else {
				if ($type == 2) {
					db("affiliates")->where("id", $af["id"])->setInc("payamount", 1);
				}
			}
		} else {
			if ($type == 2) {
				$au = \App\Support\ThinkDbBridge::name("affiliates_user")->field("affid")->where("uid", $uid)->find();
				db("affiliates")->where("id", $au["affid"])->setInc("payamount", 1);
			}
		}
	}
}

/**
 * 时间 2020/6/22 16:42
 * @title 后台更新推荐关系
 * @desc  后台更新推荐关系
 * @param int $uid - 用户uid require
 * @author xue
 * @version v1.03
 */
function admin_update_aff($uid, $aff_id_uid)
{
	return \App\Support\ThinkDbBridge::transaction(function () use($uid, $aff_id_uid) {
		$aff_id = \App\Support\ThinkDbBridge::name("affiliates")->where("uid", $aff_id_uid)->value("id");
		$au = \App\Support\ThinkDbBridge::name("affiliates_user")->field("id,affid")->where("uid", $uid)->find();
		$affiliates_user_temp = \App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("uid", $uid)->value("affid_uid");
		if ($aff_id_uid != 0) {
			if ($aff_id) {
				if (!empty($affiliates_user_temp)) {
					\App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("uid", $uid)->delete();
				}
				if (empty($au)) {
					$data = ["affid" => $aff_id, "uid" => $uid, "create_time" => time()];
					\App\Support\ThinkDbBridge::name("affiliates_user")->insertGetId($data);
					db("affiliates")->where("id", $aff_id)->setInc("registcount", 1);
				} else {
					if (!empty($au["affid"])) {
						if ($au["affid"] != $aff_id) {
							\App\Support\ThinkDbBridge::name("affiliates_user")->where("uid", $uid)->update(["affid" => $aff_id]);
							\App\Support\ThinkDbBridge::name("affiliates")->where("id", $aff_id)->setInc("registcount", 1);
							\App\Support\ThinkDbBridge::name("affiliates")->where("id", $au["affid"])->setDec("registcount", 1);
						}
					}
				}
			} else {
				if (!empty($au["affid"])) {
					\App\Support\ThinkDbBridge::name("affiliates")->where("id", $au["affid"])->setDec("registcount", 1);
					\App\Support\ThinkDbBridge::name("affiliates_user")->where("uid", $uid)->delete();
				}
				if (empty($affiliates_user_temp)) {
					$data = ["affid_uid" => $aff_id_uid, "uid" => $uid];
					\App\Support\ThinkDbBridge::name("affiliates_user_temp")->insertGetId($data);
				} else {
					if ($aff_id_uid != $affiliates_user_temp) {
						\App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("uid", $uid)->update(["affid_uid" => $aff_id_uid]);
					}
				}
			}
		} else {
			if (!empty($au["affid"])) {
				\App\Support\ThinkDbBridge::name("affiliates")->where("id", $au["affid"])->where("registcount", ">", 0)->setDec("registcount", 1);
				\App\Support\ThinkDbBridge::name("affiliates_user")->where("uid", $uid)->delete();
			}
			\App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("uid", $uid)->delete();
		}
	});
}

function getProductCommission($oid, $type, $uid, $create_time, $ladder, $invoiceid = 0)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->productCommission(
		(int) $invoiceid, (string) $type, (int) $uid, (int) $create_time, (array) $ladder, false
	);
}

function getProductCount($oid, $type, $uid, $create_time)
{
	$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->join("products b", "a.productid = b.id")->field("b.id,a.id as hostid,a.uid")->where("a.orderid", $oid)->order("a.id", "desc")->select()->toArray();
	if ($type == "renew") {
		foreach ($hosts as $key => $val) {
			$affiliates = \App\Support\ThinkDbBridge::name("affiliates_products_setting")->where("pid", $val["id"])->find();
			if ($affiliates["affiliate_enabled"] == 1) {
				if ($affiliates("affiliate_is_renew") != 1) {
					return false;
					break;
				}
			}
			if ($affiliates["affiliate_enabled"] != 1 && $affiliates["affiliate_enabled"] != 2) {
				if (configuration("affiliate_is_renew") != 1) {
					return false;
					break;
				}
			}
		}
	} elseif ($type == "product") {
		$ordercount = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "o.uid=c.id")->join("invoices i", "i.id=o.invoiceid")->field("o.id")->where("i.status", "in", "Paid,Refunded")->where("o.create_time", "<", $create_time)->where("c.id", $uid)->count();
		if ($ordercount > 0) {
			foreach ($hosts as $key => $val) {
				if (configuration("affiliate_is_reorder") != 1) {
					return false;
					break;
				}
			}
		} else {
			foreach ($hosts as $key => $val) {
				$affiliates = \App\Support\ThinkDbBridge::name("affiliates_products_setting")->where("pid", $val["id"])->find();
				if ($affiliates["affiliate_enabled"] != 1 && $affiliates["affiliate_enabled"] != 2) {
					if (configuration("affiliate_enabled") != 1) {
						return false;
						break;
					}
				}
			}
		}
	} else {
		return false;
	}
	return true;
}

function getAffBycount($total, $id)
{
	$affiliates = \App\Support\ThinkDbBridge::name("affiliates_user_setting")->where("uid", $id)->find();
	$affiliate_enabled = configuration("affiliate_enabled");
	if ($affiliate_enabled != 1) {
		return 0;
	}
	$products = array_values(array_filter($total, static fn ($row) => $row["type"] === "product"));
	if (!$products) {
		return 0;
	}
	$checkReorder = ($affiliates["affiliate_is_reorder"] ?? null) != 1 && configuration("affiliate_is_reorder") != 1;
	$count = 0;
	foreach (array_chunk($products, 500) as $chunk) {
		$targets = null;
		foreach ($chunk as $row) {
			$target = \Illuminate\Support\Facades\DB::query()->selectRaw(
				'? as invoice_id, ? as uid, ? as create_time, ? as order_id',
				[$row["invoiceid"], $row["uid"], $row["create_time"], $row["id"]]
			);
			$targets === null ? $targets = $target : $targets->unionAll($target);
		}
		$query = \Illuminate\Support\Facades\DB::query()->fromSub($targets, 'target')
			->whereExists(static function ($query) {
				$query->selectRaw('1')->from('invoice_items as ii')->join('host as h', 'h.id', '=', 'ii.rel_id')
					->join('affiliates_products_setting as ps', 'ps.pid', '=', 'h.productid')
					->whereColumn('ii.invoice_id', 'target.invoice_id')->where('ps.affiliate_enabled', '<>', 2);
			});
		if ($checkReorder) {
			$query->where(static function ($query) {
				$query->whereNotExists(static function ($query) {
					$query->selectRaw('1')->from('orders as o')->join('clients as c', 'c.id', '=', 'o.uid')
						->join('invoices as i', 'i.id', '=', 'o.invoiceid')->whereIn('i.status', ['Paid', 'Refunded'])
						->whereColumn('o.create_time', '<', 'target.create_time')->whereColumn('c.id', 'target.uid');
				})->orWhereNotExists(static function ($query) {
					$query->selectRaw('1')->from('host as h')->join('products as p', 'p.id', '=', 'h.productid')
						->whereColumn('h.orderid', 'target.order_id');
				});
			});
		}
		$count += $query->count();
	}
	return $count;
}

/**
 * 账单中是否有商品关闭推介计划
 * @param $invoice_id
 * @return bool|float|int|string
 */
function isAffInvoiceProduct($invoice_id)
{
	$host_ids = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoice_id)->column("rel_id");
	if (!$host_ids) {
		return false;
	}
	$pro_ids = \App\Support\ThinkDbBridge::name("host")->whereIn("id", array_unique($host_ids))->column("productid");
	return \App\Support\ThinkDbBridge::name("affiliates_products_setting")->where("affiliate_enabled", "<>", 2)->whereIn("pid", $pro_ids)->count();
}

function getCountByaff($oid, $type, $uid, $create_time)
{
	$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->join("products b", "a.productid = b.id")->field("b.id,a.id as hostid,a.uid")->where("a.orderid", $oid)->order("a.id", "desc")->select()->toArray();
	if ($type == "renew") {
		return false;
	} elseif ($type == "product") {
		$ordercount = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "o.uid=c.id")->join("invoices i", "i.id=o.invoiceid")->field("o.id")->where("i.status", "in", "Paid,Refunded")->where("o.create_time", "<", $create_time)->where("c.id", $uid)->count();
		if ($ordercount > 0) {
			foreach ($hosts as $key => $val) {
				if (configuration("affiliate_is_reorder") != 1) {
					return false;
					break;
				}
			}
		}
	} else {
		return false;
	}
	return true;
}

/**
 * @title 获取当前销售员的阶级统计(所有)
 * @description 接口说明:
 * @author 刘国栋
 */
function getLadder($uid, $uids)
{
	$user = \App\Support\ThinkDbBridge::name("clients")->alias("c")->field("cu.suffix")->join("currencies cu", "cu.id = c.currency")->where("c.id", $uid)->find();
	$buyers = is_array($uids) ? $uids : (($uids ?? '') === '' ? [] : explode(',', $uids));
	$paid = \Illuminate\Support\Facades\DB::table('invoices as i')->join('clients as c', 'i.uid', '=', 'c.id')
		->where('i.status', 'Paid')->where('i.paid_time', '>', strtotime(date('Y-m-01')))->whereIn('c.id', $buyers);
	// Native amounts have two decimal places, so aggregation preserves the former per-row BC Math totals.
	$amount = (clone $paid)->join('invoice_items as ii', 'ii.invoice_id', '=', 'i.id')
		->join('host as h', 'h.id', '=', 'ii.rel_id')->sum('ii.amount');
	// Currency existence applied only to the old refund invoice selection, not to its item total.
	$refunds = \Illuminate\Support\Facades\DB::table('accounts')->where('refund', '>', 0)
		->whereIn('invoice_id', (clone $paid)->join('currencies as cu', 'cu.id', '=', 'c.currency')->select('i.id'))
		->sum('amount_out');
	$sum = bcsub((string) $amount, (string) $refunds, 2);
	$sale_ladder = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", "<=", $sum)->order("turnover", DESC)->find();
	$sale_ladder1 = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", ">", $sum)->order("turnover", ASC)->find();
	if (empty($sale_ladder)) {
		$sale_ladder = ["id" => null, "turnover" => null, "bates" => null];
	}
	if (empty($sale_ladder1)) {
		$sale_ladder1 = ["id" => null, "turnover" => null, "bates" => null];
	}
	return ["total" => floatval($sum), "turnover" => $sale_ladder, "last" => $sale_ladder1, "suffix" => $user["suffix"]];
}

function getids($uid)
{
	$data = \App\Support\ThinkDbBridge::name("affiliates")->where("uid", $uid)->find();
	if (empty($data)) {
		return "";
	}
	$au = \App\Support\ThinkDbBridge::name("affiliates_user")->field("uid")->where("affid", $data["id"])->select()->toArray();
	$uids = "";
	foreach ($au as $key => $value) {
		if ($key == 0) {
			$uids .= $value["uid"];
		} else {
			$uids .= "," . $value["uid"];
		}
	}
	return $uids;
}

function getCommissioninvoice($oid, $type, $aff_type, $ladder, $bates)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->invoiceDetails(
		(int) $oid, is_array($type) ? $type : (string) $type, $aff_type, (array) $ladder, $bates
	);
}

function getProductCommissionInvoice($oid, $type, $uid, $create_time, $ladder, $invoiceid = 0)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->productCommission(
		(int) $invoiceid, (string) $type, (int) $uid, (int) $create_time, (array) $ladder, true
	);
}

function getCommissioninvoicebyhost($hosts, $aff_type, $ladder, $bates)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->itemDetail(
		(array) $hosts, $aff_type, (array) $ladder, $bates
	);
}

function dealCommissionaff($rows, $ladder, $uid)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->calculateRows(
		(array) $rows, (array) $ladder, (int) $uid
	);
}

function dealCommissionaffs($rows, $ladder, $id)
{
	return app(\App\Services\Logic\AffiliateCommissionCalculator::class)->calculateRows(
		(array) $rows, (array) $ladder, (int) $id, withItems: true
	);
}
