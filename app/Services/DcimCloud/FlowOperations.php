<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\DcimFlowPacketRecovery;
use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use Illuminate\Support\Facades\DB;

final class FlowOperations
{
    public function __construct(private readonly CloudContext $context) {}

	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		$this->context->cloud->curl_error = "";
		$res = $this->context->cloud->curl("/clouds/" . $params["dcimid"] . "/temp_traffic", ["traffic" => (int) $params["capacity"]], 30, "PUT");
		if (!is_array($res)) {
			return ["status" => "error", "msg" => "上游返回无效", "uncertain" => true];
		}
		if (($res["status"] ?? null) !== "success") {
			$httpCode = (int) ($res["http_code"] ?? $this->context->httpCode());
			$res["uncertain"] = ($res["uncertain"] ?? false) || !empty($this->context->cloud->curl_error) || $httpCode === 408 || $httpCode >= 500;
			return $res;
		}
		$deliveryAccepted?->__invoke();

		try {
			$info = $this->context->cloud->curl("/net_info?host_id=" . $params["dcimid"], [], 30, "GET");
			if (($info["status"] ?? null) === "success") {
				$usage = $info["data"]["info"]["30_day"] ?? [];
				$meta = $info["data"]["meta"] ?? [];
				if (is_numeric($usage["float"] ?? null) && $usage["float"] < 100) {
					app(DcimFlowPacketRecovery::class)->resume($params, $this->context->cloud->is_admin);
				}
				$metric = [1 => "accept", 2 => "send", 3 => "total"][(int) ($meta["traffic_type"] ?? 0)] ?? null;
				$quota = $meta["traffic_quota"] ?? null;
				$temporary = $meta["tmp_traffic"] ?? 0;
				if (is_numeric($quota) && is_numeric($temporary) && $metric !== null && is_numeric($usage[$metric] ?? null)) {
					app(DcimFlowPacketRecovery::class)->updateUsage(
						$params, $quota == 0 ? 0 : (int) ($quota + $temporary), round($usage[$metric] / pow(1024, 3), 2)
					);
				}
			}
			$uid = DB::table("host")->where("id", $params["hostid"])->value("uid");
			$this->context->active_log_final(sprintf("流量包购买成功，已成功附加到产品。- Invoice ID:%d - Host ID:%d", $params["invoiceid"], $params["hostid"]), $uid, 2, $params["hostid"]);
		} catch (\Throwable $e) {
			report($e);
		}
		return $res;
	}
	public function getTrafficUsage($id, $start, $end, ?int $expectedUid = null)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$get = ["type" => 2, "start_time" => strtotime($start . " 00:00:00") . "000", "end_time" => strtotime($end . " 23:59:59") . "000", "unit" => "GB"];
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/flow_data", $get, 30, "GET");
		if (($res["status"] ?? null) === "success" && is_array($res["data"]["data"] ?? null)) {
			$data = [];
			foreach ($res["data"]["data"] as $v) {
				if (is_array($v) && isset($v["time"], $v["in"], $v["out"])) {
					$data[] = ["time" => $v["time"], "in" => $v["in"], "out" => $v["out"]];
				}
			}
			$result["status"] = 200;
			$result["data"] = $data;
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?? "获取用量信息失败";
		}
		return $result;
	}
	public function resetFlow($hostid, $dcimid, $nextduedate = 0, $domainstatus = "")
	{
		$res = $this->context->cloud->curl("/clouds/" . $dcimid . "/reset_traffic");
		if ($res["status"] == "success") {
			$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
			$update = [];
			if (isset($res["data"]["traffic_quota"])) {
				$update["bwlimit"] = \intval($res["data"]["traffic_quota"]);
			}
			$update["bwusage"] = 0;
			$update["lastupdate"] = $this->context->time();
			DB::table("host")->where("id", $hostid)->update($update);
			$suspendreason = DB::table("host")->where("id", $hostid)->value("suspendreason");
			$suspendreason_type = explode("-", $suspendreason)[0];
			if ($domainstatus == "Suspended" && ($nextduedate == 0 || $this->context->date("Ymd") < $this->context->date("Ymd", $nextduedate)) && $suspendreason_type == "flow") {
				$host = new Host();
				$host->is_admin = $this->context->cloud->is_admin;
				$result = $host->unsuspend($hostid);
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hostid;
				$data_i["active_type_param"] = [$hostid, 0, "", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 同步流量后 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 3);
					}
				} else {
					$data_i["description"] = " 同步流量后 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 3);
					}
				}
			}
			$res_data["status"] = 200;
			$res_data["msg"] = "流量重置成功";
		} else {
			if ($this->context->httpCode() == 404) {
				$this->context->cloud->curl("/clouds/" . $dcimid, ["tmp_traffic" => 0], 2, "PUT");
				$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
				$res_data["status"] = 200;
				$res_data["msg"] = "流量重置成功";
			} else {
				$description = sprintf("流量清零失败,原因:%s - Host ID:%d", $res["msg"], $hostid);
				$res_data["status"] = 400;
				$res_data["msg"] = $res["msg"];
			}
		}
		$uid = DB::table("host")->where("id", $hostid)->value("uid");
		$this->context->active_log_final($description, $uid, 2, $hostid);
		return $res_data;
	}
	public function updateResetFlowDay($hostid)
	{
		$traffic_bill_type = (new \app\common\model\HostModel())->getConfigOption($hostid, "traffic_bill_type");
		if (empty($traffic_bill_type)) {
			return false;
		}
		$dcimid = $this->context->cloud->setUrlByHost($hostid);
		if (empty($dcimid)) {
			return false;
		}
		$traffic_bill_type = $traffic_bill_type["sub_option_arr"][0];
		$res = $this->context->cloud->curl("/clouds/" . $dcimid, [], 20, "GET");
		$detail = $res["data"];
		if ($res["status"] == "success" && isset($detail["reset_flow_day"])) {
			if ($traffic_bill_type == "last_30days") {
				$reset_flow_day = $this->context->date("j", strtotime($detail["create_time"]));
			} else {
				$reset_flow_day = 1;
			}
			if ($reset_flow_day != $detail["reset_flow_day"]) {
				$this->context->cloud->curl("/clouds/" . $dcimid, ["reset_flow_day" => $reset_flow_day], 5, "PUT");
			}
		}
		return true;
	}
	public function savePanelPass($hostid, $pid, $password)
	{
		$is_dcim = DB::table("products")->where("id", $pid)->where("type", "dcimcloud")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$customid = DB::table("customfields")->where("type", "product")->where("relid", $pid)
			->whereIn("fieldname", ["面板管理密码", "panel_passwd"])->value("id");
		if (empty($customid) && !empty($password)) {
			$customfields = ["type" => "product", "relid" => $pid, "fieldname" => "面板管理密码", "fieldtype" => "password", "adminonly" => 1, "create_time" => $this->context->time()];
			$customid = DB::table("customfields")->insertGetId($customfields);
		}
		if (!empty($customid)) {
			$existingId = DB::table("customfieldsvalues")->where("fieldid", $customid)->where("relid", $hostid)->value("id");
			if ($existingId === null) {
				$data = ["fieldid" => $customid, "relid" => $hostid, "value" => $password, "create_time" => $this->context->time()];
				DB::table("customfieldsvalues")->insert($data);
			} else {
				DB::table("customfieldsvalues")->where("id", $existingId)->update(["value" => $password]);
			}
		}
		return true;
	}
}
