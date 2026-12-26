<?php

namespace App\Services\Renewals;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\BillingCycleTiming;
use App\Services\Pricing\PriceDecimal;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class RenewalQuote
{
    public function __construct(private readonly RenewalContext $context) {}

    public function manualPrice(array $host, string $cycle, ?string $custom = null): array
    {
        $id = (int) $host['id'];
        if ($host['api_type'] === 'resource') {
            return $this->context->renewal->resourceBatchPrice($id, $cycle, (int) $host['flag']);
        }
        if ($custom === null && $cycle !== $host['billingcycle']) {
            return $this->context->renewal->calculatedPrice($id, $cycle, 1, $host['flag']);
        }
        return ['price_cycle' => $custom ?? $host['amount'], 'price_sale_cycle' => '0.00'];
    }

	public function resourceBatchPrice(int $hostId, string $cycle, int $flag): array
	{
		$price = $this->context->renewal->calculatedPrice($hostId, $cycle, 1, $flag);
		$amount = $price["price_cycle"] ?? $price;

		return [
			"price_cycle" => $amount < 0 ? 0 : $amount,
			"price_sale_cycle" => "0.00",
		];
	}
	public function renewalEndTime(array $host, string $cycle): ?int
	{
		if (!isset(config("billing_cycle", [])[$cycle])) {
			return null;
		}
		if ($cycle === "free") {
			return 0;
		}
		$payType = json_decode((string) ($host["pay_type"] ?? ""), true);
		if (!is_array($payType)) {
			return null;
		}
		if ($cycle === "onetime") {
			return $this->context->time();
		}
		$timing = BillingCycleTiming::forProduct($payType, $cycle);
		if ($timing === null) {
			return null;
		}
		$start = (int) $host["nextduedate"];
		$end = $this->context->getNextTime($cycle, $timing["number"], $start, $timing["unit"]);
		return is_int($end) && $end > $start ? $end : null;
	}
	public function previewCyclePrice(array $host, mixed $requested, array $options, int $hostId, int $currencyId): ?array
	{
		$current = $host["billingcycle"];
		$requested = $requested ?? "";
		$target = $requested === "" ? $current : $requested;
		if ($requested === "" && $current === "ontrial") {
			$target = $options[0]["billingcycle"] ?? null;
		}
		if (!is_string($target) || !isset(config("billing_cycle", [])[$target])
			|| $this->context->renewal->renewalEndTime($host, $target) === null) {
			return null;
		}
		if ($target !== $current) {
			if ($target === "ontrial"
				|| !(new \app\common\model\ProductModel())->checkProductPrice($host["productid"], $target, $currencyId)) {
				return null;
			}
        }
        if ($this->isResourceHost($hostId)) {
            $prices = $this->resourceBatchPrice($hostId, $target, (int) $host['flag']);
            $host['amount'] = $prices['price_cycle'];
            $host['saleproducts'] = $prices['price_sale_cycle'];
        } elseif ($target !== $current) {
            $prices = $this->context->renewal->calculatedPrice($hostId, $target, 1, $host['flag']);
            $host['amount'] = $prices['price_cycle'];
            $host['saleproducts'] = $prices['price_sale_cycle'];
        } else {
            $host['saleproducts'] = 0;
        }
		$host["flags"] = $host["flag"];
		$host["billingcycle"] = $target;
		$host["billingcycle_zh"] = config("billing_cycle")[$target];
		unset($host["pay_type"]);
		return $host;
	}
    public function previewResourceCycles(array $options, int $hostId, int $flag): array
    {
        if ($options && $this->isResourceHost($hostId)) {
            foreach ($options as &$option) {
                $price = $this->resourceBatchPrice($hostId, $option['billingcycle'], $flag);
                $option['amount'] = $price['price_cycle'];
                $option['saleproducts'] = $price['price_sale_cycle'];
            }
        }

        return $options;
    }

    private function isResourceHost(int $hostId): bool
    {
        $input = $this->context->renewal->pricingInput($hostId);
        if ($input === null) {
            if ((HostUpstreamBinding::forHost($hostId)['api_type'] ?? null) !== 'resource') {
                return false;
            }
            $this->context->renewal->preparePricingInput($hostId);
            return true;
        }

        return HostUpstreamBinding::apply($input['host'] + ['binding_api_type' => ''], $input['product'])['api_type'] === 'resource';
    }

	public function calculatedPrice($hostid, $compute_cycle = "", $type = 0, $flags = 1)
	{
		$zeroQuote = ["price_cycle" => "0.00", "price_sale_cycle" => "0.00"];
		$itself_price = is_string($compute_cycle) ? (config("price_type", [])[$compute_cycle][0] ?? null) : null;
		if ($itself_price === null) {
			return $type == 1 ? $zeroQuote : ($compute_cycle === "free" ? 0.0 : 0);
		}
		$input = $this->context->renewal->pricingInput((int) $hostid) ?? $this->basePricingInput((int) $hostid);
		$host_data = $input["host"];
		if (!$host_data) {
			return $type == 1 ? $zeroQuote : 0;
		}
		$uid = $host_data["uid"];
		$currency = $input["currency"];
		$currencyid = $currency["id"] ?? null;
		if ($currencyid === null) {
			return $type == 1 ? $zeroQuote : 0;
		}
		$pid = $host_data["productid"];
		$billingcycle = $compute_cycle;
		$price_cycle = 0.0;
		$product_pricing = $input["pricing"];
		if (($product_pricing[$billingcycle] ?? 0) < 0) {
			return $type == 1 ? $zeroQuote : $price_cycle;
		}
		if (($product_pricing[$itself_price] ?? 0) > 0) {
			$price_cycle += $product_pricing[$itself_price];
		}
		if (!array_key_exists("options", $input)) {
			$input += $this->configurationPricingInput($host_data, (int) $currencyid);
		}
		$price_sale_cycle = 0.0;
		$bates = 0;
		if ($flags == 0 && $type == 1) {
			$flag = false;
		} else {
			$flag = array_key_exists("discount", $input) ? $input["discount"]
				: $this->context->getSaleProductUser($host_data["productid"], $host_data["uid"]);
			if ($flag && $flag["type"] == 1) {
				$bates = 1 - $flag["bates"] / 100;
				$price_sale_cycle += bcmul($price_cycle, $bates, 2);
				$price_cycle = sprintf("%.2f", bcsub($price_cycle, bcmul($price_cycle, $bates, 2), 2));
			}
		}
		foreach ($input["groups"] as $ckey => $configgroup) {
			if (!empty($configgroup)) {
				$gid = $configgroup["id"];
				$options = $input["options"][$gid] ?? [];
				foreach ($options as $okey => $option) {
					$cid = $option["id"];
					$option_type = $option["option_type"];
					$user_config_data = $input["selections"][$cid] ?? null;
					if (empty($user_config_data)) {
						continue;
					}
					$qty = $user_config_data["qty"];
					$optionid = $user_config_data["optionid"];
					$config_pricing = $input["option_prices"][$optionid] ?? null;
					$unitPrice = $config_pricing[$itself_price] ?? 0;
					if ($unitPrice < 0) {
						continue;
					}
					if ($flag && $flag["type"] == 1 && $option["is_discount"] == 1) {
						if ($this->context->judgeQuantity($option_type)) {
							if ($this->context->judgeQuantityStage($option_type)) {
								$sum = $this->context->quantityStagePrice($option["id"], $currency, $qty, $billingcycle, 0, 0, $input["stage_prices"][$cid] ?? []);
								$price_sale_cycle += bcmul($sum[0], $bates, 2);
								$sum[0] = bcsub($sum[0], bcmul($sum[0], $bates, 2), 2);
								$price_cycle += $sum[0];
							} else {
								$s = $unitPrice * $qty;
								$price_sale_cycle += bcmul($s, $bates, 2);
								$s = bcsub($s, bcmul($s, $bates, 2), 2);
								$price_cycle += $s;
							}
						} else {
							$s = $unitPrice;
							$price_sale_cycle += bcmul($s, $bates, 2);
							$s = bcsub($s, bcmul($s, $bates, 2), 2);
							$price_cycle += $s;
						}
					} else {
						if ($this->context->judgeQuantity($option_type)) {
							if ($this->context->judgeQuantityStage($option_type)) {
								$sum = $this->context->quantityStagePrice($option["id"], $currency, $qty, $billingcycle, 0, 0, $input["stage_prices"][$cid] ?? []);
								$price_cycle += $sum[0];
							} else {
								$price_cycle += $unitPrice * $qty;
							}
						} else {
							$price_cycle += $unitPrice;
						}
					}
				}
			}
		}
		$product = array_replace($input["product"], HostUpstreamBinding::apply($host_data + ["binding_api_type" => ""], $input["product"]));
		if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
			$price_cycle = bcmul($price_cycle, $product["upstream_price_value"], 2) / 100;
		}
		if ($product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$percent_value = $this->context->resourceUserGradePercent($uid, $pid);
			$price_cycle = bcmul($price_cycle, $percent_value / 100, 2);
		}
        if ($flag && $flag['type'] != 1) {
            $price_sale_cycle = PriceDecimal::clamp($flag['bates'], bcadd((string) $price_cycle, '0', 2));
            $price_cycle = bcsub($price_cycle, $price_sale_cycle, 2);
        }
		$price_cycle = sprintf("%.2f", $price_cycle);
		$price_sale_cycle = sprintf("%.2f", $price_sale_cycle);
		if ($type == 1) {
			return ["price_cycle" => $price_cycle, "price_sale_cycle" => $price_sale_cycle];
		} else {
			return $price_cycle >= 0 ? $price_cycle : 0;
		}
	}
	public function unchangePrice($hid, $billingcycle, $currency_id)
	{
		if ($billingcycle === "free") {
			return 0;
		}
		$priceColumn = is_string($billingcycle) ? (config("price_type", [])[$billingcycle][0] ?? null) : null;
		if ($priceColumn === null) {
			return -1;
		}
		$input = $this->context->renewal->pricingInput((int) $hid);
		if ($input !== null && (int) ($input["currency"]["id"] ?? 0) === (int) $currency_id) {
			return intval($input["pricing"][$priceColumn] ?? null);
		}
		$pid = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("productid");
		$price = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("currency", $currency_id)->where("relid", $pid)->value($priceColumn);
		return intval($price);
	}

	public function preparePricingInput(int $hostId, array $known = []): array
	{
		$input = $this->basePricingInput($hostId, $known);
		if ($input["host"] && isset($input["currency"]["id"])) {
			$input += $this->configurationPricingInput($input["host"], (int) $input["currency"]["id"]);
			$input["discount"] = $this->context->getSaleProductUser($input["host"]["productid"], $input["host"]["uid"]);
		}
		return $input;
	}

	public function prepareBatchPricingInput(array $hosts, array $currency): array
	{
		if (!$hosts || !isset($currency["id"])) {
			return [];
		}
		$uid = (int) reset($hosts)["uid"];
		$hostRows = DB::table("host")->where("uid", $uid)->whereIntegerInRaw("id", array_column($hosts, "id"))
			->get()->map(static fn ($row) => (array) $row)->keyBy("id")->all();
		$productIds = array_unique(array_column($hostRows, "productid"));
		$products = DB::table("products")->whereIntegerInRaw("id", $productIds)
			->get()->map(static fn ($row) => (array) $row)->keyBy("id")->all();
		$pricing = [];
		foreach (DB::table("pricing")->where("type", "product")->where("currency", $currency["id"])
			->whereIntegerInRaw("relid", $productIds)->get() as $row) {
			$pricing[$row->relid] ??= (array) $row;
		}
		$groups = DB::table("product_config_links as l")->join("product_config_groups as g", "g.id", "=", "l.gid")
			->whereIntegerInRaw("l.pid", $productIds)->get(["l.pid", "g.id", "g.name", "g.description"]);
		$byProduct = [];
		foreach ($groups as $row) {
			$row = (array) $row;
			$productId = $row["pid"];
			unset($row["pid"]);
			$byProduct[$productId][] = $row;
		}
		$options = $groups->isEmpty() ? collect() : DB::table("product_config_options")->where("hidden", 0)
			->whereIntegerInRaw("gid", $groups->pluck("id")->unique()->all())->get();
		$byGroup = $stageIds = [];
		foreach ($options as $option) {
			$byGroup[$option->gid][] = (array) $option;
			if ($this->context->judgeQuantityStage($option->option_type)) {
				$stageIds[] = $option->id;
			}
		}
		$selections = $optionPrices = $stages = [];
		if ($options->isNotEmpty()) {
			$rows = DB::table("host_config_options")->whereIntegerInRaw("relid", array_keys($hostRows))
				->whereIntegerInRaw("configid", $options->pluck("id")->all())->get();
			foreach ($rows as $row) {
				$selections[$row->relid][$row->configid] ??= (array) $row;
			}
			if ($rows->isNotEmpty()) {
				foreach (DB::table("pricing")->where("type", "configoptions")->where("currency", $currency["id"])
					->whereIntegerInRaw("relid", $rows->pluck("optionid")->unique()->all())->get() as $row) {
					$optionPrices[$row->relid] ??= (array) $row;
				}
			}
		}
		if ($stageIds) {
			$rows = DB::table("product_config_options_sub as a")->leftJoin("pricing as b", "a.id", "=", "b.relid")
				->where("b.type", "configoptions")->where("b.currency", $currency["id"])->whereIntegerInRaw("a.config_id", $stageIds)
				->get(["a.qty_minimum", "a.qty_maximum", "b.*", "a.config_id as stage_config_id"]);
			foreach ($rows as $row) {
				$stages[$row->stage_config_id][] = (array) $row;
			}
		}
		$discounts = [];
		$rows = DB::table("user_product_bates as a")->leftJoin("user_products as b", "a.products", "=", "b.gid")
			->leftJoin("clients as c", "a.user", "=", "c.groupid")->where("c.id", $uid)->whereIntegerInRaw("b.pid", $productIds)
			->get(["b.pid", "a.type", "a.bates"]);
		foreach ($rows as $row) {
			$discounts[$row->pid] ??= ["type" => $row->type, "bates" => $row->bates];
		}
		$inputs = [];
		foreach ($hostRows as $hostId => $host) {
			$productId = $host["productid"];
			$inputs[$hostId] = ["host" => $host, "currency" => $currency, "product" => $products[$productId] ?? [],
				"pricing" => $pricing[$productId] ?? [], "groups" => $byProduct[$productId] ?? [], "options" => $byGroup,
				"selections" => $selections[$hostId] ?? [], "option_prices" => $optionPrices, "stage_prices" => $stages,
				"discount" => $discounts[$productId] ?? false];
		}
		return $inputs;
	}

	private function basePricingInput(int $hostId, array $known = []): array
	{
		$host = ThinkDbBridge::name("host")->where("id", $hostId)->find();
		$input = ["host" => $host, "currency" => null, "pricing" => [], "product" => []];
		if (!$host) {
			return $input;
		}
		$input["currency"] = $known["currency"] ?? $this->context->getUserCurrency($host["uid"]);
		$currencyId = $input["currency"]["id"] ?? null;
		if ($currencyId === null) {
			return $input;
		}
		$input["product"] = (int) ($known["product"]["id"] ?? 0) === (int) $host["productid"] ? $known["product"]
			: (ThinkDbBridge::name("products")->where("id", $host["productid"])->find() ?? []);
		$pricing = $known["pricing"] ?? [];
		$input["pricing"] = (int) ($pricing["relid"] ?? 0) === (int) $host["productid"] && (int) ($pricing["currency"] ?? 0) === (int) $currencyId
			? $pricing : (ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $host["productid"])->where("currency", $currencyId)->find() ?? []);
		return $input;
	}

	private function configurationPricingInput(array $host, int $currencyId): array
	{
		$groups = ThinkDbBridge::name("products")->alias("p")->field("pcg.id,pcg.name,pcg.description")
			->join("product_config_links pcl", "pcl.pid = p.id")->join("product_config_groups pcg", "pcg.id = pcl.gid")
			->where("p.id", $host["productid"])->select()->toArray();
		$options = $groups ? ThinkDbBridge::name("product_config_options")->whereIn("gid", array_column($groups, "id"))
			->where("hidden", 0)->select()->toArray() : [];
		$byGroup = $stageIds = [];
		foreach ($options as $option) {
			$byGroup[$option["gid"]][] = $option;
			if ($this->context->judgeQuantityStage($option["option_type"])) {
				$stageIds[] = $option["id"];
			}
		}
		$selections = $prices = $stages = [];
		if ($options) {
			$rows = ThinkDbBridge::name("host_config_options")->where("relid", $host["id"])
				->whereIn("configid", array_column($options, "id"))->select()->toArray();
			foreach ($rows as $row) {
				$selections[$row["configid"]] ??= $row;
			}
			if ($selections) {
				$rows = ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("currency", $currencyId)
					->whereIn("relid", array_column($selections, "optionid"))->select()->toArray();
				foreach ($rows as $row) {
					$prices[$row["relid"]] ??= $row;
				}
			}
		}
		if ($stageIds) {
			$rows = ThinkDbBridge::name("product_config_options_sub")->alias("a")->leftJoin("pricing b", "a.id = b.relid")
				->field("a.qty_minimum,a.qty_maximum,b.*,a.config_id as stage_config_id")->where("b.type", "configoptions")
				->where("b.currency", $currencyId)->whereIn("a.config_id", $stageIds)->select()->toArray();
			foreach ($rows as $row) {
				$stages[$row["stage_config_id"]][] = $row;
			}
		}
		return ["groups" => $groups, "options" => $byGroup, "selections" => $selections, "option_prices" => $prices, "stage_prices" => $stages];
	}
}
