<?php

namespace App\Services\Logic;

use App\Services\Provisioning\Modules;

class Provision
{
	public $modules = [];
	public $is_admin = false;
	protected $hostid = 0;
	protected $params = [];
	protected $hostModel;
	protected $support = ["CreateAccount" => ["type" => "button", "auth" => "admin", "func" => "create", "des" => "开通"], "SuspendAccount" => ["type" => "button", "auth" => "admin", "func" => "suspend", "des" => "暂停"], "UnsuspendAccount" => ["type" => "button", "auth" => "admin", "func" => "unsuspend", "des" => "解除暂停"], "TerminateAccount" => ["type" => "button", "auth" => "admin", "func" => "terminate", "des" => "删除"], "Renew" => ["auth" => "both", "des" => "续费"], "ChangePackage" => ["des" => "升降级"], "On" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "on", "des" => "开机"], "Off" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "off", "des" => "关机"], "Reboot" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "reboot", "des" => "重启"], "HardOff" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "hard_off", "des" => "硬关机"], "HardReboot" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "hard_reboot", "des" => "硬重启"], "Reinstall" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "reinstall", "des" => "重装系统"], "CrackPassword" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "crack_pass", "des" => "重置密码"], "RescueSystem" => ["type" => "button", "auth" => "both", "place" => "control", "func" => "rescueSystem", "des" => "救援系统"], "Vnc" => ["type" => "button", "auth" => "both", "place" => "console", "func" => "vnc", "des" => "VNC"], "Sync" => ["type" => "button", "auth" => "admin", "place" => "control", "func" => "sync", "des" => "拉取信息"], "Status" => ["auth" => "both", "func" => "status", "des" => "获取状态"], "ManagePanel" => ["type" => "button", "auth" => "admin", "func" => "panel", "des" => "管理面板"]];
	protected $options = ["text" => ["name", "placeholder", "description", "default", "type", "key"], "password" => ["name", "placeholder", "description", "default", "type", "key"], "yesno" => ["name", "description", "default", "type", "key"], "radio" => ["name", "description", "options", "default", "type", "key"], "dropdown" => ["name", "description", "options", "default", "type", "key"], "textarea" => ["name", "placeholder", "description", "default", "rows", "cols", "type", "key"]];
	protected $other_params = [];
	protected $max_option = 23;
	// 属性默认值不能调用函数，改为构造函数内初始化
	private $dir;
	private $dir2;
	public function __construct()
	{
		$this->dir = plugin_root() . "servers/";
		$this->dir2 = (defined("WEB_ROOT") ? WEB_ROOT : "/") . "plugins/servers/";
		$this->getOriginModules();
	}
	public function __call($name, $arguments = [])
	{
		if (isset($this->support[ucfirst($name)])) {
			if ($name == "reinstall" || $name == "Reinstall") {
				$this->other_params["os"] = $arguments[1];
				$this->other_params["os_name"] = $arguments[2];
			} else {
				if ($name == "changePackage" || $name == "ChangePackage") {
					$this->other_params["old_config"] = $arguments[1];
				} else {
					if ($name == "crackPassword" || $name == "CrackPassword") {
						$this->other_params["new_pass"] = $arguments[1];
					}
				}
			}
			return $this->execSupportFunc($name, $arguments[0]);
		}
		return ["status" => "error", "msg" => lang("NO_SUPPORT_FUNCTION"), "no_support_function" => true];
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 获取所有可用模块
	 * @return [type]         [description]
	 */
	public function getModules()
	{
		$data = [];
		foreach ($this->modules as $k => $v) {
			$data[] = ["value" => $k, "name" => $v];
		}
		return $data;
	}
	/** @see Modules\ModuleConfiguration::getModuleConfigOptions() */
	public function getModuleConfigOptions($module = "", $hidden_key = true)
	{
		return (new Modules\ModuleConfiguration($this->moduleContext()))->getModuleConfigOptions($module, $hidden_key);
	}
	/** @see Modules\ModuleConfiguration::getModuleMetaData() */
	public function getModuleMetaData($module = "")
	{
		return (new Modules\ModuleConfiguration($this->moduleContext()))->getModuleMetaData($module);
	}
	public function checkAndRequire($module = "")
	{
		if (!empty($module) && isset($this->modules[$module])) {
			if (file_exists($this->dir . $module . "/" . $module . ".php")) {
				require_once $this->dir . $module . "/" . $module . ".php";
				return true;
			}
			if (file_exists($this->dir2 . $module . "/" . $module . ".php")) {
				require_once $this->dir2 . $module . "/" . $module . ".php";
				return true;
			}
		}
		return false;
	}
	/** @see Modules\ModuleViews::clientArea() */
	public function clientArea($hostid = 0)
	{
		return (new Modules\ModuleViews($this->moduleContext()))->clientArea($hostid);
	}
	/** @see Modules\ModuleViews::clientAreaDetail() */
	public function clientAreaDetail($hostid, $key, $api_url = "")
	{
		return (new Modules\ModuleViews($this->moduleContext()))->clientAreaDetail($hostid, $key, $api_url);
	}
	/** @see Modules\ModuleViews::adminArea() */
	public function adminArea($hostid = 0)
	{
		return (new Modules\ModuleViews($this->moduleContext()))->adminArea($hostid);
	}
	/** @see Modules\ModuleButtons::clientButton() */
	public function clientButton($hostid = 0)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->clientButton($hostid);
	}
	/** @see Modules\ModuleViews::chart() */
	public function chart($hostid)
	{
		return (new Modules\ModuleViews($this->moduleContext()))->chart($hostid);
	}
	/** @see Modules\ModuleButtons::clientButtonOutput() */
	public function clientButtonOutput($hostid = 0)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->clientButtonOutput($hostid);
	}
	/** @see Modules\ModuleOperations::execClientButton() */
	public function execClientButton($hostid = 0, $func = "")
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->execClientButton($hostid, $func);
	}
	/** @see Modules\ModuleButtons::adminButton() */
	public function adminButton($hostid = 0)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->adminButton($hostid);
	}
	/** @see Modules\ModuleButtons::defaultButton() */
	public function defaultButton($hostid = 0, $is_admin = true)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->defaultButton($hostid, $is_admin);
	}
	/** @see Modules\ModuleButtons::adminButtonHide() */
	public function adminButtonHide($module, $params)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->adminButtonHide($module, $params);
	}
	/** @see Modules\ModuleButtons::adminButtonOutput() */
	public function adminButtonOutput($hostid = 0)
	{
		return (new Modules\ModuleButtons($this->moduleContext()))->adminButtonOutput($hostid);
	}
	/** @see Modules\ModuleViews::clientAreaMainOutput() */
	public function clientAreaMainOutput($hostid = 0)
	{
		return (new Modules\ModuleViews($this->moduleContext()))->clientAreaMainOutput($hostid);
	}
	/** @see Modules\ModuleViews::adminAreaMainOutput() */
	public function adminAreaMainOutput($hostid = 0)
	{
		return (new Modules\ModuleViews($this->moduleContext()))->adminAreaMainOutput($hostid);
	}
	/** @see Modules\ModuleOperations::execAdminButton() */
	public function execAdminButton($hostid = 0, $func = "")
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->execAdminButton($hostid, $func);
	}
	/** @see Modules\ModuleLifecycle::adminSave() */
	public function adminSave($hostid = 0)
	{
		return (new Modules\ModuleLifecycle($this->moduleContext()))->adminSave($hostid);
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 设置hostid
	 * @param  int    $hostid hostid
	 * @return [type]         [description]
	 */
	public function setHost($hostid = 0)
	{
		if (!empty($hostid)) {
			$this->hostid = $hostid;
		}
		return $this;
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-11-21
	 * 获取所有可用模块
	 * @return [type]         [description]
	 */
	protected function getOriginModules()
	{
		if (empty($this->modules)) {
			$modules = [];
			if (is_dir($this->dir)) {
				if ($handle = opendir($this->dir)) {
					while (($file = readdir($handle)) !== false) {
						if ($file != "." && $file != ".." && filetype($this->dir . $file) == "dir" && preg_match("/^[a-z][a-z0-9]+\$/", $file)) {
							if (file_exists($this->dir . $file . "/" . $file . ".php")) {
								require_once $this->dir . $file . "/" . $file . ".php";
								if (function_exists($file . "_MetaData")) {
									$data = call_user_func($file . "_MetaData");
									$modules[$file] = $data["DisplayName"] ?: ucfirst($file);
								} else {
									$modules[$file] = ucfirst($file);
								}
							}
						}
					}
					closedir($handle);
				}
			}
			if (is_dir($this->dir2)) {
				if ($handle = opendir($this->dir2)) {
					while (($file = readdir($handle)) !== false) {
						if ($file != "." && $file != ".." && filetype($this->dir2 . $file) == "dir" && preg_match("/^[a-z][a-z0-9]+\$/", $file)) {
							if (file_exists($this->dir2 . $file . "/" . $file . ".php")) {
								require_once $this->dir2 . $file . "/" . $file . ".php";
								if (function_exists($file . "_MetaData")) {
									$data = call_user_func($file . "_MetaData");
									$modules[$file] = $data["DisplayName"] ?: ucfirst($file);
								} else {
									$modules[$file] = ucfirst($file);
								}
							}
						}
					}
					closedir($handle);
				}
			}
			ksort($modules);
			$this->modules = $modules;
		}
		return $this->modules;
	}
	/** @see Modules\ModuleOperations::execSupportFunc() */
	protected function execSupportFunc($name, $hostid = 0)
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->execSupportFunc($name, $hostid);
	}
	/** @see Modules\ModuleOperations::moduleFunctionExists() */
	public function moduleFunctionExists($name, $hostid = 0)
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->moduleFunctionExists($name, $hostid);
	}
	/** @see Modules\ModuleOperations::execCustomFunc() */
	public function execCustomFunc($name, $hostid = 0, $type = "client")
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->execCustomFunc($name, $hostid, $type);
	}
	/** @see Modules\ModuleUsage::getChartData() */
	public function getChartData($hostid = 0, $chart_data = [])
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->getChartData($hostid, $chart_data);
	}
	/** @see Modules\ModuleUsage::usageUpdate() */
	public function usageUpdate($module, $hostid)
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->usageUpdate($module, $hostid);
	}
	/** @see Modules\ModuleUsage::afterFlowPacketPaid() */
	public function afterFlowPacketPaid($hostid, $packet)
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->afterFlowPacketPaid($hostid, $packet);
	}
	/** @see Modules\ModuleLifecycle::testLink() */
	public function testLink($module, $data)
	{
		return (new Modules\ModuleLifecycle($this->moduleContext()))->testLink($module, $data);
	}
	/** @see Modules\ModuleUsage::trafficUsage() */
	public function trafficUsage($hostid, $start, $end)
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->trafficUsage($hostid, $start, $end);
	}
	/** @see Modules\ModuleUsage::checkDefineUsage() */
	public function checkDefineUsage($hostid)
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->checkDefineUsage($hostid);
	}
	/** @see Modules\ModuleUsage::checkDefineFunc() */
	public function checkDefineFunc($hostid, $func = "")
	{
		return (new Modules\ModuleUsage($this->moduleContext()))->checkDefineFunc($hostid, $func);
	}
	/** @see Modules\ModuleLifecycle::createTicket() */
	public function createTicket($hostid, $ticket_data)
	{
		return (new Modules\ModuleLifecycle($this->moduleContext()))->createTicket($hostid, $ticket_data);
	}
	/** @see Modules\ModuleLifecycle::replyTicket() */
	public function replyTicket($hostid, $ticket)
	{
		return (new Modules\ModuleLifecycle($this->moduleContext()))->replyTicket($hostid, $ticket);
	}
	public function getParams($hostid = 0)
	{
		if (empty($this->hostModel)) {
			$this->hostModel = new \app\common\model\HostModel();
		}
		$this->setHost($hostid);
		if (!isset($this->params[$this->hostid])) {
			$params = $this->hostModel->getProvisionParams($this->hostid);
			$module_config = $this->getModuleConfigOptions($params["module_type"], false);
			if (!empty($module_config)) {
				$i = 0;
				foreach ($module_config as $v) {
					$i++;
					if (empty($v["key"])) {
						continue;
					}
					if (!isset($params["configoptions"][$v["key"]])) {
						$params["configoptions"][$v["key"]] = $params["config_option" . $i];
					}
				}
			}
			$this->params[$this->hostid] = $params;
		}
		return $this->params[$this->hostid] ?: [];
	}
	public function moduleCustomButton($name, $req, $hostid = 0, $type = "client")
	{
		$result["status"] = "error";
		$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		return $result;
	}
	/** @see Modules\ModuleOperations::sslCertCustomButton() */
	public function sslCertCustomButton($name, $req, $hostid = 0, $type = "client")
	{
		return (new Modules\ModuleOperations($this->moduleContext()))->sslCertCustomButton($name, $req, $hostid, $type);
	}
	/** @see Modules\ModuleLifecycle::downloadResource() */
	public function downloadResource($param)
	{
		return (new Modules\ModuleLifecycle($this->moduleContext()))->downloadResource($param);
	}

    private function moduleContext(): Modules\ModuleContext
    {
        return new Modules\ModuleContext(
            provision: $this,
            primaryDirectory: fn () => $this->dir,
            publicDirectory: fn () => $this->dir2,
            maxOptions: fn () => $this->max_option,
            options: fn () => $this->options,
            support: fn () => $this->support,
            otherParameters: fn () => $this->other_params,
            authorize: static fn (...$arguments) => serverModuleIdcsmartauthorize(...$arguments),
            log: static fn (...$arguments) => active_log_final(...$arguments),
            upstream: static fn (...$arguments) => zjmfCurl(...$arguments),
        );
    }
}
