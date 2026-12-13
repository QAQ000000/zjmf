<?php

namespace App\Services\Products\Catalogue;

use App\Services\Logic\Cart;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class ProductCatalogue
{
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
	public function getList($pids = [], ?int $currencyid = null)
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
		$currencyid ??= \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
		$lists = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,
            upstream_version,upstream_price_type,upstream_price_value,stock_control,qty")->where($where)->order("order", "asc")->select()->toArray();
		$cart_logic = new Cart();
		$catalogue = $cart_logic->cataloguePricing($lists, $currencyid, 0, []);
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
            $display = ProductDisplayPrice::forProduct($cart_logic, $catalogue, $v, (int) $currencyid, 0, $eligible);
            if (($display['ontrial_price'] ?? 0) < 0) {
                $display['ontrial'] = 0;
                unset($display['ontrial_price'], $display['ontrial_setup_fee'], $display['ontrial_cycle'], $display['ontrial_cycle_type']);
            }
            $v += $display;
            $cg_f = [];
            foreach ($discountsByProduct[$v["id"]] ?? [] as $cg) {
                $cg_f[$cg["id"]] = array_replace($cg, ProductDisplayPrice::discount($display['product_price'], $eligible, $cg));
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
