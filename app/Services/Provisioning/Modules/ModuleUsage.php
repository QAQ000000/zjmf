<?php

namespace App\Services\Provisioning\Modules;

final class ModuleUsage
{
    public function __construct(private readonly ModuleContext $context) {}

	public function getChartData($hostid = 0, $chart_data = [])
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$function = $module . "_ChartData";
			if (function_exists($function)) {
				$params["chart"] = $chart_data;
				$result = call_user_func($function, $params);
			} else {
				$result["status"] = "error";
				$result["msg"] = lang("NO_SUPPORT_FUNCTION");
			}
		} else {
			$result["status"] = "error";
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		}
		return $result;
	}
	public function usageUpdate($module, $hostid)
	{
		$result = ["status" => 400, "msg" => "模块未定义该方法"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$function = $module . "_UsageUpdate";
			if (function_exists($function)) {
				$response = call_user_func($function, $hostid);
				$result = $response ?? ["status" => 200];
			}
		}
		return $result;
	}
	public function trafficUsage($hostid, $start, $end)
	{
		$result = ["status" => 400, "msg" => "模块未定义该方法"];
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = 400;
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$function = $module . "_TrafficUsage";
			if (function_exists($function)) {
				$result = call_user_func($function, $params, $start, $end);
			}
		}
		return $result;
	}
	public function checkDefineUsage($hostid)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			$function = $module . "_TrafficUsage";
			if (function_exists($function)) {
				$result = true;
			} else {
				$result = false;
			}
		} else {
			$result = false;
		}
		return $result;
	}
	public function checkDefineFunc($hostid, $func = "")
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return false;
				}
			}
			$function = $module . "_" . $func;
			if (function_exists($function)) {
				if ($module == "nokvm") {
					if (empty($params["customfields"]["vserverid"]) && $params["domainstatus"] == "Pending") {
						$result = false;
					} else {
						$result = true;
					}
				} else {
					$result = true;
				}
			} else {
				$result = false;
			}
		} else {
			$result = false;
		}
		return $result;
	}
	public function afterFlowPacketPaid($hostid, $packet)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$function = $module . "_FlowPacketPaid";
			if (function_exists($function)) {
				$params["flow_packet"]["capacity"] = $packet["capacity"];
				$response = call_user_func($function, $params);
				if ($response === null || $response === true || $response === "success" || $response === "ok") {
					return ["status" => "success"];
				}
				return $response === false ? ["status" => "error", "msg" => "模块拒绝附加流量"] : $response;
			}
		}
		return ["status" => "error", "msg" => "模块未提供流量包交付"];
	}
}
