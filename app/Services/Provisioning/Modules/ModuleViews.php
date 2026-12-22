<?php

namespace App\Services\Provisioning\Modules;

use App\Services\Theme\PluginBladeView;

final class ModuleViews
{
    public function __construct(private readonly ModuleContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 模块前台输出(控制栏)
	 * @return [type] [description]
	 */
	public function clientArea($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$html = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $html;
				}
			}
			$function = $module . "_ClientArea";
			if (function_exists($function)) {
				$data = call_user_func($function, $params);
				if (is_array($data)) {
					foreach ($data as $k => $v) {
						if (is_array($v)) {
							$template = $v["template"] ?? null;
							$hasTemplate = is_string($template) && (
								PluginBladeView::hasTemplate($this->context->primaryDirectory() . $module, $template)
								|| PluginBladeView::hasTemplate($this->context->publicDirectory() . $module, $template)
							);
							// Some drivers declare only the tab name and select a template in ClientAreaOutput.
							$deferred = $template === null && !isset($v["html"])
								&& is_string($v["name"] ?? null) && function_exists($module . "_ClientAreaOutput");
							if ($hasTemplate || is_string($v["html"] ?? null) || $deferred) {
								$html[] = ["key" => $k, "name" => $v["name"] ?? $k];
							}
						} else {
							$html[] = ["key" => $k, "name" => $k];
						}
					}
				}
			}
		}
		return $html;
	}
	public function clientAreaDetail($hostid, $key, $api_url = "")
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$html = "";
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $html;
				}
			}
			$function = $module . "_ClientArea";
			if (function_exists($function)) {
				$data = call_user_func($function, $params);
				$detail_func = $module . "_ClientAreaOutput";
				if (isset($data[$key]) && function_exists($detail_func)) {
					$res = call_user_func($detail_func, $params, $key);
					if (is_array($res)) {
						$html = PluginBladeView::renderModule(
							[$this->context->primaryDirectory() . $module, $this->context->publicDirectory() . $module],
							$res,
							$api_url ?: request()->domain() . request()->rootUrl() . "/provision/custom/" . $hostid,
						) ?? $html;
					} else {
						if (is_string($res)) {
							$html = $res;
						} else {
							$html = \strval($res);
						}
					}
				} else {
					$html = "";
				}
			} else {
				$html = "";
			}
		} else {
			$html = "";
		}
		return $html;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 模块后台输出
	 * @return [type] [description]
	 */
	public function adminArea($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		$html = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return $html;
				}
			}
			$function = $module . "_AdminArea";
			if (function_exists($function)) {
				$arr = call_user_func($function, $params);
				foreach ($arr as $k => $v) {
					$html[] = ["name" => $k, "content" => \strval($v)];
				}
			}
		}
		return $html;
	}
	public function chart($hostid)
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
			$function = $module . "_Chart";
			if (function_exists($function)) {
				$buttons = call_user_func($function, $params);
				if (!is_array($buttons)) {
					$button = [];
				} else {
					foreach ($buttons as $k => $v) {
						if (!is_array($v)) {
							unset($button[$k]);
						} else {
							$button[] = ["type" => $k, "title" => $v["title"] ?: $k, "select" => $v["select"] ?? []];
						}
					}
				}
			}
		}
		return $button;
	}
	/**
	 * 时间 2020-09-18
	 * @title 前台主要输出
	 * @author hh
	 * @version v1
	 * @param   integer $hostid [description]
	 * @return  [type]          [description]
	 */
	public function clientAreaMainOutput($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return [];
				}
			}
			$func = $module . "_ClientAreaMainOutput";
			if (function_exists($func)) {
				return call_user_func($func, $params) ?: [];
			}
		}
		return [];
	}
	/**
	 * 时间 2020-09-18
	 * @title 后台主要输出
	 * @author hh
	 * @version v1
	 * @param   integer $hostid [description]
	 * @return  [type]          [description]
	 */
	public function adminAreaMainOutput($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return [];
				}
			}
			$func = $module . "_AdminAreaMainOutput";
			if (function_exists($func)) {
				return call_user_func($func, $params) ?: [];
			}
		}
		return [];
	}
}
