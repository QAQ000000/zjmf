<?php

namespace App\Services\Orders;

use App\Services\Cart\CheckoutCartInput;

final class AdminOrderCreation
{
	public function create(array $param, callable $mayAccessClientId, callable $log)
	{
		$uid = CheckoutCartInput::positiveInteger($param["uid"] ?? null);
		if (!$mayAccessClientId((int) $uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$user_info = db("clients")->where("id", $uid)->find();
		if (!$user_info) {
			return jsonrule(["status" => 400, "msg" => lang("用户不存在")]);
		}
		$payment = $param["payment"] ?? "";
		if (!in_array($payment, array_column(gateway_list(), "name"))) {
			return jsonrule(["status" => 400, "msg" => lang("支付方式无效")]);
		}
		if (!empty($param["promo_code"])) {
			$promo = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $param["promo_code"])->find();
			if (empty($promo)) {
				return jsonrule(["status" => 400, "msg" => lang("优惠码不存在")]);
			}
		}
		$status = $param["status"] ?? "";
		if (!in_array($status, array_keys(config("domainstatus")))) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态错误")]);
		}
		$reserveStock = in_array($status, ["Pending", "Active", "Suspended"], true);
		if (!is_array($param["ops"] ?? null) || empty($param["ops"][0])) {
			return jsonrule(["status" => 400, "msg" => lang("未选择产品")]);
		}
		$currencyInfo = AdminOrderBilling::currency($user_info);
		if (!$currencyInfo) {
			return jsonrule(["status" => 400, "msg" => "客户币种未配置"]);
		}
		$currency = $currencyInfo["id"];
		$total = 0;
		$promo_used = 0;
		$one_time = false;
		$line_pricing = new AdminOrderLinePricing();
		bcscale(2);
		$all_product_pay_type = [];
		$product_names = [];
		foreach ($param["ops"] as $k => $v) {
			if (!is_array($v)) {
				return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
			}
			$pid = filter_var($v["pid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			$billingcycle = AdminOrderBilling::normalizeCycle($v["billingcycle"] ?? null);
			if (!$pid || !$billingcycle) {
				return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
			}
			$qty = $line_pricing->quantity($v["qty"] ?? null);
			if ($qty === null) {
				return jsonrule(["status" => 400, "msg" => "产品数量必须为正整数"]);
			}
			$product = db("products")->where("id", $pid)->find();
			if (!$product) {
				return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
			}
			$product_names[$pid] = $product["name"];
			$pay_type = AdminOrderBilling::payType($product["pay_type"]);
			$timing = $pay_type ? AdminOrderBilling::cycleTiming($pay_type, $billingcycle) : null;
			$product_price_type = config("price_type", [])[$billingcycle] ?? [];
			$pricing = $billingcycle === "free" ? [] : (db("pricing")->where("type", "product")
				->where("relid", $pid)->where("currency", $currency)->find() ?? []);
			if (!$timing || !AdminOrderBilling::isCycleAvailable($pay_type, $pricing, $billingcycle)) {
				return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
			}
			if ($billingcycle === "ontrial") {
				$conditions = $pay_type["pay_ontrial_condition"] ?? [];
				if (!is_array($conditions)) {
					return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
				}
				if (!judgeOntrialNum($pid, $uid, $qty, true)) {
					return jsonrule(["status" => 400, "msg" => lang("CART_ONTRIAL_NUM", [$product["name"]])]);
				}
				$one_error = $conditions ? $this->checkProduct($conditions, $uid) : [];
				if ($one_error) {
					$product_error[] = "产品" . $product["name"] . ",试用需要" . implode(",", $one_error);
				}
			}
			if (!empty($product_error)) {
				continue;
			}
			if (!empty($product["retired"])) {
				$result["status"] = 400;
				$result["msg"] = "产品" . $product["name"] . "已下架";
				return jsonrule($result);
			}
			if ($reserveStock && !empty($product["stock_control"]) && $product["qty"] < $qty) {
				$result["status"] = 400;
				$result["msg"] = "产品" . $product["name"] . "库存不足";
				return jsonrule($result);
			}
			$customfields = $line_pricing->customFieldValues($v["customfield"] ?? [], $pid);
			if ($customfields === null) {
				return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
			}
			try {
				$selected = $line_pricing->selectedOptions($pid, $currencyInfo, $billingcycle, $product_price_type, $v["configoptions"] ?? []);
			} catch (\InvalidArgumentException $e) {
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			$nextduedate = time();
			$all_product_pay_type[] = $billingcycle;
			$os_input = is_array($v["os"] ?? null) ? $v["os"] : [];
			$product_item = [
				"uid" => $uid, "productid" => $pid, "regdate" => $nextduedate, "payment" => $payment,
				"billingcycle" => $billingcycle, "domainstatus" => $status, "create_time" => $nextduedate,
				"qty" => $qty, "auto_terminate_reason" => "", "invoices_items" => [],
				"product_config" => [], "customfields" => $customfields,
				"dcim_os" => array_key_first($os_input) ?? 0, "os" => reset($os_input) ?: "",
			];
			foreach ($selected as $option) {
				if (judgeOs($option["type"])) {
					$os = (new \app\common\logic\ConfigOptions())->getOs($option["id"], $option["child_id"]);
					$product_item["os"] = $os["os"] ?? "";
					$product_item["os_url"] = $os["os_url"] ?? "";
				}
				$product_item["product_config"][] = [
					"configid" => $option["id"], "optionid" => $option["child_id"], "qty" => $option["quantity"] ?? 0,
				];
			}
			if ($billingcycle === "free") {
				$product_item["firstpaymentamount"] = $product_item["amount"] = 0;
				$product_items[] = $product_item;
				continue;
			}

			$product_item["nextduedate"] = $product_item["nextinvoicedate"] = $nextduedate;
			$item_description = $product["name"];
			if ($billingcycle !== "onetime") {
				$next_time = getNextTime($billingcycle, $timing["number"], $nextduedate, $timing["unit"]);
				if (!is_int($next_time) || $next_time <= $nextduedate) {
					return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
				}
				$item_description .= " (" . date("Y-m-d H", $nextduedate) . " - " . date("Y-m-d H", $next_time) . ") ";
			}
			$item_desc = $item_desc_home = [$item_description];
			$catalog = $line_pricing->catalogPrices($product, $pricing, $product_price_type, $selected);
			$price_setup = $catalog["setup"];
			$price_cycle = $catalog["recurring"];
			$product_prices = $catalog["product"];
			$configoptions_base_sale = $catalog["options"];
			foreach ($selected as $option) {
				$name = $option["name"];
				if (strpos($name, "|") !== false) {
					$name = substr($name, strpos($name, "|"));
				}
				$childName = $option["child_name"];
				if ($option["quantity"] !== null) {
					$name .= ": " . $option["quantity"];
				} elseif (strpos($childName, "|") !== false) {
					$name .= ": " . substr($childName, strpos($childName, "|"));
				} else {
					$name .= $childName;
				}
				$name = str_replace("|", " ", $name);
				$item_desc[] = $name;
				if (empty($option["hidden"])) {
					$item_desc_home[] = $name;
				}
			}
			$product_total_price = bcadd($price_setup, $price_cycle);
			if ($product_total_price < 0) {
				$product_total_price = 0;
			}
			$initialOverride = $line_pricing->override($v["interior_price"] ?? null);
			$renewalOverride = $line_pricing->override($v["interior_price_renew"] ?? null);
			if ($price_setup > 0 && $initialOverride === null) {
				$product_item["invoices_items"][] = ["uid" => $uid, "type" => "setup", "description" => "初装费", "description2" => "初装费", "amount" => $price_setup, "due_time" => $nextduedate, "payment" => $payment];
			}
			$product_item["invoices_items"][] = ["uid" => $uid, "type" => "host", "description" => implode("\n", $item_desc), "description2" => implode("\n", $item_desc_home), "amount" => $initialOverride ?? $price_cycle, "due_time" => $nextduedate, "payment" => $payment];
			$flag = getSaleProductUser($pid, $uid);
			if ($flag && $initialOverride === null && $product_total_price > 0) {
				$sale = $line_pricing->applyClientDiscount($flag, $product_total_price, $product_prices, $configoptions_base_sale, getEdition());
				$product_prices = $sale["product"];
				$configoptions_base_sale = $sale["options"];
				$product_item["invoices_items"][] = ["uid" => $uid, "type" => "discount", "description" => "客戶折扣", "description2" => "客戶折扣", "amount" => "-" . $sale["discount"], "due_time" => $nextduedate, "payment" => $payment];
				$product_item["flag"] = 1;
				$product_item["flag_cycle"] = $billingcycle;
				$product_total_price_sale = $sale["total"];
				$product_total_price_sale_setupfee = $sale["setup"];
				$product_total_price_sale_price = $sale["recurring"];
				$total = $total + $product_total_price_sale * $qty;
			} else {
				$product_total_price = $initialOverride ?? $product_total_price;
				$product_item["flag"] = 0;
				$product_item["flag_cycle"] = $billingcycle;
				$product_total_price_sale = $product_total_price;
				$product_total_price_sale_setupfee = $price_setup;
				$product_total_price_sale_price = $price_cycle;
				$total = bcadd($total, $product_total_price * $qty);
			}
			$discount_pricing = 0;
			$product_item["promoid"] = 0;
			if (!empty($promo) && $product_total_price_sale > 0 && $initialOverride === null && !$one_time) {
				$promotion = $line_pricing->promotionDiscount($promo, $product_total_price_sale, $product_total_price_sale_setupfee, $product_prices, $configoptions_base_sale);
				$discount_pricing = $promotion["amount"];
				if ($discount_pricing > 0) {
					$one_time = $promo["one_time"] == 1;
					$uses = $one_time ? 1 : $qty;
					$promo_used += $uses;
					$total = bcsub($total, bcmul($discount_pricing, $uses, 2), 2);
					$description = promoCodeDesc($promo);
					$promo_item = ["uid" => $uid, "type" => "promo", "description" => $description, "description2" => $description, "amount" => "-" . $discount_pricing, "due_time" => $nextduedate, "payment" => $payment];
					if ($one_time) {
						$promo_item["one_time"] = 1;
						$product_item["one_time_promo_remainder"] = [
							"promoid" => 0,
							"firstpaymentamount" => $product_total_price_sale,
							"amount" => $renewalOverride ?? max(0, $product_total_price_sale_price),
						];
					}
					if ($promotion["recurring"] > 0 && $promo["recurring"] > 0) {
						$product_total_price_sale_price = $line_pricing->applyRecurringDiscount($product_total_price_sale_price, $promotion["recurring"]);
					}
					$product_item["invoices_items"][] = $promo_item;
					$product_item["promoid"] = $promo["id"];
				}
			}
			$product_item["firstpaymentamount"] = $initialOverride ?? max(0, bcsub($product_total_price_sale, $discount_pricing, 2));
			$product_item["amount"] = $renewalOverride ?? max(0, $product_total_price_sale_price);
			$product_items[] = $product_item;
		}
		if (!empty($product_error)) {
			$result["status"] = 400;
			$result["msg"] = implode("\n", $product_error);
			return jsonrule($result);
		}
		$total = $total > 0 ? $total : 0;
		$subtotal = $total;
		$order_data = ["uid" => $uid, "ordernum" => cmf_get_order_sn(), "status" => $status, "create_time" => time(), "update_time" => 0, "amount" => $total, "payment" => $payment];
		if ($promo_used > 0) {
			$order_data["promo_code"] = $promo["code"];
			$order_data["promo_type"] = $promo["type"];
			$order_data["promo_value"] = $promo["value"];
		}
		$payTypes = array_unique($all_product_pay_type);
		$invoiceOption = $param["admingenerateinvoice"] ?? 0;
		$generateInvoice = $invoiceOption && (count($payTypes) != 1 || !in_array("free", $payTypes));
		$invoiceCredit = $generateInvoice
			? (empty($param["use_credit"]) ? 0 : min($subtotal, max(0, $user_info["credit"])))
			: null;
		$promotion = $promo_used > 0 ? ["id" => (int) $promo["id"], "uses" => $promo_used] : null;
		try {
			$created = (new AdminOrderWriter())->persist(
				$order_data, $product_items, $reserveStock, $invoiceOption == 1, $invoiceCredit, $promotion,
				fn (int $orderId) => $log($uid, $orderId),
			);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}

		return $this->finishCreatedOrder($created, $product_items, $product_names, $subtotal);
	}

	private function finishCreatedOrder(array $created, array $product_items, array $product_names, int|float|string $subtotal)
	{
		$result = ["data" => ["orderid" => $created["order_id"]], "status" => 200, "msg" => lang("创建订单成功")];
		$hosts = $created["hosts"];
		$create_after_order = $created["create_after_order"];
		$create_after_pay = $created["create_after_payment"];
		$invoiceid = $created["invoice_id"];
		$total = $created["total_due"];
		$curl_multi_data = [];
		if ($subtotal != 0) {
			foreach ($hosts as $h) {
				if ($h["billingcycle"] != "free") {
					$arr_admin = ["relid" => $h["hid"], "name" => "【管理员】新订单通知", "type" => "invoice", "sync" => true, "admin" => true, "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin];
					$arr_client = ["relid" => $h["hid"], "name" => "新订单通知", "type" => "invoice", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_client];
				}
			}
			$templates = array_column((array) config("message_template_type"), "id", "name");
			$template = $templates["new_order_notice"] ?? null;
			if ($template) {
				foreach ($product_items as $v) {
					if ($v["billingcycle"] === "free") {
						continue;
					}
					try {
						$client = check_type_is_use($template, $v["uid"], new \app\common\logic\Sms());
						if ($client) {
							$params = [
								"product_name" => $product_names[$v["productid"]],
								"product_binlly_cycle" => config("billing_cycle", [])[$v["billingcycle"]] ?? $v["billingcycle"],
								"product_price" => $v["amount"],
								"order_create_time" => date("Y-m-d H:i:s", $v["create_time"]),
							];
							$arr = ["name" => $template, "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $v["uid"], "delay_time" => 0, "is_market" => false];
							$curl_multi_data[] = ["url" => "async_sms", "data" => $arr];
						}
					} catch (\Throwable $error) {
						report($error);
					}
				}
			}
		}
		foreach ($create_after_order as $v) {
			$host_arr = ["hid" => $v, "is_admin" => true];
			$curl_multi_data[count($curl_multi_data)] = ["url" => "async_create", "data" => $host_arr];
		}
		if ($total == 0) {
			if (!empty($invoiceid)) {
				$invoice_logic = new \app\common\logic\Invoices();
				$invoice_logic->is_admin = true;
				try {
					$invoice_logic->processPaidInvoice($invoiceid);
				} catch (\Throwable $error) {
					report($error);
				}
			} else {
				foreach ($create_after_pay as $hh) {
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async_create", "data" => ["hid" => $hh]];
				}
			}
			$result["status"] = 200;
			$result["msg"] = lang("BUY_SUCCESS");
		} else {
			$result["status"] = 200;
			$result["data"]["invoiceid"] = $invoiceid;
		}
		try {
			asyncCurlMulti($curl_multi_data);
		} catch (\Throwable $error) {
			report($error);
		}
		return jsonrule($result);
	}

	public function checkProduct($payontrial_condition, $uid)
	{
		$one_error = [];
		$user_info = \App\Support\ThinkDbBridge::name("clients")->field("email,phonenumber,wechat_id")->where("id", $uid)->find();
		foreach ($payontrial_condition as $vv) {
			if ($vv == "realname" && !checkCertify($uid)) {
				$one_error[] = "实名认证";
			}
			if ($vv == "email" && empty($user_info["email"])) {
				$one_error[] = "邮箱验证";
			}
			if ($vv == "phone" && empty($user_info["phonenumber"])) {
				$one_error[] = "手机验证";
			}
			if ($vv == "wechat" && empty($user_info["wechat_id"])) {
				$one_error[] = "微信验证";
			}
		}
		return $one_error;
	}
}
