<?php

namespace App\Http\Controllers\Admin;

use App\Services\Notifications\Batch\AudienceQueries;
use App\Services\Notifications\Batch\TemplateCatalogue;

/**
 * @title 营销信息
 * @description 接口说明
 */
class SendMessageBatchController extends GetUserController
{
	public $upload_dir = CMF_ROOT;
	// 进度日志目录：原值为 CMF_ROOT，拼接时缺少分隔符会落到项目根目录，
	// 改为 storage 下的专用目录并确保存在，避免 file_get_contents 读不到文件报错。
	public $progress_log;

	private $attachment_path;
	private $attachment_url;
	private $system_attachment_path;
	private $system_attachment_url;
	/** Channel labels; assigned in initialize(), declared here for PHP 8.2+. */
	protected $send_method = [];
	protected $type;
	public function initialize()
	{
		parent::initialize();
		// 进度日志目录：原 progress_log = CMF_ROOT 拼接时缺分隔符，会落到项目根目录
		$this->progress_log = storage_path("app/sms_batch_log") . DIRECTORY_SEPARATOR;
		if (!is_dir($this->progress_log)) {
			@mkdir($this->progress_log, 0755, true);
		}
		$this->send_method = ["email" => "邮件", "mobile" => "手机", "system" => "站内信"];
		$this->attachment_url = $this->request->host() . config("email_url");
		$this->attachment_path = config("email_attachments");
		$this->system_attachment_url = $this->request->host() . config("system_message_url");
		$this->system_attachment_path = config("system_message_attachments");
	}
	/**
	 * @title 获取营销推送筛选条件
	 * @desc 获取营销推送筛选条件
	 * @url /admin/sm_type
	 * @method  get
	 * @return  data -类型
	 * @return  group -客户分组
	 * @return  pgroup -产品分组
	 * @return  sale -销售
	 * @return  country -国家
	 * @return  language -语言
	 * @return  domainstatus -主机状态
	 * @return  api_type -接口类型
	 * @author lgd
	 * @version v1
	 */
	public function getSearchParams()
	{
		return jsonrule(app(AudienceQueries::class)->getSearchParams($this->send_method, $this->user, $this->str));
	}
	/**
	 * @title 营销信息-推送方式
	 * @desc 推送方式
	 * @url /admin/getSendMethod
	 * @method  get
	 * @version v1
	 */
	public function getSendMethod()
	{
		$method = [];
		foreach ($this->send_method as $key => $item) {
			$temp["name"] = $key;
			$temp["value"] = $item;
			$method[] = $temp;
		}
		$data = ["send_method" => $method];
		return jsonrule(["status" => 200, "msg" => "成功", "data" => $data]);
	}
	/**
	 * @title 短信模板列表
	 * @description 接口说明:短信模板列表
	 * @author lgd
	 * @url /admin/mobiletemplate_list
	 * @method GET
	 * @param name:send_type type:string require:1 default:clients other: desc:clients-按客户，clients_and_host-按商品
	 * @return  smsoperator:运营商@
	 * @return  templates:模板信息@
	 * @templates  id:ID
	 * @templates  template_id:模板ID(短信运营商提供)
	 * @templates  type:0大陆，1非大陆
	 * @templates  title:模板标题
	 * @templates  content:模板内容
	 * @templates  remark:备注
	 * @templates  status:0未提交审核，1正在审核，2审核通过，3未通过审核
	 * @return default:邮件默认
	 */
	public function mobiletemplateList()
	{
		return jsonrule(app(TemplateCatalogue::class)->mobiletemplateList());
	}
	/**
	 * @title 筛选客户集合
	 * @description 接口说明:筛选客户集合
	 * @param name:send_type type:int require:true default:1 other: desc:发送类型，clients-按客户，clients_and_host-按商品
	 * @param name:client_ids type:array require:false default: other: desc:客户id
	 * @param name:client_status type:array require:false default: other: desc:客户状态
	 * @param name:sale_ids type:array require:false default: other: desc:销售id
	 * @param name:country type:array require:false default: other: desc:国家
	 * @param name:language type:array require:false default: other: desc:语言
	 * @param name:reg_times type:array require:false default: other: desc:注册时间，reg_times[0]范围开始天数，reg_times[1]范围结束天数
	 * @param name:certifi_status type:array require:false default: other: desc:实名状态
	 * @param name:is_bind_phone type:int require:false default: other: desc:绑定手机：0-未绑定，1-绑定
	 * @param name:is_bind_email type:int require:false default: other: desc:绑定邮箱：0-未绑定，1-绑定
	 * @param name:product_ids type:array require:false default: other: desc:产品id
	 * @param name:interface_ids type:array require:false default: other: desc:接口id
	 * @param name:domainstatus type:array require:false default: other: desc:主机状态
	 *
	 * @url /admin/searchlist
	 * @method POST
	 *
	 * @return  id:客户id
	 * @return  username:客户姓名
	 * @return  mobile:客户电话
	 * @return  email:客户邮箱
	 * @return  host_id:主机id (筛选类型为 clients_and_host 时返回)
	 * @return  client_id:主机中的客户id，同id (筛选类型为 clients_and_host 时返回)
	 * @return  host_domain:主机名 (筛选类型为 clients_and_host 时返回)
	 * @return  product_name:产品名 (筛选类型为 clients_and_host 时返回)
	 * @return  productid:产品id (筛选类型为 clients_and_host 时返回)
	 *
	 *
	 * @return  client_count:客户总数
	 */
	public function searchList()
	{
		return jsonrule(app(AudienceQueries::class)->searchList($this->request->param(), $this->user, $this->str));
	}
	/**
	 * @title 邮件模板列表
	 * @description 接口说明:邮件模板列表
	 * @param .name:hid type:int require:0 default:1 other: desc:hostid
	 * @return .email_list:邮件列表信息(按type分组显示)
	 * @return .email_list.type:类型
	 * @return .email_list.name:名称
	 * @return .email_list.disabled:0显示默认，1隐藏
	 * @return .email_list.custom:0系统邮件默认，1自定义
	 * @return .default:邮件默认
	 * @author wyh
	 * @url /admin/emailtemplate_list
	 * @method GET
	 */
	public function emailtemplateList()
	{
		return jsonrule(app(TemplateCatalogue::class)->emailtemplateList($this->request->param()));
	}
	/**
	 * @title 营销推送方式下的 邮件模板参数
	 * @description 接口说明: 带发送方式请求
	 * @param name:send_type type:int require:true default:1 other: desc:发送类型，clients-按客户，clients_and_host-按商品
	 * @author wyh
	 * @url /admin/email_template_params
	 * @method GET
	 */
	public function getEmailTemplateParams()
	{
		return jsonrule(app(TemplateCatalogue::class)->getEmailTemplateParams($this->request->param()));
	}
	/**
	 * @title 邮件模板基本参数
	 * @description 接口说明:邮件模板基本参数
	 * @return .base_args:基础参数
	 * @return .combine:模板类型相关参数
	 * @author wyh
	 * @url /admin/edit_template
	 * @method GET
	 */
	public function editTemplate()
	{
		return jsonrule(app(TemplateCatalogue::class)->editTemplate($this->request->param()));
	}
	/**
	 * @title 批量发送营销信息
	 * @description 接口说明:发送邮件、短信、站内消息
	 * @author wyh
	 * @url /admin/sendmessage_post
	 * @method POST
	 * @param name:send_type type:array require:0 default:clients other: desc:发送类型，clients-按客户，clients_and_host-按商品
	 * @param name:send_mothod type:array require:1 default: other: desc:发送方式，email-邮件，mobile-手机，wechat-微信，system-站内信
	 *
	 * @param name:clients type:array require:1 default: other: desc:用户信息集，<br>send_type=clients，则包含用户基本信息<br>send_type=clients_and_host，则包含用户基本信息和产品信息
	 * /邮件参数
	 * @param name:email_subject type:string require:1 default: other: desc:邮件主题
	 * @param name:email_attachments type:array require:false default: other: desc:邮件附件
	 * @param name:email_message type:string require:1 default: other: desc:邮件内容
	 * /站内信参数
	 * @param name:system_subject type:string require:1 default: other: desc:站内信主题
	 * @param name:system_attachments type:array require:false default: other: desc:站内信附件
	 * @param name:system_message type:string require:1 default: other: desc:站内信内容
	 * /短信参数
	 * @param name:msgid type:int require:true default: other: desc:短信模板ID
	 * //其他参数
	 * @param name:is_market type:int require:false default:0 other: desc:营销信息：0-否，1-是
	 * @param name:repeat_sent type:int require:false default:0 other: desc:重复发送：0-否，1-是
	 * @param name:batch_num type:int require:false default:30 other: desc:批量发送个数
	 * @param name:delay_time type:int require:false default:10 other: desc:间隔时间,秒
	 */
	public function sendMessagePost()
	{
		// 授权检查已禁用：不再解析授权串
		if (!hasProSupportApp("marketingPush")) {
			return jsonrule(["status" => 400, "msg" => "免费版该功能不可用"]);
		}
		$param = $this->request->param();
		$param["is_market"] = $param["is_market"] ?? 1;
		$param["repeat_sent"] = $param["repeat_sent"] ?? 0;
		$param["batch_num"] = $param["batch_num"] ?? 30;
		$param["delay_time"] = $param["delay_time"] ?? 10;
		$param = $this->handleAttchmentsAddress($param);
		if (isset($param["status"]) && $param["status"] == 400) {
			return jsonrule($param);
		}
		$check_param_result = $this->checkPostSendParam($param);
		if ($check_param_result["status"] == 400) {
			return jsonrule($check_param_result);
		}
		$param = $this->checkFinalSendUser($param);
		if (empty($param["clients"])) {
			$msg_str = "接收的客户未开启营销信息推送开关，请在个人资料中开启后再发送";
			return jsonrule(["status" => 400, "msg" => $msg_str]);
		}
		$delay_time = $param["delay_time"];
		if (in_array("mobile", $param["send_mothod"])) {
			$template = \App\Support\ThinkDbBridge::name("message_template")->where("id", $param["msgid"])->find();
			if (empty($template)) {
				return jsonrule(["status" => 400, "msg" => lang("无效的短信模板参数")]);
			}
			if ($template["status"] != 2) {
				return jsonrule(["status" => 400, "msg" => lang("该短信模板未通过审核")]);
			}
		}
		$param["batch_num"] = 30;
		$message["batch_num"] = $param["batch_num"];
		$message["clients"] = $param["clients"];
		$message["delay_time"] = $param["delay_time"];
		$message["is_market"] = $param["is_market"];
		$message["repeat_sent"] = $param["repeat_sent"];
		$message["request_time"] = $param["request_time"];
		$message["send_type"] = $param["send_type"];
		$curl_multi_data = [];
		foreach ($param["send_mothod"] as $send_type_key => $send_type) {
			switch ($send_type) {
				case "email":
					if (configuration("shd_allow_email_send") == 1) {
						$email_message = [];
						$email_message = $message;
						$email_message["email_subject"] = $param["email_subject"] ?? "";
						$email_message["email_attachments"] = $param["email_attachments"] ?? "";
						$email_message["email_message"] = $param["email_message"] ?? "";
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async_email_message", "data" => $email_message];
					}
					break;
				case "mobile":
					if (configuration("shd_allow_sms_send") == 1) {
						$sms_message = [];
						$sms_message = $message;
						$sms_message["msgid"] = $param["msgid"];
						$sms_message["template"] = $template;
						$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms_message", "data" => $sms_message];
					}
					break;
				case "system":
					$system_message = [];
					$system_message = $message;
					$system_message["system_subject"] = $param["system_subject"] ?? "";
					$system_message["system_attachments"] = $param["system_attachments"] ?? "";
					$system_message["system_message"] = $param["system_message"] ?? "";
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async_system_message", "data" => $system_message];
					break;
				default:
					break;
			}
		}
		if (count($curl_multi_data) > 0) {
			asyncCurlMulti($curl_multi_data);
		}
		return jsonrule(["status" => 200, "msg" => lang("队列发送中，请查看发送日志")]);
	}
	/**
	 * 检查最终符合规则的用户
	 */
	private function checkFinalSendUser($param)
	{
		return app(AudienceQueries::class)->checkFinalSendUser($param);
	}
	/**
	 * 发送模式下的数据检查
	 * @param array $param
	 * @return \think\Response
	 */
	private function checkPostSendParam($param = [])
	{
		if (in_array("system", $param["send_mothod"])) {
			if (empty($param["system_subject"])) {
				return ["status" => 400, "msg" => "站内信缺少标题"];
			}
			if (empty($param["system_message"])) {
				return ["status" => 400, "msg" => "站内信缺少正文内容"];
			}
		}
		if (empty($param["msgid"]) && in_array("mobile", $param["send_mothod"])) {
			return ["status" => 400, "msg" => "短信缺少短信模板"];
		}
		if (in_array("email", $param["send_mothod"])) {
			if (empty($param["email_subject"])) {
				return ["status" => 400, "msg" => "邮件缺少标题"];
			}
			if (empty($param["email_message"])) {
				return ["status" => 400, "msg" => "邮件缺少正文内容"];
			}
		}
		if (!in_array($param["is_market"], [0, 1])) {
			return ["status" => 400, "msg" => "无效的消息类型参数"];
		}
		if (!in_array($param["repeat_sent"], [0, 1])) {
			return ["status" => 400, "msg" => "无效的重复发送参数"];
		}
		if (!is_numeric($param["batch_num"]) || $param["batch_num"] < 0) {
			return ["status" => 400, "msg" => "无效的批量发送个数参数"];
		}
		if (!is_numeric($param["delay_time"]) || $param["delay_time"] < 0) {
			return ["status" => 400, "msg" => "无效的间隔时间参数"];
		}
		return ["status" => 200, "msg" => "check_ok"];
	}
	/**
	 * 处理附件，返回附件地址
	 * @param $param
	 * @return \think\Response
	 */
	private function handleAttchmentsAddress($param = [])
	{
		$upload = new \app\common\logic\Upload();
		if ($param["system_attachments"] && in_array("system", $param["send_mothod"])) {
			$tmp = $upload->moveTo($param["system_attachments"], $this->system_attachment_path);
			if (isset($tmp["error"])) {
				return ["status" => 400, "msg" => $tmp["error"]];
			}
			$param["system_attachments"] = is_array($tmp) ? implode(",", $tmp) : $tmp;
		}
		if ($param["email_attachments"] && in_array("email", $param["send_mothod"])) {
			$tmp = $upload->moveTo($param["email_attachments"], $this->attachment_path);
			if (isset($tmp["error"])) {
				return ["status" => 400, "msg" => $tmp["error"]];
			}
			$param["email_attachments"] = is_array($tmp) ? implode(",", $tmp) : $tmp;
		}
		return $param;
	}
	/**
	 * 发送手机短信逻辑处理
	 * @param array $param
	 * @return \think\Response
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 */
	private function checkForbiddenSmsPlate($send_type = "clients", $message_template_link_name = "")
	{
		if ($send_type == "clients") {
			$forbidden_sms_name = ["generated_invoice", "invoice_pay", "invoice_overdue_pay", "submit_ticket", "ticket_reply", "host_suspend", "unpay_invoice", "order_refund", "invoice_payment_confirmation", "second_renew_product_reminder", "renew_product_reminder", "third_invoice_payment_reminder", "second_invoice_payment_reminder", "first_invoice_payment_reminder", "new_order_notice", "default_product_welcome", "service_termination_notification", "service_unsuspension_notification", "support_ticket_auto_close_notification", "support_ticket_opened", "email_bond_notice"];
			if (in_array($message_template_link_name, $forbidden_sms_name)) {
				return ["status" => 400, "msg" => "不能使用该短信模板,缺少相关信息"];
			}
		} elseif ($send_type == "clients_and_host") {
			$forbidden_sms_name = ["generated_invoice", "invoice_pay", "invoice_overdue_pay", "submit_ticket", "ticket_reply", "host_suspend", "unpay_invoice", "order_refund", "invoice_payment_confirmation", "default_product_welcome", "support_ticket_auto_close_notification", "support_ticket_opened", "email_bond_notice"];
			if (in_array($message_template_link_name, $forbidden_sms_name)) {
				return ["status" => 400, "msg" => "不能使用该短信模板,缺少相关信息"];
			}
		}
		return ["status" => 200, "msg" => "check_sms_template_ok"];
	}
	/**
	 * 发送短信息前的各种操作
	 * @param array $send_client 发送短信的客户信息
	 * @param string $send_type 推送营销信息的方式：clients-客户，clients_and_host-商品
	 * @param string $msgid 短信模板id
	 * @param $message_template_link
	 * @param $temp
	 * @param $type
	 * @return array
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 */
	public function sendSmsBefore($send_client = [], $send_type = "clients", $msgid = "", $template = "", $sms_operator = "", $send_sync = false, $delay_time = 0)
	{
		$user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $send_client["id"])->find();
		$host = [];
		$order = [];
		if ($send_type == "clients_and_host") {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.productid,a.domain,a.domainstatus,a.regdate,b.welcome_email,b.type,c.email,a.billingcycle,a.nextduedate,a.billingcycle")->field("b.pay_type,b.name,a.dedicatedip,a.username,a.password,a.os,a.assignedips,a.create_time,a.nextinvoicedate")->field("a.termination_date,a.port")->leftJoin("products b", "a.productid=b.id")->leftJoin("clients c", "a.uid=c.id")->where("a.id", $send_client["host_id"])->find();
			$order = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftJoin("invoices i", "i.id = o.invoiceid")->leftJoin("invoice_items im", "i.id = im.invoice_id")->where("im.rel_id", $send_client["host_id"])->field("o.create_time,o.id,o.amount,i.paid_time,o.invoiceid,i.subtotal")->find();
		}
		$newvar = $this->replaceSMSContentParams($user_info, $host, $template, $sms_operator, $order);
		$sms = new \app\common\logic\Sms();
		$result = $sms->sendSmsForMarerking($send_client["mobile"], $msgid, $newvar, $send_sync, $send_client["id"], $delay_time, true);
		if (!$send_sync) {
			$result_status = $result["status"] == 200 ? true : false;
		} else {
			$result_status = $result;
		}
		if ($result_status) {
			return ["status" => 200, "msg" => lang("发送成功,请注意查收")];
		} else {
			return ["status" => 400, "msg" => lang("发送失败,失败原因:") . $result["msg"]];
		}
	}
	/**
	 * 替换邮件参数信息
	 */
	private function replaceEmailContentParams($email_content = "", $client = [])
	{
		return app(\App\Services\Notifications\Email\LegacyContentRenderer::class)->renderForBulk($email_content, $client);
	}
	/**
	 * 替换短信模板中的参数信息
	 */
	private function replaceSMSContentParams($user_info, $host, $template, $sms_operator, $order)
	{
		$template_content = $template["content"];
		if ($sms_operator == "submail") {
			preg_match_all("/(?<=@var\\()[^\\)]+/", $template_content, $matches);
		}
		if ($sms_operator == "aliyun") {
			preg_match_all("/(?<=\\\$\\{)[^\\}]+/", $template_content, $matches);
		}
		$admin_id = session("ADMIN_ID");
		$admin_info = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
		$var = $matches[0];
		$newvar = [];
		foreach ($var as $key => $value) {
			$key = $value;
			switch ($value) {
				case "system_companyname":
					$v = configuration("company_name");
					break;
				case "code":
					$v = mt_rand(100000, 999999);
					break;
				case "send_time":
					$v = date("Y-m-d H:i:s");
					break;
				case "system_url":
					$v = configuration("system_url") . "/admin";
					break;
				case "system_ewb_url":
					$v = configuration("system_url");
					break;
				case "system_email_logo_url":
					$v = configuration("logo_url_home");
					break;
				case "username":
					$v = $user_info["username"];
					break;
				case "account":
					$v = $user_info["username"] . "(" . $user_info["phonenumber"] . ")";
					break;
				case "user_company":
					$v = $user_info["companyname"];
					break;
				case "account_email":
					$v = $user_info["email"];
					break;
				case "login_data_time":
					$v = date("Y-m-d H:i:s", $user_info["lastlogin"]);
					break;
				case "action_ip":
					$v = $user_info["lastloginip"];
					break;
				case "time":
					$v = date("Y-m-d H:i:s", $user_info["lastlogin"]);
					break;
				case "epw_type":
					$v = "手机";
					break;
				case "epw_account":
					$v = $user_info["phonenumber"];
					break;
				case "address":
					$v = $user_info["lastloginip"];
					break;
				case "admin_account_name":
					$v = $admin_info["user_login"];
					break;
				case "admin_login_data_time":
					$v = date("Y-m-d H:i:s", $admin_info["last_act_time"]);
					break;
				case "admin_action_ip":
					$v = $admin_info["last_login_ip"];
					break;
				case "product_name":
					$v = $host["name"];
					break;
				case "hostname":
					$v = $host["domain"];
					break;
				case "product_user":
					$v = $host["username"];
					break;
				case "product_passwd":
					$v = aesPasswordDecode($host["password"]);
					break;
				case "product_mainip":
					$v = $host["dedicatedip"];
					$v .= $host["port"] ? ":" . $host["port"] : "";
					break;
				case "product_dcimbms_os":
					$v = $host["os"];
					break;
				case "product_addonip":
					$v = $host["assignedips"];
					break;
				case "product_first_time":
					$v = date("Y-m-d H:i:s", $host["create_time"]);
					break;
				case "product_end_time":
					$v = date("Y-m-d H:i:s", $host["nextduedate"]);
					break;
				case "product_binlly_cycle":
					$billing_cycle = config("billing_cycle");
					$v = $billing_cycle[$host["billingcycle"]];
					break;
				case "order_create_time":
					$v = date("Y-m-d H:i:s", $order["create_time"]);
					break;
				case "order_id":
					$v = $order["id"];
					break;
				case "order_total_fee":
					$v = $order["amount"];
					break;
				case "invoice_paid_time":
					$v = date("Y-m-d H:i:s", $order["paid_time"]);
					break;
				case "invoiceid":
					$v = $order["invoiceid"];
					break;
				case "total":
					$v = $order["subtotal"];
					break;
				case "product_terminate_time":
					$v = date("Y-m-d H:i:s", $host["nextduedate"]);
					break;
				default:
					break;
			}
			$newvar[$key] = $v;
		}
		return $newvar;
	}
	/**
	 * 发送站内信逻辑处理
	 * @param array $param
	 */
	public function update_smslog($data, $rpwd)
	{
		file_put_contents($this->progress_log . $rpwd . "_sms_log.log", $data . "\n");
	}
	public function get_smslog($ideny)
	{
		$file = $this->progress_log . $ideny . "_sms_log.log";
		return is_file($file) ? (string) file_get_contents($file) : "";
	}
	/**
	 * @title 获取进度
	 * @description 获取进度
	 * @param .name:identy type:string require:0 default:1 other: desc:标识符
	 * @return .total:总数
	 * @return .done:已完成
	 * @return .done:成功
	 * @return .fail:失败
	 * @author lgd
	 * @url /admin/get_progress
	 * @method GET
	 */
	public function getProgress()
	{
		$param = $this->request->param();
		$ideny = $param["identy"] ?? "";
		$ideny = "H4fHuq9B";
		$file = $this->progress_log . $ideny . "_sms_log.log";
		// 进度文件尚未生成（未开始发送）时返回空串，避免 file_get_contents 报错
		return is_file($file) ? (string) file_get_contents($file) : "";
	}
}
