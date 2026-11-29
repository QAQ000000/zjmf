<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

class Invoices
{
	public $is_admin = false;
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 是否存在未支付的续费账单
	 * @param  int  $hostid hostid
	 * @return boolean         
	 */
	public function hasRenew($hostid)
	{
		if (empty($hostid)) {
			return false;
		}
		$has = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->field("b.id")->leftJoin("invoices b", "a.invoice_id=b.id")->where("a.type", "renew")->where("a.rel_id", $hostid)->where("b.status", "Unpaid")->where("b.delete_time", 0)->where("a.delete_time", 0)->find();
		return !empty($has);
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 生成续费账单
	 * @param  int    $hostid hostid
	 * @param  int    $pay    是否直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @param  int|null $expectedDue 定时任务所选产品的到期时间
	 * @return array
	 */
	public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null)
	{
		if (empty($hostid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		try {
			$invoiceIds = $this->renewalInvoices($hostid)->whereIn("i.status", InvoiceBalance::PAYABLE_STATUSES)->column("i.id");
			$result = ThinkDbBridge::transaction(function () use ($hostid, $is_cron, $expectedDue, $invoiceIds) {
				// Payment and expiration also acquire existing invoice rows before the host.
				$lockedInvoices = $invoiceIds ? ThinkDbBridge::name("invoices")->whereIn("id", $invoiceIds)->order("id")->lock()->select()->toArray() : [];
				$host = ThinkDbBridge::name("host")->where("id", $hostid)->lock()->find();
				if (!$host) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$nextTime = (int) $host["nextduedate"];
				if ($is_cron && ($nextTime <= 0 || !in_array($host["domainstatus"], ["Active", "Suspended"], true)
					|| ($expectedDue !== null && $nextTime !== $expectedDue))) {
					return ["status" => 400, "msg" => "产品状态或到期时间已变化"];
				}
				$billingcycle = $host["billingcycle"];
				if (in_array($billingcycle, ["free", "onetime", "ontrial"], true)) {
					return ["status" => 400, "msg" => lang("SERVICE_IS_FREE")];
				}
				$productInvoice = ThinkDbBridge::name("orders")->alias("o")->join("invoices i", "o.invoiceid=i.id")
					->where("o.id", $host["orderid"])->where("o.delete_time", 0)
					->where("i.type", "product")->where("i.delete_time", 0)->value("i.status");
				if ($productInvoice === "Unpaid") {
					return ["status" => 400, "msg" => lang("产品未支付，生成续费账单失败")];
				}

				$unpaid = $this->renewalInvoices($hostid)->where("i.status", "Unpaid")
					->field("i.id,i.is_cron,i.credit")->select()->toArray();
				if (in_array(1, array_map("intval", array_column($unpaid, "is_cron")), true)) {
					return ["status" => 500, "msg" => "生成续费账单成功"];
				}
				if (array_diff(array_column($unpaid, "id"), $invoiceIds)
					|| count($lockedInvoices) !== count($invoiceIds)
					|| $this->renewalInvoices($hostid)->where("i.due_time", $nextTime)->where("i.status", "Paid")->value("i.id")) {
					return ["status" => 400, "msg" => "续费账单状态已变化"];
				}
				foreach ($lockedInvoices as $existing) {
					if ((int) $existing["due_time"] === $nextTime && in_array($existing["status"], ["Overdue", "Collections"], true)) {
						return ["status" => 400, "msg" => "请使用现有续费账单"];
					}
				}
				foreach ($unpaid as $old) {
					$hasReceipt = ThinkDbBridge::name("accounts")->where("invoice_id", $old["id"])->where("delete_time", 0)
						->where(function (\think\db\Query $query) {
							$query->where("amount_in", "<>", 0)->whereOr("amount_out", "<>", 0);
						})->value("id");
					if (ThinkDbBridge::name("invoice_items")->where("invoice_id", $old["id"])->where("delete_time", 0)->count() !== 1
						|| $hasReceipt || bccomp((string) $old["credit"], "0", 2) !== 0
						|| bccomp($this->creditRefund($old["id"]), "0", 2) !== 0) {
						return ["status" => 400, "msg" => "请使用现有续费账单"];
					}
				}
				$product = ThinkDbBridge::name("products")->where("id", $host["productid"])->find();
				if (!$product) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$endTime = getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $nextTime, $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($endTime <= $nextTime) {
					return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
				}
				$cycles = config("coupon_cycle");
				$description = "续费账单 - " . $product["name"] . "(" . $host["domain"] . "),IP({$host["dedicatedip"]}),购买时长："
					. ($cycles[$billingcycle] ?? $billingcycle) . "(" . date("Y/m/d", $nextTime) . "-" . date("Y/m/d", $endTime) . ")";

				foreach ($unpaid as $old) {
					$deleted = ThinkDbBridge::name("invoices")->where("id", $old["id"])->where("status", "Unpaid")
						->where("payment_status", "<>", "Paid")->where("delete_time", 0)->delete();
					if ($deleted !== 1) {
						throw new \RuntimeException("Renewal invoice changed during replacement");
					}
					ThinkDbBridge::name("invoice_items")->where("invoice_id", $old["id"])->delete();
				}
				$time = time();
				$invoiceId = ThinkDbBridge::name("invoices")->insertGetId([
					"uid" => $host["uid"], "create_time" => $time, "due_time" => $nextTime, "paid_time" => 0,
					"subtotal" => $host["amount"], "credit" => 0, "total" => $host["amount"], "status" => "Unpaid",
					"payment" => $host["payment"], "type" => "renew", "is_cron" => $is_cron ? 1 : 0,
				]);
				$itemId = ThinkDbBridge::name("invoice_items")->insertGetId([
					"invoice_id" => $invoiceId, "uid" => $host["uid"], "type" => "renew", "rel_id" => $hostid,
					"description" => $description, "amount" => $host["amount"],
				]);
				ThinkDbBridge::name("renew_cycle")->insert([
					"uid" => $host["uid"], "type" => "normal", "new_cycle" => $billingcycle,
					"new_recurring_amount" => $host["amount"], "status" => "Pending", "paid" => "N",
					"create_time" => $time, "expire_time" => $nextTime, "relid" => $itemId,
				]);

				return ["status" => 200, "invoice_id" => $invoiceId, "host" => $host, "product_name" => $product["name"]];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "续费账单生成失败,回滚"];
		}
		if ($result["status"] !== 200) {
			return $result;
		}

		$invoiceId = $result["invoice_id"];
		$host = $result["host"];
		$description = "生成续费账单- Invoice ID:{$invoiceId} 金额:" . $host["amount"] . "成功";
		hook("renew_invoice_create", ["invoiceid" => $invoiceId, "hostid" => $hostid]);
		app(Email::class)->sendEmailBase($hostid, "产品到期续费提示(第一次)", "invoice", true);
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$sms = app(Sms::class);
		$messageType = $messageTypes["renew_product_reminder"];
		if ($client = check_type_is_use($messageType, $host["uid"], $sms)) {
			$params = ["product_name" => $result["product_name"], "hostname" => $host["domain"],
				"product_end_time" => date("Y-m-d H:i:s", $host["nextduedate"]), "product_mainip" => $host["dedicatedip"]];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $host["uid"]);
		}
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "invoice_id" => $invoiceId];
		if (!empty($pay)) {
			$payment = $this->useCreditPay($invoiceId);
			$description .= " -产品Host ID:{$hostid} 自动续费已开启 -账单Invoice ID:{$invoiceId}";
			$description .= $payment["status"] == 200 ? " 支付成功" : " 支付失败:" . $payment["msg"];
			$result = $payment + ["invoice_id" => $invoiceId];
		}
		active_log_final($description, $host["uid"]);
		return $result;
	}

	private function renewalInvoices(int $hostid): \App\Support\ThinkQueryBuilder
	{
		return ThinkDbBridge::name("invoices")->alias("i")->distinct(true)
			->join("invoice_items ii", "ii.invoice_id=i.id")->where("ii.rel_id", $hostid)
			->where("ii.type", "renew")->where("ii.delete_time", 0)
			->where("i.type", "renew")->where("i.delete_time", 0);
	}
	/**
	 * 作者: xujin
	 * 时间: 2021-01-12
	 * 生成信用额账单
	 * @param  int    $hostid hostid
	 * @param  int    $pay    是否直接余额支付
	 * @param  int    $is_cron    是否自动任务生成的续费账单:如果是自动任务生成，且未支付，那么就不会删除已存在的续费账单重新生成
	 * @return array
	 */
	public function createCreditLimit($uid, $pay = 0, $is_cron = false)
	{
		if (empty($uid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		try {
			$result = $this->persistCreditLimitInvoice($uid, false);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => "信用额账单生成失败,回滚"];
		}
		if ($result["status"] !== 200) {
			return $result;
		}

		$invoiceId = $result["invoice_id"];
		active_log_final("信用额账单生成成功", $uid);
		app(Email::class)->sendEmailBase($invoiceId, "信用额账单已生成", "invoice", true);
		$messageTypes = array_column(config("message_template_type"), "id", "name");
		$messageType = $messageTypes["credit_limit_invoice_notice"];
		$sms = app(Sms::class);
		if ($client = check_type_is_use($messageType, $uid, $sms)) {
			$suffix = ThinkDbBridge::name("currencies")->where("id", $client["currency"])->value("suffix");
			$params = ["invoiceid" => $invoiceId, "total" => $result["amount"] . $suffix];
			$sms->sendSms($messageType, $client["phone_code"] . $client["phonenumber"], $params, false, $uid);
		}
		$payment = $pay ? $this->useCreditPay($invoiceId) : ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
		return $payment + ["invoice_id" => $invoiceId];
	}

	public function createCreditLimitPrepayment(int $uid): array
	{
		try {
			$result = $this->persistCreditLimitInvoice($uid, true);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => lang("ADD FAIL")];
		}
		if ($result["status"] !== 200) {
			return $result;
		}
		return ["status" => 200, "msg" => lang("ADD SUCCESS"), "invoiceid" => $result["invoice_id"]];
	}

	private function persistCreditLimitInvoice(int $uid, bool $prepayment): array
	{
		$sourceIds = $this->creditLimitDebt($uid)->order("id")->column("id");
		return ThinkDbBridge::transaction(function () use ($uid, $prepayment, $sourceIds) {
			// Only lock debts from the captured set. Later payments belong to the next bill.
			$locked = $sourceIds ? ThinkDbBridge::name("invoices")->whereIn("id", $sourceIds)->order("id")->lock()->select()->toArray() : [];
			if ($prepayment) {
				$unpaid = ThinkDbBridge::name("invoices")->where("uid", $uid)->where("type", "credit_limit")
					->where("status", "Unpaid")->where("is_delete", 0)->where("delete_time", 0)->sum("total");
				if ($unpaid > 0) {
					return ["status" => 400, "msg" => "当前有未还款信用额账单，不可提前还款"];
				}
			}
			$noDebt = ["status" => 400, "msg" => $prepayment ? "当前没有欠款，不需要提前还款" : "生成信用额账单失败"];
			if (!$sourceIds || count($locked) !== count($sourceIds)) {
				return $noDebt;
			}
			$amount = "0.00";
			foreach ($locked as $debt) {
				if ((int) $debt["uid"] !== $uid || $debt["status"] !== "Paid" || (int) $debt["use_credit_limit"] !== 1
					|| $debt["invoice_id"] || $debt["delete_time"] || $debt["is_delete"]) {
					return $noDebt;
				}
				$amount = bcadd($amount, (string) $debt["total"], 2);
			}
			if ($prepayment && (bccomp($amount, "0", 2) <= 0 || bccomp($amount, "1000000", 2) > 0)) {
				return $noDebt;
			}
			$client = ThinkDbBridge::name("clients")->field("defaultgateway,bill_repayment_period")->where("id", $uid)->find();
			if (!$client) {
				return $noDebt;
			}
			$time = time();
			$data = ["uid" => $uid, "create_time" => $time, "due_time" => $time + (int) $client["bill_repayment_period"] * 86400,
				"paid_time" => 0, "subtotal" => $amount, "credit" => 0, "total" => $amount, "status" => "Unpaid",
				"payment" => $client["defaultgateway"], "type" => "credit_limit"];
			$item = ["uid" => $uid, "type" => "credit_limit", "rel_id" => 0, "description" => "信用额账单", "amount" => $amount];
			if ($prepayment) {
				$data += ["notes" => "信用额提前还款", "url" => "credit", "credit_limit_prepayment" => 1,
					"credit_limit_prepayment_invoices" => json_encode($sourceIds, JSON_THROW_ON_ERROR)];
				$item["description"] = "信用额提前还款";
				$item["due_time"] = strtotime("+365 day", $time);
			} else {
				$data["is_cron"] = 1;
			}
			$invoiceId = ThinkDbBridge::name("invoices")->insertGetId($data);
			ThinkDbBridge::name("invoice_items")->insert($item + ["invoice_id" => $invoiceId]);
			if ($this->creditLimitDebt($uid)->whereIn("id", $sourceIds)->update(["invoice_id" => $invoiceId]) !== count($sourceIds)) {
				throw new \RuntimeException("Credit debts changed before billing");
			}
			return ["status" => 200, "invoice_id" => $invoiceId, "amount" => $amount];
		});
	}

	private function creditLimitDebt(int $uid): \App\Support\ThinkQueryBuilder
	{
		return ThinkDbBridge::name("invoices")->where("uid", $uid)->where("status", "Paid")
			->where("use_credit_limit", 1)->where("invoice_id", 0)->where("delete_time", 0)->where("is_delete", 0);
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-12
	 * 使用余额支付续费账单
	 * @param  int 	  $invoice_id  账单id
	 * @return [type] [description]
	 */
	public function useCreditPay($invoice_id)
	{
		try {
			$payment = ThinkDbBridge::transaction(function () use ($invoice_id) {
				$invoice = ThinkDbBridge::name("invoices")->where("id", $invoice_id)->lock()->find();
				$invalid = ["status" => 400, "msg" => lang("ID_ERROR")];
				if (!$invoice || $invoice["type"] !== "renew" || $invoice["status"] !== "Unpaid"
					|| $invoice["payment_status"] === "Paid" || $invoice["delete_time"] || $invoice["is_delete"]
                    || app(InvoiceCombination::class)->isReserved($invoice)) {
					return $invalid;
				}
				$uid = $invoice["uid"];
				$items = ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoice_id)
					->where("delete_time", 0)->limit(2)->select()->toArray();
				if (count($items) !== 1 || $items[0]["type"] !== "renew" || $items[0]["uid"] != $uid) {
					return $invalid;
				}
				$item = $items[0];
				$hostId = $item["rel_id"];
				$host = ThinkDbBridge::name("host")->where("id", $hostId)->where("uid", $uid)->lock()->find();
				$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $item["id"])->where("delete_time", 0)->find();
				if (!$host || !$cycle || $cycle["paid"] !== "N" || $cycle["status"] !== "Pending"
					|| (int) $host["nextduedate"] !== (int) $cycle["expire_time"] || !$host["nextduedate"]
					|| !in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
					return $invalid;
				}
				$product = ThinkDbBridge::name("products")->where("id", $host["productid"])->find();
				$billingcycle = $cycle["new_cycle"];
				if (!$product || $host["billingcycle"] !== $billingcycle || in_array($billingcycle, ["free", "onetime", "ontrial"], true)) {
					return $invalid;
				}
				$payType = json_decode((string) $product["pay_type"], true) ?? [];
				$nextDue = getNextTime($billingcycle, $payType["pay_" . $billingcycle . "_cycle"] ?? 0, $host["nextduedate"], $payType["pay_ontrial_cycle_type"] ?? "day");
				if ($nextDue <= $host["nextduedate"]) {
					return $invalid;
				}

				$netGateway = ThinkDbBridge::name("accounts")->where("invoice_id", $invoice_id)->where("delete_time", 0)
					->fieldRaw("COALESCE(SUM(amount_in - amount_out), 0) AS net")->find();
				$debited = (string) $invoice["credit"];
				$charge = bcsub(bcsub((string) $invoice["subtotal"], $debited, 2), (string) $netGateway["net"], 2);
				if (bccomp($charge, "0", 2) < 0) {
					return $invalid;
				}
				if (bccomp($charge, "0", 2) > 0) {
					$charged = ThinkDbBridge::name("clients")->where("id", $uid)->where("credit", ">=", $charge)->setDec("credit", $charge);
					if ($charged !== 1) {
						return ["status" => 400, "msg" => lang("INSUFFICIENT_PAYMENT_BALANCE")];
					}
					if (!credit_log(["uid" => $uid, "desc" => "Credit Applied to Renew Invoice #" . $invoice_id,
						"amount" => $charge, "relid" => $invoice_id])) {
						throw new \RuntimeException("Renewal credit ledger insert failed");
					}
				}
				$time = time();
				$updated = ThinkDbBridge::name("invoices")->where("id", $invoice_id)->where("status", "Unpaid")
					->where("payment_status", "<>", "Paid")->where("delete_time", 0)->update([
						"paid_time" => $time, "update_time" => $time, "status" => "Paid", "payment_status" => "Paid",
						"credit" => bcadd($debited, $charge, 2), "total" => "0.00",
					]);
				$cyclePaid = ThinkDbBridge::name("renew_cycle")->where("id", $cycle["id"])->where("paid", "N")->update(["paid" => "Y"]);
				$renewed = ThinkDbBridge::name("host")->where("id", $hostId)->where("nextduedate", $host["nextduedate"])
					->update(["nextduedate" => $nextDue, "nextinvoicedate" => $nextDue]);
				if ($updated !== 1 || $cyclePaid !== 1 || $renewed !== 1) {
					throw new \RuntimeException("Renewal payment changed before settlement");
				}
				return ["status" => 200, "host" => $host, "product" => $product];
			});
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 400, "msg" => lang("PAY_USE_CREDIT_ERROR")];
		}
		if ($payment["status"] !== 200) {
			return $payment;
		}

