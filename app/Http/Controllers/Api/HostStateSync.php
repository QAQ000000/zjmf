<?php

namespace App\Http\Controllers\Api;

use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\UpstreamHostActivation;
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
	 * @desc 本地使用 payload_signature、signed_at、sync_nonce，财务 3.8 使用 signature_version=2、signature、timestamp、nonce、rand_str。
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
		$host = \App\Support\ThinkDbBridge::name('host')->where('id', $id)->find();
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
		$finance = isset($params['signature_version']);
		if ($finance && ((int) $host['dcimid'] <= 0 || $verified['host_id'] !== (string) $host['dcimid'])) {
			return json(['status' => 409, 'msg' => '上游主机绑定尚未确认或已变更']);
		}
		$nonceKey = HostSyncSignature::nonceKey($id, $token, $finance ? $params['nonce'] : $params['sync_nonce']);
		$params = $verified;
		$isCreate = ($params["type"] ?? "") === "create";
		if ($isCreate && ($host["domainstatus"] !== "Pending" || ((int) $host["dcimid"] > 0
			&& isset($params["host_id"]) && (!is_numeric($params["host_id"]) || (int) $params["host_id"] !== (int) $host["dcimid"])))) {
			return json(["status" => 200, "msg" => "已忽略过期的开通通知"]);
		}
		if ($isCreate && !in_array($params["domainstatus"] ?? null, ["Pending", "Active"], true)) {
			return json(["status" => 400, "msg" => "开通状态无效"]);
		}

		$update = $this->hostStateUpdate($params, $finance);
		$target = \App\Support\ThinkDbBridge::name("host")->where("id", $id)->where("stream_info", $host["stream_info"]);
		if ($finance) {
			$target->where('dcimid', $host['dcimid'])->where('productid', $host['productid'])->where('uid', $host['uid']);
			foreach (array_intersect_key($host, array_flip(HostUpstreamBinding::FIELDS)) as $column => $value) {
				$target->where($column, $value);
			}
		}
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
			if ($finance && !$isCreate && ($params['domainstatus'] ?? null) === 'Deleted') {
				$result = app(Host::class)->confirmUpstreamDeletion($host);
				if ($result['status'] === 200) {
					HostSyncSignature::finish($nonceKey);
				} else {
					Cache::forget($nonceKey);
				}
				return json($result);
			}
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
		return $this->afterHostSync($host, $params, $update, $r, $matches, $stream_info);
	}

	private function hostStateUpdate(array &$params, bool $finance): array
	{
		$update = [];
		foreach (["domain", "username", "os", "os_url", "dedicatedip", "assignedips", "suspendreason"] as $field) {
			if (is_string($params[$field] ?? null)) {
				$update[$field] = $params[$field];
			}
		}
		if (is_string($params["password"] ?? null)) {
			if (!$finance) {
				$params["password"] = html_entity_decode($params["password"], ENT_QUOTES);
			}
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
		return $update;
	}

	private function afterHostSync(array $host, array $params, array $update, int $r, bool $matches, array $stream_info)
	{
		$id = (int) $host['id'];
		$isCreate = ($params['type'] ?? '') === 'create';
		if ($isCreate) {
			if ($r !== 1 && ($params["domainstatus"] === "Active" || !$matches)) {
				return json(["status" => 200, "msg" => "已忽略过期的开通通知"]);
			}
			if ($params['domainstatus'] === 'Pending') {
				active_log_final(sprintf('模块命令:开通host - User ID:%d - Host ID:%d - 失败 - 原因：上游开通失败', $host['uid'], $id), $host['uid'], 2, $id);
				app(\App\Services\Logic\RunMap::class)->saveMap([
					'host_id' => $id, 'active_type_param' => [$params['id'], ''],
					'description' => "订单 - 开通 Host ID:{$id}的产品失败。原因:上游开通失败",
				], 0, 400, 1);
				return json(['status' => 200, 'msg' => '更新成功']);
			}
			UpstreamHostActivation::completed($host);
		} elseif ($matches && !empty($stream_info['downstream_url'])) {
			pushHostInfo($id);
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
