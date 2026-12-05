<?php

namespace App\Http\Controllers\Home;

use App\Services\Logic\InvoiceCombination;
use App\Services\Billing\Home as BillingHome;

/**
 * @title 消费记录
 */
class UserInvoiceController extends CommonController
{
	/** @see BillingHome\InvoiceLists::index() */
	public function index()
	{
		return (new BillingHome\InvoiceLists($this->request))->index();
	}
	/** @see BillingHome\InvoiceCancellation::deleteOrder() */
	public function deleteOrder()
	{
		return (new BillingHome\InvoiceCancellation($this->request , fn () => $this->lang, static fn (...$args) => hook(...$args), static fn (...$args) => active_logs(...$args)))->deleteOrder();
	}
	/** @see BillingHome\InvoiceDetails::create() */
	public function create()
	{
		return (new BillingHome\InvoiceDetails($this->request))->create();
	}
	/** @see BillingHome\InvoiceDetails::read() */
	public function read($id)
	{
		return (new BillingHome\InvoiceDetails($this->request))->read($id);
	}
	/** @see BillingHome\InvoicePayment::sendPay() */
	public function sendPay()
	{
		return (new BillingHome\InvoicePayment($this->request, static fn (...$args) => shook(...$args)))->sendPay();
	}
	/** @see BillingHome\InvoiceLists::getInvoices() */
	public function getInvoices()
	{
		return (new BillingHome\InvoiceLists($this->request))->getInvoices();
	}
	/** @see BillingHome\InvoiceDetails::getInvoicesDetail() */
	public function getInvoicesDetail()
	{
		return (new BillingHome\InvoiceDetails($this->request))->getInvoicesDetail();
	}
	/** @see BillingHome\AccountHistory::accountsRecord() */
	public function accountsRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->accountsRecord();
	}
	/** @see BillingHome\AccountHistory::creditRecord() */
	public function creditRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->creditRecord();
	}
	/** @see BillingHome\AccountHistory::creditLimitRecord() */
	public function creditLimitRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->creditLimitRecord();
	}
	/** @see BillingHome\AccountHistory::rechargeRecord() */
	public function rechargeRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->rechargeRecord();
	}
	/** @see BillingHome\AccountHistory::refundRecord() */
	public function refundRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->refundRecord();
	}
	/** @see BillingHome\AccountHistory::withdrawRecord() */
	public function withdrawRecord()
	{
		return (new BillingHome\AccountHistory($this->request))->withdrawRecord();
	}
	/**
	 * @title 合并账单页面
	 * @description 接口说明:合并账单页面,基础数据
	 * @param .name:ids type:array require:1 default:1 other: desc:账单ID 数组
	 * @return count:多少笔未支付
	 * @return total:总金额
	 * @return  invoices:账单数据@
	 * @items  description:描述
	 * @items  amount:金额
	 * @items  type:类型
	 * @items  type_zh:中文类型
	 * @throws
	 * @author wyh
	 * @time 2020-12-01
	 * @url /get_combine_invoices
	 * @method GET
	 */
	public function getCombineInvoices()
	{
        $uid = (int) request()->uid;
        $data = app(InvoiceCombination::class)->preview($uid, $this->request->param("ids"));

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 合并账单
	 * @description 接口说明:合并账单,立即支付后与购物车支付逻辑一样:金额为0，购买成功；否则生成账单ID,调支付组件
	 * @param .name:ids type:array require:1 default:1 other: desc:账单ID 数组
	 * @throws
	 * @author wyh
	 * @time 2020-12-01
	 * @url /combine_invoices
	 * @method POST
	 */
	public function combineInvoices()
	{
        $uid = (int) request()->uid;
        try {
            $result = app(InvoiceCombination::class)->create($uid, $this->request->param("ids"));
        } catch (\Throwable $e) {
            report($e);
            $result = null;
        }
        if (!$result) {
            return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
        }
        $data = ["invoice_id" => $result["id"], "payment" => $result["payment"] ?? ""];
        if ($result["paid"]) {
            $invoice = new \App\Services\Logic\Invoices();
            $invoice->processPaidInvoice($result["id"]);

            return jsons(["status" => 1001, "msg" => lang("BUY_SUCCESS"), "data" => $data]);
        }

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
