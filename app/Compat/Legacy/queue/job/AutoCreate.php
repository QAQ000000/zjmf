<?php

namespace app\queue\job;

use App\Services\Logic\CheckoutHostCreation;

class AutoCreate extends \app\queue\common\JobCommon
{
	const QUEUE_NAME = "autoCreate";
	public function fire(\think\queue\Job $job, $data)
	{
		// Let the worker retain the payload, queue and attempt count on failure.
		$this->handle($data);
		$job->delete();
	}
	/**
	 * 逻辑处理
	 * @param $data
	 */
	public function handle($data, bool $retryByCaller = false)
	{
		parent::handle($data);
		$host_logic = app(\App\Services\Logic\Host::class);
		$host_logic->is_admin = !empty($data["is_admin"]);
		$host_logic->pendingResourceRetry = !empty($data["pending_resource_retry"]);
		$orderId = CheckoutHostCreation::orderId($data);
		if ($orderId > 0) {
			return $host_logic->createForCheckout($data["hid"], $data["ip"], $orderId, fromQueue: true)["status"] === 200;
		}
		$result = isset($data['retry_owner'])
			? $host_logic->retryCreation($data['hid'], $data['ip'], (int) $data['retry_owner'], fromQueue: true)
			: $host_logic->createFinal($data["hid"], $data["ip"]);
		if (!empty($result["skipped"])) {
			return true;
		}
		if (($result["retryable"] ?? false) === true) {
			if ($retryByCaller) {
				return false;
			}
			throw new \RuntimeException($result["msg"]);
		}
		$logic_run_map = new \app\common\logic\RunMap();
		$model_host = new \app\common\model\HostModel();
		$data_i = [];
		$data_i["host_id"] = $data["hid"];
		$data_i["active_type_param"] = [$data["hid"], $data["ip"]];
		$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
		if ($result["status"] == 200) {
			$data_i["description"] = !empty($result['pending']) ? "开通 Host ID:{$data_i['host_id']}，{$result['msg']}"
				: "订单 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
			if ($is_zjmf) {
				$logic_run_map->saveMap($data_i, 1, 400, 1);
			}
			if (!$is_zjmf) {
				$logic_run_map->saveMap($data_i, 1, 300, 1);
			}
		} else {
			$data_i["description"] = "订单 - 开通 Host ID:{$data_i["host_id"]}的产品失败。原因:{$result["msg"]}";
			if ($is_zjmf) {
				$logic_run_map->saveMap($data_i, 0, 400, 1);
			}
			if (!$is_zjmf) {
				$logic_run_map->saveMap($data_i, 0, 300, 1);
			}
		}
		return $result["status"] == 200;
	}
	public function delaty(&$data)
	{
		$data["delaty"] = isset($data["delaty"]) ? $data["delaty"] + 1 : 1;
	}
}
