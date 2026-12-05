<?php

namespace App\Services\Products\Catalogue;

use App\Services\Logic\Cart;
use App\Services\Logic\ProductDisplayCycle;

final class ProductCatalogue
{
    public function __construct(private readonly ProductContext $context) {}

	public function getProducts($pids = [])
	{
		$where = function (\think\db\Query $query) use($pids) {
			if (!empty($pids)) {
				$query->whereIn("id", $pids);
			}
		};
		$products = \App\Support\ThinkDbBridge::name("products")->where($where)->select()->toArray();
		$products_filter = [];
		foreach ($products as $product) {
			$id = $product["id"];
			$fields = \App\Support\ThinkDbBridge::name("customfields")->field("id,fieldname,description,fieldtype,fieldoptions,regexpr,required,showorder,showinvoice,sortorder,showdetail")->where("type", "product")->where("relid", $id)->where("adminonly", 0)->where("showorder", 1)->order("sortorder desc")->select()->toArray();
			$product_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.code")->leftJoin("currencies b", "a.currency = b.id")->where("a.type", "product")->where("a.relid", $id)->where("b.default", 1)->select()->toArray();
			$config_groups = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("a")->leftJoin("product_config_links b", "a.id = b.gid")->field("a.id,a.name,a.description")->where("b.pid", $id)->select()->toArray();
			$config_links_data = \App\Support\ThinkDbBridge::name("product_config_links")->where("pid", $id)->select()->toArray();
			$oids_all = [];
			foreach ($config_groups as $k => $v) {
				$options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $v["id"])->where("hidden", 0)->select()->toArray();
				foreach ($options as $kk => $vv) {
					$subs = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $vv["id"])->where("hidden", 0)->select()->toArray();
					foreach ($subs as $kkk => $vvv) {
						$pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.code")->leftJoin("currencies b", "a.currency = b.id")->where("type", "configoptions")->where("relid", $vvv["id"])->where("b.default", 1)->select()->toArray();
						$subs[$kkk]["pricings"] = $pricings;
					}
					$options[$kk]["sub"] = $subs;
				}
				$oids_all = array_merge($oids_all, array_column($options, "id"));
				$config_groups[$k]["options"] = $options;
			}
			$advanced = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIn("config_id", array_unique($oids_all))->order("id", "asc")->select()->toArray();
			foreach ($advanced as &$advance) {
				$advance["sub_id"] = json_decode($advance["sub_id"], true);
			}
			$product["customfields"] = $fields;
			$product["product_pricings"] = $product_pricings;
			$product["advanced"] = $advanced;
			$product["config_groups"] = $config_groups;
			$product["config_links"] = array_column($config_links_data, "gid");
			$products_filter[$id] = $product;
		}
		return $products_filter;
	}
	public function getList($pids = [])
	{
		if (!is_array($pids)) {
			$pids = [$pids];
		}
		$where = function (\think\db\Query $query) use($pids) {
			$query->where("hidden", 0)->where("retired", 0);
			if (!empty($pids)) {
				$query->whereIn("id", $pids);
			}
		};
		$currencyid = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
		$lists = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,
            upstream_version,upstream_price_type,upstream_price_value,stock_control,qty")->where($where)->order("order", "asc")->select()->toArray();
		$filter = [];
		foreach ($lists as $v) {
			$v = array_map(function ($value) {
				return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
			}, $v);
			$paytype = (array) json_decode($v["pay_type"]);
			$paytype["pay_type"] ??= "";
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $v["id"])->where("currency", $currencyid)->find();
			if (!empty($paytype["pay_ontrial_status"]) && isset($pricing["ontrial"]) && $pricing["ontrial"] >= 0) {
				if ($pricing["ontrial"] >= 0) {
					$v["product_price"] = $pricing["ontrial"];
					$v["setup_fee"] = $pricing["ontrialfee"];
					$v["billingcycle"] = "ontrial";
					$v["billingcycle_zh"] = $this->context->lang("ONTRIAL");
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = $this->context->lang("PRICE_NO_CONFIG");
				}
				$v["ontrial"] = 1;
				$v["ontrial_cycle"] = $paytype["pay_ontrial_cycle"] ?? 0;
				$v["ontrial_cycle_type"] = ($paytype["pay_ontrial_cycle_type"] ?? "") ?: "day";
				$v["ontrial_price"] = $pricing["ontrial"];
				$v["ontrial_setup_fee"] = $pricing["ontrialfee"];
			} else {
				$v["ontrial"] = 0;
			}
			if ($paytype["pay_type"] == "free") {
				$v["product_price"] = 0;
				$v["setup_fee"] = 0;
				$v["billingcycle"] = "free";
				$v["billingcycle_zh"] = $this->context->lang("FREE");
			} elseif ($paytype["pay_type"] == "onetime") {
				if (isset($pricing["onetime"]) && $pricing["onetime"] >= 0) {
					$v["product_price"] = $pricing["onetime"];
					$v["setup_fee"] = $pricing["osetupfee"];
					$v["billingcycle"] = "onetime";
					$v["billingcycle_zh"] = $this->context->lang("ONETIME");
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = $this->context->lang("PRICE_NO_CONFIG");
				}
			} else {
				if (!empty($pricing) && $paytype["pay_type"] == "recurring") {
					$displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
					if ($displayPrice !== null) {
						$v = array_replace($v, $displayPrice);
					} else {
						$v["product_price"] = 0;
						$v["setup_fee"] = 0;
						$v["billingcycle"] = "";
						$v["billingcycle_zh"] = $this->context->lang("PRICE_CONFIG_ERROR");
					}
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = $this->context->lang("PRICE_NO_CONFIG");
				}
			}
			if ($paytype["pay_type"] == "recurring" && in_array($v["type"], array_keys($this->context->config("developer_app_product_type")))) {
				if (($pricing["annually"] ?? -1) > 0) {
					$v["product_price"] = $pricing["annually"];
					$v["setup_fee"] = $pricing["asetupfee"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = $this->context->lang("ANNUALLY");
				}
			}
			$v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
			$cart_logic = new Cart();
			$rebate_total = 0;
			$config_total = $v["billingcycle"] !== "" ? $cart_logic->getProductDefaultConfigPrice($v["id"], $currencyid, $v["billingcycle"], $rebate_total) : 0;
			$rebate_total = bcadd($v["product_price"], $rebate_total, 2);
			$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
			if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
				$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"] / 100, 2);
				if ($v["ontrial"] == 1) {
					$v["ontrial_price"] = bcmul($v["ontrial_price"], $v["upstream_price_value"] / 100, 2);
					$v["ontrial_setup_fee"] = bcmul($v["ontrial_setup_fee"], $v["upstream_price_value"] / 100, 2);
				}
				$rebate_total = bcmul($rebate_total, $v["upstream_price_value"] / 100, 2);
			}
			$cgs = \App\Support\ThinkDbBridge::name("client_groups")->alias("a")->field("a.id,b.type,b.bates")->leftJoin("user_product_bates b", "a.id=b.user")->leftJoin("user_products c", "b.products=c.gid")->where("c.pid", $v["id"])->select()->toArray();
			$cg_f = [];
			foreach ($cgs as $cg) {
				if ($cg["type"] == 1) {
					$bates = bcdiv($cg["bates"], 100, 2);
					$rebate = bcmul($rebate_total, 1 - $bates, 2) < 0 ? 0 : bcmul($rebate_total, 1 - $bates, 2);
					$cg["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
					$cg["bates"] = bcmul($v["product_price"], 1 - $bates, 2);
				} else {
					$bates = $cg["bates"];
					$rebate = $rebate_total < $bates ? $rebate_total : $bates;
					$cg["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
					$cg["bates"] = $bates;
				}
				$cg_f[$cg["id"]] = $cg;
			}
			$v["cgs"] = $cg_f;
			unset($v["pay_method"]);
			unset($v["tax"]);
			unset($v["order"]);
			unset($v["pay_type"]);
			unset($v["api_type"]);
			unset($v["upstream_version"]);
			unset($v["upstream_price_type"]);
			unset($v["upstream_price_value"]);
			$filter[$v["id"]] = $v;
		}
		return $filter;
	}
}
