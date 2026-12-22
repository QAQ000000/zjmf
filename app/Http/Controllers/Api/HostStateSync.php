<?php

namespace App\Http\Controllers\Api;

use App\Services\Logic\HostUpstreamBinding;
use App\Support\HostSyncSignature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait HostStateSync
{
	/**
	 * 时间 2020-08-18
	 * @title 同步信息
	 * @desc 同步信息(基于上游推送)
	 * @url /api/host/sync
	 * @method  POST
	 * @author hh
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostid
	 * @param   .name:domain type:string require:1 desc:主机名
	 * @param   .name:domainstatus type:string require:1 desc:产品状态
	 * @param   .name:username type:string require:1 desc:用户名
	 * @param   .name:password type:string require:1 desc:密码
	 * @param   .name:dedicatedip type:string require:1 desc:主IP
	 * @param   .name:assignedips type:string require:1 desc:分配IP
	 * @param   .name:port type:int require:1 desc:端口
	 * @param   .name:payload_signature type:string require:1 desc:同步内容签名
	 * @param   .name:signed_at type:int require:1 desc:签名时间戳
	 * @param   .name:sync_nonce type:string require:1 desc:同步通知唯一标识
	 */
	public function syncInfo()
	{
		$params = input("post.");
		$rawId = $params["id"] ?? null;
		$id = (is_int($rawId) || is_string($rawId)) ? filter_var($rawId, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) : false;
		if ($id === false) {
			$result["status"] = 400;
			$result["msg"] = "签名错误";
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.port,a.stream_info,a.serverid,a.dcimid,a.domain,a.os_url,a.suspendreason")->field("a.id,a.uid,a.productid,a.domainstatus,a.regdate,b.welcome_email,b.type,b.server_group,c.email,a.billingcycle,b.pay_type,b.name,a.nextduedate,a.billingcycle,a.dedicatedip,a.username,a.password,a.os,a.assignedips,a.create_time")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $id)->find();
		$stream_info = json_decode($host["stream_info"] ?? "", true);
		$token = $stream_info["token"] ?? "";
		if (!is_string($token) || $token === "") {
			$result["status"] = 400;
			$result["msg"] = "该产品不能使用该接口";
			return json($result);
		}
		if (!HostSyncSignature::hasEnvelope($params)) {
			if (!HostSyncSignature::hasState($params) && validateSign(array_replace($params, ["token" => $token]), $params["signature"] ?? null)) {
				return json(["status" => 200, "msg" => "更新成功"]);
			}
			return json(["status" => 400, "msg" => "签名验证失败"]);
		}
		$verified = HostSyncSignature::verify($params, $token);
		if ($verified === null) {
			return json(["status" => 400, "msg" => "签名验证失败"]);
		}
		$nonceKey = HostSyncSignature::nonceKey($id, $token, $params["sync_nonce"]);
		$params = $verified;
		$isCreate = ($params["type"] ?? "") === "create";
		if ($isCreate && ($host["domainstatus"] !== "Pending" || ((int) $host["dcimid"] > 0
			&& isset($params["host_id"]) && (!is_numeric($params["host_id"]) || (int) $params["host_id"] !== (int) $host["dcimid"])))) {
			return json(["status" => 200, "msg" => "已忽略过期的开通通知"]);
		}
		if ($isCreate && !in_array($params["domainstatus"] ?? null, ["Pending", "Active"], true)) {
			return json(["status" => 400, "msg" => "开通状态无效"]);
		}

		$update = [];
		foreach (["domain", "username", "os", "os_url", "dedicatedip", "assignedips", "suspendreason"] as $field) {
			if (is_string($params[$field] ?? null)) {
				$update[$field] = $params[$field];
			}
		}
		if (is_string($params["password"] ?? null)) {
			$params["password"] = html_entity_decode($params["password"], ENT_QUOTES);
			$update["password"] = cmf_encrypt($params["password"]);
		}
		if (is_numeric($params["port"] ?? null)) {
			$update["port"] = (int) $params["port"];
		}
		if (is_numeric($params["nextduedate"] ?? null) && $params["nextduedate"] > 0) {
			$nextDue = (int) $params["nextduedate"];
			// Payment can set the local expiry before activation, and later pushes can change status.
			// Compare at write time so a concurrent renewal or status change cannot permit a shorter expiry.
			$update["nextduedate"] = DB::raw("CASE WHEN nextduedate > {$nextDue} THEN nextduedate ELSE {$nextDue} END");
		}
		if (in_array($params["domainstatus"] ?? null, ["Pending", "Active", "Cancelled", "Fraud", "Deleted", "Suspended"], true)) {
			$update["domainstatus"] = $params["domainstatus"];
		}
		$target = \App\Support\ThinkDbBridge::name("host")->where("id", $id)->where("stream_info", $host["stream_info"]);
		if ($isCreate) {
			$target->where("domainstatus", "Pending")->where("dcimid", $host["dcimid"]);
			if ($params["domainstatus"] === "Active") {
				$host = HostUpstreamBinding::apply($host);
				$update += HostUpstreamBinding::snapshot($host);
			}
		}
		if (!HostSyncSignature::claim($nonceKey)) {
			return Cache::get($nonceKey) === "accepted"
				? json(["status" => 200, "msg" => "已处理该同步通知"])
				: json(["status" => 409, "msg" => "正在处理该同步通知"]);
		}
		try {
			[$r, $matches] = DB::transaction(function () use ($target, $update, $params, $id, $host, $isCreate): array {
				$changed = $update ? $target->update($update) : 0;
				$matches = $changed === 1 || $target->lock()->value("id") !== null;
				if ($matches && (!$isCreate || $params["domainstatus"] === "Active") && isset($params["ippassword"])) {
					$dcim = new \app\common\logic\Dcim();
					$dcim->savePanelPass($id, $host["productid"], $params["ippassword"]);
				}
				return [$changed, $matches];
			});
		} catch (\Throwable $exception) {
			Cache::forget($nonceKey);
			throw $exception;
		}
		HostSyncSignature::finish($nonceKey);
		if ($isCreate) {
			if ($r !== 1 && ($params["domainstatus"] === "Active" || !$matches)) {
				return json(["status" => 200, "msg" => "已忽略过期的开通通知"]);
			}
			$logic_run_map = new \app\common\logic\RunMap();
			$data_i = [];
			$data_i["host_id"] = $params["id"];
			$data_i["active_type_param"] = [$params["id"], ""];
			$server_groups = \App\Support\ThinkDbBridge::name("server_groups")->where("id", $host["server_group"] ?? 0)->find();
			$servers = \App\Support\ThinkDbBridge::name("servers")->where("id", $host["serverid"])->find();
			if ($params["domainstatus"] == "Active" && $host["domainstatus"] == "Pending") {
				app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'created', 'host:callback:'.$id, $host);
				$message_template_type = array_column(config("message_template_type"), "id", "name");
				$sms = new \app\common\logic\Sms();
				$client = check_type_is_use($message_template_type[strtolower("Default_Product_Welcome")], $host["uid"], $sms);
				if ($client) {
					$billing_cycle = config("billing_cycle");
					if ($billing_cycle[$host["billingcycle"]] == "免费" || $billing_cycle[$host["billingcycle"]] == "一次性") {
						$time = "不到期";
					} else {
						$time = date("Y-m-d H:i:s", $host["nextduedate"]);
					}
					$smsParams = ["product_name" => $host["name"], "product_mainip" => $host["dedicatedip"], "product_user" => $host["username"], "product_passwd" => cmf_decrypt($host["password"]), "product_dcimbms_os" => $host["os"], "product_addonip" => $host["assignedips"], "product_first_time" => date("Y-m-d H:i:s", $host["create_time"]), "product_end_time" => $time, "product_binlly_cycle" => $billing_cycle[$host["billingcycle"]]];
					$smsParams["product_mainip"] .= $host["port"] ? ":" . $host["port"] : "";
					$sms->sendSms($message_template_type[strtolower("Default_Product_Welcome")], $client["phone_code"] . $client["phonenumber"], $smsParams, false, $host["uid"]);
				}
				if ($host["welcome_email"] > 0) {
					$email = new \app\common\logic\Email();
					$email->sendEmail($host["welcome_email"], $id, get_client_ip6());
				}
				active_log_final(sprintf("开通host - User ID:%d - Host ID:%d - 服务器模块:%s - 接口:%s - IP:%s - 成功", $host["uid"], $id, $server_groups["name"] ?? "", $servers["name"] ?? "", $host["dedicatedip"]), $host["uid"], 2, $id);
				$data_i["description"] = "订单 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
				$logic_run_map->saveMap($data_i, 1, 400, 1);
			} else {
				if ($params["domainstatus"] == "Pending") {
					active_log_final(sprintf("模块命令:开通host - User ID:%d - Host ID:%d - 失败 - 原因：%s", $host["uid"], $id, "上游开通失败"), $host["uid"], 2, $id);
					$data_i["description"] = "订单 - 开通 Host ID:{$data_i["host_id"]}的产品失败。原因:上游开通失败";
					$logic_run_map->saveMap($data_i, 0, 400, 1);
					$result["status"] = 200;
					$result["msg"] = "更新成功";
					return json($result);
				} else {
					$result["status"] = 400;
					$result["msg"] = "更新失败";
					return json($result);
				}
			}
		}
		if ($matches && !empty($stream_info["downstream_url"])) {
			if ($isCreate && $params["domainstatus"] == "Active") {
				pushHostInfo($id, "domainstatus", "create");
			} else {
				pushHostInfo($id);
			}
		}
		if ($r) {
			$desc = "";
			$desc_arr = ["domain" => "主机名", "domainstatus" => "状态", "username" => "用户名", "password" => "密码", "dedicatedip" => "IP地址", "assignedips" => "其他IP", "port" => "端口", "os" => "操作系统", "suspendreason" => "暂停原因"];
			$old = $host;
			$old["password"] = cmf_decrypt($old["password"]);
			$states = config("domainstatus") ?? [];
			$old["domainstatus"] = $states[$old["domainstatus"]] ?? $old["domainstatus"];
			if (isset($update["domainstatus"])) {
				$update["domainstatus"] = $states[$update["domainstatus"]] ?? $update["domainstatus"];
			}
			if (isset($update["password"])) {
				$update["password"] = $params["password"];
			}
			$desc = "";
			foreach ($update as $k => $v) {
				if (isset($desc_arr[$k]) && ($old[$k] ?? null) != $v) {
					if ($k == "password") {
						$desc .= ",密码变更";
					} else {
						$desc .= sprintf(",%s由%s修改为%s", $desc_arr[$k], $old[$k] ?: "空", $v ?: "空");
					}
				}
			}
			if (!empty($desc)) {
				$description = sprintf("API上游服务器信息更新成功%s - Host ID:%d", $desc, $id);
				active_log($description, $host["uid"], 2, 1, 2);
			}
		}
		$result["status"] = 200;
		$result["msg"] = "更新成功";
		return json($result);
	}
}
