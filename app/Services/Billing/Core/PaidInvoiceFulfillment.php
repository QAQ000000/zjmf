<?php

namespace App\Services\Billing\Core;

use App\Services\Logic\InvoiceContext;
use App\Services\Logic\Host;
use App\Services\Logic\CheckoutHostCreation;
use App\Services\Logic\DcimAddOnPurchase;
use App\Services\Logic\HostDriverCapabilities;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\InvoiceFulfillmentBusy;
use App\Services\Logic\InvoiceFulfillmentLock;
use App\Services\Logic\PaidInvoiceEffects;
use App\Services\Logic\PaidUpstreamRenewal;
use App\Services\Logic\RunMap;
use App\Services\Renewals\PaidRenewalFulfillment;
use App\Services\Renewals\RenewalSuspension;
use App\Support\QueueRequestContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PaidInvoiceFulfillment
{
    public function __construct(private readonly InvoiceContext $context) {}

	public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
	{
		$item = $this->balanceRenewalItems($invoiceId, $paidTime)->first(["item.id", "item.rel_id"]);
		if (!$item) {
			return false;
		}
		$result = $this->completeBalanceRenewal((int) $item->id, (int) $item->rel_id, $dispatchId);
		if ($result["status"] !== 200) {
			throw new \RuntimeException("Invoice {$invoiceId}: " . $result["msg"]);
		}
		return true;
	}

	public function retryBalanceRenewal(int $dispatchId, int $itemId, int $hostId): array
	{
		$query = DB::table("paid_invoice_dispatches")->where("id", $dispatchId)->where("operation", "balance_renewal");
		$dispatch = $query->first();
		$invalid = ["status" => 400, "msg" => "续费记录不存在或付款已变更"];
		if (!$dispatch) {
			return $invalid;
		}
		try {
			return app(InvoiceFulfillmentLock::class)->fulfillment((int) $dispatch->invoice_id,
				function () use ($query, $dispatch, $dispatchId, $itemId, $hostId, $invalid): array {
					if (!(clone $query)->whereIn("status", ["pending", "queued", "failed", "completed"])->exists()
						|| !$this->balanceRenewalItems((int) $dispatch->invoice_id, (int) $dispatch->paid_time)
						->where("item.id", $itemId)->where("item.rel_id", $hostId)->exists()) {
						return $invalid;
					}
					$result = QueueRequestContext::run(["queue_req" => ["domain" => $dispatch->domain, "rootUrl" => $dispatch->root_url]],
						fn () => $this->completeBalanceRenewal($itemId, $hostId, $dispatchId));
					if ($result["status"] === 200) {
						// The invoice lock serializes the effects. Keep the original queue token for any reserved worker.
						$query->whereIn("status", ["pending", "queued", "failed"])->update(["status" => "completed"]);
					}
					return $result;
				});
		} catch (InvoiceFulfillmentBusy) {
			return ["status" => 409, "msg" => "产品续费正在处理", "invoice_busy" => true];
		} catch (\Throwable $error) {
			report($error);
			return ["status" => 400, "msg" => "续费履约待处理"];
		}
	}

	private function balanceRenewalItems(int $invoiceId, int $paidTime): Builder
	{
		return DB::table("invoice_items as item")->join("invoices as i", "i.id", "=", "item.invoice_id")
			->join("host as h", "h.id", "=", "item.rel_id")
			->where("i.id", $invoiceId)->where("i.status", "Paid")->where("i.paid_time", $paidTime)
			->whereColumn("i.uid", "item.uid")->whereColumn("h.uid", "item.uid")
			->where("i.delete_time", 0)->where("i.is_delete", 0)->where("item.type", "renew")->where("item.delete_time", 0);
	}

	private function completeBalanceRenewal(int $itemId, int $hostId, int $dispatchId): array
	{
		$cycle = DB::table("renew_cycle")->where("relid", $itemId)->where("paid", "Y")
			->where("delete_time", 0)->orderByDesc("id")->first(["id", "new_cycle", "status"]);
		$host = HostUpstreamBinding::forHost($hostId);
		if (!$cycle || !$host) {
			return ["status" => 400, "msg" => "已付款的续费周期或产品不存在"];
		}
		if ($cycle->status === "Completed") {
			return ["status" => 200, "msg" => "续费已完成"];
		}

		$steps = new PaidInvoiceEffects($dispatchId);
		$purchase = DB::table("paid_upstream_renewals")->where("invoice_item_id", $itemId)->first(["host_id"]);
		$upstream = PaidUpstreamRenewal::tracks($host) || $purchase !== null;
		$tracked = PaidUpstreamRenewal::tracks($host) && (int) ($purchase->host_id ?? 0) === $hostId;
		$needsModule = $upstream || (!HostDriverCapabilities::isLocalOnly($host, "renew") && HostDriverDispatcher::supports($host, "renew"));
		$recordHost = ["hostid" => $hostId, "api_type" => $host["api_type"]];
		$record = (new RunMap())->findRecord($hostId, 5, $itemId);
		$binding = HostUpstreamBinding::identity($host) + ["productid" => (int) $host["productid"]];
		$arguments = json_decode($record["active_type_param"] ?? "{}", true)["arguments"] ?? [];
		// PaidUpstreamRenewal already validates the original supplier binding against its purchase record.
		if (!$upstream && isset($arguments["binding"]) && $arguments["binding"] !== $binding) {
			return ["status" => 409, "msg" => "实例绑定已变更，请核查续费"];
		}
		$arguments = ["balance_renewal_dispatch_id" => $dispatchId] + ($upstream ? [] : ["binding" => $binding]);
		$eligible = in_array($host["domainstatus"], ["Active", "Suspended"], true);
		$needsTask = $needsModule || $record !== null || !$eligible;
		if ($needsTask && !$record) {
			$this->recordBalanceRenewal($itemId, $recordHost, false, $eligible
				? "已付款，模块续期结果待核查" : "已付款，产品状态已变化，请核查续费", $arguments);
		}
		if (!$eligible) {
			return ["status" => 409, "msg" => "产品状态已变化，请核查续费"];
		}

		$result = ["status" => 409, "msg" => "模块续期结果待核查"];
		$completed = $steps->run($hostId, "balance_renewal", function () use ($host, $itemId, $cycle, $upstream, $needsModule, &$result): bool {
			if (!$needsModule) {
				return true;
			}
			$module = app(Host::class);
			$module->is_admin = (bool) $this->context->invoices->is_admin;
			if ($upstream) {
				if (!PaidUpstreamRenewal::tracks($host)) {
					return false;
				}
				try {
					$result = $module->renew((int) $host["id"], $itemId, $cycle->new_cycle);
				} catch (\Throwable $error) {
					// The upstream operation records each write before sending it and can reconcile on retry.
					report($error);
				}
			} else {
				$result = $module->renew((int) $host["id"]);
				if (PaidRenewalFulfillment::uncertainModuleResult($result)) {
					throw new \RuntimeException("Local renewal outcome could not be confirmed");
				}
			}
			return HostDriverDispatcher::succeeded($result);
		}, reconcile: $tracked || (!$needsModule && !$record));
		if (!$completed) {
			if ($needsTask) {
				$this->recordBalanceRenewal($itemId, $recordHost, false, "已付款，模块续期待处理：" . $result["msg"], $arguments);
			}
			return ["status" => 409, "msg" => $result["msg"]];
		}
		if ($host["domainstatus"] === "Suspended" && $this->context->getConfig("cron_host_unsuspend")) {
			$this->fulfillStep($steps, $hostId, "unsuspend", fn () => RenewalSuspension::resume($hostId, (int) $host["uid"], (int) $this->context->getConfig("cron_host_unsuspend_send")));
		} elseif ($host["domainstatus"] === "Active") {
			$steps->resumeConfirmed($hostId, "unsuspend");
		}
		if ($steps->hasIncomplete()) {
			return ["status" => 409, "msg" => "续费履约待处理"];
		}
		DB::transaction(function () use ($cycle, $itemId, $needsTask, $recordHost, $arguments): void {
			if ($needsTask) {
				$this->recordBalanceRenewal($itemId, $recordHost, true, "账单支付成功 - 模块续期完成", $arguments);
			}
			DB::table("renew_cycle")->where("id", $cycle->id)->where("status", "Pending")->update(["status" => "Completed"]);
		});
		return ["status" => 200, "msg" => "续费已完成"];
	}

	private function recordBalanceRenewal(int $itemId, array $host, bool $completed, string $description, array $arguments): void
	{
		if (!PaidRenewalFulfillment::recordRenewal($itemId, $host, $completed, $description, $arguments)) {
			throw new \RuntimeException("Unable to record balance renewal fulfillment");
		}
	}

	public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null, ?int $dispatchId = null)
	{
		$query = \Illuminate\Support\Facades\DB::table("invoices")->where("id", $invoiceid)->where("delete_time", 0);
		if ($expectedPaidTime !== null) {
			$query->where("paid_time", $expectedPaidTime);
		}
		$invoiceData = (array) $query->first();
		if (!$invoiceData || $invoiceData["status"] !== "Paid") {
			return false;
		}

		$invoiceid = (int) $invoiceData["id"];
		$steps = $dispatchId === null ? null : new \App\Services\Logic\PaidInvoiceEffects($dispatchId);
		$deliver = fn () => $this->deliverAddOn($invoiceData);
		if ($steps === null) {
			if (!$deliver()) {
				return false;
			}
		} else {
			$this->fulfillStep($steps, 0, "dcim_add_on", $deliver);
		}
		$this->finalizeInvoiceAndChildren($invoiceData);
		$rechargeOccurrences = [];
		$async = [];
		$tracked = [];
		$refundedHosts = null;
		$refundedItems = [];
		foreach (\Illuminate\Support\Facades\DB::table("invoice_items")->where("invoice_id", $invoiceid)->where("delete_time", 0)->orderBy("id")->get() as $item) {
			$itemId = (int) $item->id;
			$uid = (int) $item->uid;
			$relid = (int) $item->rel_id;
			if (in_array($item->type, ['host', 'renew'], true)) {
				$refundedHosts ??= ProductRefundLedger::fullyRefundedHosts((int) $invoiceData['uid'], $invoiceid);
				if (isset($refundedHosts[$relid])) {
					$refundedItems[] = $itemId;
					continue;
				}
			}
			switch ($item->type) {
				case "host":
					$this->fulfillHost($itemId, $relid, $email, $invoiceData, $steps, $async, $tracked);
					break;
				case "renew":
					$this->fulfillStep($steps, $itemId, "renew", function () use ($itemId, $steps) {
						$renew = new \App\Services\Logic\Renew();
						$renew->is_admin = $this->context->invoices->is_admin;
						$renew->renewHandle($itemId, $steps !== null);
						return $steps === null || \Illuminate\Support\Facades\DB::table("renew_cycle")->where("relid", $itemId)
							->where("delete_time", 0)->where("status", "Completed")->exists();
					});
					break;
				case "recharge":
					$amount = (string) $item->amount;
					$key = $uid . ':' . $amount;
					$rechargeOccurrences[$key] = ($rechargeOccurrences[$key] ?? 0) + 1;
					$this->fulfillStep($steps, $itemId, "recharge",
						fn () => $this->postRecharge($invoiceid, $uid, $amount, $invoiceData["notes"], $rechargeOccurrences[$key]), true);
					break;
				case "upgrade":
					$this->fulfillStep($steps, $itemId, "upgrade", static fn () => (new \App\Services\Logic\Upgrade())->doUpgrade($relid));
					break;
				case "credit_limit":
					$this->fulfillCreditLimit($itemId, $invoiceData, $steps);
					break;
				case "voucher":
					$this->fulfillStep($steps, $itemId, "voucher", function () use ($relid): void {
						\Illuminate\Support\Facades\DB::table("voucher")->where("id", $relid)->where("status", "Unpaid")->update(["status" => "Pending", "update_time" => $this->context->time()]);
					}, true);
					break;
				case "contract":
					$this->fulfillStep($steps, $itemId, "contract", static function () use ($relid): void {
						\Illuminate\Support\Facades\DB::table("contract_pdf")->where("id", $relid)->update(["status" => 3]);
					}, true);
					break;
				case "user_grade":
					$this->fulfillStep($steps, $itemId, "user_grade", static function () use ($uid, $relid): void {
						\Illuminate\Support\Facades\DB::table("agent")->where("uid", $uid)->update(["user_grade" => $relid]);
					}, true);
					break;
			}
		}
		if ($async !== []) {
			$result = $this->context->asyncCurlMulti($async);
			if (($result["status"] ?? 0) !== 200) {
				throw new \RuntimeException("Legacy invoice notification dispatch failed");
			}
		}
		if ($steps !== null) {
			$this->deliverTrackedEffects($invoiceid, $steps, $tracked);
		}
		if ($steps?->hasIncomplete($refundedItems)) {
			throw new \RuntimeException("Invoice {$invoiceid} has unresolved fulfillment items");
		}
		return true;
	}

	private function finalizeInvoiceAndChildren(array $invoiceData): void
	{
		$invoiceid = (int) $invoiceData["id"];
		DB::table("invoices")->where("id", $invoiceid)->update([
			"invoice_num" => $invoiceData["invoice_num"] ?: $this->context->date("Ymd") . $invoiceData["uid"] . mt_rand(100000, 999999),
			"is_delete" => 0,
		]);
		if (($invoiceData["type"] ?? "") === "combine") {
			foreach (app(\App\Services\Logic\InvoiceCombination::class)->paidChildren($invoiceData, $this->context->invoices) as $childId) {
				$this->context->invoices->processPaidInvoice($childId, false);
			}
		}
	}

	private function deliverTrackedEffects(int $invoiceid, PaidInvoiceEffects $steps, array $tracked): void
	{
		$remoteTasks = [];
		foreach ($tracked as [$task, $runLocally]) {
			if (!$runLocally) {
				$remoteTasks[] = $task;
				continue;
			}
			try {
				\App\Services\Logic\PaidInvoiceEffects::deliver($task);
			} catch (\Throwable $error) {
				// Record the uncertain outcome and keep delivering independent items.
				report($error);
			}
		}

		$errors = [];
		foreach (array_chunk($remoteTasks, 20) as $batch) {
			$result = $this->context->asyncCurlMulti([["url" => "paid_invoice_effects", "data" => $batch]]);
			foreach ($batch as $task) {
				// The receiver may have committed the item before the sender timed out.
				if (!$steps->completed($task["item_id"], $task["action"])) {
					$error = sprintf("HTTP %d, cURL %d", $result["http_code"] ?? 0, $result["curl_errno"] ?? 0);
					$steps->recordTransportFailure($task["item_id"], $task["action"], $error);
					$errors[] = sprintf("item %d %s (%s)", $task["item_id"], $task["action"], $error);
				}
			}
			if ($errors !== [] && ($result["curl_errno"] ?? 0) !== 0) {
				break;
			}
		}
		if ($errors !== []) {
			throw new \RuntimeException("Invoice {$invoiceid} incomplete: " . implode(", ", $errors));
		}
	}

	private function deliverAddOn(array $invoice): bool
	{
		if (!DcimAddOnPurchase::applies($invoice)) {
			return true;
		}
		$this->context->dcim_callback((int) $invoice["id"]);
		return DcimAddOnPurchase::delivered($invoice);
	}

	public function fulfillStep(?\App\Services\Logic\PaidInvoiceEffects $steps, int $itemId, string $action, callable $operation, bool $atomic = false): void
	{
		if ($steps === null) {
			$operation();
		} else {
			// These operations atomically claim their own business record before calling a driver.
			$steps->run($itemId, $action, $operation, $atomic, reconcile: in_array($action, ["renew", "upgrade", "dcim_add_on"], true));
		}
	}

	public function fulfillHost(int $itemId, int $relid, bool $email, array $invoice, ?\App\Services\Logic\PaidInvoiceEffects $steps, array &$async, array &$tracked): void
	{
		$host = (array) \Illuminate\Support\Facades\DB::table("host as a")->select("a.id", "a.uid", "a.orderid", "o.amount", "a.productid", "a.domainstatus", "a.regdate", "b.welcome_email", "b.type", "a.billingcycle", "b.pay_type", "b.api_type")
			->leftJoin("products as b", "a.productid", "=", "b.id")->join("orders as o", "a.orderid", "=", "o.id")->where("a.id", $relid)->first();
		if (!$host) {
			$this->fulfillStep($steps, $itemId, "host_dates", static fn () => false, true);
			return;
		}
		$host = \App\Services\Logic\HostUpstreamBinding::apply($host);
		// The free line is a delivery link only. It must not reset dates or send another payment receipt.
		if ($host["billingcycle"] === "free") {
			if ($host["domainstatus"] === "Pending" && (int) $host["uid"] === (int) $invoice["uid"]
				&& CheckoutHostCreation::freeHostEligible($relid, (int) $invoice["id"])) {
				$this->dispatchHostEffect($steps, $itemId, "create", "async_create", [
					"hid" => $relid, "is_admin" => $this->context->invoices->is_admin,
					"ip" => $this->context->get_client_ip6(), "free_invoice_id" => (int) $invoice["id"],
				], $async, $tracked);
			}
			return;
		}
		$this->fulfillStep($steps, $itemId, "host_dates", function () use ($host, $invoice): void {
			$payType = json_decode($host["pay_type"] ?? "", true) ?? [];
			$registeredAt = (int) ($invoice["paid_time"] ?? 0) ?: $this->context->time();
			$cycle = $host["billingcycle"];
			$nextDue = 0;
			if (!in_array($cycle, ["free", "onetime"], true)) {
				$nextDue = $this->context->getNextTime($cycle, $payType["pay_" . $cycle . "_cycle"] ?? 0, $registeredAt, $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($nextDue <= $registeredAt) {
					throw new \DomainException(lang("CYCLE_ERROR"));
				}
			}
			// Renewal may already have advanced either date before this first purchase job ran.
			\Illuminate\Support\Facades\DB::table("host")->where("id", $host["id"])->where("uid", $invoice["uid"])
				->where("orderid", $host["orderid"])->where("productid", $host["productid"])->where("billingcycle", $cycle)
				->where("nextduedate", "<=", $nextDue)
				->where("nextinvoicedate", "<=", $cycle === "onetime" ? $registeredAt : $nextDue)
				->update(["nextduedate" => $nextDue, "nextinvoicedate" => $nextDue, "regdate" => $registeredAt]);
		}, true);
		$message = ["relid" => $relid, "invoice_id" => (int) $invoice["id"], "type" => "invoice", "sync" => true, "ip" => $this->context->get_client_ip6()];
		$admin = $message + ["name" => "【管理员】订单支付完成提示", "admin" => true];
		$this->dispatchHostEffect($steps, $itemId, "mail:default", "async", $admin, $async, $tracked);
		foreach ($this->context->getReceiveAdmin() as $recipient) {
			$this->dispatchHostEffect($steps, $itemId, "mail:admin:" . $recipient["id"], "async",
				$admin + ["adminid" => $recipient["id"]], $async, $tracked);
		}
		if ($email) {
			$this->dispatchHostEffect($steps, $itemId, "mail:client", "async",
				$message + ["name" => "付款成功提醒", "admin" => false], $async, $tracked);
		}
		$template = array_column(config("message_template_type"), "id", "name")["invoice_payment_confirmation"];
		$client = $this->context->check_type_is_use($template, $host["uid"], new \App\Services\Logic\Sms());
		if ($client && empty($client["send_close"])) {
			$this->dispatchHostEffect($steps, $itemId, "sms", "async_sms", [
				"type" => $template, "phone" => $client["phone_code"] . $client["phonenumber"],
				"param" => ["order_id" => $host["orderid"], "order_total_fee" => $host["amount"]],
				"sync" => false, "uid" => $host["uid"], "delay_time" => 0, "is_market" => false,
			], $async, $tracked);
		}
		if ($host["domainstatus"] === "Suspended") {
			$this->fulfillStep($steps, $itemId, "unsuspend", fn () => RenewalSuspension::resumePayment($relid, (int) $invoice["uid"]));
		} else {
			if ($host["domainstatus"] === "Active") {
				$steps?->resumeConfirmed($itemId, "unsuspend");
			}
			if ($this->context->get_product_condition($host["productid"]) !== "payment") {
				return;
			}
			$this->dispatchHostEffect($steps, $itemId, "create", "async_create", [
				"hid" => $relid, "is_admin" => $this->context->invoices->is_admin, "ip" => $this->context->get_client_ip6(),
			], $async, $tracked);
		}
	}

	public function dispatchHostEffect(?\App\Services\Logic\PaidInvoiceEffects $steps, int $itemId, string $action, string $url, array $payload, array &$async, array &$tracked): void
	{
		$queue = match ($url) {
			"async" => configuration("shd_allow_email_send_queue"),
			"async_sms" => configuration("shd_allow_sms_send_queue"),
			"async_create" => configuration("shd_allow_auto_create_queue"),
		};
		if ($steps !== null) {
			if ($steps->completed($itemId, $action)) {
				return;
			}
			$steps->prepare($itemId, $action);
			$tracked[] = [$steps->task($itemId, $action, $payload), (bool) $queue];
			return;
		}
		if ($queue) {
			match ($url) {
				"async" => \App\Jobs\SendMailJob::dispatch($payload),
				"async_sms" => \App\Jobs\SendSmsJob::dispatch($payload),
				"async_create" => \app\queue\job\AutoCreate::push($payload),
			};
		} else {
			if ($url === "async_sms") {
				$payload["name"] = $payload["type"];
				$payload["params"] = json_encode($payload["param"]);
				unset($payload["type"], $payload["param"]);
			}
			$async[] = ["url" => $url, "data" => $payload];
		}
	}

	public function fulfillCreditLimit(int $itemId, array $invoice, ?\App\Services\Logic\PaidInvoiceEffects $steps): void
	{
		$this->fulfillStep($steps, $itemId, "credit_limit_sources", function () use ($invoice): void {
			if ($invoice["credit_limit_prepayment"] == 1) {
				$sourceIds = json_decode((string) $invoice["credit_limit_prepayment_invoices"], true);
				if (is_array($sourceIds)) {
					$sourceIds = array_filter($sourceIds, static fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)));
					(new \App\Services\Billing\Core\CreditLimitInvoiceCreation($this->context))->creditLimitDebt((int) $invoice["uid"])->whereIn("id", $sourceIds)->where("id", "<>", $invoice["id"])
						->update(["invoice_id" => $invoice["id"]]);
				}
			}
		}, true);
		$hosts = \Illuminate\Support\Facades\DB::table("host as h")->join("orders as o", "o.id", "=", "h.orderid")
			->join("invoices as i", "i.id", "=", "o.invoiceid")->whereIn("h.domainstatus", ["Suspended", "Active"])
			->where("i.invoice_id", $invoice["id"])->where("h.uid", $invoice["uid"])->orderBy("h.id")->get(["h.id", "h.domainstatus"]);
		foreach ($hosts as $host) {
			$action = "unsuspend:" . $host->id;
			if ($host->domainstatus === "Active") {
				$steps?->resumeConfirmed($itemId, $action);
			} else {
				$this->fulfillStep($steps, $itemId, $action, fn () => RenewalSuspension::resumePayment(
					(int) $host->id, (int) $invoice["uid"], (int) $invoice["id"]));
			}
		}
	}

	public function postRecharge(int $invoiceId, int $uid, string $amount, ?string $notes, int $occurrence): void
	{
		if (bccomp($amount, "0", 2) <= 0) {
			return;
		}
		\Illuminate\Support\Facades\DB::transaction(function () use ($invoiceId, $uid, $amount, $notes, $occurrence) {
			\Illuminate\Support\Facades\DB::table("clients")->where("id", $uid)->lockForUpdate()->first();
			$invoice = (array) \Illuminate\Support\Facades\DB::table("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lockForUpdate()->first();
			if (!$invoice || $invoice["status"] !== "Paid") {
				return;
			}
			$description = "Add Funds Invoice #" . $invoiceId;
			// Count matching ledger rows to retain the meaning of historical credits and identical items.
			$posted = app(CreditLedger::class)->rechargeOccurrences($uid, $invoiceId, $amount, $description);
			if ($posted >= $occurrence) {
				return;
			}
			if (\Illuminate\Support\Facades\DB::table("clients")->where("id", $uid)->increment("credit", $amount) !== 1) {
				throw new \RuntimeException("Recharge customer not found");
			}
			if (!$this->context->credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId, "operation_type" => "recharge", "invoice_id" => $invoiceId, "notes" => $notes])) {
				throw new \RuntimeException("Recharge credit ledger insert failed");
			}
		});
	}

}
