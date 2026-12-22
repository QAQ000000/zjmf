<?php

namespace App\Services\Dcim\Admin;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\AdminClientScope;

final class PhysicalHostOperations
{
	/**
	 * @time 2020-05-14
	 * @title 开机
	 * @description 开机
	 * @url /admin/dcim/on
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 */
	public function on()
	{
		return $this->powerAction("on");
	}

	/**
	 * @time 2020-05-14
	 * @title 关机
	 * @description 关机
	 * @url /admin/dcim/off
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 */
	public function off()
	{
		return $this->powerAction("off");
	}

	/**
	 * @time 2020-05-14
	 * @title 重启
	 * @description 重启
	 * @url /admin/dcim/reboot
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function reboot()
	{
		return $this->powerAction("reboot");
	}

	/**
	 * @time 2020-05-15
	 * @title 重置BMC
	 * @description 重置BMC
	 * @url /admin/dcim/bmc
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function bmc()
	{
		return $this->powerAction("bmc");
	}

	private function powerAction(string $action)
	{
		$id = HostOperationRequest::id(input("post.id"));
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		return jsonrule($dcim->{$action}($id));
	}

	/**
	 * @time 2020-05-15
	 * @title 获取kvm
	 * @description 获取kvm
	 * @url /admin/dcim/kvm
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  name:下载的文件名
	 */
	public function kvm()
	{
		$id = input("post.id", 0, "intval");
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->kvm($id);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-15
	 * @title 获取ikvm
	 * @description 获取ikvm
	 * @url /admin/dcim/ikvm
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  name:下载的文件名
	 */
	public function ikvm()
	{
		$id = input("post.id", 0, "intval");
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->ikvm($id);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 下载java文件
	 * @description 下载java文件
	 * @url /admin/dcim/download
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:name type:string require:1 desc:要下载的文件名
	 */
	public function download()
	{
		$name = input("post.name");
		abort_unless(
			is_string($name) && $name !== "" && basename($name) === $name
				&& !str_contains($name, "\\") && !preg_match('/[\x00-\x1F\x7F]/', $name),
			404
		);
		$file = UPLOAD_PATH . "common/default/" . $name . ".jnlp";
		abort_unless(is_file($file), 404);

		return response()->download($file, $name . ".jnlp", [
			"Content-Type" => "text/x-java-source",
			"Cache-Control" => "no-store, private",
		])->setPrivate()->deleteFileAfterSend(true);
	}

	/**
	 * @time 2020-05-18
	 * @title 重装系统
	 * @description 重装系统
	 * @url /admin/dcim/reinstall
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:os type:int require:1 desc:操作系统ID
	 * @param   .name:password type:string require:1 desc:密码(六位以上且由大小写字母数字三种组成)
	 * @param   .name:mcon type:int require:0 desc:附加配置ID
	 * @param   .name:action type:int require:1 desc:分区(0默认1附加配置)
	 * @param   .name:port type:int require:1 desc:端口号
	 * @param   .name:part_type type:int require:0 desc:分区类型(windows才有0全盘格式化1第一分区格式化) default:0
	 * @param   .name:disk type:int require:0 desc:磁盘号(从0开始分区为附加配置时不需要) default:0
	 * @param   .name:check_disk_size type:int require:0 desc:是否验证磁盘 default:0
	 * @return   confirm:失败时可能会返回,true弹出确认框取消或者继续安装,继续安装把参数check_disk_size=0和其他原有参数重新发起重装即可
	 */
	public function reinstall(array $admin)
	{
		$params = input("post.");
		$id = HostOperationRequest::id($params["id"] ?? null);
		$validate = new \app\common\validate\DcimValidate();
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		$data = HostOperationRequest::dedicatedReinstall($params);
		if (!$id || $data === null) {
			return jsonrule(["status" => 406, "msg" => "重装参数错误"]);
		}
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->reinstall($id, $data, (int) $host["uid"]);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 获取重装,救援系统,重置密码进度
	 * @description 获取重装,救援系统,重置密码进度
	 * @url /admin/dcim/resintall_status
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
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
	public function getReinstallStatus(array $admin)
	{
		$id = HostOperationRequest::id(input("get.id"));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->reinstallStatus($id, static fn (): bool => ClientHostDetails::stillOwned($id, (int) $host["uid"]));
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 救援系统
	 * @description 救援系统
	 * @url /admin/dcim/rescue
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:system type:int require:1 desc:操作系统(1Linux2Windows)
	 */
	public function rescue()
	{
		$id = HostOperationRequest::id(input("post.id"));
		$system = HostOperationRequest::mode(input("post.system"), 1, 2);
		if (!$id || $system === null) {
			return jsonrule(["status" => 406, "msg" => "救援系统参数错误"]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->rescue($id, $system);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 重置密码
	 * @description 重置密码
	 * @url /admin/dcim/crack_pass
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:password type:string require:1 desc:密码
	 * @param   .name:other_user type:int require:0 desc:是否重置其他用户(0不是1是) default:0
	 * @param   .name:user type:string require:0 desc:自定义需要重置的用户名(用户名不能包含中文空格@符)
	 * @param   .name:action type:string require:0 desc:获取进度有crackPwd时选择用户后传chooseUser
	 */
	public function crackPass()
	{
		$params = input("post.");
		$id = HostOperationRequest::id($params["id"] ?? null);
		$data = HostOperationRequest::dedicatedPassword($params);
		if (!$id || $data === null) {
			return jsonrule(["status" => 406, "msg" => "密码参数错误"]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->crackPass($id, $data);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 获取用量信息
	 * @description 获取用量信息
	 * @url /admin/dcim/traffic_usage
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:start type:string require:0 desc:开始日期(YYYY-MM-DD)
	 * @param   .name:end type:string require:0 desc:结束日期(YYYY-MM-DD)
	 * @return  0:流量数据@
	 * @0  time:横坐标值
	 * @0  value:纵坐标值(单位Mbps)
	 */
	public function getTrafficUsage(array $admin)
	{
		$id = HostOperationRequest::id(input("get.id"));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dates = HostOperationRequest::trafficDates(input("get.start"), input("get.end"), (int) $host["regdate"]);
		if ($dates === null) {
			return jsonrule(["status" => 400, "msg" => "流量查询时间范围错误"]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->getTrafficUsage($id, $dates[0], $dates[1], (int) $host["uid"]);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 取消重装,救援,重置密码
	 * @description 取消重装,救援,重置密码
	 * @url /admin/dcim/cancel_task
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function cancelReinstall()
	{
		$id = input("post.id");
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->cancelReinstall($id);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-19
	 * @title 重装解除暂停
	 * @description 重装解除暂停,重装有disk_check时可以调用
	 * @url /admin/dcim/unsuspend_reinstall
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:disk_part type:string require:1 desc:重装返回的disk_part
	 */
	public function unsuspendReload()
	{
		$id = input("post.id");
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->unsuspendReload($id, input("post.disk_part"));
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-19
	 * @title 获取流量图信息
	 * @description 获取流量图信息
	 * @url /admin/dcim/trafiic
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:switch_id type:int require:1 desc:交换机ID
	 * @param   .name:port_name type:string require:1 desc:端口名称
	 * @param   .name:start_time type:int require:0 desc:开始时间(毫秒时间戳)
	 * @param   .name:end_time type:int require:0 desc:结束时间(毫秒时间戳)
	 * @return  unit:流量单位
	 * @return  traffic:流量数据@
	 * @traffic  time:毫秒时间戳
	 * @traffic  value:值
	 * @traffic  type:类型(in进流量,out出流量)
	 */
	public function traffic(array $admin)
	{
		$id = HostOperationRequest::id(input("post.id"));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$params = input("post.");
		$times = HostOperationRequest::trafficTimes($params["start_time"] ?? null, $params["end_time"] ?? null);
		if ($times === null) {
			return jsonrule(["status" => 400, "msg" => "开始时间不能晚于结束时间"]);
		}
		[$params["start_time"], $params["end_time"]] = $times;
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->traffic($id, $params, (int) $host["uid"]);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-21
	 * @title 获取novnc
	 * @description 获取novnc
	 * @url /admin/dcim/novnc
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  password:vnc密码
	 * @return  url:vnc地址
	 */
	public function novnc(array $admin)
	{
		$id = HostOperationRequest::id(input("post.id"));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->novnc($id, false, false, (int) $host["uid"]);
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-22
	 * @title novnc页面
	 * @description novnc页面
	 * @url /admin/dcim/novnc
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:password type:string require:1 desc:novnc返回的密码
	 * @param   .name:url type:int require:1 desc:novnc返回的url
	 * @param   .name:host_token type:string require:1 desc:加密的密码
	 */
	public function novncPage()
	{
		$password = input("get.password");
		$url = input("get.url", "");
		$url = base64_decode($url);
		$host_token = input("get.host_token");
		$type = input("get.type");
		$id = input("get.id", 0, "intval");
		return view("home.dcim.novnc", [
			"url" => $url, "password" => $password,
			"host_token" => !empty($host_token) ? legacyPasswordDecode($host_token) : "",
		])->render();
	}

	/**
	 * @time 2020-05-26
	 * @title 获取DCIM产品详情
	 * @description 获取DCIM产品详情
	 * @url /admin/dcim/detail
	 * @method  GET/POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  switch:交换机数据@
	 * @switch  switch_id:连接的交换机ID
	 * @switch  name:端口名称
	 * @return  password:操作系统密码
	 * @return  username:操作系统名称
	 * @return  os_ostype:当前操作系统ostype
	 * @return  os_osname:当前操作系统真实名称
	 * @return  disk_num:服务器磁盘数量
	 */
	public function detail(array $admin)
	{
		$id = HostOperationRequest::id(input("post.id", input("get.id")));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return json(["status" => 400, "msg" => "获取失败"]);
		}
		$dcim = app(Dcim::class);
		$dcim->is_admin = true;
		$detail = $dcim->detail($id, (int) $host["uid"]);
		if ((int) ($detail["status"] ?? 0) !== 200 || !is_array($detail["data"] ?? null)) {
			return json(["status" => 400, "msg" => "获取失败"]);
		}
		return json(["status" => 200, "data" => $detail["data"]]);
	}

	private function authorizedPhysicalHost(int $id, array $admin): ?array
	{
		$host = $id > 0 ? HostUpstreamBinding::forHost($id) : null;
		if (($host["type"] ?? null) !== "dcim" || !AdminClientScope::allowsLegacyDetail($admin, (int) $host["uid"])) {
			return null;
		}
		return $host;
	}

	/**
	 * @time 2020-05-29
	 * @title 获取电源状态
	 * @description 获取电源状态
	 * @url /admin/dcim/refresh_power_status
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostID
	 * @return  power:电源状态(on开机off关机error无法连接not_support不支持电源控制)
	 * @return  msg:状态信息描述
	 */
	public function refreshPowerStatus(array $admin)
	{
		$id = HostOperationRequest::id(input("post.id"));
		$host = $this->authorizedPhysicalHost($id, $admin);
		if ($host === null) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$result = $dcim->refreshPowerStatus($id, static fn (): bool => ClientHostDetails::stillOwned($id, (int) $host["uid"]));
		return json($result);
	}
}
