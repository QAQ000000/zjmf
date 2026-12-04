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
	foreach ($total as $k => $value) {
		if ($affiliate_enabled == 1) {
			if ($value["type"] == "renew") {
				unset($total[$k]);
				continue;
			} elseif ($value["type"] == "product") {
				if (!isAffInvoiceProduct($value["invoiceid"])) {
					unset($total[$k]);
					continue;
				}
				$ordercount = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "o.uid=c.id")->join("invoices i", "i.id=o.invoiceid")->field("o.id")->where("i.status", "in", "Paid,Refunded")->where("o.create_time", "<", $value["create_time"])->where("c.id", $value["uid"])->count();
				if ($ordercount > 0) {
					if ($affiliates["affiliate_is_reorder"] != 1) {
						$commission = getCountByaff($value["id"], $value["type"], $value["uid"], $value["create_time"]);
						if ($commission === false) {
							unset($total[$k]);
							continue;
						}
					}
				}
			} else {
				unset($total[$k]);
				continue;
			}
		} else {
			unset($total[$k]);
			continue;
		}
	}
	return count($total);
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
	$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->join("currencies cu", "cu.id = c.currency")->field("i.id as invoiceid")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.id", "in", $uids)->select()->toArray();
	$rows1 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("invoice_items ii", "ii.invoice_id=i.id")->join("host h", "h.id=ii.rel_id")->join("clients c", "i.uid=c.id")->field("i.id,ii.amount")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.id", "in", $uids)->select()->toArray();
	$sum = 0;
	foreach ($rows1 as $key => $val) {
		$sum = bcadd($sum, $val["amount"], 2);
	}
	foreach ($rows as $key => $val) {
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_in,amount_out,refund")->where("invoice_id", $val["invoiceid"])->where("refund", ">", 0)->select()->toArray();
		foreach ($accounts as $key1 => $val1) {
			$sum = bcsub($sum, $val1["amount_out"], 2);
		}
	}
	$sale_ladder = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", "<=", $sum)->order("turnover", DESC)->find();
	$sale_ladder1 = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", ">", $sum)->order("turnover", ASC)->find();
	if (empty($sale_ladder)) {
		$sale_ladder = ["id" => null, "turnover" => null, "bates" => null];
	}
	if (empty($sale_ladder1)) {
		$sale_ladder1 = ["id" => null, "turnover" => null, "bates" => null];
	}
	$data = ["total" => floatval($sum), "turnover" => $sale_ladder, "last" => $sale_ladder1, "suffix" => $user["suffix"]];
	return $data;
}

function getids($uid)
{
	$data = \App\Support\ThinkDbBridge::name("affiliates")->where("uid", $uid)->find();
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
