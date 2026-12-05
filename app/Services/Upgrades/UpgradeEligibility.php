<?php

namespace App\Services\Upgrades;

use App\Server\CustomException;
use Illuminate\Support\Facades\DB;

final class UpgradeEligibility
{
	public function judgeUpgradeConfig($hid, $type = "configoptions")
	{
		$upgrade_product = UpgradeQueryResults::firstRow(DB::table("product_upgrade_products as a")->leftJoin("host as b", "a.product_id", "=", "b.productid")->where("b.id", $hid));
		if ($type == "product" && empty($upgrade_product)) {
			return false;
		}
		$host = UpgradeQueryResults::firstRow(DB::table("host as a")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $hid)->where("a.domainstatus", "Active"));
		if (empty($host)) {
			return false;
		}
		if ($type == "configoptions" && !$host["config_options_upgrade"]) {
			return false;
		}
		return true;
	}
	public function judgeUpgradeConfigError($hid, $type = "configoptions", $uid = 0)
	{
		$uid = intval($uid);
		$upgrade_product_query = DB::table("product_upgrade_products as a")->leftJoin("host as b", "a.product_id", "=", "b.productid")->where("b.id", $hid);
		if ($uid > 0) {
			$upgrade_product_query->where("b.uid", $uid);
		}
		$upgrade_product = $upgrade_product_query->exists();
		if ($type == "product" && empty($upgrade_product)) {
			throw new CustomException("当前产品无法升级或降级可配置项", 400);
		}
		$host_query = DB::table("host as a")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $hid)->where("a.domainstatus", "Active");
		if ($uid > 0) {
			$host_query->where("a.uid", $uid);
		}
		$host = UpgradeQueryResults::firstRow($host_query);
		if (empty($host)) {
			throw new CustomException("产品未激活", 400);
		}
		if ($type == "configoptions" && empty($host["config_options_upgrade"])) {
			throw new CustomException("产品未开启配置项升级", 400);
		}
		return true;
	}
	public function renewInvoices($hid)
	{
		return DB::table("invoices as a")->leftJoin("invoice_items as b", "a.id", "=", "b.invoice_id")
			->where("b.rel_id", $hid)->where("b.type", "renew")->where("a.status", "Unpaid")->where("a.delete_time", 0)->exists();
	}
	public function allowUpgradeProducts($pid)
	{
		return DB::table("product_upgrade_products")->where("product_id", $pid)->pluck("upgrade_product_id")->all();
	}
}
