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
				if ($module === "bthosts" && $name === "Renew") {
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
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$define = false;
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$allow_func = $module . "_AllowFunction";
			if (function_exists($allow_func)) {
				$allow = call_user_func($allow_func);
				$default = array_keys($this->context->support());
				$allow = array_diff($allow, $default);
				$function = $module . "_" . $name;
				if (is_array($allow[$type]) && in_array($name, $allow[$type]) && function_exists($function)) {
					$res = call_user_func($function, $params);
					if (is_array($res)) {
						$result = $res;
					} else {
						if ($res == "success" || $res == "ok") {
							$result["status"] = "success";
						} else {
							$result = ["status" => "error", "msg" => \strval($res)];
						}
					}
					$define = true;
				} else {
					$result["status"] = "error";
					$result["msg"] = lang("NO_SUPPORT_FUNCTION");
				}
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
	public function sslCertCustomButton($name, $req, $hostid = 0, $type = "client")
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$define = false;
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$allow_func = $module . "_AllowFunction";
			if (function_exists($allow_func)) {
				$allow = call_user_func($allow_func);
				$default = array_keys($this->context->support());
				$allow = array_diff($allow, $default);
				$function = $module . "_" . $name;
				if (is_array($allow[$type]) && in_array($name, $allow[$type]) && function_exists($function)) {
					$res = call_user_func($function, $params, $req);
					if (is_array($res)) {
						$result = $res;
					} else {
						if ($res == "success" || $res == "ok") {
							$result["status"] = "success";
						} else {
							$result = ["status" => "error", "msg" => \strval($res)];
						}
					}
					$define = true;
				} else {
					$result["status"] = "error";
					$result["msg"] = lang("NO_SUPPORT_FUNCTION");
				}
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
}
