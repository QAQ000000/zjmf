<?php

namespace App\Services\Admin;

final class SmsTemplateAssignments
{
	private const TYPES = [
		1 => "generated_invoice",
		2 => "invoice_pay",
		3 => "invoice_overdue_pay",
		4 => "submit_ticket",
		5 => "ticket_reply",
		6 => "host_suspend",
		7 => "unpay_invoice",
		8 => "send_code",
		9 => "login_sms_remind",
		10 => "order_refund",
		11 => "admin_order_paid",
		12 => "admin_order",
		13 => "invoice_payment_confirmation",
		14 => "second_renew_product_reminder",
		15 => "renew_product_reminder",
		16 => "third_invoice_payment_reminder",
		17 => "second_invoice_payment_reminder",
		18 => "first_invoice_payment_reminder",
		19 => "new_order_notice",
		20 => "admin_product_suspension_faild",
		21 => "admin_login_success",
		22 => "admin_new_ticket_reply",
		23 => "admin_new_ticket",
		24 => "default_product_welcome",
		25 => "zjmf_dcim_rebuild_system_success",
		26 => "service_termination_notification",
		27 => "service_unsuspension_notification",
		28 => "uncertify_reminder",
		29 => "zjmf_dcim_product_welcome",
		30 => "support_ticket_auto_close_notification",
		31 => "support_ticket_opened",
		32 => "email_bond_notice",
		33 => "registration_success",
		34 => "credit_limit_invoice_notice",
		35 => "credit_limit_invoice_payment_reminder",
		36 => "credit_limit_invoice_payment_reminder_host_suspend",
		37 => "resume_use",
		38 => "realname_pass_remind",
		39 => "binding_remind",
	];

	public function settings(array $param)
	{
		$range_type = isset($param["range_type"]) ? intval($param["range_type"]) : 0;
		if ($range_type == 0) {
			$data["shd_allow_sms_send"] = configuration("shd_allow_sms_send") ? 1 : 0;
			$sms_operator = !empty($param["sms_operator"]) ? strtolower(trim($param["sms_operator"])) : configuration("sms_operator");
			$data["sms_operator"] = $sms_operator;
		} elseif ($range_type == 1) {
			$data["shd_allow_sms_send_global"] = configuration("shd_allow_sms_send_global") ? 1 : 0;
			$sms_operator = !empty($param["sms_operator"]) ? strtolower(trim($param["sms_operator"])) : configuration("sms_operator_global");
			$data["sms_operator_global"] = $sms_operator;
		}
		$sms_operator_cn1 = $this->operators();
		$sms_operator_cn = [];
		foreach ($sms_operator_cn1 as $sms_type) {
			$sms_type_name = array_column($sms_type["sms_type"], "name");
			unset($sms_type["sms_type"]);
			if (in_array("global", $sms_type_name) && $range_type == 1) {
				$sms_operator_cn[] = $sms_type;
			} else {
				if (in_array("cn", $sms_type_name) && $range_type == 0) {
					$sms_operator_cn[] = $sms_type;
				}
			}
		}
		$data["allowedSmsOperator"] = $sms_operator_cn;
		if (empty($sms_operator)) {
			$sms_operator = $sms_operator_cn[0]["label"] ?? "";
		}
		$select_temps = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_operator", $sms_operator)->where("range_type", $range_type)->select()->toArray();
		$select_temps_filter = [];
		foreach ($select_temps as $k => $select_temp) {
			$type = $select_temp["type"];
			$select_temp["type"] = self::TYPES[$type] ?? $type;
			$select_temps_filter[$k] = $select_temp;
		}
		$templates = \App\Support\ThinkDbBridge::name("message_template")->field("id,title as temp")->where("sms_operator", $sms_operator)->where("range_type", $range_type)->select()->toArray();
		$templatesfilter = [];
		foreach ($templates as $key => $template) {
			$templatesfilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $template);
		}
		$message_template_lists = \think\facade\Config::get("message_template_lists");
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "message_template_lists" => $message_template_lists, "range_type" => $range_type, "templates" => $templatesfilter, "select_temp" => $select_temps_filter, "sms_setting" => $data]);
	}

	public function save(array $param, array $lang)
	{
		$range_type = isset($param["range_type"]) ? intval($param["range_type"]) : 0;
		if ($range_type == 0) {
			if (empty($param["sms_operator"])) {
				return jsonrule(["status" => 400, "msg" => "请选择国内短信供应商"]);
			}
			$sms_operator = strtolower(trim($param["sms_operator"]));
			if (isset($param["shd_allow_sms_send"])) {
				updateConfiguration("shd_allow_sms_send", intval($param["shd_allow_sms_send"]));
			}
			updateConfiguration("sms_operator", $sms_operator);
		}
		if ($range_type == 1) {
			if (empty($param["sms_operator_global"])) {
				return jsonrule(["status" => 400, "msg" => "请选择国际短信供应商"]);
			}
			$sms_operator = strtolower(trim($param["sms_operator_global"]));
			if (isset($param["shd_allow_sms_send_global"])) {
				updateConfiguration("shd_allow_sms_send_global", intval($param["shd_allow_sms_send_global"]));
			}
			updateConfiguration("sms_operator_global", $sms_operator);
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			foreach (self::TYPES as $type => $key) {
				$template = $param[$key] ?? 0;
				if (!empty($template[0])) {
					$this->updateOrInsert($sms_operator, $range_type, $type, $template, $lang);
				}
			}
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}

	private function updateOrInsert($sms_operator, $range_type, $type, $temp_id, array $lang)
	{
		$exist = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_operator", $sms_operator)->where("range_type", $range_type)->where("type", $type)->find();
		if (!empty($exist)) {
			$exist1 = \App\Support\ThinkDbBridge::name("message_template")->field("title,id")->where("id", $exist["sms_temp_id"])->find();
			$res = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_operator", $sms_operator)->where("range_type", $range_type)->where("type", $type)->update(["sms_temp_id" => $temp_id[0], "is_use" => $temp_id[1]]);
			if ($temp_id != $exist1["id"]) {
				active_log(sprintf($lang["ConfigMessage_admin_SetSmsTemplatePost"], $exist["id"], $temp_id[0], $exist1["title"]));
			}
		} else {
			$res = \App\Support\ThinkDbBridge::name("message_template_link")->insertGetId(["type" => $type, "sms_temp_id" => $temp_id[0], "range_type" => $range_type, "sms_operator" => $sms_operator, "is_use" => $temp_id[1]]);
			active_log(sprintf($lang["ConfigMessage_admin_SetSmsTemplateadd"], $res));
		}
		return $res;
	}

	public function operators(): array
	{
		$pluginModel = new \app\admin\model\PluginModel();
		$plugins = $pluginModel->getList("sms");
		$pluginsFilter = [];
		foreach ($plugins as $k => $v) {
			if ($v["status"] == 1) {
				$pluginsnOne = [];
				$pluginsnOne["label"] = strtolower($v["name"]);
				$pluginsnOne["value"] = $v["title"];
				$pluginsnOne["sms_type"] = $v["sms_type"];
				$pluginsFilter[] = $pluginsnOne;
			}
		}
		return $pluginsFilter;
	}
}
