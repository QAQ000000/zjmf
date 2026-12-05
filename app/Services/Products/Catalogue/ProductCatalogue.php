<?php

namespace App\Services\Products\Catalogue;

use App\Services\Logic\Cart;
use App\Services\Logic\ProductDisplayCycle;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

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
        $selection = is_array($pids) ? $pids : (is_string($pids) ? explode(',', $pids) : []);
        if (count($selection) > ProductConfigurationExport::BATCH_SIZE) {
            $existingIds = [];
            foreach (array_chunk($selection, ProductConfigurationExport::BATCH_SIZE) as $batch) {
                // Keep MySQL's original comparison of caller input, then inline only IDs read from the database.
                foreach (ThinkDbBridge::name('products')->whereIn('id', $batch)->column('id') as $existingId) {
                    $existingIds[$existingId] = $existingId;
                }
            }
            $products = DB::table('products')->whereIntegerInRaw('id', array_values($existingIds))
                ->get()->map(static fn ($row): array => (array) $row)->all();
        } else {
            $products = ThinkDbBridge::name('products')->where($where)->select()->toArray();
        }
		return array_column((new ProductConfigurationExport())->attach($products), null, "id");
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
		$cart_logic = new Cart();
		$catalogue = $cart_logic->cataloguePricing($lists, $currencyid, 0);
		$discountsByProduct = [];
		if ($lists) {
			$discounts = \App\Support\ThinkDbBridge::name("client_groups")->alias("a")->field("a.id,b.type,b.bates,c.pid")
				->leftJoin("user_product_bates b", "a.id=b.user")->leftJoin("user_products c", "b.products=c.gid")
				->whereIn("c.pid", array_column($lists, "id"))->select()->toArray();
			foreach ($discounts as $discount) {
				$pid = $discount["pid"];
				unset($discount["pid"]);
				$discountsByProduct[$pid][] = $discount;
			}
		}
		$filter = [];
		foreach ($lists as $v) {
			$v = array_map(function ($value) {
				return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
			}, $v);
			$paytype = (array) json_decode($v["pay_type"]);
			$paytype["pay_type"] ??= "";
			$pricing = $catalogue["products"][$v["id"]] ?? null;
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
			$rebate_total = 0;
			$config_total = $v["billingcycle"] !== "" ? $cart_logic->catalogueDefaultConfigPrice($catalogue, $v["id"], $currencyid, $v["billingcycle"], $rebate_total) : 0;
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
			$cgs = $discountsByProduct[$v["id"]] ?? [];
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
