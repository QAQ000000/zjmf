<?php

namespace Tests\Fixtures;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\CheckoutLinePricing;
use App\Services\Cart\CheckoutPricingCalculator;
use App\Support\ThinkDbBridge;

/** Frozen cart display methods from 5b8dc34, before batch reads; parity oracle only. */
final class LegacyCartQuote extends \App\Services\Logic\Shop
{
    private $cart_data;

    public function __construct($uid, bool $persist = false)
    {
        parent::__construct($uid, $persist);
        $this->cart_data = parent::getShoppingCart();
    }

    public function getShoppingCart()
    {
        return $this->cart_data;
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
				$item["password"] ?? "", $item["hostid"] ?? 0
			);
			if ($checked["status"] === "error") {
				continue;
			}
			$item = $checked["data"];
			$product = ThinkDbBridge::name("products")->where("id", $item["pid"])->find();
			if (!$product) {
				continue;
			}
			$prices = $item["billingcycle"] === "free" ? [] : ThinkDbBridge::name("pricing")->where("type", "product")
				->where("currency", $currencyId)->where("relid", $item["pid"])->find();
			if ($prices === null) {
				continue;
			}
			$line = $calculator->calculate($product, $prices, $item["billingcycle"], $currencyId, $this->uid, $item["configoptions"], (int) $item["hostid"]);
			$this->cart_data["products"][$position] = $item;
			$priced[$position] = $line;
			$page["cart_products"][$position] = $this->cartProductFields($item, $product, $line, $openApi);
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

