<?php

namespace App\Services\Logic;

use App\Services\Pricing\PromotionUsage;
use App\Services\Cart\CartCredentials;
use App\Services\Cart\CheckoutPageQuote;
use App\Services\Cart\CartQuantityChange;
use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\CartQuoteInput;
use App\Services\Cart\CartProductInput;
use App\Services\Cart\CheckoutLinePricing;
use App\Services\Cart\CheckoutPricingCalculator;
use App\Services\Products\StockAvailability;
use App\Support\ThinkDbBridge;

class Shop
{
	const MAX_LEN = 20;
	const MIN_LEN = 6;
	public $uid;
	private $cart_data;
	public function __construct($uid, bool $persist = true, ?array $storedCart = null)
	{
		$this->uid = intval($uid);
		$this->_init($persist, $storedCart);
	}
	private function _init(bool $persist, ?array $storedCart)
	{
		$uid = $this->uid;
		$guest = CartCredentials::decodeGuest(think_cookie("shop_cookie"));
		if (!$uid) {
			$this->cart_data = $guest;
			return;
		}

		$data = $storedCart ?? ThinkDbBridge::name("cart_session")->where("uid", $uid)->find();
		$cart = $data
			? CartCredentials::decodeAccount($data["cart_data"] ?? "", $uid)
			: ["uid" => $uid, "products" => [], "promo" => $guest["promo"] ?? ""];
		if (!empty($guest["promo"])) {
			$cart["promo"] = $guest["promo"];
		}
		$guestProducts = $guest["products"] ?? [];
		if (is_array($guestProducts) && $guestProducts) {
			if (empty($cart["products"])) {
				$cart["products"] = $guestProducts;
			} else {
				foreach ($guestProducts as $line) {
					$cart["products"][] = $line;
				}
			}
		}
		$this->cart_data = $cart;
		if (!$persist) {
			return;
		}
		if (!$data) {
			ThinkDbBridge::name("cart_session")->insert([
				"uid" => $uid, "cart_data" => CartCredentials::encodeAccount($cart, $uid), "status" => 1,
				"create_time" => time(), "expire_time" => strtotime("next year"), "update_time" => time(),
			]);
		} elseif ($cart === [] || !empty($guest["promo"]) || (is_array($guestProducts) && $guestProducts)) {
			$this->save();
		} else {
			// Keep the stored bytes stable for checkout snapshots and retry fingerprints.
			$this->updateAccountCart(null);
		}
		CartCredentials::forgetGuest();
	}
	private function save(): void
	{
		if ($this->uid) {
			$this->updateAccountCart(CartCredentials::encodeAccount($this->cart_data, $this->uid));
		} else {
			think_cookie("shop_cookie", CartCredentials::encodeGuest($this->cart_data), 2592000);
		}
	}
	private function updateAccountCart(?string $json): void
	{
		$values = ["status" => 1, "expire_time" => strtotime("next year"), "update_time" => time()];
		if ($json !== null) {
			$values["cart_data"] = $json;
		}
		ThinkDbBridge::name("cart_session")->where("uid", $this->uid)->update($values);
	}
	public static function customFieldError(array $fields, array $values): ?string
	{
		return CartProductInput::customFieldError($fields, $values);
	}

	public function addProduct($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid, $checkuot = 0)
	{
		$res = CartProductInput::validate($this->uid, $pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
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
		$res = CartProductInput::validate($this->uid, $pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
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
        if (!PromotionUsage::allows($data, PromotionUsage::PURCHASE)) {
            return '该优惠码不适用于新购';
        }
        try {
            PromotionUsage::check($data, (int) $uid);
        } catch (\DomainException $e) {
            return $e->getMessage();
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
		$result = CartQuantityChange::apply((array) $this->cart_data, $i, $qty);
		if ($result["status"] === "success") {
			$this->cart_data = $result["cart"];
			$this->save();
			unset($result["cart"]);
		}
		return $result;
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

	public function getCheckoutPageData(int $currency = 0, array $positions = []): array
	{
		return $this->quoteCartPage($currency, $positions, false, new CheckoutPageQuote($this->uid));
	}

	private function quoteCartPage($currency, array $positions, bool $openApi, ?CheckoutPageQuote $quote = null): array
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
			$checked = CartProductInput::validate($this->uid,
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
		$quote?->capture($items, $code, array_keys($selected));
		$groupDiscount = $promoAmount = $payable = "0.00";
		$once = false;
		foreach ($selected as $position => $item) {
			$purchase = $calculator->purchase($priced[$position], $promo, $item, $once);
			$quote?->addLine($input->products[(int) $item["pid"]], $item, $priced[$position], $purchase);
			$groupDiscount = bcadd($groupDiscount, $purchase["group_discount"], 2);
			$promoAmount = bcadd($promoAmount, $purchase["promo_total"], 2);
			$payable = bcadd($payable, $purchase["total"], 2);
		}
		if ($quote !== null) {
			$page["cart_products"] = array_intersect_key($page["cart_products"], $selected);
			$page["checkout_version"] = $quote->version($currencyId, $promo, $payable);
			if ($positions || count($selected) !== count($items)) {
				$page["checkout_positions"] = array_keys($selected);
			}
		}
		$page["saleproducts"] = $groupDiscount;
		$page["total_price"] = $payable;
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
		if (!$openApi && ($stock = StockAvailability::quantity($product)) !== null) {
			$row["available_stock"] = $stock;
		}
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
		return (new CartProductInput())->checkHostName($host, $pid);
	}
	public function checkHostPassword1($password, $pid)
	{
		return (new CartProductInput())->checkHostPassword1($password, $pid);
	}
	public function checkHostPassword($password, $pid)
	{
		return (new CartProductInput())->checkHostPassword($password, $pid);
	}
	public static function configfilter($pid, $configoption)
	{
		return CartProductInput::filterConfiguration($pid, $configoption, null);
	}
}
