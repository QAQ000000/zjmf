<?php

namespace App\Services\Renewals;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Menu;
use App\Services\Logic\Host;
use App\Services\Logic\Renew;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class BatchRenewal
{
    public function __construct(private readonly RenewalContext $context) {}

	public function batchRenew($hids, $billingcycles, ?RenewalPromotion $promotion = null)
	{
		if (empty($hids)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($billingcycles) || !is_array($billingcycles)) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$amount_custom = [];
		if ($this->context->renewal->is_admin && !empty($this->context->parameters()) && is_array($this->context->parameters())) {
			$amount_custom = $this->context->parameters();
		}
		$uid = intval($this->context->renewal->uid ?: request()->attributes->get('uid'));
		$hids = array_values(array_unique(array_filter(array_map("intval", (array) $hids), function ($hid) {
			return $hid > 0;
		})));
		if ($uid <= 0 || empty($hids)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		foreach ($hids as $hid) {
			if (!Renew::isBatchRenewalCycle($billingcycles[$hid] ?? null)) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
		}
		try {
			$owners = DB::table("host")->whereIn("id", $hids)->pluck("uid");
			if ($owners->count() !== count($hids)) {
				throw new \DomainException(lang("ID_ERROR"));
			}
			foreach ($owners as $owner) {
				if ((!$this->context->renewal->is_admin || $this->context->renewal->uid) && (int) $owner !== $uid) {
					throw new \DomainException("非法操作");
				}
			}
			$expectedInvoices = RenewalInvoiceReplacement::latestRenewalInvoices($uid, $hids);
			$res = DB::transaction(fn () => $this->persistBatchRenewal($uid, $hids, $billingcycles, $amount_custom, $expectedInvoices, $promotion), 3);
		} catch (\Throwable $e) {
			return (new RenewalInvoiceReplacement($this->context))->replacementError($e);
		}
		$invoice_id = $res["data"]["invoice_id"];
		app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $invoice_id);
		DB::afterCommit(function () use ($hids, $uid, $invoice_id): void {
			foreach ($hids as $hid) {
				try {
					$this->context->renewal->deleteHostUnpaidUpgradeInvoice($hid);
					$description = $invoice_id
						? sprintf(" 生成续费账单成功 - User ID:%s - Host ID:%s - Invoice ID:%s ", $uid, $hid, $invoice_id)
						: sprintf(" 续费成功 - User ID:%s - Host ID:%s ", $uid, $hid);
					$this->context->active_log_final($description, $uid, 2, $hid);
				} catch (\Throwable $e) {
					report($e);
				}
			}
		});
		return $res;
	}
	public function persistBatchRenewal(int $uid, array $hids, array $billingcycles, array $amount_custom, array $expectedInvoices, ?RenewalPromotion $promotion = null): array
	{
		$client = DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["defaultgateway"]);
		if (!$client) {
			throw new \DomainException(lang("ID_ERROR"));
		}
        $promotion?->lockHosts($uid, $hids);
		$payment = $client->defaultgateway;
		if (!$payment) {
			$payment_name_list = array_column($this->context->gateway_list("gateways"), "name");
			$payment = $payment_name_list[0] ?? "";
		}
		$lines = $invoice_items1 = $invoice_items_data = $renew_items_data = $discountedHosts = $dueDates = [];
		$total = 0;
		foreach ($hids as $hid) {
			$billingcycle = $billingcycles[$hid];
			$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,p.pay_type,i.status,h.flag")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("orders o", "h.orderid = o.id")->leftJoin("invoices i", "o.invoiceid = i.id")->where("h.id", $hid)->where("i.delete_time", 0)->where("o.delete_time", 0)->find();
			if (!$host_data) {
				$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,p.pay_type,h.flag")->alias("h")->leftJoin("products p", "p.id=h.productid")->where("h.id", $hid)->find();
			}
			if (!$host_data) {
				throw new \DomainException(lang("ID_ERROR"));
			}
			if ((!$this->context->renewal->is_admin || $this->context->renewal->uid) && (int) $host_data["uid"] !== $uid) {
				throw new \DomainException("非法操作");
			}
			if (($host_data["status"] ?? null) === "Unpaid") {
				throw new \DomainException("产品{$hid}未支付，生成续费账单失败");
			}
			$host_data = HostUpstreamBinding::apply($host_data);
			$currency_id = $this->context->getUserCurrency($uid)["id"] ?? null;
			$pid = $host_data["productid"];
			$changedCycle = $billingcycle !== $host_data["billingcycle"];
			if ($changedCycle && (!$currency_id || !(new \app\common\model\ProductModel())->checkProductPrice($pid, $billingcycle, $currency_id))) {
				throw new \DomainException(lang("CYCLE_ERROR"));
			}
			$customAmount = Renew::customAmount($amount_custom, $hid);
            $price = (new RenewalQuote($this->context))->manualPrice($host_data, $billingcycle, $customAmount);
            $amount = $price['price_cycle'];
            $userdiscount = $price['price_sale_cycle'];
            if ($userdiscount > 0) {
                $invoice_items1[] = ['uid' => $uid, 'type' => 'discount', 'rel_id' => $hid, 'description' => '客戶折扣', 'amount' => '-'.$userdiscount];
            }
			$amount = $amount < 0 ? 0 : $amount;
			$pay_method = $host_data["pay_method"];
			$domainstatus = $host_data["domainstatus"];
			$create_time = $this->context->time();
			$expire_time = $host_data["nextduedate"];
			$dueDates[$hid] = (int) $expire_time;
			if (!in_array($domainstatus, ["Active", "Suspended"])) {
				throw new \DomainException(lang("产品状态必须是已激活或已暂停"));
			}
			if (!in_array($billingcycle, ["free", "ontrial"], true) && $pay_method === "prepayment") {
                $lines[$hid] = ['amount' => $amount, 'billingcycle' => $billingcycle] + $host_data;
				$total = bcadd($total, $amount, 2);
				$renewal_end = $this->context->renewal->renewalEndTime($host_data, $billingcycle);
				if ($renewal_end === null) {
					throw new \DomainException(lang("CYCLE_ERROR"));
				}
				$start_time = $this->context->date("Y/m/d H", $host_data["nextduedate"]);
				$end_time = $this->context->date("Y/m/d H", $renewal_end);
				$invoice_items = ["uid" => $uid, "type" => "renew", "rel_id" => $hid, "description" => "续费账单 - " . $host_data["productname"] . "(" . $host_data["domain"] . "),IP({$host_data["dedicatedip"]}),购买时长：" . config("coupon_cycle")[$billingcycle] . "(" . $start_time . "-" . $end_time . ")", "amount" => bcadd($amount, $userdiscount, 2)];
				$invoice_items_data[] = $invoice_items;
				$renew_items = ["uid" => $uid, "type" => "normal", "new_cycle" => $billingcycle, "new_recurring_amount" => $amount, "status" => "Pending", "paid" => "N", "create_time" => $create_time, "expire_time" => $expire_time, "hid" => $hid];
				$renew_items_data[] = $renew_items;
			} else {
				throw new \DomainException("产品{$hid}不满足续费条件");
			}
			if ($this->context->getSaleProductUser($pid, $uid)) {
				$discountedHosts[] = $hid;
			}
		}
		$menu = new Menu();
		if (count($hids) > 1) {
			$fpid = \App\Support\ThinkDbBridge::name("host")->where("id", $hids[0])->value("productid");
			$url = $menu->proGetNavId(intval($fpid))["url"] ?? "";
		} else {
			if (count($hids) == 1) {
				$url = "servicedetail?id=" . $hids[0];
			}
		}
		$insert_invoices = ["uid" => $uid, "create_time" => $create_time, "due_time" => $expire_time, "paid_time" => 0, "subtotal" => $total, "credit" => 0, "total" => $total, "status" => "Unpaid", "type" => "renew", "payment" => $payment, "url" => $url];
        $promotion?->apply($uid, $lines, $expectedInvoices, $insert_invoices, $invoice_items1);
        $total = $insert_invoices['total'];
		$amount_old = (new RenewalInvoiceReplacement($this->context))->removeReplaceableRenewalInvoices($uid, $expectedInvoices, $dueDates);
		if ($discountedHosts) {
			DB::table("host")->whereIn("id", $discountedHosts)->where("flag", "<>", 1)->update(["flag" => 1]);
		}
		if ($total > 0) {
			$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($insert_invoices);
            RenewalPromotion::link($insert_invoices, $invoice_id);
			if (!empty($invoice_items1)) {
				foreach ($invoice_items1 as $k => $v) {
					$invoice_items1[$k]["invoice_id"] = $invoice_id;
					\App\Support\ThinkDbBridge::name("invoice_items")->insert($invoice_items1[$k]);
				}
			}
			foreach ($invoice_items_data as $k => $v) {
				$v["invoice_id"] = $invoice_id;
				$invoice_items_id = \App\Support\ThinkDbBridge::name("invoice_items")->insertGetId($v);
				$renew_items_data[$k]["relid"] = $invoice_items_id;
				unset($renew_items_data[$k]["hid"]);
			}
			\App\Support\ThinkDbBridge::name("renew_cycle")->insertAll($renew_items_data);
			if ((new RenewalInvoiceReplacement($this->context))->applyReplacementPayment($invoice_id, $uid, $amount_old, (string) $total)) {
				return ["status" => 1001, "msg" => lang("续费成功"), "data" => ["invoice_id" => $invoice_id]];
			}
			return ["status" => 200, "msg" => "生成续费账单成功", "data" => ["invoice_id" => $invoice_id]];
		}
		foreach ($renew_items_data as $v) {
			if (!$this->context->renewHandleIn($v["new_cycle"], $v["hid"])) {
				throw new \DomainException("产品状态必须是已激活或已暂停");
			}
		}
		(new RenewalInvoiceReplacement($this->context))->refundReplacementPayment($uid, 0, $amount_old, "已支付金额退款至余额");
		return ["status" => 1001, "msg" => "续费成功", "data" => ["invoice_id" => 0]];
	}
}