	private function checkProductToArr($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $productqty, $os, $host, $password, $hostid)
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
		$product_data = \App\Support\ThinkDbBridge::name("products")->field("p.*")->alias("p")->leftJoin("product_groups g", "p.gid=g.id")->where("p.id", $pid)->find();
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
		$product_model = new \app\common\model\ProductModel();
		if (!$product_model->checkProductPrice($pid, $billingcycle, $currencyid)) {
			return ["status" => "error", "msg" => lang("此周期未配置价格或价格错误，请重新选择周期")];
		}
		if (!empty($serverid) && !empty($product_data["server_group"])) {
			$server_group = $product_data["server_group"];
			$server_data = \App\Support\ThinkDbBridge::name("servers")->where("gid", $server_group)->where("id", $serverid)->find();
			if (!empty($server_data)) {
				$addCartArr["serverid"] = $serverid;
			} else {
				return ["status" => "error", "msg" => "该服务器不存在"];
			}
		}
		$addCartArr["pid"] = $pid;
		$addCartArr["billingcycle"] = $billingcycle;
		$addCartArr["configoptions"] = self::configfilter($pid, $configoption);
		$all_customfield_arr = \App\Support\ThinkDbBridge::name("customfields")->where("relid", $pid)->where("type", "product")->select()->toArray();
		$error = self::customFieldError($all_customfield_arr, $customfield);
		if ($error !== null) {
			return ["status" => "error", "msg" => $error];
		}
		try {
			$hostid = CheckoutCartInput::developerHost($this->uid, $hostid, !empty($product_data["p_uid"]) && empty($product_data["hidden"]));
		} catch (\InvalidArgumentException $error) {
			return ["status" => "error", "msg" => $error->getMessage()];
		}
		$addCartArr["customfield"] = $customfield;
		$addCartArr["qty"] = $productqty;
		$addCartArr["allow_qty"] = $product_data["allow_qty"] ?? 0;
		$addCartArr["pay_type"] = $product_data["pay_type"];
		if (cartCheckOs($pid, $os)) {
			$addCartArr["os"] = $os;
		}
		$addCartArr["host"] = $host ?? "";
		$addCartArr["password"] = $password ?? "";
		$addCartArr["hostid"] = $hostid;
		return ["status" => "success", "data" => $addCartArr];
	}

	private function cartProductFields(array $item, array $product, array $line, bool $openApi): array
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
			$row["servername"] = ThinkDbBridge::name("servers")->where("id", $item["serverid"])->value("name");
		}
		$group = ThinkDbBridge::name("nav_group")->where("id", $product["groupid"] ?? 0)->find() ?? [];
		$group["hostid"] = 0;
		if ($hostId > 0 && !empty($product["p_uid"])) {
			$group = ThinkDbBridge::name("host")->alias("a")->field("c.id,c.fa_icon,c.groupname,a.id as hostid")
				->leftJoin("products b", "a.productid = b.id")->leftJoin("nav_group c", "c.id = b.groupid")
				->where("a.id", $hostId)->where("a.uid", $this->uid)->find() ?? $group;
			$row["discount_pricing"] = $line["cycle"];
			$row["discount_amount"] = $line["developer_discount"];
		}
		$row["groupn"] = $group;

		$resource = $product["api_type"] === "resource";
		if ($resource) {
			$shop = ThinkDbBridge::name("res_products")->alias("a")->field("b.id,b.name,b.img")
				->leftJoin("res_shop b", "a.shop_id = b.id")->where("a.productid", $pid)->find();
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

	public static function configfilter($pid, $configoption)
	{
		$configoption = $configoption ?? [];
		$allConfigArr = \App\Support\ThinkDbBridge::name("product_config_options")->alias("options")->field("options.*")->leftJoin("product_config_links links", "links.gid=options.gid")->where("links.pid", $pid)->select()->toArray();
		$config_keys = array_keys($configoption);
		$allConfigArrCateId = [];
		foreach ($allConfigArr as $k => $v) {
			$allConfigArrCateId[$v["id"]] = $v;
		}
		if (!empty($allConfigArr)) {
			foreach ($allConfigArr as $k => $v) {
				if ($v["option_type"] == 20 && !in_array($v["id"], $config_keys)) {
					continue;
				}
				$option_type = $v["option_type"];
				$config_id = $v["id"];
				if (judgeQuantity($option_type)) {
					$qty_minimum = $v["qty_minimum"];
					$qty_maximum = $v["qty_maximum"];
					if (!empty($configoption[$config_id])) {
						$qty = $configoption[$config_id] < $qty_minimum ? $qty_minimum : $configoption[$config_id];
						$qty = $qty_maximum < $qty ? $qty_maximum : $qty;
						$addCartArr["configoptions"][$config_id] = $qty;
					} else {
						$addCartArr["configoptions"][$config_id] = $qty_minimum;
					}
				} else {
					if ($option_type == 3) {
						if (!empty($configoption[$config_id])) {
							$exists_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->where("hidden", 0)->where("id", $configoption[$config_id])->order("id", "asc")->find();
							if (!empty($exists_data)) {
								$addCartArr["configoptions"][$config_id] = $configoption[$config_id];
							} else {
								$sub_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->where("hidden", 0)->order("sort_order asc")->order("id", "asc")->find();
								if (!empty($sub_data)) {
									$addCartArr["configoptions"][$config_id] = $sub_data["id"];
								}
							}
						} else {
							$addCartArr["configoptions"][$config_id] = "";
						}
					} else {
						if (!empty($configoption[$config_id])) {
							$exists_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->where("hidden", 0)->where("id", $configoption[$config_id])->order("id", "asc")->find();
							if (!empty($exists_data)) {
								$addCartArr["configoptions"][$config_id] = $configoption[$config_id];
							} else {
								$sub_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->where("hidden", 0)->order("sort_order asc")->order("id", "asc")->find();
								if (!empty($sub_data)) {
									$addCartArr["configoptions"][$config_id] = $sub_data["id"];
								}
							}
						} else {
							$sub_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->where("hidden", 0)->order("sort_order asc")->order("id", "asc")->find();
							if (!empty($sub_data)) {
								$addCartArr["configoptions"][$config_id] = $sub_data["id"];
							}
						}
					}
				}
			}
		} else {
			$addCartArr["configoptions"] = [];
		}
		return $addCartArr["configoptions"] ?? [];
	}
}
