<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Services\Notifications\Email\LegacyContentRenderer;
use App\Services\Notifications\Email\NotificationTemplateRenderer;
use App\Services\Notifications\Email\TemplateRecipients;
use App\Services\Notifications\Email\TemplateRepository;
use App\Services\Notifications\Email\TemplateVariables;

class Email
{
	const ATTACHMENTS_ADDRESS = "./upload/common/email/";
	private $isDebug = 0;
	public $mail;
	public $is_admin = false;
	public bool $reportDeliveryStatus = false;
	public function __construct()
	{
		$this->mail = new \PHPMailer\PHPMailer\PHPMailer();
	}
	protected function mailConfig()
	{
		$this->mail->SMTPDebug = $this->isDebug;
		$this->mail->isSMTP();
		$this->mail->SMTPAuth = true;
		$this->mail->Timeout = 10;
		$this->mail->Host = configuration("email_host");
		$this->mail->SMTPSecure = configuration("email_smtpsecure");
		$this->mail->Port = configuration("email_port");
		$this->mail->CharSet = configuration("email_charset");
		$this->mail->FromName = configuration("email_fromname");
		$this->mail->Username = configuration("email_username");
		$this->mail->Password = aesPasswordDecode(configuration("email_password"));
		$this->mail->From = configuration("email_systememail");
		$this->mail->isHTML(true);
	}
	protected function getTemplate($templateId, $language = "")
	{
		return app(TemplateRepository::class)->byId($templateId, $language);
	}
	protected function getEmail($uid, $type = "")
	{
		return app(TemplateRecipients::class)->email($uid, $type);
	}
	protected function getUid($type, $relid)
	{
		return app(TemplateRecipients::class)->clientId($type, $relid);
	}
	protected function getOriginalName($attachment)
	{
		$originalName = explode("^", $attachment)[1];
		return $originalName;
	}
	private function getEmailTemplateByName($name, $type, $uid = "")
	{
		return app(TemplateRepository::class)->byName($name, $type, $uid);
	}
	public function sendEmailDirct($email, $subject, $message, $attachments = "", $cc = "", $bcc = "")
	{
		if (!$email) {
			return false;
		}
		$_data["email"] = $email;
		$_data["attachments"] = $attachments;
		$_data["content"] = $message;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $message]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log(0, $subject, $message, $email, $cc, $bcc, 1, "", 1);
			} else {
				email_log(0, $subject, $message, $email, $cc, $bcc);
			}
		} else {
			email_log(0, $subject, $message, $email, $cc, $bcc, 0, $result["msg"]);
		}
		return $result;
	}
	/**
	 * 自定义邮件发送
	 * @param $relid 发送对象id，后续会根据type字段去查找真实的发送对象
	 * @param $subject
	 * @param string $message
	 * @param string $attachments
	 * @param string $type
	 * @param bool $sync
	 * @param string $cc
	 * @param string $bcc
	 * @param int $delay_time 延迟发送时间
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception
	 */
	public function sendEmailDiy($relid, $subject, $message = "", $attachments = "", $type = "product", $sync = false, $cc = "", $bcc = "", $delay_time = 0)
	{
		if ($sync) {
			$param["relid"] = $relid;
			$param["subject"] = $subject;
			$param["type"] = $type;
			$param["message"] = $message;
			$param["attachments"] = $attachments;
			$param["queue_type"] = "email_queue";
			$isPushed = \think\Queue::later($delay_time, "app\\common\\job\\SendActivationMarketing", json_encode($param), "SendActivationMarketing");
			if ($isPushed !== false) {
				\think\facade\Log::record("email_queue_start" . json_encode($param), "info");
			} else {
				\think\facade\Log::record("email_queue_start" . json_encode($param), "info");
			}
			return true;
		}
		$uid = $this->getUid($type, $relid);
		$email = $this->getEmail($uid, $type);
		if (!$email) {
			return false;
		}
		$server_ip = get_client_ip6(1);
		$clients = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{ACTION_IP}", "{USERNAME}"], [configuration("company_name") ?? "智简魔方", $server_ip, $clients["username"] ?: ""], $subject);
		$subject = $this->replaceArg($subject, $uid, $type, $relid);
		$this->mail->Subject = $subject;
		$body = $this->replaceArg($message, $uid, $type, $relid);
		$_data["email"] = $email;
		$_data["attachments"] = $attachments;
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $cc, $bcc, 1, "", 1, $attachments);
			} else {
				email_log($uid, $subject, $body, $email, $cc, $bcc, 1, "", 0, $attachments);
			}
		} else {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $cc, $bcc, 0, $result["msg"], 1, $attachments);
			} else {
				email_log($uid, $subject, $body, $email, $cc, $bcc, 0, $result["msg"], 0, $attachments);
			}
			$result["error"] = $result["msg"];
		}
		return $result;
	}
	public function sendEmailBase($relid, $name, $type = "product", $sync = false, $admin = false, $cc = "", $bcc = "", $message = "", $attachments = "", $adminid = "", $ip = "")
	{
		if (configuration("shd_allow_email_send_queue")) {
			$param["relid"] = $relid;
			$param["name"] = $name;
			$param["type"] = $type;
			$param["admin"] = $admin;
			$param["cc"] = $cc;
			$param["bcc"] = $bcc;
			$param["message"] = $message;
			$param["attachments"] = $attachments;
			$param["adminid"] = $adminid;
			$param["ip"] = $ip;
			$param["is_admin"] = $this->is_admin;
			SendMailJob::dispatch($param);
			return true;
		}
		return $this->sendEmailBaseFinal($relid, $name, $type, $sync, $admin, $cc, $bcc, $message, $attachments, $adminid, $ip);
	}
	public function sendEmailBaseFinal($relid, $name, $type = "product", $sync = false, $admin = false, $cc = "", $bcc = "", $message = "", $attachments = "", $adminid = "", $ip = "")
	{
		$uid = $this->getUid($type, $relid);
		if ($admin) {
			if ($adminid) {
				$admin = \App\Support\ThinkDbBridge::name("user")->where("id", $adminid)->find();
			} else {
				$admin = \App\Support\ThinkDbBridge::name("user")->where("id", 1)->find();
			}
			$email = $admin["user_email"] ?? "";
		} else {
			$email = $this->getEmail($uid, $type);
		}
		if (!$email) {
			return $this->reportDeliveryStatus ? ["status" => "skipped"] : false;
		}
		if ($admin && $type == "support") {
			$template = $this->getEmailTemplateByName($name, "admin", $uid);
		} else {
			$template = $this->getEmailTemplateByName($name, $type, $uid);
		}
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
		if (empty($template)) {
			return $this->reportDeliveryStatus ? ["status" => "skipped"] : false;
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{ACTION_IP}", "{USERNAME}"], [configuration("company_name") ?? "智简魔方", !empty($ip) ? $ip : get_client_ip(0, true), $clients["username"] ?? ""], $template["subject"]);
		if ($type == "support") {
			$ticket = \App\Support\ThinkDbBridge::name("ticket")->where("id", $relid)->find();
			$subject = str_replace(["{TICKETNUMBER_TICKETTITLE}"], [($ticket["tid"] ?? "") . ($ticket["title"] ?? "")], $subject);
		} elseif ($type == "product") {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("b.name")->leftJoin("products b", "a.productid = b.id")->where("a.id", $relid)->find();
			$subject = str_replace(["{PRODUCT_NAME}"], [$host["name"] ?? ""], $subject);
		}
		$subject = $this->replaceArg($subject, $uid, $type, $relid);
		$message = empty($message) ? $template["message"] : $message;
		$body = $this->replaceArg($message, $uid, $type, $relid);
		if ($type == "admin" || $admin) {
			$body = str_replace(["{ADMIN_ACCOUNT_NAME}"], [$admin["user_login"] ?? "admin"], $body);
		}
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return $this->reportDeliveryStatus ? ["status" => "skipped"] : false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if (!is_array($result) || !isset($result["status"])) {
			return false;
		}
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 1, "", $ip);
			} else {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 0, "", $ip);
			}
		} else {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"] ?? "", 1, "", $ip);
			} else {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"] ?? "", 0, "", $ip);
			}
		}
		return $result;
	}
	public function sendEmail($templateId, $relid, $ip = "")
	{
		if (!is_numeric($templateId)) {
			$templateId = \App\Support\ThinkDbBridge::name("email_templates")->where("name", $templateId)->value("id");
		}
		$template = $this->getTemplate(intval($templateId));
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
		if (!$template) {
			return false;
		}
		$type = $template["type"];
		$uid = $this->getUid($type, $relid);
		$email = $this->getEmail($uid);
		if (!$email) {
			return false;
		}
		if ($type === "invoice") {
			$invoice = \App\Support\ThinkDbBridge::name("invoice_items")->where([["invoice_id", "=", $relid]])->find();
			if (isset($invoice["rel_id"]) && $invoice["rel_id"] > 0) {
				$relid = $invoice["rel_id"];
			}
		}
		if ($type == "product" || $type == "invoice") {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("b.name")->leftJoin("products b", "a.productid=b.id")->where("a.id", $relid)->find();
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{PRODUCT_NAME}", "{USERNAME}"], [configuration("company_name") ?? "智简魔方", $host["name"] ?? "", $clients["username"] ?: ""], $template["subject"]);
		$subject = $this->replaceArg($subject, $uid, $type, $relid);
		$body = $this->replaceArg($template["message"], $uid, $type, $relid);
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 1, "", $ip);
			} else {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 0, "", $ip);
			}
		} else {
			if ($this->is_admin) {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"], 1, "", $ip);
			} else {
				email_log($uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"], 0, "", $ip);
			}
		}
		return $result;
	}
	public function sendEmailCode($email, $code, $admin = false, $admin_id = 0, $action = "verification code")
	{
		if (!$code) {
			return false;
		}
		if (!$email) {
			return false;
		}
		if (!$this->emailCodeSendAllowed($email)) {
			return false;
		}
		$system_language = get_system_lang();
		$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", $system_language)->where("name", "验证码")->where("disabled", 0)->find();
		if (empty($template)) {
			$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", "")->where("name", "验证码")->where("disabled", 0)->find();
		}
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
		if (!$template) {
			return false;
		}
		if ($admin) {
			$username = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
		} else {
			$username = \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->value("username");
		}
		$company_name = configuration("company_name") ?? "智简魔方";
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{USERNAME}"], [$company_name, $username], $template["subject"]);
		$action = config("verification_code")[$action];
		$str = ["{USERNAME}", "{CODE_ACTION}", "{CODE}", "{SYSTEM_COMPANYNAME}", "{SEND_TIME}", "{SYSTEM_EMAIL_LOGO_URL}"];
		$replace = [$username ?? $email, $action, $code, $company_name, date("Y-m-d H:i:s"), configuration("domain") . configuration("logo_url")];
		$subject = str_replace($str, $replace, $subject);
		$body = str_replace($str, $replace, $template["message"]);
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"]);
			}
		} else {
			if (empty($result["msg"])) {
				$result["msg"] = "";
			}
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"], 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"]);
			}
		}
		return $result;
	}
	private function checkEmailOperator($name)
	{
		$plugin = \App\Support\ThinkDbBridge::name("plugin")->field("name")->where("module", "mail")->where("status", 1)->where("name", $name)->select()->toArray();
		return $plugin;
	}
	public function sendEmailCode2($email, $code, $admin = false, $admin_id = 0, $action = "verification code")
	{
		if (!$code) {
			return false;
		}
		if (!$email) {
			return false;
		}
		if (!$this->emailCodeSendAllowed($email)) {
			return false;
		}
		$system_language = get_system_lang();
		$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", $system_language)->where("name", "验证码")->where("disabled", 0)->find();
		if (empty($template)) {
			$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", "")->where("name", "验证码")->where("disabled", 0)->find();
		}
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
		if (!$template) {
			return false;
		}
		$this->mailConfig();
		$this->mail->addAddress($email);
		if ($admin) {
			$username = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
		} else {
			$username = \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->value("username");
		}
		$company_name = configuration("company_name") ?? "智简魔方";
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{USERNAME}"], [$company_name, $username], $template["subject"]);
		$this->mail->Subject = $subject;
		$action = config("verification_code")[$action];
		if (!empty($template["attachments"])) {
			$attachments = explode(",", $template["attachments"]);
			foreach ($attachments as $attachment) {
				$originalName = $this->getOriginalName($attachment);
				$this->mail->AddAttachment(self::ATTACHMENTS_ADDRESS . $attachment, $originalName);
			}
		}
		$str = ["{USERNAME}", "{CODE_ACTION}", "{CODE}", "{SYSTEM_COMPANYNAME}", "{SEND_TIME}", "{SYSTEM_EMAIL_LOGO_URL}"];
		$replace = [$username ?? $email, $action, $code, $company_name, date("Y-m-d H:i:s"), configuration("domain") . configuration("logo_url")];
		$body = str_replace($str, $replace, $template["message"]);
		$this->mail->Body = $body;
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = $this->mail->send();
		if ($result) {
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"]);
			}
		} else {
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $this->mail->ErrorInfo, 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $this->mail->ErrorInfo);
			}
		}
		return $result;
	}
	private function emailCodeSendAllowed($email)
	{
		$params = ["channel" => "email", "email" => (string) $email];
		$pluginLimit = hook_one("email_code_send_limit", $params);
		if ($pluginLimit === false) {
			$pluginLimit = hook_one("sms_send_limit", $params);
		}
		return !is_array($pluginLimit) || intval($pluginLimit["status"] ?? 200) === 200;
	}
	public function sendEmailBind($email, $action = "bind email", $sync = false)
	{
		if (!$email) {
			return false;
		}
		$system_language = get_system_lang();
		$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", $system_language)->where("name", "邮箱绑定通知")->where("disabled", 0)->find();
		if (empty($template)) {
			$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", "")->where("name", "邮箱绑定通知")->where("disabled", 0)->find();
		}
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
		if (!$template) {
			return false;
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->find();
		$username = $client["username"];
		$phonenumber = $client["phonenumber"];
		$company_name = configuration("company_name") ?? "智简魔方";
		$subject = $template["subject"];
		$subject = str_replace(["{EPW_TYPE}", "{SYSTEM_COMPANYNAME}", "{USERNAME}"], [config("bind_email")[$action], $company_name, $username], $subject);
		$nickname = \App\Support\ThinkDbBridge::name("wechat_user")->where("id", $client["wechat_id"])->value("nickname");
		if ($action == "bind email") {
			$account = $email;
		} elseif ($action == "bing phone") {
			$account = $phonenumber;
		} else {
			$account = $nickname;
		}
		$str = ["{USERNAME}", "{EPW_TYPE}", "{EPW_ACCOUNT}", "{SYSTEM_COMPANYNAME}", "{SEND_TIME}", "{SYSTEM_EMAIL_LOGO_URL}"];
		$replace = [$username ?? $email, config("bind_email")[$action], $account, $company_name, date("Y-m-d H:i:s"), configuration("domain") . configuration("logo_url")];
		$subject = str_replace($str, $replace, $subject);
		$body = str_replace($str, $replace, $template["message"]);
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		hook("before_email_send", ["email" => $email, "subject" => $subject, "content" => $body]);
		$result = zjmfhook(ucfirst($email_operator), "mail", $_data, "send");
		if ($result["status"] == "success") {
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 1, "", 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"]);
			}
		} else {
			if ($this->is_admin) {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"], 1);
			} else {
				email_log(0, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], 0, $result["msg"]);
			}
		}
	}
	public function batchSendEmailBase($relids, $type, $subject = "", $cc = "", $bcc = "", $message = "", $attachments = "")
	{
		if (!is_array($relids)) {
			$relids = [$relids];
		}
		$allresult = [];
		foreach ($relids as $relid) {
			$result = $this->sendActivationMailBase($relid, $subject, $type, $cc, $bcc, $message, $attachments);
			if ($result) {
				$result = date("Y-m-d H:i:s") . "添加一个新的队列任务";
				\think\facade\Log::log(1, date("Y-m-d H:i:s") . "一个新的队列任务<br>");
			} else {
				$result = date("Y-m-d H:i:s") . "添加队列出错";
				\think\facade\Log::log(1, date("Y-m-d H:i:s") . "添加队列出错<br>");
			}
			array_push($allresult, $result);
		}
		return $allresult;
	}
	protected function sendActivationMailBase($relid, $subject = "", $type = "", $cc = "", $bcc = "", $message = "", $attachments = "")
	{
		$jobName = "app\\common\\job\\SendActivationMailBase";
		$data = ["relid" => $relid, "subject" => $subject, "type" => $type, "cc" => $cc, "bcc" => $bcc, "message" => $message, "attachments" => $attachments];
		$jobQueueName = "sendActivationMailBase";
		$result = \think\Queue::push($jobName, $data, $jobQueueName);
		return $result;
	}
	public function dealAttachements()
	{
	}
	/**
	 * @title 批量发送邮件(异步发送)
	 * @description 接口说明:批量发送邮件,
	 * @author wyh
	 * @param
	 *
	 *
	 */
	public function batchSendEmail($emails)
	{
		$allresult = [];
		foreach ($emails as $email) {
			$result = $this->sendActivationMail($email);
			if ($result) {
				$result = date("Y-m-d H:i:s") . "添加一个新的队列任务";
				\think\facade\Log::log(1, date("Y-m-d H:i:s") . "一个新的队列任务<br>");
			} else {
				$result = date("Y-m-d H:i:s") . "添加队列出错";
				\think\facade\Log::log(1, date("Y-m-d H:i:s") . "添加队列出错<br>");
			}
			array_push($allresult, $result);
		}
		return $allresult;
	}
	/**
	 * @param string $email 邮箱账号
	 */
	private function sendActivationMail($email = "")
	{
		$jobName = "app\\common\\job\\SendActivationMail";
		$data = ["email" => $email, "code" => mt_rand(100000, 999999), "time" => date("Y-m-d H:i:s")];
		$jobQueueName = "sendActivationMail";
		$result = \think\Queue::push($jobName, $data, $jobQueueName);
		return $result;
	}
	public function getBaseArg()
	{
		return app(TemplateVariables::class)->base();
	}
	public function getReplaceArg($type)
	{
		return app(TemplateVariables::class)->forType($type);
	}
	protected function replaceArg($content, $uid, $type, $relid)
	{
		if ($type == "admin") {
			$client = [];
		} else {
			$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		}
		$searchAdd1 = array_column($this->getReplaceArg("general"), "arg");
		$searchAdd2 = array_column($this->getBaseArg(), "arg");
		$searchBase = array_merge($searchAdd1, $searchAdd2);
		$replaceBase = [$client["username"] ?? "", $client["companyname"] ?? "", $client["email"] ?? "", !empty($client["lastlogin"]) ? date("Y-m-d H:i:s", $client["lastlogin"]) : "", $client["lastloginip"] ?? "", configuration("company_name") ?? "智简魔方", mt_rand(100000, 999999), date("Y-m-d"), configuration("domain"), configuration("system_url"), configuration("domain") . configuration("logo_url")];
		$content = str_replace($searchBase, $replaceBase, $content);
		return $this->getContent($content, $type, $relid);
	}
	protected function getContent($content, $type, $relid)
	{
		return app(NotificationTemplateRenderer::class)->renderContext($content, $type, $relid, array_column($this->getReplaceArg($type), "arg"));
	}

	public function replaceEmailContentParams($email_content = "", $client = [])
	{
		return app(LegacyContentRenderer::class)->renderForService($email_content, $client);
	}
	public function replaceEmailTpl($table_name = "email_tpl_replace")
	{
		return app(TemplateRepository::class)->replaceLegacyTable($table_name);
	}
}
