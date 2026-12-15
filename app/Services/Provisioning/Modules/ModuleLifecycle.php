<?php

namespace App\Services\Provisioning\Modules;

final class ModuleLifecycle
{
    public function __construct(private readonly ModuleContext $context) {}

	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 后台保存服务时触发
	 * @param  int    $hostid hostid
	 * @return [type]         [description]
	 */
	public function adminSave($hostid = 0)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"];
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					return true;
				}
			}
			$function = $module . "_AdminSave";
			if (function_exists($function)) {
				return call_user_func($function, $params);
			}
		}
		return true;
	}
	public function createTicket($hostid, $ticket_data)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"] ?? "";
		$function = $module . "_CreateTicket";
		if ($module !== "" && $this->context->provision->checkAndRequire($module) && function_exists($function)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$params["ticket"] = $ticket_data;
			call_user_func($function, $params);
		}
	}
	public function replyTicket($hostid, $ticket)
	{
		$params = $this->context->provision->getParams($hostid);
		$module = $params["module_type"] ?? "";
		$function = $module . "_ReplyTicket";
		if ($module !== "" && $this->context->provision->checkAndRequire($module) && function_exists($function)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$params["ticket"] = $ticket["ticket"];
			$params["ticket_reply"] = $ticket["ticket_reply"];
			call_user_func($function, $params);
		}
	}
	public function testLink($module, $data)
	{
		if ($this->context->provision->checkAndRequire($module)) {
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = $this->context->authorize($module);
				if ($res["status"] != 200) {
					$result["status"] = 400;
					$result["msg"] = "插件未授权";
					return $result;
				}
			}
			$function = $module . "_TestLink";
			if (function_exists($function)) {
				$res = call_user_func($function, $data);
				$result["status"] = 200;
				if (is_array($res)) {
					if ($res["status"] == 200 || $res["status"] == "success") {
						$result["data"]["server_status"] = \intval($res["data"]["server_status"]);
						if (isset($res["data"]["msg"])) {
							$result["data"]["msg"] = $res["data"]["msg"];
						}
					} else {
						$result["status"] = 400;
						$result["msg"] = $res["msg"] ?: "连接失败";
					}
				} else {
					if ($res == "ok" || $res == "success") {
						$result["data"]["server_status"] = 1;
					} else {
						$result["status"] = 400;
						$result["data"]["server_status"] = 0;
						$result["data"]["msg"] = $res ?: "连接失败";
					}
				}
			} else {
				$result["status"] = 200;
				$result["data"]["server_status"] = 0;
				$result["data"]["msg"] = "模块未定义测试连接方法";
			}
		} else {
			$result["status"] = 200;
			$result["data"]["server_status"] = 0;
			$result["data"]["msg"] = "服务器组未关联模块";
		}
		return $result;
	}
}
