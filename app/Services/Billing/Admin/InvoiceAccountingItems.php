<?php

namespace App\Services\Billing\Admin;

final class InvoiceAccountingItems
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 编辑账单项目
	 * @param .name:id type:dict require:1  other:账单ID
	 * @param .name:uid type:dict require:1  other:客户ID
	 * @param .name:items[] type:dict require:0  other:项目ID
	 * @param .name:description[项目ID] type:dict require:0  other:描述
	 * @param .name:amount[项目ID] type:dict require:1  other:金额
	 * @param .name:taxed[项目ID] type:dict require:1  other:是否收税,1是，0否默认
	 * @param .name:split type:dict require:1  other:将勾选项目拆分到新订单,1是，0否默认
	 * @param .name:add_description type:dict require:1  other:新增描述，必传，没有则传空
	 * @param .name:add_amount type:dict require:1  other:新增金额，必传，没有则传空
	 * @param .name:add_taxed type:dict require:0  other:新增是否收税，非必传
	 * @author wyh
	 * @url admin/invoice/edit_item
	 * @method POST
	 * @return
	 */
	public function editItem()
	{
		$params = $this->context->request()->only(["id", "description", "amount", "taxed", "add_description", "add_amount", "add_taxed"]);
		$id = (int) ($params["id"] ?? 0);
		if ($id <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$descriptions = is_array($params["description"] ?? null) ? $params["description"] : [];
		$addDescription = $params["add_description"] ?? "";
		if (!is_scalar($addDescription) || strlen((string) $addDescription) > 65535) {
			return jsonrule(["status" => 400, "msg" => lang("描述过长")]);
		}

		try {
			$result = \App\Support\ThinkDbBridge::transaction(function () use ($id, $params, $descriptions, $addDescription): ?array {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$invoice || !(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->canEditInvoiceAccounting($invoice)) {
					return null;
				}

				$items = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("delete_time", 0)
					->whereIn("id", array_keys($descriptions))->order("id")->lock()->select()->toArray();
				$items = array_column($items, null, "id");
				if (array_diff_key($descriptions, $items)) {
					return null;
				}

				$logs = [];
				foreach ($descriptions as $itemId => $description) {
					$oldItem = $items[$itemId];
					$amount = (float) ($params["amount"][$itemId] ?? 0);
					$taxed = (int) ($params["taxed"][$itemId] ?? 0);
					\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("id", $itemId)
						->update(["description" => $description, "amount" => $amount, "taxed" => $taxed]);
					$change = "";
					if ($description !== "" && $description != $oldItem["description"]) {
						$change .= "描述由“" . $oldItem["description"] . "”修改为“" . $description . "”，";
					}
					if ($amount != 0 && $amount != $oldItem["amount"]) {
						$change .= "金额由“" . $oldItem["amount"] . "”修改为“" . $amount . "”，";
					}
					if ($change !== "") {
						$logs[] = sprintf($this->context->lang()["Invoice_admin_editItem"], $id, $itemId, $change);
					}
				}

				$addAmount = (float) ($params["add_amount"] ?? 0);
				if (!empty($addDescription) || !empty($params["add_amount"])) {
					$itemId = \App\Support\ThinkDbBridge::name("invoice_items")->insertGetId([
						"invoice_id" => $id, "uid" => $invoice["uid"], "description" => (string) $addDescription,
						"amount" => $addAmount, "taxed" => (int) ($params["add_taxed"] ?? 0),
					]);
					$logs[] = sprintf($this->context->lang()["Invoice_admin_addItem"], $invoice["uid"], $id, $itemId);
				}

				$subtotal = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->where("delete_time", 0)->sum("amount");
				$credit = $invoice["credit"];
				$update = ["subtotal" => $subtotal, "total" => $credit < 0 ? $subtotal : bcsub((string) $subtotal, (string) $credit, 2)];
				if ($addAmount > 0) {
					$update += ["status" => "Unpaid", "payment_status" => "Unpaid"];
				}
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->update($update);

				return ["subtotal" => $subtotal, "credit" => $credit, "uid" => $invoice["uid"], "logs" => $logs];
			});
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}
		if ($result === null) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		app(\App\Services\Bots\BotNotifications::class)->invoiceCreated($id);
		foreach ($result["logs"] as $log) {
			$this->context->active_log_final($log, $result["uid"], 6, $id);
		}
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS"), "total" => $result["subtotal"], "credit" => $result["credit"]]);
	}

	/**
	 * @title 账单项目删除
	 * @param .name:id type:dict require:0  other:账单项目id
	 * @author wyh
	 * @url admin/invoice/delete_item
	 * @method DELETE
	 * @return
	 */
	public function deleteItems()
	{
		$id = (int) $this->context->request()->param("id");
		if ($id <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoiceId = \App\Support\ThinkDbBridge::name("invoice_items")->where("id", $id)->where("delete_time", 0)->value("invoice_id");
		if (!$invoiceId) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		try {
			\App\Support\ThinkDbBridge::transaction(function () use ($id, $invoiceId): void {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)->lock()->find();
				if (!$invoice || !(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->canEditInvoiceAccounting($invoice)) {
					throw new \DomainException("账单不存在或不可修改");
				}
				$items = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0);
				if ((clone $items)->where("id", $id)->delete() !== 1) {
					throw new \DomainException(lang("ID_ERROR"));
				}
				$subtotal = $items->sum("amount");
				$credit = $invoice["credit"];
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update([
					"subtotal" => $subtotal, "total" => $credit < 0 ? $subtotal : bcsub((string) $subtotal, (string) $credit, 2),
				]);
				$uid = $invoice["uid"];
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_deleteItems"], $id, $uid, $invoiceId), $uid, 6, $invoiceId);
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}

	/**
	 * @title 删除账单流水
	 * @author wyh
	 * @url admin/invoice/delete_account/:id
	 * @method DELETE
	 * @param .name:id type:int require:0  other: desc:流水id
	 * @return
	 */
	public function delAccount()
	{
		$params = $this->context->request()->param();
		$id = (int) (request()->route("id") ?? $params["id"] ?? 0);
		if ($id <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}

		$invoiceId = \App\Support\ThinkDbBridge::name("accounts")->where("id", $id)->value("invoice_id");
		if ($invoiceId === null) {
			return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
		}
		try {
			$result = \App\Support\ThinkDbBridge::transaction(function () use ($id, $invoiceId): ?array {
				$invoice = $invoiceId > 0 ? \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->lock()->find() : null;
				$ledger = \App\Support\ThinkDbBridge::name("accounts")->where("id", $id)->where("invoice_id", $invoiceId);
				$account = (clone $ledger)->lock()->find();
				if (!$account) {
					return null;
				}
				if (($invoice && !(new \App\Services\Billing\Admin\InvoiceMutationSupport($this->context))->canEditInvoiceAccounting($invoice))
					|| (!$invoice && !$this->context->mayAccessClientId((int) $account["uid"]))) {
					throw new \DomainException("账单不存在或不可修改");
				}
				if (InvoiceRefundAmount::protectsEntry($id, (int) $account['refund'], (int) $invoiceId)) {
					throw new \DomainException('退款流水及涉及退款或超收返还的收款流水不可删除');
				}
				if ($ledger->delete() !== 1) {
					throw new \RuntimeException("Invoice receipt could not be deleted");
				}

				$reopened = false;
				if ($invoice && bccomp((new \app\common\logic\Invoices())->refundAndApply($invoiceId), (string) $invoice["subtotal"], 2) < 0) {
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["status" => "Unpaid", "payment_status" => "Unpaid"]);
					$reopened = true;
				}

				return ["reopened" => $reopened, "uid" => $invoice["uid"] ?? 0];
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
		if ($result !== null) {
			if ($result["reopened"]) {
				$this->context->active_log_final("删除了交易明细", $result["uid"], 6, $invoiceId);
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}

}
