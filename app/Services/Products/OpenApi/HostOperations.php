<?php

namespace App\Services\Products\OpenApi;

use App\Http\HostOperationRequest;
use App\Services\Logic\VncTicket;
use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimAddOnOrders;
use App\Services\Logic\HostUpstreamBinding;

final class HostOperations
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	/**
	 * @title 购买重装次数生成账单
	 * @description 购买重装次数生成账单
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/reinstall_buy
	 * @method POST
	 */
	public function reinstallBuy()
	{
		$result = app(DcimAddOnOrders::class)->buyReinstallTimes((int) $this->request->uid, HostOperationRequest::routeId(request()));
		$result["msg"] = match ($result["reason"] ?? null) {
			"invalid_host" => "illegal parameter",
			"unavailable" => "Cannot purchase times",
			"not_required" => "No purchase required",
			"forbidden" => "Permission denied",
			"pending_binding_changed" => "The upstream binding changed. Cancel the previous reinstall invoice first",
			"awaiting_delivery" => "Paid reinstall times are awaiting delivery",
			"write_failed" => "Unable to create the invoice. Please try again",
			default => "Generated and paid the bill successfully, please go to pay",
		};
		unset($result["reason"]);
		return json($result);
	}

	public function flowPacketBuy()
	{
		$result = app(DcimAddOnOrders::class)->buyFlowPacket(
			(int) $this->request->uid,
			HostOperationRequest::routeId(request()),
			HostOperationRequest::id($this->request->post("fid"))
		);
		unset($result["reason"]);
		return json($result);
	}

	/**
	 * @title 获取状态
	 * @description 获取状态
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/status
	 * @method PUT
	 */
	public function status()
	{
		$param = $this->request->param();
		$host_id = HostOperationRequest::routeId(request());
		$type = $param["type"] ?? "";
		if ($type == "host") {
			$host = new \app\common\logic\Host();
			$result = $host->status($host_id);
			return json($result);
		} elseif ($type == "reinstall") {
			$host = ClientDcimOperations::activeHost(request(), $host_id);
			if ($host === null) {
				return json(ClientDcimOperations::invalidHost());
			}
			$result = app(ClientDcimOperations::class)->reinstallStatus($host);
			if (!is_array($result["data"] ?? null)) {
				return json($result);
			}
			if (($result["data"]["windows_finish"] ?? null) === false) {
				$result["data"] = ["reinstall" => $result["data"]["reinstall_msg"] ?? "", "step" => $result["data"]["step"] ?? ""];
				unset($result["msg"]);
			} elseif (is_array($last = $result["data"]["last_result"] ?? null)) {
				$result["msg"] = (is_string($last["act"] ?? null) ? $last["act"] : "")
					. (is_string($last["msg"] ?? null) ? $last["msg"] : "");
				unset($result["data"]);
			}
			return json($result);
		} else {
			$result["status"] = 400;
			$result["msg"] = "Parameter error";
			return json($result);
		}
	}

	/**
	 * @title 重置密码
	 * @description 重置密码
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/repassword
	 * @method PUT
	 */
	public function repassword()
	{
		$param = $this->request->param();
		$host_id = HostOperationRequest::routeId(request());
		$password = $param["password"] ?? "";
		if (!is_string($password)) {
			return json(["status" => 400, "msg" => "Parameter error"]);
		}
		if ($this->usesDedicatedModule($host_id)) {
			$check = check_dcim_auth($host_id, $this->request->uid, "crack_pass");
			if ($check["status"] != 200) {
				return json($check);
			}
			$data = HostOperationRequest::dedicatedPassword($param);
			if ($data === null) {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
			$dcim = new \app\common\logic\Dcim();
			$result = $dcim->crackPass($host_id, $data);
			return json($result);
		} else {
			$host = new \app\common\logic\Host();
			$result = $host->crackPass($host_id, $password);
			return json($result);
		}
	}

	/**
	 * @title 获取重装系统
	 * @description 获取重装系统
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/reinstall
	 * @method GET
	 */
	public function getReinstall()
	{
		$host_id = HostOperationRequest::routeId(request());
		$host_data = \App\Support\ThinkDbBridge::name("host")->where("id", $host_id)->where("uid", intval($this->request->uid))->find();
		if (empty($host_data)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$os_config_option_id = ConfigOptions::osOptionId($host_data["productid"]);
		$sub = ConfigOptions::visibleOsOptions($os_config_option_id);
		$cloud_os = [];
		$cloud_os_group = [];
		$data_config_id = array_column($sub, "id");
		foreach ($sub as $v) {
			if (!in_array($v["id"], $data_config_id)) {
				continue;
			}
			$arr = explode("|", (string) $v["option_name"], 2);
			$label = $arr[1] ?? $arr[0];
			if (strpos($label, "^") !== false) {
				$arr2 = explode("^", $label, 2);
				if (empty($arr2[0]) || empty($arr2[1])) {
					continue;
				}
				if (!in_array($arr2[0], $cloud_os_group)) {
					$cloud_os_group[] = $arr2[0];
				}
				$cloud_os[] = ["os_id" => $v["id"], "name" => $arr2[1], "group_name" => $arr2[0]];
			} else {
				$cloud_os[] = ["os_id" => $v["id"], "name" => $label, "group_name" => ""];
			}
		}
		if (!empty($cloud_os_group)) {
			foreach ($cloud_os_group as $k => $v) {
				$cloud_os_group[$k] = ["group_name" => $v, "img" => svgBase64EncodeImage(CMF_ROOT . "public/upload/common/system/" . getOsSvg($v) . ".svg")];
			}
			foreach ($cloud_os as $k => $v) {
				if (empty($v["group_name"])) {
					unset($cloud_os[$k]);
				}
			}
			$cloud_os = array_values($cloud_os);
		}
		$returndata["os"] = $cloud_os;
		$returndata["os_group"] = $cloud_os_group;
		return json(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 重装系统
	 * @description 重装系统
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/reinstall
	 * @method PUT
	 */
	public function reinstall()
	{
		$param = $this->request->param();
		$host_id = HostOperationRequest::routeId(request());
		$os_id = HostOperationRequest::id($param["os_id"] ?? null);
		if (!$os_id) {
			return json(["status" => 400, "msg" => "Parameter error"]);
		}
		if ($this->usesDedicatedModule($host_id)) {
			$check = check_dcim_auth($host_id, $this->request->uid, "reinstall");
			if ($check["status"] != 200) {
				return json($check);
			}
			$dcimParameters = $param["dcim"] ?? null;
			$data = is_array($dcimParameters) ? HostOperationRequest::dedicatedReinstall(
				["os" => $os_id] + $dcimParameters + ["port" => 0, "check_disk_size" => 1, "confirm" => $param["confirm"] ?? 0,
					"format_data_disk" => $param["format_data_disk"] ?? 0]
			) : null;
			if ($data === null) {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
			$dcim = app(Dcim::class);
			$dcim->is_admin = false;
			$result = $dcim->reinstall($host_id, $data);
			return json($result);
		} else {
			$host = new \app\common\logic\Host();
			$flags = HostOperationRequest::reinstallFlags($param);
			if ($flags === null) {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
			$result = $host->reinstall($host_id, $os_id, ...$flags);
			return json($result);
		}
	}

	/**
	 * @title 救援系统
	 * @description 救援系统
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/rescue
	 * @method PUT
	 */
	public function rescue()
	{
		$param = $this->request->param();
		$host_id = HostOperationRequest::routeId(request());
		$rescue_id = HostOperationRequest::mode($param["rescue_id"] ?? null, 1, 2);
		if ($rescue_id === null) {
			return json(["status" => 400, "msg" => "Parameter error"]);
		}
		$check = check_dcim_auth($host_id, $this->request->uid, "rescue");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->rescue($host_id, $rescue_id);
		return json($result);
	}

	/**
	 * @title 开机
	 * @description 开机
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/on
	 * @method PUT
	 */
	public function on()
	{
		$host_id = HostOperationRequest::routeId(request());
		if ($this->usesDedicatedModule($host_id)) {
			$check = check_dcim_auth($host_id, $this->request->uid, "on");
			if ($check["status"] != 200) {
				return json($check);
			}
			$dcim = new \app\common\logic\Dcim();
			$result = $dcim->on($host_id);
			return json($result);
		} else {
			$host = new \app\common\logic\Host();
			$result = $host->on($host_id);
			return json($result);
		}
	}

	/**
	 * @title 关机
	 * @description 关机
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/off
	 * @method PUT
	 */
	public function off()
	{
		$host_id = HostOperationRequest::routeId(request());
		if ($this->usesDedicatedModule($host_id)) {
			$check = check_dcim_auth($host_id, $this->request->uid, "off");
			if ($check["status"] != 200) {
				return json($check);
			}
			$dcim = new \app\common\logic\Dcim();
			$result = $dcim->off($host_id);
			return json($result);
		} else {
			$host = new \app\common\logic\Host();
			$result = $host->off($host_id);
			return json($result);
		}
	}

	/**
	 * @title 重启
	 * @description 重启
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/reboot
	 * @method PUT
	 */
	public function reboot()
	{
		$host_id = HostOperationRequest::routeId(request());
		if ($this->usesDedicatedModule($host_id)) {
			$check = check_dcim_auth($host_id, $this->request->uid, "reboot");
			if ($check["status"] != 200) {
				return json($check);
			}
			$dcim = new \app\common\logic\Dcim();
			$result = $dcim->reboot($host_id);
			return json($result);
		} else {
			$host = new \app\common\logic\Host();
			$result = $host->reboot($host_id);
			return json($result);
		}
	}

	/**
	 * @title 硬关机
	 * @description 硬关机
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/hard_off
	 * @method PUT
	 */
	public function hardOff()
	{
		$host_id = HostOperationRequest::routeId(request());
		$host = new \app\common\logic\Host();
		$result = $host->hardOff($host_id);
		return json($result);
	}

	/**
	 * @title 硬重启
	 * @description 硬重启
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/hard_reboot
	 * @method PUT
	 */
	public function hardReboot()
	{
		$host_id = HostOperationRequest::routeId(request());
		$host = new \app\common\logic\Host();
		$result = $host->hardReboot($host_id);
		return json($result);
	}

	/**
	 * @title 重置bmc
	 * @description 重置bmc
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/bmc
	 * @method PUT
	 */
	public function bmc()
	{
		$host_id = HostOperationRequest::routeId(request());
		$check = check_dcim_auth($host_id, $this->request->uid, "bmc");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->bmc($host_id);
		if ($result["status"] == 400) {
			$result["msg"] = "reset failed";
		}
		return json($result);
	}

	/**
	 * @title kvm
	 * @description kvm
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/kvm
	 * @method PUT
	 */
	public function kvm()
	{
		$host_id = HostOperationRequest::routeId(request());
		$check = check_dcim_auth($host_id, $this->request->uid, "kvm");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->kvm($host_id);
		return json($result);
	}

	/**
	 * @title ikvm
	 * @description ikvm
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/ikvm
	 * @method PUT
	 */
	public function ikvm()
	{
		$host_id = HostOperationRequest::routeId(request());
		$check = check_dcim_auth($host_id, $this->request->uid, "ikvm");
		if ($check["status"] != 200) {
			return json($check);
		}
		$dcim = new \app\common\logic\Dcim();
		$result = $dcim->ikvm($host_id);
		return json($result);
	}

	/**
	 * @title VNC
	 * @description VNC
	 * return
	 * @author xiong
	 * @url /hosts/:id/module/vnc
	 * @method PUT
	 */
	public function vnc()
	{
		$host_id = HostOperationRequest::routeId(request());
		$host = new \app\common\logic\Host();
		return json($host->vnc($host_id), 200, VncTicket::HEADERS);
	}

	private function usesDedicatedModule($hostId): bool
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("h")
			->leftJoin("products p", "p.id=h.productid")->where("h.id", $hostId)->where("h.uid", $this->request->uid);

		return HostUpstreamBinding::where($query, 'h', 'p', 'type', 'dcim')->count() === 1;
	}

	}
