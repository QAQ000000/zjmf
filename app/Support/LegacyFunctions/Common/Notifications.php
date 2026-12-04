<?php

function getEmailTemplateByType($type)
{
	$allowedType = ["general", "product", "invoice", "support", "notification"];
	if (in_array($type, $allowedType)) {
		$template = \App\Support\ThinkDbBridge::name("email_templates")->field("id,name")->where("type", $type)->select();
		return $template;
	} else {
		return false;
	}
}

/**
 * @title 通知日志
 * @param .name:message type:string default: require:0 other: desc:信息内容
 * @param .name:to type:string default: require:0 other: desc:类型为sms时为手机号(带地区号eg: +86.1234567890),类型为email时为邮箱,类型为微信时，看着办
 * @param .name:type type:string default: require:0 other: desc:邮件(email), 短信(sms), 微信通知(wechat)
 * @param .name:subject type:string default: require:0 other: desc:主题(发送模板的名称)
 * @param .name:userid type:int default: require:0 other: desc:不传会获取gwt中的uid，默认0
 * @param .name:cc type:int default:email require:0 other: desc:抄送
 * @param .name:bcc type:int default:email require:0 other: desc:抄送
 */
function notify_log($message = "", $to = "", $type = "email", $subject = "", $userid = 0, $cc = "", $bcc = "")
{
	$uid = request()->uid ?: $userid;
	$idata = ["create_time" => time(), "to" => $to, "message" => $message, "type" => $type, "subject" => $subject, "uid" => $uid, "cc" => $cc, "bcc" => $bcc];
	\App\Support\ThinkDbBridge::name("notify_log")->insertGetId($idata);
}

function login_sms_remind($data)
{
	return app(\App\Services\Logic\ClientNotifications::class)->remindLogin($data);
}

/**
 * @param string $uid 接收人id
 * @param string $subject 主题
 * @param string $message 消息
 * @param string $to 接收人邮箱
 * @param string $cc
 * @param string $bcc
 * @param int $status 状态
 * @param string $fail_reason 失败理由
 * @param int $is_admin 是否是管理员
 * @param string $attachments 附件，以逗号分隔
 * @return int|string
 */
function email_log($uid = "", $subject = "", $message = "", $to = "", $cc = "", $bcc = "", $status = 1, $fail_reason = "", $is_admin = 0, $attachments = "", $ip = "")
{
	return \App\Support\ThinkDbBridge::name("email_log")->insert(["uid" => $uid, "subject" => $subject, "message" => $message, "create_time" => time(), "to" => $to, "cc" => $cc ?? "", "bcc" => $bcc ?? "", "status" => $status, "fail_reason" => empty($fail_reason) ? "" : $fail_reason, "is_admin" => $is_admin, "attachments" => $attachments, "ip" => !empty($ip) ? $ip : get_client_ip6(), "port" => get_remote_port()]);
}

function check_type_is_use($type, $uid, $sms)
{
	return app(\App\Services\Logic\ClientNotifications::class)->smsRecipient($type, $uid, $sms);
}

function sendmsglimit($phone)
{
	$pluginLimit = hook_one("sms_send_limit", ["phone" => (string) $phone]);
	if (is_array($pluginLimit) && intval($pluginLimit["status"] ?? 200) !== 200) {
		return $pluginLimit;
	}
	\App\Support\ThinkDbBridge::name("sendmsglimit")->where("ip", get_client_ip6())->where("time", "lt", strtotime(date("Y-m-d", time())))->delete();
	$sendmsgtimes = 30;
	$sendmsgphone = 5;
	$number = \App\Support\ThinkDbBridge::name("sendmsglimit")->where("ip", get_client_ip6())->group("phone")->where("time", "lt", strtotime(date("Y-m-d", strtotime("+1 day"))))->count();
	if ($sendmsgphone <= $number) {
		return ["status" => 400, "msg" => "同一个ip一天不能发送超过" . $sendmsgphone . "个手机"];
	}
	$number = \App\Support\ThinkDbBridge::name("sendmsglimit")->where("ip", get_client_ip6())->where("time", "lt", strtotime(date("Y-m-d", strtotime("+1 day"))))->count();
	if ($sendmsgtimes <= $number) {
		return ["status" => 400, "msg" => "同一个ip一天不能发送超过" . $sendmsgtimes . "次"];
	}
	return ["status" => 200, "msg" => "success"];
}

function getRate($method)
{
	$url = config("app.getRateUrl." . $method) ?? config("getRateUrl." . $method);
	$rawFeed = getcurlrequest($url);
	if ($method == "xml") {
		$rawFeed = explode("\n", $rawFeed);
		$exchangeRates = [];
		$exchangeRates["EUR"] = 1;
		foreach ($rawFeed as $line) {
			$line = trim($line);
			$matchString = "currency='";
			$pos1 = strpos($line, $matchString);
			if ($pos1) {
				$currencySymbol = substr($line, $pos1 + strlen($matchString), 3);
				$matchString = "rate='";
				$pos2 = strpos($line, $matchString);
				$rateString = substr($line, $pos2 + strlen($matchString));
				$pos3 = strpos($rateString, "'");
				$rate = substr($rateString, 0, $pos3);
				$exchangeRates[$currencySymbol] = $rate;
			}
		}
		return $exchangeRates;
	}
	if ($method == "json") {
		$decodedFeed = json_decode((string) $rawFeed);
		$exchangeRates = ($decodedFeed && isset($decodedFeed->rates)) ? (array) $decodedFeed->rates : [];
		return $exchangeRates;
	}
	exit;
}

function getReceiveAdmin()
{
	$arr = \App\Support\ThinkDbBridge::name("user")->field("id")->where("is_receive", 1)->where("id", ">", 1)->select()->toArray();
	return $arr;
}

function rangeTypeCheck($phone)
{
	$rangeType = preg_match("/^((\\+86)|(86))?[1][3456789][0-9]{9}\$/", $phone) ? 0 : 1;
	if ($rangeType == 0) {
		if (configuration("shd_allow_sms_send") == 0) {
			return ["status" => 400, "msg" => lang("国内短信功能已关闭")];
		}
	} elseif ($rangeType == 1) {
		if (configuration("shd_allow_sms_send_global") == 0) {
			return ["status" => 400, "msg" => lang("国际短信功能已关闭")];
		}
	}
	return true;
}

function sendGlobal()
{
	if (configuration("allow_login_register") == 1) {
		$allow = 1;
		if (configuration("shd_allow_sms_send_global") == 0) {
			$allow = 0;
		}
	} else {
		$allow = 0;
	}
	return $allow;
}
