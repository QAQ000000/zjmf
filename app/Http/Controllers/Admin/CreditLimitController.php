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
	 * @title 创建信用额
	 * @description 接口说明:
	 * @author xj
	 * @url /admin/credit_limit
	 * @method post
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @param .name:credit_limit type:int require:1  other: desc:额度
	 * @param .name:bill_generation_date type:int require:1  other: desc:账单生成日
	 * @param .name:bill_repayment_period type:int require:1  other: desc:还款期限
	 * @throws
	 */
	public function save()
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$uid = input("uid/d");
		$credit_limit = input("credit_limit/f");
		$bill_generation_date = $this->billGenerationDate();
		$bill_repayment_period = input("bill_repayment_period/d");
		if ($bill_generation_date === false) {
			return jsonrule(["status" => 400, "msg" => "账单生成日必须在 0 至 31 之间"]);
		}
		$cli = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($cli)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		$data = ["is_open_credit_limit" => 1, "credit_limit" => $credit_limit > 0 ? $credit_limit : 0, "bill_generation_date" => $bill_generation_date > 0 ? $bill_generation_date : 0, "bill_repayment_period" => $bill_repayment_period > 0 ? $bill_repayment_period : 0, "credit_limit_create_time" => time()];
		$flag = true;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			Db("clients")->where("id", $uid)->update($data);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			$flag = false;
			\App\Support\ThinkDbBridge::rollback();
		}
		if ($flag) {
			return jsonrule(["status" => 200, "msg" => "信用额启用成功"]);
		} else {
			return jsonrule(["status" => 400, "msg" => "信用额启用失败"]);
		}
	}
	/**
	 * @title 修改信用额
	 * @description 接口说明:
	 * @author xj
	 * @url /admin/credit_limit
	 * @method put
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @param .name:credit_limit type:int require:1  other: desc:额度
	 * @param .name:bill_generation_date type:int require:1  other: desc:账单生成日
	 * @param .name:bill_repayment_period type:int require:1  other: desc:还款期限
	 * @param .name:repayment_date type:int require:1  other: desc:还款日
	 * @throws
	 */
	public function update()
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$uid = input("uid/d");
		$credit_limit = input("credit_limit/f");
		$bill_generation_date = $this->billGenerationDate();
		$bill_repayment_period = input("bill_repayment_period/d");
		$repayment_date = input("repayment_date/d");
		if ($bill_generation_date === false) {
			return jsonrule(["status" => 400, "msg" => "账单生成日必须在 0 至 31 之间"]);
		}
		$cli = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($cli)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		$data = [];
		if (!is_null($credit_limit)) {
			$data["credit_limit"] = $credit_limit > 0 ? $credit_limit : 0;
		}
		if (!is_null($bill_generation_date)) {
			$data["bill_generation_date"] = $bill_generation_date > 0 ? $bill_generation_date : 0;
		}
		if (!is_null($bill_repayment_period)) {
			$data["bill_repayment_period"] = $bill_repayment_period > 0 ? $bill_repayment_period : 0;
		}
		if (!is_null($repayment_date)) {
			$data["repayment_date"] = $repayment_date > 0 ? $repayment_date : 0;
		}
		$flag = true;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			if (!is_null($credit_limit)) {
				$description = sprintf("%s调整到%s", $cli["credit_limit"], $data["credit_limit"]);
				$type = "Change Credit Limit";
				$msg = "信用额修改成功";
			} else {
				if (!is_null($repayment_date)) {
					$description = sprintf("%s调整到%s", $cli["repayment_date"], $data["repayment_date"]);
					Db("invoices")->where("uid", $uid)->where("type", "credit_limit")->where("due_time", $cli["repayment_date"])->update(["due_time" => $data["repayment_date"]]);
					$type = "Change Repayment Date";
					$msg = "还款日修改成功";
				} else {
					$description = sprintf("账单生成日%s调整到%s,还款期限%s调整到%s", $cli["bill_generation_date"], $data["bill_generation_date"] ?? $cli["bill_generation_date"], $cli["bill_repayment_period"], $data["bill_repayment_period"] ?? $cli["bill_repayment_period"]);
					$type = "Change Bill Time";
					$msg = "账单时间修改成功";
				}
			}
			Db("clients")->where("id", $uid)->update($data);
			Db("credit_limit")->insertGetId(["description" => $description, "type" => $type, "uid" => $uid, "create_time" => time(), "handle_id" => cmf_get_current_admin_id(), "ip" => get_client_ip6()]);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			if (!is_null($credit_limit)) {
				$msg = "信用额修改失败";
			} else {
				if (!is_null($repayment_date)) {
					$msg = "还款日修改失败";
				} else {
					$msg = "账单时间修改失败";
				}
			}
			$flag = false;
			\App\Support\ThinkDbBridge::rollback();
		}
		if ($flag) {
			return jsonrule(["status" => 200, "msg" => $msg]);
		} else {
			return jsonrule(["status" => 400, "msg" => $msg]);
		}
	}

	private function billGenerationDate(): int|false|null
	{
		$value = input("bill_generation_date");
		if ($value === null) {
			return null;
		}
		if ($value === "") {
			return 0;
		}
		if (!is_int($value) && (!is_string($value) || !preg_match('/^\d{1,2}$/D', $value))) {
			return false;
		}
		$day = (int) $value;
		return $day >= 0 && $day <= 31 ? $day : false;
	}

	/**
	 * @title 关闭信用额
	 * @description 接口说明:
	 * @author xj
	 * @url /admin/credit_limit
	 * @method delete
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @throws
	 */
	public function delete()
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$uid = input("uid/d");
		$cli = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($cli)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		$data = ["is_open_credit_limit" => 0];
		$flag = true;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			Db("clients")->where("id", $uid)->update($data);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			$flag = false;
			\App\Support\ThinkDbBridge::rollback();
		}
		if ($flag) {
			return jsonrule(["status" => 200, "msg" => "信用额关闭成功"]);
		} else {
			return jsonrule(["status" => 400, "msg" => "信用额关闭失败"]);
		}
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
	/**
	 * @title 信用额设置页面
	 * @description 接口说明:信用额设置页面
	 * @author wyh
	 * @url /admin/credit_limit/config
	 * @method GET
	 * @return .shd_credit_limit:信用额总开关,1开启,0关闭
	 * @return .shd_credit_limit_amount:信用额额度设置
	 * @return .shd_credit_limit_bill_generation_date:出账日
	 * @return .shd_credit_limit_bill_repayment_period:最后还款日
	 * @return .shd_credit_limit_liquidated_damages:违约金总开关
	 * @return .shd_credit_limit_liquidated_damages_percent:单日违约金百分比
	 */
	public function getConfig()
	{
		$res = [];
		$res["status"] = 200;
		$res["msg"] = lang("SUCCESS MESSAGE");
		$res["shd_credit_limit"] = configuration("shd_credit_limit");
		$res["shd_credit_limit_amount"] = configuration("shd_credit_limit_amount");
		$res["shd_credit_limit_bill_generation_date"] = configuration("shd_credit_limit_bill_generation_date");
		$res["shd_credit_limit_bill_repayment_period"] = configuration("shd_credit_limit_bill_repayment_period");
		$res["shd_credit_limit_liquidated_damages"] = configuration("shd_credit_limit_liquidated_damages");
		$res["shd_credit_limit_liquidated_damages_percent"] = configuration("shd_credit_limit_liquidated_damages_percent");
		return jsonrule($res);
	}
	/**
	 * @title 信用额设置页面提交
	 * @description 接口说明:信用额设置页面提交
	 * @author wyh
	 * @url /admin/credit_limit/config
	 * @method POST
	 * @param .name:shd_credit_limit type:int require:1 default:1 other: desc:信用额总开关,1开启,0关闭
	 * @param .name:shd_credit_limit_amount type:float require:1 default:1 other: desc:信用额额度设置
	 * @param .name:shd_credit_limit_bill_generation_date type:int require:1 default:1 other: desc:出账日
	 * @param .name:shd_credit_limit_bill_repayment_period type:int require:1 default:1 other: desc:最后还款日
	 * @param .name:shd_credit_limit_liquidated_damages type:int require:1 default:1 other: desc:违约金总开关,1开启,0关闭
	 * @param .name:shd_credit_limit_liquidated_damages_percent type:float require:1 default:1 other: desc:单日违约金百分比
	 */
	public function postConfig()
	{
		if ($this->request->isPost()) {
			$params = $this->request->param();
			$dec = "";
			$company_name = configuration("shd_credit_limit");
			if ($params["shd_credit_limit"] != $company_name) {
				if ($params["shd_credit_limit"] == 1) {
					$dec .= "开启信用额总开关";
				} else {
					$dec .= "关闭信用额总开关";
				}
			}
			updateConfiguration("shd_credit_limit", $params["shd_credit_limit"] ?? 1);
			$company_name = configuration("shd_credit_limit_amount");
			if ($company_name != $params["shd_credit_limit_amount"]) {
				$dec .= "信用额额度设置" . $company_name . "改为" . $params["shd_credit_limit_amount"];
			}
			updateConfiguration("shd_credit_limit_amount", $params["shd_credit_limit_amount"]);
			$company_name = configuration("shd_credit_limit_bill_generation_date");
			if ($company_name != $params["shd_credit_limit_bill_generation_date"]) {
				$dec .= "出账日" . $company_name . "改为" . $params["shd_credit_limit_bill_generation_date"];
			}
			updateConfiguration("shd_credit_limit_bill_generation_date", $params["shd_credit_limit_bill_generation_date"]);
			$company_name = configuration("shd_credit_limit_bill_repayment_period");
			if ($company_name != $params["shd_credit_limit_bill_repayment_period"]) {
				$dec .= "最后还款日" . $company_name . "改为" . $params["shd_credit_limit_bill_repayment_period"];
			}
			updateConfiguration("shd_credit_limit_bill_repayment_period", $params["shd_credit_limit_bill_repayment_period"]);
			$company_name = configuration("shd_credit_limit_liquidated_damages");
			if ($params["shd_credit_limit_liquidated_damages"] != $company_name) {
				if ($params["shd_credit_limit_liquidated_damages"] == 1) {
					$dec .= "开启违约金总开关";
				} else {
					$dec .= "关闭违约金总开关";
				}
			}
			updateConfiguration("shd_credit_limit_liquidated_damages", $params["shd_credit_limit_liquidated_damages"] ?? 0);
			$company_name = configuration("shd_credit_limit_liquidated_damages_percent");
			if ($company_name != $params["shd_credit_limit_liquidated_damages_percent"]) {
				$dec .= "单日违约金百分比" . $company_name . "改为" . $params["shd_credit_limit_liquidated_damages_percent"];
			}
			updateConfiguration("shd_credit_limit_liquidated_damages_percent", $params["shd_credit_limit_liquidated_damages_percent"]);
			active_log_final(sprintf("信用额设置 %s", $dec));
			unset($dec);
			unset($company_name);
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
}
