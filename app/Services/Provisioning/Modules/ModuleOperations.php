<?php

namespace App\Services\Provisioning\Modules;

final class ModuleOperations
{
    public function __construct(private readonly ModuleContext $context) {}

	/**
	 * 执行前台标准输出按钮方法
	 * @author 	huanghao
	 * @time    2019-11-21
	 * @param   int    $hostid  hostid
	 * @param   string $func  	执行的方法
	 * @return  [type]     [description]
	 */
	public function execClientButton($hostid = 0, $func = "")
	{
		$params = $this->context->provision->getParams($hostid);
		if (empty($params)) {
			$result["status"] = "error";
			$result["msg"] = "ID错误";
			return $result;
		}
		if ($params["domainstatus"] != "Active" || request()->uid != $params["uid"]) {
			$result["status"] = "error";
			$result["msg"] = "不能执行该操作";
			return $result;
		}
		if ($params["api_type"] == "zjmf_api") {
			$post_data["id"] = $params["dcimid"];
			$post_data["func"] = $func;
			$result = $this->context->upstream($params["zjmf_api_id"], "/provision/button", $post_data);
		} else {
			$module = $params["module_type"];
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return ["status" => "error", "msg" => "插件未授权"];
				}
			}
			$button = $this->context->provision->clientButton($hostid);
			if (in_array($func, array_filter(array_column($button, "func")))) {
				$function = $module . "_" . $func;
				if (function_exists($function)) {
					$res = call_user_func($function, $params);
					if (is_array($res)) {
						return $res;
					} else {
						if ($res === null || $res == "success" || $res == "ok") {
							return ["status" => "success"];
						} else {
							return ["status" => "error", "msg" => \strval($res)];
						}
					}
				}
				return ["status" => "success"];
			}
			$result = ["status" => "error", "msg" => "错误的方法"];
		}
		return $result;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 执行后台自定义按钮方法
	 * @param  int    $hostid hostid
	 * @param  string $func   插件方法
	 * @return [type]         [description]
	 */
	public function execAdminButton($hostid = 0, $func = "")
	{
		$params = $this->context->provision->getParams($hostid);
		if (empty($params)) {
			$result["status"] = "error";
			$result["msg"] = "ID错误";
			return $result;
		}
		if ($params["api_type"] == "zjmf_api") {
			$post_data["id"] = $params["dcimid"];
			$post_data["func"] = $func;
			$result = $this->context->upstream($params["zjmf_api_id"], "/provision/button", $post_data);
		} else {
			$module = $params["module_type"];
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$button = $this->context->provision->adminButton($hostid);
			if (in_array($func, array_filter(array_column($button, "func")))) {
				$function = $module . "_" . $func;
				if (function_exists($function)) {
					$res = call_user_func($function, $params);
					if (is_array($res)) {
						$result = $res;
					} else {
						if ($res === null || $res == "success" || $res == "ok") {
							$result["status"] = "success";
						} else {
							$result["status"] = "error";
							$result["msg"] = $module . "模块错误:" . \strval($res);
						}
					}
				} else {
					$result["status"] = "error";
					$result["msg"] = lang("NO_SUPPORT_FUNCTION");
				}
			} else {
				$result["status"] = "error";
				$result["msg"] = lang("NO_SUPPORT_FUNCTION");
			}
			if (!empty($module) && !empty($params["hostid"])) {
				if ($result["status"] == "success") {
					$this->context->log(lang("MODULE_EXEC_SUCCESS", [$module, $func, $params["hostid"]]));
				} else {
					$this->context->log(lang("MODULE_EXEC_FAILED", [$module, $func, $params["hostid"], $result["msg"]]));
				}
			}
		}
		return $result;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 执行支持的方法
	 * @param  string $name   方法名称
	 * @param  int    $hostid hostid
	 * @return [type]         [description]
	 */
	public function execSupportFunc($name, $hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if (function_exists($module . "_idcsmartauthorize")) {
			$res = $this->context->authorize($module);
			if ($res["status"] != 200) {
				$result["status"] = "error";
				$result["msg"] = "插件未授权";
				return $result;
			}
		}
		$define = false;
		$name = ucfirst($name);
		if ($this->context->provision->checkAndRequire($module)) {
			$function = $module . "_" . $name;
			if (function_exists($function)) {
				if ($name == "Reinstall") {
					$params["reinstall_os"] = $this->context->otherParameters()["os"];
					$params["reinstall_os_name"] = $this->context->otherParameters()["os_name"];
				} elseif ($name == "ChangePackage") {
					$params["old_configoptions"] = $this->context->otherParameters()["old_config"];
				}
				// Both Kangle Renew callbacks only call UnsuspendAccount. Leave that to the guarded step.
				if ($name === "Renew" && in_array($module, ["kanglehost", "wlkanglepro"], true) && $params["domainstatus"] === "Suspended") {
					$res = ["status" => "success", "msg" => "保留暂停状态"];
				} elseif ($module === "bthosts" && $name === "Renew") {
					$res = (new BthostsRenewal())->renew($params);
				} elseif ($name == "CrackPassword") {
					$res = call_user_func($function, $params, $this->context->otherParameters()["new_pass"]);
				} else {
					$res = call_user_func($function, $params);
				}
				if (is_array($res)) {
					$result = $res;
				} else {
					if ($res === null || $res == "success" || $res == "ok") {
						$result["status"] = "success";
						$result["msg"] = "操作成功";
					} else {
						$result = ["status" => "error", "msg" => \strval($res)];
					}
				}
				$define = true;
			} else {
				$result["status"] = "error";
				$result["msg"] = lang("NO_SUPPORT_FUNCTION");
				$result["no_support_function"] = true;
			}
		} else {
			$result["status"] = "error";
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
			$result["no_support_function"] = true;
		}
		if ($this->context->provision->is_admin && $result["status"] != "success" && !empty($module) && !empty($params["hostid"])) {
			$result["msg"] = $module . "模块错误:" . $result["msg"];
		}
		if (!empty($module) && !empty($params["hostid"]) && $define && $name != "Status") {
			if ($result["status"] == "success") {
				$this->context->log(lang("MODULE_EXEC_SUCCESS", [$module, $this->context->support()[$name]["des"], $params["hostid"]]), 0, 2, $params["hostid"]);
			} else {
				$this->context->log(lang("MODULE_EXEC_FAILED", [$module, $this->context->support()[$name]["des"], $params["hostid"], $result["msg"]]), 0, 2, $params["hostid"]);
			}
		}
		return $result;
	}
	public function moduleFunctionExists($name, $hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$name = ucfirst($name);
		if ($this->context->provision->checkAndRequire($module)) {
			$function = $module . "_" . $name;
			if (function_exists($function)) {
				return true;
			}
		}
		return false;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 执行自定义的方法
	 * @param  string $name   方法名称
	 * @param  int    $hostid hostid
	 * @return [type]         [description]
	 */
	public function execCustomFunc($name, $hostid = 0, $type = "client")
	{
		return $this->customAction($name, $hostid, $type);
	}

	public function sslCertCustomButton($name, $req, $hostid = 0, $type = "client")
	{
		return $this->customAction($name, $hostid, $type, $req);
	}

	private function customAction($name, $hostid, $type, ...$arguments): array
	{
		$unsupported = ["status" => "error", "msg" => lang("NO_SUPPORT_FUNCTION")];
		if (!is_string($name) || $name === "" || !in_array($type, ["client", "admin"], true)) {
			return $unsupported;
		}
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"] ?? null;
		if (!is_string($module) || $module === "" || !$this->context->provision->checkAndRequire($module)) {
			return $unsupported;
		}
		if (function_exists($module . "_idcsmartauthorize") && ($this->context->authorize($module)["status"] ?? null) != 200) {
			return ["status" => "error", "msg" => "插件未授权"];
		}
		$allowFunction = $module . "_AllowFunction";
		$allow = function_exists($allowFunction) ? $allowFunction() : [];
		$actions = is_array($allow) ? ($allow[$type] ?? null) : null;
		$function = $module . "_" . $name;
		if (!is_array($actions) || !in_array($name, $actions, true) || !function_exists($function)) {
			return $unsupported;
		}
		// 宝塔显式将 Sync 注册为客户自定义按钮，其他标准动作需走各自的权限检查。
		$clientSync = $module === "bthosts" && $type === "client" && $name === "Sync";
		if (!$clientSync && isset(array_change_key_case($this->context->support())[strtolower($name)])) {
			return $unsupported;
		}
		$result = $function($params, ...$arguments);
		if (is_array($result)) {
			return $result + ["status" => "error", "msg" => ""];
		}
		if (in_array($result, ["success", "ok"], true)) {
			return ["status" => "success", "msg" => ""];
		}
		return is_string($result) ? ["status" => "error", "msg" => $result] : $unsupported;
	}
}
