<?php

namespace App\Services\Logic;

use App\Support\ThinkQueryBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RunMap
{
	/**
	 * @param array $data       插入数据（必要host_id,description,active_type_param）
	 *      active_type_param 方法需要的参数，主意必须保存方法的所有参数，可选参数填入默认值
	 * @param int $status       执行状态（0失败、1成功）
	 * @param int $from_type    来源类型（100定时任务、200手动、300订单、400对接上游、500下游发起）
	 * @param int $active_type  来源操作（对应来源类型，再次细分到操作）1开通、2暂停、3解除暂停、4删除、5续费、6升降级
	 * @param int $from_active  执行端（1后端管理员、2客户端、3系统）
	 * @return bool
	 */
	public function saveMap($data, $status, $from_type, $active_type, $from_active = 3)
	{
		$user_id = $from_active == 2 ? \think\facade\Cache::get("client_user_login_token_" . userGetCookie()) : null;
		$admin_id = $from_active == 1 ? cmf_get_current_admin_id() : null;
		$host_id = $data["host_id"];
		$description = $data["description"];
		$host_uid = \App\Support\ThinkDbBridge::name("host")->where("id", $host_id)->value("uid");
		$host_user_data = \App\Support\ThinkDbBridge::name("clients")->where("id", $host_uid)->field("id,username")->find();
		if (isset($host_uid) && empty($host_user_data)) {
			$from_active = null;
			$host_user_data["id"] = $host_uid;
			$host_user_data["username"] = "此用户:{$host_uid} 不存在";
			$active_user = "System";
		}
		switch ($from_active) {
			case 1:
				$active_user = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
				if (empty($active_user)) {
					$active_user = "System";
				}
				break;
			case 2:
				$active_user = \App\Support\ThinkDbBridge::name("clients")->where("id", $user_id)->value("username");
				if (empty($active_user)) {
					$active_user = $host_user_data["username"];
				}
				break;
			case 3:
				$active_user = "System";
		}
		$data_i["user_id"] = $host_user_data["id"];
		$data_i["user"] = $host_user_data["username"];
		$data_i["host_id"] = $host_id;
		$data_i["description"] = mb_substr($description, 0, 320);
		$data_i["from_type"] = $from_type;
		$data_i["active_user"] = $active_user;
		$data_i["active_type"] = $active_type;
		$operationId = (int) ($data["paid_operation_id"] ?? 0);
		$checkoutOrderId = (int) ($data["active_type_param"]["checkout_order_id"] ?? 0);
		$data_i["active_type_param"] = $operationId > 0
			? json_encode(["paid_operation_id" => $operationId, "arguments" => $data["active_type_param"]]
				+ array_intersect_key($data, ["dcim_upgrade" => true, "finance_upgrade" => true]), JSON_THROW_ON_ERROR)
			: json_encode($data["active_type_param"]);
		$data_i["status"] = $status ? 1 : 0;
		$rm_model = new \app\admin\model\RunMapModel();
		try {
			$existing = isset($data["active_type_param"]["admin_configuration"]) ? null : $this->recordQuery($host_id, $active_type, $operationId, $checkoutOrderId)->value("id");
			if (!$existing) {
				$rm_model->add($data_i);
			} else {
				$rm_model->edit($data_i, $existing);
			}
		} catch (\Exception $e) {
			return false;
		}
		return true;
	}

	public function records(int $hostId, int $type, int $operationId): ThinkQueryBuilder
	{
		return new ThinkQueryBuilder("run_maping", $this->recordQuery($hostId, $type, $operationId));
	}

	public function findRecord(int $hostId, int $type, int $operationId): ?array
	{
		$record = $this->recordQuery($hostId, $type, $operationId)->first();
		return $record === null ? null : (array) $record;
	}

	public function checkoutCreation(int $hostId, int $orderId): ?object
	{
		$tasks = $this->recordQuery($hostId, 1, 0, $orderId)->limit(2)->get();
		return $tasks->count() === 1 ? $tasks->first() : null;
	}

	// Legacy tasks can contain plain text. Only parse valid JSON, regardless of key order or spacing.
	private static function parameter(string $key): string
	{
		$value = "JSON_EXTRACT(CASE WHEN JSON_VALID(active_type_param) THEN active_type_param END, '$.{$key}')";
		return DB::connection()->getDriverName() === 'sqlite' ? "CAST($value AS TEXT)" : "JSON_UNQUOTE($value)";
	}

	public static function waitingCheckouts(int $cutoff): Builder
	{
		return DB::table('run_maping')->where('from_type', 300)->where('active_type', 1)->where('status', 0)
			->where('last_execute_time', '<=', $cutoff)
			->whereRaw(self::parameter('checkout_order_id').' IS NOT NULL')
			->whereRaw(self::parameter('state').' = ?', ['waiting']);
	}

	private function recordQuery(int $hostId, int $type, int $operationId, int $checkoutOrderId = 0): Builder
	{
		$query = DB::table("run_maping")->where("host_id", $hostId)->where("active_type", $type);
		if ($checkoutOrderId > 0) {
			return $query->whereRaw(self::parameter('checkout_order_id').' = ?', [(string) $checkoutOrderId]);
		}
		if ($operationId > 0) {
			return $query->whereRaw(self::parameter('paid_operation_id').' = ?', [(string) $operationId]);
		}
		foreach (['paid_operation_id', 'checkout_order_id', 'admin_configuration', 'upgrade_id'] as $key) {
			$query->whereRaw(self::parameter($key).' IS NULL');
		}
		return $query;
	}
	/**
	 * @param int $cron_type  定时任务类型（此记录声明的定时任务类型）
	 * @param int $unique_id  唯一标识id（产品相关任务为host_id）
	 * @return bool
	 */
	public function cronSuccess($time, $cron_type, $unique_id)
	{
		if (empty($cron_type)) {
			return false;
		}
		$rm_model = new \app\admin\model\RunMapModel();
		$unique_tab = date("Ymd", $time) . $cron_type . $unique_id;
		$rm_model->cronEditStatus($unique_tab);
		return true;
	}
}
