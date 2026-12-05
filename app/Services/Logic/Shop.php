<?php

namespace App\Services\Logic;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\CartQuoteInput;
use App\Models\Product;
use App\Services\Cart\CheckoutLinePricing;
use App\Services\Cart\CheckoutPricingCalculator;
use App\Support\ThinkDbBridge;

class Shop
{
	const MAX_LEN = 20;
	const MIN_LEN = 6;
	public $uid;
	private $cart_data;
	public function __construct($uid, bool $persist = true)
	{
		$this->uid = intval($uid);
		$this->_init($persist);
	}
	private function _init(bool $persist)
	{
		$uid = $this->uid;
		$shop_cookie = think_cookie("shop_cookie");
		$shop_cookie_array = [];
		if (!empty($shop_cookie)) {
			$shop_cookie_array = json_decode($shop_cookie, true);
		}
		if (!empty($uid)) {
			$data = \App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->find();
			if (!empty($data)) {
				$cart_data = json_decode($data["cart_data"] ?? "", true) ?? [];
				if (!empty($shop_cookie_array)) {
					if (!empty($shop_cookie_array["promo"])) {
						$cart_data["promo"] = $shop_cookie_array["promo"];
					}
					if (!empty($shop_cookie_array["products"])) {
						if (!empty($cart_data["products"])) {
							$have_ids_arr = array_unique(array_column($cart_data["products"], "pid"));
							foreach ($shop_cookie_array["products"] as $key => $value) {
								array_push($cart_data["products"], $value);
							}
						} else {
							$cart_data["products"] = $shop_cookie_array["products"];
						}
					}
				}
			} else {
				$idata = [];
				$idata["uid"] = $uid;
				$cart_data = ["uid" => $uid, "products" => [], "promo" => ""];
				$idata["status"] = 1;
				$idata["create_time"] = time();
				$idata["expire_time"] = strtotime("next year");
				if (!empty($shop_cookie_array)) {
					$cart_data["products"] = $shop_cookie_array["products"];
					$cart_data["promo"] = $shop_cookie_array["promo"] ?? "";
				}
				$idata["cart_data"] = json_encode($cart_data);
				if ($persist) {
					\App\Support\ThinkDbBridge::name("cart_session")->insert($idata);
				}
			}
			$this->cart_data = $cart_data;
			if ($persist) {
				think_cookie("shop_cookie", null);
				$this->save();
			}
		} else {
			if (!empty($shop_cookie_array)) {
				$this->cart_data = $shop_cookie_array;
			} else {
				$this->cart_data = [];
			}
		}
	}
	private function save($status = 1)
	{
		$cart_data = $this->cart_data;
		$cart_data_json = json_encode($cart_data);
		$uid = $this->uid;
		if (!empty($uid)) {
			$udata = ["cart_data" => $cart_data_json, "status" => $status, "expire_time" => strtotime("next year"), "update_time" => time()];
			\App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->update($udata);
		} else {
			think_cookie("shop_cookie", $cart_data_json, 2592000);
		}
	}
	private function checkProductToArr($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $productqty, $os, $host, $password, $hostid, ?CartQuoteInput $input = null)
	{
		$addCartArr = ["configoptions" => [], "customfield" => []];
		if (empty($pid)) {
			return ["status" => "error", "msg" => "产品ID不存在"];
		}
		// Forms omit optional configuration maps when there are no submitted controls.
		$configoption = $configoption ?? [];
		$customfield = $customfield ?? [];
		foreach (["CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY" => $configoption, "CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY" => $customfield] as $message => $values) {
			if (!is_array($values)) {
				return ["status" => "error", "msg" => lang($message)];
			}
			foreach ($values as $value) {
				if ($value !== null && !is_scalar($value)) {
					return ["status" => "error", "msg" => lang($message)];
				}
			}
		}
		$product_data = $input === null ? \App\Support\ThinkDbBridge::name("products")->field("p.*")->alias("p")->leftJoin("product_groups g", "p.gid=g.id")->where("p.id", $pid)->find() : $input->product($pid);
		if (empty($product_data)) {
			return ["status" => "error", "msg" => "该产品不存在"];
		}
		$productqty = CheckoutCartInput::quantity($productqty);
		if (!$productqty) {
			return ["status" => "error", "msg" => "商品数量必须是1至" . CheckoutCartInput::MAX_QUANTITY . "的整数"];
		}
		if (isset($product_data["allow_qty"]) && (int) $product_data["allow_qty"] === 0 && $productqty !== 1) {
			return ["status" => "error", "msg" => "该产品购买数量只能为1"];
		}
		$payType = json_decode($product_data["pay_type"], true);
		$available = $input === null ? (new Product())->checkProductPrice($pid, $billingcycle, $currencyid)
			: (is_string($billingcycle) && is_array($payType) && Product::isPurchaseCycleAvailable($payType, $input->prices[(int) $pid] ?? [], $billingcycle));
		if (!$available) {
			return ["status" => "error", "msg" => lang("此周期未配置价格或价格错误，请重新选择周期")];
		}
		if (!empty($serverid) && !empty($product_data["server_group"])) {
			$server_group = $product_data["server_group"];
			$server_data = $input === null ? \App\Support\ThinkDbBridge::name("servers")->where("gid", $server_group)->where("id", $serverid)->find() : $input->server($serverid);
			if (!empty($server_data) && $server_data["gid"] == $server_group) {
				$addCartArr["serverid"] = $serverid;
			} else {
				return ["status" => "error", "msg" => "该服务器不存在"];
			}
		}
		$addCartArr["pid"] = $pid;
		$addCartArr["billingcycle"] = $billingcycle;
		$addCartArr["configoptions"] = self::filterConfiguration($pid, $configoption, $input);
		$all_customfield_arr = $input === null ? \App\Support\ThinkDbBridge::name("customfields")->where("relid", $pid)->where("type", "product")->select()->toArray() : ($input->fields[(int) $pid] ?? []);
		$error = self::customFieldError($all_customfield_arr, $customfield);
		if ($error !== null) {
			return ["status" => "error", "msg" => $error];
		}
		try {
			$hostid = CheckoutCartInput::developerHost($this->uid, $hostid, !empty($product_data["p_uid"]) && empty($product_data["hidden"]), $input === null ? null : array_keys($input->hosts));
		} catch (\InvalidArgumentException $error) {
			return ["status" => "error", "msg" => $error->getMessage()];
		}
		$addCartArr["customfield"] = $customfield;
		$addCartArr["qty"] = $productqty;
		$addCartArr["allow_qty"] = $product_data["allow_qty"] ?? 0;
		$addCartArr["pay_type"] = $product_data["pay_type"];
		if ($input === null ? cartCheckOs($pid, $os) : (!empty($os) && $input->validOs((int) $pid, $os))) {
			$addCartArr["os"] = $os;
		}
		$addCartArr["host"] = $host ?? "";
		$addCartArr["password"] = $password ?? "";
		$addCartArr["hostid"] = $hostid;
		return ["status" => "success", "data" => $addCartArr];
	}

