<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Suppliers\ManualResourceManager;
use App\Services\Admin\Suppliers\ManualSupplierRegistry;

/**
 * @title 上游资源管理模块
 */
class UpperReachesController extends AdminBaseController
{
	public $control_mode = [["name" => "不支持", "value" => "not_support", "disabled" => false], ["name" => "IPMI", "value" => "ipmi", "disabled" => false], ["name" => "魔方DCIM客户端", "value" => "dcim_client", "disabled" => false], ["name" => "OVH(开发中)", "value" => "ovh", "disabled" => true]];
	public $ipmi_button = ["status", "on", "off", "reboot", "vnc"];
	public $dcim_client_button = ["status", "on", "off", "reboot", "vnc", "reinstall", "crackPass"];
	public function index(\think\Request $request, ManualSupplierRegistry $service)
	{
		return $service->index($this->request);
	}

	public function addPost(\think\Request $request, ManualSupplierRegistry $service)
	{
		return $service->addPost($this->request, $this->lang);
	}

	public function editupPost(\think\Request $request, ManualSupplierRegistry $service)
	{
		return $service->editupPost($this->request, $this->lang);
	}

	public function delup(\think\Request $request, ManualSupplierRegistry $service)
	{
		return $service->delup($this->request, $this->lang);
	}

	public function upperIndex(\think\Request $request, ManualResourceManager $service)
	{
		return $service->upperIndex($this->request, $this->ipmi_button, $this->dcim_client_button);
	}

	public function addUpperPage(\think\Request $request, ManualResourceManager $service)
	{
		return $service->addUpperPage($this->control_mode);
	}

	public function addUpperPost(\think\Request $request, ManualResourceManager $service)
	{
		return $service->addUpperPost($this->request, $this->lang);
	}

	public function editUpperPage(\think\Request $request, ManualResourceManager $service)
	{
		return $service->editUpperPage($this->request, $this->control_mode);
	}

	public function editUpperPost(\think\Request $request, ManualResourceManager $service)
	{
		return $service->editUpperPost($this->request, $this->lang);
	}

	public function delUpper(\think\Request $request, ManualResourceManager $service)
	{
		return $service->delUpper($this->request, $this->lang);
	}

	public function allotUpper(\think\Request $request, ManualResourceManager $service)
	{
		return $service->allotUpper($this->request);
	}

	public function emptyUpper(\think\Request $request, ManualResourceManager $service)
	{
		return $service->emptyUpper($this->request);
	}

