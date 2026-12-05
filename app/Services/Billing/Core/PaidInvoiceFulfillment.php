<?php

namespace App\Services\Billing\Core;

final class PaidInvoiceFulfillment
{
    public function __construct(private readonly InvoiceContext $context) {}

	public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
	{
		$item = \Illuminate\Support\Facades\DB::table("invoice_items as item")->join("invoices as i", "i.id", "=", "item.invoice_id")
			->where("i.id", $invoiceId)->where("i.status", "Paid")->where("i.paid_time", $paidTime)
			->where("i.delete_time", 0)->where("item.type", "renew")->where("item.delete_time", 0)->first(["item.id", "item.rel_id"]);
		if (!$item) {
			return false;
		}
		$hostId = (int) $item->rel_id;
		$steps = new \App\Services\Logic\PaidInvoiceEffects($dispatchId);
		$host = \App\Services\Logic\HostUpstreamBinding::forHost((int) $hostId);
		if (!$host) {
			throw new \RuntimeException("Paid renewal host missing");
		}
		$this->fulfillStep($steps, 0, "paid_hook", function () use ($invoiceId): void {
			$this->context->hook("invoice_paid", ["invoiceid" => $invoiceId]);
		});
		$this->fulfillStep($steps, $hostId, "balance_renewal", static function () use ($host, $item): bool {
			if (!\App\Services\Logic\PaidUpstreamRenewal::tracks($host)) {
				return true;
			}
			$cycle = \Illuminate\Support\Facades\DB::table("renew_cycle")->where("relid", $item->id)->where("paid", "Y")
				->where("delete_time", 0)->orderByDesc("id")->value("new_cycle");
			if ($cycle === null) {
				return false;
			}
			try {
				$result = app(\App\Services\Logic\PaidUpstreamRenewal::class)->complete((int) $item->id, $host, $cycle);
			} catch (\Throwable $error) {
				report($error);
				return false;
			}
			return \App\Services\Logic\HostDriverDispatcher::succeeded($result);
		});
		if (!$steps->completed($hostId, "balance_renewal")) {
			throw new \RuntimeException("Invoice {$invoiceId} has unresolved renewal items");
		}
		if ($host["domainstatus"] === "Suspended" && $this->context->getConfig("cron_host_unsuspend")) {
			$this->fulfillStep($steps, $hostId, "unsuspend", fn () => $this->unsuspendPaidHost($hostId, $this->context->getConfig("cron_host_unsuspend_send") ?? 0));
		} elseif ($host["domainstatus"] === "Active") {
			$steps->resumeConfirmed($hostId, "unsuspend");
		}
		if ($steps->hasIncomplete()) {
			throw new \RuntimeException("Invoice {$invoiceId} has unresolved renewal items");
		}
		\Illuminate\Support\Facades\DB::table("renew_cycle")->where("relid", $item->id)->where("delete_time", 0)
			->where("paid", "Y")->where("status", "Pending")->update(["status" => "Completed"]);
		return true;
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
		$this->fulfillStep($steps, 0, "dcim_add_on", function () use ($invoiceid, $steps) {
			$delivered = $this->context->dcim_callback($invoiceid);
			if ($steps === null || $delivered || !\Illuminate\Support\Facades\DB::table("dcim_buy_record")->where("invoiceid", $invoiceid)->exists()) {
				return true;
			}
			return !\Illuminate\Support\Facades\DB::table("dcim_buy_record")->where("invoiceid", $invoiceid)
				->where("delivery_status", "<>", \App\Services\Logic\DcimAddOnDelivery::DELIVERED)->exists();
		});
		\Illuminate\Support\Facades\DB::table("invoices")->where("id", $invoiceid)->update([
			"invoice_num" => $invoiceData["invoice_num"] ?: $this->context->date("Ymd") . $invoiceData["uid"] . mt_rand(100000, 999999),
			"is_delete" => 0,
		]);
		$this->fulfillStep($steps, 0, "before_email_hook", function () use ($invoiceid): void {
			$this->context->hook("invoice_paid_before_email", ["invoiceid" => $invoiceid]);
		});
		if (($invoiceData["type"] ?? "") === "combine") {
			foreach (app(\App\Services\Logic\InvoiceCombination::class)->paidChildren($invoiceData, $this->context->invoices) as $childId) {
				$this->context->invoices->processPaidInvoice($childId, false);
			}
		}

		$rechargeOccurrences = [];
		$async = [];
		$tracked = [];
		foreach (\Illuminate\Support\Facades\DB::table("invoice_items")->where("invoice_id", $invoiceid)->where("delete_time", 0)->orderBy("id")->get() as $item) {
			$itemId = (int) $item->id;
			$uid = (int) $item->uid;
			$relid = (int) $item->rel_id;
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
		if ($steps?->hasIncomplete()) {
			throw new \RuntimeException("Invoice {$invoiceid} has unresolved fulfillment items");
		}
		$this->fulfillStep($steps, 0, "paid_hook", function () use ($invoiceid): void {
			$this->context->hook("invoice_paid", ["invoiceid" => $invoiceid]);
		});
		return true;
	}

	public function fulfillStep(?\App\Services\Logic\PaidInvoiceEffects $steps, int $itemId, string $action, callable $operation, bool $atomic = false): void
	{
		if ($steps === null) {
			$operation();
		} else {
			$steps->run($itemId, $action, $operation, $atomic);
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
			\Illuminate\Support\Facades\DB::table("host")->where("id", $host["id"])->update([
				"nextduedate" => $nextDue, "nextinvoicedate" => $nextDue, "regdate" => $registeredAt,
			]);
		}, true);
		$message = ["relid" => $relid, "type" => "invoice", "sync" => true, "ip" => $this->context->get_client_ip6()];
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
			$this->fulfillStep($steps, $itemId, "unsuspend", fn () => $this->unsuspendPaidHost($relid));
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
				$this->fulfillStep($steps, $itemId, $action, fn () => $this->unsuspendPaidHost($host->id));
			}
		}
	}

	public function unsuspendPaidHost(int $hostId, $send = 1): bool
	{
		$host = app(\App\Services\Logic\Host::class);
		$host->is_admin = true;
		$result = $host->unsuspend($hostId, $send);
		$success = ($result["status"] ?? 0) == 200;
		$isUpstream = (new \app\common\model\HostModel())->isZjmfApi($hostId);
		(new \App\Services\Logic\RunMap())->saveMap([
			"host_id" => $hostId, "active_type_param" => [$hostId, $send, "", 0],
			"description" => "账单支付 - 解除暂停 Host ID:{$hostId}" . ($success ? "成功" : "失败：" . ($result["msg"] ?? "")),
		], $success ? 1 : 0, $isUpstream ? 400 : 300, 3);
		return $success;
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
			$posted = \Illuminate\Support\Facades\DB::table("credit")->where("uid", $uid)->where("relid", $invoiceId)
				->where("description", $description)->where("amount", $amount)->count();
			if ($posted >= $occurrence) {
				return;
			}
			if (\Illuminate\Support\Facades\DB::table("clients")->where("id", $uid)->increment("credit", $amount) !== 1) {
				throw new \RuntimeException("Recharge customer not found");
			}
			if (!$this->context->credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId, "notes" => $notes])) {
				throw new \RuntimeException("Recharge credit ledger insert failed");
			}
		});
	}

}
