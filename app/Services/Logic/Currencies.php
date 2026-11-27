<?php

namespace App\Services\Logic;

class Currencies
{
	public function getCurrencies($field = "*", $currency = "")
	{
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->field($field)->where(function (\think\db\Query $query) use($currency) {
			if (!empty($currency) && is_int($currency)) {
				$query->where("id", $currency);
			}
		})->select()->toArray();
		return $currencies;
	}

	public function getAllDecoded(): array
	{
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->select()->toArray();
		$decoded = [];
		foreach ($currencies as $key => $currency) {
			$decoded[$key] = array_map(static fn ($v) => is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v, $currency);
		}
		return $decoded;
	}

	public function getUserCurrency(int|string $uid)
	{
		$userData = \App\Support\ThinkDbBridge::name("clients")->field("id,currency")->find($uid);
		$currencyData = [];
		if (!empty($userData["currency"])) {
			$currencyData = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("id", $userData["currency"])->find();
		}
		if (empty($currencyData)) {
			$currencyData = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
		}
		return $currencyData;
	}

	public function getInvoiceCurrency(int|string $invoiceId)
	{
		$currencyId = db("invoices")->alias("i")->join("clients c", "c.id=i.uid")->where("i.id", $invoiceId)->value("i.currency");
		$currencyData = [];
		if (!empty($currencyId)) {
			$currencyData = \App\Support\ThinkDbBridge::name("currencies")->where("id", $currencyId)->find();
		}
		if (empty($currencyData)) {
			$currencyData = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->find();
		}
		return $currencyData;
	}

	public function priorityCurrency(int|string $uid, $currency = "")
	{
		$exist = \App\Support\ThinkDbBridge::name("currencies")->where("id", $currency)->find();
		if (!empty($exist)) {
			return $currency;
		}
		$clientCurrency = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("currency");
		$defaultCurrency = db("currencies")->field("id")->where("default", 1)->value("id");
		return $clientCurrency ?? $defaultCurrency;
	}

	public function getRateByUid(int|string $uid)
	{
		$default = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("rate");
		$client = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("b.rate")->leftJoin("currencies b", "a.currency = b.id")->where("a.id", $uid)->find();
		return !empty($client["rate"]) ? bcdiv($client["rate"], $default, 5) : 1;
	}

	public function convertAmount($amount, $from, $to, $baseRate = "")
	{
		if (!$baseRate) {
			$baseRate = db("currencies")->where("id", $from)->value("rate") ?? 1;
		}
		$targetRate = db("currencies")->where("id", $to)->value("rate") ?? 1;
		return round($amount / $baseRate * $targetRate, 2);
	}

	public function getDefaultCurrencyId()
	{
		return \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
	}
}