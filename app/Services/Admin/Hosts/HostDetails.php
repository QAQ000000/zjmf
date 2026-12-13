<?php

namespace App\Services\Admin\Hosts;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Orders\AdminOrderBilling;
use App\Support\AdminClientScope;
use App\Support\ThinkDbBridge;

final class HostDetails
{
	public function details(array $param, callable $checkClient): array
	{
		$uid = intval($param["uid"] ?? 0);
		$hostselect = intval($param["hostselect"] ?? 0);
		$returndata = [];
		if ($uid <= 0) {
			return ["status" => 400, "msg" => "客户编号未找到"];
		}
		$client_data = ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (!$checkClient($uid)) {
			return ["status" => 400, "msg" => lang("NOT_USER_ID")];
		}
		if (empty($client_data)) {
			return ["status" => 400, "msg" => "客户编号未找到"];
		}
		$uid = $client_data["id"];
		if (!empty($hostselect)) {
			$host_data = ThinkDbBridge::name("host")->where("id", $hostselect)->where("uid", $uid)->find();
		} else {
			$host_data = ThinkDbBridge::name("host")->where("uid", $uid)->order("id", "desc")->find();
		}
		if (empty($host_data)) {
			return ["status" => 400, "msg" => "未找到客户产品"];
		}
		$uid = $host_data["uid"];
		if (!empty($host_data["password"])) {
			$host_data["password"] = cmf_decrypt($host_data["password"]);
		}
		$host_data["assignedips"] = explode(",", (string) $host_data["assignedips"]);
		$user_currcy = getUserCurrency($uid);
		$user_currcy_id = $user_currcy["id"];
		$productid = $param["productid"] ?? $host_data["productid"];
		$billing_cycle = config("billing_cycle");
		foreach ($billing_cycle as $k => $v) {
			$cycle_cmp["billingcycle"] = $k;
			$cycle_cmp["billingcycle_zh"] = $v;
			$cycle_filter[] = $cycle_cmp;
		}
		$returndata["billing_cycle"] = $cycle_filter;
		$billingcycle = $host_data["billingcycle"];
		if ($host_data["billingcycle"] == "ontrial") {
			$host_data["amount"] = 0;
		}
		$returndata["uid"] = $uid;
		$returndata["hostid"] = $hostid = $host_data["id"];
		$host_data["suspendreason"] = explode("-", (string) ($host_data["suspendreason"] ?? ""))[1] ?? "";
		$returndata["host_data"] = array_diff_key($host_data, array_flip(HostUpstreamBinding::FIELDS));
		$cancel_data = ThinkDbBridge::name("cancel_requests")->where("relid", $hostid)->find();
		if (!empty($cancel_data)) {
			$info = "注意：客户申请了取消此服务" . PHP_EOL . "注意：客户申请了取消此服务，所以不会在到期后再产生续费账单。" . PHP_EOL . "原因: " . $cancel_data["reason"];
			if ($cancel_data["type"] == "Endofbilling") {
				$host_data["auto_terminate_end_cycle"] = 1;
				$host_data["auto_terminate_reason"] = $cancel_data["reason"];
				$msg_timeing = "等待账单周期结束";
			} else {
				$host_data["auto_terminate_end_cycle"] = 0;
				$host_data["auto_terminate_reason"] = $cancel_data["reason"];
				$msg_timeing = "立即";
			}
			$msg_time = date("Y-m-d H:i", $cancel_data["create_time"]);
			$info_msg = "客户于 {$msg_time} 提交了删除产品请求，原因：{$cancel_data["reason"]}，时间：{$msg_timeing}";
		}
		$returndata["info_msg"] = $info_msg ?? "";
		$hostProduct = $this->getProductData($host_data["productid"]);
		if (empty($hostProduct)) {
			return ["status" => 400, "msg" => "产品未找到"];
		}
		$binding = HostUpstreamBinding::apply($host_data, $hostProduct);
		$product_data = $hostProduct;
		if ((int) $productid === (int) $host_data["productid"]) {
			$product_data = array_replace($product_data ?? [], array_intersect_key($binding, HostUpstreamBinding::FIELDS));
		} else {
			$product_data = $this->getProductData($productid);
		}
		if (empty($product_data)) {
			return ["status" => 400, "msg" => "产品未找到"];
		}
		$returndata["host_data"]["product_type"] = $product_data["type"];
		if (!empty($product_data["server_group"])) {
			$returndata["server_list"] = $this->getServerList($product_data["server_group"]);
			array_unshift($returndata["server_list"], ["id" => 0, "name" => lang("NULL")]);
		} else {
			$returndata["server_list"][] = ["id" => 0, "name" => lang("NULL")];
		}
		$host_option_config = ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->select()->toArray();
		$returndata["host_option_config"] = $host_option_config;
		$config_option_logic = new \app\common\logic\ConfigOptions();
		$configInfo = $config_option_logic->getConfigInfo($productid, true);
		$config_array = $config_option_logic->configShow($configInfo, $user_currcy_id, $billingcycle);
		$returndata["config_array"] = $config_array;
		$product = array_replace($hostProduct ?? [], array_intersect_key($binding, HostUpstreamBinding::FIELDS));
		$config_array_ids = $returndata["config_array"] ? array_column($returndata["config_array"], "id") : [];
		$host_config_ids = $host_option_config ? array_column($host_option_config, "configid") : [];
		if (array_intersect($host_config_ids, $config_array_ids)) {
			foreach ($returndata["config_array"] as $key => $val) {
				if (!judgeYesNo($val["option_type"]) && !in_array($val["id"], $host_config_ids)) {
					unset($returndata["config_array"][$key]);
				}
			}
		}
		$configOption = new \app\common\logic\ConfigOptions();
		$returndata["config_array"] = $configOption->getTree($returndata["config_array"]);
		$returndata["config_array"] = $this->handleTreeArr($returndata["config_array"]);
		$currencyid = priorityCurrency($uid);
		$cycle_product = (new \app\common\logic\Cart())->getProductCycle($host_data["productid"], $currencyid);
		$product["cycle"] = $cycle_product["cycle"] ?? [];
		$returndata["product"] = $product;
		$upstream_data = [];
		if ($product["api_type"] == "zjmf_api") {
			$zjmf_api = ThinkDbBridge::name("zjmf_finance_api")->where("id", $product["zjmf_api_id"])->find();
		}
		if ($product["api_type"] == "zjmf_api" && $product["upstream_pid"] > 0) {
			$returndata["zjmf_api"] = $zjmf_api["name"] ?? "无";
			$result = zjmfCurl($product["zjmf_api_id"], "host/header", ["host_id" => $host_data["dcimid"]], 30, "GET");
			if (($result["status"] ?? 400) == 200) {
				$upstream_data = is_array($result["data"] ?? null) ? $result["data"] : [];
				unset($result);
			}
			$res = is_array($upstream_data["host_data"] ?? null) ? $upstream_data["host_data"] : [];
			if (!empty($res)) {
				$returndata["upstream_host"] = ["domain" => ($res["domain"] ?? ""), "regdate" => ($res["regdate"] ?? ""), "nextduedate" => ($res["nextduedate"] ?? ""), "domainstatus" => ($res["domainstatus"] ?? ""), "domainstatus_desc" => ($res["domainstatus_desc"] ?? ""), "firstpaymentamount" => ($res["firstpaymentamount"] ?? ""), "firstpaymentamount_desc" => ($res["firstpaymentamount_desc"] ?? ""), "amount" => $host_data["upstream_cost"] != "-" ? $host_data["upstream_cost"] : ($res["amount"] ?? ""), "amount_desc" => ($res["amount_desc"] ?? ""), "promo_code" => ($res["promo_code"] ?? ""), "payment" => ($res["payment"] ?? ""), "payment_zh" => ($res["payment_zh"] ?? ""), "billingcycle" => ($res["billingcycle"] ?? ""), "billingcycle_desc" => ($res["billingcycle_desc"] ?? "")];
			} else {
				$returndata["upstream_host"] = ["amount" => $host_data["upstream_cost"] ?: "-", "amount_desc" => "-", "firstpaymentamount" => "-", "firstpaymentamount_desc" => "-"];
			}
		} else {
			if ($product["api_type"] == "manual" || $product["api_type"] == "whmcs") {
				$returndata["upstream_host"] = ["amount" => $host_data["upstream_cost"] ?: "-", "amount_desc" => "-", "firstpaymentamount" => "-", "firstpaymentamount_desc" => "-"];
			} else {
				if ($product["api_type"] == "resource") {
					if (function_exists("resourceCurl")) {
						$result = HostUpstreamBinding::resourceCall($binding, "/host/header", ["host_id" => $host_data["dcimid"]], 30, "GET");
						if (($result["status"] ?? 400) == 200) {
							$upstream_data = is_array($result["data"] ?? null) ? $result["data"] : [];
							unset($result);
						}
						$res = is_array($upstream_data["host_data"] ?? null) ? $upstream_data["host_data"] : [];
						if (!empty($res)) {
							$returndata["upstream_host"] = ["domain" => ($res["domain"] ?? ""), "regdate" => ($res["regdate"] ?? ""), "nextduedate" => ($res["nextduedate"] ?? ""), "domainstatus" => ($res["domainstatus"] ?? ""), "domainstatus_desc" => ($res["domainstatus_desc"] ?? ""), "firstpaymentamount" => ($res["firstpaymentamount"] ?? ""), "firstpaymentamount_desc" => ($res["firstpaymentamount_desc"] ?? ""), "amount" => ($res["amount"] ?? ""), "amount_desc" => ($res["amount_desc"] ?? ""), "promo_code" => ($res["promo_code"] ?? ""), "payment" => ($res["payment"] ?? ""), "payment_zh" => ($res["payment_zh"] ?? ""), "billingcycle" => ($res["billingcycle"] ?? ""), "billingcycle_desc" => ($res["billingcycle_desc"] ?? "")];
						} else {
							$returndata["upstream_host"] = [];
						}
					}
				}
			}
		}
		if ($product["api_type"] == "zjmf_api") {
			$upstream_product = zjmfCurl($product["zjmf_api_id"], "/cart/get_product_config", ["pid" => $product["upstream_pid"]], 15, "GET");
			$returndata["zjmf_api"] = ["id" => $product["zjmf_api_id"], "name" => ($zjmf_api["name"] ?? "") . "-" . ($upstream_product["data"]["products"]["name"] ?? "")];
		} elseif ($product["api_type"] == "resource") {
		} elseif ($product["api_type"] == "whmcs") {
			$upper_reaches = ThinkDbBridge::name("zjmf_finance_api")->where("type", "whmcs")->where("id", $product["zjmf_api_id"])->find();
			$returndata["manual"] = ["id" => $product["zjmf_api_id"], "name" => $upper_reaches["name"]];
			$returndata["product"]["api_type"] = "manual";
		} elseif ($product["api_type"] == "manual") {
			$upper_reaches = ThinkDbBridge::name("zjmf_finance_api")->where("type", "manual")->where("id", $product["upper_reaches_id"])->find();
			$returndata["manual"] = ["id" => $product["upper_reaches_id"], "name" => $upper_reaches["name"]];
			$upper_reaches_res = ThinkDbBridge::name("upper_reaches_res")->where("hid", $host_data["id"])->find();
			$returndata["host_data"]["upper_reaches_res"] = $upper_reaches_res["id"] ?? "";
			$returndata["host_data"]["upper_reaches_control_mode"] = $upper_reaches_res["control_mode"] ?? "";
		}
		$returndata["reinstall_random_port"] = false;
		$Stime = microtime(true);
		$provision_logic = new \app\common\logic\Provision();
		if ($product["api_type"] == "zjmf_api" || $product["api_type"] == "resource") {
			if (!empty($host_data["dcimid"])) {
				$returndata["module_button"] = [["type" => "default", "func" => "create", "name" => "开通"], ["type" => "default", "func" => "suspend", "name" => "暂停"]];
				if ($returndata["host_data"]["domainstatus"] == "Suspended") {
					$returndata["module_button"][] = ["type" => "default", "func" => "unsuspend", "name" => "解除暂停"];
				}
				$returndata["module_button"][] = ["type" => "default", "func" => "terminate", "name" => "删除"];
				$returndata["module_button"] = array_merge($returndata["module_button"], (is_array($upstream_data["module_button"]["control"] ?? null) ? $upstream_data["module_button"]["control"] : []));
				$returndata["module_button"] = array_merge($returndata["module_button"], (is_array($upstream_data["module_button"]["console"] ?? null) ? $upstream_data["module_button"]["console"] : []));
				$returndata["module_button"][] = ["type" => "default", "func" => "sync", "name" => "拉取信息"];
				$returndata["module_power_status"] = \boolval($upstream_data["module_power_status"] ?? false);
				$returndata["reinstall_random_port"] = \boolval($upstream_data["reinstall_random_port"] ?? false);
				$returndata["module_admin_main_area"] = ($upstream_data["module_client_main_area"] ?? []) ?: [];
			} else {
				$returndata["module_button"] = [["type" => "default", "func" => "create", "name" => "开通"]];
				$returndata["module_power_status"] = false;
			}
			$returndata["module_admin_area"] = [];
			$returndata["module_admin_main_area"] = ($upstream_data["module_client_main_area"] ?? []) ?: [];
		} elseif ($product["api_type"] == "manual") {
			$UpperReaches = new \app\common\logic\UpperReaches();
			$returndata["module_button"] = $UpperReaches->moduleAdminButton($hostid);
			$returndata["module_admin_area"] = [];
			$returndata["module_power_status"] = $UpperReaches->modulePowerStatus($hostid);
			$returndata["module_admin_main_area"] = [];
		} elseif ($product["type"] == "dcimcloud") {
			$dcimcloud = new \app\common\logic\DcimCloud();
			$returndata["module_button"] = $dcimcloud->moduleAdminButton($host_data["dcimid"]);
			$returndata["module_admin_area"] = [];
			if ($host_data["serverid"] > 0 && $host_data["dcimid"] > 0) {
				$returndata["module_power_status"] = true;
			} else {
				$returndata["module_power_status"] = false;
			}
			$returndata["module_admin_main_area"] = [];
			$returndata["reinstall_random_port"] = $dcimcloud->supportReinstallRandomPort($host_data["id"]);
		} elseif ($product["type"] == "dcim") {
			$returndata["module_button"] = [];
			$returndata["module_admin_area"] = [];
			if ($host_data["serverid"] > 0 && $host_data["dcimid"] > 0) {
				$returndata["module_power_status"] = true;
			} else {
				$returndata["module_power_status"] = false;
			}
			$returndata["module_admin_main_area"] = [];
			if ($product_data["config_option1"] == "bms") {
				$dcim = new \app\common\logic\Dcim();
				$returndata["module_button"] = $dcim->moduleAdminButton($host_data["dcimid"]);
			}
		} else {
			$returndata["module_button"] = $provision_logic->adminButtonOutput($hostid);
			$returndata["module_admin_area"] = $provision_logic->adminArea($hostid);
			$returndata["module_power_status"] = $provision_logic->checkDefineFunc($hostid, "Status");
			$returndata["module_admin_main_area"] = $provision_logic->adminAreaMainOutput($hostid);
		}
		$this->addPushInfoBtn($product, $host_data, $returndata["module_button"]);
		$returndata["module_upgrade"] = false;
		$upgrade_logic = new \app\common\logic\Upgrade();
		if ($upgrade_logic->judgeUpgradeConfig($hostid)) {
			if ($product["type"] == "dcimcloud" || $product["type"] == "dcim" || $product["api_type"] == "zjmf_api") {
				$returndata["module_upgrade"] = true;
			} else {
				$returndata["module_upgrade"] = $provision_logic->checkDefineFunc($hostid, "ChangePackage");
			}
		}
		$customfiles_logic = new \app\common\logic\Customfields();
		$custom_field = $customfiles_logic->getCustomField($productid);
		$custom_field_value = [];
		if (!empty($custom_field)) {
			$custom_field_ids = array_column($custom_field, "id");
			$user_custom_field_value = ThinkDbBridge::name("customfieldsvalues")->field("fieldid,value")->whereIn("fieldid", $custom_field_ids)->where("relid", $hostid)->select()->toArray();
			$custom_field_value = [];
			foreach ($user_custom_field_value as $key => $value) {
				$custom_field_value[$value["fieldid"]] = $value["value"];
			}
		}
		$returndata["custom_field"] = $custom_field;
		$returndata["custom_field_value"] = $custom_field_value;
		$returndata["info"] = $info ?? "";
		$returndata["domain_status_list"] = $product["type"] == "ssl" ? config("public.sslDomainStatus") : config("public.domainstatus");
		$admin_auth = ["create" => "on", "suspend" => "on", "unsuspend" => "on", "terminate" => "on", "on" => "on", "off" => "on", "reboot" => "on", "bmc" => "on", "kvm" => "on", "ikvm" => "on", "vnc" => "on", "reinstall" => "on", "rescue" => "on", "crack_pass" => "on", "sync" => "on"];
		if ($product["type"] == "dcim") {
			if ($product["api_type"] == "whmcs") {
				if ($host_data["domainstatus"] == "Active") {
					$allow = ["on", "off", "reboot", "bmc", "vnc", "reinstall", "crack_pass", "traffic", "sync"];
					foreach ($admin_auth as $k => $v) {
						if (!in_array($k, $allow)) {
							$admin_auth[$k] = "off";
						}
					}
				} else {
					foreach ($admin_auth as $k => $v) {
						$admin_auth[$k] = "off";
					}
				}
			} else {
				if ($host_data["dcimid"] == 0) {
					foreach ($admin_auth as $k => $v) {
						if ($k != "create") {
							$admin_auth[$k] = "off";
						}
					}
				} else {
					if ($product_data["api_type"] == "zjmf_api") {
						if (!empty($zjmf_api)) {
							$returndata["dcim"]["url"] = trim($zjmf_api["hostname"], "/") . "/#/server/billing?id=" . $host_data["dcimid"];
						} else {
							$returndata["dcim"]["url"] = "";
						}
					} else {
						$admin_auth["create"] = "off";
						$dcim = new \app\common\logic\Dcim($host_data["serverid"]);
						if ($product_data["config_option1"] == "bms") {
							$returndata["dcim"]["url"] = $dcim->url . "/bare/#/business/details?id=" . $host_data["dcimid"];
						} else {
							$url = $dcim->url . "/index.php?a=server&m=detailed&id=" . $host_data["dcimid"];
							$returndata["dcim"]["url"] = $url;
						}
					}
				}
			}
			$returndata["dcim"]["auth"] = $admin_auth;
			$returndata["host_data"]["disk_num"] = 1;
			$dcim_server_group = ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,b.option_name,b.option_type,c.option_name sub_option")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $host_data["id"])->whereLike("b.option_name", "server_group|%")->find();
			$returndata["dcim"]["server_group"] = explode("|", $dcim_server_group["sub_option"])[0];
		}
		if ($product["type"] == "dcimcloud") {
			if ($host_data["dcimid"] > 0) {
				if ($product_data["api_type"] == "zjmf_api") {
					if (!empty($zjmf_api)) {
						$returndata["dcim"]["url"] = trim($zjmf_api["hostname"], "/") . "/#/cloud-server-info?id=" . $host_data["dcimid"];
					} else {
						$returndata["dcim"]["url"] = "";
					}
				} else {
					$dcimcloud = new \app\common\logic\DcimCloud($host_data["serverid"]);
					$returndata["dcim"]["url"] = $dcimcloud->url . "/#/cloudsHome?id=" . $host_data["dcimid"];
				}
			}
		}
		$show_os_svg = false;
		foreach ($returndata["config_array"] as $v) {
			if ($v["option_type"] == 5) {
				$show_os_svg = true;
				break;
			}
		}
		if (!$show_os_svg) {
			$returndata["host_data"]["os_url"] = "none";
		}
		unset($returndata["host_data"]["stream_info"]);
		$credit = ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$returndata["credit"] = $credit;
		return ["status" => 200, "data" => $returndata];
	}

