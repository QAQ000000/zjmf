<?php

namespace App\Services\Billing\Admin;

final class InvoiceNotesAndMail
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 备注页面
	 * @description 备注页面
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @author wyh
	 * @url admin/invoice/notes_page
	 * @method GET
	 */
	public function notesPage()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->field("uid,notes")->find();
		if (!$invoice) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->context->mayAccessClientId((int) $invoice["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "notes" => htmlspecialchars_decode((string) $invoice["notes"])]);
	}

	/**
	 * @title 备注
	 * @description 备注
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @param .name:notes type:int require:0  other: desc:备注信息
	 * @author wyh
	 * @url admin/invoice/notes
	 * @method POST
	 */
	public function notes()
	{
		$params = $this->context->request()->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		$notes = $params["notes"] ?? "";
		if (!$id || !is_string($notes)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$result = \App\Support\ThinkDbBridge::transaction(function () use ($id, $notes): array {
			$query = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0);
			$invoice = (clone $query)->field("uid,notes")->lock()->find();
			if (!$invoice) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			if (!$this->context->mayAccessClientId((int) $invoice["uid"], lock: true)) {
				return ["status" => 400, "msg" => lang("NOT_USER_ID")];
			}
			if ($notes !== "" && $notes !== $invoice["notes"]) {
				$this->context->active_log_final(sprintf($this->context->lang()["Invoice_admin_notes"], $invoice["uid"], $id, $invoice["notes"], $notes), $invoice["uid"], 6, $id);
			}
			$query->where("uid", $invoice["uid"])->update(["notes" => $notes, "update_time" => $this->context->time()]);
			return ["status" => 200, "msg" => lang("UPDATE SUCCESS")];
		});
		return jsonrule($result);
	}

	/**
	 * @title 发送账单邮件（摘要页面）
	 * @param .name:invoice_id type:int require:0  other: desc:账单id
	 * @param .name:email_id type:int require:0  other: desc:邮件模板id
	 * @author wyh
	 * @url admin/invoice/email
	 * @method POST
	 * @return
	 */
	public function invoceEmail()
	{
		$invoice_id = \request()->param("invoice_id/d");
		$email_id = \request()->param("email_id/d");
		$invoice = \App\Support\ThinkDbBridge::name("invoices")->field("uid,type")->where("id", $invoice_id)
			->where("delete_time", 0)->where("is_delete", 0)->find();
		if (!$invoice) {
			return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
		}
		if (!$this->context->mayAccessClientId((int) $invoice["uid"])) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$hostId = 0;
		if ($invoice["type"] !== "credit_limit") {
			$item = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoice_id)
				->where("uid", $invoice["uid"])->where("delete_time", 0)->where("rel_id", ">", 0)
				->whereIn("type", ["host", "renew", "upgrade"])->order("id", "asc")->find();
			$hostId = (int) ($item["rel_id"] ?? 0);
			if (($item["type"] ?? "") === "upgrade") {
				$hostId = (int) \App\Support\ThinkDbBridge::name("upgrades")->where("id", $hostId)->value("relid");
			}
			if ($hostId <= 0) {
				return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
			}
		}
		$email = new \app\common\logic\Email();
		$email->is_admin = true;
		$res = $email->sendEmail($email_id, $hostId, invoiceId: (int) $invoice_id);
		$name = \App\Support\ThinkDbBridge::name("email_templates")->where("id", $email_id)->value("name");
		if (is_array($res) && ($res["status"] ?? "") === "success") {
			$this->context->active_log_final("账单 Invoice ID:{$invoice_id}发送邮件 - " . $name . " - 发送成功", $invoice["uid"], 6, $invoice_id);
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			$this->context->active_log_final("账单 Invoice ID:{$invoice_id}发送邮件 - " . $name . " - 发送失败", $invoice["uid"], 6, $invoice_id);
			return jsonrule(["status" => 400, "msg" => lang("发送失败")]);
		}
	}

}
