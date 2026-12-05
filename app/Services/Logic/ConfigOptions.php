<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;
use App\Services\ProductOptions\Catalogue;

class ConfigOptions
{
	private $pid;
	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "svg";
	public function __construct()
	{
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}
	/** @see Catalogue\ConfigurationInput::filterConfigOptions() */
	public function filterConfigOptions($pid, $configoptions)
	{
		return (new Catalogue\ConfigurationInput($this->configurationContext()))->filterConfigOptions($pid, $configoptions);
	}
	/** @see Catalogue\ConfigurationCatalogue::getConfigInfo() */
	public function getConfigInfo($pid, $admin = false, ?int $currencyId = null, string $cycle = "")
	{
		return (new Catalogue\ConfigurationCatalogue($this->configurationContext()))->getConfigInfo($pid, $admin, $currencyId, $cycle);
	}

	/** @see Catalogue\ConfigurationCatalogue::projectCatalogSuboption() */
	private function projectCatalogSuboption(array $suboption, $type): array
	{
		return (new Catalogue\ConfigurationCatalogue($this->configurationContext()))->projectCatalogSuboption($suboption, $type);
	}
	/** @see Catalogue\ConfigurationPricing::configShow() */
	public function configShow($configInfo, $user_currcy_id, $billingcycle, $uid = 0, $upgrade = false)
	{
		return (new Catalogue\ConfigurationPricing($this->configurationContext()))->configShow($configInfo, $user_currcy_id, $billingcycle, $uid, $upgrade);
	}
	/** @see Catalogue\ConfigurationPricing::optionCyclePrice() */
	private function optionCyclePrice(array $prices, $currencyId, ?string $cycle, bool $discount, $discountRate)
	{
		return (new Catalogue\ConfigurationPricing($this->configurationContext()))->optionCyclePrice($prices, $currencyId, $cycle, $discount, $discountRate);
	}

	/** @see Catalogue\ConfigurationPricing::formatOptionPrice() */
	private function formatOptionPrice($amount, string $prefix, string $suffix): string
	{
		return (new Catalogue\ConfigurationPricing($this->configurationContext()))->formatOptionPrice($amount, $prefix, $suffix);
	}

	public static function osOptionId($productId)
	{
		return DB::table("product_config_links as links")
			->leftJoin("product_config_options as options", "links.gid", "=", "options.gid")
			->where("links.pid", $productId)
			->where("options.option_type", 5)
			->value("options.id");
	}

	public static function visibleOsOptions($configId): array
	{
		return DB::table("product_config_options_sub")
			->where("config_id", $configId)->where("hidden", 0)
			->orderBy("sort_order")->orderBy("id")
			->get(["id", "option_name"])->map(static fn ($row): array => (array) $row)->all();
	}

	/** @see Catalogue\HostConfigurationProjection::showInfo() */
	public function showInfo($pid, $host_id, $currency, $billingcycle, $show_price = true)
	{
		return (new Catalogue\HostConfigurationProjection($this->configurationContext()))->showInfo($pid, $host_id, $currency, $billingcycle, $show_price);
	}

	/** @see Catalogue\HostConfigurationProjection::projectHostConfiguration() */
	public function projectHostConfiguration($pid, $host_id, $currency, $billingcycle, $show_price = true): array
	{
		return (new Catalogue\HostConfigurationProjection($this->configurationContext()))->projectHostConfiguration($pid, $host_id, $currency, $billingcycle, $show_price);
	}

