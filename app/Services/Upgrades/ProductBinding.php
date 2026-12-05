<?php

namespace App\Services\Upgrades;

use App\Services\Logic\HostUpstreamBinding;

final class ProductBinding
{
	public static function canChangeProductBinding(array $host, array $target, bool $runModule = true): bool
	{
		$driver = HostUpstreamBinding::driver($host["api_type"] ?? null);
		if ($driver !== HostUpstreamBinding::driver($target["api_type"] ?? null)) {
			return false;
		}

		$sourceSupplier = (int) ($host["zjmf_api_id"] ?? 0);
		$sameSupplier = $sourceSupplier > 0 && $sourceSupplier === (int) ($target["zjmf_api_id"] ?? 0);
		$sourceSku = (int) ($host["upstream_pid"] ?? 0);
		$targetSku = (int) ($target["upstream_pid"] ?? 0);
		$remoteId = (int) ($host["dcimid"] ?? 0);
		return match ($driver) {
			"normal" => self::usesSameLocalModule($host, $target),
			"manual" => !$runModule && (int) ($host["upper_reaches_id"] ?? 0) === (int) ($target["upper_reaches_id"] ?? 0),
			"whmcs" => !$runModule && $sameSupplier && $sourceSku === $targetSku,
			"zjmf_api" => $sameSupplier && $targetSku > 0 && ($runModule ? $remoteId > 0 : $sourceSku === $targetSku),
			"resource" => self::canChangeResourceBinding($host, $target, $runModule, $sameSupplier),
			default => false,
		};
	}
	public static function usesSameLocalModule(array $host, array $target): bool
	{
		$sourceGroup = (int) ($host["server_group"] ?? 0);
		$targetGroup = (int) ($target["server_group"] ?? 0);
		if ($sourceGroup === 0 || $targetGroup === 0) {
			return $sourceGroup === $targetGroup;
		}
		if ($sourceGroup !== $targetGroup && (!empty($host["serverid"]) || !empty($host["dcimid"]))) {
			return false;
		}

		$sourceKind = $host["type"] ?? "";
		$targetKind = $target["type"] ?? "";
		$sourceIsDcim = in_array($sourceKind, ["dcim", "dcimcloud"], true);
		$targetIsDcim = in_array($targetKind, ["dcim", "dcimcloud"], true);
		if (($sourceIsDcim || $targetIsDcim) && $sourceKind !== $targetKind) {
			return false;
		}
		if (($host["server_type"] ?? "") !== ($target["server_type"] ?? "")) {
			return false;
		}
		return $sourceKind !== "dcim" || ($host["config_option1"] ?? "") === ($target["config_option1"] ?? "");
	}
	public static function canChangeResourceBinding(array $host, array $target, bool $runModule, bool $sameSupplier): bool
	{
		$sameProduct = (int) ($host["productid"] ?? 0) === (int) ($target["id"] ?? 0);
		if (!$sameSupplier && !$sameProduct) {
			return false;
		}
		foreach (["zjmf_api_id", "resource_pid", "upstream_pid", "server_group"] as $field) {
			$sameRouting = (int) ($host[$field] ?? 0) === (int) ($target[$field] ?? 0);
			if ((!$runModule || !$sameSupplier) && !$sameRouting) {
				return false;
			}
		}
		$targetSku = (int) ($target["upstream_pid"] ?? 0) ?: (int) ($target["resource_pid"] ?? 0);
		return !$runModule || ((int) ($host["dcimid"] ?? 0) > 0 && $targetSku > 0 && function_exists("resourceCurl"));
	}
}
