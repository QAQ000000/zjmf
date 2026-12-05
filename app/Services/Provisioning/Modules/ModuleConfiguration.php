<?php

namespace App\Services\Provisioning\Modules;

final class ModuleConfiguration
{
    public function __construct(private readonly ModuleContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 获取模块产品配置
	 * @param  string $module  模块名称
	 * @return [type]         [description]
	 */
	public function getModuleConfigOptions($module = "", $hidden_key = true)
	{
		$result = [];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return [["name" => "插件未授权"]];
				}
			}
			if (function_exists($module . "_ConfigOptions")) {
				$res = call_user_func($module . "_ConfigOptions");
				if (is_array($res)) {
					$res = array_slice($res, 0, $this->context->maxOptions());
					foreach ($res as $k => $v) {
						$type = $v["type"];
						$one = [];
						foreach ($this->context->options()[$type] as $kk => $vv) {
							if ($hidden_key && $vv == "key") {
								continue;
							}
							if (isset($v[$vv])) {
								if ($vv == "options") {
									if (is_string($v[$vv])) {
										$arr = explode(",", $v[$vv]);
										foreach ($arr as $vvv) {
											$one[$vv][] = ["value" => $vvv, "name" => $vvv];
										}
									} else {
										if (is_array($v[$vv])) {
											foreach ($v[$vv] as $kkk => $vvv) {
												$one[$vv][] = ["value" => $kkk, "name" => $vvv];
											}
										}
									}
									continue;
								} else {
									$one[$vv] = $v[$vv];
								}
							} else {
								$one[$vv] = "";
							}
						}
						$result[] = $one;
					}
				} else {
					$result = [];
				}
			}
		}
		return $result;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-20
	 * 获取模块metadata
	 * @param  string $module 模块名称
	 * @return [type]         [description]
	 */
	public function getModuleMetaData($module = "")
	{
		$res = ["APIVersion" => "", "HelpDoc" => ""];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_MetaData")) {
				$data = call_user_func($module . "_MetaData");
				foreach ($res as $k => $v) {
					if (isset($data[$k])) {
						$res[$k] = $data[$k];
					}
				}
			}
		}
		return $res;
	}
}
