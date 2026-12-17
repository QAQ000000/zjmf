<?php

namespace App\Services\Admin;

final class AdminMessageDelivery
{
	public function testMessageTemplate(array $param)
	{
		$id = isset($param["id"]) ? intval($param["id"]) : "";
		$phone = ($param["code"] ?? "") . ($param["phone"] ?? "");
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (empty($phone)) {
			return jsonrule(["status" => 400, "msg" => lang("MESSAGE_TEMPLATE_TEST_PHONE")]);
		}
		$Sms = new \app\common\logic\Sms();
		$rangeType = $Sms->rangeType($phone);
		if ($rangeType == 0) {
			if (configuration("shd_allow_sms_send") == 0) {
				return jsonrule(["status" => 400, "msg" => lang("国内短信功能已关闭")]);
			}
			$sms_operator = configuration("sms_operator");
		} elseif ($rangeType == 1) {
			if (configuration("shd_allow_sms_send_global") == 0) {
				return jsonrule(["status" => 400, "msg" => lang("国际短信功能已关闭")]);
			}
			$sms_operator = configuration("sms_operator_global");
		}
		$temp = \App\Support\ThinkDbBridge::name("message_template")->field("template_id,range_type,content,status,sms_operator")->where("id", $id)->find();
		if (empty($temp)) {
			return jsonrule(["status" => 400, "msg" => lang("MESSAGE_TEMPLATE_NO_EXIST")]);
		}
		if (isset($temp["status"]) && $temp["status"] != 2) {
			return jsonrule(["status" => 400, "msg" => lang("MESSAGE_TEMPLATE_NOPASS_CHECK")]);
		}
		$templateParam = $Sms->templateParam();
		foreach ($templateParam as $k => $v) {
			if ($v == null) {
				$templateParam[$k] = "测试短信模板";
			} elseif ($v == "1970-01-01 08:00:00") {
				$templateParam[$k] = "0000-00-00 00:00:00";
			}
		}
		$params = ["content" => $temp["content"], "template_id" => $temp["template_id"], "mobile" => $Sms->mobile86($temp["range_type"], $phone)];
		$result = $Sms->send($params, $templateParam, $temp["range_type"]);
		if ($result["status"] == "success") {
			return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("发送失败,失败原因:") . $result["msg"]]);
		}
	}

	public function sendSmsTest(array $param)
	{
		$phone = ($param["code"] ?? "") . ($param["phone"] ?? "");
		$Sms = new \app\common\logic\Sms();
		$rangeType = $Sms->rangeType($phone);
		if ($rangeType == 0) {
			if (configuration("shd_allow_sms_send") == 0) {
				return jsonrule(["status" => 400, "msg" => lang("国内短信功能已关闭")]);
			}
			$sms_operator = configuration("sms_operator");
		} elseif ($rangeType == 1) {
			if (configuration("shd_allow_sms_send_global") == 0) {
				return jsonrule(["status" => 400, "msg" => lang("国际短信功能已关闭")]);
			}
			$sms_operator = configuration("sms_operator_global");
		}
		if (empty($phone)) {
			return jsonrule(["status" => 400, "msg" => lang("MESSAGE_TEMPLATE_TEST_PHONE")]);
		}
		$temp = \App\Support\ThinkDbBridge::name("message_template")->field("template_id,range_type,content,status,sms_operator")->where("status", 2)->where("range_type", $rangeType)->where("sms_operator", $sms_operator)->find();
		if (empty($temp)) {
			return jsonrule(["status" => 400, "msg" => lang("没有已审核通过的短信模板，请检查")]);
		}
		$templateParam = $Sms->templateParam();
		foreach ($templateParam as $k => $v) {
			if ($v == null) {
				$templateParam[$k] = "测试短信";
			} elseif ($v == "1970-01-01 08:00:00") {
				$templateParam[$k] = "0000-00-00 00:00:00";
			}
		}
		$params = ["content" => $temp["content"], "template_id" => $temp["template_id"], "mobile" => $Sms->mobile86($temp["range_type"], $phone)];
		$result = $Sms->send($params, $templateParam, $rangeType);
		if ($result["status"] == "success") {
			return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("发送失败,失败原因:") . $result["msg"]]);
		}
	}

	public function sendEmailTest(array $param)
	{
		if (empty($param["email"])) {
			return jsonrule(["status" => 400, "msg" => lang("邮箱不能为空")]);
		}
		$email_logic = new \app\common\logic\Email();
		$result = $email_logic->sendEmailCode($param["email"], rand(10000, 99999));
		if ($result["status"] == "success") {
			return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("发送失败,失败原因:") . $result["msg"]]);
		}
	}

	public function sendMessagePost1(array $param)
	{
		$host = [];
		$param = array_map("trim", $param);
		$user = \App\Support\ThinkDbBridge::name("clients")->where("id", $param["id"])->find();
		if (!empty($param["msgtype"]) && $param["msgtype"]) {
			if (empty($user["phonenumber"])) {
				return jsonrule(["status" => 400, "msg" => lang("手机号码为空")]);
			}
			$temp = \App\Support\ThinkDbBridge::name("message_template")->where("id", $param["msgid"])->find();
			if (empty($temp)) {
				return jsonrule(["status" => 400, "msg" => lang("短信模板为空")]);
			}
			$type = $temp["sms_operator"];
			$message_template_link = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_temp_id", $param["msgid"])->where("sms_operator", $type)->where("is_use", 1)->find();
			if (empty($message_template_link)) {
				return jsonrule(["status" => 400, "msg" => "未开启此模板发送"]);
			}
			$message_template_type = array_column(config("message_template_type"), "name", "id");
			$mty = $message_template_type[$message_template_link["type"]];
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.port")->field("a.id,a.uid,a.productid,a.domainstatus,a.regdate,b.welcome_email,b.type,c.email,a.billingcycle,b.pay_type,b.name,a.nextduedate,a.billingcycle,a.dedicatedip,a.username,a.password,a.os,a.assignedips,a.create_time,a.nextinvoicedate,a.domain,a.suspendreason")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $param["hid"])->find();
			if ($mty == "default_product_welcome") {
			} elseif ($mty == "service_termination_notification") {
			} elseif ($mty == "host_suspend") {
			} elseif ($mty == "service_unsuspension_notification") {
			}
			$content = $temp["content"];
			$billing_cycle = config("billing_cycle");
			$newvar = ["product_name" => $host["name"], "product_mainip" => $host["dedicatedip"], "product_passwd" => cmf_decrypt($host["password"]), "product_dcimbms_os" => $host["os"], "product_addonip" => $host["assignedips"], "product_first_time" => date("Y-m-d H:i:s", $host["create_time"]), "product_end_time" => $host["nextduedate"] > 0 ? date("Y-m-d H:i:s", $host["nextduedate"]) : "", "product_binlly_cycle" => $billing_cycle[$host["billingcycle"]], "hostname" => $host["domain"], "description" => $host["suspendreason"], "product_terminate_time" => date("Y-m-d H:i:s", time())];
			$newvar["product_mainip"] .= $host["port"] ? ":" . $host["port"] : "";
			$sms = new \app\common\logic\Sms();
			$ret = sendmsglimit($user["phonenumber"]);
			if ($ret["status"] == 400) {
				return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
			}
			$result = $sms->sendSms($message_template_link["type"], $user["phone_code"] . $user["phonenumber"], $newvar, false, $user["id"]);
			if ($result["status"] == 200) {
				$data = ["ip" => get_client_ip6(), "phone" => $user["phonenumber"], "time" => time()];
				\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
				return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("发送失败,失败原因:") . $result["msg"]]);
			}
			exit;
		} else {
			if (!empty($param["ematype"]) && $param["ematype"]) {
				if (empty($user["email"])) {
					return jsonrule(["status" => 400, "msg" => lang("邮件为空")]);
				}
				$temp = \App\Support\ThinkDbBridge::name("email_templates")->where("id", $param["emaid"])->find();
				if (empty($temp)) {
					return jsonrule(["status" => 400, "msg" => lang("邮件模板为空")]);
				}
				$email = new \app\common\logic\Email();
				$res = $email->sendEmailBase($param["hid"], $temp["name"], "product", false);
				if ($res) {
					return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
				} else {
					return jsonrule(["status" => 400, "msg" => "发送失败"]);
				}
			} else {
				return jsonrule(["status" => 400, "msg" => "请勾选需要发送的模板"]);
			}
		}
	}

	public function sendMessagePost(array $param)
	{
		try {
			$param = array_map("trim", $param);
			$user = \App\Support\ThinkDbBridge::name("clients")->where("id", $param["id"])->find();
			$data = $this->beforeSendMessageCheck($param, $user);
			$this->sendMessageSms($param, $data, $user);
			$this->sendMessageEmail($param, $data);
			return jsonrule(["status" => 200, "msg" => lang("发送成功,请注意查收")]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	private function sendMessageEmail($param, $data)
	{
		if (!$param["ematype"]) {
			return false;
		}
		$email = new \app\common\logic\Email();
		$res = $email->sendEmailBase($param["hid"], $data["email"]["temp"]["name"], "product", false);
		if (!$res) {
			throw new \Exception($param["msgtype"] ? "短信发送成功，但邮件发送失败!" : "邮件发送失败!");
		}
	}

	private function sendMessageSms($param, $data, $user)
	{
		if (!$param["msgtype"]) {
			return false;
		}
		$message_template_link = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_temp_id", $param["msgid"])->where("sms_operator", $data["sms"]["type"])->where("is_use", 1)->find();
		if (empty($message_template_link)) {
			throw new \Exception("未开启此模板发送");
		}
		$message_template_type = array_column(config("message_template_type"), "name", "id");
		$mty = $message_template_type[$message_template_link["type"]];
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.port")->field("a.id,a.uid,a.productid,a.domainstatus,a.regdate,b.welcome_email,b.type,c.email,a.billingcycle,b.pay_type,b.name,a.nextduedate,a.billingcycle,a.dedicatedip,a.username,a.password,a.os,a.assignedips,a.create_time,a.nextinvoicedate,a.domain,a.suspendreason")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $param["hid"])->find();
		$billing_cycle = config("billing_cycle");
		$newvar = ["product_name" => $host["name"], "product_mainip" => $host["dedicatedip"], "product_passwd" => cmf_decrypt($host["password"]), "product_dcimbms_os" => $host["os"], "product_addonip" => $host["assignedips"], "product_first_time" => date("Y-m-d H:i:s", $host["create_time"]), "product_end_time" => $host["nextduedate"] > 0 ? date("Y-m-d H:i:s", $host["nextduedate"]) : "", "product_binlly_cycle" => $billing_cycle[$host["billingcycle"]], "hostname" => $host["domain"], "description" => $host["suspendreason"], "product_terminate_time" => date("Y-m-d H:i:s", time())];
		$newvar["product_mainip"] .= $host["port"] ? ":" . $host["port"] : "";
		$sms = new \app\common\logic\Sms();
		$result = $sms->sendSms($message_template_link["type"], $user["phone_code"] . $user["phonenumber"], $newvar, false, $user["id"]);
		if ($result["status"] != 200) {
			throw new \Exception($param["ematype"] ? "邮件未发送，" . lang("短信发送失败,失败原因:") . $result["msg"] : lang("短信发送失败,失败原因:") . $result["msg"]);
		}
	}

	public function beforeSendMessageCheck($param, $user)
	{
		$data = [];
		if (isset($param["msgtype"]) && $param["msgtype"]) {
			if (empty($user["phonenumber"])) {
				throw new \Exception("手机号码为空");
			}
			$temp = \App\Support\ThinkDbBridge::name("message_template")->where("id", $param["msgid"])->find();
			if (empty($temp)) {
				throw new \Exception("短信模板为空");
			}
			$data["sms"]["type"] = $temp["sms_operator"];
			$ret = sendmsglimit($user["phonenumber"]);
			if ($ret["status"] == 400) {
				throw new \Exception(lang("SEND FAIL") . ":" . $ret["msg"]);
			}
		}
		if (isset($param["ematype"]) && $param["ematype"]) {
			if (empty($user["email"])) {
				throw new \Exception("邮件为空");
			}
			$temp = \App\Support\ThinkDbBridge::name("email_templates")->where("id", $param["emaid"])->find();
			if (empty($temp)) {
				throw new \Exception("邮件模板为空");
			}
			$data["email"]["temp"] = $temp;
		}
		if (!$param["ematype"] && !$param["msgtype"]) {
			throw new \Exception("请勾选需要发送的模板");
		}
		return $data;
	}
}
