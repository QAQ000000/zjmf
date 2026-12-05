<?php

function crossProductUpgrade($hostid, $new_productid)
{
	$pid = \App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->value("productid");
	if ($pid == $new_productid) {
		return [];
	}
	$new_config = \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("o_sub")->field("o.hidden,o.option_name,o.qty_minimum,o.qty_maximum,o_sub.option_name as option_name_sub,o_sub.qty_minimum as qty_minimum_sub,o_sub.qty_maximum as qty_maximum_sub,o_sub.id,o_sub.config_id,o.option_type,o.is_discount,o.option_name,o.is_rebate")->leftJoin("product_config_options o", "o_sub.config_id=o.id")->leftJoin("product_config_links links", "o.gid=links.gid")->where("links.pid", $new_productid)->order("o_sub.sort_order ASC")->order("o_sub.id ASC")->select()->toArray();
	$old_config = \App\Support\ThinkDbBridge::name("host_config_options")->alias("h")->field("o.option_name,o.qty_minimum,o.qty_maximum,o_sub.option_name as option_name_sub,o_sub.qty_minimum as qty_minimum_sub,o_sub.qty_maximum as qty_maximum_sub,h.qty,o.option_type")->leftJoin("product_config_options o", "o.id=h.configid")->leftJoin("product_config_options_sub o_sub", "o_sub.id=h.optionid")->where("h.relid", $hostid)->select()->toArray();
	$old_con = [];
	$qty = [];
	foreach ($old_config as $v) {
		$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
		$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
		$old_con[$config] = $option;
		$qty[$config] = $v["qty"];
	}
	$host_configoptions = [];
	$config_id = [];
	foreach ($new_config as $v) {
		$host = [];
		$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
		$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
		if (($old_con[$config] ?? null) === $option) {
			$host["id"] = $v["config_id"];
			$host["cid"] = $v["config_id"];
			$host["hidden"] = $v["hidden"];
			$host["sub_id"] = $v["id"];
			$host["option_name_sub"] = $v["option_name_sub"];
			$host["option_type"] = $v["option_type"];
			$host["is_discount"] = $v["is_discount"];
			$host["option_name"] = $v["option_name"];
			$host["is_rebate"] = $v["is_rebate"];
			$host["qty_minimum"] = $qty[$config];
			$config_id[] = $v["config_id"];
		} else {
			if (!in_array($v["config_id"], $config_id)) {
				$host["id"] = $v["config_id"];
				$host["cid"] = $v["config_id"];
				$host["hidden"] = $v["hidden"];
				$host["sub_id"] = $v["id"];
				$host["option_name_sub"] = $v["option_name_sub"];
				$host["option_type"] = $v["option_type"];
				$host["is_discount"] = $v["is_discount"];
				$host["option_name"] = $v["option_name"];
				$host["is_rebate"] = $v["is_rebate"];
				$host["qty_minimum"] = 0;
				$config_id[] = $v["config_id"];
			}
		}
		if (count($host) > 0) {
			$host_configoptions[$v["config_id"]] = $host;
		}
	}
	return $host_configoptions;
}

function getSurplus($id)
{
	$tmp = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->where("a.rel_id", $id)->where("b.status", "Paid")->where("a.type", "combine")->find();
	if (!empty($tmp)) {
		return number_format(0, 2);
	}
	$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("a.id,b.username,a.create_time,a.due_time,a.paid_time,a.total,a.subtotal,a.status,a.credit,a.payment,a.last_capture_attempt")->leftJoin("clients b ", "a.uid = b.id")->where("a.id", $id)->where("a.delete_time", 0)->find();
	$paids = \App\Support\ThinkDbBridge::name("accounts")->field("amount_in,fees,amount_out")->where("invoice_id", $id)->where("delete_time", 0)->select()->toArray();
	$amount_in = $fees = $amount_out = $credit_total = 0;
	foreach ($paids as $paid) {
		$amount_out += $paid["amount_out"];
		$amount_in += $paid["amount_in"];
		$fees += $paid["fees"];
	}
	$total = $invoices["total"];
	$surplus = bcadd(bcsub($total, $amount_in, 2), $amount_out, 2);
	return $surplus;
}

function getSaleProductUser($pid, $uid)
{
	$tmp = \App\Support\ThinkDbBridge::name("user_product_bates")->alias("a")->field("a.type,a.bates")->leftJoin("user_products b", "a.products = b.gid")->leftJoin("clients c", "a.user = c.groupid")->where("c.id", $uid)->where("b.pid", $pid)->find();
	return $tmp ?: false;
}

