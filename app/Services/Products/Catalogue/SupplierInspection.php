<?php

namespace App\Services\Products\Catalogue;


final class SupplierInspection
{
    public function __construct(private readonly ProductContext $context) {}

	public function getCurrencyRateCache()
	{
		$currency_arr = $this->context->tp_cache("shd_cron_currency_rate");
		$currency_arr = json_decode($currency_arr ?? '', true);
		if (empty($currency_arr)) {
			$currency_arr = $this->context->getRate("json");
			$this->context->tp_cache("shd_cron_currency_rate", json_encode($currency_arr), 86400);
		}
		return $currency_arr;
	}
	public function prepareAdminEditSync(array $product, array $param): array
	{
		$supplierId = (int) $param["zjmf_finance_api_id"];
		$upstreamId = (int) $param["upstream_pid"];
		$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $supplierId)->find();
		if (!$api) {
			return ["status" => 400, "msg" => $this->context->lang("接口不存在")];
		}

		$unavailable = ["status" => 400, "msg" => "【" . $api["name"] . "】无法链接,本地数据可能与上游数据不一致!"];
		$timeout = (float) ($param["timeout"] ?? 30);
		$response = $this->context->getZjmfUpstreamProductsInfo($supplierId, [$upstreamId], $timeout);
		if ((int) ($response["status"] ?? 0) !== 200) {
			return $unavailable;
		}
		$row = $response["data"]["info"][0] ?? null;
		$info = FinanceProductDetail::normalizeInfo($row, $upstreamId);
		if ($info === null) {
			$reason = $row === null ? "未返回上游商品#{$upstreamId}" : "上游商品#{$upstreamId}编号、版本或库存数据无效";
			return ["status" => 400, "msg" => "同步失败,供应商【" . $api["name"] . "】" . $reason];
		}

		$upstreamCurrency = $response["data"]["currency"] ?? null;
		if (!is_string($upstreamCurrency) || trim($upstreamCurrency) === "") {
			return $unavailable;
		}
		$rate = $this->context->product->rateForUpstreamCurrency($param["rate"] ?? 0, $upstreamCurrency);
		if ($rate === null) {
			return ["status" => 400, "msg" => $this->context->lang("上游币种汇率不可用")];
		}
		$rebuild = (int) $product["zjmf_api_id"] !== $supplierId
			|| (int) $product["upstream_pid"] !== $upstreamId
			|| (int) $product["upstream_version"] !== (int) $info["location_version"]
			|| $product["upstream_price_type"] !== $param["upstream_price_type"]
			|| round((float) $product["rate"], 2) !== round($rate, 2);

		$detail = null;
		if ($rebuild || FinanceProductDetail::loosensLimit($product, $info) || $param["upstream_price_type"] === "custom") {
			$response = $this->context->getZjmfUpstreamProductsDetail($supplierId, [$upstreamId], $timeout);
			if ((int) ($response["status"] ?? 0) !== 200) {
				return $unavailable;
			}
			$detail = FinanceProductDetail::prepare($response["data"]["detail"][$upstreamId] ?? null, $info, $upstreamCurrency);
			if ($detail === null) {
				return ["status" => 400, "msg" => "上游商品明细不完整或版本不一致，已停止同步"];
			}
			$info["stock_control"] = $detail["stock_control"];
			$info["qty"] = $detail["qty"];
		}

		return ["status" => 200, "msg" => "同步数据成功"] + compact("info", "detail", "rate", "rebuild", "upstreamCurrency");
	}
	public function rateForUpstreamCurrency(mixed $configuredRate, string $upstreamCurrency): ?float
	{
		if (is_numeric($configuredRate) && (float) $configuredRate > 0) {
			return (float) $configuredRate;
		}
		$localCurrency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("code");
		if ($upstreamCurrency === "" || $upstreamCurrency === $localCurrency) {
			return 1.0;
		}
		$rates = $this->context->product->getCurrencyRateCache();
		$localRate = $rates[$localCurrency] ?? null;
		$upstreamRate = $rates[$upstreamCurrency] ?? null;
		if (!is_numeric($localRate) || !is_numeric($upstreamRate) || $localRate <= 0 || $upstreamRate <= 0) {
			return null;
		}

		return (float) $localRate / (float) $upstreamRate;
	}
	public static function validUpstreamData(mixed $product, array $data): bool
	{
		if (!is_array($product) || !isset($product["location_version"]) || !is_string($product["pay_type"] ?? null)) {
			return false;
		}
		$payType = json_decode($product["pay_type"], true);
		if (!isset($payType["pay_type"])) {
			return false;
		}
		foreach (["product_pricings", "customfields", "config_groups", "advanced"] as $key) {
			if (isset($data[$key]) && !is_array($data[$key])) {
				return false;
			}
			foreach ($data[$key] ?? [] as $item) {
				if (!is_array($item)) {
					return false;
				}
			}
		}
		return true;
	}
}
