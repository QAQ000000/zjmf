<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use App\Services\Logic\DcimFlowPacketRecovery;

final class Flow
{
    public function __construct(private readonly DcimContext $context) {}

	public function resetFlow($hostid, $dcimid, $nextduedate = 0)
	{
		$postfields["id"] = $dcimid;
		$postfields["hostid"] = $hostid;
		$res = $this->context->driver->post("resetServerFlow", $postfields);
		if ($res["status"] == "success") {
			DB::table("dcim_percent")->where("hostid", $hostid)->update(["send_email" => 0]);
			$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
			$update = [];
			if (isset($res["limit_flow"])) {
				$update["bwlimit"] = \intval($res["limit_flow"]);
			}
			$update["bwusage"] = 0;
			$update["lastupdate"] = $this->context->time();
			DB::table("host")->where("id", $hostid)->update($update);
			$suspendreason = DB::table("host")->where("id", $hostid)->value("suspendreason");
			$suspendreason_type = explode("-", $suspendreason)[0];
			if ($res["act"] == 1 && ($nextduedate == 0 || $this->context->date("Ymd") < $this->context->date("Ymd", $nextduedate)) && $suspendreason_type == "flow") {
				$host = new Host();
				$host->is_admin = $this->context->driver->is_admin;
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
			$description = sprintf("流量清零失败,原因:%s - Host ID:%d", $res["msg"], $hostid);
			$res_data["status"] = 400;
			$res_data["msg"] = $res["msg"];
		}
		$reshost = (array) DB::table("host")->select("uid")->where("id", $hostid)->first();
		$this->context->active_log_final($description, $reshost["uid"], 2, $hostid);
		return $res_data;
	}
	public function savePanelPass($hostid, $pid, $password)
	{
		$is_dcim = DB::table("products")->where("id", $pid)->where("type", "dcim")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$customid = DB::table("customfields")->where("type", "product")->where("relid", $pid)->whereIn("fieldname", ["面板管理密码", "panel_passwd"])->value("id");
		if (empty($customid)) {
			$customfields = ["type" => "product", "relid" => $pid, "fieldname" => "面板管理密码", "fieldtype" => "password", "adminonly" => 1, "create_time" => $this->context->time()];
			$customid = DB::table("customfields")->insertGetId($customfields);
		}
		$exist = (array) DB::table("customfieldsvalues")->where("fieldid", $customid)->where("relid", $hostid)->first();
		if (empty($exist)) {
			$data = ["fieldid" => $customid, "relid" => $hostid, "value" => $password, "create_time" => $this->context->time()];
			DB::table("customfieldsvalues")->insert($data);
		} else {
			DB::table("customfieldsvalues")->where("id", $exist["id"])->update(["value" => $password]);
		}
		return true;
	}
	public function getPanelPass($hostid, $pid)
	{
		$is_dcim = DB::table("products")->where("id", $pid)->where("type", "dcim")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$value = DB::table("customfields as a")->leftJoin("customfieldsvalues as b", "a.id", "=", "b.fieldid")->where("a.type", "product")->where("a.relid", $pid)->where("a.fieldname", "面板管理密码")->where("b.relid", $hostid)->value("b.value");
		return is_null($value) ? false : ($value ?: "");
	}
	public function overTraffic($hostid, $dcimid, $bill_type = "month")
	{
		$postfields["id"] = $dcimid;
		$postfields["type"] = $bill_type;
		$postfields["hostid"] = $hostid;
		$res = $this->context->driver->post("overTraffic", $postfields);
		if ($res["status"] == "success") {
			$description = sprintf("流量使用超额, 执行超额动作成功 - Host ID:%d", $hostid);
			$reshost = (array) DB::table("host")->select("uid")->where("id", $hostid)->first();
			$this->context->active_log_final($description, $reshost["uid"], 2, $hostid);
			if ($res["act"] == 1) {
				$host = new Host();
				$host->is_admin = $this->context->driver->is_admin;
				$result = $host->suspend($hostid, "flow", "流量使用超额");
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hostid;
				$data_i["active_type_param"] = [$hostid, "flow", "流量使用超额", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 2);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 2);
					}
				} else {
					$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 2);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 2);
					}
				}
			}
		}
	}
	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		$postfields = ["id" => $params["dcimid"], "type" => $params["bill_type"], "traffic" => $params["capacity"], "hostid" => $params["hostid"]];
		$res = $this->context->driver->post("addTempTraffic", $postfields);
		if (!is_array($res)) {
			return ["status" => "error", "msg" => "上游返回无效", "uncertain" => true];
		}
		if (($res["status"] ?? null) !== "success") {
			return $res;
		}
		$deliveryAccepted?->__invoke();

		try {
			if (($res["act"] ?? null) == 1) {
				app(DcimFlowPacketRecovery::class)->resume($params, $this->context->driver->is_admin);
			}
			$usage = $this->context->driver->serverDetailflowData($params["hostid"], $params["dcimid"]);
			if (($usage["status"] ?? null) === "success") {
				$limit = $usage["limit"] ?? null;
				$temporary = $usage["temp_traffic"] ?? 0;
				$billType = $params["bill_type"] ?: "month";
				$metric = $usage["type"] ?? "";
				$used = str_replace("GB", "", (string) ($usage["data"][$billType][$metric] ?? ""));
				if (is_numeric($limit) && is_numeric($temporary) && is_numeric($used)) {
					app(DcimFlowPacketRecovery::class)->updateUsage(
						$params, $limit == 0 ? 0 : (int) ($limit + $temporary), round($used, 2)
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
	public function serverDetailflowData($hostid, $dcimid, $unit = "GB")
	{
		$postfields["id"] = $dcimid;
		$postfields["hostid"] = $hostid;
		$postfields["unit"] = $unit;
		$result = $this->context->driver->post("serverDetailflowData", $postfields);
		return $result;
	}
}