function getDiscount($hostid, $amount, $type = 1)
{
	$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,uid,productid,flag")->where("id", $hostid)->find();
	$uid = $host_data["uid"];
	$pid = $host_data["productid"];
	if ($type == 3) {
		if ($host_data["flag"] == 0) {
			$flag = getsaleproductuser($pid, $uid);
			if ($flag) {
				if ($flag["type"] == 1) {
					$v["saleproducts"] = bcmul($amount, 1 - $flag["bates"] / 100);
					$v["amount"] = round(bcsub($amount, bcmul($amount, 1 - $flag["bates"] / 100)), 2);
				} elseif ($flag["type"] == 2) {
					$v["saleproducts"] = $flag["bates"];
					$v["amount"] = round(bcsub($amount, $flag["bates"]), 2) > 0 ? round(bcsub($amount, $flag["bates"]), 2) : 0;
				} else {
					$v["saleproducts"] = $flag["bates"];
					$v["amount"] = round(bcsub($amount, $flag["bates"]), 2) > 0 ? round(bcsub($amount, $flag["bates"]), 2) : 0;
				}
			}
		}
	} else {
		$flag = getsaleproductuser($pid, $uid);
		if ($flag) {
			if ($flag["type"] == 1) {
				$bates = 1 - $flag["bates"] / 100;
				if ($type == 1) {
					$v["saleproducts"] = sprintf("%.2f", bcsub($amount / (1 - $bates), $amount));
					$v["amount"] = $amount;
				} else {
					$v["amount"] = $amount;
					$v["saleproducts"] = sprintf("%.2f", bcsub($amount / (1 - $bates), $amount));
				}
			} elseif ($flag["type"] == 2) {
				$bates = $flag["bates"];
				if ($type == 1) {
					$v["saleproducts"] = $bates;
					$v["amount"] = $amount;
				} else {
					$v["saleproducts"] = $bates;
					$v["amount"] = $amount;
				}
			} else {
				$bates = $flag["bates"];
				if ($type == 1) {
					$v["saleproducts"] = $bates;
					$v["amount"] = $amount;
				} else {
					$v["saleproducts"] = $bates;
					$v["amount"] = $amount;
				}
			}
		}
	}
	return $v;
}

function getDiscounts($pid, $uid, $amount)
{
	$flag = getsaleproductuser($pid, $uid);
	if ($flag) {
		if ($flag["type"] == 1) {
			$bates = 1 - $flag["bates"] / 100;
			$v["saleproducts"] = sprintf("%.2f", bcmul($bates, $amount));
			$v["amount"] = bcsub($amount, $v["saleproducts"], 4) > 0 ? sprintf("%.2f", bcsub($amount, $v["saleproducts"], 4)) : 0.0;
		} elseif ($flag["type"] == 2) {
			$bates = $flag["bates"];
			$v["saleproducts"] = $bates;
			$v["amount"] = bcsub($amount, $bates, 4) > 0 ? sprintf("%.2f", bcsub($amount, $bates, 4)) : 0.0;
		} else {
			$bates = $flag["bates"];
			$v["saleproducts"] = $bates;
			$v["amount"] = bcsub($amount, $bates, 4) > 0 ? sprintf("%.2f", bcsub($amount, $bates, 4)) : 0.0;
		}
	}
	return $v;
}

