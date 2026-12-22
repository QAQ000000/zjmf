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
		$cycle_filter = [];
		foreach (config("billing_cycle") as $cycle => $label) {
			$cycle_filter[] = ["billingcycle" => $cycle, "billingcycle_zh" => $label];
		}
		$returndata["billing_cycle"] = $cycle_filter;
		$billingcycle = $host_data["billingcycle"];
		if ($billingcycle == "ontrial") {
			$host_data["amount"] = 0;
		}
		$returndata["uid"] = $uid;
		$returndata["hostid"] = $hostid = $host_data["id"];
		$host_data["suspendreason"] = explode("-", (string) ($host_data["suspendreason"] ?? ""))[1] ?? "";
		$returndata["host_data"] = array_diff_key($host_data, array_flip(HostUpstreamBinding::FIELDS));
		[$info, $returndata["info_msg"]] = $this->cancellationNotice($hostid);
		$hostProduct = $this->getProductData($host_data["productid"]);
		if (empty($hostProduct)) {
			return ["status" => 400, "msg" => "产品未找到"];
		}
		$binding = HostUpstreamBinding::apply($host_data, $hostProduct);
		$product = array_replace($hostProduct, array_intersect_key($binding, HostUpstreamBinding::FIELDS));
		$selectedProduct = (int) $productid === (int) $host_data["productid"]
			? $product
			: $this->getProductData($productid);
		if (empty($selectedProduct)) {
			return ["status" => 400, "msg" => "产品未找到"];
		}
		$returndata["host_data"]["product_type"] = $selectedProduct["type"];
		if (!empty($selectedProduct["server_group"])) {
			$returndata["server_list"] = $this->getServerList($selectedProduct["server_group"]);
			array_unshift($returndata["server_list"], ["id" => 0, "name" => lang("NULL")]);
		} else {
			$returndata["server_list"][] = ["id" => 0, "name" => lang("NULL")];
		}
		[$returndata["host_option_config"], $returndata["config_array"]] = $this->configurationProjection($hostid, $productid, $user_currcy_id, $billingcycle);
		$currencyid = priorityCurrency($uid);
		$cycle_product = (new \app\common\logic\Cart())->getProductCycle($host_data["productid"], $currencyid);
		$product["cycle"] = $cycle_product["cycle"] ?? [];
		$returndata["product"] = $product;
		[$upstream_data, $zjmf_api] = $this->projectUpstream($returndata, $product, $host_data, $binding);
		$this->projectModuleActions($returndata, $product, $selectedProduct, $host_data, $upstream_data);
		[$returndata["custom_field"], $returndata["custom_field_value"]] = $this->customFieldProjection($hostid, $productid);
		$returndata["info"] = $info;
		$returndata["domain_status_list"] = $product["type"] == "ssl" ? config("public.sslDomainStatus") : config("public.domainstatus");
		$this->projectDcim($returndata, $product, $selectedProduct, $host_data, $zjmf_api);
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

	private function cancellationNotice($hostid): array
	{
		$cancel = ThinkDbBridge::name("cancel_requests")->where("relid", $hostid)->find();
		if (empty($cancel)) {
			return ["", ""];
		}
		$reason = $cancel["reason"];
		$time = date("Y-m-d H:i", $cancel["create_time"]);
		$timing = $cancel["type"] == "Endofbilling" ? "等待账单周期结束" : "立即";
		$info = "注意：客户申请了取消此服务" . PHP_EOL . "注意：客户申请了取消此服务，所以不会在到期后再产生续费账单。" . PHP_EOL . "原因: " . $reason;

		return [$info, "客户于 {$time} 提交了删除产品请求，原因：{$reason}，时间：{$timing}"];
	}

	private function configurationProjection($hostid, $productid, $currencyId, $billingcycle): array
	{
		$hostOptions = ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->select()->toArray();
		$logic = new \app\common\logic\ConfigOptions();
		$options = $logic->configShow($logic->getConfigInfo($productid, true), $currencyId, $billingcycle);
		$hostConfigIds = array_column($hostOptions, "configid");
		if (array_intersect($hostConfigIds, array_column($options, "id"))) {
			foreach ($options as $key => $option) {
				if (!judgeYesNo($option["option_type"]) && !in_array($option["id"], $hostConfigIds)) {
					unset($options[$key]);
				}
			}
		}

		return [$hostOptions, $this->handleTreeArr($logic->getTree($options))];
	}

	private function customFieldProjection($hostid, $productid): array
	{
		$fields = (new \app\common\logic\Customfields())->getCustomField($productid);
		$values = [];
		if ($fields) {
			$rows = ThinkDbBridge::name("customfieldsvalues")->field("fieldid,value")
				->whereIn("fieldid", array_column($fields, "id"))->where("relid", $hostid)->select()->toArray();
			foreach ($rows as $row) {
				$values[$row["fieldid"]] = $row["value"];
			}
		}

		return [$fields, $values];
	}

	private function projectUpstream(array &$returndata, array $product, array $host, array $binding): array
	{
		$upstream = [];
		$supplier = null;
		$driver = $product["api_type"];
		if ($driver === "zjmf_api") {
			$supplierId = $product["zjmf_api_id"];
			$supplier = ThinkDbBridge::name("zjmf_finance_api")->where("id", $supplierId)->find();
			if ($product["upstream_pid"] > 0) {
				$returndata["zjmf_api"] = $supplier["name"] ?? "无";
				$header = zjmfCurl($supplierId, "host/header", ["host_id" => $host["dcimid"]], 30, "GET");
				$upstream = $this->upstreamHeaderData($header);
				$display = $this->upstreamHostFields($upstream);
				if (!$display) {
					$display = $this->storedUpstreamCostFields($host);
				} elseif ($host["upstream_cost"] != "-") {
					$display["amount"] = $host["upstream_cost"];
				}
				$returndata["upstream_host"] = $display;
			}
			$remoteProduct = zjmfCurl($supplierId, "/cart/get_product_config", ["pid" => $product["upstream_pid"]], 15, "GET");
			$returndata["zjmf_api"] = ["id" => $supplierId, "name" => ($supplier["name"] ?? "") . "-" . ($remoteProduct["data"]["products"]["name"] ?? "")];
		} elseif ($driver === "resource" && function_exists("resourceCurl")) {
			$header = HostUpstreamBinding::resourceCall($binding, "/host/header", ["host_id" => $host["dcimid"]], 30, "GET");
			$upstream = $this->upstreamHeaderData($header);
			$returndata["upstream_host"] = $this->upstreamHostFields($upstream);
		} elseif ($driver === "manual" || $driver === "whmcs") {
			$returndata["upstream_host"] = $this->storedUpstreamCostFields($host);
			$supplierId = $driver === "manual" ? $product["upper_reaches_id"] : $product["zjmf_api_id"];
			$upperReaches = ThinkDbBridge::name("zjmf_finance_api")->where("type", $driver)->where("id", $supplierId)->find();
			$returndata["manual"] = ["id" => $supplierId, "name" => $upperReaches["name"] ?? ""];
			if ($driver === "whmcs") {
				$returndata["product"]["api_type"] = "manual";
			} else {
				$resource = ThinkDbBridge::name("upper_reaches_res")->where("hid", $host["id"])->find();
				$returndata["host_data"]["upper_reaches_res"] = $resource["id"] ?? "";
				$returndata["host_data"]["upper_reaches_control_mode"] = $resource["control_mode"] ?? "";
			}
		}

		return [$upstream, $supplier];
	}

	private function upstreamHeaderData($response): array
	{
		return ($response["status"] ?? 400) == 200 && is_array($response["data"] ?? null) ? $response["data"] : [];
	}

	private function upstreamHostFields(array $upstream): array
	{
		$host = $upstream["host_data"] ?? null;
		if (!is_array($host) || !$host) {
			return [];
		}
		$fields = [
			"domain", "regdate", "nextduedate", "domainstatus", "domainstatus_desc", "firstpaymentamount",
			"firstpaymentamount_desc", "amount", "amount_desc", "promo_code", "payment", "payment_zh",
			"billingcycle", "billingcycle_desc",
		];
		$display = [];
		foreach ($fields as $field) {
			$display[$field] = $host[$field] ?? "";
		}

		return $display;
	}

	private function storedUpstreamCostFields(array $host): array
	{
		return ["amount" => $host["upstream_cost"] ?: "-", "amount_desc" => "-", "firstpaymentamount" => "-", "firstpaymentamount_desc" => "-"];
	}

	private function projectModuleActions(array &$returndata, array $product, array $selectedProduct, array $host_data, array $upstream_data): void
	{
		$hostid = $host_data["id"];
		$returndata["reinstall_random_port"] = false;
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
			if ($selectedProduct["config_option1"] == "bms") {
				$dcim = new \app\common\logic\Dcim();
				$returndata["module_button"] = $dcim->moduleAdminButton($host_data["dcimid"]);
			}
		} else {
			$returndata["module_button"] = $provision_logic->adminButtonOutput($hostid);
			$returndata["module_admin_area"] = $provision_logic->adminArea($hostid);
			$returndata["module_power_status"] = $provision_logic->checkDefineFunc($hostid, "Status");
			$returndata["module_admin_main_area"] = $provision_logic->adminAreaMainOutput($hostid);
		}
		$this->addPushInfoBtn($host_data, $returndata["module_button"]);
		$returndata["module_upgrade"] = false;
		$upgrade_logic = new \app\common\logic\Upgrade();
		if ($upgrade_logic->judgeUpgradeConfig($hostid)) {
			if ($product["type"] == "dcimcloud" || $product["type"] == "dcim" || $product["api_type"] == "zjmf_api") {
				$returndata["module_upgrade"] = true;
			} else {
				$returndata["module_upgrade"] = $provision_logic->checkDefineFunc($hostid, "ChangePackage");
			}
		}
	}

	private function projectDcim(array &$returndata, array $product, array $selectedProduct, array $host_data, ?array $zjmf_api): void
	{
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
					if ($selectedProduct["api_type"] == "zjmf_api") {
						$returndata["dcim"]["url"] = $this->supplierDcimUrl($zjmf_api, "/#/server/billing?id=", $host_data["dcimid"]);
					} else {
						$admin_auth["create"] = "off";
						$dcim = new \app\common\logic\Dcim($host_data["serverid"]);
						if ($selectedProduct["config_option1"] == "bms") {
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
			$returndata["dcim"]["server_group"] = explode("|", (string) ($dcim_server_group["sub_option"] ?? ""))[0];
		}
		if ($product["type"] == "dcimcloud") {
			if ($host_data["dcimid"] > 0) {
				if ($selectedProduct["api_type"] == "zjmf_api") {
					$returndata["dcim"]["url"] = $this->supplierDcimUrl($zjmf_api, "/#/cloud-server-info?id=", $host_data["dcimid"]);
				} else {
					$dcimcloud = new \app\common\logic\DcimCloud($host_data["serverid"]);
					$returndata["dcim"]["url"] = $dcimcloud->url . "/#/cloudsHome?id=" . $host_data["dcimid"];
				}
			}
		}
	}

	private function supplierDcimUrl(?array $supplier, string $path, $dcimId): string
	{
		return empty($supplier) ? "" : trim($supplier["hostname"], "/") . $path . $dcimId;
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

	private function addPushInfoBtn($host_data, &$btn)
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