	public static function customFieldError(array $fields, array $values): ?string
	{
		$fields = array_column($fields, null, "id");
		foreach ($fields as $id => $field) {
			if (!empty($field["required"]) && empty($values[$id])) {
				return $field["fieldname"] . "不能为空";
			}
		}
		foreach ($values as $id => $value) {
			if (!isset($fields[$id])) {
				return "自定义字段项不存在";
			}
			$field = $fields[$id];
			$value = htmlspecialchars_decode((string) $value, ENT_QUOTES);
			if (!empty($field["required"]) && empty($value)) {
				return $field["fieldname"] . "不能为空";
			}
			if (!$value) {
				continue;
			}
			$type = $field["fieldtype"] ?? "";
			if ($type === "dropdown") {
				$options = [...explode(",", $field["fieldoptions"]), "无", "Null"];
				if (!in_array($value, $options)) {
					return $field["fieldname"] . "自定义字段不符合规则";
				}
			}
			if (!empty($field["regexpr"]) && array_key_exists($type, config("customfields", []))
				&& !preg_match("/" . str_replace("/", "\\/", $field["regexpr"]) . "/", $value)) {
				return $field["fieldname"] . "自定义字段不符合规则";
			}
		}

		return null;
	}
	public function addProduct($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid, $checkuot = 0)
	{
		$res = $this->checkProductToArr($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
		if ($res["status"] == "error") {
			return $res;
		}
		$addCartArr = $res["data"];
		$cart_data = $this->cart_data;
		$cart_data["products"][] = $addCartArr;
		$this->cart_data = $cart_data;
		$this->save();
		if ($checkuot == 1) {
			$i = count($this->cart_data["products"]) - 1;
		} else {
			$i = 0;
		}
		return ["status" => "success", "i" => $i];
	}
	public function removeProduct($i)
	{
		$cart_data = $this->cart_data ?? [];
		$products_arr = $cart_data["products"] ?? [];
		$new_products_arr = $products_arr;
		if (is_array($i)) {
			foreach ($i as $i_v) {
				if (array_key_exists($i_v, $products_arr)) {
					$remove_data[] = $products_arr[$i_v];
					unset($products_arr[$i_v]);
					$new_products_arr = array_values($products_arr);
				} else {
					$new_products_arr = $products_arr;
				}
			}
		} else {
			if (array_key_exists($i, $products_arr)) {
				$remove_data[] = $products_arr[$i];
				unset($products_arr[$i]);
				$new_products_arr = array_values($products_arr);
			} else {
				$new_products_arr = $products_arr;
			}
		}
		$cart_data["products"] = $new_products_arr;
		if (empty($new_products_arr[0])) {
			$this->cart_data = null;
		} else {
			$this->cart_data = $cart_data;
		}
		$this->save();
		return ["status" => "success"];
	}
	public function getProductSession($i)
	{
		$i = intval($i);
		$cart_data = $this->cart_data;
		return $cart_data["products"][$i] ?? [];
	}
	public function editProduct($i, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid)
	{
		$i = intval($i);
		$cart_data = $this->cart_data;
		$pid = $cart_data["products"][$i]["pid"] ?? 0;
		if (empty($pid)) {
			return ["status" => "error", "msg" => "产品不存在"];
		}
		$res = $this->checkProductToArr($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
		if ($res["status"] == "error") {
			return $res;
		}
		$editCartArr = $res["data"];
		$cart_data["products"][$i] = $editCartArr;
		$this->cart_data = $cart_data;
		$this->save();
		return ["status" => "success"];
	}
	public function getShoppingCart()
	{
		return $this->cart_data;
	}
	public function checkPromoCode($promotioncode)
	{
		$uid = $this->uid;
		$data = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $promotioncode)->find();
		if (!$data) {
			return "您输入的优惠码不存在";
		}
		$id = $data["id"];
		$maxuses = $data["max_times"];
		$uses = $data["used"];
		$startdate = $data["start_time"];
		$expiredate = $data["expiration_time"];
		$newsignups = $data["only_new_client"];
		$existingclient = $data["only_old_client"];
		$onceperclient = $data["once_per_client"];
		$one_time = $data["one_time"];
		$used = $data["used"];
		if (!$id) {
			$promoerrormessage = "您输入的优惠码不存在";
			return $promoerrormessage;
		}
		if ($startdate != "0") {
			if (time() < $startdate) {
				$promoerrormessage = "这个优惠还未开始，请重新尝试。";
				return $promoerrormessage;
			}
		}
		if ($expiredate != "0") {
			if ($expiredate < time()) {
				$promoerrormessage = "优惠码已过期";
				return $promoerrormessage;
			}
		}
		if ($maxuses > 0 && $maxuses <= $uses) {
			$promoerrormessage = "您输入的优惠码已被使用";
			return $promoerrormessage;
		}
		if ($newsignups && !empty($uid)) {
			$previousorders = \App\Support\ThinkDbBridge::name("orders")->where("uid", $uid)->count();
			if ($previousorders > 0) {
				$promoerrormessage = "此优惠码仅适用于新用户";
				return $promoerrormessage;
			}
		}
		if ($existingclient) {
			if ($uid) {
				$orderCount = \App\Support\ThinkDbBridge::name("orders")->where("uid", $uid)->where("status", "Active")->count();
				if ($orderCount == 0) {
					$promoerrormessage = "您必须至少有一个已核验通过的订单才能使用此优惠码";
					return $promoerrormessage;
				}
			} else {
				$promoerrormessage = "您必须至少有一个已核验通过的订单才能使用此优惠码";
				return $promoerrormessage;
			}
		}
		if ($onceperclient && $uid) {
			$orderCount = \App\Support\ThinkDbBridge::name("orders")->where("promo_code", $promotioncode)->where("uid", $uid)->whereIn("status", "Pending,Active")->count();
			if ($orderCount > 0) {
				$promoerrormessage = "此优惠码每位用户只能使用一次";
				return $promoerrormessage;
			}
		}
		return 1;
	}
	public function modifyQty($i, $qty)
	{
		if (!is_numeric($i)) {
			return ["status" => "error", "msg" => "未传入产品所在购物车位置编号或传入参数有误"];
		}
		$qty = CheckoutCartInput::quantity($qty);
		if (!$qty) {
			return ["status" => "error", "msg" => "未传入数量或传入数量有误"];
		}
		$i = intval($i);
		$cart_data = $this->cart_data;
		$pid = $cart_data["products"][$i]["pid"] ?? 0;
		if (empty($pid)) {
			return ["status" => "error", "msg" => "产品不存在"];
		}
		$product = \App\Support\ThinkDbBridge::name("products")->field("stock_control,qty,allow_qty")->where("id", $pid)->find();
		if (!$product) {
			return ["status" => "error", "msg" => "产品不存在"];
		}
		if (empty($product["allow_qty"]) && $qty !== 1) {
			return ["status" => "error", "msg" => "该产品购买数量只能为1"];
		}
		if ($product["stock_control"] == 1 && $product["qty"] < $qty) {
			return ["status" => "error", "msg" => "产品库存数量不足"];
		}
		$cart_data["products"][$i]["qty"] = $qty;
		$this->cart_data = $cart_data;
		$this->save();
		return ["status" => "success", "msg" => "修改产品数量成功"];
	}
	public function addPromo($promo = "")
	{
		if (empty($promo)) {
			return ["status" => "error", "msg" => "未传入优惠码"];
		}
		$cart_data = $this->cart_data;
		$this->cart_data["promo"] = "";
		$res = $this->checkPromoCode($promo);
		if ($res != 1) {
			return ["status" => "error", "msg" => $res];
		}
		$this->cart_data["promo"] = $promo;
		$this->save();
		return ["status" => "success", "msg" => "优惠码添加成功"];
	}
	public function removePromo()
	{
		$this->cart_data["promo"] = "";
		$this->save();
		return ["status" => "success", "msg" => "优惠码移除成功"];
	}
	public function getShopPageData($currency = 0, $pos = [])
	{
		return $this->quoteCartPage($currency, $pos, false);
	}

	public function getShopPageDataOpenAPI($currency = 0, $pos = [])
	{
		return $this->quoteCartPage($currency, $pos, true);
	}

	private function quoteCartPage($currency, array $positions, bool $openApi): array
	{
		$currency = $this->uid <= 0 && $currency
			? ThinkDbBridge::name("currencies")->where("id", $currency)->find()
			: getUserCurrency($this->uid);
		$currencyId = (int) ($currency["id"] ?? 0);
		$prefix = $currency["prefix"] ?? "";
		$suffix = $currency["suffix"] ?? "";
		$page = ["currency" => $currency, "cart_products" => []];
		$items = $this->cart_data["products"] ?? [];
		if (empty($items) || $currencyId === 0) {
			return $page + ($openApi ? ["total_price" => "0.00"] : ["total_desc" => $prefix."0.00".$suffix]);
		}

		$input = new CartQuoteInput($items, $currencyId, $this->uid);
		$calculator = app(CheckoutLinePricing::class);
		$priced = [];
		foreach ($items as $position => $item) {
			if (!is_array($item)) {
				continue;
			}
			$quantity = CheckoutCartInput::positiveInteger($item["qty"] ?? 1);
			if (!$quantity) {
				continue;
			}
			$checked = $this->checkProductToArr(
				$item["pid"] ?? 0, $item["billingcycle"] ?? "", $item["serverid"] ?? 0, $item["configoptions"] ?? [],
				$item["customfield"] ?? [], $currencyId, $quantity, $item["os"] ?? [], $item["host"] ?? "",
				$item["password"] ?? "", $item["hostid"] ?? 0, $input
			);
			if ($checked["status"] === "error") {
				continue;
			}
			$item = $checked["data"];
			$product = $input->products[(int) $item["pid"]] ?? null;
			if (!$product) {
				continue;
			}
			$prices = $item["billingcycle"] === "free" ? [] : ($input->prices[(int) $item["pid"]] ?? null);
			if ($prices === null) {
				continue;
			}
			$line = $calculator->calculate($product, $prices, $item["billingcycle"], $currencyId, $this->uid, $item["configoptions"], (int) $item["hostid"], $input->pricing((int) $item["pid"], $item["billingcycle"], $this->uid, (int) $item["hostid"]));
			$this->cart_data["products"][$position] = $item;
			$priced[$position] = $line;
			$page["cart_products"][$position] = $this->cartProductFields($item, $product, $line, $openApi, $input);
		}

		$selected = CheckoutCartInput::selectPositions($this->cart_data["products"], $positions ?: array_keys($priced));
		$selected = array_intersect_key($selected, $priced);
		$code = $this->cart_data["promo"] ?? "";
		$promo = app(CheckoutPricingCalculator::class)->resolveCartPromo($this->uid, ["products" => $selected, "promo" => $code], 0);
		$total = $subtotal = $promoAmount = "0.00";
		$once = false;
		foreach ($selected as $position => $item) {
			$line = $priced[$position];
			$discount = $calculator->promotion($line, $promo, $item["pid"], $item["billingcycle"], $once);
			$discountUnits = !empty($promo["one_time"]) ? 1 : $item["qty"];
			$promoAmount = bcadd($promoAmount, bcmul($discount["amount"], $discountUnits, 2), 2);
			$subtotal = bcadd($subtotal, bcmul($line["sale_total"], $item["qty"], 2), 2);
			$total = bcadd($total, bcmul($line["total"], $item["qty"], 2), 2);
		}
		$page["saleproducts"] = bcsub($total, $subtotal, 2);
		$page["total_price"] = bcsub($subtotal, $promoAmount, 2);
		if (!$openApi) {
			$page["total_desc"] = $prefix.$page["total_price"].$suffix;
		}
		if ($promoAmount > 0) {
			$page["promo"] = $this->cartPromotionFields($promo, $promoAmount, $prefix, $suffix, $openApi);
		} elseif (!$openApi && $code !== "") {
			$error = $this->checkPromoCode($code);
			$page["promo_error_desc"] = $error == 1 ? "当前购物车产品没有可使用优惠码的产品" : $error;
		}

		return $page;
	}

	private function cartProductFields(array $item, array $product, array $line, bool $openApi, CartQuoteInput $input): array
	{
		$pid = $product["id"];
		$hostId = (int) $item["hostid"];
		$payType = json_decode((string) $product["pay_type"], true) ?? [];
		$host = json_decode((string) $product["host"], true) ?? [];
		$password = json_decode((string) $product["password"], true) ?? [];
		$cycle = $item["billingcycle"];
		$base = $line["base"];
		$qty = $item["qty"];
		$rule = $line["rule"];
		$row = [
			"productid" => $pid, "productsname" => $product["name"], "api_type" => $product["api_type"],
			"pay_ontrial_cycle" => $payType["pay_ontrial_cycle"] ?? null,
			"pay_ontrial_cycle_type" => ($payType["pay_ontrial_cycle_type"] ?? "") ?: "day",
			"product_type" => $product["type"], "host_show" => $host["show"] ?? 0, "password_show" => $password["show"] ?? 0,
			"is_truename" => $product["is_truename"], "host" => $item["host"], "password" => $item["password"],
			"allow_qty" => $item["allow_qty"] ?? 0, "os_name" => array_values($item["os"] ?? [])[0] ?? "",
			"billingcycle" => $cycle, "qty" => $qty, "billingcycle_desc" => config("billing_cycle_unit")[$cycle] ?? "",
			"configoptions" => [], "configoptions_base_sale" => [],
			"product_base_sale" => bcadd($base["cycle"], $base["setup"], 2), "product_base_sale_setupfee" => $base["setup"],
			"product_sale" => bcadd($base["sale_cycle"], $base["sale_setup"], 2), "product_sale_setupfee" => $base["sale_setup"],
			"product_pricing" => $line["total"], "total_sale" => $line["sale_total"], "total_sale_setupfee" => $line["sale_setup"],
			"pricing" => bcmul($line["sale_cycle"], $qty, 2), "setup_pricing" => bcmul($line["sale_setup"], $qty, 2),
			"saleproducts" => bcmul(bcsub($line["total"], $line["sale_total"], 2), $qty, 2),
		];
		if ($rule) {
			$row["type"] = ["type" => $rule["type"], "bates" => $rule["bates"]];
			if ($rule["type"] == 1) {
				$row["type"]["bates"] = $openApi ? bcadd($rule["bates"], 0, 2) : $rule["bates"] / 10;
			}
			$row["_sale_price"] = $line["sale_total"];
		}
		if (!empty($item["serverid"])) {
			$row["serverid"] = $item["serverid"];
			$row["servername"] = $input->servers[(int) $item["serverid"]]["name"] ?? null;
		}
		$group = $input->groups[$product["groupid"] ?? 0] ?? [];
		$group["hostid"] = 0;
		if ($hostId > 0 && !empty($product["p_uid"])) {
			$bound = $input->hosts[$hostId] ?? null;
			$group = $bound === null ? $group : ["id" => $bound["id"], "fa_icon" => $bound["fa_icon"], "groupname" => $bound["groupname"], "hostid" => $hostId];
			$row["discount_pricing"] = $line["cycle"];
			$row["discount_amount"] = $line["developer_discount"];
		}
		$row["groupn"] = $group;

		$resource = $product["api_type"] === "resource";
		if ($resource) {
			$shop = $input->shop($pid);
			$row["shop_id"] = $shop["id"] ?? null;
			$row["shop_name"] = $shop["name"] ?? null;
			$row["shop_logo"] = "/upload/common/resource/".($shop["img"] ?? "");
			foreach ($line["options"] as $option) {
				if (!$option["sub_id"]) {
					continue;
				}
				$name = explode("|", $option["option_name"], 2);
				$sub = explode("|", $option["sub_name"], 2);
				if (!$option["hidden"]) {
					$row["configoptions"][($name[1] ?? "") ?: $name[0]] = [
						"value" => judgeQuantity($option["type"]) ? $option["quantity"].configoptionsUnit($option["type"]) : str_replace("^", " ", ($sub[1] ?? "") ?: $sub[0]),
						"option_type" => $option["type"], "hidden" => $option["hidden"],
					];
				}
				$row["configoptions_base_sale"][] = [
					"config_base_sale" => bcadd($option["cycle"], $option["setup"], 2), "config_base_sale_setupfee" => $option["setup"],
					"is_discount" => $option["is_discount"], "id" => $option["id"], "is_rebate" => $option["is_rebate"],
					"config_sale" => bcadd($option["sale_cycle"], $option["sale_setup"], 2), "config_sale_setupfee" => $option["sale_setup"],
					"config_rebate_price" => $option["sale_cycle"], "config_rebate_setupfee" => $option["sale_setup"],
				];
			}
		} else {
			$hidden = ["configoptions", "configoptions_base_sale", "total_sale", "total_sale_setupfee"];
			if ($openApi) {
				$hidden = array_merge($hidden, [
					"api_type", "groupn", "product_type", "host_show", "password_show", "is_truename", "os_name",
					"billingcycle_desc", "product_base_sale", "product_base_sale_setupfee", "_sale_price",
					"product_sale", "pricing", "product_sale_setupfee",
				]);
			}
			$row = array_diff_key($row, array_flip($hidden));
		}

		return $row;
	}

	private function cartPromotionFields(array $promo, string $amount, string $prefix, string $suffix, bool $openApi): array
	{
		$period = $promo["recurring"] ? "终身" : "一次性";
		$value = $promo["value"];
		$code = $promo["code"];
		$price = $prefix.sprintf("%.2f", $value).$suffix;
		[$description, $label] = match ($promo["type"]) {
			"percent" => ["百分比 ".round(min(100, $value) / 10, 1)."折".$period, $code." 折扣: ".round(min(100, $value) / 10, 1)."折 ".$period],
			"fixed" => [$price.$period, $code." ".$value." 减免 ".$period],
			"override" => [$price.$period, $code." ".$value." 覆盖价格 ".$period],
			"free" => ["免设定费 ".$period, $code." 免费 ".$period],
		};
		$price = $promo["type"] === "percent" ? $amount : (float) $amount;
		if ($openApi) {
			return ["promo" => $code, "promo_desc" => $label, "promo_price" => $price];
		}

		return [
			"promo" => $code, "promo_desc" => $description, "promo_desc_str" => $label,
			"promo_price" => $price, "promo_price_str" => "-".$prefix.$amount.$suffix,
		];
	}
	public function checkHostName($host, $pid)
	{
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "host");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$host_basic = $settings["config"];
		if ($host_basic["show"]) {
			$host_rule = $host_basic["rule"];
			if (strlen($host) < $host_rule["len_num"]) {
				return ["status" => 400, "msg" => "主机名长度至少{$host_rule["len_num"]}位"];
			}
		}
		return ["status" => 200];
	}
	public function checkHostPassword1($password, $pid)
	{
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "password");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$password_basic = $settings["config"];
		if ($password_basic["show"]) {
			$password_rule = $password_basic["rule"];
			if (strlen($password) < 6 || strlen($password) > 20) {
				return ["status" => 400, "msg" => "密码长度6-20位"];
			}
			$reg = "";
			$msg = "";
			if ($password_rule["upper"] == 1) {
				$reg .= "(?=.*[A-Z].*)";
				$msg .= "大写字母，";
			}
			if ($password_rule["lower"] == 1) {
				$reg .= "(?=.*[a-z].*)";
				$msg .= "小写字母，";
			}
			if ($password_rule["num"] == 1) {
				$reg .= "(?=.*[0-9].*)";
				$msg .= "数字，";
			}
			if ($password_rule["special"] == 1) {
				$reg .= "(?=.*[|!@#\$%&*\\[\\]\\(\\)\\{\\}\\/=?,;.:\\-_+~^\\\\].*)";
				$msg .= "特殊字符";
			}
			if (!empty($password) && !preg_match("/^" . $reg . ".{1,}\$/", $password)) {
				return ["status" => 400, "msg" => "密码由{$msg}组成"];
			}
		}
		return ["status" => 200];
	}
	public function checkHostPassword($password, $pid)
	{
		if (empty($pid)) {
			return ["status" => 400, "msg" => "产品id不能为空"];
		}
		$settings = $this->productInputConfiguration($pid, "password");
		if ($settings["status"] !== 200) {
			return $settings;
		}
		$password_basic = $settings["config"];
		$msg = "密码由";
		$flagNum = $flagCap = $flagLow = $flagSpec = false;
		if ($password_basic["show"]) {
			$password_rule = $password_basic["rule"];
			if (strlen($password) < self::MIN_LEN) {
				return ["status" => 400, "msg" => "密码最短" . self::MIN_LEN];
			}
			if (strlen($password) > self::MAX_LEN) {
				return ["status" => 400, "msg" => "密码最长" . self::MIN_LEN];
			}
			if ($password_rule["num"] == 1) {
				$msg .= "数字";
				if (!preg_match("/.*[0-9]{1,}.*/", $password)) {
					$flagNum = true;
				}
			} else {
				if (!preg_match("/.*[0-9]{1,}.*/", $password)) {
					$flagNum = true;
				}
			}
			if ($password_rule["lower"] == 1) {
				$msg .= "小写字母";
				if (!preg_match("/.*[a-z]{1,}.*/", $password)) {
					$flagLow = true;
				}
			} else {
				if (!preg_match("/.*[a-z]{1,}.*/", $password)) {
					$flagLow = true;
				}
			}
			if ($password_rule["upper"] == 1) {
				$msg .= "大写字母";
				if (!preg_match("/.*[A-Z]{1,}.*/", $password)) {
					$flagCap = true;
				}
			} else {
				if (!preg_match("/.*[A-Z]{1,}.*/", $password)) {
					$flagCap = true;
				}
			}
			if ($password_rule["special"] == 1) {
				$msg .= "特殊字符";
				if (!preg_match("/[`~!@#\$%^&*()_\\-+=<>?:\"{}|,.\\/;'\\[\\]·~！@#￥%……&*（）——\\-+={}|《》？：“”【】、；‘'，。、]/", $password)) {
					$flagSpec = true;
				}
			} else {
				if (!preg_match("/[`~!@#\$%^&*()_\\-+=<>?:\"{}|,.\\/;'\\[\\]·~！@#￥%……&*（）——\\-+={}|《》？：“”【】、；‘'，。、]/", $password)) {
					$flagSpec = true;
				}
			}
			$msg .= "组成";
			if ($flagSpec && $flagCap && $flagLow && $flagNum) {
				return ["status" => 400, "msg" => "密码由{$msg}组成"];
			}
		}
		return ["status" => 200];
	}
	private function productInputConfiguration($pid, string $column): array
	{
		$product = \App\Support\ThinkDbBridge::name("products")->field($column)->where("id", $pid)->find();
		if (!$product) {
			return ["status" => 400, "msg" => "产品不存在"];
		}
		$raw = $product[$column] ?? "";
		$config = $raw === "" ? [] : json_decode($raw, true);
		if (!is_array($config) || (isset($config["rule"]) && !is_array($config["rule"])) || (!empty($config["show"]) && !is_array($config["rule"] ?? null))) {
			return ["status" => 400, "msg" => "产品输入配置无效，请联系管理员"];
		}
		$config["show"] ??= 0;
		$config["rule"] = array_replace(["len_num" => 0, "upper" => 0, "lower" => 0, "num" => 0, "special" => 0], $config["rule"] ?? []);
		return ["status" => 200, "config" => $config];
	}
	public static function configfilter($pid, $configoption)
	{
		return self::filterConfiguration($pid, $configoption, null);
	}

	private static function filterConfiguration($pid, $configoption, ?CartQuoteInput $input): array
	{
		$configoption = $configoption ?? [];
		$options = $input === null ? ThinkDbBridge::name("product_config_options")->alias("options")->field("options.*")
			->leftJoin("product_config_links links", "links.gid=options.gid")->where("links.pid", $pid)->select()->toArray() : ($input->options[(int) $pid] ?? []);
		$filtered = [];
		foreach ($options as $option) {
			$id = $option["id"];
			$value = $configoption[$id] ?? null;
			if ($option["option_type"] == 20 && !in_array($id, array_keys($configoption))) {
				continue;
			}
			if (judgeQuantity($option["option_type"])) {
				$quantity = !empty($value) && $value >= $option["qty_minimum"] ? $value : $option["qty_minimum"];
				$filtered[$id] = !empty($value) && $option["qty_maximum"] < $quantity ? $option["qty_maximum"] : $quantity;
				continue;
			}
			if ($option["option_type"] == 3 && empty($value)) {
				$filtered[$id] = "";
				continue;
			}
			$match = empty($value) ? null : ($input === null ? ThinkDbBridge::name("product_config_options_sub")
				->where("config_id", $id)->where("hidden", 0)->where("id", $value)->order("id", "asc")->find() : $input->visibleSub($id, $value));
			if ($match) {
				$filtered[$id] = $value;
				continue;
			}
			$default = $input === null ? ThinkDbBridge::name("product_config_options_sub")->where("config_id", $id)
				->where("hidden", 0)->order("sort_order asc")->order("id", "asc")->find() : $input->visibleSub($id);
			if ($default) {
				$filtered[$id] = $default["id"];
			}
		}
		return $filtered;
	}
}
