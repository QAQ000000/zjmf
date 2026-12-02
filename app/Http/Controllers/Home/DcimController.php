<?php

namespace App\Http\Controllers\Home;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimAddOnOrders;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ContactPermissions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * @title 前台对接DCIM管理
 * @description 接口说明：前台产品功能及接口
 */
class DcimController extends CommonController
{
	public function initialize()
	{
		parent::initialize();
		$action = match ($this->request->action()) {
			"hardOff" => "hard_off",
			"hardReboot" => "hard_reboot",
			"crackPass" => "crack_pass",
			default => $this->request->action(),
		};
		$submittedId = $this->request->isGet() ? $this->request->get("id") : $this->request->post("id");
		$id = HostOperationRequest::id($submittedId ?? $this->request->route("id"));
		$management = ["on", "off", "reboot", "bmc", "kvm", "ikvm", "reinstall", "rescue", "crack_pass",
			"cancelReinstall", "unsuspendReload", "novnc", "hideLastResult",
			"buyFlowPacket", "buyReinstallTimes"];
		$managesHost = in_array($action, $management, true);
		if ($managesHost || in_array($action, ["getReinstallStatus", "refreshServerPowerStatus"], true)) {
			ContactPermissions::require(request(), $managesHost ? 'manageproducts' : 'products');
			if (!HostOperationRequest::owns(request(), $id)) {
				throw new HttpResponseException(json(["status" => 400, "msg" => lang("ID_ERROR")]));
			}
		}
		if (!intval(request()->is_api)) {
			$client = \App\Support\ThinkDbBridge::name("clients")->where("id", request()->uid)->find();
			$mobile = $client["phonenumber"] ?? "";
			$email = $client["email"] ?? "";
			if (isSecondVerify($action)) {
				$action = cmf_parse_name($action, 0);
				$code = request()->code;
				if (empty($code)) {
					throw new HttpResponseException(json(["status" => 400, "msg" => lang("DCIM_CODE_REQUIRE")]));
				}
				if (!is_scalar($code) || ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email))) {
					throw new HttpResponseException(json(["status" => 400, "msg" => "验证码错误"]));
				}
			}
			tp_cache($action . "_" . $mobile, null);
			tp_cache($action . "_" . $email, null);
		}
		if ($id) {
			$is_certifi = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("dcim_servers c", "a.serverid=c.serverid")
				->where("a.uid", request()->uid)->where("a.id", $id)->value("c.is_certifi");
			$is_certifi = json_decode((string) $is_certifi, true) ?: [];
			if (($is_certifi[$action] ?? 0) == 1 && !checkCertify(request()->uid)) {
				throw new HttpResponseException(json(["status" => 400, "msg" => lang("DCIM_CHECK_CERTIFY_ERROR")]));
			}
		}
	}
	/**
	 * @time 2020-05-15
	 * @title 购买流量包生成账单
	 * @description 购买流量包生成账单
	 * @url /dcim/buy_flow_packet
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 * @param   .name:fid type:int require:1 desc:流量包ID
	 * @return  invoiceid:账单ID
	 */
	public function buyFlowPacket(\think\Request $request)
	{
		$result = app(DcimAddOnOrders::class)->buyFlowPacket(
			(int) $request->uid,
			HostOperationRequest::id($request->post("id")),
			HostOperationRequest::id($request->post("fid"))
		);
		unset($result["reason"]);
		return json($result);
	}
	/**
	 * @time 2020-05-15
	 * @title 购买重装次数生成账单
	 * @description 购买重装次数生成账单
	 * @url /dcim/buy_reinstall_times
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 * @return  invoiceid:账单ID
	 */
	public function buyReinstallTimes(\think\Request $request)
	{
		$result = app(DcimAddOnOrders::class)->buyReinstallTimes(
			(int) $request->uid,
			HostOperationRequest::id($request->post("id"))
		);
		unset($result["reason"]);
		return json($result);
	}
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
	 * @time 2020-05-14
	 * @title 开机
	 * @description 开机
	 * @url /dcim/on
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 */
	public function on(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "on");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->on($id);
		return json($result);
	}
	/**
	 * @time 2020-05-14
	 * @title 关机
	 * @description 关机
	 * @url /dcim/off
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:产品ID
	 */
	public function off(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "off");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->off($id);
		return json($result);
	}
	/**
	 * @time 2020-05-14
	 * @title 重启
	 * @description 重启
	 * @url /dcim/reboot
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function reboot(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "reboot");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->reboot($id);
		return json($result);
	}
	/**
	 * @time 2020-05-15
	 * @title 重置BMC
	 * @description 重置BMC
	 * @url /dcim/bmc
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 */
	public function bmc(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "bmc");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->bmc($id);
		if ($result["status"] == 400) {
			$result["msg"] = "重置失败";
		}
		return json($result);
	}
	/**
	 * @time 2020-05-15
	 * @title 获取kvm
	 * @description 获取kvm
	 * @url /dcim/kvm
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  name:下载的文件名
	 * @return  token:验证标识
	 */
	public function kvm(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "kvm");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->kvm($id);
		return json($result);
	}
	/**
	 * @time 2020-05-15
	 * @title 获取ikvm
	 * @description 获取ikvm
	 * @url /dcim/ikvm
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  name:下载的文件名
	 * @return  token:验证标识
	 */
	public function ikvm(\think\Request $request)
	{
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$check = check_dcim_auth($id, $uid, "ikvm");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->ikvm($id);
		return json($result);
	}
	/**
	 * @time 2020-05-18
	 * @title 下载java文件
	 * @description 下载java文件
	 * @url /dcim/download
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:name type:string require:1 desc:要下载的文件名
	 * @param   .name:token type:string require:1 desc:验证的表示
	 */
	public function download()
	{
		$token = input("get.token");
		if (!is_string($token) || $token === "") {
			return json(["status" => 400, "msg" => "禁止操作"]);
		}
		$arr = explode("|", (string) aesPasswordDecode($token));
		$age = ctype_digit($arr[0]) ? time() - (int) $arr[0] : -1;
		if (count($arr) !== 2 || $arr[1] !== "zjmf" || $age < 0 || $age >= 30) {
			return json(["status" => 400, "msg" => "禁止操作"]);
		}
		$name = input("get.name");
		if (!is_string($name) || $name === "" || strpbrk($name, "/\\") !== false || preg_match('/[\x00-\x1F\x7F]/', $name)) {
			return \think\Response::create()->code(404);
		}
		$directory = realpath(UPLOAD_PATH . "common/default");
		$file = $directory === false ? false : realpath($directory . DIRECTORY_SEPARATOR . $name . ".jnlp");
		if ($file === false || !str_starts_with($file, $directory . DIRECTORY_SEPARATOR) || !is_file($file)) {
			return \think\Response::create()->code(404);
		}
		$response = download($file, $name . ".jnlp");
		if ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
			$response->headers->set("Access-Control-Expose-Headers", "Content-Disposition");
			$response->headers->set("Content-Type", "text/x-java-source");
			$response->headers->set("Cache-Control", "private, no-store");
			$response->deleteFileAfterSend();
		}
		return $response;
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
	/**
	 * @time 2020-05-18
	 * @title 获取用量信息
	 * @description 获取用量信息
	 * @url /dcim/traffic_usage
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
	public function getTrafficUsage(Request $request)
	{
		$id = HostOperationRequest::id($request->query("id"));
		$host = ClientHostDetails::operationHost($request, $id);
		if (!$host || $host["type"] !== "dcim" || !in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dates = HostOperationRequest::trafficDates($request->query("start"), $request->query("end"), (int) $host["regdate"]);
		if ($dates === null) {
			return json(["status" => 400, "msg" => "开始时间不能大于结束时间"]);
		}

		return json(app(Dcim::class)->getTrafficUsage($id, $dates[0], $dates[1], (int) $request->attributes->get("uid")));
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
	 * @title 刷新所有电源状态
	 * @description 刷新所有电源状态
	 * @url /dcim/refresh_all_power_status
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:array require:1 desc:状态为Active的hostID
	 * @return  0:列表数据@
	 * @0  id:hostID
	 * @0  status:状态(on开机off关机error无法连接not_support不支持电源控制)
	 * @0  msg:状态信息描述
	 */
	public function refreshPowerStatus(Request $request)
	{
		if (!ClientHostDetails::canView($request)) {
			return json(ClientDcimOperations::invalidHost());
		}
		$operations = app(ClientDcimOperations::class);
		$data = [];
		foreach (ClientDcimOperations::batchIds($request->post("id")) as $id) {
			$host = ClientDcimOperations::activeHost($request, $id);
			if ($host !== null) {
				$data[] = ClientDcimOperations::powerRow($id, $operations->power($host));
			}
		}
		return json(["status" => 200, "data" => $data]);
	}
	/**
	 * @time 2020-05-19
	 * @title 获取流量图信息
	 * @description 获取流量图信息
	 * @url /dcim/traffic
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
	public function traffic(Request $request)
	{
		$id = HostOperationRequest::id($request->post("id"));
		$uid = (int) $request->attributes->get("uid");
		$params = $request->post();
		$host = ClientHostDetails::operationHost($request, $id);
		if (!$host || $host["type"] !== "dcim" || $host["domainstatus"] !== "Active") {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$check = check_dcim_auth($id, $uid, "traffic");
		if ($check["status"] !== 200) {
			return json($check);
		}
		$times = HostOperationRequest::trafficTimes($params["start_time"] ?? null, $params["end_time"] ?? null);
		if ($times === null) {
			return json(["status" => 400, "msg" => "开始时间不能晚于结束时间"]);
		}
		[$params["start_time"], $params["end_time"]] = $times;
		if (date("Ymd", intdiv((int) $params["start_time"], 1000)) < date("Ymd", $host["regdate"])) {
			$params["start_time"] = $host["regdate"] . "000";
		}
		if ($params["start_time"] > $params["end_time"]) {
			return json(["status" => 400, "msg" => "开始时间不能晚于结束时间"]);
		}

		return json(app(Dcim::class)->traffic($id, $params, $uid));
	}
	/**
	 * @time 2020-05-22
	 * @title novnc
	 * @description novnc
	 * @url /dcim/novnc
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:int require:1 desc:host ID
	 */
	public function novnc(\think\Request $request)
	{
		ContactPermissions::require(request(), 'manageproducts');
		$id = HostOperationRequest::id($request->post("id"));
		$restart = HostOperationRequest::mode($request->post("restart", 0), 0, 1);
		$uid = (int) $request->uid;
		if ($restart === null || !HostOperationRequest::owns(request(), $id)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$check = check_dcim_auth($id, $uid, "novnc");
		if ($check["status"] !== 200) {
			return json($check);
		}

		return json(app(Dcim::class)->novnc($id, $restart, false, $uid));
	}
	/**
	 * @time 2020-05-22
	 * @title novnc页面
	 * @description novnc页面
	 * @url /dcim/novnc
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:password type:string require:1 desc:novnc返回的密码
	 * @param   .name:url type:int require:1 desc:novnc返回的url
	 */
	public function novncPage()
	{
		$password = input("get.password");
		$url = input("get.url", "");
		$url = base64_decode($url);
		$host_token = input("get.host_token");
		$type = input("get.type");
		$data = ["url" => $url, "password" => $password, "host_token" => !empty($host_token) ? aesPasswordDecode($host_token) : "", "restart_vnc" => "", "id" => input("get.id", 0, "intval")];
		if (!empty($host_token)) {
			$data["paste_button"] = "<div id=\"pastePassword\">粘贴密码</div>";
		} else {
			$data["paste_button"] = "";
		}
		if ($type == "dcim") {
			$data["restart_vnc"] = "<div id=\"restart_vnc\">强制刷新vnc</div>";
		}
		return view("home.dcim.novnc", $data)->render();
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
	 * @title 获取DCIM产品详情
	 * @description 获取DCIM产品详情
	 * @url /dcim/detail
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @return  switch:交换机数据@
	 * @switch  switch_id:连接的交换机ID
	 * @switch  name:端口名称
	 */
	public function detail(Request $request)
	{
		$id = HostOperationRequest::id($request->query("id"));
		$host = ClientDcimOperations::activeHost($request, $id);
		if ($host === null || $host["type"] !== "dcim") {
			return json(ClientDcimOperations::invalidHost());
		}
		$dcim = app(Dcim::class);
		$dcim->is_admin = false;
		return json($dcim->detail($id, (int) $request->attributes->get("uid")));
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
	 * @time 2020-05-29
	 * @title 获取电源状态
	 * @description 获取电源状态
	 * @url /dcim/refresh_power_status
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostID
	 * @return  power:电源状态(on开机off关机error无法连接not_support不支持电源控制)
	 * @return  msg:状态信息描述
	 */
	public function refreshServerPowerStatus(Request $request)
	{
		$host = ClientDcimOperations::activeHost($request, HostOperationRequest::id($request->post("id")));
		return json($host === null ? ClientDcimOperations::invalidHost() : app(ClientDcimOperations::class)->power($host));
	}
}
