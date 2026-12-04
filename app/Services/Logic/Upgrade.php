<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Server\CustomException;

class Upgrade
{
	public const INCOMPATIBLE_PRODUCT_BINDING = "目标产品与当前实例的供应商或模块绑定不兼容";

	public $lang;
	public function initialize()
	{
		$this->lang = get_system_langs();
	}
	public function judgeUpgradeConfig($hid, $type = "configoptions")
	{
		$upgrade_product = self::firstRow(DB::table("product_upgrade_products as a")->leftJoin("host as b", "a.product_id", "=", "b.productid")->where("b.id", $hid));
		if ($type == "product" && empty($upgrade_product)) {
			return false;
		}
		$host = self::firstRow(DB::table("host as a")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $hid)->where("a.domainstatus", "Active"));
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
		$host = self::firstRow($host_query);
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
	public function deleteUpgradeInvoices($hid)
	{
		app(UpgradeOrderWriter::class)->deleteUpgradeInvoices($hid);
	}
	public function checkChange($hid, $configoptions)
	{
		$host_config = $this->hostConfigSelections($hid);
		$host_config_filter = [];
		foreach ($host_config as $v) {
			$option_type = $v["option_type"];
			if (judgeQuantity($option_type)) {
				$host_config_filter[$v["configid"]] = $v["qty"];
			} else {
				if (judgeYesNo($option_type) && $v["qty"] == 0) {
					continue;
				} else {
					$host_config_filter[$v["configid"]] = $v["optionid"];
				}
			}
		}
		if ($configoptions == $host_config_filter) {
			return false;
		}
		return true;
	}
	public function checkChangeText($hid, $configoptions)
	{
		$host_config = $this->hostConfigSelections($hid);
		$changedSelections = [];
		foreach ($host_config as $selection) {
			$value = $configoptions[$selection["configid"]] ?? null;
			if (!judgeQuantity($selection["option_type"]) && $value != $selection["optionid"]) {
				$changedSelections[] = $selection["optionid"];
				if (is_scalar($value)) {
					$changedSelections[] = $value;
				}
			}
		}
		$optionNames = $changedSelections === [] ? [] : DB::table("product_config_options_sub")
			->whereIn("id", array_unique($changedSelections))->pluck("option_name", "id")->all();

		$text = "主机配置修改 Host ID:" . $hid . " ";
		$texts = "";
		foreach ($host_config as $v) {
			$option_type = $v["option_type"];
			$name_parts = explode("|", (string) $v["option_name"]);
			$name = array_pop($name_parts);
			$value = $configoptions[$v["configid"]] ?? null;
			if (judgeQuantity($option_type)) {
				if ($value != $v["qty"]) {
					$texts .= $name . "由 " . $v["qty"] . " 变更为" . $value . "、";
				}
			} else {
				if ($value != $v["optionid"]) {
					$option_name_old = $optionNames[$v["optionid"]] ?? "";
					$old_name_parts = explode("|", $option_name_old);
					$option_name_old = array_pop($old_name_parts);
					$option_name_new = is_scalar($value) ? ($optionNames[(string) $value] ?? "") : "";
					$new_name_parts = explode("|", $option_name_new);
					$option_name_new = array_pop($new_name_parts);
					$texts .= $name . "由 " . $option_name_old . " 变更为" . $option_name_new . "、";
				}
			}
		}
		$text .= empty($texts) ? "未修改" : $texts;
		return ["data" => $text];
	}

	private function hostConfigSelections($hid): array
	{
		return self::rows(DB::table("host_config_options as selection")
			->leftJoin("product_config_options as option", "option.id", "=", "selection.configid")
			->where("selection.relid", $hid)
			->select("selection.configid", "selection.optionid", "selection.qty", "option.option_type", "option.option_name"));
	}

