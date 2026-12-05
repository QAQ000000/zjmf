<?php

namespace App\Services\Billing\Admin;

final class InvoiceCombination
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 合并账单页面
	 * @description 接口说明:合并账单页面,基础数据
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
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
	 * @time 2020-12-04
	 * @url /admin/get_combine_invoices
	 * @method GET
	 */
	public function getCombineInvoices()
	{
        $uid = (int) $this->context->request()->param("uid");
        $client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
        if (!$client || !$this->context->mayAccessClient($client)) {
            return jsonrule(["status" => 400, "msg" => "用户不存在"]);
        }
        $data = app(\App\Services\Logic\InvoiceCombination::class)->preview($uid, $this->context->request()->param("ids"), true);
        $data["currency"] = getUserCurrency($uid);

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 合并账单
	 * @description 接口说明:合并账单,立即支付后与购物车支付逻辑一样:金额为0，购买成功；否则生成账单ID,调支付组件
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:ids type:array require:1 default:1 other: desc:账单ID 数组
	 * @throws
	 * @author wyh
	 * @time 2020-12-04
	 * @url /admin/combine_invoices
	 * @method POST
	 */
	public function combineInvoices()
	{
        $uid = (int) $this->context->request()->param("uid");
        try {
            $result = app(\App\Services\Logic\InvoiceCombination::class)->create($uid, $this->context->request()->param("ids"), $this->context->mayAccessClient(...));
        } catch (\Throwable $e) {
            report($e);
            $result = null;
        }
        if (!$result) {
            return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE")]);
        }
        if ($result["created"]) {
            $this->context->hook("invoice_combine", ["invoiceid" => $result["id"], "combined_invoice" => $result["source_ids"]]);
        }
        $data = ["invoice_id" => $result["id"]];
        if ($result["paid"]) {
            $invoice = new \App\Services\Logic\Invoices();
            $invoice->is_admin = true;
            $invoice->processPaidInvoice($result["id"]);

            return jsons(["status" => 1001, "msg" => lang("BUY_SUCCESS")]);
        }

        return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

}