	/**
	 * @title IPMI获取电源状态
	 * @description 接口说明:IPMI获取电源状态
	 * @author xj
	 * @url /admin/upper/ipmi/status
	 * @method get
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function ipmiStatus(\think\Request $request)
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "ipmi") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["version" => $re["ipmi_version"], "ipmi_ip" => $re["ipmi"], "ipmi_user" => $re["root"], "ipmi_pwd" => $re["pwd"]];
		$res = $this->ipmiRequest("ipmi/status", $data, 10);
		if ($res["code"] == 200) {
			$result = ["status" => 200, "msg" => "电源状态获取成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE"), "power_status" => "error"];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => "error"]);
		}
		return jsonrule($result);
	}
	/**
	 * @title IPMI开机
	 * @description 接口说明:IPMI开机
	 * @author xj
	 * @url /admin/upper/ipmi/on
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function ipmiOn()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "ipmi") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["version" => $re["ipmi_version"], "ipmi_ip" => $re["ipmi"], "ipmi_user" => $re["root"], "ipmi_pwd" => $re["pwd"]];
		$res = $this->ipmiRequest("ipmi/on", $data);
		if ($res["code"] == 200) {
			$result = ["status" => 200, "msg" => "开机成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d开机成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d开机失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title IPMI关机
	 * @description 接口说明:IPMI关机
	 * @author xj
	 * @url /admin/upper/ipmi/off
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function ipmiOff()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "ipmi") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["version" => $re["ipmi_version"], "ipmi_ip" => $re["ipmi"], "ipmi_user" => $re["root"], "ipmi_pwd" => $re["pwd"]];
		$res = $this->ipmiRequest("ipmi/off", $data);
		if ($res["code"] == 200) {
			$result = ["status" => 200, "msg" => "关机成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d关机成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d关机失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title IPMI重启
	 * @description 接口说明:IPMI重启
	 * @author xj
	 * @url /admin/upper/ipmi/reboot
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function ipmiReboot()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "ipmi") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["version" => $re["ipmi_version"], "ipmi_ip" => $re["ipmi"], "ipmi_user" => $re["root"], "ipmi_pwd" => $re["pwd"]];
		$res = $this->ipmiRequest("ipmi/reboot", $data);
		if ($res["code"] == 200) {
			$result = ["status" => 200, "msg" => "重启成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d重启成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d重启失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title IPMI VNC
	 * @description 接口说明:IPMI VNC
	 * @author xj
	 * @url /admin/upper/ipmi/vnc
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return vnc_url:VNC地址
	 */
	public function ipmiVnc()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "ipmi") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["ipmi_ip" => $re["ipmi"], "ipmi_user" => $re["root"], "ipmi_pwd" => $re["pwd"]];
		$res = $this->ipmiRequest("vnc", $data);
		if ($res["code"] == 200) {
			$result = ["status" => 200, "msg" => "VNC开启成功", "vnc_url" => $res["vnc_url"]];
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
		}
		return jsonrule($result);
	}
	private function ipmiRequest($app = "", $data = [], $timeout = 30, $method = "POST")
	{
		$result = commonCurl("http://public.api.idcsmart.com/v1/" . $app, $data, $timeout, $method);
		return $result;
	}
	/**
	 * @title DCIM客户端获取电源状态
	 * @description 接口说明:DCIM客户端获取电源状态
	 * @author xj
	 * @url /admin/upper/dcim_client/status
	 * @method get
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function dcimClientStatus(\think\Request $request)
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$url = $re["dcim_client_url"] . "/index.php?a=api&id=" . $re["dcim_client_id"];
		$data = ["func" => "refreshPower", "api_user" => $re["root"], "api_pass" => $re["pwd"]];
		$res = $this->dcimClientRequest($url, $data, 10);
		if ($res["status"] == "success") {
			$result = ["status" => 200, "msg" => "电源状态获取成功", "power_status" => $res["msg"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["msg"]]);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE"), "power_status" => "error"];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => "error"]);
		}
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端开机
	 * @description 接口说明:DCIM客户端开机
	 * @author xj
	 * @url /admin/upper/dcim_client/on
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function dcimClientOn()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$url = $re["dcim_client_url"] . "/index.php?a=api&id=" . $re["dcim_client_id"];
		$data = ["func" => "on", "api_user" => $re["root"], "api_pass" => $re["pwd"]];
		$res = $this->dcimClientRequest($url, $data, 30);
		if ($res["status"] == "success") {
			$result = ["status" => 200, "msg" => "开机成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d开机成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d开机失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端关机
	 * @description 接口说明:DCIM客户端关机
	 * @author xj
	 * @url /admin/upper/dcim_client/off
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function dcimClientOff()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$url = $re["dcim_client_url"] . "/index.php?a=api&id=" . $re["dcim_client_id"];
		$data = ["func" => "off", "api_user" => $re["root"], "api_pass" => $re["pwd"]];
		$res = $this->dcimClientRequest($url, $data, 30);
		if ($res["status"] == "success") {
			$result = ["status" => 200, "msg" => "关机成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d关机成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d关机失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端重启
	 * @description 接口说明:DCIM客户端重启
	 * @author xj
	 * @url /admin/upper/dcim_client/reboot
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return power_status:电源状态on开机,off关机,error错误
	 */
	public function dcimClientReboot()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$url = $re["dcim_client_url"] . "/index.php?a=api&id=" . $re["dcim_client_id"];
		$data = ["func" => "reboot", "api_user" => $re["root"], "api_pass" => $re["pwd"]];
		$res = $this->dcimClientRequest($url, $data, 30);
		if ($res["status"] == "success") {
			$result = ["status" => 200, "msg" => "重启成功", "power_status" => $res["power"]];
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["power_status" => $res["power"]]);
			$description = sprintf("资源配置#%d重启成功", $id);
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
			$description = sprintf("资源配置#%d重启失败,原因:%s", $id, $result["msg"]);
		}
		active_log($description);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端VNC
	 * @description 接口说明:DCIM客户端VNC
	 * @author xj
	 * @url /admin/upper/dcim_client/vnc
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return data:基础数据@
	 * @data  password:密码
	 * @data  url:VNC地址
	 */
	public function dcimClientVnc()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$url = $re["dcim_client_url"] . "/index.php?a=api&id=" . $re["dcim_client_id"];
		$data = ["func" => "novnc", "api_user" => $re["root"], "api_pass" => $re["pwd"]];
		$res = $this->dcimClientRequest($url, $data, 30);
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "VNC开启成功";
			$url = "";
			if ($res["data"]["ssl"] == true) {
				$url = "wss://" . $res["data"]["host"];
			} else {
				$url = "ws://" . $res["data"]["host"];
			}
			$url .= "/websockify_" . $res["data"]["house"] . "?token=" . $res["data"]["token"];
			$result["data"]["password"] = $res["data"]["pass"];
			$result["data"]["url"] = urlencode(base64_encode($url));
		} else {
			$result = ["status" => 400, "msg" => $res["msg"] ?? lang("ERROR MESSAGE")];
		}
		return jsonrule($result);
	}
	/**
	 * @title novnc页面
	 * @description novnc页面
	 * @url /admin/upper/dcim_client/vnc
	 * @method  GET
	 * @author xj
	 * @version v1
	 * @param   .name:password type:string require:1 desc:novnc返回的密码
	 * @param   .name:url type:int require:1 desc:novnc返回的url
	 */
	public function dcimClientVncPage()
	{
		$password = input("get.password");
		$url = input("get.url", "");
		$url = base64_decode($url);
		return view("home.dcim.novnc", ["url" => $url, "password" => $password])->render();
	}
	/**
	 * @title DCIM客户端重装系统
	 * @description 接口说明:DCIM客户端重装系统
	 * @author xj
	 * @url /admin/upper/dcim_client/reinstall
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @param   .name:os type:int require:1 desc:操作系统ID
	 * @param   .name:password type:string require:1 desc:密码(六位以上且由大小写字母数字三种组成)
	 * @param   .name:port type:int require:1 desc:端口号
	 * @param   .name:part_type type:int require:0 desc:分区类型(windows才有0全盘格式化1第一分区格式化) default:0
	 */
	public function dcimClientReinstall()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$password = !empty($params["password"]) ? trim($params["password"]) : "";
		$os = !empty($params["os"]) ? intval($params["os"]) : 0;
		$port = !empty($params["port"]) ? intval($params["port"]) : 0;
		$part_type = !empty($params["part_type"]) ? intval($params["part_type"]) : 0;
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["password" => $password, "os" => $os, "port" => $port, "part_type" => $part_type];
		$UpperReaches = new \app\common\logic\UpperReaches();
		$UpperReaches->is_admin = true;
		$result = $UpperReaches->dcimClientReinstall($re, $data);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端破解密码
	 * @description 接口说明:DCIM客户端破解密码
	 * @author xj
	 * @url /admin/upper/dcim_client/crack_pass
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @param .name:password type:string require:1  other: desc:密码(六位以上且由大小写字母数字三种组成)
	 * @param .name:other_user type:int require:1  other: desc:是否破解其他用户(0:否1:是)
	 * @param .name:user type:string require:0  other: desc:要破解的其他用户名称
	 */
	public function dcimClientCrackPass()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$password = !empty($params["password"]) ? trim($params["password"]) : "";
		$other_user = !empty($params["other_user"]) ? intval($params["other_user"]) : 0;
		$user = !empty($params["user"]) ? trim($params["user"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$data = ["password" => $password, "other_user" => $other_user, "user" => $user];
		$UpperReaches = new \app\common\logic\UpperReaches();
		$UpperReaches->is_admin = true;
		$result = $UpperReaches->dcimClientCrackPass($re, $data);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端取消重装,救援,重置密码
	 * @description 接口说明:DCIM客户端取消重装,救援,重置密码
	 * @author xj
	 * @url /admin/upper/dcim_client/cancel_task
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 */
	public function dcimClientCancelReinstall()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$UpperReaches = new \app\common\logic\UpperReaches();
		$UpperReaches->is_admin = true;
		$result = $UpperReaches->dcimClientCancelReinstall($re);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端获取重装,重置密码进度
	 * @description 接口说明:DCIM客户端获取重装,重置密码进度
	 * @author xj
	 * @url /admin/upper/dcim_client/resintall_status
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 * @return  disk_check:弹出错误时@
	 * @disk_check  value:disk_part的值
	 * @disk_check  description:描述
	 * @return  error_type:0,1,2,其他(当error_type>0并且progress>=20时弹出磁盘分区错误提示,1Windows磁盘错误,2Windows分区错误,其他Windows磁盘分区提示)
	 * @return  error_msg:当error_type>0时弹出磁盘分区错误提示信息
	 * @return  disk_info:当显示弹出磁盘分区错误提示@
	 * @disk_info  disk:磁盘
	 * @disk_info  part:分区
	 * @disk_info  size:大小
	 * @disk_info  type:类型
	 * @disk_info  windows:类型
	 * @return  progress:进度
	 * @return  windows_finish:是否是windows已完成
	 * @return  hostid:当前产品ID
	 * @return  task_type:类型(0重装系统,1救援系统,2重置密码,3获取硬件信息)
	 * @return  reinstall_msg:重装信息
	 * @return  crackPwd:当有数据返回时,弹出重置密码用户选择@
	 * @crackPwd  user:可选择的用户
	 * @crackPwd  password:重置的密码
	 * @return  step:当前步骤描述
	 * @return  last_result:上次执行结果@
	 * @last_result  act:操作名称
	 * @last_result  status:1成功
	 * @last_result  msg:描述
	 */
	public function dcimClientReinstallStatus()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$UpperReaches = new \app\common\logic\UpperReaches();
		$UpperReaches->is_admin = true;
		$result = $UpperReaches->dcimClientReinstallStatus($re);
		return jsonrule($result);
	}
	/**
	 * @title DCIM客户端获取操作系统
	 * @description 接口说明:DCIM客户端获取操作系统
	 * @author xj
	 * @url /admin/upper/dcim_client/get_os
	 * @method post
	 * @param .name:id type:int require:1  other: desc:资源id
	 */
	public function dcimClientGetOs()
	{
		$params = $this->request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if ($re["control_mode"] != "dcim_client") {
			return jsonrule(["status" => 400, "msg" => "资源配置控制方式有误"]);
		}
		$UpperReaches = new \app\common\logic\UpperReaches();
		$UpperReaches->is_admin = true;
		$result = $UpperReaches->dcimClientGetOs($re);
		return jsonrule($result);
	}
	private function dcimClientRequest($url = "", $data = [], $timeout = 30, $method = "POST")
	{
		$result = commonCurl($url, $data, $timeout, $method);
		return $result;
	}
}