	/**
	 * 过滤要删除的配置项
	 * @param $conf
	 * @param $hid
	 */
	protected function filterDelConfigOptions($conf, $filter_conf, $hid, $admin = false)
	{
		$configid = DB::table("host_config_options")->where("relid", $hid)->pluck("configid")->all();
		if (!$configid) {
			return $conf;
		}
		if ($admin) {
			$upgrade_config_id = self::rows(DB::table("product_config_options")->whereIn("id", $configid));
		} else {
			$upgrade_config_id = self::rows(DB::table("product_config_options")->whereIn("id", $configid)->where("hidden", 0)->where("upgrade", 1));
		}
		if (!$upgrade_config_id) {
			return $conf;
		}
		foreach ($upgrade_config_id as $k => $val) {
			if (!isset($conf[$val["id"]]) && $val["option_type"] != 12 && $val["option_type"] != 5) {
				$filter_conf[$val["id"]] = 0;
				if ($val["option_type"] == 3) {
					$filter_conf[$val["id"]] = DB::table("product_config_options_sub")->where("config_id", $val["id"])->orderBy("sort_order")->value("id");
				} else {
					if (judgeQuantity($val["option_type"])) {
						$filter_conf[$val["id"]] = 0;
					} else {
						$filter_conf[$val["id"]] = DB::table("product_config_options_sub")->where("config_id", $val["id"])->orderBy("sort_order")->value("id");
					}
				}
			}
		}
		if ($filter_conf) {
			$data = self::rows(DB::table("product_config_options")->select("id", "linkage_top_pid as pid")->whereIn("id", array_keys($filter_conf)));
			$data = changeTwoArr(toTree($data));
			$new_filter_conf = [];
			foreach ($data as $v) {
				$new_filter_conf[$v["id"]] = $filter_conf[$v["id"]] ?? "";
			}
			$filter_conf = $new_filter_conf;
		}
		return $filter_conf;
	}
	public function filterConfigOptions($pid, $configoptions, $admin = false)
	{
		$configoptions = is_array($configoptions) ? $configoptions : [];
		$allConfigQuery = DB::table("product_config_options as a")->select("a.*")
			->leftJoin("product_config_links as b", "b.gid", "=", "a.gid")->where("b.pid", $pid);
		$allConfigQuery->where(function (Builder $query) use($admin, $configoptions) {
			if (!$admin) {
				$query->where("a.upgrade", 1);
				$query->where("hidden", 0);
				if ($configoptions) {
					$query->whereIn("a.id", array_keys($configoptions))->orWhere("a.option_type", 3);
				}
			}
		});
		$allConfigArr = self::rows($allConfigQuery->orderBy("a.order"));
		$configoptions_filter = [];
		if (!empty($allConfigArr[0])) {
			foreach ($allConfigArr as $k => $v) {
				$option_type = $v["option_type"];
				$config_id = $v["id"];
				$selected = $configoptions[$config_id] ?? null;
				if (judgeQuantity($option_type)) {
					$qty_minimum = $v["qty_minimum"];
					$qty_maximum = $v["qty_maximum"];
					if ($selected) {
						$qty = $selected < $qty_minimum ? $qty_minimum : $selected;
						$qty = $qty_maximum < $qty ? $qty_maximum : $qty;
						$configoptions_filter[$v["id"]] = $qty;
					} else {
						$configoptions_filter[$v["id"]] = $qty_minimum;
					}
				} else {
					if ($option_type == 3) {
						$exists_data = $selected ? self::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->where("id", $selected)) : null;
						if (!empty($exists_data)) {
							$configoptions_filter[$config_id] = $selected;
						} else {
							$sub_data = self::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
							if (!empty($sub_data)) {
								$configoptions_filter[$config_id] = $sub_data["id"];
							} else {
								$configoptions_filter[$config_id] = "";
							}
						}
					} else {
						if ($option_type != 5 || $admin) {
							if ($selected) {
								$exists_data = self::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->where("id", $selected));
								if (!empty($exists_data)) {
									$configoptions_filter[$config_id] = $selected;
								} else {
									$sub_data = self::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
									if (!empty($sub_data)) {
										$configoptions_filter[$config_id] = $sub_data["id"];
									}
								}
							} else {
								$sub_data = self::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
								if (!empty($sub_data)) {
									$configoptions_filter[$config_id] = $sub_data["id"];
								}
							}
						}
					}
				}
			}
		}
		return $configoptions_filter;
	}
	protected function cycleToTime($billingcycle, $number = 1, $start = 0, $ontrial = "day", $other = false)
	{
		if (in_array($billingcycle, ["hour", "day", "ontrial"], true)) {
			$timing = BillingCycleTiming::shortCycle($billingcycle, $number, $ontrial);
			if ($timing === null) {
				return 0;
			}
			$secondsPerUnit = $timing["unit"] === "day" ? 86400 : 3600;
			$duration = $secondsPerUnit * $timing["number"];
			return is_finite((float) $duration) ? $duration : 0;
		}

		if ($other) {
			switch ($billingcycle) {
				case "monthly":
					$cycletime = 2592000;
					break;
				case "quarterly":
					$cycletime = 7776000;
					break;
				case "semiannually":
					$cycletime = 15552000;
					break;
				case "annually":
					$cycletime = 31104000;
					break;
				case "biennially":
					$cycletime = 62208000;
					break;
				case "triennially":
					$cycletime = 93312000;
					break;
				case "fourly":
					$cycletime = 124416000;
					break;
				case "fively":
					$cycletime = 155520000;
					break;
				case "sixly":
					$cycletime = 186624000;
					break;
				case "sevenly":
					$cycletime = 217728000;
					break;
				case "eightly":
					$cycletime = 248832000;
					break;
				case "ninely":
					$cycletime = 279936000;
					break;
				case "tenly":
					$cycletime = 311040000;
					break;
				default:
					$cycletime = 0;
					break;
			}
			return $cycletime;
		}
		switch ($billingcycle) {
			case "monthly":
				$cycletime = strtotime("1 month", $start) - $start;
				break;
			case "quarterly":
				$cycletime = strtotime("3 month", $start) - $start;
				break;
			case "semiannually":
				$cycletime = strtotime("6 month", $start) - $start;
				break;
			case "annually":
				$cycletime = strtotime("1 year", $start) - $start;
				break;
			case "biennially":
				$cycletime = strtotime("2 year", $start) - $start;
				break;
			case "triennially":
				$cycletime = strtotime("3 year", $start) - $start;
				break;
			case "fourly":
				$cycletime = strtotime("4 year", $start) - $start;
				break;
			case "fively":
				$cycletime = strtotime("5 year", $start) - $start;
				break;
			case "sixly":
				$cycletime = strtotime("6 year", $start) - $start;
				break;
			case "sevenly":
				$cycletime = strtotime("7 year", $start) - $start;
				break;
			case "eightly":
				$cycletime = strtotime("8 year", $start) - $start;
				break;
			case "ninely":
				$cycletime = strtotime("9 year", $start) - $start;
				break;
			case "tenly":
				$cycletime = strtotime("10 year", $start) - $start;
				break;
			default:
				$cycletime = 0;
				break;
		}
		return $cycletime;
	}
	public function upgradeConfigAdmin($hid, $configoptions)
	{
		$host = self::firstRow(DB::table("host as h")->select("h.uid", "h.regdate", "h.billingcycle", "p.pay_type", "h.firstpaymentamount", "h.amount", "h.domain", "h.nextduedate", "h.payment", "p.id as pid", "p.server_group")->leftJoin("products as p", "h.productid", "=", "p.id")->where("h.id", $hid));
		if (!$host || !$host["pid"] || !is_array($configoptions)) {
			return ["status" => 400, "msg" => lang("ERROR_OPERATE")];
		}
		$pid = $host["pid"];
		$params = [];
		$configoptions_old = self::rows(DB::table("host_config_options")->where("relid", $hid));
		foreach ($configoptions_old as $v) {
			$option = self::firstRow(DB::table("product_config_options")->select("option_type", "option_name")->where("upgrade", 1)->where("id", $v["configid"]));
			if (!$option) {
				continue;
			}
			if (!judgeQuantity($option["option_type"])) {
				$name = DB::table("product_config_options_sub")->where("id", $v["optionid"])->value("option_name");
				$params["configoptions"][explode("|", $option["option_name"])[0]] = explode("|", $name ?? "")[0];
			} else {
				$params["configoptions"][explode("|", $option["option_name"])[0] ?? $option["option_name"]] = $v["qty"];
			}
		}
		$host_data_all = [];
		$base_configoptions = $configoptions;
		$configoptions = $this->filterConfigOptions($pid, $configoptions, true);
		$diff_configoptions = array_keys(array_diff($configoptions, $base_configoptions));
		$diff_configoptions_yes = array_keys($base_configoptions);
		$configoptions = $this->filterDelConfigOptions($base_configoptions, $configoptions, $hid, true);
		foreach ($configoptions as $k => $v) {
			$option = self::firstRow(DB::table("product_config_options")->where("id", $k));
			if (!$option) {
				continue;
			}
			$option_type = $option["option_type"];
			if (judgeQuantity($option_type)) {
				$suboptions = self::rows(DB::table("product_config_options_sub")->where("config_id", $k));
				foreach ($suboptions as $kk => $vv) {
					if ($v > 0 && $vv["qty_minimum"] <= $v && $v <= $vv["qty_maximum"]) {
						$host_config_data = ["relid" => $hid, "configid" => $k, "optionid" => $vv["id"], "qty" => $v];
						$host_data_all[] = $host_config_data;
					}
				}
			} else {
				if ($v) {
					if (judgeYesNo($option_type) && in_array($k, $diff_configoptions)) {
					} else {
						$qty = 0;
						if (judgeYesNo($option_type) && in_array($k, $diff_configoptions_yes)) {
							$qty = 1;
						}
						$host_config_data = ["relid" => $hid, "configid" => $k, "optionid" => $v, "qty" => $qty];
						$host_data_all[] = $host_config_data;
					}
				}
			}
		}
		DB::beginTransaction();
		try {
			DB::table("host_config_options")->where("relid", $hid)->delete();
			DB::table("host_config_options")->insert($host_data_all);
			$host_logic = new Host();
			$res = $host_logic->changePackage($hid, $params, true);
			$logic_run_map = new RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $hid;
			$data_i["active_type_param"] = [$hid, $params, 1, 0];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($res["status"] == 200) {
				$data_i["description"] = " 后台配置 - 进行升降级 Host ID:{$data_i["host_id"]}的产品成功";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 400, 5);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 300, 5);
				}
			} else {
				$data_i["description"] = " 后台配置 - 进行升降级 Host ID:{$data_i["host_id"]}的产品失败：{$res["msg"]}";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 400, 5);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 300, 5);
				}
			}
			if ($res["status"] == 200) {
				DB::commit();
				return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
			} else {
				DB::rollBack();
				$module = DB::table("server_groups")->where("id", $host["server_group"])->value("name");
				$module = $module ?: "";
				return ["status" => 400, "msg" => "模块{$module}错误:" . $res["msg"]];
			}
		} catch (\Exception $e) {
			DB::rollBack();
			return ["status" => 400, "msg" => lang("FAIL MESSAGE")];
		}
	}
	public function upgradeConfigProduct($hid, $configoptions)
	{
	}
	private function configLabel(string $name): string
	{
		return (explode("|", $name)[1] ?? "") ?: $name;
	}

	private function withUpgradeOptionPricing(Builder $query, $currencyId, string $cycle): Builder
	{
		if ($cycle === "free") {
			return $query;
		}
		return $query->leftJoin("pricing as p", function ($join) use ($currencyId) {
			$join->on("p.relid", "=", "pcos.id")->where("p.type", "configoptions")->where("p.currency", $currencyId);
		});
	}

	private function pricedUpgradeSuboptions(int $optionId, $currencyId, string $cycle, string $setupField): array
	{
		$priceColumns = $cycle === "free" ? [] : ["p.*"];
		$query = DB::table("product_config_options_sub as pcos")->select("pcos.*", "pcos.id as config_sub_id", ...$priceColumns)
			->where("pcos.config_id", $optionId)->orderBy("pcos.sort_order")->orderBy("pcos.id");
		$rows = self::rows($this->withUpgradeOptionPricing($query, $currencyId, $cycle));
		if ($cycle === "free") {
			return $rows;
		}
		return array_values(array_filter($rows, static fn (array $row): bool =>
			is_numeric($row[$cycle] ?? null) && $row[$cycle] >= 0 && is_numeric($row[$setupField] ?? null)));
	}

	public function upgradeConfigCommon($hid, $configoptions, $currencyid, $admin = false, $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		$gateways = array_column(gateway_list(), "name");
		if (!in_array($payment, $gateways)) {
			$payment = $gateways[0] ?? null;
		}
		$data = [];
		$currency = $currencyid ? (new Currencies())->displayCurrency($currencyid) : null;
		if (!$currency || !is_array($configoptions)) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hostQuery = DB::table("host as h")
			->select("p.name as pname", "h.uid", "h.regdate", "h.billingcycle", "h.flag", "p.pay_type", "h.firstpaymentamount",
				"h.amount", "h.domain", "h.nextduedate", "h.payment", "p.id as pid", "p.down_configoption_refund", "p.api_type",
				"p.upstream_price_type", "p.upstream_price_value", "p.upstream_pid")
			->leftJoin("products as p", "h.productid", "=", "p.id")->leftJoin("product_groups as pg", "pg.id", "=", "p.gid")
			->where("h.id", $hid);
		$host = self::firstRow(self::selectPlanLabel($hostQuery, "name"));
		if (!$host || !$host["pid"] || (!$admin && (int) request()->uid !== (int) $host["uid"])) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		if ($host["api_type"] == "zjmf_api" && $host["upstream_pid"] > 0 && $host["upstream_price_type"] == "percent") {
			$is_zjmf_api = true;
		} else {
			$is_zjmf_api = false;
		}
		$uid = $host["uid"];
		$regdate = $host["regdate"];
		$old_paytype = json_decode($host["pay_type"] ?? "", true);
		$old_paytype = is_array($old_paytype) ? $old_paytype : [];
		$billingcycle = $host["billingcycle"];
		$product_name = $host["pname"];
		$pid = $host["pid"];
		$duetime = $host["nextduedate"];
		$surplustime = $duetime - time();
		$payType = $old_paytype["pay_type"] ?? $billingcycle;
		if ($checkout && $payType != "free" && $payType != "onetime") {
			if ($surplustime < 0) {
				$surplustime = 0;
			}
		}
		$proration = null;
		if ($billingcycle !== "free" && $billingcycle !== "onetime") {
			$duration = $this->cycleToTime($billingcycle, $old_paytype["pay_{$billingcycle}_cycle"] ?? 0, $regdate, $old_paytype["pay_ontrial_cycle_type"] ?? "day");
			if ($duration <= 0) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$proration = bcdiv($surplustime, $duration, 20);
		}
		$isResource = $host["api_type"] == "resource" && function_exists("resourceUserGradePercent");
		if ($isResource) {
			$old_grade = DB::table("host")->where("id", $hid)->value("agent_grade");
			$old_grade = bcdiv($old_grade, 100, 20);
			$grade = resourceUserGradePercent($uid, $pid);
			$grade = bcdiv($grade, 100, 20);
		}
		$base_configoptions = $configoptions;
		$configoptions = $this->filterConfigOptions($pid, $configoptions);
		$diff_configoptions = array_keys(array_diff($configoptions, $base_configoptions));
		$diff_configoptions_yes = array_keys($base_configoptions);
		$configoptions = $this->filterDelConfigOptions($base_configoptions, $configoptions, $hid);
		$calculator = app(UpgradeQuoteCalculator::class);
		bcscale(20);
		$alloption = [];
		$diff_pricing = 0;
		$product_pricing = "0.00";
		if ($billingcycle !== "free") {
			$product_pricings = self::firstRow(DB::table("pricing")->where("type", "product")->where("currency", $currencyid)->where("relid", $pid));
			$setupFeeField = config("price_type")[$billingcycle][1] ?? null;
			if (!is_numeric($product_pricings[$billingcycle] ?? null) || $product_pricings[$billingcycle] < 0
				|| !is_numeric($product_pricings[$setupFeeField] ?? null)) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$product_pricing = bcadd($product_pricings[$billingcycle], $product_pricings[$setupFeeField], 2);
		}
		$old_option_total = $new_option_total = $product_pricing > 0 ? $product_pricing : 0;
		$priceColumns = $billingcycle === "free" ? [] : ["p.*"];
		foreach ($configoptions as $k => $v) {
			$options1 = self::firstRow(DB::table("product_config_options")->where("id", $k));
			if (!$options1) {
				continue;
			}
			$option_type = $options1["option_type"];
			$old_sub = self::firstRow(DB::table("host_config_options")->select("optionid", "qty")->where("relid", $hid)->where("configid", $k));
			$old_subid = $old_sub["optionid"] ?? "";
			$old_sub_option = $old_subid ? (DB::table("product_config_options_sub")->where("id", $old_subid)->value("option_name") ?? "") : "";
			$old_sub_pricing = 0;
			$old_pricing_base = 0;
			$qty = $old_sub["qty"] ?? 0;
			$is_yes = false;
			$optionQuery = $this->withUpgradeOptionPricing(DB::table("product_config_options_sub as pcos")
				->join("product_config_options as pco", "pco.id", "=", "pcos.config_id")
				->where("pcos.config_id", $k)->where("pcos.hidden", 0)->where("pco.hidden", 0)->where("pco.upgrade", 1),
				$currencyid, $billingcycle);
			if (judgeQuantity($option_type)) {
				if ($old_sub && $billingcycle !== "free") {
					if (judgeQuantityStage($option_type)) {
						$sum = quantityStagePrice($k, $currencyid, $qty, $billingcycle);
						$old_sub_pricing = $sum[0];
						$old_pricing_base = 0;
					} else {
						$old_pricing = self::firstRow(DB::table("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid));
						$old_pricing_base = (float) ($old_pricing[$billingcycle] ?? 0);
						$old_sub_pricing = bcmul($old_pricing_base, $qty, 20);
					}
				}
				$options = self::rows($optionQuery->select([
					"pco.id as oid", "pcos.id as sub_id", "pcos.option_name as suboption_name", "pcos.qty_minimum",
					"pcos.qty_maximum", "pco.option_type", "pco.option_name", "pco.qty_minimum as min",
					"pco.qty_maximum as max", "pco.is_discount", ...$priceColumns, "pco.is_rebate", "pco.qty_stage", "pco.unit",
				]));
				$option_filter = [];
				$diff_sub = $diff_sub_surplustime = 0;
				if (!empty($options[0])) {
					foreach ($options as $option) {
						$min = $option["qty_minimum"];
						$max = $option["qty_maximum"];
						if ($v >= 0 && $option["min"] <= $v && $v <= $option["max"] && $min <= $v && $v <= $max) {
							$new_sub_pricing = $billingcycle === "free" ? 0 : ($option[$billingcycle] ?? null);
							if (!is_numeric($new_sub_pricing) || $new_sub_pricing < 0) {
								if ($v == $qty && $old_subid == $option["sub_id"]) {
									continue;
								}
								return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
							}
							$new_sub_pricing = $new_sub_pricing > 0 ? $new_sub_pricing : 0;
							if (judgeQuantityStage($option["option_type"])) {
								$sum = quantityStagePrice($option["oid"], $currencyid, $v, $billingcycle);
								$new_sub_pricing_total = $sum[0];
							} else {
								if ($qty <= $v) {
									$new_sub_pricing_total = bcmul($new_sub_pricing, $v - $qty) + $old_sub_pricing;
								} else {
									$new_sub_pricing_total = bcmul($old_pricing_base, $v - $qty) + $old_sub_pricing;
								}
							}
							if ($is_zjmf_api) {
								$old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
								$new_sub_pricing_total = $new_sub_pricing_total * $host["upstream_price_value"] / 100;
							}
							if ($isResource) {
								$old_sub_pricing = $old_sub_pricing * $old_grade;
								$new_sub_pricing_total = $new_sub_pricing_total * $grade;
							}
							["recurring" => $diff_sub, "amount_due" => $diff_sub_surplustime] = $calculator->configurationDifference(
								$old_sub_pricing, $new_sub_pricing_total, $proration, 20
							);
							$old_option_total += $old_sub_pricing;
							$new_option_total += $new_sub_pricing_total;
							$option_filter["old_sub_pricing"] = $old_sub_pricing;
							$option_filter["old_sub_pricing_base"] = $old_sub_pricing;
							$option_filter["new_sub_pricing"] = $new_sub_pricing_total;
							$option_filter["new_sub_pricing_base"] = $new_sub_pricing_total;
							$option_filter["diff_sub"] = $diff_sub;
							$suboption_name = $option["suboption_name"];
							$option_name = $option["option_name"];
							$option_filter["id"] = $option["oid"];
							$option_filter["option_name"] = $this->configLabel($option_name);
							$option_filter["suboption_name"] = $this->configLabel($suboption_name);
							$option_filter["old_qty"] = $qty . $option["unit"];
							$option_filter["qty"] = $v;
							$option_filter["option_type"] = $option["option_type"];
							$option_filter["is_discount"] = $option["is_discount"];
							$option_filter["suboption_price"] = $new_sub_pricing;
							$new_suboption_id = $option["sub_id"];
							$option_filter["suboption_id"] = $new_suboption_id;
							$option_filter["diff_sub_pricing"] = $diff_sub_surplustime;
							$option_filter["old_suboption_id"] = $old_subid;
							$option_filter["is_rebate"] = $option["is_rebate"];
							$option_filter["qty_stage"] = $option["qty_stage"];
							$option_filter["unit"] = $option["unit"];
							$option_filter["oid"] = $option["oid"];
							break;
						}
					}
				}
				if (!empty($option_filter)) {
					if ($v != $qty) {
						$paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
						$upgrade_item = ["original_value" => $k . "=>" . $old_subid . ":" . $qty, "new_value" => $new_suboption_id . ":" . $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "(" . $host["domain"] . ")" . "\n" . $option_filter["option_name"] . "数量:" . $qty . " => " . $v, "upgrade_description" => $option_name . ":" . $old_sub_option . "(" . $qty . ")=>" . $suboption_name . "(" . $v . ")"];
						$option_filter["upgrade_item"] = $upgrade_item;
						$diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
						$alloption[] = $option_filter;
					} else {
						$option_filter["upgrade_item"] = [];
					}
				} elseif ($v > 0 && $v != $qty) {
					return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
				}
			} else {
				if (!$old_sub && judgeYesNo($option_type) && !array_key_exists($k, $base_configoptions)) {
					continue;
				}
				if ($old_sub && $billingcycle !== "free") {
					$old_pricing = self::firstRow(DB::table("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid));
					$old_sub_pricing = (float) ($old_pricing[$billingcycle] ?? 0);
				}
				if (judgeYesNo($option_type) && in_array($k, $diff_configoptions_yes) && $qty == 0) {
					$old_sub_pricing = 0;
					$is_yes = true;
				}
				if ($v) {
					$option = self::firstRow($optionQuery->where("pcos.id", $v)->select([
						"pco.id as oid", "pcos.option_name as suboption_name", "pco.option_type", "pco.option_name",
						"pcos.id as suboption_id", "pco.is_discount", ...$priceColumns, "pco.is_rebate", "pco.qty_stage", "pco.unit",
					]));
					if ($option) {
						$is_no = judgeYesNo($option_type) && in_array($k, $diff_configoptions) && $qty == 1;
						$new_sub_pricing = $billingcycle === "free" || $is_no ? 0 : ($option[$billingcycle] ?? null);
						if (!is_numeric($new_sub_pricing) || $new_sub_pricing < 0) {
							if ($v == $old_subid && !$is_yes && !$is_no) {
								continue;
							}
							return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
						}
						$new_sub_pricing = $new_sub_pricing > 0 ? $new_sub_pricing : 0;
						if ($is_zjmf_api) {
							$old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
							$new_sub_pricing = $new_sub_pricing * $host["upstream_price_value"] / 100;
						}
						if ($isResource) {
							$old_sub_pricing = $old_sub_pricing * $old_grade;
							$new_sub_pricing = $new_sub_pricing * $grade;
						}
						["recurring" => $diff_sub, "amount_due" => $diff_sub_surplustime] = $calculator->configurationDifference(
							$old_sub_pricing, $new_sub_pricing, $proration, 2
						);
						$old_option_total += $old_sub_pricing;
						$new_option_total += $new_sub_pricing;
						$option["old_sub_pricing"] = $old_sub_pricing;
						$option["old_sub_pricing_base"] = $old_sub_pricing;
						$option["new_sub_pricing"] = $new_sub_pricing;
						$option["new_sub_pricing_base"] = $new_sub_pricing;
						$option["diff_sub"] = $diff_sub;
						$suboption_name = $option["suboption_name"];
						$suboption_name = $this->configLabel($suboption_name);
						$option["suboption_name"] = $is_no ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $suboption_name)));
						$option_name = $option["option_name"];
						$option_name = $this->configLabel($option_name);
						$option["option_name"] = implode(" ", explode("^", $option_name));
						$option["diff_sub_pricing"] = $diff_sub_surplustime;
						$option["old_suboption_id"] = $old_subid;
						$option["suboption_price"] = $new_sub_pricing;
						unset($option[$billingcycle]);
						if ($v != $old_subid || $is_no || $is_yes) {
							$paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
							$upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => judgeYesNo($option_type) ? $v . ":" . ($is_yes ? 1 : 0) : $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $suboption_name . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $suboption_name];
							$option["upgrade_item"] = $upgrade_item;
							$old_sub_option = $this->configLabel($old_sub_option);
							$option["old_suboption_name"] = $is_yes ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $old_sub_option)));
							$diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
						} else {
							$option["upgrade_item"] = [];
						}
						$alloption[] = $option;
					} elseif (array_key_exists($k, $base_configoptions)) {
						return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
					}
				} else {
					$diff_sub = bcsub(0, $old_sub_pricing, 2);
					if ($billingcycle == "onetime" || $billingcycle == "free") {
						$diff_sub_surplustime = $diff_sub;
					} else {
						$diff_sub_surplustime = bcmul($diff_sub, $proration);
					}
					$tmp = $options1;
					$option_name = $tmp["option_name"];
					$option_name = $this->configLabel($option_name);
					$option = [];
					$option["old_sub_pricing"] = $old_sub_pricing;
					$option["old_sub_pricing_base"] = $old_sub_pricing;
					$option["new_sub_pricing"] = 0;
					$option["new_sub_pricing_base"] = 0;
					$option["diff_sub"] = 0;
					$option["id"] = $k;
					$option["option_type"] = $tmp["option_type"];
					$option["option_name"] = implode(" ", explode("^", $option_name)) ?? "";
					$option["suboption_name"] = "";
					$option["suboption_id"] = "";
					$option["diff_sub_pricing"] = $diff_sub_surplustime;
					$option["old_suboption_id"] = $old_subid ?? "";
					$option["suboption_price"] = number_format(0, 2);
					$option["is_discount"] = $tmp["is_discount"];
					$option["is_rebate"] = $tmp["is_rebate"];
					$option["qty_stage"] = $tmp["qty_stage"];
					$option["unit"] = $tmp["unit"];
					$upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => $v, "recurring_change" => 0, "paid" => "Y", "amountdue" => 0, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $option["suboption_name"] . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $option["suboption_name"]];
					$option["upgrade_item"] = $upgrade_item;
					$option["old_suboption_name"] = $old_sub_option;
					$alloption[] = $option;
				}
			}
		}
		$flag = getSaleProductUser($host["pid"], $uid);
		$hostPromo = self::firstRow(DB::table("host as a")->select("b.code")
			->leftJoin("promo_code as b", "a.promoid", "=", "b.id")->where("a.id", $hid));
		$oldPromo = null;
		if (!empty($hostPromo["code"])) {
			$result = $this->checkUpgradePromo($hostPromo["code"], $hid, "", "", "option", true);
			if ($result["status"] == 200) {
				$oldPromo = $result["data"];
			}
		}
		$newPromo = null;
		if ($promo_code) {
			$result = $this->checkUpgradePromo($promo_code, $hid);
			if ($result["status"] == 200 && in_array($result["data"]["type"], ["percent", "fixed"], true)) {
				$newPromo = $result["data"];
			}
		}
		$quote = $calculator->calculateConfiguration(
			$alloption, $diff_pricing, $old_option_total, $new_option_total, $flag, (bool) getEdition(),
			$proration, $oldPromo, $newPromo
		);

		[$allOptions, $changes, $downgradeDescription] = $this->projectConfigurationQuote($quote, $promo_code);
		$data["currency"] = $currency;
		$data["name"] = $host["name"] . "(" . $host["domain"] . ")";
		$data["payment"] = $host["payment"];
		$data["flag"] = $host["flag"];
		$data["gateway"] = gateway_list();
		$data["saleproducts"] = $quote["saleproducts"];
		$data["discount"] = $quote["discount"];
		$data["subtotal"] = $quote["subtotal"];
		$data["total"] = $total = $quote["total"];
		$data["promo_code"] = $promo_code ?: "";
		$data["configoptions"] = $configoptions;
		$data["alloption"] = $allOptions;
		$data["billingcycle"] = $billingcycle;
		$data["billingcycle_zh"] = config("billing_cycle")[$billingcycle] ?? $billingcycle;
		$data["has_renew"] = $this->renewInvoices($hid);
		if (!$checkout) {
			return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
		}
		if (!$changes) {
			return ["status" => 400, "msg" => lang("请选择配置项")];
		}
		$writer = app(UpgradeOrderWriter::class);
		try {
			$order = $writer->writeConfigurationOrder(
				$hid, $uid, $payment, $total, (string) $promo_code, $newPromo !== null, $data["name"],
				$changes, $flag ? $quote["invoice_sale_discount"] : null
			);
		} catch (\Exception $e) {
			return ["status" => 400, "msg" => lang("CHECKOUT FAIL") . $e->getMessage()];
		}

		if ($total <= 0) {
			$writer->recordConfigurationDowngrade($hid, $uid, $payment, $total, $currency, $product_name, $downgradeDescription);
			$completed = true;
			foreach ($order["upgrade_ids"] as $upgradeId) {
				$completed = $this->doUpgrade($upgradeId) && $completed;
			}
			return ["status" => 1001, "msg" => $completed ? lang("BUY SUCCESS") : "结算完成，模块升降级待确认", "data" => ["orderid" => $order["order_id"]]];
		}
		return ["status" => 200, "data" => ["invoiceid" => $order["invoice_id"], "orderid" => $order["order_id"]]];
	}

	private function projectConfigurationQuote(array $quote, $promoCode): array
	{
		$allOptions = [];
		$changes = [];
		$downgradeDescription = "配置项降级:";
		foreach ($quote["options"] as $index => $option) {
			if (empty($option["upgrade_item"])) {
				continue;
			}
			foreach (["old_sub_pricing", "new_sub_pricing", "old_sub_pricing_base", "new_sub_pricing_base"] as $amountField) {
				$option[$amountField] = bcsub($option[$amountField], 0, 2);
			}
			$option["qty"] = ($option["qty"] ?? "") . $option["unit"];
			if (isset($option["upgrade_item"]["item_discount"])) {
				$option["upgrade_item"]["discount_description"] = $option["option_name"] . lang("OPTIONS_UPGRADE_USE_PROMO") . ":" . $promoCode;
			}
			$allOptions[] = $option;
			$changes[] = [
				"item" => $option["upgrade_item"],
				"invoice_amount" => $quote["invoice_amounts"][$index] ?? $option["upgrade_item"]["amountdue"],
			];
			$downgradeDescription .= $option["upgrade_item"]["upgrade_description"] . "\n";
		}
		return [$allOptions, $changes, $downgradeDescription];
	}
	public function checkUpgradePromo($promo_code, $hid, $new_pid = "", $new_billingcycle = "", $type = "option", $orgin = false)
	{
		if (empty($promo_code)) {
			return ["status" => 400, "msg" => lang("未检测到优惠码")];
		}
		$host = self::firstRow(DB::table("host as h")->select("h.uid", "h.billingcycle", "p.id as pid")->leftJoin("products as p", "h.productid", "=", "p.id")->leftJoin("product_groups as pg", "pg.id", "=", "p.gid")->where("h.id", $hid));
		$pid = $host["pid"];
		$billingcycle = $host["billingcycle"];
		$uid = request()->uid;
		if (!$uid) {
			return ["status" => 400, "msg" => lang("PLEASE_LOGIN_AGAIN")];
		}
		$promo = self::firstRow(DB::table("promo_code")->where("code", $promo_code));
		if (empty($promo)) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_NO_EXIST")];
		}
		if ($promo["start_time"] && time() < $promo["start_time"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_NOT_START")];
		}
		if ($promo["expiration_time"] != "0" && time() > $promo["expiration_time"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_EXPIRED")];
		}
		if ($promo["max_times"] > 0 && $promo["used"] >= $promo["max_times"]) {
			return ["status" => 400, "msg" => lang("PROMO_CODE_HAS_EXCEEDING_MAX_TIMES")];
		}
		if ($promo["once_per_client"]) {
			$promocount = DB::table("orders")->where("status", "Active")->where("uid", $uid)->where("promo_code", $promo_code)->count("id");
			if ($promocount > 0) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_ONLY_ONCE_FOR_EVERYONE")];
			}
		}
		$appliesto = explode(",", $promo["appliesto"]);
		if (!empty($new_pid)) {
			if (count($appliesto) && $appliesto[0] && !in_array($new_pid, $appliesto)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_INAPPLICABILITY_PRODUCT")];
			}
			$requires = explode(",", $promo["requires"]);
			if (count($requires) && $requires[0] && !in_array($pid, $requires)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_REQUIRE_PRODUCT")];
			}
		} else {
			if (count($appliesto) && $appliesto[0] && !in_array($pid, $appliesto)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_INAPPLICABILITY_PRODUCT")];
			}
		}
		$cycle = explode(",", $promo["cycles"]);
		if (!empty($new_billingcycle)) {
			if (count($cycle) && $cycle[0] && !in_array($new_billingcycle, $cycle)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_APPLY_BILLINGCYLCE")];
			}
		} else {
			if (count($cycle) && $cycle[0] && !in_array($billingcycle, $cycle)) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_APPLY_BILLINGCYLCE")];
			}
		}
		if ($type == "option") {
			if ($promo["lifelong"] == 0 && !$orgin) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_UPGRADS_OPTIONS")];
			}
		}
		if ($type == "product") {
			if (empty($appliesto[0])) {
				return ["status" => 400, "msg" => lang("PROMO_CODE_CAN_NOT_UPGRADS_PRODUCT")];
			}
		}
		return ["status" => 200, "data" => $promo];
	}
	public function doUpgrade($upgrade_id)
	{
		$upgradeId = (int) $upgrade_id;
		$result = DB::transaction(function () use ($upgradeId) {
			$upgrade = self::firstRow(DB::table("upgrades")->where("id", $upgradeId)->lockForUpdate());
			if (!$upgrade) {
				return false;
			}
			if ($upgrade["status"] === "Completed") {
				return true;
			}
			$map = new RunMap();
			if ($map->findRecord((int) $upgrade["relid"], 6, $upgradeId) !== null) {
				return false;
			}

			$hid = $upgrade["relid"];
			$tmp = self::firstRow(DB::table("host")->where("id", $hid)->lockForUpdate());
			if (!$tmp) {
				return false;
			}
			$params = [];
			$configoptions = self::rows(DB::table("host_config_options")->where("relid", $hid));
			foreach ($configoptions as $v) {
				$option = self::firstRow(DB::table("product_config_options")->select("option_type", "option_name")->where("id", $v["configid"]));
				if (!$option) {
					continue;
				}
				if (!judgeQuantity($option["option_type"])) {
					$name = DB::table("product_config_options_sub")->where("id", $v["optionid"])->value("option_name");
					$params["configoptions"][explode("|", $option["option_name"])[0]] = explode("|", $name ?? "")[0];
				} else {
					$params["configoptions"][explode("|", $option["option_name"])[0] ?? $option["option_name"]] = $v["qty"];
				}
			}
			$old_billingcycle = $tmp["billingcycle"];
			$uid = $upgrade["uid"];
			$is_config = false;
			$is_upstream_product = false;
			$currentProduct = self::firstRow(DB::table("products")->where("id", $tmp["productid"]));
			$binding = HostUpstreamBinding::apply($tmp, $currentProduct);
			if ($upgrade["type"] == "product") {
				$new_pid = $upgrade["new_value"];
				$old_pid = $upgrade["original_value"];
				$new_billingcycle = $upgrade["new_cycle"];
				$new_amount = $upgrade["new_recurring_amount"];
				$host_data = ["productid" => $new_pid, "billingcycle" => $new_billingcycle, "amount" => $new_amount];
				$new_product = self::firstRow(DB::table("products")->where("id", $new_pid)->lockForUpdate());
				if ((int) $tmp["productid"] !== (int) $old_pid || !$new_product
					|| !self::canChangeProductBinding($binding, $new_product)) {
					return false;
				}
				// Keep the original routing active until the module acknowledges the change.
				$host_data += HostUpstreamBinding::snapshot($binding);
				$driver = HostUpstreamBinding::driver($new_product["api_type"] ?? null);
				$is_upstream_product = in_array($driver, ["zjmf_api", "resource"], true);
				$params["target_upstream_binding"] = ["id" => (int) $new_pid, "productid" => (int) $new_pid]
					+ array_intersect_key($new_product, HostUpstreamBinding::FIELDS);
				$params["source_upstream_binding"] = HostUpstreamBinding::identity($binding);
				$vserverid = DB::table("customfields as a")->leftJoin("customfieldsvalues as b", "a.id", "=", "b.fieldid")->where("a.type", "product")->where("a.relid", $old_pid)->where("a.fieldname", "vserverid")->where("b.relid", $hid)->value("b.value");
				$params["customfields"]["vserverid"] = intval($vserverid);
				if ($old_billingcycle == "free" || $old_billingcycle == "onetime") {
					$pay_type = json_decode($new_product["pay_type"], true);
					$timing = BillingCycleTiming::forProduct(is_array($pay_type) ? $pay_type : [], $new_billingcycle);
					if ($timing === null) {
						return false;
					}
					$next_time = getNextTime($new_billingcycle, $timing["number"], 0, $timing["unit"]);
					if ($next_time === false) {
						return false;
					}
					$host_data["nextduedate"] = $next_time;
					$host_data["nextinvoicedate"] = $next_time;
				}
				if ($new_billingcycle == "free" || $new_billingcycle == "onetime") {
					$host_data["nextduedate"] = 0;
					$host_data["nextinvoicedate"] = 0;
				}
				$currency_id = priorityCurrency($uid);
				$new_option_prices = $this->getProductUpgradeConfig($hid, $new_pid, $new_billingcycle, $currency_id);
				foreach ($new_option_prices as $option) {
					if (!$option["hidden"] && $option["selrecurring"] === null) {
						return false;
					}
				}
				$flags = getSaleProductUser($new_pid, $uid);
				if ($flags) {
					$hh = self::firstRow(DB::table("host")->select("flag")->where("id", $hid)->where("flag", 1));
					if (empty($hh["flag"])) {
						$res = DB::table("host")->where("id", $hid)->update(["flag" => 1]);
					}
				}
				DB::table("host")->where("id", $hid)->update($host_data);
				$olds = self::rows(DB::table("host_config_options as a")->select("b.option_type", "b.id as configid", "a.optionid", "a.qty", "c.option_name")->leftJoin("product_config_options as b", "a.configid", "=", "b.id")->leftJoin("product_config_options_sub as c", "a.optionid", "=", "c.id")->where("a.relid", $hid));
				foreach ($olds as $v) {
					if (judgeOs($v["option_type"]) && $v["option_name"] !== null) {
						$os_id_old = explode("|", $v["option_name"])[0];
						foreach ($new_option_prices as &$vv) {
							if (judgeOs($vv["optiontype"])) {
								$os_subs = self::rows(DB::table("product_config_options_sub")->where("config_id", $vv["id"]));
								foreach ($os_subs as $vvv) {
									if (explode("|", $vvv["option_name"])[0] == $os_id_old) {
										$vv["selsubid"] = $vvv["id"];
									}
								}
							}
						}
					}
				}
				DB::table("host_config_options")->where("relid", $hid)->delete();
				foreach ($new_option_prices as $configoption) {
					if ($configoption["selsubid"] === null) {
						continue;
					}
					$insert_data = ["relid" => $hid, "configid" => $configoption["id"], "optionid" => $configoption["selsubid"]];
					if (judgeQuantity($configoption["optiontype"])) {
						$insert_data["qty"] = $configoption["selectedqty"];
					}
					DB::table("host_config_options")->insertGetId($insert_data);
				}
				$new_product = self::firstRow(DB::table("products")->select("stock_control")->where("id", $new_pid));
				if (isset($new_product["stock_control"]) && $new_product["stock_control"]) {
					DB::table("products")->where("id", $new_pid)->decrement("qty");
				}
				$old_product = self::firstRow(DB::table("products")->select("stock_control")->where("id", $old_pid));
				if (isset($old_product["stock_control"]) && $old_product["stock_control"]) {
					DB::table("products")->where("id", $old_pid)->increment("qty");
				}
				$old_fieldids = self::rows(DB::table("customfields")->select("id", "fieldname")->where("type", "product")->where("relid", $old_pid));
				foreach ($old_fieldids as $ov) {
					$new_fieldid = DB::table("customfields")->where("type", "product")->where("relid", $new_pid)->where("fieldname", $ov["fieldname"])->value("id");
					if ($new_fieldid) {
						DB::table("customfieldsvalues")->where("fieldid", $ov["id"])->where("relid", $hid)->update(["fieldid" => $new_fieldid, "update_time" => time()]);
					}
				}
			} elseif ($upgrade["type"] == "configoptions") {
				$is_config = true;
				$original_value = $upgrade["original_value"];
				$new_value = $upgrade["new_value"];
				$config_id = explode("=>", $original_value)[0];
				$recurring_change = $upgrade["recurring_change"];
				$option_type = DB::table("product_config_options")->where("id", $config_id)->value("option_type");
				$count = DB::table("host_config_options")->where("relid", $hid)->where("configid", $config_id)->count();
				if (!$count) {
					if (judgeQuantity($option_type) || judgeYesNo($option_type)) {
						$host_config_options_data = ["relid" => $hid, "configid" => $config_id, "optionid" => explode(":", $new_value)[0], "qty" => explode(":", $new_value)[1]];
					} else {
						$host_config_options_data = ["relid" => $hid, "configid" => $config_id, "optionid" => $new_value];
					}
					DB::table("host_config_options")->insert($host_config_options_data);
				} else {
					if (judgeQuantity($option_type) || judgeYesNo($option_type)) {
						DB::table("host_config_options")->where("relid", $hid)->where("configid", $config_id)->update(["optionid" => explode(":", $new_value)[0], "qty" => explode(":", $new_value)[1]]);
					} else {
						if ($new_value) {
							DB::table("host_config_options")->where("relid", $hid)->where("configid", $config_id)->update(["optionid" => $new_value]);
						} else {
							DB::table("host_config_options")->where("relid", $hid)->where("configid", $config_id)->delete();
						}
					}
				}
				$flags = getSaleProductUser($tmp["productid"], $uid);
				if ($flags) {
					$hh = self::firstRow(DB::table("host")->select("flag")->where("id", $hid)->where("flag", 1));
					if (empty($hh["flag"])) {
						$res = DB::table("host")->where("id", $hid)->update(["flag" => 1]);
					}
				}
				DB::table("host")->where("id", $hid)->increment("amount", $recurring_change);
			}
			$promo_code = DB::table("orders")->where("id", $upgrade["order_id"])->value("promo_code");
			if ($promo_code) {
				$promo = self::firstRow(DB::table("promo_code")->select("id", "type", "recurring", "value")->where("code", $promo_code));
				DB::table("host")->where("id", $hid)->update(["promoid" => $promo["id"]]);
			} else {
				DB::table("host")->where("id", $hid)->update(["promoid" => 0]);
			}
			$source = in_array($binding["api_type"], ["zjmf_api", "resource"], true) ? 400 : 300;
			$operation = [
				"host_id" => (int) $hid, "paid_operation_id" => $upgradeId,
				"active_type_param" => [$params, (int) $is_config, (int) $is_upstream_product],
				"description" => "已付款，等待模块升降级 Host ID:{$hid}",
			];
			if (DcimUpgradeProgress::tracks($binding)) {
				$operation["dcim_upgrade"] = DcimUpgradeProgress::snapshot((int) $hid, HostUpstreamBinding::forHost((int) $hid));
			}
			if (!$map->saveMap($operation, 0, $source, 6)) {
				throw new \RuntimeException("Unable to record paid upgrade");
			}
			DB::table("upgrades")->where("id", $upgradeId)->update(["paid" => "Y"]);
			return (int) $hid;
		});
		if (is_bool($result)) {
			return $result;
		}

		return ($this->completePaidUpgrade($upgradeId, $result)["status"] ?? 400) == 200;
	}

	public function completePaidUpgrade(int $upgradeId, int $hostId, bool $isAdmin = false): array
	{
		$deadline = microtime(true) + DcimUpgradeProgress::ATTEMPT_SECONDS;
		$lock = Cache::lock("zjmf:paid-upgrade:" . $upgradeId, 300);
		if (!$lock->get()) {
			return ["status" => 409, "msg" => "产品升降级正在处理"];
		}
		try {
			$upgrade = self::firstRow(DB::table("upgrades")->where("id", $upgradeId)->where("relid", $hostId)->where("paid", "Y"));
			if (!$upgrade) {
				return ["status" => 400, "msg" => "升降级记录不存在或未付款"];
			}
			if ($upgrade["status"] === "Completed") {
				return ["status" => 200, "msg" => "升降级已完成"];
			}
			$map = new RunMap();
			$record = $map->findRecord($hostId, 6, $upgradeId);
			if (!$record) {
				return ["status" => 400, "msg" => "缺少升降级模块执行记录"];
			}
			$storedState = $record["active_type_param"];
			$operation = json_decode($storedState, true);
			$dcimState = $operation["dcim_upgrade"] ?? null;
			if (!empty($operation["module_acknowledged"]) && !is_array($dcimState)) {
				return ["status" => 400, "msg" => "模块已完成，请核对本地升降级状态"];
			}
			$arguments = $operation["arguments"] ?? null;
			if (!is_array($arguments) || count($arguments) !== 3) {
				return ["status" => 400, "msg" => "升降级模块参数无效"];
			}
			[$params, $isConfig, $isUpstreamProduct] = $arguments;
			$target = null;
			$sourceBinding = null;
			if ($upgrade["type"] === "product") {
				$host = HostUpstreamBinding::forHost($hostId);
				if (!$host || (int) $host["productid"] !== (int) $upgrade["new_value"]) {
					return ["status" => 400, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$sourceBinding = HostUpstreamBinding::identity($host);
				if (($params["source_upstream_binding"] ?? $sourceBinding) !== $sourceBinding) {
					return ["status" => 400, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$target = $params["target_upstream_binding"] ?? null;
				if ($target === null) {
					// An older pending operation has no captured target. Verify it against its original plan.
					$target = self::firstRow(DB::table("products")->where("id", $upgrade["new_value"]));
					$source = self::firstRow(DB::table("products")->where("id", $upgrade["original_value"]));
					if (!$source || !$target || !self::canChangeProductBinding(array_replace($host, array_intersect_key($source, HostUpstreamBinding::FIELDS)), $target)) {
						return ["status" => 400, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
					}
				}
				if (!is_array($target) || (int) ($target["id"] ?? 0) !== (int) $upgrade["new_value"]
					|| !self::canChangeProductBinding($host, $target)) {
					return ["status" => 400, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$isUpstreamProduct = (int) in_array(HostUpstreamBinding::driver($target["api_type"] ?? null), ["zjmf_api", "resource"], true);
				$params["target_upstream_binding"] = ["id" => (int) $target["id"], "productid" => (int) $target["id"]]
					+ array_intersect_key($target, HostUpstreamBinding::FIELDS);
				$params["source_upstream_binding"] = $sourceBinding;
				$arguments = [$params, $isConfig, $isUpstreamProduct];
			}
			$persist = function (array $changes, array $attributes = []) use (&$storedState, &$operation, $arguments, $record): void {
				$state = array_replace($operation, ["arguments" => $arguments], $changes);
				$encoded = json_encode($state, JSON_THROW_ON_ERROR);
				if ($encoded !== $storedState && DB::table("run_maping")->where("id", $record["id"])
					->where("active_type_param", $storedState)
					->update(["active_type_param" => $encoded, "last_execute_time" => time()] + $attributes) !== 1) {
					throw new \RuntimeException("Unable to record paid upgrade progress");
				}
				$storedState = $encoded;
				$operation = $state;
			};
			$progress = is_array($dcimState)
				? new DcimUpgradeProgress($hostId, $dcimState, $deadline, static fn (array $state) => $persist(["dcim_upgrade" => $state]))
				: null;
			$currentHost = $host ?? HostUpstreamBinding::forHost($hostId);
			if ($progress === null && $currentHost && DcimUpgradeProgress::tracks($currentHost)) {
				return ["status" => 400, "msg" => "历史 DCIM 升降级缺少远端执行记录，请先核对已执行的步骤"];
			}

			$acknowledged = !empty($operation["module_acknowledged"]);
			$completed = false;
			$acknowledge = function () use ($hostId, $target, $sourceBinding, $upgradeId, $record, $progress, $persist, &$acknowledged, &$completed): bool {
				$persist(["module_acknowledged" => true], [
					"description" => "模块已确认升降级，等待本地状态更新 Host ID:{$hostId}",
				]);
				$acknowledged = true;
				$completed = $this->finishPaidModule($hostId, $target, $sourceBinding, $upgradeId, (int) $record["id"], $progress);

				return $completed;
			};
			try {
				$progress?->guard();
				if ($acknowledged) {
					$result = $acknowledge()
						? ["status" => 200, "msg" => "升降级已完成"] : ["status" => 409, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
				} else {
					$module = app(Host::class);
					$module->is_admin = $isAdmin;
					$result = $progress === null
						? $module->changePackage($hostId, $params, $isConfig, $isUpstreamProduct, $upgradeId, $acknowledge)
						: $module->changePackage($hostId, $params, $isConfig, $isUpstreamProduct, $upgradeId, $acknowledge, $progress);
				}
			} catch (DcimUpgradeException $e) {
				$result = ["status" => 409, "msg" => $e->getMessage(), "upgrade_state" => $e->state];
			} catch (\Throwable $e) {
				report($e);
				$result = ["status" => 400, "msg" => "模块结果待确认"];
			}
			if (!$acknowledged) {
				$description = "已付款，模块升降级待处理 Host ID:{$hostId}，" . ($result["msg"] ?? "");
				if ($progress !== null) {
					DB::table("run_maping")->where("id", $record["id"])->where("active_type_param", $storedState)
						->update(["description" => mb_substr($description, 0, 320), "last_execute_time" => time()]);
				} else {
					$map->saveMap([
						"host_id" => $hostId, "paid_operation_id" => $upgradeId, "active_type_param" => $arguments,
						"description" => $description,
					], 0, $record["from_type"], 6);
				}
			}

			if ($completed) {
				$event = match ($upgrade["type"]) {
					"product" => "after_product_upgrade",
					"configoptions" => "after_config_upgrade",
					default => null,
				};
				try {
					if ($event !== null) {
						hook($event, ["upgradeId" => $upgradeId]);
					}
					$host = self::firstRow(DB::table("host as a")
						->leftJoin("products as b", "a.productid", "=", "b.id")->select("b.upgrade_email")->where("a.id", $hostId));
					if (!empty($host["upgrade_email"])) {
						(new Email())->sendEmail($host["upgrade_email"], $hostId);
					}
				} catch (\Throwable $e) {
					report($e);
				}
			}
			return $result;
		} finally {
			$lock->release();
		}
	}

	private function finishPaidModule(int $hostId, ?array $target, ?array $sourceBinding, int $upgradeId, int $recordId, ?DcimUpgradeProgress $progress): bool
	{
		$complete = function () use ($hostId, $target, $sourceBinding, $upgradeId, $recordId): bool {
			if ($target !== null) {
				$current = self::firstRow(DB::table("host")->where("id", $hostId)->where("productid", $target["id"])->lockForUpdate());
				if (!$current || HostUpstreamBinding::identity(HostUpstreamBinding::apply($current)) !== $sourceBinding) {
					return false;
				}
				if ($snapshot = HostUpstreamBinding::snapshot($target)) {
					DB::table("host")->where("id", $hostId)->update($snapshot);
				}
			}
			DB::table("upgrades")->where("id", $upgradeId)->update(["status" => "Completed"]);
			DB::table("run_maping")->where("id", $recordId)
				->update(["status" => 1, "description" => "模块升降级完成 Host ID:{$hostId}"]);

			return true;
		};
		if ($progress === null) {
			return DB::transaction($complete);
		}
		$completed = false;
		$progress->sync(function () use ($complete, &$completed): void {
			$completed = $complete();
		});

		return $completed;
	}

	public function allowUpgradeProducts($pid)
	{
		return DB::table("product_upgrade_products")->where("product_id", $pid)->pluck("upgrade_product_id")->all();
	}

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

	private static function usesSameLocalModule(array $host, array $target): bool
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

	private static function canChangeResourceBinding(array $host, array $target, bool $runModule, bool $sameSupplier): bool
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
	public function getProductUpgradeConfig($hid, $pid, $billingcycle, $currencyid)
	{
		$cart = new Cart();
		$setupfeecycle = $cart->changeCycleToupfee($billingcycle);
		$newoptions = array_values(crossProductUpgrade($hid, $pid));
		$newconfigoptions = [];
		foreach ($newoptions as $kkk => $newoption) {
			$newoption = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $newoption);
			$newoptionid = $newoption["id"];
			$newoptionname = $newoption["option_name"];
			$newoptiontype = $newoption["option_type"];
			$newoptionhidden = $newoption["hidden"];
			$newoptionqtymin = $newoption["qty_minimum"];
			$newoptionqtymax = $newoption["qty_maximum"] ?? null;
			if (strpos($newoptionname, "|")) {
				$newoptionname = trim(explode("|", $newoptionname)[1]);
			}
			$suboptionsarray = [];
			$selname = $selsuboptionname = $selsetup = $selrecurring = "";
			$selsubid = null;
			$selectedqty = 0;
			$foundpreselectedvalue = false;
			if (judgeQuantity($newoption["option_type"])) {
				$selectedvalue = $newoption["qty_minimum"];
			} else {
				$selectedvalue = $newoption["sub_id"];
			}
			if ($newoptiontype == "3") {
				$newsuboption = self::firstRow(DB::table("product_config_options_sub")->where("config_id", $newoptionid));
				if (!$newsuboption) {
					continue;
				}
				$newsuboption = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $newsuboption);
				$newsuboptionid = $newsuboption["id"];
				$newsuboptionhidden = $newsuboption["hidden"];
				$newsuboptionname = $newsuboption["option_name"];
				if (strpos($newsuboptionname, "|")) {
					$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
				}
				$newsuboptionpricing = $billingcycle === "free" ? [] : self::firstRow(DB::table("pricing")
					->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $newsuboptionid));
				$newsuboptionsetupfee = $billingcycle === "free" ? 0 : ($newsuboptionpricing[$setupfeecycle] ?? null);
				$newsuboptionprice = $billingcycle === "free" ? 0 : ($newsuboptionpricing[$billingcycle] ?? null);
				if (!is_numeric($newsuboptionprice) || $newsuboptionprice < 0 || !is_numeric($newsuboptionsetupfee)) {
					if (!$selectedvalue) {
						continue;
					}
					$selrecurring = null;
				}
				$opnameonly = $newsuboptionname;
				if ($newsuboptionprice > 0) {
					$newsuboptionname .= " " . $newsuboptionprice;
				}
				$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
				if ($selrecurring !== null) {
					$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
				}
				if (!$selectedvalue) {
					$selectedvalue = 0;
				}
				$selectedqty = $selectedvalue;
				$selsubid = $selrecurring === null ? null : $newsuboptionid;
				$selname = lang("NO");
				if ($selectedqty) {
					$selname = lang("YES");
					$selsuboptionname = $newsuboptionname;
					$selsetup = $newsuboptionsetupfee;
					$selrecurring = $selsubid === null ? null : $newsuboptionprice;
				}
			} else {
				if (judgeQuantity($newoptiontype)) {
					$newsuboptions = $this->pricedUpgradeSuboptions($newoptionid, $currencyid, $billingcycle, $setupfeecycle);
					$exist = false;
					foreach ($newsuboptions as $newsuboption) {
						$newsuboption = array_map(function ($v) {
							return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
						}, $newsuboption);
						$newsuboptionid = $newsuboption["config_sub_id"];
						$newsuboptionhidden = $newsuboption["hidden"];
						$newsuboptionname = $newsuboption["option_name"];
						$newsuboptionqtymin = $newsuboption["qty_minimum"];
						$newsuboptionqtymax = $newsuboption["qty_maximum"];
						$newsuboptionsetupfee = $newsuboption[$setupfeecycle] ?? 0;
						$newsuboptionprice = $newsuboption[$billingcycle] ?? 0;
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						if (!is_numeric($selectedvalue) || $selectedvalue < 0) {
							$selectedvalue = $newoptionqtymin;
							if ($newsuboptionqtymin == $newoptionqtymin) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newoptionqtymin > 0 && $selectedvalue < $newoptionqtymin) {
							$selectedvalue = $newoptionqtymin;
							if ($newsuboptionqtymin == $newoptionqtymin) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newoptionqtymax > 0 && $newoptionqtymax < $selectedvalue) {
							$selectedvalue = $newoptionqtymax;
							if ($newsuboptionqtymax == $newoptionqtymax) {
								$selectedqty = $selectedvalue;
								$selsubid = $newsuboptionid;
								$selsuboptionname = $newsuboptionname;
								$selsetup = $newsuboptionsetupfee * $selectedqty;
								$selrecurring = $newsuboptionprice * $selectedqty;
								$opnameonly = $newsuboptionname;
								if ($newsuboptionprice > 0) {
									$newsuboptionname .= " " . $newsuboptionprice;
								}
								$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
								$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
								$exist = true;
							}
						}
						if ($newsuboptionqtymin <= $selectedvalue && $selectedvalue <= $newsuboptionqtymax) {
							$selectedqty = $selectedvalue;
							$selsubid = $newsuboptionid;
							$selsuboptionname = $newsuboptionname;
							$selsetup = $newsuboptionsetupfee * $selectedqty;
							$selrecurring = $newsuboptionprice * $selectedqty;
							$opnameonly = $newsuboptionname;
							if ($newsuboptionprice > 0) {
								$newsuboptionname .= " " . $newsuboptionprice;
							}
							$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
							$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice, "salerecurring" => null];
							$exist = true;
						}
					}
					if (!empty($newsuboptions[0]) && !$exist) {
						$first = $newsuboptions[0];
						$newsuboptionsetupfee = $first[$setupfeecycle] ?? 0;
						$newsuboptionprice = $first[$billingcycle] ?? 0;
						$newsuboptionhidden = $first["hidden"];
						$selectedqty = $newoptionqtymin;
						$selsetup = $newsuboptionsetupfee * $selectedqty;
						$selrecurring = $newsuboptionprice * $selectedqty;
						$selsubid = $newsuboptionid = $first["config_sub_id"];
						$newsuboptionname = htmlspecialchars_decode($first["option_name"], ENT_QUOTES);
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						$selsuboptionname = $newsuboptionname;
						$opnameonly = $newsuboptionname;
						if ($newsuboptionprice > 0) {
							$newsuboptionname .= " " . $newsuboptionprice;
						}
						$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
						$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice];
					}
					if ($selsubid !== null && judgeQuantityStage($newoptiontype)) {
						$sum = quantityStagePrice($newoptionid, $currencyid, $selectedqty, $billingcycle);
						$selrecurring = $sum[0];
						$selsetup = $sum[1];
					}
				} else {
					$newsuboptions = $this->pricedUpgradeSuboptions($newoptionid, $currencyid, $billingcycle, $setupfeecycle);
					foreach ($newsuboptions as $newsuboption) {
						$newsuboption = array_map(function ($v) {
							return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
						}, $newsuboption);
						$newsuboptionid = $newsuboption["config_sub_id"];
						$newsuboptionhidden = $newsuboption["hidden"];
						$newsuboptionname = $newsuboption["option_name"];
						$newsuboptionsetupfee = $newsuboption[$setupfeecycle] ?? 0;
						$newsuboptionprice = $newsuboption[$billingcycle] ?? 0;
						if (strpos($newsuboptionname, "|")) {
							$newsuboptionname = trim(explode("|", $newsuboptionname)[1]);
						}
						$opnameonly = $newsuboptionname;
						if ($newsuboptionprice > 0) {
							$newsuboptionname .= " " . $newsuboptionprice;
						}
						$setupvalue = $newsuboptionsetupfee > 0 ? " + " . $newsuboptionsetupfee . " " . lang("ORDERS_SETUPFEE") : "";
						if (!$newsuboptionhidden || $newsuboptionid == $selectedvalue) {
							$suboptionsarray[] = ["id" => $newsuboptionid, "hidden" => $newsuboptionhidden, "name" => $newsuboptionname . $setupvalue, "nameonly" => $opnameonly, "recurring" => $newsuboptionprice, "nameandprice" => $newsuboptionname, "setup" => $newsuboptionsetupfee, "fullprice" => $newsuboptionprice];
						}
						if ($newsuboptionid == $selectedvalue || !$selectedvalue && !$newsuboptionhidden) {
							$selname = $opnameonly;
							$selsuboptionname = $newsuboptionname;
							$selsetup = $newsuboptionsetupfee;
							$selrecurring = $newsuboptionprice;
							$selsubid = $newsuboptionid;
							$foundpreselectedvalue = true;
							break;
						}
					}
					if (!$foundpreselectedvalue && count($suboptionsarray) > 0) {
						$selname = $suboptionsarray[0]["nameonly"];
						$selsuboptionname = $suboptionsarray[0]["nameandprice"];
						$selsetup = $suboptionsarray[0]["setup"];
						$selrecurring = $suboptionsarray[0]["fullprice"];
						$selsubid = $suboptionsarray[0]["id"];
					}
				}
			}
			if ($selsubid === null && $billingcycle !== "free") {
				$selrecurring = null;
			}
			$newconfigoptions[] = ["id" => $newoptionid, "hidden" => $newoptionhidden, "optionname" => $newoptionname, "optiontype" => $newoptiontype, "selsubid" => $selsubid, "suboptionname" => $selsuboptionname, "selsetupfee" => $selsetup, "selrecurring" => $selrecurring, "selectedqty" => $selectedqty, "selname" => $selname, "newoptionqtymin" => $newoptionqtymin, "newoptionqtymax" => $newoptionqtymax, "suboptions" => $suboptionsarray, "is_rebate" => $newoption["is_rebate"], "is_discount" => $newoption["is_discount"]];
		}
		return $newconfigoptions;
	}
	public function upgradeProductCommon($hid, $new_pid, $new_billingcycle, $currency = "", $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		$gateways = array_column(gateway_list(), "name");
		if (!in_array($payment, $gateways)) {
			$payment = $gateways[0] ?? null;
		}
		$re = $data = [];
		$cart = new Cart();
		$uid = request()->uid;
		$currency_id = priorityCurrency($uid, $currency);
		$currency = $currency_id ? (new Currencies())->displayCurrency($currency_id) : null;
		if (!$currency) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hostQuery = DB::table("product_groups as pg")
			->select("h.regdate", "h.flag", "h.uid", "h.domain", "p.description", "p.id as pid", "p.name as pname",
				"h.firstpaymentamount", "h.amount", "h.billingcycle", "h.nextduedate", "p.pay_type")
			->leftJoin("products as p", "p.gid", "=", "pg.id")->leftJoin("host as h", "h.productid", "=", "p.id")
			->where("h.id", $hid);
		$old_host = self::firstRow(self::selectPlanLabel($hostQuery, "host"));
		if (!$old_host || intval($uid) !== intval($old_host["uid"])) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		$old_start = $old_host["regdate"];
		$old_host = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $old_host);
		$old_pid = $old_host["pid"];
		$old_billingcycle = $old_host["billingcycle"];
		$old_paytype = json_decode($old_host["pay_type"] ?? "", true);
		$old_paytype = is_array($old_paytype) ? $old_paytype : [];
		$old_product_name = $old_host["pname"];
		$old_duetime = $old_host["nextduedate"];
		$old_surplus_time = max(0, $old_duetime - time());
		if ($old_billingcycle == "onetime") {
			$old_amount = $old_host["firstpaymentamount"];
		} else {
			$old_amount = $old_host["amount"];
		}
		$new_product = self::firstRow(DB::table("products")->where("id", $new_pid));
		if (!$new_product) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_PRODUCT_ID")];
		}
		$new_product = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $new_product);
		$new_product_name = $new_product["name"];
		$new_paytype = json_decode($new_product["pay_type"] ?? "", true);
		if (!is_array($new_paytype)) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		$new_stock_control = $new_product["stock_control"];
		$new_stock_qty = $new_product["qty"];
		$product_model = new \app\common\model\ProductModel();
		if (!$cart->validBillingCycle($new_billingcycle) || !$product_model->checkProductPrice($new_pid, $new_billingcycle, $currency_id)) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		if (!in_array($new_pid, $this->allowUpgradeProducts($old_pid))) {
			return ["status" => 400, "msg" => lang("PRODUCT_OUT_OF_OLD_PRODUCT_UPGRADE")];
		}
		$binding = HostUpstreamBinding::forHost((int) $hid);
		if (!$binding || (int) $binding["productid"] !== (int) $old_pid || !self::canChangeProductBinding($binding, $new_product)) {
			return ["status" => 400, "msg" => self::INCOMPATIBLE_PRODUCT_BINDING];
		}
		if ($new_stock_control && $new_stock_qty <= 0 && $old_pid != $new_pid) {
			return ["status" => 400, "msg" => lang("PRODUCT_OUT_OF_STOCK")];
		}
		$oldRecurring = $old_billingcycle !== "onetime" && $old_billingcycle !== "free";
		$newRecurring = $new_billingcycle !== "onetime" && $new_billingcycle !== "free";
		$oldDuration = $newDuration = null;
		if ($oldRecurring) {
			$oldDuration = $this->cycleToTime($old_billingcycle, $old_paytype["pay_{$old_billingcycle}_cycle"] ?? 0, $old_start, $old_paytype["pay_ontrial_cycle_type"] ?? "day", $newRecurring);
			if ($oldDuration <= 0) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
		}
		if ($newRecurring) {
			$newDuration = $this->cycleToTime($new_billingcycle, $new_paytype["pay_{$new_billingcycle}_cycle"] ?? 0, $old_start, $new_paytype["pay_ontrial_cycle_type"] ?? "day", true);
			if ($newDuration <= 0) {
				return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
			}
		}

		$saleproducts = 0;
		$flag = getSaleProductUser($new_pid, $uid);
		$flagType = $flag["type"] ?? null;
		$is_zjmf_pai = false;
		if ($new_product["api_type"] == "zjmf_api" && $new_product["upstream_pid"] > 0 && ($new_product["upstream_price_type"] ?? "") == "percent") {
			$is_zjmf_pai = true;
		}
		if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$grade = resourceUserGradePercent($uid, $new_pid);
			$grade = bcdiv($grade, 100, 20);
		}
		$new_option_prices = $this->getProductUpgradeConfig($hid, $new_pid, $new_billingcycle, $currency_id);
		$config_amount = 0;
		foreach ($new_option_prices as $new_option_price) {
			if ($new_option_price["hidden"] == 0) {
				if ($new_option_price["selrecurring"] === null) {
					return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
				}
				if ($new_option_price["selsubid"] === null) {
					continue;
				}
				if ($is_zjmf_pai) {
					$new_option_price["selrecurring"] = $new_option_price["selrecurring"] * $new_product["upstream_price_value"] / 100;
				}
				if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
					$new_option_price["selrecurring"] = $new_option_price["selrecurring"] * $grade;
				}
				if ($new_option_price["is_rebate"]) {
					if ($flagType == 1) {
						$bates = $flag["bates"] / 100;
						$saleproducts += (1 - $bates) * $new_option_price["selrecurring"];
						$new_option_price["selrecurring"] = $bates * $new_option_price["selrecurring"];
					}
				}
				$config_amount = bcadd($config_amount, $new_option_price["selrecurring"], 20);
			}
		}
		if ($new_billingcycle == "free") {
			$new_price = 0;
		} else {
			$pricing = self::firstRow(DB::table("pricing")->select($new_billingcycle)->where("type", "product")->where("currency", $currency_id)->where("relid", $new_pid));
			$new_price = $pricing[$new_billingcycle] ?? null;
		}
		if (!is_numeric($new_price) || $new_price < 0) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		if ($is_zjmf_pai) {
			$new_price = $new_price * $new_product["upstream_price_value"] / 100;
		}
		if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$new_price = $new_price * $grade;
		}
		if ($flagType == 1) {
			$bates = $flag["bates"] / 100;
			$saleproducts += (1 - $bates) * $new_price;
			$new_amount = $bates * $new_price + $config_amount;
			$data["type"] = ["type" => $flag["type"], "bates" => $flag["bates"] / 10];
		} elseif ($flagType == 2) {
			$bates = $flag["bates"];
			$new_amount = $config_amount + $new_price;
			$discountedAmount = bcsub($new_amount, $bates, 20);
			$saleproducts = $discountedAmount > 0 ? $bates : $new_amount;
			$new_amount = $discountedAmount > 0 ? $discountedAmount : 0;
			$data["type"] = ["type" => $flag["type"], "bates" => number_format($flag["bates"], 2)];
		} else {
			$new_amount = $new_price + $config_amount;
		}
		$calculator = new UpgradeQuoteCalculator();
		["amount_due" => $amountdue, "recurring_change" => $difference] = $calculator->productDifference(
			$old_amount, $new_amount, $old_surplus_time, $oldDuration, $newDuration
		);
		if (!$promo_code) {
			$host_promo = self::firstRow(DB::table("host as a")->select("b.code")->leftJoin("promo_code as b", "a.promoid", "=", "b.id")->where("a.id", $hid));
			$promo_code = $host_promo["code"] ?: "";
		}
		$promo = $promo_code ? $this->checkUpgradePromo($promo_code, $hid, $new_pid, $new_billingcycle, "product") : [];
		$promoqualifies = $promo_code && $amountdue > 0;
		[
			"group_discount" => $saleproducts, "subtotal" => $amount_show,
			"promo_discount" => $discount, "total" => $amount_total,
		] = $calculator->productTotals($amountdue, $saleproducts, $promo["data"]["type"] ?? null, $promo["data"]["value"] ?? null);
		if ($checkout) {
			$upgradeData = [
				"original_value" => $old_pid, "new_value" => $new_pid, "new_cycle" => $new_billingcycle,
				"amount" => $amountdue, "recurring_change" => $difference, "new_recurring_amount" => $new_amount,
				"description" => $old_host["host"] . "=>" . $new_product_name . "\n" . $old_host["domain"],
			];
			$invoiceItems = [];
			if ($amount_total > 0) {
				$period = "(" . date("Y-m-d") . "-" . date("Y-m-d", $old_duetime) . ")";
				$invoiceItems[] = [
					"type" => "upgrade", "amount" => $amount_show,
					"description" => lang("UPGRADE_OR_DOWNGRADE_PRODUCT") . ": " . $old_product_name . "\n"
						. $old_product_name . "=>" . $new_product_name . " " . $period,
				];
				if ($flag) {
					$invoiceItems[] = ["type" => "discount", "description" => "客戶折扣", "amount" => bcsub(0, $saleproducts, 2)];
				}
				if ($discount > 0) {
					$invoiceItems[] = [
						"type" => "promo", "amount" => bcsub(0, $discount, 2),
						"description" => lang("UPGRADE_OR_DOWNGRADE_PRODUCT_PROMO") . $promo_code,
					];
				}
			}
			$writer = new UpgradeOrderWriter();
			$result = $writer->writeProductOrder($hid, $uid, $payment, $amount_total, $promo_code, $promoqualifies, $upgradeData, $invoiceItems);
			if ($result["status"] != 200) {
				return $result;
			}
			if ($amount_total <= 0) {
				$creditRefund = configuration("upgrade_down_product_config") ? -$amountdue : 0;
				$writer->recordProductDowngrade($hid, $uid, $result["upgradeid"], $payment, $currency, $creditRefund, $old_product_name, $new_product_name);
				$completed = $this->doUpgrade($result["upgradeid"]);
				return ["status" => 1001, "msg" => $completed ? lang("BUY SUCCESS") : "结算完成，模块升降级待确认", "data" => ["orderid" => $result["orderid"]]];
			}
			return [
				"status" => 200, "msg" => lang("SUCCESS MESSAGE"),
				"data" => ["invoiceid" => $result["invoiceid"], "orderid" => $result["orderid"]],
			];
		}
		$data["old_host"] = ["id" => $hid, "host" => $old_host["host"], "domain" => $old_host["domain"], "flag" => $old_host["flag"]];
		$data["des"] = $new_product_name;
		$data["name"] = $new_product_name;
		$data["saleproducts"] = $saleproducts;
		$data["amount"] = !configuration("upgrade_down_product_config") && $amount_show < 0 ? number_format(0, 2) : $amount_show;
		$data["discount"] = $discount;
		$data["amount_total"] = !configuration("upgrade_down_product_config") && $amount_total < 0 ? number_format(0, 2) : $amount_total;
		$data["currency"] = $currency;
		$data["promo_code"] = $promo_code ?: "";
		$data["billingcycle"] = $new_billingcycle;
		$data["billingcycle_zh"] = config("billing_cycle")[$new_billingcycle];
		$data["flag"] = !empty($flag) ? 1 : 0;
		$data["has_renew"] = $this->renewInvoices($hid);
		$data["new_pid"] = $new_pid;
		$re["data"] = $data;
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return $re;
	}

	private static function selectPlanLabel(Builder $query, string $alias): Builder
	{
		$grammar = $query->getGrammar();
		$groupName = $grammar->wrap("pg.name");
		$productName = $grammar->wrap("p.name");
		$column = $grammar->wrap($alias);
		return $query->selectRaw("concat({$groupName}, ?, {$productName}) as {$column}", ["-"]);
	}

	private static function firstRow(Builder $query): ?array
	{
		$row = $query->first();
		return $row === null ? null : (array) $row;
	}

	private static function rows(Builder $query): array
	{
		return $query->get()->map(static fn (object $row): array => (array) $row)->all();
	}
}
