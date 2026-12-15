<?php

namespace App\Http\Controllers\Admin;

use App\Services\Clients\Admin\CreditInvoiceQueries;
use App\Support\CreditBillDate;

/**
 * @title 后台 用户信用额管理
 */
class CreditLimitController extends AdminBaseController
{
	/**
	 * @title 用户信用额列表
	 * @description 接口说明:
	 * @author xj
	 * @url /admin/credit_limit
	 * @method get
	 * @param .name:uid type:int require:0  other: desc:
	 * @return .username:用户名
	 * @throws
	 */
	public function index()
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$data = $this->request->param();
		$uid = input("uid");
		$user = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("username,phonenumber,email,is_open_credit_limit,credit_limit,repayment_date,bill_generation_date,bill_repayment_period,credit_limit_create_time,b.prefix,b.suffix")->leftJoin("currencies b", "a.currency = b.id")->where("a.id", $uid)->find();
		if (!$user) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		$user["certify"] = checkCertify($uid);
		$user["is_open_credit_limit"] = configuration("shd_credit_limit") == 1 ? $user["is_open_credit_limit"] : 0;
		$day = \intval(date("d"));
		$user["bill_generation_date"] = $user["bill_generation_date"] > 0 ? $user["bill_generation_date"] : 1;
		$user["next_bill_generation_date"] = CreditBillDate::next(
			$user["bill_generation_date"], $day, \intval(date("Y")), \intval(date("m")),
		);
		$user["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $uid)->sum("total");
		$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $uid)->sum("total");
		$user["credit_limit_used"] = number_format($user["amount_to_be_settled"] + $unpaid, 2, ".", "");
		$user["credit_limit_balance"] = number_format($user["credit_limit"] - $user["credit_limit_used"] > 0 ? $user["credit_limit"] - $user["credit_limit_used"] : 0, 2, ".", "");
		if ($user["credit_limit_used"] >= $user["credit_limit"]) {
			$user["credit_limit_used_percent"] = 100;
		} else {
			$user["credit_limit_used_percent"] = round($user["credit_limit_used"] / $user["credit_limit"] * 100, 0);
		}
		$user["this_month_bill"] = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("credit_limit_prepayment", 0)->where("uid", $uid)->order("create_time", "desc")->find();
		$credit_limit_config["shd_credit_limit"] = configuration("shd_credit_limit");
		$credit_limit_config["shd_credit_limit_amount"] = configuration("shd_credit_limit_amount");
		$credit_limit_config["shd_credit_limit_bill_generation_date"] = configuration("shd_credit_limit_bill_generation_date");
		$credit_limit_config["shd_credit_limit_bill_repayment_period"] = configuration("shd_credit_limit_bill_repayment_period");
		$credit_limit_config["shd_credit_limit_liquidated_damages"] = configuration("shd_credit_limit_liquidated_damages");
		$credit_limit_config["shd_credit_limit_liquidated_damages_percent"] = configuration("shd_credit_limit_liquidated_damages_percent");
		return jsonrule(["user" => $user, "credit_limit_config" => $credit_limit_config, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 调整记录
	 * @description 接口说明:
	 * @author xj
	 * @url /admin/credit_limit/log
	 * @method get
	 * @param .name:uid type:int require:0  other: desc:
	 * @param .name:page type:int require:0  other: desc:起始页
	 * @param .name:size type:int require:0  other: desc:长度
	 * @param .name:type type:array require:0  other: desc:类型：Change Credit Limit额度调整\Change Repayment Date还款日调整\Change Bill Time账单时间调整
	 * @param .name:keywords type:string require:0  other: desc:描述
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @return .username:用户名
	 * @throws
	 */
	public function log()
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$data = $this->request->param();
		$order = isset($data["order"][0]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"][0]) ? trim($data["sort"]) : "DESC";
		$uid = input("uid");
		$page = max(1, intval($data["page"] ?? config("page")));
		$page_size = max(1, intval($data["size"] ?? config("limit")));
		$keywords = "";
		$start_time = 0;
		$end_time = 0;
		if (isset($data["keywords"])) {
			$keywords = $data["keywords"];
		}
		if (isset($data["start_time"])) {
			$start_time = $data["start_time"];
		}
		if (isset($data["end_time"])) {
			$end_time = $data["end_time"];
		}
		$en = ["Change Credit Limit", "Change Repayment Date", "Change Bill Time"];
		$type = $data["type"] ?? [];
		if (!is_array($type) || empty($type)) {
			$type = [];
		} else {
			foreach ($type as $k => $v) {
				if (!in_array($v, $en)) {
					unset($type[$k]);
				}
			}
		}
		$where = function (\think\db\Query $query) use($keywords, $type, $start_time, $end_time) {
			if (!empty($type)) {
				$query->whereIn("type", $type);
			}
			if (isset($keywords[0])) {
				$query->where("a.description", "like", "%{$keywords}%");
			}
			if (!empty($start_time) && !empty($end_time)) {
				$query->where("a.create_time", "<=", $end_time);
				$query->where("a.create_time", ">=", $start_time);
			}
		};
		$cn = ["额度调整", "还款日调整", "账单时间调整"];
		$res = \App\Support\ThinkDbBridge::name("credit_limit")->alias("a")->field("a.id,a.uid,a.create_time,a.description,type,a.ip,b.user_login,b.user_nickname")->leftJoin("user b", "a.handle_id = b.id")->where("a.uid", $uid)->where($where)->withAttr("type", function ($value, $data) use($en, $cn) {
			$value = str_replace($en, $cn, $value);
			return $value;
		})->order($order, $sort)->limit($page_size)->page($page)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("credit_limit")->alias("a")->where($where)->where("a.uid", $uid)->count();
		return jsonrule(["data" => $res, "count" => $count, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 用户信用额使用记录
	 * @description 接口说明:
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:页长
	 * @param .name:order type:mix require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序desc/asc
	 * @param .name:payment type:string require:0  other: desc:按付款方式搜索
	 * @param .name:status type:string require:0  other: desc:按支付状态搜索
	 * @param .name:create_time type:string require:0  other: desc:按账单生成日搜索
	 * @param .name:due_time type:string require:0  other: desc:按账单逾期日搜索
	 * @param .name:paid_time type:string require:0  other: desc:按账单支付日搜索
	 * @param .name:subtotal_small type:string require:0  other: desc:按总计搜索(小值)
	 * @param .name:subtotal_big type:string require:0  other: desc:按总计搜索(大值)
	 * @return  data:账单列表@
	 * @data id:账单ID
	 * @data create_time:账单生成日
	 * @data due_time:账单逾期日
	 * @data paid_time:账单支付日
	 * @data subtotal:总计
	 * @data payment:付款方式
	 * @data status:状态(Paid:已支付,Unpaid:未支付,Draft:已草稿,Overdue:已逾期,Cancelled:被取消,Refunded:已退款,Collections:已收藏)
	 * @throws
	 * @author xj
	 * @url /admin/credit_limit/list
	 * @method get
	 */
	public function list()
	{
		return app(CreditInvoiceQueries::class)->list($this->request, $this->get_search(...));
	}
	/**
	 * @title 用户账单列表
	 * @description 接口说明:
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:页长
	 * @param .name:order type:mix require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序desc/asc
	 * @param .name:payment type:string require:0  other: desc:按付款方式搜索
	 * @param .name:status type:string require:0  other: desc:按支付状态搜索
	 * @param .name:create_time type:string require:0  other: desc:按账单生成日搜索
	 * @param .name:due_time type:string require:0  other: desc:按账单逾期日搜索
	 * @param .name:paid_time type:string require:0  other: desc:按账单支付日搜索
	 * @param .name:subtotal_small type:string require:0  other: desc:按总计搜索(小值)
	 * @param .name:subtotal_big type:string require:0  other: desc:按总计搜索(大值)
	 * @return  data:账单列表@
	 * @data id:账单ID
	 * @data create_time:账单生成日
	 * @data due_time:账单逾期日
	 * @data paid_time:账单支付日
	 * @data subtotal:总计
	 * @data payment:付款方式
	 * @data status:状态(Paid:已支付,Unpaid:未支付,Draft:已草稿,Overdue:已逾期,Cancelled:被取消,Refunded:已退款,Collections:已收藏)
	 * @throws
	 * @author xj
	 * @url /admin/credit_limit/user_invoice
	 * @method get
	 */
	public function userInvoice()
	{
		return app(CreditInvoiceQueries::class)->userInvoice($this->request, $this->get_search(...));
	}
	/**
	 * @title 信用额账单列表
	 * @description 接口说明:
	 * @param .name:invoice_id type:int require:0  other: desc:账单ID
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:页长
	 * @param .name:order type:mix require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序desc/asc
	 * @param .name:payment type:string require:0  other: desc:按付款方式搜索
	 * @param .name:status type:string require:0  other: desc:按支付状态搜索
	 * @param .name:create_time type:string require:0  other: desc:按账单生成日搜索
	 * @param .name:due_time type:string require:0  other: desc:按账单逾期日搜索
	 * @param .name:paid_time type:string require:0  other: desc:按账单支付日搜索
	 * @param .name:subtotal_small type:string require:0  other: desc:按总计搜索(小值)
	 * @param .name:subtotal_big type:string require:0  other: desc:按总计搜索(大值)
	 * @return  data:账单列表@
	 * @data id:账单ID
	 * @data create_time:账单生成日
	 * @data due_time:账单逾期日
	 * @data paid_time:账单支付日
	 * @data subtotal:总计
	 * @data payment:付款方式
	 * @data status:状态(Paid:已支付,Unpaid:未支付,Draft:已草稿,Overdue:已逾期,Cancelled:被取消,Refunded:已退款,Collections:已收藏)
	 * @throws
	 * @author xj
	 * @url /admin/credit_limit/user_invoice_detail
	 * @method get
	 */
	public function creditLimitInvoice()
	{
		return app(CreditInvoiceQueries::class)->creditLimitInvoice($this->request, $this->get_search(...));
	}
	public function get_search($param)
	{
		return app(CreditInvoiceQueries::class)->searchFilters($param);
	}

	/**
	 * @title 客户列表
	 * @description 接口说明:客户列表页(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:keywords type:string require:0 default: other: desc:搜索关键字(非必传参数)
	 * @return  total:客户总数
	 * @return  list:客户列表数据@
	 * @list  id:客户ID
	 * @list  username:客户用户名
	 * @list  phonenumber:手机号
	 * @list  email:邮件
	 * @author xj
	 *
	 * @url /admin/credit_limit/client_list
	 * @method GET
	 */
	public function clientList()
	{
		$data = app(\App\Services\Clients\Admin\CreditLimitDirectory::class)->listing($this->request->param());
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $data['total'], "list" => $data['list'], "credit_limit_invoice_status" => config("credit_limit_invoice_payment_status")]);
	}
}
