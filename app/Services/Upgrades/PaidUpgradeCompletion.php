<?php

namespace App\Services\Upgrades;

use App\Services\Logic\DcimUpgradeException;
use App\Services\Logic\DcimUpgradeProgress;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\FinanceUpgradeProgress;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\RunMap;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PaidUpgradeCompletion
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function completePaidUpgrade(int $upgradeId, int $hostId, bool $isAdmin = false): array
	{
		$deadline = $this->context->microtime(true) + DcimUpgradeProgress::ATTEMPT_SECONDS;
		$lock = Cache::lock("zjmf:paid-upgrade:" . $upgradeId, 300);
		if (!$lock->get()) {
			return ["status" => 409, "msg" => "产品升降级正在处理"];
		}
		try {
			$upgrade = UpgradeQueryResults::firstRow(DB::table("upgrades")->where("id", $upgradeId)->where("relid", $hostId)->where("paid", "Y"));
			if (!$upgrade) {
				return ["status" => 400, "msg" => "升降级记录不存在或未付款"];
			}
			if ($upgrade["status"] === "Completed") {
				return ["status" => 200, "msg" => "升降级已完成"];
			}
			$map = new RunMap();
			$record = $map->findRecord($hostId, 6, $upgradeId);
			if (!$record) {
				return ["status" => 400, "msg" => "缺少升降级模块执行记录"];
			}
			$storedState = $record["active_type_param"];
			$operation = json_decode($storedState, true);
			$dcimState = $operation["dcim_upgrade"] ?? null;
			if (!empty($operation["module_acknowledged"]) && !is_array($dcimState) && ($operation["finance_upgrade"]["stage"] ?? null) !== "delivered") {
				return ["status" => 400, "msg" => "模块已完成，请核对本地升降级状态"];
			}
			$arguments = $operation["arguments"] ?? null;
			if (!is_array($arguments) || !array_is_list($arguments) || count($arguments) !== 3 || !is_array($arguments[0])) {
				return ["status" => 400, "msg" => "升降级模块参数无效"];
			}
			[$params, $isConfig, $isUpstreamProduct] = $arguments;
			$target = null;
			$sourceBinding = null;
			if ($upgrade["type"] === "product") {
				$host = HostUpstreamBinding::forHost($hostId);
				if (!$host || (int) $host["productid"] !== (int) $upgrade["new_value"]) {
					return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$sourceBinding = HostUpstreamBinding::identity($host);
				if (($params["source_upstream_binding"] ?? $sourceBinding) !== $sourceBinding) {
					return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$target = $params["target_upstream_binding"] ?? null;
				if ($target === null) {
					// An older pending operation has no captured target. Verify it against its original plan.
					$target = UpgradeQueryResults::firstRow(DB::table("products")->where("id", $upgrade["new_value"]));
					$source = UpgradeQueryResults::firstRow(DB::table("products")->where("id", $upgrade["original_value"]));
					if (!$source || !$target || !Upgrade::canChangeProductBinding(array_replace($host, array_intersect_key($source, HostUpstreamBinding::FIELDS)), $target)) {
						return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
					}
				}
				if (!is_array($target) || (int) ($target["id"] ?? 0) !== (int) $upgrade["new_value"]
					|| !Upgrade::canChangeProductBinding($host, $target)) {
					return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$isUpstreamProduct = (int) in_array(HostUpstreamBinding::driver($target["api_type"] ?? null), ["zjmf_api", "resource"], true);
				$params["target_upstream_binding"] = ["id" => (int) $target["id"], "productid" => (int) $target["id"]]
					+ array_intersect_key($target, HostUpstreamBinding::FIELDS);
				$params["source_upstream_binding"] = $sourceBinding;
				$arguments = [$params, $isConfig, $isUpstreamProduct];
			}
			$persist = function (array $changes, array $attributes = []) use (&$storedState, &$operation, $arguments, $record): void {
				$state = array_replace($operation, ["arguments" => $arguments], $changes);
				$encoded = json_encode($state, JSON_THROW_ON_ERROR);
				if ($encoded !== $storedState && DB::table("run_maping")->where("id", $record["id"])
					->where("active_type_param", $storedState)
					->update(["active_type_param" => $encoded, "last_execute_time" => $this->context->time()] + $attributes) !== 1) {
					throw new \RuntimeException("Unable to record paid upgrade progress");
				}
				$storedState = $encoded;
				$operation = $state;
			};
			$progress = is_array($dcimState)
				? new DcimUpgradeProgress($hostId, $dcimState, $deadline, static fn (array $state) => $persist(["dcim_upgrade" => $state]))
				: null;
			$currentHost = $host ?? HostUpstreamBinding::forHost($hostId);
			if ($progress === null && $currentHost && DcimUpgradeProgress::tracks($currentHost)) {
				return ["status" => 400, "msg" => "历史 DCIM 升降级缺少远端执行记录，请先核对已执行的步骤"];
			}

			$finance = $operation["finance_upgrade"] ?? null;
			if ($finance !== null || ($currentHost["api_type"] ?? null) === "zjmf_api") {
				if (!is_array($finance) || !$currentHost || (int) $currentHost["uid"] !== (int) $upgrade["uid"] || $upgrade["status"] !== "Pending") {
					return ["status" => 400, "msg" => "缺少有效的原升降级记录，请人工核对"];
				}
				$tracker = new FinanceUpgradeProgress($finance, static fn (array $state) => $persist(["finance_upgrade" => $state]));
				if (!$tracker->matches($currentHost)) {
					return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
				}
				$params["finance_progress"] = $tracker;
				$sourceBinding = HostUpstreamBinding::identity($currentHost);
			}
			$acknowledged = !empty($operation["module_acknowledged"]);
			$completed = false;
			$acknowledge = function () use ($hostId, $target, $sourceBinding, $upgradeId, $record, $progress, $persist, &$acknowledged, &$completed): bool {
				$persist(["module_acknowledged" => true], [
					"description" => "模块已确认升降级，等待本地状态更新 Host ID:{$hostId}",
				]);
				$acknowledged = true;
				$completed = $this->finishPaidModule($hostId, $target, $sourceBinding, $upgradeId, (int) $record["id"], $progress);

				return $completed;
			};
			try {
				$progress?->guard();
				if ($acknowledged) {
					$result = $acknowledge()
						? ["status" => 200, "msg" => "升降级已完成"] : ["status" => 409, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
				} else {
					$module = app(Host::class);
					$module->is_admin = $isAdmin;
					$result = $progress === null
						? $module->changePackage($hostId, $params, $isConfig, $isUpstreamProduct, $upgradeId, $acknowledge)
						: $module->changePackage($hostId, $params, $isConfig, $isUpstreamProduct, $upgradeId, $acknowledge, $progress);
				}
			} catch (DcimUpgradeException $e) {
				$result = ["status" => 409, "msg" => $e->getMessage(), "upgrade_state" => $e->state];
			} catch (\Throwable $e) {
				report($e);
				$result = ["status" => 400, "msg" => "模块结果待确认"];
			}
			if (!$acknowledged) {
				$description = "已付款，模块升降级待处理 Host ID:{$hostId}，" . ($result["msg"] ?? "");
				DB::table("run_maping")->where("id", $record["id"])->where("active_type_param", $storedState)
					->update(["description" => mb_substr($description, 0, 320), "last_execute_time" => $this->context->time()]);
			}

			if ($completed) {
				$this->notify($upgradeId, $hostId);
			}
			return $result;
		} finally {
			$lock->release();
		}
	}
	private function notify(int $upgradeId, int $hostId): void
	{
		app(\App\Services\Bots\BotCommerceNotifications::class)->upgradeCompleted($upgradeId, $hostId);
		try {
			$host = UpgradeQueryResults::firstRow(DB::table("host as a")
				->leftJoin("products as b", "a.productid", "=", "b.id")->select("b.upgrade_email")->where("a.id", $hostId));
			if (!empty($host["upgrade_email"])) {
				(new Email())->sendEmail($host["upgrade_email"], $hostId);
			}
		} catch (\Throwable $e) {
			report($e);
		}
	}

	public function finishPaidModule(int $hostId, ?array $target, ?array $sourceBinding, int $upgradeId, int $recordId, ?DcimUpgradeProgress $progress): bool
	{
		$complete = function () use ($hostId, $target, $sourceBinding, $upgradeId, $recordId): bool {
			if ($sourceBinding !== null) {
				$current = UpgradeQueryResults::firstRow(DB::table("host")->where("id", $hostId)->lockForUpdate());
				if (!$current || ($target && (int) $current["productid"] !== (int) $target["id"]) || HostUpstreamBinding::identity(HostUpstreamBinding::apply($current)) !== $sourceBinding) {
					return false;
				}
				if ($target && ($snapshot = HostUpstreamBinding::snapshot($target))) {
					DB::table("host")->where("id", $hostId)->update($snapshot);
				}
			}
			DB::table("upgrades")->where("id", $upgradeId)->update(["status" => "Completed"]);
			DB::table("run_maping")->where("id", $recordId)
				->update(["status" => 1, "description" => "模块升降级完成 Host ID:{$hostId}"]);

			return true;
		};
		if ($progress === null) {
			return DB::transaction($complete);
		}
		$completed = false;
		$progress->sync(function () use ($complete, &$completed): void {
			$completed = $complete();
		});

		return $completed;
	}
}
