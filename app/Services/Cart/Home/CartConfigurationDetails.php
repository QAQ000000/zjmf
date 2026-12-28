<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class CartConfigurationDetails
{
    public function __construct(private readonly HomeCartContext $context) {}

	public function setConfToShopData($data, $req, ?array $conf = null)
	{
		$cart_data = $data["cart_products"];
		$conf ??= (new \app\common\logic\Shop(request()->uid, false))->getShoppingCart()["products"] ?? [];
		$currency = $data["currency"] ?? getUserCurrency(request()->uid);
		$optionIds = $subIds = [];
		foreach (array_keys($cart_data) as $key) {
			$selected = $conf[$key]["configoptions"] ?? [];
			if (is_array($selected)) {
				$optionIds = array_merge($optionIds, array_keys($selected));
				$subIds = array_merge($subIds, array_values($selected));
			}
		}
		$prepared = ["options" => [], "subs" => []];
		if ($optionIds) {
			$prepared["options"] = \App\Support\ThinkDbBridge::name("product_config_options")
				->whereIn("id", array_unique($optionIds))->where("hidden", 0)->select()->toArray();
			$prepared["options"] = array_column($prepared["options"], null, "id");
			$subs = \App\Support\ThinkDbBridge::name("product_config_options_sub")
				->whereIn("config_id", array_keys($prepared["options"]))->whereIn("id", array_unique($subIds))
				->where("hidden", 0)->select()->toArray();
			foreach ($subs as $sub) {
				$prepared["subs"][$sub["config_id"]][$sub["id"]] = $sub;
			}
		}
		foreach ($cart_data as $key => &$val) {
			$val["conf"] = $conf[$key] ?? [];
			$param = [$currency, $val["productid"], $val["conf"], $prepared];
			$val["conf_child"] = $this->context->getProductDetail($param);
		}
		$data["cart_products"] = $cart_data;
		return $data;
	}

	public function getProductDetail($param)
	{
		list($currency, $pid, $confs) = $param;
		$data = [];
		$conf = is_array($confs["configoptions"] ?? null) ? $confs["configoptions"] : [];
		$prepared = $param[3] ?? null;
		$options = $prepared === null
			? \App\Support\ThinkDbBridge::name("product_config_options")->whereIn("id", array_keys($conf))->where("hidden", 0)->select()->toArray()
			: array_intersect_key($prepared["options"], $conf);
		foreach ($options as $key => $val) {
			if (empty($val)) {
				continue;
			}
			$suboptions = $prepared === null
				? \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $val["id"])->where("id", $conf[$val["id"]])->where("hidden", 0)->find()
				: ($prepared["subs"][$val["id"]][$conf[$val["id"]]] ?? null);
			if ($prepared !== null && !$suboptions) {
				foreach ($prepared["subs"][$val["id"]] ?? [] as $sub) {
					if ($sub["id"] == $conf[$val["id"]]) {
						$suboptions = $sub;
						break;
					}
				}
			}
			$option_name = explode("|", $val["option_name"]);
			$config_show = ["option_type" => $val["option_type"], "name" => ($option_name[1] ?? "") ?: $option_name[0]];
			if ($val["option_type"] == 3) {
				if ($conf[$val["id"]] == 1) {
					$config_show["sub_name"] = "是";
				} else {
					$conf[$val["id"]] = 0;
					$config_show["sub_name"] = "否";
				}
			} else {
				if (judgeQuantity($val["option_type"])) {
					$qty_minimum = $val["qty_minimum"];
					if (!empty($conf[$val["id"]])) {
						$config_show["sub_name"] = $conf[$val["id"]] . $val["unit"];
					} else {
						$config_show["sub_name"] = $qty_minimum . $val["unit"];
					}
				} else {
					if (!$suboptions) {
						continue;
					}
					$sub_name = explode("|", $suboptions["option_name"]);
					$config_show["sub_name"] = ($sub_name[1] ?? "") ?: $sub_name[0];
					$pos = strpos($config_show["sub_name"], "^");
					if ($pos !== false) {
						$sub_arr = explode("^", $config_show["sub_name"]);
						$config_show["sub_name"] = $sub_arr[1];
						if ($val["option_type"] == 5) {
							$config_show["os_group"] = $sub_arr[0];
						} elseif ($val["option_type"] == 12) {
							$config_show["code"] = $sub_arr[0];
						}
					}
				}
			}
			$data[] = $config_show;
		}
		return $data;
	}
}
