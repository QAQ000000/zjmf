<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Services\Notifications\Email\InvoiceMailContext;
use App\Services\Notifications\Email\LegacyContentRenderer;
use App\Services\Notifications\Email\NotificationTemplateRenderer;
use App\Services\Notifications\Email\TemplateRecipients;
use App\Services\Notifications\Email\TemplateRepository;
use App\Services\Notifications\Email\TemplateVariables;
use App\Services\Notifications\HostPasswordRedaction;
use Closure;

class Email
{
	const ATTACHMENTS_ADDRESS = "./upload/common/email/";
	private $isDebug = 0;
	public $mail;
	public $is_admin = false;
	public bool $reportDeliveryStatus = false;
	private ?HostPasswordRedaction $passwordRedaction = null;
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
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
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
			\think\Queue::later($delay_time, "app\\common\\job\\SendActivationMarketing", json_encode($param), "SendActivationMarketing");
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
		$redaction = $this->passwordRedaction ?? new HostPasswordRedaction();
		[$subject, $body] = $this->renderForDelivery($subject, $message, $uid, $type, $relid, $redaction);
		$this->mail->Subject = $subject;
		$_data["email"] = $email;
		$_data["attachments"] = $attachments;
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		$result = $redaction->send(static fn () => zjmfhook(ucfirst($email_operator), "mail", $_data, "send"));
		$this->logRenderedMail($redaction, $result, $uid, $subject, $body, $email, $cc, $bcc, $attachments);
		if ($result["status"] != "success") {
			$result["error"] = $result["msg"];
		}
		return $result;
	}
	public function sendEmailBase($relid, $name, $type = "product", $sync = false, $admin = false, $cc = "", $bcc = "", $message = "", $attachments = "", $adminid = "", $ip = "", int $invoiceId = 0)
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
			if ($type === "invoice" && $invoiceId > 0) {
				$param["invoice_id"] = $invoiceId;
			}
			SendMailJob::dispatch($param);
			return true;
		}
		if ($type === "invoice" && $invoiceId > 0) {
			$relid = new InvoiceMailContext((int) $relid, $invoiceId);
		}
		return $this->sendEmailBaseFinal($relid, $name, $type, $sync, $admin, $cc, $bcc, $message, $attachments, $adminid, $ip);
	}
	public function sendEmailBaseFinal($relid, $name, $type = "product", $sync = false, $admin = false, $cc = "", $bcc = "", $message = "", $attachments = "", $adminid = "", $ip = "")
	{
		// Earlier queued credit bills carried an invoice ID under the host-based type.
		if ($type === "invoice" && $name === "信用额账单已生成" && !($relid instanceof InvoiceMailContext)) {
			$type = "credit_limit";
		}
		$uid = $this->getUid($type, $relid);
		if (!$uid && in_array($type, ["invoice", "credit_limit"], true)) {
			return $this->reportDeliveryStatus ? ["status" => "skipped"] : false;
		}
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
		$redaction = new HostPasswordRedaction(hideContent: $message !== "" && in_array($type, ["product", "invoice"], true));
		$message = empty($message) ? $template["message"] : $message;
		[$subject, $body] = $this->renderForDelivery($subject, $message, $uid, $type, $relid, $redaction);
		if ($type == "admin" || $admin) {
			$body = str_replace(["{ADMIN_ACCOUNT_NAME}"], [$admin["user_login"] ?? "admin"], $body);
		}
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		if (!$this->checkEmailOperator($email_operator)) {
			return $this->reportDeliveryStatus ? ["status" => "skipped"] : false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		$result = $redaction->send(static fn () => zjmfhook(ucfirst($email_operator), "mail", $_data, "send"));
		if (!is_array($result) || !isset($result["status"])) {
			return false;
		}
		$this->logRenderedMail($redaction, $result, $uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], "", $ip);
		return $result;
	}
	public function sendEmail($templateId, $relid, $ip = "", int $invoiceId = 0)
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
		if ($invoiceId > 0) {
			if ($type !== "invoice") {
				return false;
			}
			if ($relid) {
				$relid = new InvoiceMailContext((int) $relid, $invoiceId);
			} else {
				$type = "credit_limit";
				$relid = $invoiceId;
			}
		}
		$uid = $this->getUid($type, $relid);
		$email = $this->getEmail($uid);
		if (!$email) {
			return false;
		}
		if ($type == "product" || $type == "invoice") {
			$hostId = $relid instanceof InvoiceMailContext ? $relid->hostId : $relid;
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("b.name")->leftJoin("products b", "a.productid=b.id")->where("a.id", $hostId)->where("a.uid", $uid)->find();
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		$subject = str_replace(["{SYSTEM_COMPANYNAME}", "{PRODUCT_NAME}", "{USERNAME}"], [configuration("company_name") ?? "智简魔方", $host["name"] ?? "", $clients["username"] ?: ""], $template["subject"]);
		$redaction = new HostPasswordRedaction();
		[$subject, $body] = $this->renderForDelivery($subject, $template["message"], $uid, $type, $relid, $redaction);
		$_data["email"] = $email;
		$_data["attachments"] = $template["attachments"];
		$_data["content"] = $body;
		$_data["subject"] = $subject;
		$email_operator = configuration("email_operator");
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
		$result = $redaction->send(static fn () => zjmfhook(ucfirst($email_operator), "mail", $_data, "send"));
		$this->logRenderedMail($redaction, $result, $uid, $subject, $body, $email, $template["copyto"], $template["blind_copy_to"], "", $ip);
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
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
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
	public function sendEmailBind($email, $action = "bind email", $sync = false)
	{
		app(\App\Services\Bots\BotAccountNotifications::class)->accountBound(
			(int) request()->attributes->get("uid", 0), (string) $action);
		if (!$email) {
			return false;
		}
		$system_language = get_system_lang();
		$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", $system_language)->where("name", "邮箱绑定通知")->where("disabled", 0)->find();
		if (empty($template)) {
			$template = \App\Support\ThinkDbBridge::name("email_templates")->where("language", "")->where("name", "邮箱绑定通知")->where("disabled", 0)->find();
		}
		if (!$template) {
			return false;
		}
		$template = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $template);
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
		if (!$this->checkEmailOperator($email_operator)) {
			return false;
		}
		$_data["config"] = pluginConfig(ucfirst($email_operator), "mail");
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
	public function withHostPasswordRedaction(HostPasswordRedaction $redaction, Closure $send): mixed
	{
		$previous = $this->passwordRedaction;
		$this->passwordRedaction = $redaction;
		try {
			return $send();
		} finally {
			$this->passwordRedaction = $previous;
		}
	}

	private function renderForDelivery($subject, $message, $uid, $type, $relid, HostPasswordRedaction $redaction): array
	{
		$relid = InvoiceMailContext::forRecipient($type, $relid, (int) $uid);
		return $this->withHostPasswordRedaction($redaction, fn () => [
			$this->replaceArg($subject, $uid, $type, $relid), $this->replaceArg($message, $uid, $type, $relid),
		]);
	}

	private function logRenderedMail(HostPasswordRedaction $redaction, $result, $uid, $subject, $body, $email, $cc, $bcc, $attachments, $ip = ""): void
	{
		$sent = $result["status"] == "success";
		email_log($uid, $redaction->redact($subject), $redaction->redact($body), $email, $cc, $bcc, (int) $sent,
			$sent ? "" : $redaction->failure($result["msg"] ?? ""), (int) $this->is_admin, $attachments, $ip);
	}

	protected function replaceArg($content, $uid, $type, $relid)
	{
		$content = app(\App\Services\Notifications\Email\TemplateMessageRenderer::class)->base($content, $uid, $type);
		return $this->getContent($content, $type, $relid);
	}
	protected function getContent($content, $type, $relid)
	{
		return app(NotificationTemplateRenderer::class)->renderContext($content, $type, $relid, array_column($this->getReplaceArg($type), "arg"), $this->passwordRedaction);
	}

	public function replaceEmailContentParams($email_content = "", $client = [])
	{
		return app(LegacyContentRenderer::class)->renderForService($email_content, $client, $this->passwordRedaction);
	}
	public function replaceEmailTpl($table_name = "email_tpl_replace")
	{
		return app(TemplateRepository::class)->replaceLegacyTable($table_name);
	}
}
