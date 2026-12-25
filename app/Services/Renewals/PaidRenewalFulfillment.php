<?php

namespace App\Services\Renewals;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Host;
use App\Services\Logic\InvoiceFulfillmentBusy;
use App\Services\Logic\InvoiceFulfillmentLock;
use App\Services\Logic\RunMap;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Services\Logic\PaidUpstreamRenewal;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class PaidRenewalFulfillment
{
    public function __construct(private readonly RenewalContext $context) {}

	/**
	 * 产品续费更新(外部调用) =》 加代码记得将上面内部调用一起处理
	 * @param $id 账单子项ID
	 * @throws \think\Exception
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 * @throws \think\exception\PDOException
	 */
	public function renewHandle($id, bool $retryUpstream = false)
	{
		$itemId = (int) $id;
		$item = ThinkDbBridge::name("invoice_items")->field("invoice_id,rel_id")->where("id", $itemId)
			->where("type", "renew")->where("delete_time", 0)->find();
		if (!$item) {
			return;
		}
		$hostId = (int) $item["rel_id"];
		if ($this->applyLocalRenewal($itemId, (int) $item["invoice_id"], $hostId)
			|| ($retryUpstream && PaidUpstreamRenewal::tracks(HostUpstreamBinding::forHost($hostId) ?? []))) {
			$this->context->renewal->completePaidRenewal($itemId, $hostId);
		}
	}

	private function applyLocalRenewal(int $itemId, int $invoiceId, int $hostId): bool
	{
		return ThinkDbBridge::transaction(function () use ($itemId, $invoiceId, $hostId) {
			$invoice = ThinkDbBridge::name("invoices")->field("id")->where("id", $invoiceId)
				->where("status", "Paid")->where("delete_time", 0)->lock()->find();
			if (!$invoice) {
				return false;
			}
			$host = ThinkDbBridge::name("host")->field("id,domainstatus")->where("id", $hostId)->lock()->find();
			if (!$host) {
				return false;
			}
			$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $itemId)->where("delete_time", 0)->lock()->find();
			if (!$cycle || $cycle["paid"] === "Y" || $cycle["status"] === "Completed") {
				return false;
			}
			$renewal = $this->renewalHost($itemId)->where("i.id", $invoice["id"])->where("b.id", $host["id"])->lock()->find();
			if (!$renewal) {
				return false;
			}
			if (!in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
				if (!self::recordRenewal($itemId, $renewal, false, "已付款，产品状态已变化，请核查续费")) {
					throw new \RuntimeException("Unable to record blocked paid renewal");
				}
				return false;
			}
			$host = $renewal;
			$billingcycle = $cycle["new_cycle"];
			$nextDue = in_array($billingcycle, ["onetime", "free"], true)
				? 0
				: $this->context->renewal->renewalEndTime($host, $billingcycle);
			if ($nextDue === null) {
				if (!self::recordRenewal($itemId, $host, false, "已付款，产品续费周期配置无效，请核查续费")) {
					throw new \RuntimeException("Unable to record invalid paid renewal cycle");
				}
				return false;
			}
			$hostId = (int) $host["hostid"];
			ThinkDbBridge::name("host")->where("id", $hostId)->update([
				"nextduedate" => $nextDue, "nextinvoicedate" => $nextDue, "update_time" => $this->context->time(),
				"amount" => $cycle["new_recurring_amount"], "billingcycle" => $billingcycle,
			]);
			ThinkDbBridge::name("upgrades")->where("type", "configoptions")->where("relid", $hostId)
				->where("uid", $host["uid"])->where("status", "Pending")->where("paid", "N")->update(["days_remaining" => 1]);
			ThinkDbBridge::name("renew_cycle")->where("id", $cycle["id"])->update(["paid" => "Y"]);
			if (PaidUpstreamRenewal::tracks($host)) {
				$binding = HostUpstreamBinding::forHost($hostId);
				app(PaidUpstreamRenewal::class)->prepare($itemId, $binding, $billingcycle, $nextDue - $host["nextduedate"]);
			}
			if (!self::recordRenewal($itemId, $host, false, "已付款，等待模块续期")) {
				throw new \RuntimeException("Unable to record paid renewal");
			}
			return true;
		});
	}

	public function completePaidRenewal(int $itemId, int $hostId): array
	{
		$invoiceId = $this->renewalHost($itemId)->where("b.id", $hostId)->value("i.id");
		if ($invoiceId === null) {
			return ["status" => 400, "msg" => "续费记录不存在或未付款"];
		}
		try {
			return app(InvoiceFulfillmentLock::class)->effect((int) $invoiceId,
				fn () => $this->completeRenewal($itemId, $hostId, (int) $invoiceId));
		} catch (InvoiceFulfillmentBusy) {
			return ["status" => 409, "msg" => "产品续费正在处理", "invoice_busy" => true];
		}
	}

	private function completeRenewal(int $itemId, int $hostId, int $invoiceId): array
	{
		$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $itemId)->where("delete_time", 0)->find();
		$query = $this->renewalHost($itemId)->where("b.id", $hostId)->where("i.id", $invoiceId);
		$host = $query->find();
		if (!$cycle || !$host) {
			return ["status" => 400, "msg" => "续费记录不存在或未付款"];
		}
		if ($cycle["paid"] === "Y" && $cycle["status"] === "Completed") {
			return ["status" => 200, "msg" => "续费已完成"];
		}
		if (!in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
			return ["status" => 400, "msg" => "已付款，产品状态已变化，请核查续费"];
		}
		if ($cycle["paid"] !== "Y") {
			$this->applyLocalRenewal($itemId, $invoiceId, $hostId);
			$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $itemId)->where("delete_time", 0)->find();
			$host = $query->find();
			if (!$host || ($cycle["paid"] ?? null) !== "Y") {
				return ["status" => 409, "msg" => "续费本地期限尚未更新"];
			}
		}

		$upstream = PaidUpstreamRenewal::tracks($host);
		$record = (new RunMap())->findRecord($hostId, 5, $itemId);
		$arguments = json_decode($record["active_type_param"] ?? "{}", true)["arguments"] ?? [];
		if (!empty($arguments["uncertain"])) {
			return ["status" => 409, "msg" => "模块续期结果待核查", "uncertain" => true];
		}
		// Persist uncertainty before calling an untracked module so an interrupted call cannot be replayed.
		if (!$upstream && !self::recordRenewal($itemId, $host, false, "已付款，模块续期结果待核查", ["uncertain" => true])) {
			throw new \RuntimeException("Unable to record paid renewal attempt");
		}
		$module = app(Host::class);
		$module->is_admin = $this->context->renewal->is_admin;
		try {
			$result = $upstream
				? $module->renew($hostId, $itemId, $cycle["new_cycle"])
				: $module->renew($hostId);
		} catch (\Throwable $e) {
			report($e);
			$result = ["status" => 409, "msg" => "模块结果待确认", "uncertain" => true];
		}
		$uncertain = !$upstream && self::uncertainModuleResult($result);
		$completed = !$uncertain && ($result["status"] ?? 400) == 200;
		if ($uncertain) {
			$result = ["status" => 409, "msg" => "模块续期结果待核查", "uncertain" => true];
		}
		DB::transaction(function () use ($itemId, $host, $cycle, $completed, $result, $uncertain) {
			if ($completed) {
				ThinkDbBridge::name("renew_cycle")->where("id", $cycle["id"])->update(["status" => "Completed"]);
			}
			if (!self::recordRenewal($itemId, $host, $completed, $completed
				? "账单支付成功 - 模块续期完成"
				: "已付款，模块续期待处理：" . ($result["msg"] ?? ""), $uncertain ? ["uncertain" => true] : [])) {
				throw new \RuntimeException("Unable to record paid renewal result");
			}
		});
		if ($completed) {
			DB::afterCommit(function () use ($module, $host) {
				app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $host['hostid'], 'renewed',
					'host:renewed:'.$host['hostid'].':'.$host['nextduedate']);
				try {
					$this->notifyRenewal($module, $host);
				} catch (\Throwable $error) {
					report($error);
				}
			});
		}
		return $result;
	}
	public function renewalHost(int $itemId): \App\Support\ThinkQueryBuilder
	{
		$query = ThinkDbBridge::name("invoice_items")->alias("a")
			->field("a.uid,b.id as hostid,c.pay_type,b.nextduedate,b.domainstatus,c.name,b.dedicatedip,b.domain,b.port")
			->join("invoices i", "i.id = a.invoice_id")->join("host b", "a.rel_id = b.id")->leftJoin("products c", "b.productid = c.id")
			->whereRaw("`i`.`uid` = `a`.`uid` AND `b`.`uid` = `a`.`uid`")
			->where("i.status", "Paid")->where("i.delete_time", 0)->where("i.is_delete", 0)
			->where("a.type", "renew")->where("a.delete_time", 0)->where("a.id", $itemId);
		return HostUpstreamBinding::project($query, "b", "c", ["api_type"]);
	}
	public static function uncertainModuleResult(array $result): bool
	{
		return (int) ($result["status"] ?? 0) === 409 || !empty($result["uncertain"]);
	}

	public static function recordRenewal(int $itemId, array $host, bool $completed, string $description, array $arguments = []): bool
	{
		$hostId = (int) $host["hostid"];
		return (new RunMap())->saveMap([
			"host_id" => $hostId, "paid_operation_id" => $itemId,
			"active_type_param" => $arguments,
			"description" => $description . " Host ID:" . $hostId,
		], $completed ? 1 : 0, $host["api_type"] === "zjmf_api" ? 400 : 300, 5);
	}
	public function notifyRenewal(Host $Host, array $res): void
	{
		$hostId = (int) $res["hostid"];
		$next_time = $res["nextduedate"];
		if ($res["domainstatus"] == "Suspended" && !!$this->context->configuration("cron_host_unsuspend")) {
			$result = $Host->unsuspend($res["hostid"], $this->context->configuration("cron_host_unsuspend_send") ?? 0);
			$logic_run_map = new RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $res["hostid"];
			$data_i["active_type_param"] = [$res["hostid"], $this->context->configuration("cron_host_unsuspend_send") ?? 0, "", 0];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($result["status"] == 200) {
				$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 400, 3);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 300, 3);
				}
			} else {
				$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 400, 3);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 300, 3);
				}
			}
		} else {
			if ($this->context->configuration("shd_allow_email_send")) {
				$email = new Email();
				$email->sendEmailBase($res["hostid"], "Service_Unsuspension_Notification", "product", true);
			}
		}
		$message_template_type = array_column(config("message_template_type"), "id", "name");
		$sms = new Sms();
		$client = $this->context->check_type_is_use($message_template_type[strtolower("Service_Unsuspension_Notification")], $res["uid"], $sms);
		if ($client) {
			$params = ["product_name" => $res["name"], "product_end_time" => $this->context->date("Y-m-d H:i:s", $next_time), "product_mainip" => $res["dedicatedip"], "hostname" => $res["domain"]];
			$params["product_mainip"] .= $res["port"] ? ":" . $res["port"] : "";
			$sms->sendSms($message_template_type[strtolower("Service_Unsuspension_Notification")], $client["phone_code"] . $client["phonenumber"], $params, false, $res["uid"]);
		}
		$this->context->active_log_final("产品续费成功 - Host ID:" . $hostId . "，到期时间修改为：" . $this->context->date("Y-m-d H:i:s", $next_time), $res["uid"], 2, $hostId);
	}
}
