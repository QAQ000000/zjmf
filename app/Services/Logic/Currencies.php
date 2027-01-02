<?php

namespace App\Services\Logic;

use App\Support\ClientRequestRecord;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;

class Currencies
{
	private const DISPLAY_FIELDS = ["id", "code", "prefix", "suffix"];
	private const CNY_GATEWAYS = [
		"alipay", "wxpay", "epayalipay", "epaybank", "epayqqpay", "epaywxpay",
		"epayusdt", "hpjalipaypay", "hpjwechatpay",
	];

	public function gatewayCurrency(string $gateway, string $customerCurrency): string
	{
		return in_array(strtolower(str_replace("_", "", $gateway)), self::CNY_GATEWAYS, true)
			? "CNY" : $customerCurrency;
	}

	/** @return array{amount: string, rate: string}|null */
	public function gatewayConversion(string $amount, string $from, string $to, bool $forCharge = false): ?array
	{
		if (!preg_match('/^\d+(?:\.\d+)?$/D', $amount)
			|| bccomp($amount, "0", 8) <= 0 || bccomp($amount, "99999999.99", 8) > 0
			|| !preg_match('/^[A-Z]{3}$/D', $from) || !preg_match('/^[A-Z]{3}$/D', $to)) {
			return null;
		}
		if ($from === $to) {
			return ["amount" => bcround($amount, 2), "rate" => "1.000000000000"];
		}

		$rates = DB::table("currencies")->whereIn("code", [$from, $to])->pluck("rate", "code")->all();
		foreach ([$from, $to] as $code) {
			$rate = (string) ($rates[$code] ?? "");
			if (!preg_match('/^\d+(?:\.\d+)?$/D', $rate) || bccomp($rate, "0", 5) <= 0) {
				return null;
			}
		}
		$unrounded = bcdiv(bcmul($amount, (string) $rates[$to], 8), (string) $rates[$from], 8);
		// A currency with larger minor units needs enough cents to cover the invoice on conversion back.
		$converted = $forCharge ? bcround($unrounded, 2, \RoundingMode::PositiveInfinity) : bcround($unrounded, 2);
		if (bccomp($converted, "0", 2) <= 0 || bccomp($converted, "99999999.99", 2) > 0) {
			return null;
		}

		return ["amount" => $converted, "rate" => bcdiv((string) $rates[$to], (string) $rates[$from], 12)];
	}

	public function getCurrencies($field = "*", $currency = "")
	{
		$fields = is_string($field) ? array_map("trim", explode(",", $field)) : [];
		if ($field === "*" || ($fields && !array_diff($fields, [...self::DISPLAY_FIELDS, "rate", "default"]))) {
			$rows = !empty($currency) && is_int($currency)
				? array_filter([$this->findById($currency)]) : $this->rows();
			return $field === "*" ? array_values($rows) : array_values(array_map(
				static fn (array $row): array => array_intersect_key($row, array_flip($fields)), $rows
			));
		}
		if (is_array($field)) {
			foreach ($field as $column => $alias) {
				$fields[] = is_string($column) ? "$column as $alias" : $alias;
			}
		}
		$query = DB::table("currencies");
		if (!empty($currency) && is_int($currency)) {
			$query->where("id", $currency);
		}
		return $query->get($fields === [''] || $fields === [] ? ['*'] : $fields)
			->map(static fn (object $row): array => (array) $row)->all();
	}

	public function getAllDecoded(): array
	{
		$currencies = $this->getCurrencies("id,code,prefix,suffix");
		$decoded = [];
		foreach ($currencies as $key => $currency) {
			$decoded[$key] = array_map(static fn ($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v, $currency);
		}
		return $decoded;
	}

	public function getUserCurrency(int|string $uid)
	{
		$currencyId = ClientRequestRecord::read((int) $uid)["currency"] ?? null;
		$row = $this->findById($currencyId) ?? $this->findDefault();
		return $row === null ? null : array_intersect_key($row, array_flip(self::DISPLAY_FIELDS));
	}

	public function getInvoiceCurrency(int|string $invoiceId)
	{
		$currencyId = DB::table("invoices as i")->join("clients as c", "c.id", "=", "i.uid")
			->where("i.id", $invoiceId)->value("i.currency");
		$currency = empty($currencyId) ? null : DB::table("currencies")->where("id", $currencyId)->first();
		$currency ??= DB::table("currencies")->where("default", 1)->first();
		return $currency === null ? null : (array) $currency;
	}

	public function priorityCurrency(int|string $uid, $currency = "")
	{
		if ($this->findById($currency) !== null) {
			return $currency;
		}
		$clientCurrency = ClientRequestRecord::read((int) $uid)["currency"] ?? null;
		return $clientCurrency ?? $this->getDefaultCurrencyId();
	}

	public function getRateByUid(int|string $uid)
	{
		$default = DB::table("currencies")->where("default", 1)->value("rate");
		$rate = DB::table("clients as a")->leftJoin("currencies as b", "a.currency", "=", "b.id")
			->where("a.id", $uid)->value("b.rate");
		return !empty($rate) ? bcdiv($rate, $default, 5) : 1;
	}

	public function convertAmount($amount, $from, $to, $baseRate = "")
	{
		if (!$baseRate) {
			$baseRate = DB::table("currencies")->where("id", $from)->value("rate") ?? 1;
		}
		$targetRate = DB::table("currencies")->where("id", $to)->value("rate") ?? 1;
		return round($amount / $baseRate * $targetRate, 2);
	}

	public function getDefaultCurrencyId()
	{
		return $this->findDefault()["id"] ?? null;
	}

	public function displayCurrency(mixed $id): ?array
	{
		$row = $id ? $this->findById($id) : $this->findDefault();
		return $row === null ? null : [
			"id" => $row["id"], "code" => $row["code"], "prefix" => $row["prefix"], "suffix" => $row["suffix"],
		];
	}

	public function catalogueCurrency($currencyId = "", $uid = ""): array
	{
		if (!empty($currencyId)) {
			$currency = $this->findById((int) $currencyId);
		} else {
			$clientCurrency = ClientRequestRecord::read((int) $uid)["currency"] ?? null;
			$currency = $clientCurrency ? $this->findById($clientCurrency) : $this->findDefault();
		}
		$currency = array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value, $currency ?? []);
		unset($currency["format"], $currency["rate"], $currency["default"]);
		return $currency;
	}

	public function findById(mixed $id): ?array
	{
		if (!is_int($id) && !(is_string($id) && is_numeric($id))) {
			return null;
		}
		foreach ($this->rows() as $row) {
			if ($row["id"] == $id) {
				return $row;
			}
		}
		return null;
	}

	public function findDefault(): ?array
	{
		foreach ($this->rows() as $row) {
			if (($row["default"] ?? 0) == 1) {
				return $row;
			}
		}
		return null;
	}

	private function rows(): array
	{
		return app(SiteDataCache::class)->remember("currencies", static fn () =>
			DB::table("currencies")->get()->map(static fn (object $row): array => (array) $row)->all());
	}
}