		$host = HostUpstreamBinding::apply($payment["host"], $payment["product"]);
		$hostId = $host["id"];
		hook("invoice_paid", ["invoiceid" => $invoice_id]);
		$isZjmf = in_array($host["api_type"], ["zjmf_api", "resource"], true);
		if ($isZjmf && (int) $host["dcimid"] > 0) {
			$call = $host["api_type"] === "resource"
				? static fn ($path, $data) => HostUpstreamBinding::resourceCall($host, $path, $data)
				: static fn ($path, $data) => zjmfCurl($host["zjmf_api_id"], $path, $data);
			$upstream = $call("/host/renew", ["hostid" => $host["dcimid"], "billingcycles" => $host["billingcycle"]]);
			if (($upstream["status"] ?? null) == 200 && !empty($upstream["data"]["invoiceid"])) {
				$call("/apply_credit", ["invoiceid" => $upstream["data"]["invoiceid"], "use_credit" => 1]);
			}
		}
		if ($host["domainstatus"] === "Suspended" && getConfig("cron_host_unsuspend")) {
			$hostLogic = app(Host::class);
			$hostLogic->is_admin = $this->is_admin;
			$send = getConfig("cron_host_unsuspend_send");
			$result = $hostLogic->unsuspend($hostId, $send);
			$success = $result["status"] == 200;
			(new RunMap())->saveMap([
				"host_id" => $hostId, "active_type_param" => [$hostId, $send, "", 0],
				"description" => " 余额支付续费账单 - 解除暂停 Host ID:{$hostId}的产品" . ($success ? "成功" : "失败：" . $result["msg"]),
			], $success ? 1 : 0, $isZjmf ? 400 : 300, 3);
			return ["status" => $success ? 200 : 400, "msg" => $result["msg"]];
		}
		return ["status" => 200, "msg" => lang("PAY_USE_CREDIT_SUCCESS")];
	}
	/**
	 * 作者: wyh
	 * 时间: 2020-05-30
	 * 账单支付成功后处理动作
	 * @param  int 	  $invoice_id  账单id
	 * @param  int 	  $email  发送账单支付邮件，默认发送
	 * @return 
	 */
	public function processPaidInvoice($invoiceid, $email = true)
	{
		session_write_close();
		if (configuration("shd_process_paid_invoice")) {
			$dispatches = app(PaidInvoiceDispatches::class);
			$dispatchId = $dispatches->record((int) $invoiceid, (bool) $email, (bool) $this->is_admin);
			if ($dispatchId === null) {
				return false;
			}
			DB::afterCommit(static fn () => $dispatches->publish($dispatchId));
			return true;
		}
		return $this->processPaidInvoiceFinal($invoiceid, $email);
	}

	public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
	{
		if (configuration("shd_process_paid_invoice")) {
			app(PaidInvoiceDispatches::class)->record((int) $invoiceid, (bool) $email, (bool) $this->is_admin);
		}
	}

	public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null)
	{
		$query = ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("delete_time", 0);
		if ($expectedPaidTime !== null) {
			$query->where("paid_time", $expectedPaidTime);
		}
		$invoice_data = $query->find();
		if (!$invoice_data || $invoice_data["status"] !== "Paid") {
			return false;
		}
		dcim_callback($invoiceid);
		$invoiceid = \intval($invoice_data["id"]);
		$uid = $invoice_data["uid"];
		$invoice_num = $invoice_data["invoice_num"];
		$udata = [];
		if (!$invoice_num) {
			$invoice_num = date("Ymd") . $uid . mt_rand(100000, 999999);
			$udata["invoice_num"] = $invoice_num;
		}
		$udata["is_delete"] = 0;
		\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->update($udata);
		hook("invoice_paid_before_email", ["invoiceid" => $invoiceid]);
		$invoice_item_data = ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("delete_time", 0)->order("id")->select()->toArray();
        if ($invoice_data["type"] === "combine") {
            foreach (app(InvoiceCombination::class)->paidChildren($invoice_data, $this) as $childId) {
                $this->processPaidInvoice($childId, $email);
            }
        }
		$rechargeOccurrences = [];
		$curl_multi_data = [];
		foreach ($invoice_item_data as $key => $val) {
			$item_id = $val["id"];
			$uid = $val["uid"];
			$type = $val["type"];
			$relid = $val["rel_id"];
			$amount = $val["amount"];
			if ($type == "host") {
				$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.orderid,o.amount,a.productid,a.domainstatus,a.nextduedate,a.regdate,b.welcome_email,b.type,c.email,a.billingcycle,b.pay_type,b.api_type")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->join("orders o", "a.orderid=o.id")->where("a.id", $relid)->find();
				if (!empty($host)) {
					$host = HostUpstreamBinding::apply($host);
					$pay_type = json_decode($host["pay_type"], true);
					if ($host["billingcycle"] == "onetime" || $host["billingcycle"] == "free") {
						\App\Support\ThinkDbBridge::name("host")->where("id", $host["id"])->update(["nextduedate" => 0, "nextinvoicedate" => 0, "regdate" => time()]);
					} else {
						$nextduedate = getNextTime($host["billingcycle"], $pay_type["pay_" . $host["billingcycle"] . "_cycle"], time(), $pay_type["pay_ontrial_cycle_type"] ?: "day");
						\App\Support\ThinkDbBridge::name("host")->where("id", $host["id"])->update(["nextduedate" => $nextduedate, "nextinvoicedate" => $nextduedate, "regdate" => time()]);
					}
				}
				$arr_admin = ["relid" => $val["rel_id"], "name" => "【管理员】订单支付完成提示", "type" => "invoice", "sync" => true, "admin" => true, "ip" => get_client_ip6()];
				if (configuration("shd_allow_email_send_queue")) {
					SendMailJob::dispatch($arr_admin);
				} else {
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin];
				}
				$admin = getReceiveAdmin();
				foreach ($admin as $key => $value) {
					$arr_admin1 = ["relid" => $val["rel_id"], "name" => "【管理员】订单支付完成提示", "type" => "invoice", "sync" => true, "admin" => true, "adminid" => $value["id"], "ip" => get_client_ip6()];
					if (configuration("shd_allow_email_send_queue")) {
						SendMailJob::dispatch($arr_admin1);
					} else {
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin1];
					}
				}
				$arr_client = ["relid" => $val["rel_id"], "name" => "付款成功提醒", "type" => "invoice", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
				if ($email) {
					if (configuration("shd_allow_email_send_queue")) {
						SendMailJob::dispatch($arr_client);
					} else {
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_client];
					}
				}
				$message_template_type = array_column(config("message_template_type"), "id", "name");
				$sms = new Sms();
				$client = check_type_is_use($message_template_type[strtolower("Invoice_Payment_Confirmation")], $host["uid"], $sms);
				if ($client && empty($client["send_close"])) {
					$params = ["order_id" => $host["orderid"], "order_total_fee" => $host["amount"]];
					$arr_sms = ["name" => $message_template_type[strtolower("Invoice_Payment_Confirmation")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $host["uid"], "delay_time" => 0, "is_market" => false];
					if (configuration("shd_allow_sms_send_queue")) {
						$notification = $arr_sms;
						unset($notification["name"], $notification["params"]);
						SendSmsJob::dispatch($notification + ["type" => $arr_sms["name"], "param" => $params]);
					} else {
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr_sms];
					}
				}
				$productid = \App\Support\ThinkDbBridge::name("host")->where("id", $relid)->value("productid");
				if (get_product_condition($productid) == "payment") {
					if (configuration("shd_allow_auto_create_queue")) {
						\app\queue\job\AutoCreate::push(["hid" => $relid, "is_admin" => $this->is_admin, "ip" => get_client_ip6()]);
					} else {
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async_create", "data" => ["hid" => $relid, "is_admin" => $this->is_admin, "ip" => get_client_ip6()]];
					}
				}
				if ($host["domainstatus"] == "Suspended") {
					$Host = new Host();
					$result = $Host->unsuspend($relid, 1);
					$logic_run_map = new RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $relid;
					$data_i["active_type_param"] = [$relid, 1, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 合并账单支付成功 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 300, 3);
						}
					} else {
						$data_i["description"] = " 合并账单支付成功 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 300, 3);
						}
					}
				}
			} elseif ($type == "renew") {
				$Renew = new Renew();
				$Renew->is_admin = $this->is_admin;
				$Renew->renewHandle($item_id);
			} elseif ($type == "recharge") {
				$rechargeKey = $uid . ':' . $amount;
				$rechargeOccurrences[$rechargeKey] = ($rechargeOccurrences[$rechargeKey] ?? 0) + 1;
				$this->postRecharge($invoiceid, $uid, $amount, $invoice_data["notes"], $rechargeOccurrences[$rechargeKey]);
			} elseif ($type == "upgrade") {
				$upgrade_logic = new Upgrade();
				$upgrade_logic->doUpgrade($relid);
			} elseif ($type == "credit_limit") {
				if ($invoice_data["credit_limit_prepayment"] == 1) {
					$sourceIds = json_decode((string) $invoice_data["credit_limit_prepayment_invoices"], true);
					if (is_array($sourceIds)) {
						$sourceIds = array_filter($sourceIds, static fn ($id) => is_int($id) || (is_string($id) && ctype_digit($id)));
						$this->creditLimitDebt((int) $invoice_data["uid"])->whereIn("id", $sourceIds)->where("id", "<>", $invoiceid)
							->update(["invoice_id" => $invoiceid]);
					}
				}
				$cli = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
				$host = \App\Support\ThinkDbBridge::name("host")->alias("b")->field("b.id,b.uid,b.domain,b.nextinvoicedate,e.name")->leftJoin("orders c", "c.id = b.orderid")->leftJoin("invoices d", "d.id=c.invoiceid")->leftJoin("products e", "e.id = b.productid")->where("b.domainstatus", "Suspended")->where("d.invoice_id", $invoice_data["id"])->select()->toArray();
				foreach ($host as $hv) {
					$Host = new Host();
					$result = $Host->unsuspend($hv["id"], 1);
					$logic_run_map = new RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $relid;
					$data_i["active_type_param"] = [$relid, 1, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 账单支付成功 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 300, 3);
						}
					} else {
						$data_i["description"] = " 账单支付成功 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 300, 3);
						}
					}
				}
			} elseif ($type == "voucher") {
				\App\Support\ThinkDbBridge::name("voucher")->where("id", $relid)->update(["status" => "Pending", "update_time" => time()]);
			} elseif ($type == "contract") {
				\App\Support\ThinkDbBridge::name("contract_pdf")->where("id", $relid)->update(["status" => 3]);
			} elseif ($type == "user_grade") {
				\App\Support\ThinkDbBridge::name("agent")->where("uid", $uid)->update(["user_grade" => $relid]);
			}
		}
		if ($curl_multi_data) {
			asyncCurlMulti($curl_multi_data);
		}
		hook("invoice_paid", ["invoiceid" => $invoiceid]);
		return true;
	}

	private function postRecharge(int $invoiceId, int $uid, string $amount, ?string $notes, int $occurrence): void
	{
		if (bccomp($amount, "0", 2) <= 0) {
			return;
		}
		ThinkDbBridge::transaction(function () use ($invoiceId, $uid, $amount, $notes, $occurrence) {
			$invoice = ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lock()->find();
			if (!$invoice || $invoice["status"] !== "Paid") {
				return;
			}
			$description = "Add Funds Invoice #" . $invoiceId;
			// Count matching ledger rows to retain the meaning of historical credits and identical items.
			$posted = ThinkDbBridge::name("credit")->where("uid", $uid)->where("relid", $invoiceId)
				->where("description", $description)->where("amount", $amount)->count();
			if ($posted >= $occurrence) {
				return;
			}
			if (ThinkDbBridge::name("clients")->where("id", $uid)->setInc("credit", $amount) !== 1) {
				throw new \RuntimeException("Recharge customer not found");
			}
			credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId, "notes" => $notes]);
		});
	}
	public function cancelInvoices($hid)
	{
		$Ins = ThinkDbBridge::name("invoices")->alias("a")->distinct(true)->field("a.id")
			->join("invoice_items b", "a.id=b.invoice_id")->where("b.rel_id", $hid)->whereIn("b.type", ["host", "renew"])
			->where("a.status", "Unpaid")->where("a.delete_time", 0)->where("b.delete_time", 0)->select()->toArray();
		$ids = array_column($Ins, "id");
        ThinkDbBridge::transaction(function () use ($ids): void {
            $open = ThinkDbBridge::name("invoices")->whereIn("id", $ids)->where("status", "Unpaid")
                ->where("payment_status", "<>", "Paid")->where("delete_time", 0);
            foreach ((clone $open)->order("id")->lock()->select() as $invoice) {
                if (!app(InvoiceCombination::class)->isReserved($invoice)) {
                    (clone $open)->where("id", $invoice["id"])->update(["status" => "Cancelled", "update_time" => time()]);
                }
            }
        });
		return true;
	}
	public function refundAndApply($invoiceid)
	{
		$total = 0;
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->where("invoice_id", $invoiceid)->where("delete_time", 0)->select()->toArray();
		foreach ($accounts as $v1) {
			$total += $v1["amount_in"];
			$total -= $v1["amount_out"];
		}
		$credit = $this->creditRefund($invoiceid);
		return bcadd($total, $credit, 2);
	}
	public function creditRefund($invoiceid)
	{
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->find();
		$apply = \App\Support\ThinkDbBridge::name("credit")->where("description", "like", "%Credit Applied to Invoice #%")->where("relid", $invoiceid)->sum("amount");
		$renew_apply = 0;
		if ($invoice["type"] == "renew") {
			$renew_apply = \App\Support\ThinkDbBridge::name("credit")->where("description", "Credit Applied to Renew Invoice #{$invoiceid}")->sum("amount");
		}
		$remove = \App\Support\ThinkDbBridge::name("credit")->where("description", "like", "%Credit Removed from Invoice #%")->where("relid", $invoiceid)->sum("amount");
		return bcadd((string) $apply, bcadd((string) $renew_apply, (string) $remove, 2), 2);
	}
	public function productDivertCancelInvoices($hostid)
	{
		$renew_logic = new Renew();
		$renew_logic->deleteRenewInvoice($hostid);
		$upgrade_logic = new Upgrade();
		$upgrade_logic->deleteUpgradeInvoices($hostid);
		$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("c.id as invoice_id")->leftJoin("orders b", "a.orderid = b.id")->leftJoin("invoices c", "b.invoiceid = c.id")->where("a.id", $hostid)->where("c.status", "Unpaid")->where("c.type", "<>", "credit_limit")->select()->toArray();
		$invoice_ids = array_column($hosts, "invoice_id");
		\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->useSoftDelete("delete_time", time())->delete();
		return true;
	}
}
