<?php

namespace App\Services\Provisioning\Home;

use App\Http\HostOperationRequest;
use App\Services\Logic\VncTicket;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\SecurityGroups\ProxyCloud;
use App\Support\ContactPermissions;
use Closure;
use function Illuminate\Support\defer;

final class ClientOperations
{
    public function __construct(
        private readonly mixed $request,
        private readonly Closure $upstream,
        private readonly Closure $verify,
    ) {}

	/**
	 * @title 执行模块默认方法
	 * @description 执行开机,关机,重启,重装系统
	 * @param       .name:id type:int|array require:1 default: other: desc:hostid
	 * @param       .name:func type:string require:1 default: other: desc:执行的方法
	 * @param       .name:os type:int require:1 default: other: desc:重装系统的操作系统id
	 * @param       .name:code type:int require:1 default: other: desc:验证码
	 * @param       .name:is_api type:int require:0 default: other: desc:1表示是api接口请求,0否(此参数是为了二次验证增加)
	 * @author hh
	 * @url         /provision/default
	 * @method      POST
	 * @time        2020-06-28
	 */
	public function execute()
	{
		$func = input("post.func", "");
		if (is_string($func)) {
			ContactPermissions::require(request(), $func === 'status' ? 'products' : 'manageproducts');
		}
		$powerMethods = ["on" => "on", "off" => "off", "reboot" => "reboot", "hard_off" => "hardOff", "hard_reboot" => "hardReboot"];
		$rawId = input("post.id");
		$id = is_array($rawId) && is_string($func) && (isset($powerMethods[$func]) || $func === "status")
			? array_unique(array_map(HostOperationRequest::id(...), $rawId))
			: HostOperationRequest::id($rawId);
		if (!$id || !HostOperationRequest::owns(request(), $id)) {
			return json(["status" => 406, "msg" => lang("ID_ERROR")]);
		}
		if (!is_string($func)) {
			return json(["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")]);
		}
		if (!intval(request()->is_api)) {
			$res = ($this->verify)($func);
			if ($res["status"] != 200) {
				return jsons($res);
			}
		}
		$host = new \app\common\logic\Host();
		$host->is_admin = false;
		if (isset($powerMethods[$func])) {
			$method = $powerMethods[$func];
			if (is_array($id)) {
				defer(static fn () => $host->{$method}($id));
				return json(["status" => 200, "msg" => "请求发起成功"]);
			}
			return json($host->{$method}($id));
		}
		switch ($func) {
			case "vnc":
				return json($host->vnc($id), 200, VncTicket::HEADERS);
			case "status":
				$result = $host->status($id);
				break;
			case "reinstall":
				$os = HostOperationRequest::id(input("post.os"));
				$flags = HostOperationRequest::reinstallFlags(input("post."));
				if (!$os || $flags === null) {
					return json(["status" => 406, "msg" => "重装参数错误"]);
				}
				$result = $host->reinstall($id, $os, ...$flags);
				break;
			case "crack_pass":
				$password = input("post.password", "");
				if (!is_string($password)) {
					return json(["status" => 406, "msg" => "密码参数错误"]);
				}
				$result = $host->crackPass($id, $password);
				break;
			case "rescue_system":
				$system = HostOperationRequest::mode(input("post.system", 1), 1, 2);
				if ($system === null) {
					return json(["status" => 406, "msg" => "救援系统参数错误"]);
				}
				$result = $host->rescueSystem($id, $system);
				break;
			case "suspend":
				$reason = input("post.reason", "");
				if (!is_string($reason)) {
					return json(["status" => 406, "msg" => "暂停原因参数错误"]);
				}
				$result = $host->suspend($id, "self", $reason);
				$is_api = intval(request()->is_api);
				$logic_run_map = new \app\common\logic\RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $id;
				$data_i["active_type_param"] = [$id, "self", $reason, 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 模块命令 - 暂停 Host ID:{$id}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 2, 2);
					}
					if (!$is_zjmf && $is_api) {
						$logic_run_map->saveMap($data_i, 1, 500, 2, 2);
					}
					if (!$is_zjmf && !$is_api) {
						$logic_run_map->saveMap($data_i, 1, 200, 2, 2);
					}
				} else {
					$data_i["description"] = " 模块命令 - 暂停 Host ID:{$id}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 2, 2);
					}
					if (!$is_zjmf && $is_api) {
						$logic_run_map->saveMap($data_i, 0, 500, 2, 2);
					}
					if (!$is_zjmf && !$is_api) {
						$logic_run_map->saveMap($data_i, 0, 200, 2, 2);
					}
				}
				break;
			case "unsuspend":
				$result = $host->unsuspend($id, 0, "self");
				$is_api = intval(request()->is_api);
				$logic_run_map = new \app\common\logic\RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $id;
				$data_i["active_type_param"] = [$id, 0, "self", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 模块命令 - 解除暂停 Host ID:{$id}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 3, 2);
					}
					if (!$is_zjmf && $is_api) {
						$logic_run_map->saveMap($data_i, 1, 500, 3, 2);
					}
					if (!$is_zjmf && !$is_api) {
						$logic_run_map->saveMap($data_i, 1, 200, 3, 2);
					}
				} else {
					$data_i["description"] = " 模块命令 - 解除暂停 Host ID:{$id}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 3, 2);
					}
					if (!$is_zjmf && $is_api) {
						$logic_run_map->saveMap($data_i, 0, 500, 3, 2);
					}
					if (!$is_zjmf && !$is_api) {
						$logic_run_map->saveMap($data_i, 0, 200, 3, 2);
					}
				}
				break;
			default:
				$result["status"] = 406;
				$result["msg"] = lang("NO_SUPPORT_FUNCTION");
				break;
		}
		return json($result);
	}
	/**
	 * 时间 2020-07-02
	 * @title 执行自定义模块方块
	 * @desc 执行自定义模块方块
	 * @url /provision/custom/:id
	 * @method  POST
	 * @author hh
	 * @version v1
	 * @param   .name:func type:string require:1 default: other: desc:执行的方法
	 * @return  [type] [description]
	 */
	public function customFunc($id)
	{
		ContactPermissions::require(request(), 'manageproducts');
		$func = input("post.func", "");
		if (empty($id)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		if (empty($func)) {
			$result["status"] = 406;
			$result["msg"] = "方法不能为空";
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.domainstatus,a.uid,a.dcimid,b.server_type,b.type,b.api_type,b.zjmf_api_id,c.email")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $id)->find();
		$host = $host === null ? null : HostUpstreamBinding::apply($host);
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return json($result);
		}
		if ($host["domainstatus"] != "Active" || request()->uid != $host["uid"] || ProxyCloud::blocks($host, $func)) {
			$result["status"] = 406;
			$result["msg"] = "不能执行该操作";
			return json($result);
		}
		if ($host["api_type"] == "zjmf_api") {
			$res = ($this->upstream)($host["zjmf_api_id"], "/provision/custom/" . $host["dcimid"], input("post."));
		} elseif ($host["api_type"] == "resource") {
			$res = HostUpstreamBinding::resourceCall($host, "/provision/custom/" . $host["dcimid"], input("post."));
		} elseif ($host["type"] == "dcim") {
			$dcim = new \app\common\logic\Dcim();
			$allow_func = $dcim->moduleAllowFunction($id);
			if (in_array($func, $allow_func)) {
				$res = $dcim->{$func}($id);
			} else {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return json($result);
			}
		} elseif ($host["type"] == "dcimcloud") {
			$dcimcloud = new \app\common\logic\DcimCloud();
			$allow_func = $dcimcloud->moduleAllowFunction($id);
			if (in_array($func, $allow_func)) {
				$res = $dcimcloud->{$func}($id);
			} else {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return json($result);
			}
		} else {
			$provision = new \app\common\logic\Provision();
			$res = $provision->execCustomFunc($func, $id);
		}
		$result = HostDriverDispatcher::result($res);
		if (!empty($result["uncertain"]) || isset($result["http_code"]) || $result["msg"] === "模块返回无效"
			|| str_starts_with($result["msg"], "CURL ERROR:")) {
			return json(["status" => 400, "uncertain" => true, "msg" => "操作结果未确认，请核对最新状态"]);
		}
		$result["status"] = HostDriverDispatcher::succeeded($result) ? 200 : 400;
		return json($result);
	}
	/**
	 * @title 执行模块自定义按钮方法
	 * @description 执行模块自定义按钮方法
	 * @author huanghao
	 * @url         /provision/button
	 * @method      POST
	 * @time        2020-07-29
	 * @param       .name:id type:int require:1 default: other: desc:服务id
	 * @param       .name:func type:string require:1 default: other: desc:自定义方法名称
	 * @return
	 */
	public function execCustomButton()
	{
		ContactPermissions::require(request(), 'manageproducts');
		$hostid = input("post.id", 0, "int");
		$func = input("post.func", "");
		$uid = (int) $this->request->uid;
		if ($uid <= 0) {
			return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("h")
			->field("h.id,h.serverid,h.dcimid,h.uid,p.type,p.api_type,p.zjmf_api_id,p.config_option1")
			->leftJoin("products p", "h.productid=p.id")->where("h.id", $hostid)->where("h.uid", $uid)->find();
		$host = $host === null ? null : HostUpstreamBinding::apply($host);
		if (!$host || ProxyCloud::blocks($host, $func)) {
			return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
		}
		if ($host["api_type"] == "zjmf_api") {
			$post_data["id"] = $host["dcimid"];
			$post_data["func"] = $func;
			$result = ($this->upstream)($host["zjmf_api_id"], "/provision/button", $post_data);
		} elseif ($host["api_type"] == "normal") {
			if ($host["type"] == "dcimcloud") {
				$dcimcloud = app(\App\Services\Logic\DcimCloud::class);
				$dcimcloud->is_admin = false;
				$result = $dcimcloud->execCustomButton($hostid, $func);
			} elseif ($host["type"] == "dcim") {
				if ($host["config_option1"] == "bms") {
					$dcim = app(\App\Services\Logic\Dcim::class);
					$dcim->is_admin = false;
					$result = $dcim->execCustomButton($host, $func);
				} else {
					$result["status"] = 400;
					$result["msg"] = "接口类型错误";
				}
			} else {
				$provision = new \app\common\logic\Provision();
				$result = $provision->execClientButton($hostid, $func);
				$result["status"] = $result["status"] == "success" || $result["status"] == 200 ? 200 : 406;
				if ($result["status"] == 200) {
					$result["url"] = $result["url"] ?: "";
				}
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "接口类型错误";
		}
		return jsonrule($result);
	}
}
