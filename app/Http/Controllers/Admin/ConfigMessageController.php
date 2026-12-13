<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminMessageDelivery;
use App\Services\Admin\SmsTemplateAssignments;
use App\Services\Logic\SmsTemplateApproval;
use App\Support\LogListSort;

/**
 * @title 短信模块及模板配置
 * @description 接口说明:短信模块及模板配置
 */
class ConfigMessageController extends AdminBaseController
{
	private $validate;
	public function initialize()
	{
		parent::initialize();
		$this->validate = new \app\admin\validate\ConfigMessageValidate();
	}
	/**
	 * @title 手机短信配置页面
	 * @description 接口说明:手机短信配置页面
	 * @author wyh
	 * @url /admin/config_message/config_mobile
	 * @method GET
	 * @return .shd_allow_sms_send:开启国内短信设置
	 * @return .shd_allow_sms_send_global:开启国际短信设置
	 * @return .sms_operator:国内手机运营商
	 * @return .sms_operator_global:国际手机运营商
	 * @return .sms_operator_list:短信商列表
	 */
	public function configMobile()
	{
		$res = [];
		$res["status"] = 200;
		$res["msg"] = lang("SUCCESS MESSAGE");
		$data = [];
		$data["shd_allow_sms_send"] = configuration("shd_allow_sms_send") ? 1 : 0;
		$data["shd_allow_sms_send_global"] = configuration("shd_allow_sms_send_global") ? 1 : 0;
		$data["sms_operator"] = configuration("sms_operator");
		$data["sms_operator_global"] = configuration("sms_operator_global");
		$data["sms_operator_list"] = app(SmsTemplateAssignments::class)->operators();
		$res["msg_config"] = $data;
		return jsonrule($res);
	}
	/**
	 * @title 手机短信配置页面提交
	 * @description 接口说明:手机短信配置页面提交
	 * @author wyh
	 * @url /admin/config_message/config_mobile_post
	 * @method POST
	 * @param .name:shd_allow_sms_send_cn type:int require:1 default:1 other: desc:国内短信开关
	 * @param .name:shd_allow_sms_send_global type:int require:1 default:1 other: desc:国际短信开关
	 * @param .name:sms_operator type:int require:1 default:1 other: desc:短信发送接口
	 */
	public function configMobilePost()
	{
		if ($this->request->isPost()) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 模板首页
	 * @description 接口说明:模板首页,搜索功能(按ID搜索，按关键字搜索)；按短信运营商：aliyun或者submail分成双页
	 * @author wyh
	 * @url /admin/config_message/template_list
	 * @method GET
	 * @param .name:sms_operator type:string require:0 default:1 other: desc:短信运营商：aliyun(默认)或者submail
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:1 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:1 other: desc:排序字段('id','template_id','type','title','content','status')
	 * @param .name:order_method type:string require:1 default:1 other: desc:排序方式:asc desc
	 * @param .name:template_id type:string require:0 default:1 other: desc:模板ID(短信运营商提供)搜索
	 * @param .name:title type:string require:0 default:1 other: desc:模板标题（搜索）
	 * @return  smsoperator:运营商@
	 * @return  templates:模板信息@
	 * @templates  id:ID
	 * @templates  template_id:模板ID(短信运营商提供)
	 * @templates  type:0大陆，1非大陆
	 * @templates  title:模板标题
	 * @templates  content:模板内容
	 * @templates  remark:备注
	 * @templates  status:0未提交审核，1正在审核，2审核通过，3未通过审核
	 */
	public function templateList(?array $filters = null)
	{
		$data = $filters ?? $this->request->param();
		$page = isset($data["page"]) && !empty($data["page"]) ? intval($data["page"]) : 1;
		$limit = isset($data["limit"]) && !empty($data["limit"]) ? intval($data["limit"]) : config("limit");
		$sort = LogListSort::resolveAdminList($data, ["id", "template_id", "type" => "range_type", "range_type", "title", "content", "status"], "id", "asc");
		if ($sort === null) {
			return jsonrule(["status" => 400, "msg" => lang("OERDER_FIELD_ERROR")]);
		}
		[$order, $order_method] = $sort;
		$sms_operator = \App\Support\ThinkDbBridge::name("configuration")->where("setting", "sms_operator")->value("value");
		$smsoperator = isset($data["sms_operator"]) && !empty($data["sms_operator"]) ? strtolower(trim($data["sms_operator"])) : $sms_operator;
		$count = \App\Support\ThinkDbBridge::name("message_template")->where("sms_operator", $smsoperator)->where(function (\think\db\Query $query) use($data) {
			if (!empty($data["template_id"])) {
				$template_id = strtolower(trim($data["template_id"]));
				$query->where("template_id", "like", "%{$template_id}%");
			}
			if (!empty($data["title"])) {
				$keyword = strtolower(trim($data["title"]));
				$query->where("title", "like", "%{$keyword}%");
			}
		})->count();
		$templates = \App\Support\ThinkDbBridge::name("message_template")->where("sms_operator", $smsoperator)->where(function (\think\db\Query $query) use($data) {
			if (!empty($data["template_id"])) {
				$template_id = strtolower(trim($data["template_id"]));
				$query->where("template_id", $template_id);
			}
			if (!empty($data["title"])) {
				$keyword = strtolower(trim($data["title"]));
				$query->where("title", "like", "%{$keyword}%");
			}
		})->limit($limit * ($page - 1), $limit)->order($order, $order_method)->select();
		$templatesfilter = [];
		foreach ($templates as $key => $template) {
			$templatesfilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $template);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $count, "templates" => $templatesfilter, "data" => app(SmsTemplateAssignments::class)->operators()]);
	}
	public function updateTemStatus(?array $filters = null)
	{
		$data = $filters ?? $this->request->param();
		$smsoperator = isset($data["sms_operator"]) && !empty($data["sms_operator"]) ? strtolower(trim($data["sms_operator"])) : configuration("sms_operator");
		$result = SmsTemplateApproval::refresh($smsoperator, $this->lang);
		if ($result) {
			return json(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		} else {
			return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}
	}
	/**
	 * @title 创建模板页面
	 * @description 接口说明:创建模板页面
	 * @author wyh
	 * @url /admin/config_message/create_template_page
	 * @method GET
	 */
	public function createTemplatePage()
	{
		$emailarg = new \app\common\logic\Sms();
		$emailarg->is_admin = true;
		$argsbase = $emailarg->getBaseArgphone();
		$argsarray["general"] = $emailarg->getReplaceArgphone("general");
		$argsarray["product"] = $emailarg->getReplaceArgphone("product");
		$argsarray["support"] = $emailarg->getReplaceArgphone("support");
		$argsarray["notification"] = $emailarg->getReplaceArgphone("notification");
		$argsarray["admin"] = $emailarg->getReplaceArgphone("admin");
		return jsonrule(["status" => 200, "base_args" => $argsbase, "combine" => $argsarray, "msg" => lang("SUCCESS MESSAGE"), "data" => config("message_template_type"), "allowedSmsOperator" => app(SmsTemplateAssignments::class)->operators()]);
	}
	/**
	 * @title 创建模板页面可用参数
	 * @description 接口说明:创建模板页面可用参数
	 * @author xiong
	 * @url /admin/config_message/get_template_desc
	 * @method GET
	 * @param .name:name type:string require:1 default: other: desc:短信模块名字
	 */
	public function getTemplateDesc()
	{
		$params = $this->request->param();
		$description = zjmfhook(ucfirst($params["name"] ?? ""), "sms", "", "description");
		$descriptionTemplate = zjmfhook(ucfirst($params["name"] ?? ""), "sms", "", "descriptionTemplate");
		return jsonrule(["status" => 200, "description" => $description ?: "", "descriptionTemplate" => $descriptionTemplate ?: ["cn" => "", "global" => "", "cnpro" => ""], "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 创建模板
	 * @description 接口说明:创建模板
	 * @author wyh
	 * @url /admin/config_message/create_template
	 * @method POST
	 * @param .name:range_type type:int require:1 default:1 other: desc:0大陆，1非大陆,2营销
	 * @param .name:sms_operator type:int require:1 default:1 other: desc:短信运营商：aliyun或者submail smsbao
	 * @param .name:title type:int require:1 default:1 other: desc:标题
	 * @param .name:content type:int require:1 default:1 other: desc:内容
	 * @param .name:remark type:int require:0 default:1 other: desc:备注
	 */
	public function createTemplate()
	{
		if ($this->request->isPost()) {
			$param = $this->request->only(["range_type", "sms_operator", "title", "content", "remark"]);
			$param = array_map("trim", $param);
			if (!$this->validate->scene("template_message")->check($param)) {
				return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
			}
			$temp = [];
			$sms_operator = $param["sms_operator"];
			$param["template_id"] = "";
			$param["status"] = 0;
			$param["create_time"] = time();
			$temp_id = \App\Support\ThinkDbBridge::name("message_template")->insertGetId($param);
			if ($temp_id) {
				active_log(sprintf($this->lang["ConfigMessage_admin_create"], $temp_id));
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 更新模板页面
	 * @description 接口说明:更新模板页面
	 * @author wyh
	 * @url /admin/config_message/update_template/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:ID
	 * @return .temp:模板信息
	 * @return .temp.range_type:0大陆，1非大陆
	 */
	public function updateTemplate()
	{
		$params = $this->request->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$temp = \App\Support\ThinkDbBridge::name("message_template")->field("id,template_id,range_type,sms_operator,title,content,remark,status")->where("id", $id)->find();
		if (isset($temp["status"]) && $temp["status"] == 1) {
			return jsonrule(["status" => 400, "msg" => lang("MESSAGE_TEMPLATE_CHECK_ING")]);
		}
		$status = [["id" => 0, "name" => "未提交审核"], ["id" => 1, "name" => "正在审核"], ["id" => 2, "name" => "审核通过"], ["id" => 3, "name" => "未通过审核"]];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "temp" => $temp, "status" => $status]);
	}
	/**
	 * @title 更新模板页面
	 * @description 接口说明:更新模板页面
	 * @author wyh
	 * @url /admin/config_message/update_template_post
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:模板ID
	 * @param .name:range_type type:int require:1 default:1 other: desc:0大陆，1非大陆
	 * @param .name:sms_operator type:int require:1 default:1 other: desc:短信运营商：aliyun或者submail
	 * @param .name:title type:int require:1 default:1 other: desc:标题
	 * @param .name:content type:int require:1 default:1 other: desc:内容
	 * @param .name:remark type:int require:1 default:1 other: desc:备注
	 * @param .name:status type:int require:1 default:1 other: desc:状态
	 */
	public function updateTemplatePost()
	{
		if ($this->request->isPost()) {
			$param = $this->request->only(["id", "template_id", "range_type", "sms_operator", "title", "content", "remark", "status"]);
			$param = array_map("trim", $param);
			$id = isset($param["id"]) ? intval($param["id"]) : "";
			if (!$id) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if (!$this->validate->scene("template_message")->check($param)) {
				return jsonrule(["status" => 400, "msg" => $this->validate->getError()]);
			}
			$template = \App\Support\ThinkDbBridge::name("message_template")->where("id", $id)->find();
			$temp_id = $template["template_id"];
			$type = $template["sms_operator"];
			$sms["config"] = pluginConfig(ucfirst($type), "sms");
			$sms["template_id"] = $param["template_id"];
			$sms["title"] = $param["title"];
			$sms["content"] = $param["content"];
			$sms["remark"] = $param["remark"];
			if (!empty($temp_id) || !empty($param["template_id"])) {
				if ($param["range_type"] == 0) {
					$putTemplate = "putCnTemplate";
				} elseif ($param["range_type"] == 1) {
					$putTemplate = "putGlobalTemplate";
				} elseif ($param["range_type"] == 2) {
					$putTemplate = "putCnProTemplate";
				}
				$result = zjmfhook(ucfirst($type), "sms", $sms, $putTemplate);
				if ($result["status"] == "success") {
					$param["update_time"] = time();
					$param["status"] = $result["template"]["template_status"] ?: 1;
					$res = \App\Support\ThinkDbBridge::name("message_template")->where("id", $id)->update($param);
					if ($res) {
						active_log(sprintf($this->lang["ConfigMessage_admin_edit"], $temp_id));
						return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
					} else {
						return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
					}
				} else {
					return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL") . ":" . $result["msg"]]);
				}
			} else {
				$param["update_time"] = time();
				$param["status"] = 0;
				$res = \App\Support\ThinkDbBridge::name("message_template")->where("id", $id)->update($param);
				if ($res) {
					active_log(sprintf($this->lang["ConfigMessage_admin_edit"], $temp_id));
					return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
				} else {
					return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
				}
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 提交审核(可批量)
	 * @description 接口说明:提交审核
	 * @author wyh
	 * @url /admin/config_message/check_post
	 * @method POST
	 * @param .name:ids[] type:int require:1 default:1 other: desc:模板ID（数组）
	 * @param .name:type type:int require:1 default:1 other: desc:短信运营商
	 * @return  checkmsg:提交审核情况
	 */
	public function checkPost()
	{
		$data = $this->request->param();
		session_write_close();
		if (empty($data["ids"])) {
			return jsonrule(["status" => 400, "msg" => lang("MOBILE_SUBMAIL_BATCH_CHECK")]);
		}
		$ids = is_string($data["ids"]) ? [$data["ids"]] : $data["ids"];
		$type = strtolower(trim($data["type"]));
		$allmsg = SmsTemplateApproval::submit($ids, $type);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "checkmsg" => implode("<br>", $allmsg)]);
	}
	/**
	 * @title 删除模板(可批量)
	 * @description 接口说明:删除模板
	 * @author wyh
	 * @url /admin/config_message/delete_template
	 * @method GET
	 * @param .name:ids或者ids[] type:int require:1 default:1 other: desc:模板ID（数组）
	 * @param .name:type type:int require:1 default:1 other: desc:短信运营商：aliyun或者submail
	 */
	public function deleteTemplate()
	{
		return jsonrule(SmsTemplateApproval::delete($this->request->param(), $this->lang));
	}
	/**
	 * @title 发送设置页面
	 * @description 接口说明:发送设置页面
	 * @author wyh
	 * @url /admin/config_message/set_sms
	 * @method GET
	 * @param .name:sms_operator type:string require:0 default:1 other: desc:短信运营商：aliyun或者submail
	 * @param .name:range_type type:int require:0 default:1 other: desc:0大陆,1非大陆
	 * @return  sms_operator:默认短信运营商
	 * @return  range_type:0大陆，1非大陆
	 * @return  templates:模板信息（所有审核通过的模板）
	 * @templates  id:模板ID
	 * @templates  temp:模板信息
	 * @return  select_temp:选中的模板
	 * @select_temp  type:选中模板类型:generated_invoice生成账单,invoice_pay账单支付,invoice_overdue_pay账单支付逾期,submit_ticket提交工单,ticket_reply工单回复,host_suspend产品暂停提醒,unpay_invoice未支付账单,send_code发送验证码
	 * @select_temp  sms_temp_id:选中模板ID
	 */
	public function SetSmsTemplate()
	{
		return app(SmsTemplateAssignments::class)->settings($this->request->param());
	}
	/**
	 * @title 发送设置页面提交
	 * @description 接口说明:发送设置页面提交，系统有默认发送设置
	 * @author wyh
	 * @url /admin/config_message/set_sms_post
	 * @method POST
	 * @param .name:sms_operator type:string require:1 default:1 other: desc:短信运营商：aliyun或者submail  smsbao
	 * @param .name:range_type type:int require:1 default:1 other: desc:0大陆,1非大陆
	 * @param .name:generated_invoice type:int require:1 default:1 other: desc:生成账单
	 * @param .name:invoice_pay type:int require:1 default:1 other: desc:账单支付
	 * @param .name:invoice_overdue_pay type:int require:1 default:1 other: desc:账单支付逾期
	 * @param .name:submit_ticket type:int require:1 default:1 other: desc:提交工单
	 * @param .name:ticket_reply type:int require:1 default:1 other: desc:工单回复
	 * @param .name:host_suspend type:int require:1 default:1 other: desc:产品暂停提醒
	 * @param .name:unpay_invoice type:int require:1 default:1 other: desc:未支付账单
	 * @param .name:send_code type:int require:1 default:1 other: desc:发送验证码
	 * @param .name:login_sms_remind type:int require:1 default:1 other: desc:登录提醒
	 * @param .name:order_refund type:int require:1 default:1 other: desc:订单退款
	 * @param .name:admin_order_paid type:int require:1 default:1 other: desc:订单支付提醒(管理员)
	 * @param .name:admin_order type:int require:1 default:1 other: desc:下订单提醒(管理员)
	 * @param .name:invoice_payment_confirmation type:int require:1 default:1 other: desc:订单支付提醒(客户)
	 * @param .name:second_renew_product_reminder type:int require:1 default:1 other: desc:产品到期续费第二次提醒(客户)
	 * @param .name:renew_product_reminder type:int require:1 default:1 other: desc:产品到期续费第一次提醒(客户)
	 * @param .name:third_invoice_payment_reminder type:int require:1 default:1 other: desc:第三次支付未完成提醒(客户)
	 * @param .name:second_invoice_payment_reminder type:int require:1 default:1 other: desc:第二次支付未完成提醒(客户)
	 * @param .name:first_invoice_payment_reminder type:int require:1 default:1 other: desc:第一次支付未完成提醒(客户)
	 * @param .name:uncertify_reminder type:int require:1 default:1 other: desc:
	 * @param .name:new_order_notice type:int require:1 default:1 other: desc:下单提醒(客户)
	 * @param .name:admin_product_suspension_faild type:int require:1 default:1 other: desc:产无法解除停用状态提醒(管理员)
	 * @param .name:admin_login_success type:int require:1 default:1 other: desc:管理员账号登录提醒
	 * @param .name:admin_new_ticket_reply type:int require:1 default:1 other: desc:工单新回复提醒(管理员)
	 * @param .name:admin_new_ticket type:int require:1 default:1 other: desc:新工单提醒(管理员)
	 * @param .name:default_product_welcome type:int require:1 default:1 other: desc:产品开通提醒(用户)
	 * @param .name:zjmf_dcim_rebuild_system_success type:int require:1 default:1 other: desc:重装系统成功通知
	 * @param .name:service_termination_notification type:int require:1 default:1 other: desc:未续期产品删除提醒(用户)
	 * @param .name:service_unsuspension_notification type:int require:1 default:1 other: desc:续费成功提醒(用户)
	 * @param .name:service_suspension_notification type:int require:1 default:1 other: desc:产品过期停用，续费将重新开启提醒(客户)
	 * @param .name:zjmf_dcim_product_welcome type:int require:1 default:1 other: desc:zjmf_dcim_product_welcome
	 * @param .name:support_ticket_auto_close_notification type:int require:1 default:1 other: desc:工单关闭提醒(客户)
	 * @param .name:support_ticket_opened type:int require:1 default:1 other: desc:工单已开通提醒(客户)
	 * @param .name:email_bond_notice type:int require:1 default:1 other: desc:成功绑定提醒(客户)
	 * @param .name:registration_success type:int require:1 default:1 other: desc:注册成功
	 */
	public function SetSmsTemplatePost()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(SmsTemplateAssignments::class)->save($this->request->param(), $this->lang);
	}
	/**
	 * @title 测试短信模板页面
	 * @description 接口说明:测试短信模板页面
	 * @author wyh
	 * @url /admin/config_message/test_message_template_page
	 * @param .name:sms_operator type:string require:1 default:1 other: desc:短信供应商，aliyun,submail
	 * @method GET
	 * @return phone_code:国际手机区号(传此值)
	 * @return link:关联(展示用)
	 */
	public function testMessageTemplatePage()
	{
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "sms" => getCountryCode()]);
	}
	/**
	 * @title 测试短信模板
	 * @description 接口说明:测试短信模板
	 * @author wyh
	 * @url /admin/config_message/test_message_template
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:模板ID
	 * @param .name:sms_operator type:string require:1 default:1 other: desc:短信供应商，aliyun,submail
	 * @param .name:code type:int require:0 default:1 other: desc:国际手机区号
	 * @param .name:phone type:int require:1 default:1 other: desc:手机号
	 */
	public function testMessageTemplate()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AdminMessageDelivery::class)->testMessageTemplate($this->request->param());
	}
	/**
	 * @title 测试短信
	 * @description 接口说明:测试短信
	 * @author wyh
	 * @url /admin/config_message/send_sms
	 * @method POST
	 * @param .name:sms_operator type:string require:1 default:1 other: desc:短信供应商，aliyun,submail
	 * @param .name:code type:int require:0 default:1 other: desc:国际手机区号
	 * @param .name:phone type:int require:1 default:1 other: desc:手机号
	 */
	public function sendSmsTest()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AdminMessageDelivery::class)->sendSmsTest($this->request->param());
	}
	/**
	 * @title 短信模板列表
	 * @description 接口说明:短信模板列表
	 * @author lgd
	 * @url /admin/config_message/mobiletemplate_list
	 * @method GET
	 * @param .name:hid type:int require:0 default:1 other: desc:hostid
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
		$sms_operator = configuration("sms_operator") ?? "";
		$param = $this->request->param();
		$templates = \App\Support\ThinkDbBridge::name("message_template")->field("id,title,template_id,range_type,content,status,sms_operator")->where("sms_operator", $sms_operator)->where("status", 2)->select();
		$templatesfilter = [];
		foreach ($templates as $key => $template) {
			$templatesfilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $template);
		}
		foreach ($templatesfilter as $key => $val) {
			$message_template_link = \App\Support\ThinkDbBridge::name("message_template_link")->where("sms_temp_id", $val["id"])->where("is_use", 1)->find();
			$message_template_type = array_column(config("message_template_type"), "name", "id");
			$mty = $message_template_type[$message_template_link["type"]];
			if ($mty != "default_product_welcome" && $mty != "service_termination_notification" && $mty != "host_suspend" && $mty != "service_unsuspension_notification") {
				unset($templatesfilter[$key]);
			}
		}
		$templatesfilter = array_values($templatesfilter);
		$default = [];
		foreach ($templatesfilter as $key => $value) {
			if ($value["title"] == "产品开通") {
				$default = $value;
				break;
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "templates" => $templatesfilter, "default" => $default]);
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
	 * @url /admin/email_template/emailtemplate_list
	 * @method GET
	 */
	public function emailtemplateList()
	{
		$param = $this->request->param();
		$host = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")->where("h.id", $param["hid"] ?? 0)->field("p.type")->find();
		$results = \App\Support\ThinkDbBridge::name("email_templates")->field("id,type,disabled,name,custom")->where(function (\think\db\Query $query) {
			$data = $this->request->param();
			if (!empty($data["keyword"])) {
				$keyword = $data["keyword"];
				$query->where("name", "like", "%{$keyword}%");
			}
		})->where("type", "product")->where("language", "")->select();
		foreach ($results as $key => $value) {
			$elist[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $value);
		}
		$default = [];
		foreach ($results as $key => $value) {
			if (($host["type"] ?? "") == "dcim") {
				if ($value["name"] == "裸金属产品开通邮件") {
					$default = $value;
				}
			} elseif (($host["type"] ?? "") == "cloud") {
				if ($value["name"] == "云服务器开通邮件") {
					$default = $value;
				}
			} else {
				if ($value["name"] == "服务器开通邮件") {
					$default = $value;
				}
			}
		}
		return jsonrule(["status" => 200, "msg" => "请求成功", "default" => $default]);
	}
	/**
	 * @title 测试邮件
	 * @description 接口说明:测试邮件
	 * @author wyh
	 * @url /admin/config_message/send_email
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 */
	public function sendEmailTest()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AdminMessageDelivery::class)->sendEmailTest($this->request->param());
	}
	/**
	 * @title 发送邮件短信消息
	 * @description 接口说明:发送邮件短信消息
	 * @author wyh
	 * @url /admin/config_message/sendmessage_post
	 * @method POST
	 * @param .name:msgid type:int require:0 default:1 other: desc:短信模板ID
	 * @param .name:msgtype type:int require:0 default:1 other: desc:0，1勾选
	 * @param .name:emaid type:int require:0 default:1 other: desc:邮件模板ID
	 * @param .name:ematype type:int require:0 default:1 other: desc:0，1勾选
	 * @param .name:id type:int require:1 default:1 other: desc:用户id
	 * @param .name:hid type:int require:1 default:1 other: desc:hostid
	 */
	public function sendMessagePost1()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AdminMessageDelivery::class)->sendMessagePost1($this->request->param());
	}
	public function sendMessagePost()
	{
		return app(AdminMessageDelivery::class)->sendMessagePost($this->request->param());
	}
	public function beforeSendMessageCheck($param, $user)
	{
		return app(AdminMessageDelivery::class)->beforeSendMessageCheck($param, $user);
	}
}
