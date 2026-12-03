<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminProductEditor
{
	public function __construct(
		private readonly ProductEditWriter $writer,
		private readonly AdminProductWriter $administration,
		private readonly Product $products,
	) {
	}

	public function save(array $param, array $lang, bool $resource = false): array
	{
		try {
			$id = (int) $param["id"];
			$product = self::row(DB::table("products")->where("id", $id));
			if (!$product) {
				throw new ProductEditException(lang("ID_ERROR"), 406);
			}
			$resource = $resource || (int) ($product["resource_pid"] ?? 0) > 0;
			$supplier = ProductEditSupplier::resolve($param, $resource);
			$type = $supplier["api_type"];
			$edit = ProductEditFields::prepare($param, $product, $supplier["check_local_server"]);
			$fields = $edit["fields"];
			$description = $edit["description"];
			$fields["api_type"] = $type;
			$fields["location_version"] = $product["location_version"] + 1;
			$fields["upper_reaches_id"] = $supplier["upper_reaches_id"];

			if ($type === "zjmf_api") {
				$fields["upstream_pid"] = (int) ($param["upstream_pid"] ?? 0);
				if (!(int) $fields["server_group"] || !$fields["upstream_pid"]) {
					throw new ProductEditException(lang("缺少接口ID或上游产品ID"), 400);
				}
				$fields["upstream_price_type"] = $param["upstream_price_type"] ?? "percent";
				if (!in_array($fields["upstream_price_type"], ["percent", "custom"], true)) {
					throw new ProductEditException(lang("产品价格方案只能为百分比或自定义"), 400);
				}
			} else {
				$fields["upstream_version"] = 0;
				$fields["upstream_pid"] = 0;
				$fields["zjmf_api_id"] = $type === "whmcs" ? (int) $fields["server_group"] : 0;
			}
			if (!$resource || $type === "zjmf_api") {
				$fields["upstream_price_value"] = (float) ($param["upstream_price_value"] ?? 120);
			}

			$writer = $this->writer;
			$autoCreateOptions = $edit["auto_create_config_options"];
			if ($resource) {
				$this->writeResourceProduct($writer, $product, $fields, $param, $description, $autoCreateOptions, $lang);
			} elseif ($type === "zjmf_api") {
				$this->writeOrdinaryUpstreamProduct($writer, $product, $fields, $param);
			} else {
				$description .= $this->writeOrdinaryLocalProduct($writer, $id, $fields, $param, $autoCreateOptions, $lang["Aff_admin_productaffiAdd"]);
			}
		} catch (ProductEditException $e) {
			throw $e->navigation && $resource ? new ProductEditException($e->getMessage(), $e->getCode(), previous: $e) : $e;
		} catch (\Throwable $e) {
			if ($resource && $e instanceof \Exception) {
				throw new ProductEditException($e->getMessage(), 400, previous: $e);
			}
			report($e);
			throw new ProductEditException(lang("UPDATE FAIL"), $resource ? 400 : 406, previous: $e);
		}

		return ["id" => $id, "resource" => $resource, "description" => $description];
	}

	private function writeOrdinaryLocalProduct(ProductEditWriter $writer, int $id, array $fields, array $param, int $autoCreateOptions, string $logFormat): string
	{
		return DB::transaction(function () use ($writer, $id, $fields, $param, $autoCreateOptions, $logFormat) {
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $fields);
			if ($fields["api_type"] === "whmcs") {
				$writer->saveWhmcsHostId($id);
			}
			$writer->savePrices($id, $param["currency"] ?? []);
			$writer->saveUpgradePackages($id, $param["upgradepackages"] ?? null);
			$description = $writer->saveLocalConfiguration($id, $param, $fields["config_option1"], $autoCreateOptions);
			$description .= $writer->saveAffiliateSettings($id, $param, $fields["name"], $logFormat);
			return $description;
		});
	}

	private function writeOrdinaryUpstreamProduct(ProductEditWriter $writer, array $product, array $fields, array $param): void
	{
		$id = (int) $product["id"];
		$options = [
			"pid" => $id, "zjmf_finance_api_id" => (int) $fields["server_group"], "upstream_pid" => $fields["upstream_pid"],
			"upstream_price_type" => $fields["upstream_price_type"], "upstream_price_value" => $fields["upstream_price_value"],
		];
		if (!empty($param["rate"])) {
			$options["rate"] = (float) $param["rate"];
		}
		$productLogic = $this->products;
		$prepared = $productLogic->prepareAdminEditSync($product, $options);
		if ($prepared["status"] != 200) {
			throw new ProductEditException($prepared["msg"], (int) $prepared["status"]);
		}

		DB::transaction(function () use ($writer, $id, $param, $product, $productLogic, $fields, $options, $prepared) {
			$baseFields = $fields;
			unset($baseFields["upstream_pid"], $baseFields["upstream_price_type"]);
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $baseFields);
			$result = $productLogic->applyAdminEditSync(array_replace($product, $baseFields), $options, $prepared);
			if ($result["status"] != 200) {
				throw new ProductEditException($result["msg"], (int) $result["status"]);
			}

			$payType = json_decode((string) DB::table("products")->where("id", $id)->value("pay_type"), true) ?? [];
			$payType["clientscount_rule"] = (int) ($param["clientscount_rule"] ?? 0);
			$writer->saveProduct($id, [
				"name" => $fields["name"], "gid" => $fields["gid"], "description" => $fields["description"],
				"is_truename" => (int) $fields["is_truename"], "is_bind_phone" => (int) $fields["is_bind_phone"],
				"stock_control" => 0, "qty" => 0, "pay_type" => json_encode($payType),
				"upstream_pid" => $options["upstream_pid"], "zjmf_api_id" => $options["zjmf_finance_api_id"],
				"upstream_price_type" => $options["upstream_price_type"], "upstream_price_value" => $options["upstream_price_value"],
			]);
			if ($options["upstream_price_type"] === "custom") {
				$writer->savePrices($id, UpstreamProductPricing::limitCustomCycles(
					$param["currency"] ?? [], $prepared["detail"]["product_pricings"], $prepared["upstreamCurrency"]
				));
			}
		});
	}

	private function writeResourceProduct(ProductEditWriter $writer, array $product, array $fields, array $param, string $description, int $autoCreateOptions, array $lang): void
	{
		$id = (int) $product["id"];
		$local = $fields["api_type"] !== "zjmf_api";
		$supplierId = (int) $fields["server_group"];
		$prepared = $productModel = null;
		$changeSupplier = $rebuildPercent = false;
		$firstSync = (int) $product["upstream_version"] === 0;
		if (!$local) {
			$productModel = new \app\common\model\ProductModel();
			$changeSupplier = (int) $product["zjmf_api_id"] !== $supplierId || (int) $product["upstream_pid"] !== $fields["upstream_pid"];
			$rate = !empty($param["rate"]) ? (float) $param["rate"] : ($changeSupplier ? 0 : (float) $product["rate"]);
			$prepared = $productModel->prepareResourceEditSync($supplierId, $fields["upstream_pid"], $rate);
			if ($prepared["status"] != 200) {
				throw new ProductEditException(lang("同步信息失败,请检查接口是否可用"), 400);
			}
			$fields["rate"] = $prepared["rate"];
			$rebuildPercent = $fields["upstream_price_type"] === "percent"
				&& ($product["upstream_price_type"] !== "percent"
					|| (float) $product["upstream_price_value"] !== $fields["upstream_price_value"]
					|| round((float) $product["rate"], 2) !== round($fields["rate"], 2));
			if (!$firstSync) {
				$fields = $this->applyResourceProductRules($fields, $prepared["data"]["products"], $param["pay_ontrial_condition"] ?? []);
			}
		}

		DB::transaction(function () use (
			$writer, $id, $param, $fields, $description, $autoCreateOptions, $local,
			$supplierId, $prepared, $productModel, $changeSupplier, $rebuildPercent, $firstSync, $lang
		) {
			$this->saveEditNavigation($param, $id);
			$writer->saveProduct($id, $fields);
			$description .= $writer->saveAffiliateSettings($id, $param, $fields["name"], $lang["Aff_admin_productaffiAdd"]);
			if ($prepared !== null && ($changeSupplier || $rebuildPercent || $firstSync)) {
				$result = $productModel->syncProductInfoToResource(
					$id, $fields["api_type"], $supplierId, $fields["upstream_pid"], $rebuildPercent,
					$changeSupplier, false, $fields["rate"], $firstSync, $prepared
				);
				if ($result["status"] != 200) {
					throw new ProductEditException($result["msg"], 400);
				}
			}
			if ($local || $fields["upstream_price_type"] === "custom") {
				$prices = $param["currency"] ?? [];
				if ($prepared !== null) {
					$prices = UpstreamProductPricing::limitCustomCycles(
						$prices, $prepared["data"]["product_pricings"], $prepared["upstreamCurrency"]
					);
				}
				$writer->savePrices($id, $prices);
			}
			$writer->saveUpgradePackages($id, $param["upgradepackages"] ?? null);
			if ($local) {
				$description .= $writer->saveLocalConfiguration($id, $param, $fields["config_option1"], $autoCreateOptions);
			}
			active_log(sprintf($lang["Product_admin_edit"], $id, $description ?: "什么都没修改"));
			$this->syncProductEditHook($id);
		});
	}

	private function syncProductEditHook(int $id): void
	{
		foreach (hook("product_edit", ["pid" => $id]) as $result) {
			if (!is_array($result) || empty($result["is_resource"]) || in_array($result["status"] ?? null, [200, "200"], true)) {
				continue;
			}
			$message = $result["msg"] ?? null;
			$reason = is_string($message) && $message !== "" ? $message : "资源池未返回有效的状态";
			throw new ProductEditException("商品同步至资源池失败,失败原因:" . $reason, 400);
		}
	}

	private function saveEditNavigation(array $param, int $id): void
	{
		try {
			$result = $this->administration->setProToNav($param, $id);
		} catch (\Throwable $e) {
			throw new ProductEditException($e->getMessage(), 400, navigation: true, previous: $e);
		}

		if (is_array($result)) {
			throw new ProductEditException($result[0] ?? "前台导航保存失败！", 400, navigation: true);
		}
	}

	private function applyResourceProductRules(array $fields, array $upstream, array $trialConditions): array
	{
		if (($upstream["allow_qty"] ?? null) == 0) {
			$fields["allow_qty"] = 0;
		}
		foreach (["stock_control", "qty", "password", "auto_terminate_days", "config_options_upgrade",
			"down_configoption_refund", "retired", "is_featured"] as $key) {
			if (isset($upstream[$key])) {
				$fields[$key] = $upstream[$key];
			}
		}

		$payType = json_decode((string) ($upstream["pay_type"] ?? ""), true);
		$upstreamConditions = $payType["pay_ontrial_condition"] ?? [];
		if (!is_array($upstreamConditions)) {
			throw new ProductEditException("上游商品的试用条件无效", 400);
		}
		if (array_diff($upstreamConditions, $trialConditions)) {
			if (in_array($payType["pay_type"] ?? null, ["day", "hour"], true)) {
				$payType["pay_type"] = "recurring";
			}
			$fields["pay_type"] = json_encode($payType);
		}
		return $fields;
	}

	private static function row(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}
}