	public function linkedOptions(\think\Request $req, array $admin): array
	{
		$client = null;
		$selectedUid = $req->param("uid");
		if (!in_array($selectedUid, [null, "", 0, "0"], true)) {
			$uid = CheckoutCartInput::positiveInteger($selectedUid);
			if (!$uid || !AdminClientScope::allowsClientIds($admin, [$uid])) {
				throw new \DomainException(lang("NOT_USER_ID"));
			}
			$client = ThinkDbBridge::name("clients")->field("id,currency")->where("id", $uid)->find();
			if (!$client) {
				throw new \DomainException(lang("用户不存在"));
			}
		}
		$currency = AdminOrderBilling::currency($client);
		if (!$currency) {
			throw new \DomainException($client ? "客户币种未配置" : "默认货币未配置");
		}
		$pid = CheckoutCartInput::positiveInteger($req->param("pid"));
		$product = $pid ? ThinkDbBridge::name("products")->field("pay_type")->where("id", $pid)->find() : null;
		if (!$product) {
			throw new \DomainException(lang("产品不存在"));
		}
		$payType = AdminOrderBilling::payType($product["pay_type"]);
		if ($payType === null) {
			throw new \DomainException("产品计费配置无效");
		}
		$currencyid = $currency["id"];
		$requestedCycle = $req->param("billingcycle") ?? "";
		$pricing = $requestedCycle === "free" ? [] : AdminOrderBilling::productPricing($pid, $currencyid, $payType);
		if ($requestedCycle === "") {
			$billingcycle = array_key_first(AdminOrderBilling::cycles($payType, $pricing));
			if ($billingcycle === null) {
				return [];
			}
		} else {
			$billingcycle = AdminOrderBilling::normalizeCycle($requestedCycle);
			if ($billingcycle === null || !AdminOrderBilling::isCycleAvailable($payType, $pricing, $billingcycle)) {
				throw new \DomainException("错误的购买周期");
			}
		}
		$config_logic = new \app\common\logic\ConfigOptions();
		$alloption = $config_logic->getConfigInfo($pid, false, $currencyid, $billingcycle);
		$alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
		if (!$alloption) {
			return $alloption;
		}
		$data = array_column($alloption, null, "id");
		$all_list = $config_logic->webGetLinkAgeList($req);
		$linkAge = $config_logic->webSetLinkAgeListDefaultVal($all_list, $req);
		$list = [];
		foreach ($linkAge as $val) {
			if (isset($data[$val["id"]])) {
				$option = $data[$val["id"]];
				$suboptions = array_column($option["sub"], null, "id");
				$option["checkSubId"] = isset($suboptions[$val["checkSubId"]])
					? $val["checkSubId"] : (array_key_first($suboptions) ?? 0);
				$list[] = $option;
			}
		}
		$list = $config_logic->getTree($list);
		return $this->handleTreeArr($list);
	}

