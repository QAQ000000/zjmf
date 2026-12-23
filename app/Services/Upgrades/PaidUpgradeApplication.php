<?php

namespace App\Services\Upgrades;

use App\Services\Logic\BillingCycleTiming;
use App\Services\Logic\DcimUpgradeProgress;
use App\Services\Logic\FinanceUpgradeProgress;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;

final class PaidUpgradeApplication
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function doUpgrade($upgrade_id)
	{
		$upgradeId = (int) $upgrade_id;
		$result = DB::transaction(function () use ($upgradeId) {
			$upgrade = UpgradeQueryResults::firstRow(DB::table("upgrades")->where("id", $upgradeId)->lockForUpdate());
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
			$tmp = UpgradeQueryResults::firstRow(DB::table("host")->where("id", $hid)->lockForUpdate());
			if (!$tmp) {
				return false;
			}
			$params = [];
			$configoptions = UpgradeQueryResults::rows(DB::table("host_config_options")->where("relid", $hid));
			foreach ($configoptions as $v) {
				$option = UpgradeQueryResults::firstRow(DB::table("product_config_options")->select("option_type", "option_name")->where("id", $v["configid"]));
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
			$currentProduct = UpgradeQueryResults::firstRow(DB::table("products")->where("id", $tmp["productid"]));
			$binding = HostUpstreamBinding::apply($tmp, $currentProduct);
			if ($upgrade["type"] == "product") {
				$new_pid = $upgrade["new_value"];
				$old_pid = $upgrade["original_value"];
				$new_billingcycle = $upgrade["new_cycle"];
				$new_amount = $upgrade["new_recurring_amount"];
				$host_data = ["productid" => $new_pid, "billingcycle" => $new_billingcycle, "amount" => $new_amount];
				$new_product = UpgradeQueryResults::firstRow(DB::table("products")->where("id", $new_pid)->lockForUpdate());
				if ((int) $tmp["productid"] !== (int) $old_pid || !$new_product
					|| !Upgrade::canChangeProductBinding($binding, $new_product)) {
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
				$new_option_prices = $this->context->getProductUpgradeConfig($hid, $new_pid, $new_billingcycle, $currency_id);
				foreach ($new_option_prices as $option) {
					if (!$option["hidden"] && $option["selrecurring"] === null) {
						return false;
					}
				}
				$flags = getSaleProductUser($new_pid, $uid);
				if ($flags) {
					$hh = UpgradeQueryResults::firstRow(DB::table("host")->select("flag")->where("id", $hid)->where("flag", 1));
					if (empty($hh["flag"])) {
						$res = DB::table("host")->where("id", $hid)->update(["flag" => 1]);
					}
				}
				DB::table("host")->where("id", $hid)->update($host_data);
				$olds = UpgradeQueryResults::rows(DB::table("host_config_options as a")->select("b.option_type", "b.id as configid", "a.optionid", "a.qty", "c.option_name")->leftJoin("product_config_options as b", "a.configid", "=", "b.id")->leftJoin("product_config_options_sub as c", "a.optionid", "=", "c.id")->where("a.relid", $hid));
				foreach ($olds as $v) {
					if (judgeOs($v["option_type"]) && $v["option_name"] !== null) {
						$os_id_old = explode("|", $v["option_name"])[0];
						foreach ($new_option_prices as &$vv) {
							if (judgeOs($vv["optiontype"])) {
								$os_subs = UpgradeQueryResults::rows(DB::table("product_config_options_sub")->where("config_id", $vv["id"]));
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
				$new_product = UpgradeQueryResults::firstRow(DB::table("products")->select("stock_control")->where("id", $new_pid));
				if (isset($new_product["stock_control"]) && $new_product["stock_control"]) {
					DB::table("products")->where("id", $new_pid)->decrement("qty");
				}
				$old_product = UpgradeQueryResults::firstRow(DB::table("products")->select("stock_control")->where("id", $old_pid));
				if (isset($old_product["stock_control"]) && $old_product["stock_control"]) {
					DB::table("products")->where("id", $old_pid)->increment("qty");
				}
				$old_fieldids = UpgradeQueryResults::rows(DB::table("customfields")->select("id", "fieldname")->where("type", "product")->where("relid", $old_pid));
				foreach ($old_fieldids as $ov) {
					$new_fieldid = DB::table("customfields")->where("type", "product")->where("relid", $new_pid)->where("fieldname", $ov["fieldname"])->value("id");
					if ($new_fieldid) {
						DB::table("customfieldsvalues")->where("fieldid", $ov["id"])->where("relid", $hid)->update(["fieldid" => $new_fieldid, "update_time" => $this->context->time()]);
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
					$hh = UpgradeQueryResults::firstRow(DB::table("host")->select("flag")->where("id", $hid)->where("flag", 1));
					if (empty($hh["flag"])) {
						$res = DB::table("host")->where("id", $hid)->update(["flag" => 1]);
					}
				}
				DB::table("host")->where("id", $hid)->increment("amount", $recurring_change);
			}
			$promo_code = DB::table("orders")->where("id", $upgrade["order_id"])->value("promo_code");
			if ($promo_code) {
				$promo = UpgradeQueryResults::firstRow(DB::table("promo_code")->select("id", "type", "recurring", "value")->where("code", $promo_code));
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
			$operation += $this->progress($binding, $params["target_upstream_binding"] ?? null);
			if (!$map->saveMap($operation, 0, $source, 6)) {
				throw new \RuntimeException("Unable to record paid upgrade");
			}
			DB::table("upgrades")->where("id", $upgradeId)->update(["paid" => "Y"]);
			return (int) $hid;
		});
		if (is_bool($result)) {
			return $result;
		}

		return ($this->context->completePaidUpgrade($upgradeId, $result)["status"] ?? 400) == 200;
	}

	private function progress(array $binding, ?array $target): array
	{
		$id = (int) $binding["id"];
		if ($binding["api_type"] === "zjmf_api") {
			return ["finance_upgrade" => FinanceUpgradeProgress::snapshot(HostUpstreamBinding::forHost($id), $target)];
		}
		return DcimUpgradeProgress::tracks($binding)
			? ["dcim_upgrade" => DcimUpgradeProgress::snapshot($id, HostUpstreamBinding::forHost($id))] : [];
	}
}
