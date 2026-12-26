<?php

namespace App\Services\Renewals;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Host;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class SingleRenewal
{
    public function __construct(private readonly RenewalContext $context) {}

	public function renew($hid, $billingcycle, ?RenewalPromotion $promotion = null)
	{
		if ((!is_int($hid) && !is_string($hid)) || !ctype_digit((string) $hid) || intval($hid) <= 0) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!is_string($billingcycle) || !isset(config("billing_cycle", [])[$billingcycle])) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hid = (int) $hid;
		$uid = (int) DB::table("host")->where("id", $hid)->value("uid");
		if (!$uid) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ((!$this->context->renewal->is_admin && $uid !== (int) request()->attributes->get('uid')) || ($this->context->renewal->is_admin && $this->context->renewal->uid && $uid !== (int) $this->context->renewal->uid)) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		try {
			$expectedInvoices = RenewalInvoiceReplacement::latestRenewalInvoices($uid, [$hid]);
			return DB::transaction(fn () => $this->persistSingleRenewal($uid, $hid, $billingcycle, $expectedInvoices, $promotion), 3);
		} catch (\Throwable $e) {
			return (new RenewalInvoiceReplacement($this->context))->replacementError($e);
		}
	}
	public function persistSingleRenewal(int $uid, int $hid, string $billingcycle, array $expectedInvoices, ?RenewalPromotion $promotion = null): array
	{
		if (!DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["id"])) {
			throw new \DomainException(lang("ID_ERROR"));
		}
        $promotion?->lockHosts($uid, [$hid]);
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,
            h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,
            p.pay_type,i.status,h.flag,p.api_type,p.upstream_price_value")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("orders o", "h.orderid = o.id")->leftJoin("invoices i", "o.invoiceid = i.id")->where("h.id", $hid)->where("i.delete_time", 0)->where("o.delete_time", 0)->find();
		if (empty($host_data)) {
			$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,
                h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,
                p.pay_type,h.flag,p.api_type,p.upstream_price_value")->alias("h")->leftJoin("products p", "p.id=h.productid")->where("h.id", $hid)->find();
		}
		if (empty($host_data)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ((int) $host_data["uid"] !== $uid) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		$host_data = HostUpstreamBinding::apply($host_data);
		if (isset($host_data["status"]) && $host_data["status"] == "Unpaid") {
			return ["status" => 400, "msg" => lang("产品未支付，生成续费账单失败")];
		}
		if ($host_data["billingcycle"] == "ontrial" && $billingcycle == "ontrial") {
			return ["status" => 400, "msg" => lang("续费周期无效")];
		}
		$currency_id = $this->context->getUserCurrency($uid)["id"] ?? null;
		$pid = $host_data["productid"];
		$changedCycle = $billingcycle !== $host_data["billingcycle"];
		if ($changedCycle && (!$currency_id || !(new \app\common\model\ProductModel())->checkProductPrice($pid, $billingcycle, $currency_id))) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
        $price = (new RenewalQuote($this->context))->manualPrice($host_data, $billingcycle);
        $amount = $price['price_cycle'];
        $userdiscount = $price['price_sale_cycle'];
        $discounts = [];
        if ($userdiscount > 0) {
            $discounts[] = ['uid' => $uid, 'type' => 'discount', 'description' => '客戶折扣', 'amount' => '-'.$userdiscount, 'rel_id' => $hid];
        }
		$amount = $amount < 0 ? 0 : $amount;
		$domainstatus = $host_data["domainstatus"];
		$create_time = $this->context->time();
		$expire_time = $host_data["nextduedate"];
		$billing_cycle = config("coupon_cycle");
		if (!in_array($domainstatus, ["Active", "Suspended"])) {
			return ["status" => 400, "msg" => lang("产品状态必须是已激活或已暂停")];
		}
		if ($amount >= 0 && !in_array($billingcycle, ["free", "ontrial"]) && $host_data["pay_method"] == "prepayment") {
			$renewal_end = $this->context->renewal->renewalEndTime($host_data, $billingcycle);
			if ($renewal_end === null) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$start_time = $this->context->date("Y/m/d H", $host_data["nextduedate"]);
			$end_time = $this->context->date("Y/m/d H", $renewal_end);
			$invoice_items = ["uid" => $uid, "type" => "renew", "rel_id" => $hid, "description" => "续费账单 - " . $host_data["productname"] . "(" . $host_data["domain"] . "),IP({$host_data["dedicatedip"]}),购买时长：" . $billing_cycle[$billingcycle] . "(" . $start_time . "-" . $end_time . ")", "amount" => bcadd($amount, $userdiscount, 2)];
			$renew_items = ["uid" => $uid, "type" => "normal", "new_cycle" => $billingcycle, "new_recurring_amount" => $amount, "status" => "Pending", "paid" => "N", "create_time" => $create_time, "expire_time" => $expire_time];
			$insert_invoices = ["uid" => $uid, "create_time" => $create_time, "due_time" => $expire_time, "paid_time" => 0, "subtotal" => $amount, "credit" => 0, "total" => $amount, "status" => "Unpaid", "type" => "renew", "payment" => $host_data["payment"], "url" => "servicedetail?id=" . $hid];
			if ($host_data["api_type"] == "resource") {
				$price_type = \App\Support\ThinkDbBridge::name("res_products")->where("productid", $host_data["productid"])->value("price_type");
				if ($price_type == "handling") {
					$insert_invoices["handling"] = floatval($this->context->configuration("shd_resource_handling_model"));
				}
			}
            $line = ['amount' => $amount, 'billingcycle' => $billingcycle] + $host_data;
            $promotion?->apply($uid, [$hid => $line], $expectedInvoices, $insert_invoices, $discounts);
            $amount = $insert_invoices['total'];
			$amount_old = (new RenewalInvoiceReplacement($this->context))->removeReplaceableRenewalInvoices($uid, $expectedInvoices, [$hid => (int) $expire_time]);
			if ($amount <= 0) {
				if (!$this->context->renewHandleIn($billingcycle, $hid)) {
					throw new \DomainException(lang("产品状态必须是已激活或已暂停"));
				}
				(new RenewalInvoiceReplacement($this->context))->refundReplacementPayment($uid, 0, $amount_old, "已支付金额退款至余额");
				return ["status" => 200, "msg" => "续费成功"];
			}
			if ($this->context->getSaleProductUser($pid, $uid)) {
				DB::table("host")->where("id", $hid)->where("flag", "<>", 1)->update(["flag" => 1]);
			}
			$invoice_id = ThinkDbBridge::name("invoices")->insertGetId($insert_invoices);
			$invoice_items_id = ThinkDbBridge::name("invoice_items")->insertGetId($invoice_items + ["invoice_id" => $invoice_id]);
            RenewalPromotion::link($insert_invoices, $invoice_id);
            foreach ($discounts as $discount) {
                ThinkDbBridge::name('invoice_items')->insert($discount + ['invoice_id' => $invoice_id]);
            }
			ThinkDbBridge::name("renew_cycle")->insert($renew_items + ["relid" => $invoice_items_id]);
			if ($amount_old === null) {
				$this->context->renewal->deleteHostUnpaidUpgradeInvoice($hid);
			}
			$paid = (new RenewalInvoiceReplacement($this->context))->applyReplacementPayment($invoice_id, $uid, $amount_old, (string) $amount);
			app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $invoice_id);
			$context = $this->context;
			DB::afterCommit(static function () use ($uid, $hid, $invoice_id, $context): void {
				try {
					$context->active_log_final(sprintf(" 生成续费账单成功 - User ID:%s - Host ID:%s - Invoice ID:%s ", $uid, $hid, $invoice_id), $uid, 2, $hid);
				} catch (\Throwable $e) {
					report($e);
				}
			});
			$message = $amount_old === null ? "生成续费账单成功" : "未支付账单已删除,并生成新续费账单成功";
			return ["status" => $paid ? 1001 : 200, "msg" => $paid ? "续费成功" : $message, "data" => ["invoice_id" => $invoice_id]];
		} else {
			return ["status" => 400, "msg" => lang("不满足续费条件")];
		}
	}
}