	/** @see Catalogue\HostConfigurationProjection::projectionSuboptions() */
	private function projectionSuboptions(array $configIds, array $selectedIds): array
	{
		return (new Catalogue\HostConfigurationProjection($this->configurationContext()))->projectionSuboptions($configIds, $selectedIds);
	}
	/**
	 * @title 更新产品可配置选项后台
	 * @param .name:hostid desc:主机id
	 * configoption[11]: 21
	 * configoption[12]: 23
	 */
	public function updateConfig($hostid, $configoption, $new_productid = 0, $product_info = [])
	{
		$log_desc = "";
		$pid = DB::table("host")->where("id", $hostid)->value("productid");
		if ($pid != $new_productid && $new_productid > 0) {
			$host_config_options = DB::table("host_config_options")->where("relid", $hostid)
				->get(["id", "configid", "optionid"])->map(static fn ($row): array => (array) $row)->all();
			$host_del = [];
			$config_links = DB::table("product_config_links")->where("pid", $pid)->pluck("gid")->all();
			$new_config_links = DB::table("product_config_links")->where("pid", $new_productid)->pluck("gid")->all();
			$intersect = array_intersect($config_links, $new_config_links);
			if (count($intersect) > 0) {
				$old_configoptions = DB::table("product_config_options as o")
					->leftJoin("product_config_options_sub as o_sub", "o_sub.config_id", "=", "o.id")
					->whereIn("o.gid", $intersect)->pluck("o_sub.id", "o_sub.config_id")->all();
				foreach ($host_config_options as $v) {
					if (($old_configoptions[$v["configid"]] ?? null) != $v["optionid"]) {
						$host_del[] = $v["id"];
					}
				}
			}
			if (($product_info["api_type"] ?? null) != "zjmf_api") {
				DB::table("host")->where("id", $hostid)->update(["serverid" => 0]);
			}
			$new_config = DB::table("product_config_options_sub as o_sub")
				->leftJoin("product_config_options as o", "o_sub.config_id", "=", "o.id")
				->leftJoin("product_config_links as links", "o.gid", "=", "links.gid")
				->where("links.pid", $new_productid)->orderBy("o_sub.sort_order")->orderBy("o_sub.id")
				->get([
					"o.hidden", "o.option_name", "o.qty_minimum", "o.qty_maximum", "o_sub.option_name as option_name_sub",
					"o_sub.qty_minimum as qty_minimum_sub", "o_sub.qty_maximum as qty_maximum_sub", "o_sub.id",
					"o_sub.config_id", "o.option_type", "o.is_discount", "o.is_rebate",
				])->map(static fn ($row): array => (array) $row)->all();
			$old_config = DB::table("host_config_options as h")
				->leftJoin("product_config_options as o", "o.id", "=", "h.configid")
				->leftJoin("product_config_options_sub as o_sub", "o_sub.id", "=", "h.optionid")
				->where("h.relid", $hostid)->get([
					"o.option_name", "o.qty_minimum", "o.qty_maximum", "o_sub.option_name as option_name_sub",
					"o_sub.qty_minimum as qty_minimum_sub", "o_sub.qty_maximum as qty_maximum_sub", "h.qty", "o.option_type",
				])->map(static fn ($row): array => (array) $row)->all();
			$old_con = [];
			$qty = [];
			foreach ($old_config as $v) {
				$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
				$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
				$old_con[$config] = $option;
				$qty[$config] = $v["qty"];
			}
			$new_con = [];
			$host_configoptions = [];
			$config_id = [];
			foreach ($new_config as $v) {
				$host = [];
				$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
				$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
				if (($old_con[$config] ?? null) == $option) {
					$host["relid"] = $hostid;
					$host["configid"] = $v["config_id"];
					$host["optionid"] = $v["id"];
					$host["qty"] = $qty[$config];
					$config_id[] = $v["config_id"];
				} else {
					if (!in_array($v["config_id"], $config_id)) {
						$host["relid"] = $hostid;
						$host["configid"] = $v["config_id"];
						$host["optionid"] = $v["id"];
						$host["qty"] = 0;
						$config_id[] = $v["config_id"];
					}
				}
				if (count($host) > 0) {
					$host_configoptions[$v["config_id"]] = $host;
				}
			}
			if (count($host_del) > 0) {
				DB::table("host_config_options")->whereIn("id", $host_del)->delete();
			} else {
				DB::table("host_config_options")->where("relid", $hostid)->delete();
			}
			if (count($host_configoptions) > 0) {
				DB::table("host_config_options")->insert($host_configoptions);
			}
		} else {
			$configgroups = DB::table("products as p")->select("pcg.id", "pcg.name", "pcg.description", "p.type")
				->join("product_config_links as pcl", "pcl.pid", "=", "p.id")->join("product_config_groups as pcg", "pcg.id", "=", "pcl.gid")
				->where("p.id", $pid)->get()->map(static fn ($row): array => (array) $row)->all();
			$before_config = DB::table("host_config_options")->where("relid", $hostid)->get()->map(static fn ($row): array => (array) $row)->all();
			$host_del_ids = [];
			foreach ($before_config as $key => $val) {
				if (!isset($configoption[$val["configid"]])) {
					$host_del_ids[] = $val["id"];
				}
			}
			$host_del_ids && DB::table("host_config_options")->whereIn("id", $host_del_ids)->delete();
			$alloption = [];
			foreach ($configgroups as $ckey => $configgroup) {
				if (!empty($configgroup)) {
					$gid = $configgroup["id"];
					$options = DB::table("product_config_options")->where("gid", $gid)->get()->map(static fn ($row): array => (array) $row)->all();
					foreach ($options as $okey => $option) {
						if ($option["option_type"] == 20 && !isset($configoption[$option["id"]])) {
							continue;
						}
						if (!empty($option)) {
							$cid = $option["id"];
							$option_type = $option["option_type"];
							$option_qty_minimum = $option["qty_minimum"];
							$option_qty_maximum = $option["qty_maximum"];
							if (judgeQuantity($option_type)) {
								$config_value = $config_value_old = $configoption[$cid] ?: 0;
								$config_value = $config_value <= $option_qty_minimum ? $option_qty_minimum : $config_value;
								$config_value = $option_qty_maximum <= $config_value ? $option_qty_maximum : $config_value;
								$suboptions = (array) DB::table("product_config_options_sub")->where("qty_minimum", "<=", $config_value)->where("qty_maximum", ">=", $config_value)->where("config_id", $cid)->orderBy("sort_order", "asc")->orderBy("id", "asc")->first();
								if (!empty($suboptions)) {
									$suboptions_id = $suboptions["id"];
									$this->saveHostConfig($hostid, $cid, $suboptions_id, $config_value_old);
								} else {
									continue;
								}
							} else {
								if (judgeYesNo($option_type)) {
									$config_value = $configoption[$cid] ?: 0;
									if (!empty($config_value)) {
										$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
										if (!empty($suboptions)) {
											$suboptions_id = $suboptions["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 1);
										} else {
											continue;
										}
									} else {
										DB::table("host_config_options")->where("relid", $hostid)->where("configid", $cid)->delete();
										continue;
									}
								} else {
									$config_value = $configoption[$cid] ?: 0;
									if (!empty($config_value)) {
										$exists_data = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->where("id", $config_value)->first();
										if (!empty($exists_data)) {
											$suboptions_id = $exists_data["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
										} else {
											$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
											if (!empty($suboptions)) {
												$suboptions_id = $suboptions["id"];
												$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
											} else {
												continue;
											}
										}
									} else {
										$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
										if (!empty($suboptions)) {
											$suboptions_id = $suboptions["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
										} else {
											continue;
										}
									}
								}
							}
						}
					}
				}
			}
		}
		return ["status" => 200, "log_desc" => $log_desc];
	}
	private function saveHostConfig($hostid, $cid, $suboptions_id, $qty = 0)
	{
		$selection = DB::table("host_config_options")->where("relid", $hostid)->where("configid", $cid);
		if ($selection->exists()) {
			$selection->update(["optionid" => $suboptions_id, "qty" => $qty]);
		} else {
			$idata = ["relid" => $hostid, "configid" => $cid, "optionid" => $suboptions_id, "qty" => $qty];
			DB::table("host_config_options")->insert($idata);
		}
	}
	public function setHostid($host_id)
	{
		$this->host_id = $host_id;
	}
	/** @see Catalogue\ConfigurationCatalogue::getOs() */
	public function getOs($configid, $subid)
	{
		return (new Catalogue\ConfigurationCatalogue($this->configurationContext()))->getOs($configid, $subid);
	}
	/** @see Catalogue\LinkageSelections::getLinkAgeList() */
	public function getLinkAgeList($req)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->getLinkAgeList($req);
	}
	/** @see Catalogue\LinkageSelections::setLinkAgeListDefaultVal() */
	public function setLinkAgeListDefaultVal($list, $param)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->setLinkAgeListDefaultVal($list, $param);
	}
	/** @see Catalogue\LinkageSelections::getSubId() */
	public function getSubId(&$list)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->getSubId($list);
	}
	/** @see Catalogue\LinkageSelections::getTree() */
	public function getTree($data, $son = "son")
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->getTree($data, $son);
	}
	/** @see Catalogue\LinkageSelections::changeTwoArr() */
	private function changeTwoArr($tree, $children = "son", $arr = [], $i = 1, $sub_pid = 0)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->changeTwoArr($tree, $children, $arr, $i, $sub_pid);
	}
	/** @see Catalogue\LinkageSelections::webGetLinkAgeList() */
	public function webGetLinkAgeList($req)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webGetLinkAgeList($req);
	}

	/** @see Catalogue\LinkageSelections::webLinkageList() */
	private function webLinkageList(int $cid, int $subId): array
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webLinkageList($cid, $subId);
	}
	/** @see Catalogue\LinkageSelections::webSetLinkAgeListDefaultVal() */
	public function webSetLinkAgeListDefaultVal($list, $req)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webSetLinkAgeListDefaultVal($list, $req);
	}

	/** @see Catalogue\LinkageSelections::projectWebLinkageSelection() */
	public function projectWebLinkageSelection(int $cid, int $subId): array
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->projectWebLinkageSelection($cid, $subId);
	}

	/** @see Catalogue\LinkageSelections::loadWebLinkageSelections() */
	public function loadWebLinkageSelections(array $roots, mixed $selection): array
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->loadWebLinkageSelections($roots, $selection);
	}

	/** @see Catalogue\LinkageSelections::webLinkageDefaults() */
	private function webLinkageDefaults(array $list, int $cid, int $subId): array
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webLinkageDefaults($list, $cid, $subId);
	}
	/** @see Catalogue\LinkageSelections::webGetSubId() */
	public function webGetSubId($req)
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webGetSubId($req);
	}

	/** @see Catalogue\LinkageSelections::firstWebSubId() */
	private function firstWebSubId(int $cid): int
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->firstWebSubId($cid);
	}
	/** @see Catalogue\LinkageSelections::webChangeTwoArr() */
	private function webChangeTwoArr(array $tree, array $path, callable $optionBySub, callable $optionsByParent, int $i = 1, int $subPid = 0): array
	{
		return (new Catalogue\LinkageSelections($this->configurationContext()))->webChangeTwoArr($tree, $path, $optionBySub, $optionsByParent, $i, $subPid);
	}
	public function openAPIconfig($pid, $admin = false)
	{
		return $this->getConfigInfo($pid, $admin);
	}

    private function configurationContext(): Catalogue\ConfigurationContext
    {
        return new Catalogue\ConfigurationContext(
            options: $this,
            iconRoot: fn () => $this->osIco,
            iconExtension: fn () => $this->ext,
            judgeQuantity: static fn (...$arguments) => judgeQuantity(...$arguments),
            judgeYesNo: static fn (...$arguments) => judgeYesNo(...$arguments),
            judgeOs: static fn (...$arguments) => judgeOs(...$arguments),
            judgeNoc: static fn (...$arguments) => judgeNoc(...$arguments),
            getEdition: static fn (...$arguments) => getEdition(...$arguments),
            getSaleProductUser: static fn (...$arguments) => getSaleProductUser(...$arguments),
            changeTwoArr: static fn (...$arguments) => changeTwoArr(...$arguments),
            toTree: static fn (...$arguments) => toTree(...$arguments),
            config: static fn (...$arguments) => config(...$arguments),
        );
    }
}
