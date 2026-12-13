<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Affiliates\AffiliatePurchaseRecords;
use App\Services\Admin\Affiliates\AffiliateSettings;
use App\Services\Admin\Affiliates\AffiliateWithdrawals;

/**
 * @title 后台推荐计划
 */
class AffiliateController extends GetUserController
{
	/**
	 * @title 推介计划
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/aff
	 * @method get
	 * @param .name:username type:string require:0  other: desc:用户名
	 * @param .name:visitors type:float require:0  other: desc:访问量
	 * @param .name:visitors_type type:string require:0  other: desc:1大于访问量小于2
	 * @param .name:balance type:float require:0  other: desc:可提现佣金
	 * @param .name:balance_type type:string require:0  other: desc:1大于访问量小于2
	 * @param .name:withdrawn type:float require:0  other: desc:已提现佣金
	 * @param .name:withdrawn_type type:string require:0  other: desc:1大于访问量小于2
	 * @param .name:registcount type:int require:0  other: desc:注册数量
	 * @param .name:registcount_type type:string require:0  other: desc:1大于访问量小于2
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return data:基础数据@
	 * @data  id:id
	 * @data  username:姓名
	 * @data  companyname:姓名
	 * @data  visitors:访问数量
	 * @data  registcount:注册数量
	 * @data  url:推荐链接
	 * @data  payamount:订购数量
	 * @data  balance:可提现佣金
	 * @data  sum:总佣金
	 * @data  withdrawn:已提现佣金
	 */
	public function index(\think\Request $request)
	{
		$params = $this->request->param();
		$username = !empty($params["username"]) ? trim($params["username"]) : "";
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order");
		$sort = input("sort") ?? "desc";
		if (!!input("order")) {
			if (input("order") == "username") {
				$order = "c." . input("order");
			} else {
				$order = "a." . input("order");
			}
		} else {
			$order = "a.id";
		}
		$where = [];
		$data = \App\Support\ThinkDbBridge::name("affiliates")->alias("a")->field("a.*,c.username,c.companyname")->join("clients c", "a.uid=c.id")->where($where)->where("c.username", "like", "%{$username}%")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["visitors"])) {
				if (!empty($params["visitors_type"])) {
					if ($params["visitors_type"] == 1) {
						$query->where("visitors", ">", $params["visitors"]);
					} else {
						$query->where("visitors", "<", $params["visitors"]);
					}
				}
			}
			if (!empty($params["balance"])) {
				if (!empty($params["balance_type"])) {
					if ($params["balance_type"] == 1) {
						$query->where("balance", ">", $params["balance"]);
					} else {
						$query->where("balance", "<", $params["balance"]);
					}
				}
			}
			if (!empty($params["withdrawn"])) {
				if (!empty($params["withdrawn_type"])) {
					if ($params["withdrawn_type"] == 1) {
						$query->where("withdrawn", ">", $params["withdrawn"]);
					} else {
						$query->where("withdrawn", "<", $params["withdrawn"]);
					}
				}
			}
			if (!empty($params["registcount"])) {
				if (!empty($params["registcount_type"])) {
					if ($params["registcount_type"] == 1) {
						$query->where("registcount", ">", $params["registcount"]);
					} else {
						$query->where("registcount", "<", $params["registcount"]);
					}
				}
			}
		});
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$data->whereIn("c.id", $this->str);
		}
		$data = $data->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates")->alias("a")->field("a.*,c.username")->join("clients c", "a.uid=c.id")->where($where)->where("c.username", "like", "%{$username}%")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["visitors"])) {
				if (!empty($params["visitors_type"])) {
					if ($params["visitors_type"] == 1) {
						$query->where("visitors", ">", $params["visitors"]);
					} else {
						$query->where("visitors", "<", $params["visitors"]);
					}
				}
			}
			if (!empty($params["balance"])) {
				if (!empty($params["balance_type"])) {
					if ($params["balance_type"] == 1) {
						$query->where("balance", ">", $params["balance"]);
					} else {
						$query->where("balance", "<", $params["balance"]);
					}
				}
			}
			if (!empty($params["withdrawn"])) {
				if (!empty($params["withdrawn_type"])) {
					if ($params["withdrawn_type"] == 1) {
						$query->where("withdrawn", ">", $params["withdrawn"]);
					} else {
						$query->where("withdrawn", "<", $params["withdrawn"]);
					}
				}
			}
			if (!empty($params["registcount"])) {
				if (!empty($params["registcount_type"])) {
					if ($params["registcount_type"] == 1) {
						$query->where("registcount", ">", $params["registcount"]);
					} else {
						$query->where("registcount", "<", $params["registcount"]);
					}
				}
			}
		});
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$total->whereIn("c.id", $this->str);
		}
		$total = $total->count();
		return jsonrule(["status" => 200, "total" => $total, "data" => $data]);
	}
	/**
	 * @title 用户推介配置
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:用户id
	 * @author lgd
	 * @url /admin/aff/useraffi_page
	 * @method get
	 * @return data:用户推介数据@
	 * @data affiliate_enabled:是否启用推介
	 * @data affiliate_bates:推介计划比例
	 * @data affiliate_type:比例类型1金额2百分比
	 * @data affiliate_is_reorder:是否开启二次订单
	 * @data affiliate_reorder:二次订单比例
	 * @data affiliate_reorder_type:二次订单比例类型 1金额  2百分比
	 * @data affiliate_is_renew:是否开启续费
	 * @data affiliate_renew:续费比例
	 * @data affiliate_renew_type:续费比例类型 1金额  2百分比
	 * @return datauser:用户推介计划@
	 * @datauser  visitors:访问数量
	 * @datauser  registcount:注册数量
	 * @datauser  payamount:订购数量
	 * @datauser  balance:可提现佣金
	 * @datauser  audited_balance:审核中的佣金
	 * @datauser  withdrawn:已提现佣金
	 */
	public function useraffiPage()
	{
		return app(AffiliateSettings::class)->clientSettings($this->request->id);
	}
	/**
	 * @title 用户推荐金额修改
	 * @description 接口说明:
	 * @param .name:uid type:id require:1 default:1 other: desc:用户id
	 * @param .name:withdrawn type:float require:0 default:1 other: desc:已提现金额
	 * @param .name:balance type:float require:0 default:1 other: desc:可提现金额
	 * @author lgd
	 * @url /admin/aff/useraffi_balance
	 * @method post
	 */
	public function useraffibalance()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AffiliateWithdrawals::class)->adjustCommissionBalance($this->request->param("uid/d", 0), $this->request->param(), $this->lang);
	}
	/**
	 * @title 用户推荐配置提交
	 * @description 接口说明:
	 * @param .name:id type:id require:0 default:1 other: desc:id
	 * @param .name:uid type:id require:1 default:1 other: desc:用户id
	 * @param .name:affiliate_enabled type:int require:0 default:1 other: desc:系统默认1自定义2
	 * @param .name:affiliate_bates type:float require:0 default:1 other: desc:推介计划比例
	 * @param .name:affiliate_type type:int require:0 default:1 other: desc:比例类型1金额2百分比
	 * @param .name:affiliate_is_reorder type:int require:0 default:1 other: desc:系统默认1自定义2
	 * @param .name:affiliate_reorder type:float require:0 default:1 other: desc:二次订单比例
	 * @param .name:affiliate_reorder_type type:int require:0 default:1 other: desc:二次订单方式1金额2百分比
	 * @param .name:affiliate_is_renew type:int require:0 default:1 other: desc:系统默认1自定义2
	 * @param .name:affiliate_renew type:float require:0 default:1 other: desc:续费比例
	 * @param .name:affiliate_renew_type type:int require:0 default:1 other: desc:续费方式1金额2百分比
	 * @author lgd
	 * @url /admin/aff/useraffi_post
	 * @method post
	 */
	public function useraffiPost()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AffiliateSettings::class)->saveClientSettings($this->request->id, $this->request->param(), $this->lang);
	}
	/**
	 * @title 客户注册列表
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:用户id
	 * @author lgd
	 * @url /admin/aff/useraffi_list
	 * @method get
	 * @param .name:username type:string require:0  other: desc:用户名
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return data:用户推介数据@
	 * @data id:用户id
	 * @data create_time:创建时间
	 * @data username:用户名
	 * @data companyname:公司名
	 * @data lastlogin:登录时间
	 * @return total:总条数@
	 */
	public function useraffilist()
	{
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order") ?? "a.id";
		$sort = input("sort") ?? "desc";
		if (!!input("order")) {
			$order = "c." . input("order");
		} else {
			$order = "a.id";
		}
		$uid = (int) ($this->request->id ?? 0);
		if ($uid < 1) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->mayAccessClientId($uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$where = [];
		$params = $this->request->param();
		$data = \App\Support\ThinkDbBridge::name("affiliates")->field("id")->where("uid", $uid)->find();
		if (!$data) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => [], "total" => 0]);
		}
		$rows = \App\Support\ThinkDbBridge::name("affiliates_user")->alias("a")->join("clients c", "a.uid=c.id")->field("c.id,c.create_time,c.username,c.companyname,c.lastlogin")->where($where)->where("a.affid", $data["id"])->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["username"])) {
				$search_desc = $params["username"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates_user")->alias("a")->join("clients c", "a.uid=c.id")->field("c.id,c.create_time,c.username,c.lastloginip")->where($where)->where("a.affid", $data["id"])->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["username"])) {
				$search_desc = $params["username"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
		})->count();
		foreach ($rows as &$row) {
			$row = $this->withClientLabel($row, "/customer-view/abstract", (int) $row["id"]);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $rows, "total" => $total]);
	}
	/**
	 * @title 提现记录
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:用户id
	 * @author lgd
	 * @url /admin/aff/useraffi_record
	 * @method get
	 * @param .name:user_nickname type:string require:0  other: desc:用户名
	 * @param .name:status type:int require:0  other: desc:状态1待审核2通过3拒绝
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return data:基础数据@
	 * @data  num:金额
	 * @data  type:余额1仅记录2流水支持3
	 * @data  user_nickname:操作人
	 * @data  status:1待审核2审核通过3拒绝
	 * @data  reason:拒绝原因
	 * @data  create_time:时间
	 * @data  u.companyname 公司名
	 */
	public function useraffirecord(\think\Request $request)
	{
		$id = $this->request->id;
		$params = $this->request->param();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		if (!!input("order")) {
			$order = "a." . input("order");
		} else {
			$order = "a.id";
		}
		$sort = input("sort") ?? "desc";
		$rows = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "a.admin_id=u.id")->field("a.id,a.num,a.type,a.create_time,a.status,a.reason,u.user_nickname,cu.suffix,c.companyname")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["user_nickname"])) {
				$search_desc = $params["user_nickname"];
				$query->where("u.user_nickname", "like", "%{$search_desc}%");
			}
			if (!empty($params["status"])) {
				$search_desc = $params["status"];
				$query->where("a.status", $search_desc);
			}
		})->where("a.uid", $id)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "a.admin_id=u.id")->field("a.id,a.num,a.type,a.create_time,a.status,a.reason,u.user_nickname,cu.suffix")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["user_nickname"])) {
				$search_desc = $params["user_nickname"];
				$query->where("u.user_nickname", "like", "%{$search_desc}%");
			}
			if (!empty($param["status"])) {
				$search_desc = $params["status"];
				$query->where("a.status", $search_desc);
			}
		})->where("a.uid", $id)->count();
		return jsonrule(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => $total]);
	}
	/**
	 * @title 获取时间类型
	 * @description 接口说明: 获取时间类型
	 * @author lgd
	 * @url /admin/aff/get_timetype
	 * @method GET
	 * @return data:基础数据(搜索区)@
	 * @base  nextduedate:时间周期
	 * @base  name:时间周期
	 */
	public function getTimetype(\think\Request $request)
	{
		$returndata["time_type"] = config("time_type2");
		return jsonrule(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 订购记录
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:用户id
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:time type:string require:0  other: desc:时间类型
	 * @author lgd
	 * @url /admin/aff/useraffibuy_record
	 * @method get
	 * @return data:基础数据@
	 * @data  uid:客户id
	 * @data  create_time:订购时间
	 * @data  subtotal:金额
	 * @data  type:类型
	 * @data  paid_time:付款时间
	 * @data  commission:佣金
	 * @data  paid_status:状态
	 * @return child:子数据@
	 * @child domainstatus:产品状态
	 * @child name:产品名
	 * @child amount:金额
	 * @child commission:佣金
	 * @child type:类型
	 * @return total:总数@
	 */
	public function useraffibuyrecord(\think\Request $request)
	{
		$param = $request->param();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order") ?? "i.id";
		$sort = input("sort") ?? "desc";
		$where = [];
		$start_time = is_array($param["start_time"] ?? null) ? $param["start_time"] : [];
		if (!empty($start_time[0])) {
			$where[] = ["i.paid_time", "egt", $start_time[0]];
		}
		if (!empty($start_time[1])) {
			$where[] = ["i.paid_time", "elt", $start_time[1]];
		}
		$id = (int) ($this->request->id ?? 0);
		if ($id < 1) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->mayAccessClientId($id)) {
			return jsons(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		return app(AffiliatePurchaseRecords::class)->list($id, $page, $limit, $order, $sort);
	}
	public function getr($rows)
	{
		return app(AffiliatePurchaseRecords::class)->formatRecords($rows);
	}
	/**
	 * @title 产品推荐配置
	 * @description 接口说明:
	 * @param .name:pid type:id require:1 default:1 other: desc:用户id
	 * @author lgd
	 * @url /admin/aff/productaffi_page
	 * @method get
	 * @return data:产品推介数据@
	 * @return affiliate_enabled:是否启用推介
	 * @return affiliate_bates:推介计划比例
	 * @return affiliate_type:比例类型 1金额 2百分比
	 * @return affiliate_is_reorder:是否开启二次订单
	 * @return affiliate_reorder:二次订单比例
	 * @return affiliate_is_renew:是否开启续费
	 * @return affiliate_renew:续费比例
	 */
	public function productaffiPage()
	{
		return app(AffiliateSettings::class)->productSettings($this->request->pid);
	}
	/**
	 * @title 产品推荐配置提交
	 * @description 接口说明:
	 * @param .name:id type:id require:0 default:1 other: desc:id
	 * @param .name:uid type:id require:1 default:1 other: desc:用户id
	 * @param .name:affiliate_enabled type:int require:0 default:1 other: desc:是否启用推介
	 * @param .name:affiliate_bates type:float require:0 default:1 other: desc:推介计划比例
	 * @param .name:affiliate_type type:int require:0 default:1 other: desc:比例类型 1金额2百分比
	 * @param .name:affiliate_is_reorder type:int require:0 default:1 other: desc:是否开启二次订单
	 * @param .name:affiliate_reorder type:float require:0 default:1 other: desc:二次订单比例
	 * @param .name:affiliate_reorder_type type:int require:0 default:1 other: desc:二次订单方式1金额2百分比
	 * @param .name:affiliate_is_renew type:int require:0 default:1 other: desc:是否开启续费
	 * @param .name:affiliate_renew type:float require:0 default:1 other: desc:续费比例
	 * @param .name:affiliate_renew_type type:int require:0 default:1 other: desc:续费方式1金额2百分比
	 * @author lgd
	 * @url /admin/aff/productaffi_post
	 * @method post
	 */
	public function productaffiPost()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AffiliateSettings::class)->saveProductSettings($this->request->id, $this->request->param(), $this->lang);
	}
	public function getids($uid)
	{
		$data = \App\Support\ThinkDbBridge::name("affiliates")->where("uid", $uid)->find();
		$au = \App\Support\ThinkDbBridge::name("affiliates_user")->field("uid")->where("affid", $data["id"])->select()->toArray();
		$uids = 0;
		foreach ($au as $key => $value) {
			if ($key == 0) {
				$uids .= $value["uid"];
			} else {
				$uids .= "," . $value["uid"];
			}
		}
		return $uids;
	}
	/**
	 * @title 推荐计划提现记录
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:用户id
	 * @author lgd
	 * @url /admin/aff/affiwithdraw_record
	 * @method post
	 * @param .name:user_nickname type:string require:0  other: desc:用户名
	 * @param .name:status type:int require:0  other: desc:状态1待审核2通过3拒绝
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return data:基础数据@
	 * @data  id:id
	 * @data  num:金额
	 * @data  type:1余额2仅记录3流水支持
	 * @data  user_nickname:操作人
	 * @data  status:1待审核2审核通过3拒绝
	 * @data  reason:拒绝原因
	 * @data  create_time:时间
	 */
	public function affiwithdrawrecord(\think\Request $request)
	{
		$params = $request->param();
		$page = $request->param("page") ?? config("page");
		$limit = $request->param("limit") ?? config("limit");
		if (!!$request->param("order")) {
			if ($request->param("order") == "user_nickname") {
				$order = "u." . $request->param("order");
			} else {
				$order = "a." . $request->param("order");
			}
		} else {
			$order = "a.id";
		}
		$sort = $request->param("sort") ?? "desc";
		$rows = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "a.admin_id=u.id")->field("c.id as uid,a.id,a.num,a.type,a.create_time,a.status,a.reason,u.user_nickname,cu.suffix,c.username,c.companyname")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["user_nickname"])) {
				$search_desc = $params["user_nickname"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
			if (!empty($params["status"])) {
				$search_desc = $params["status"];
				$query->where("a.status", $search_desc);
			}
		});
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$rows->whereIn("c.id", $this->str);
		}
		$rows = $rows->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "a.admin_id=u.id")->field("c.id as uid,a.id,a.num,a.type,a.create_time,a.status,a.reason,u.user_nickname,cu.suffix,c.username,c.companyname")->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["user_nickname"])) {
				$search_desc = $params["user_nickname"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
			if (!empty($params["status"])) {
				$search_desc = $params["status"];
				$query->where("a.status", $search_desc);
			}
		});
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$total->whereIn("c.id", $this->str);
		}
		$total = $total->count();
		foreach ($rows as &$row) {
			$row = $this->withClientLabel($row, "/customer-view/promotion_plan", (int) $row["uid"]);
		}
		return jsonrule(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => $total]);
	}

	private function withClientLabel(array $row, string $path, int $clientId): array
	{
		$text = $row["companyname"] ? $row["username"] . "(" . $row["companyname"] . ")" : $row["username"];
		$row["username_label"] = ["text" => $text, "to" => ["path" => $path, "query" => ["id" => $clientId]]];
		$row["username"] = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
		return $row;
	}
	/**
	 * @title 提现记录审核
	 * @description 接口说明:
	 * @param .name:id type:id require:1 default:1 other: desc:affid
	 * @param .name:status type:int require:0  other: desc:1待审核2审核通过3拒绝
	 * @param .name:reason type:string require:0  other: desc:拒绝原因
	 * @param .name:type type:string require:0  other: desc:1余额2仅记录3流水支持
	 * @param .name:payment type:string require:0 default:1 other: desc:支付方式
	 * @param .name:trans_id type:string require:0 default:1 other: desc:付款流水号
	 * @author lgd
	 * @url /admin/aff/affiwithdrawsh
	 * @method post
	 */
	public function affiwithdrawsh()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(AffiliateWithdrawals::class)->reviewWithdrawal(session("ADMIN_ID"), $this->request->param(), $this->lang);
	}
	/**
	 * @title 推介计划支付方式
	 * @description 接口说明:推介计划支付方式
	 * @author lgd
	 * @url /admin/aff/gateway_list
	 * @method get
	 * @return  gateway:支付方式@
	 */
	public function gatewaylist(\think\Request $request)
	{
		return jsonrule(["status" => 200, "gateway" => gateway_list(), "msg" => lang("SUCCESS MESSAGE")]);
	}
}
