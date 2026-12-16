<?php

namespace App\Services\Admin;

use App\Services\System\AdminNavigationMetadata;
use Illuminate\Support\Facades\Schema;

final class AdminPermissionRuleDiscovery
{
	public function discover(callable $actions): array
	{
		$modules = ["admin"];
		$i = 0;
		$data = [];
		$navigation = Schema::hasColumn("auth_rule", "navigation") ? AdminNavigationMetadata::forRule([]) : null;
		foreach ($modules as $module) {
			$all_controller = $this->getController($module);
			foreach (($all_controller ?: []) as $controller) {
				$all_action = $actions($module, $controller);
				foreach (($all_action ?: []) as $action) {
					$controller = str_replace("Controller", "", $controller);
					$data[$i]["module"] = $module;
					$data[$i]["controller"] = $controller;
					$data[$i]["action"] = $action;
					if (!empty($module) && !empty($controller) && !empty($action)) {
						$rule_name = "app\\" . $module . "\\controller\\" . $controller . "controller::" . $action;
						$rule = db("auth_rule")->whereRaw("lower(name) = ?", [strtolower($rule_name)])->find();
						if (empty($rule)) {
							$idata = [];
							$idata["name"] = $rule_name;
							$idata["status"] = 1;
							$idata["app"] = "admin";
							$idata["type"] = "admin_url";
							if ($navigation !== null) {
								$idata["navigation"] = $navigation;
							}
							db("auth_rule")->insert($idata);
						}
					}
					$i++;
				}
			}
		}
		return $data;
	}

	private function getController($module)
	{
		if (empty($module)) {
			return null;
		}

		// 迁移后控制器统一位于 app/Http/Controllers/{Module}/，
		// 旧路径 app/{module}/controller/ 已不存在，需按新结构扫描。
		$moduleMap = [
			'admin'   => 'Admin',
			'home'    => 'Home',
			'api'     => 'Api',
			'openapi' => 'OpenApi',
		];
		$dir = $moduleMap[strtolower((string) $module)] ?? \Illuminate\Support\Str::studly((string) $module);
		$module_path = app_path("Http/Controllers/{$dir}");

		if (!is_dir($module_path)) {
			return null;
		}

		$ary_files = glob($module_path . "/*.php") ?: [];
		$files = [];
		foreach ($ary_files as $file) {
			if (is_dir($file)) {
				continue;
			}
			$files[] = basename($file, ".php");
		}
		return $files ?: null;
	}

	public function getAction($module, $controller)
	{
		if (empty($controller)) {
			return null;
		}
		$customer_functions = [];

		// 与 getController() 保持一致：按迁移后的目录结构定位控制器文件
		$moduleMap = [
			'admin'   => 'Admin',
			'home'    => 'Home',
			'api'     => 'Api',
			'openapi' => 'OpenApi',
		];
		$dir = $moduleMap[strtolower((string) $module)] ?? \Illuminate\Support\Str::studly((string) $module);
		$file = app_path("Http/Controllers/{$dir}/" . basename($controller) . ".php");

		if (file_exists($file)) {
			$content = file_get_contents($file);
			preg_match_all("/.*?public.*?function(.*?)\\(.*?\\)/i", $content, $matches);
			$functions = $matches[1];
			$inherents_functions = ["_initialize", "__construct", "getActionName", "isAjax", "display", "show", "fetch", "buildHtml", "assign", "__set", "get", "__get", "__isset", "__call", "error", "success", "ajaxReturn", "redirect", "__destruct", "_empty"];
			foreach ($functions as $func) {
				$func = trim($func);
				if (!in_array($func, $inherents_functions)) {
					$customer_functions[] = $func;
				}
			}
			return $customer_functions;
		} else {
			return false;
		}
		return null;
	}
}
