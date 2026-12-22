<?php

namespace App\Http\Controllers\Home;

use App\Http\HostOperationRequest;
use App\Services\Dcim\Home\OsRecovery;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimAddOnOrders;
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
				throw new HttpResponseException(response()->json(["status" => 400, "msg" => lang("ID_ERROR")]));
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
					throw new HttpResponseException(response()->json(["status" => 400, "msg" => lang("DCIM_CODE_REQUIRE")]));
				}
				if (!is_scalar($code) || ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email))) {
					throw new HttpResponseException(response()->json(["status" => 400, "msg" => "验证码错误"]));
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
				throw new HttpResponseException(response()->json(["status" => 400, "msg" => lang("DCIM_CHECK_CERTIFY_ERROR")]));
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

	public function checkReinstall(Request $request)
	{
		return (new OsRecovery())->checkReinstall($request);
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
		$name = input("get.name");
		if (!is_string($name) || $name === "" || strpbrk($name, "/\\") !== false || preg_match('/[\x00-\x1F\x7F]/', $name)) {
			return \think\Response::create()->code(404);
		}
		// The signature covers the client and the file name, so a token cannot be reused
		// for another file or minted from a key published in this repository.
		if (!\App\Support\DcimDownloadToken::verify(input("get.token"), (int) request()->uid, $name)) {
			return json(["status" => 400, "msg" => "禁止操作"]);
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

	public function reinstall(\think\Request $request)
	{
		return (new OsRecovery())->reinstall($request);
	}

	public function getReinstallStatus(Request $request)
	{
		return (new OsRecovery())->getReinstallStatus($request);
	}

	public function rescue(\think\Request $request)
	{
		return (new OsRecovery())->rescue($request);
	}

	public function crackPass(\think\Request $request)
	{
		return (new OsRecovery())->crackPass($request);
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

	public function cancelReinstall(\think\Request $request)
	{
		return (new OsRecovery())->cancelReinstall($request);
	}

	public function unsuspendReload(\think\Request $request)
	{
		return (new OsRecovery())->unsuspendReload($request);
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
		$data = ["url" => $url, "password" => $password, "host_token" => !empty($host_token) ? legacyPasswordDecode($host_token) : "", "restart_vnc" => "", "id" => input("get.id", 0, "intval")];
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

	public function checkAllReinstallStatus(Request $request)
	{
		return (new OsRecovery())->checkAllReinstallStatus($request);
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

	public function hideLastResult(\think\Request $request)
	{
		return (new OsRecovery())->hideLastResult($request);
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