function judgeOntrialNum($pid, $uid, $qty, $admin = false, $cart = false, $edit = -1, $includeCart = true)
{
	if (!$pid) {
		return false;
	}
	$pro = \App\Support\ThinkDbBridge::name("products")->field("pay_type,api_type,upstream_pid,zjmf_api_id")->where("id", $pid)->find();
	if (!$pro) {
		return false;
	}
	$pay_type = $pro["pay_type"];
	$pay_type = json_decode($pay_type, true);
	$pay_ontrial_num = $pay_type["pay_ontrial_num"] ?? 1;
	$pay_ontrial_num_rule = !getEdition() ? 0 : $pay_type["pay_ontrial_num_rule"] ?? 0;
	$whereMap = [];
	if ($pay_ontrial_num_rule) {
		$whereMap["a.domainstatus"] = "Active";
	}
	$host_ontrial_count = \App\Support\ThinkDbBridge::name("host")->alias("a")->where("a.uid", $uid)->where("a.productid", $pid)->where("a.billingcycle", "ontrial")->where($whereMap)->count();
	$host_ontrial_count = $host_ontrial_count ?? 0;
	if (!$admin && $includeCart) {
		$cart_data = \App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->value("cart_data");
		$cart_data = json_decode($cart_data ?? "", true);
		$products = $cart_data["products"] ?? [];
		if (!is_array($products)) {
			return false;
		}
		foreach ($products as $position => $product) {
			if ($edit >= 0 && (string) $position === (string) intval($edit)) {
				continue;
			}
			if (!is_array($product) || !isset($product["pid"], $product["billingcycle"])) {
				return false;
			}
			$quantity = \App\Services\Cart\CheckoutCartInput::positiveInteger($product["qty"] ?? 1);
			if (!$quantity) {
				return false;
			}
			if ($product["pid"] == $pid && $product["billingcycle"] == "ontrial") {
				$host_ontrial_count += $quantity;
			}
		}
	}
	if (!$cart) {
		$host_ontrial_count += intval($qty);
	}
	$api = \App\Support\ThinkDbBridge::name("api_user_product")->field("ontrial,qty")->where("uid", $uid)->where("pid", $pid)->find();
	if (!empty($api)) {
		$pay_ontrial_num = intval($api["ontrial"]);
	}
	if ($pro["api_type"] == "zjmf_api") {
		$res = zjmfCurl($pro["zjmf_api_id"], "cart/ontrialmax", ["pid" => $pro["upstream_pid"]], 5, "GET");
		try {
			$upstreamLimit = \App\Services\Cart\UpstreamPurchaseConstraints::quota($res, "ontrial");
		} catch (\UnexpectedValueException) {
			return false;
		}
		if ($upstreamLimit !== null) {
			$pay_ontrial_num = $upstreamLimit;
		}
	}
	if ($host_ontrial_count <= $pay_ontrial_num) {
		return true;
	} else {
		return false;
	}
}

function quantityStagePrice($cid, $currency, $quantity, $billingcycle, $last_price = 0, $last_setup = 0, ?array $preloaded = null)
{
	if ($quantity == 0 || $billingcycle === "free") {
		return [0, 0];
	}
	if (is_array($currency)) {
		$currency = $currency["id"] ?? null;
	}
	$price_type = is_string($billingcycle) ? (config("price_type")[$billingcycle] ?? []) : [];
	if (!$currency || !isset($price_type[0], $price_type[1])) {
		return [$last_price * $quantity, (float) $last_setup];
	}
	$subs = $preloaded === null
		? \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("a")->field("a.qty_minimum,a.qty_maximum")->leftJoin("pricing b", "a.id = b.relid")->where("b.type", "configoptions")->where("b.currency", $currency)->where("a.config_id", $cid)->select()->toArray()
		: array_map(static fn (array $row): array => ["qty_minimum" => $row["qty_minimum"], "qty_maximum" => $row["qty_maximum"]], $preloaded);
	array_multisort($subs, array_column($subs, "qty_maximum"));
	foreach ($subs as $k => $v) {
		if ($quantity <= $v["qty_maximum"] && $v["qty_minimum"] <= $quantity) {
			$min = $k;
			break;
		}
	}
	if ($preloaded === null) {
		$pricing = \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("a")->leftJoin("pricing b", "a.id = b.relid")->where("b.type", "configoptions")->where("b.currency", $currency)->where("a.config_id", $cid)->where("a.qty_minimum", "<=", $quantity)->where("a.qty_maximum", ">=", $quantity)->find();
	} else {
		$pricing = null;
		foreach ($preloaded as $row) {
			if ($row["qty_minimum"] <= $quantity && $row["qty_maximum"] >= $quantity) {
				$pricing = $row;
				break;
			}
		}
	}
	$unitPrice = $pricing[$price_type[0]] ?? $last_price;
	$setup = $pricing[$price_type[1]] ?? $last_setup;
	if (($pricing["qty_minimum"] ?? 0) != 0) {
		$quantity = $quantity - $pricing["qty_minimum"] + 1;
	}
	$price = $unitPrice * $quantity;
	if ($quantity > 0 && ($min ?? 0) > 0) {
		if (($pricing["qty_minimum"] ?? 0) > 1) {
			$sum = quantityStagePrice($cid, $currency, intval($subs[$min - 1]["qty_maximum"]), $billingcycle, (float) $unitPrice, (float) $setup, $preloaded);
		} else {
			$sum = quantityStagePrice($cid, $currency, intval($subs[$min - 1]["qty_maximum"]), $billingcycle, 0, 0, $preloaded);
		}
		$price = $sum[0] + $price;
	}
	return [$price, floatval($setup)];
}
