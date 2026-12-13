<?php

namespace App\Models;

use App\Services\Logic\BillingCycleTiming;
use App\Services\Logic\UpstreamProductSync;
use App\Services\Orders\AdminOrderBilling;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    public $timestamps = false;

    protected $table = 'products';
    protected $guarded = ['id'];
	protected $linkAge = "upstream";
	public function getConfigOptionsPrice($pid = 0, $currency = 1, $price_type = [])
	{
		$data = DB::table("product_config_links as a")
			->leftJoin("product_config_options as b", "a.gid", "=", "b.gid")
			->where("a.pid", $pid)
			->groupBy("b.id")
			->orderBy("b.order")
			->get(["b.*"])->map(static fn ($row) => (array) $row)->all();
		if (!empty($data)) {
			$config_id = array_column($data, "id");
			$query = DB::table("product_config_options_sub as a")
				->select("a.*")
				->whereIn("a.config_id", $config_id)
				->orderBy("a.sort_order");
			if (!empty($price_type)) {
				$query->addSelect(array_map(static fn ($column) => "b." . $column, $price_type))
					->leftJoin("pricing as b", static function (JoinClause $join) use ($currency): void {
						$join->on("a.id", "=", "b.relid")
							->where("b.type", "configoptions")
							->where("b.currency", $currency);
					});
			}
			$sub = $query->get()->map(static fn ($row) => (array) $row)->all();
			foreach ($data as $k => $v) {
				foreach ($sub as $kk => $vv) {
					if ($v["id"] == $vv["config_id"]) {
						$data[$k]["sub"][$vv["id"]] = ["option_name" => $vv["option_name"], "price_setup" => $vv[$price_type[1] ?? ""] ?? null, "price_cycle" => $vv[$price_type[0] ?? ""] ?? null, "qty_minimum" => $vv["qty_minimum"], "qty_maximum" => $vv["qty_maximum"], "hidden" => $v["hidden"]];
					}
				}
			}
		} else {
			$data = [];
		}
		return $data;
	}
	public function getProductCycle($pid, $currency_id, $hid = "", $billingcycle = "", $amount = "", $uid = "", $billingcycle1 = "", $amounts1 = 0, $flag = "", $upgrade = 0, ?array $preloaded = null)
	{
		$product_info = $preloaded["product"] ?? (array) DB::table("products")->where("id", $pid)->first();
		$pricing = $preloaded["pricing"] ?? (array) DB::table("pricing")->where("type", "product")->where("currency", $currency_id)->where("relid", $pid)->first();
		$pay_type = json_decode($product_info["pay_type"] ?? "", true);
		if (!$product_info || !is_array($pay_type) || !is_string($pay_type["pay_type"] ?? null)
			|| ($pay_type["pay_type"] !== "recurring" && !array_key_exists($pay_type["pay_type"], (array) config("billing_cycle")))) {
			return [];
		}
		$cycle = config("billing_cycle");
		$price_type = config("price_type");
		$cycle_filter = [];
		$renew_logic = $preloaded["renewal"] ?? new \App\Services\Logic\Renew();
		$quote = static function ($hostId, $cycle, $type, $flags) use ($renew_logic, $product_info, $pricing, $preloaded) {
			if ($cycle !== "free" && $renew_logic->pricingInput((int) $hostId) === null) {
				$renew_logic->preparePricingInput((int) $hostId, ["product" => $product_info, "pricing" => $pricing]
					+ array_intersect_key($preloaded ?? [], ["currency" => true]));
			}
			return $renew_logic->calculatedPrice($hostId, $cycle, $type, $flags);
		};
		$currentCycle = $billingcycle1 ?: $billingcycle;
		if (empty($amounts1)) {
			$amounts1 = bcsub(0, 0, 2);
		}
		foreach (array_keys($cycle) as $v) {
			if ($v != "ontrial" && $v != "free") {
				if (!self::hasCyclePricing($pricing, $v) || ($hid === "" && BillingCycleTiming::forProduct($pay_type, $v) === null)) {
					continue;
				}
				if ($hid && $v !== $currentCycle && !self::isPurchaseCycleAvailable($pay_type, $pricing, $v)) {
					continue;
				}
				$cycle_cmp = [];
				if (!isset($pricing[$v]) || $pricing[$v] < 0
					|| ($pay_type["pay_type"] != $v && !($pay_type["pay_type"] == "recurring" && $v != "onetime" && $v != "free"))) {
					continue;
				}
				$cycle_cmp["setup_fee"] = $pricing[$price_type[$v][1]];
				$cycle_cmp["price"] = $pricing[$price_type[$v][0]];
				$cycle_cmp["billingcycle"] = $v;
				$cycle_cmp["billingcycle_zh"] = $cycle[$v];
				if ($hid) {
					if ($billingcycle != $v) {
						if (!empty($billingcycle1)) {
							if ($billingcycle1 == $v) {
								$cycle_cmp["amount"] = $amounts1;
								$cycle_cmp["saleproducts"] = 0.0;
							} else {
								$amount = $quote($hid, $v, 1, $flag);
								$cycle_cmp["amount"] = $amount["price_cycle"];
								$cycle_cmp["saleproducts"] = $amount["price_sale_cycle"];
							}
						} else {
							$amount = $quote($hid, $v, 1, $flag);
							$cycle_cmp["amount"] = $amount["price_cycle"];
							$cycle_cmp["saleproducts"] = $amount["price_sale_cycle"];
						}
					} else {
						if ($billingcycle != $billingcycle1) {
							$amount = $quote($hid, $v, 1, $flag);
							$cycle_cmp["amount"] = $amount["price_cycle"];
							$cycle_cmp["saleproducts"] = $amount["price_sale_cycle"];
						} else {
							$cycle_cmp["amount"] = $amounts1;
							$cycle_cmp["saleproducts"] = 0.0;
						}
					}
				} else {
					$cycle_cmp["amount"] = $amounts1;
					$cycle_cmp["saleproducts"] = 0.0;
				}
				$cycle_filter[] = $cycle_cmp;
			}
		}
		$cycle_cmp = [];
		if ($pay_type["pay_type"] == "free") {
			$cycle_cmp["setup_fee"] = number_format(0, 2);
			$cycle_cmp["price"] = number_format(0, 2);
			$cycle_cmp["billingcycle"] = "free";
			$cycle_cmp["billingcycle_zh"] = $cycle["free"];
			if ($hid) {
				$amount = $quote($hid, "free", 1, $flag);
				$cycle_cmp["amount"] = $amount["price_cycle"];
				$cycle_cmp["saleproducts"] = $amount["price_sale_cycle"];
			} else {
				$cycle_cmp["amount"] = $amounts1;
				$cycle_cmp["saleproducts"] = 0.0;
			}
			$cycle_filter[] = $cycle_cmp;
		}
		if (!$upgrade && self::isPurchaseCycleAvailable($pay_type, $pricing, "ontrial")) {
			$cycle_cmp["setup_fee"] = $pricing["ontrialfee"];
			$cycle_cmp["price"] = $pricing["ontrial"];
			$cycle_cmp["billingcycle"] = "ontrial";
			$cycle_cmp["billingcycle_zh"] = $cycle["ontrial"];
			if ($hid) {
				$amount = $quote($hid, "ontrial", 1, $flag);
				$cycle_cmp["amount"] = $amount["price_cycle"];
				$cycle_cmp["saleproducts"] = $amount["price_sale_cycle"];
			} else {
				$cycle_cmp["amount"] = $amounts1;
				$cycle_cmp["saleproducts"] = 0.0;
			}
			$cycle_filter[] = $cycle_cmp;
		}
		if ($upgrade && !empty($cycle_filter)) {
			$currencyid = getDefaultCurrencyId();
			$cart_logic = new \App\Services\Logic\Cart();
			$catalogue = $cart_logic->cataloguePricing([["id" => $pid]], $currencyid, $uid);
			foreach ($cycle_filter as &$v) {
				$rebate_total = $setupfee_total = 0;
				$config_total = $cart_logic->catalogueDefaultConfigPrice($catalogue, $pid, $currencyid, $v["billingcycle"], $rebate_total, $setupfee_total);
				$flag = $catalogue["discounts"][$pid] ?? false;
				$v["price"] = bcadd($v["price"], $v["setup_fee"], 2);
				if ($flag) {
					if ($flag["type"] == 1) {
						$bates = bcdiv($flag["bates"], 100, 2);
						$v["price"] = $v["price"] + $config_total - (1 - $bates) * ($v["price"] + $rebate_total);
					} elseif ($flag["type"] == 2) {
						$bates = $flag["bates"];
						$v["price"] = $v["price"] + $config_total - $bates > 0 ? $v["price"] + $config_total - $bates : 0;
					}
					$v["price"] = round($v["price"], 2);
				} else {
					$v["price"] = bcadd($v["price"], $config_total, 2);
				}
				$v["setup_fee"] = bcadd($v["setup_fee"], $setupfee_total, 2);
			}
		}
		return $cycle_filter;
	}
	private static function hasCyclePricing(array $pricing, string $cycle): bool
	{
		$columns = config("price_type")[$cycle] ?? [];
		return is_array($columns) && isset(config("billing_cycle")[$cycle], $columns[0], $columns[1])
			&& is_numeric($pricing[$columns[0]] ?? null) && $pricing[$columns[0]] >= 0
			&& is_numeric($pricing[$columns[1]] ?? null);
	}

	public static function isPurchaseCycleAvailable(array $payType, array $pricing, string $cycle): bool
	{
		$type = $payType["pay_type"] ?? null;
		if (!is_string($type) || ($type !== "recurring" && !isset(config("billing_cycle")[$type]))) {
			return false;
		}
		if ($cycle === "free") {
			return $type === "free";
		}
		if ($cycle === "ontrial") {
			$conditions = $payType["pay_ontrial_condition"] ?? [];
			if (empty($payType["pay_ontrial_status"]) || (!empty($conditions) && !is_array($conditions))) {
				return false;
			}
		} else {
			$supportsPaidCycle = $cycle === "onetime"
				? $type === "onetime"
				: $type === "recurring" || (BillingCycleTiming::isShort($cycle) && $type === $cycle);
			if (!$supportsPaidCycle) {
				return false;
			}
		}

		if (!self::hasCyclePricing($pricing, $cycle)) {
			return false;
		}
		if (!BillingCycleTiming::isShort($cycle)) {
			return true;
		}
		$timing = BillingCycleTiming::forProduct($payType, $cycle);
		return $timing !== null && getNextTime($cycle, $timing["number"], 0, $timing["unit"]) !== false;
	}
	public function checkProductPrice($pid, $billingcycle, $currency_id, bool $adminOrder = false)
	{
		if ($adminOrder) {
			$cycle = AdminOrderBilling::normalizeCycle($billingcycle);
			$raw = DB::table("products")->where("id", $pid)->value("pay_type");
			$payType = AdminOrderBilling::payType($raw);
			if ($cycle === null || $payType === null) {
				return false;
			}
			$pricing = $cycle === "free" ? [] : AdminOrderBilling::productPricing($pid, $currency_id, $payType);
			return AdminOrderBilling::isCycleAvailable($payType, $pricing, $cycle);
		}
		if (!is_string($billingcycle)) {
			return false;
		}
		$product_info = (array) DB::table("products")->where("id", $pid)->first();
		$pricing = (array) DB::table("pricing")->where("type", "product")->where("currency", $currency_id)->where("relid", $pid)->first();
		$pay_type = json_decode($product_info["pay_type"] ?? "", true);
		return is_array($pay_type) && self::isPurchaseCycleAvailable($pay_type, $pricing, $billingcycle);
	}
	public function syncProductInfo($id, $api_type, $zjmf_finance_api_id, $upstream_pid, $change_to_percent = false, $change_pid = false, $cron = false, $rate = 1, $force = false)
	{
		return (new UpstreamProductSync($this))->syncProductInfo($id, $api_type, $zjmf_finance_api_id, $upstream_pid, $change_to_percent, $change_pid, $cron, $rate, $force);
	}
	public function prepareResourceEditSync(int $supplierId, int $upstreamId, mixed $configuredRate): array
	{
		return (new UpstreamProductSync($this))->prepareResourceEditSync($supplierId, $upstreamId, $configuredRate);
	}
	public function syncProductInfoToResource($id, $api_type, $zjmf_finance_api_id, $upstream_pid, $change_to_percent = false, $change_pid = false, $cron = false, $rate = 1, $force = false, ?array $prepared = null)
	{
		return (new UpstreamProductSync($this))->syncProductInfoToResource($id, $api_type, $zjmf_finance_api_id, $upstream_pid, $change_to_percent, $change_pid, $cron, $rate, $force, $prepared);
	}
	public function handleLingAge($lingAgeArr)
	{
		if (!$lingAgeArr) {
			return null;
		}
		$option_arr = DB::table("product_config_options")->whereIn("id", $lingAgeArr)->where("option_type", 20)->get()->map(static fn ($row) => (array) $row)->all();
		if (!$option_arr) {
			return null;
		}
		$this->handleOptions($option_arr);
		$option_ids = array_column($option_arr, "id");
		$sub_arr = DB::table("product_config_options_sub")->whereIn("config_id", $option_ids)->get()->map(static fn ($row) => (array) $row)->all();
		if (!$sub_arr) {
			return null;
		}
		$this->handleSubs($sub_arr);
	}
	public function handleOptions($option)
	{
		$tree = $this->getTree($option);
		$this->handleOptionLevel($tree, 0, 0, "");
	}
	public function handleSubs($sub)
	{
		$tree = $this->getTree($sub);
		$this->handleSubLevel($tree, 0, 0, "");
	}
	public function handleSubLevel($tree, $linkage_pid = 0, $linkage_top_pid = 0, $linkage_level = "")
	{
		foreach ($tree as $k => $v) {
			$data = ["linkage_pid" => $v["linkage_pid"] == 0 ? 0 : $linkage_pid, "linkage_top_pid" => $linkage_pid == 0 ? 0 : $linkage_top_pid, "linkage_level" => $linkage_level ? $linkage_level . "-" . $v["id"] : "0-" . $v["id"]];
			if ($v["linkage_top_pid"] == 0) {
				$linkage_top_pid = $v["id"];
			}
			DB::table("product_config_options_sub")->where("id", $v["id"])->update($data);
			if ($v["son"]) {
				$this->handleSubLevel($v["son"], $v["id"], $linkage_top_pid, $data["linkage_level"]);
			}
		}
		return null;
	}
	public function handleOptionLevel($tree, $linkage_pid = 0, $linkage_top_pid = 0, $linkage_level = "")
	{
		foreach ($tree as $k => $v) {
			$data = ["linkage_pid" => $v["linkage_pid"] == 0 ? 0 : $linkage_pid, "linkage_top_pid" => $linkage_pid == 0 ? 0 : $linkage_top_pid, "linkage_level" => $linkage_level ? $linkage_level . "-" . $v["id"] : "0-" . $v["id"]];
			if ($v["linkage_top_pid"] == 0) {
				$linkage_top_pid = $v["id"];
			}
			DB::table("product_config_options")->where("id", $v["id"])->update($data);
			if ($v["son"]) {
				$this->handleOptionLevel($v["son"], $v["id"], $linkage_top_pid, $data["linkage_level"]);
			}
		}
		return null;
	}
	public function setLinkAge($value = "upstream")
	{
		$this->linkAge = $value;
		return $this;
	}
	private function getTree($data, $son = "son")
	{
		if (empty($data)) {
			return [];
		}
		if ($this->linkAge == "upstream") {
			$_data = array_column($data, null, "upstream_id");
		}
		if ($this->linkAge == "copy") {
			$_data = array_column($data, null, "copy_id");
		}
		$result = [];
		foreach ($_data as $key => $val) {
			if (isset($_data[$val["linkage_pid"]])) {
				$_data[$val["linkage_pid"]][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}
}
