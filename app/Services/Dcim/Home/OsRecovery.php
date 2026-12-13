<?php

namespace App\Services\Dcim\Home;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Http\Request;

final class OsRecovery
{
	/**
	 * @time 2020-05-16
	 * @title 验证是否可以重装
	 * @description 验证是否可以重装
	 * @url /dcim/check_reinstall
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 * @return  num:本周已重装次数
	 * @return  max_times:最大重装次数(0不限)
	 * @return  price:重装次数价格(返回该参数说明已达上限并且可以购买重装次数)
	 */
	public function checkReinstall(Request $request)
	{
		$host = ClientDcimOperations::activeHost($request, HostOperationRequest::id($request->post("id")));
		return json($host === null ? ClientDcimOperations::invalidHost() : app(ClientDcimOperations::class)->checkReinstall($host));
	}

	/**
	 * @time 2020-05-18
	 * @title 重装系统
	 * @description 重装系统
	 * @url /dcim/reinstall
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
	 * @return   price:重装次数价格(返回该参数说明已达上限并且可以购买重装次数)
	 */
	public function reinstall(\think\Request $request)
	{
		$params = input("post.");
		$id = HostOperationRequest::id($params["id"] ?? null);
		$uid = $request->uid;
		$validate = new \app\common\validate\DcimValidate();
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return json(["status" => 406, "msg" => $validate->getError()]);
		}
		$check = check_dcim_auth($id, $uid, "reinstall");
		if ($check["status"] != 200) {
			return json($check);
		}
		$data = HostOperationRequest::dedicatedReinstall($params);
		if ($data === null) {
			return json(["status" => 406, "msg" => "重装参数错误"]);
		}
		$dcim = app(Dcim::class);
		$dcim->is_admin = false;
		$result = $dcim->reinstall($id, $data);
		return json($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 获取重装,救援系统,重置密码进度
	 * @description 获取重装,救援系统,重置密码进度
	 * @url /dcim/resintall_status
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
	 * crackPwd  user:可选择的用户
	 * crackPwd  password:重置的密码
	 * @return  step:当前步骤描述
	 * @return  last_result.act:上次执行操作
	 * @return  last_result.status:上次执行结果(1成功2失败)
	 */
	public function getReinstallStatus(Request $request)
	{
		$host = ClientDcimOperations::activeHost($request, HostOperationRequest::id($request->query("id")));
		return json($host === null ? ClientDcimOperations::invalidHost() : app(ClientDcimOperations::class)->reinstallStatus($host));
	}

	/**
	 * @time 2020-05-18
	 * @title 取消重装,救援,重置密码
	 * @description 取消重装,救援,重置密码
	 * @url /dcim/cancel_task
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function cancelReinstall(\think\Request $request)
	{
		$id = input("post.id");
		$uid = $request->uid;
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.regdate")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.uid", $uid)->where("a.id", $id)->where("domainstatus", "Active");
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		$host = $query->find();
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$dcim = app(Dcim::class);
		$dcim->is_admin = false;
		$result = $dcim->cancelReinstall($id);
		return json($result);
	}

	/**
	 * @time 2020-05-19
	 * @title 重装解除暂停
	 * @description 重装解除暂停,重装有disk_check时可以调用
	 * @url /dcim/unsuspend_reinstall
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:disk_part type:string require:1 desc:重装返回的disk_part
	 */
	public function unsuspendReload(\think\Request $request)
	{
		$id = input("post.id");
		$uid = $request->uid;
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.regdate")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.uid", $uid)->where("a.id", $id)->where("domainstatus", "Active");
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		$host = $query->find();
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->unsuspendReload($id, input("post.disk_part"));
		return json($result);
	}

	/**
	 * @time 2020-05-19
	 * @title 获取是否在重装
	 * @description 获取是否在重装
	 * @url /dcim/check_all_status
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:array require:1 desc:状态为Active的hostID
	 * @return  0:列表数据@
	 * @0  :正在重装的hostID
	 */
	public function checkAllReinstallStatus(Request $request)
	{
		if (!ClientHostDetails::canView($request)) {
			return json(ClientDcimOperations::invalidHost());
		}
		$operations = app(ClientDcimOperations::class);
		$data = [];
		foreach (ClientDcimOperations::batchIds($request->post("id")) as $id) {
			$host = ClientDcimOperations::activeHost($request, $id);
			if ($host !== null && ClientDcimOperations::isTaskPending($operations->reinstallStatus($host))) {
				$data[] = $id;
			}
		}
		return json(["status" => 200, "data" => $data]);
	}

	/**
	 * @time 2020-05-26
	 * @title 隐藏上次重装/重置密码/救援系统结果
	 * @description 隐藏上次重装/重置密码/救援系统结果
	 * @url /dcim/hide_result
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:array require:1 desc:hostID
	 */
	public function hideLastResult(\think\Request $request)
	{
		$id = input("post.id");
		$uid = $request->uid;
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.regdate,a.dcimid")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.uid", $uid)->where("a.id", $id)->where("domainstatus", "Active");
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		$host = $query->find();
		if (empty($host) || empty($host["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		if ($host["api_type"] == "zjmf_api") {
			$post_data["id"] = $host["dcimid"];
			$result = zjmfCurl($host["zjmf_api_id"], "/dcim/hide_result", $post_data);
		} else {
			\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["show_last_act_message" => 0]);
			$result["status"] = 200;
		}
		return json($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 救援系统
	 * @description 救援系统
	 * @url /dcim/rescue
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:system type:int require:1 desc:操作系统(1Linux2Windows)
	 */
	public function rescue(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$system = HostOperationRequest::mode(input("post.system"), 1, 2);
		if ($system === null) {
			return json(["status" => 406, "msg" => "救援系统参数错误"]);
		}
		$check = check_dcim_auth($id, $uid, "rescue");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->rescue($id, $system);
		return json($result);
	}

	/**
	 * @time 2020-05-18
	 * @title 重置密码
	 * @description 重置密码
	 * @url /dcim/crack_pass
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:password type:string require:1 desc:密码
	 * @param   .name:other_user type:int require:0 desc:是否重置其他用户(0不是1是) default:0
	 * @param   .name:user type:string require:0 desc:自定义需要重置的用户名(用户名不能包含中文空格@符)
	 * @param   .name:action type:string require:0 desc:获取进度有crackPwd时选择用户后传chooseUser
	 */
	public function crackPass(\think\Request $request)
	{
		$params = input("post.");
		$id = HostOperationRequest::id($params["id"] ?? null);
		$uid = $request->uid;
		$data = HostOperationRequest::dedicatedPassword($params);
		if ($data === null) {
			return json(["status" => 406, "msg" => "密码参数错误"]);
		}
		$check = check_dcim_auth($id, $uid, "crack_pass");
		if ($check["status"] != 200) {
			return json($check);
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.dcimid,a.uid,a.productid")
			->leftJoin("products b", "a.productid=b.id")->where("a.id", $id)->where("a.uid", $uid);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return json($result);
		}
		$check_pass = (new \app\common\logic\Shop($product["uid"]))->checkHostPassword($data["crack_password"], $product["productid"]);
		if ($check_pass["status"] == 400) {
			return json($check_pass);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->crackPass($id, $data);
		return json($result);
	}
}
