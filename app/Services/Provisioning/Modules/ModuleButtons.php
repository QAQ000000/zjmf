<?php

namespace App\Services\Provisioning\Modules;

final class ModuleButtons
{
    public function __construct(private readonly ModuleContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 获取前台自定义的标准按钮
	 * @return [type] [description]
	 */
	public function clientButton($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$button = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $button;
				}
			}
			$function = $module . "_ClientButton";
			if (function_exists($function)) {
				$buttons = call_user_func($function, $params);
				if (!is_array($buttons)) {
					$button = [];
				} else {
					foreach ($buttons as $k => $v) {
						if (!is_array($v)) {
							unset($button[$k]);
						} else {
							$button[] = ["type" => "custom", "func" => $k, "name" => $v["name"] ?? $k, "place" => in_array($v["place"] ?? null, ["control", "console"], true) ? $v["place"] : "control", "desc" => $v["desc"] ?? ""];
						}
					}
				}
			}
		}
		return $button;
	}
	public function clientButtonOutput($hostid = 0)
	{
		$default_button = $this->context->provision->defaultButton($hostid, false);
		$custom_button = $this->context->provision->clientButton($hostid);
		$button = $default_button;
		foreach ($custom_button as $k => $v) {
			$button[$v["place"]][] = ["type" => $v["type"], "func" => $v["func"], "name" => $v["name"], "desc" => $v["desc"] ?? ""];
		}
		if (!isset($button["control"])) {
			$button["control"] = [];
		}
		if (!isset($button["console"])) {
			$button["console"] = [];
		}
		return $button;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 获取后台自定义按钮
	 * @param  int   $hostid hostid
	 * @return [type]         [description]
	 */
	public function adminButton($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$button = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $button;
				}
			}
			$function = $module . "_AdminButton";
			if (function_exists($function)) {
				$buttons = call_user_func($function, $params);
				if (!is_array($buttons)) {
					$button = [];
				} else {
					$hide = $this->context->provision->adminButtonHide($module, $params);
					foreach ($buttons as $k => $v) {
						if (!is_string($v) || ($hide[$k] ?? false) === true) {
							unset($button[$k]);
						} else {
							$button[] = ["type" => "custom", "func" => $k, "name" => $v];
						}
					}
				}
			}
		}
		return $button;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 获取模块默认定义的按钮
	 * @param  int 	   $hostid 		hostid
	 * @param  bool    $is_admin    true后台,false前台
	 * @return [type]          [description]
	 */
	public function defaultButton($hostid = 0, $is_admin = true)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$button = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $button;
				}
			}
			$hide = $this->context->provision->adminButtonHide($module, $params);
			foreach ($this->context->support() as $k => $v) {
				if (!function_exists($module . "_" . $k) || ($v["type"] ?? null) !== "button") {
					continue;
				}
				if ($is_admin) {
					if (($v["auth"] == "admin" || $v["auth"] == "both") && ($hide[$k] ?? false) !== true) {
						if (($params["domainstatus"] == "Active" || $params["domainstatus"] == "Suspended") && $k == "CreateAccount") {
							continue;
						}
						$button[] = ["type" => "default", "func" => $v["func"], "name" => $v["des"]];
					}
				} else {
					if ($v["auth"] == "user" || $v["auth"] == "both") {
						$button[$v["place"]][] = ["type" => "default", "func" => $v["func"], "name" => $v["des"]];
					}
				}
			}
		}
		return $button;
	}
	/**
	 * 时间 2020-09-14
	 * @title 要隐藏的后台按钮方法
	 * @author hh
	 * @version v1
	 * @param   [type] $module [description]
	 * @param   [type] $params [description]
	 */
	public function adminButtonHide($module, $params)
	{
		$func = $module . "_AdminButtonHide";
		$result = [];
		if (function_exists($func)) {
			$res = call_user_func($func, $params);
			if (is_array($res)) {
				foreach ($res as $v) {
					if (is_string($v)) {
						$result[$v] = true;
					}
				}
			}
		}
		return $result;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 获取后台自定义按钮标准输出
	 * @param  int   $hostid hostid
	 * @return [type]         [description]
	 */
	public function adminButtonOutput($hostid = 0)
	{
		$button = $this->context->provision->defaultButton($hostid);
		$params = $this->context->provision->getParams($hostid);
		if ($params["domainstatus"] == "Pending") {
			foreach ($button as $k => $v) {
				if ($v["func"] != "create") {
					unset($button[$k]);
				}
			}
			$button = array_values($button);
		}
		if ($params["domainstatus"] != "Suspended") {
			foreach ($button as $k => $v) {
				if ($v["func"] == "unsuspend") {
					unset($button[$k]);
				}
			}
			$button = array_values($button);
		}
		if ($params["domainstatus"] != "Pending") {
			$custom_button = $this->context->provision->adminButton($hostid);
			foreach ($custom_button as $k => $v) {
				$button[] = ["type" => $v["type"], "func" => $v["func"], "name" => $v["name"]];
			}
		}
		return $button;
	}
}