	private function addPushInfoBtn($product, $host_data, &$btn)
	{
		if (!$host_data["stream_info"]) {
			return null;
		}
		$stream_info = json_decode($host_data["stream_info"], true);
		if (empty($stream_info["downstream_url"])) {
			return null;
		}
		$btn[] = ["type" => "default", "func" => "pushHostInfo", "name" => "推送信息"];
	}

	private function handleTreeArr($data)
	{
		if (!$data) {
			return $data;
		}
		foreach ($data as $key => $val) {
			if (isset($val["son"]) && $val["son"]) {
				$data[$key]["son"] = changeTwoArr($val["son"]);
			} else {
				$data[$key]["son"] = [];
			}
		}
		return $data;
	}

	private function getProductData($id)
	{
		$data = ThinkDbBridge::name("products")->where("id", $id)->find();
		return $data;
	}

	private function getServerList($id)
	{
		$server_list = ThinkDbBridge::name("servers")->field("id,name,type")->where("gid", $id)->select()->toArray();
		if ($server_list) {
			$modules = (new \app\common\logic\Provision())->getModules();
			if ($modules) {
				$modules = array_column($modules, "name", "value");
			}
		}
		foreach ($server_list as &$val) {
			$val["name"] .= "(" . ($modules[$val["type"]] ?? $val["type"]) . ")";
		}
		return $server_list;
	}
}
