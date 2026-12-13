<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Sales\SalesCommissionLadders;
use App\Services\Admin\Sales\SalesCommissionRecords;
use App\Services\Admin\Sales\SalesProductGroups;
use App\Support\AdminUserList;

/**
 * @title 销售管理
 * @description 接口说明
 */
class SaleController extends GetUserController
{
	private $validate;
	public function initialize()
	{
		parent::initialize();
		$this->validate = new \app\admin\validate\SaleValidate();
	}
	/**
	 * @title 销售管理列表页
	 * @description 接口说明:销售管理列表页(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:group_name type:string require:0 default:1 other: desc:按分组名搜索
	 * @param .name:bates type:string require:0 default:1 other: desc:按比例搜索
	 * @return total:销售管理列表总数
	 * @return list:销售管理列表表数据@
	 * @list  group_name:分组名
	 * @list  bates:比例
	 * @list  renew_bates:续费比例
	 * @list  upgrade_bates:升级比例
	 * @list  is_renew:是否包含续费计算
	 * @list  updategrade:是否计算升降级
	 * @list  pids:产品组列表
	 * @url /admin/salegroup
	 * @method GET
	 */
	public function groupList()
	{
		return app(SalesProductGroups::class)->list($this->request->param());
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
	 * @title 添加分组页面
	 * @description 接口说明:添加分组页面
	 * @author 刘国栋
	 * @url /admin/sale/add_salegrouppage
	 * @method GET
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 */
	public function addSalegroupPage()
	{
		return app(SalesProductGroups::class)->createOptions();
	}
	/**
	 * @title 添加分组
	 * @description 接口说明:添加分组
	 * @author 刘国栋
	 * @url /admin/sale/add_salegroup
	 * @method POST
	 * @param .name:group_name type:string require:1 default:1 other: desc:分组名称
	 * @param .name:bates type:float require:1 default:0 other: desc:比例
	 * @param .name:is_renew type:int require:1 default:0 other: desc:是否包含续费计算
	 * @param .name:updategrade type:int require:1 default:0 other: desc:是否计算升降级
	 * @param .name:pids type:float require:1 default:1 other: desc:产品集(1,2,3)
	 */
	public function addSalegroup()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(SalesProductGroups::class)->create($this->request->param(), $this->validate, $this->lang);
	}
	/**
	 * @title 编辑分组页面
	 * @description 接口说明:编辑分组页面
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @author 刘国栋
	 * @url /admin/sale/edit_salegrouppage
	 * @method get
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 * @return spg:分组@
	 * @spg id:组id groupname:组名 bates:比例 is_renew:是否包含续费计算 updategrade:是否计算升降级 pids:产品集(1,2,3)@
	 */
	public function editSalegroupPage()
	{
		return app(SalesProductGroups::class)->editOptions($this->request->param());
	}
	/**
	 * @title 编辑分组
	 * @description 接口说明:编辑分组
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @param .name:group_name type:string require:1 default:1 other: desc:分组名称
	 * @param .name:bates type:float require:1 default:0 other: desc:比例
	 * @param .name:renew_bates type:float require:1 default:0 other: desc:比例
	 * @param .name:upgrade_bates type:float require:1 default:0 other: desc:比例
	 * @param .name:is_renew type:int require:1 default:0 other: desc:是否包含续费计算
	 * @param .name:updategrade type:int require:1 default:0 other: desc:是否计算升降级
	 * @param .name:pids type:数组 require:1 default:1 other: desc:产品集(1,2,3)
	 * @author 刘国栋
	 * @url /admin/sale/edit_salegroup
	 * @method post
	 */
	public function editSalegroup()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(SalesProductGroups::class)->update($this->request->param(), $this->validate, $this->lang);
	}
	/**
	 * @title 删除分组
	 * @description 接口说明:删除分组
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @author 刘国栋
	 * @url /admin/sale/del_salegroup
	 * @method get
	 */
	public function delSalegroup()
	{
		return app(SalesProductGroups::class)->delete($this->request->param(), $this->lang);
	}
	/**
	 * @title 阶梯列表页
	 * @description 接口说明:阶梯列表页(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:阶梯列表页总数
	 * @return list:阶梯列表页数据@
	 * @list  group_name:营业额
	 * @list  bates:比例
	 * @list  is_flag:是否开启
	 * @url /admin/saleladder
	 * @method GET
	 */
	public function ladderList()
	{
		return app(SalesCommissionLadders::class)->list($this->request->param());
	}
	/**
	 * @title 添加阶梯
	 * @description 接口说明:添加阶梯
	 * @author 刘国栋
	 * @url /admin/sale/add_saleladder
	 * @method POST
	 * @param .name:turnover type:string require:1 default:0 other: desc:营业额
	 * @param .name:bates type:float require:1 default:0 other: desc:比例
	 * @param .name:is_flag type:int require:1 default:0 other: desc:是否开启
	 */
	public function addSaleLadder()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(SalesCommissionLadders::class)->create($this->request->param(), $this->lang);
	}
	/**
	 * @title 编辑阶梯页面
	 * @description 接口说明:编辑阶梯页面
	 * @param .name:id type:int require:1  other: desc:阶梯ID
	 * @author 刘国栋
	 * @url /admin/sale/edit_saleladderpage
	 * @method get
	 * @return spg:分组@
	 * @spg id:组id turnover:营业额 bates:比例 is_flag:是否开启@
	 */
	public function editSaleLadderPage()
	{
		return app(SalesCommissionLadders::class)->editOptions($this->request->param());
	}
	/**
	 * @title 编辑阶梯
	 * @description 接口说明: 编辑阶梯
	 * @param .name:id type:int require:1  other: desc:分组ID
	 * @param .name:turnover type:string require:1 default:1 other: desc:营业额
	 * @param .name:bates type:float require:1 default:0 other: desc:提成比例
	 * @param .name:is_flag type:int require:1 default:0 other: desc:是否开启
	 * @author 刘国栋
	 * @url /admin/sale/edit_saleladder
	 * @method post
	 */
	public function editSaleLadder()
	{
		if (!$this->request->isPost()) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(SalesCommissionLadders::class)->update($this->request->param(), $this->lang);
	}
	/**
	 * @title 删除阶梯
	 * @description 接口说明:删除阶梯
	 * @param .name:id type:int require:1  other: desc:阶梯ID
	 * @author 刘国栋
	 * @url /admin/sale/del_saleladder
	 * @method get
	 */
	public function delSaleLadder()
	{
		return app(SalesCommissionLadders::class)->delete($this->request->param(), $this->lang);
	}
	/**
	 * @title 销售管理统计页  测试id默认传3
	 * @description 接口说明:销售管理统计页
	 * @param .name:id type:int require:0 default:1 other: desc:销售id
	 * @param .name:start_time type:int require:0 default: other: desc:时间
	 * @param .name:time type:int require:0 default: other: desc:时间类型
	 * @param .name:type type:int require:0 default:1 other: desc:类型1顶部  2图形
	 * @return today:今日订单和业绩@
	 * @today  ordercount:订单数
	 * @today  total:业绩
	 * @return week:这周订单和业绩
	 * @return month:这月订单和业绩
	 * @return last_month:上月订单和业绩
	 * @return ladder:当前阶梯@
	 * @ladder turnover:当前（没有就默认）
	 * @ladder last:下一级
	 * @return array:图表@
	 * @url /admin/sale/sale_statistics
	 * @method GET
	 */
	public function saleStatistics()
	{
		return $this->statisticsFor($this->request->param());
	}

	public function statisticsFor(array $params)
	{
		$id = !empty($params["id"]) ? intval($params["id"]) : session("ADMIN_ID");
		$start_time = $params["start_time"] ?? 0;
		$type = $params["type"] ?? 1;
		if ($type == 2) {
			$array = [];
			if (($params["time"] ?? 1) == 1) {
				$month = getMonths();
				foreach ($month as $key => $value) {
					$array[$value] = $this->getLaddersaleStatistics($value, $id);
				}
			} elseif (($params["time"] ?? 1) == 2) {
				$month = getLastMonths();
				foreach ($month as $key => $value) {
					$array[$value] = $this->getLaddersaleStatistics($value, $id);
				}
			} elseif (($params["time"] ?? 1) == 3) {
				$month = getAllStartMonths($start_time);
				foreach ($month as $key => $value) {
					$array[$value] = $this->getLaddersaleStatistics("allmonth", $id, $value);
				}
			} elseif (($params["time"] ?? 1) == 4) {
				$month = getStartMonths($start_time);
				foreach ($month as $key => $value) {
					$array[$value] = $this->getLaddersaleStatistics($value, $id);
				}
			} else {
				$month = getMonths();
				foreach ($month as $key => $value) {
					$array[$value] = $this->getLaddersaleStatistics($value, $id);
				}
			}
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "array" => $array]);
		}
		if (!empty($params["time"])) {
			$month = $last_month = [];
			if (($params["time"] ?? 1) == 1) {
				$month = $this->getLaddersaleStatistics("this_month", $id);
				$last_month = $this->getLaddersaleStatistics("last_month", $id);
			} elseif (($params["time"] ?? 1) == 2) {
				$month = $this->getLaddersaleStatistics("last_three_month", $id);
				$last_month = $this->getLaddersaleStatistics("last_six_month", $id);
			} elseif (($params["time"] ?? 1) == 4) {
				$month = $this->getLaddersaleStatistics("diy_time", $id, $start_time);
				$last_month = $this->getLaddersaleStatistics("diy_time", $id, $start_time);
			} elseif (($params["time"] ?? 1) == 3) {
				$month = $this->getLaddersaleStatistics("alltime", $id);
				$last_month = [];
			}
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "today" => $this->getLaddersaleStatistics("today", $id), "week" => $this->getLaddersaleStatistics("week", $id), "month" => $month, "last_month" => $last_month]);
		} else {
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "today" => $this->getLaddersaleStatistics("today", $id), "week" => $this->getLaddersaleStatistics("week", $id), "month" => $this->getLaddersaleStatistics("month", $id), "last_month" => $this->getLaddersaleStatistics("last_month", $id)]);
		}
	}
	/**
	 * @title 销售管理统计页 提现记录 测试id默认传3
	 * @description 接口说明:销售管理统计页提现记录，zhoufei新版
	 * @param .name:name type:int require:0 default:1 other: desc:姓名
	 * @param .name:pname type:int require:0 default:1 other: desc:商品
	 * @param .name:type type:int require:0 default:1 other: desc:类型
	 * @param .name:id type:int require:0 default:1 other: desc:销售id
	 * @param .name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当月日志
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:time type:int require:0 default: other: desc:时间类型
	 * @param .name:type type:int require:0 default:1 other: desc:类型1顶部  2图形
	 * @return total:销售管理列表总数
	 * @return record:销售管理列表表数据@
	 * @list  amount:金额
	 * @list  batesamount:提成
	 * @list  name:产品标签（text 和 to）
	 * @list  username:客户标签（text 和 to）
	 * @list  type:类型
	 * @list  child:提成明细（type 含 text 和可为空的 to）
	 * @url /admin/sale/sale_records
	 * @method POST
	 */
	public function saleRecordsNew()
	{
		return app(SalesCommissionRecords::class)->list($this->request->param());
	}
	/**
	 * @title 销售管理统计页 销售列表
	 * @description 接口说明: 销售管理统计页 销售列表
	 * @return list:销售列表@
	 * @list  user_nickname:昵称
	 * @list  id:id
	 * @url /admin/sale/sale_users
	 * @method GET
	 */
	public function saleUsers()
	{
		$params = $data = $this->request->param();
		$list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->select()->toArray();
		$sessionAdminId = session("ADMIN_ID");
		$user = \App\Support\ThinkDbBridge::name("user")->field("is_sale,sale_is_use,only_mine,all_sale")->where("id", $sessionAdminId)->find();
		if ($user["is_sale"] == 1) {
			if ($user["all_sale"] == 1) {
				$list = $list;
			} else {
				$list = [];
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "all_sale" => $user["all_sale"], "list" => $list]);
	}
	/**
	 * @title 销售设置
	 * @description 管理员列表
	 * @author lgd
	 * @url         admin/sale/adminlist
	 * @method      GET
	 * @time        2020-06-29
	 * @param       .name:page type:int require:0 default:1 other: desc:页数
	 * @param       .name:search type:string require:0 default: other: desc:搜索
	 * @param       .name:limit type:int require:0 default:50 other: desc:每页条数
	 * @return      page:当前页数
	 * @return      limit:每页条数
	 * @return      count:总条数
	 * @return      max_page:总页数
	 * @return      list:管理员列表@
	 * @list        id:管理员用户id
	 * @list        user_login:管理员用户名
	 * @list        list.user_nickname:管理员姓名
	 * @list        list.user_email:邮箱
	 * @list        list.create_time:创建时间
	 * @list        list.user_status:状态0禁用1可用
	 * @list        list.last_login_time:上次登录时间
	 * @list        list.last_login_ip:上次登录ip
	 * @list        list.role:管理员角色
	 * @list        list.dept:工单部门
	 * @list        is_sale:是否销售0=默认1=是
	 * @list        sale_is_use:销售是否启用0=默认1=启用
	 * @list        only_mine:只允许查看自己的客户
	 * @list        all_sale:查看所有销售
	 */
	public function adminList()
	{
		$page = input("get.page", 1, "intval");
		$search = input("get.search", "");
		$limit = input("get.limit", 10, "intval");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		$params = $this->request->param();
		$order = isset($params["order"][0]) ? trim($params["order"]) : "a.id";
		$sort = isset($params["sort"][0]) ? trim($params["sort"]) : "DESC";
		$users = AdminUserList::query($search, "a.id,a.user_login,a.user_nickname,a.user_email,a.create_time,a.user_status,a.last_login_time,a.last_login_ip,a.is_sale,a.sale_is_use,a.only_mine,a.all_sale,a.only_oneself_notice,a.cat_ownerless");
		$count = $users->count("a.id");
		$order = match ($order) {
			"id" => "a.id",
			"c.name" => "role",
			default => $order,
		};
		$data = $users->page($page)->limit($limit)->order($order, $sort)->order("a.id", $sort)->select()->toArray();
		foreach ($data as &$val) {
			$val["cat_ownerless"] = $val["is_sale"] ? $val["cat_ownerless"] : 0;
		}
		$res["status"] = 200;
		$res["msg"] = lang("SUCCESS MESSAGE");
		$res["count"] = $count;
		$res["list"] = $data;
		return jsonrule($res);
	}
	/**
	 * @title 编辑销售设置
	 * @description 接口说明: 编辑销售设置
	 * @param .name:id type:int require:1  other: desc:用户id
	 * @param .name:is_sale type:int require:0 default:1 other: desc:是否销售0=默认1=是
	 * @param .name:sale_is_use type:int require:0 default:0 other: desc:销售是否启用0=默认1=启用
	 * @param .name:only_mine type:int require:0 default:0 other: desc:只允许查看自己的客户
	 * @param .name:all_sale type:int require:0 default:0 other: desc:查看所有销售
	 * @param .name:only_oneself_notice type:int require:0 default:0 other: desc:
	 * @author lgd
	 * @url /admin/sale/edit_adminlist
	 * @method post
	 * @time 2020-06-29
	 */
	public function editAdminList()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			$data["is_sale"] = isset($param["is_sale"]) ? floatval($param["is_sale"]) : 0;
			$data["sale_is_use"] = isset($param["sale_is_use"]) ? floatval($param["sale_is_use"]) : 0;
			$data["only_mine"] = isset($param["only_mine"]) ? intval($param["only_mine"]) : 0;
			$data["all_sale"] = isset($param["all_sale"]) ? intval($param["all_sale"]) : 0;
			$data["only_oneself_notice"] = isset($param["only_oneself_notice"]) ? intval($param["only_oneself_notice"]) : 0;
			$data["cat_ownerless"] = isset($param["cat_ownerless"]) ? intval($param["cat_ownerless"]) : 0;
			$desc = "";
			$spg = \App\Support\ThinkDbBridge::name("user")->where("id", $param["id"])->find();
			if ($spg["is_sale"] != $param["is_sale"]) {
				if ($spg["is_sale"] == 1) {
					$desc .= " 是销售";
				} else {
					$data["cat_ownerless"] = $param["cat_ownerless"] = 1;
					$desc .= " 不是销售";
				}
			}
			if ($spg["sale_is_use"] != $param["sale_is_use"]) {
				if ($spg["sale_is_use"] == 1) {
					$desc .= "销售启用";
				} else {
					$desc .= " 销售不启用";
				}
			}
			if ($spg["only_mine"] != $param["only_mine"]) {
				if ($spg["only_mine"] == 1) {
					$desc .= " 只能查看自己的客户";
				} else {
					$desc .= " 可以不查看自己的客户";
				}
			}
			if ($spg["all_sale"] != $param["all_sale"]) {
				if ($spg["all_sale"] == 1) {
					$desc .= " 只能查看自己的客户";
				} else {
					$desc .= " 可以不查看自己的客户";
				}
			}
			if ($spg["cat_ownerless"] != $param["cat_ownerless"]) {
				if (!getEdition() && $param["cat_ownerless"] == 0) {
					return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
				}
				if ($spg["cat_ownerless"] == 1) {
					$desc .= " 可以查看未分配的客户";
				} else {
					$desc .= " 不可以查看未分配的客户";
				}
			}
			if ($spg["only_oneself_notice"] != $param["only_oneself_notice"]) {
				if ($spg["only_oneself_notice"] == 1) {
					$desc .= " 仅自己客户的工单提醒邮件";
				} else {
					$desc .= " 仅自己客户的工单提醒邮件";
				}
			}
			\App\Support\ThinkDbBridge::name("user")->where("id", $param["id"])->update($data);
			active_log(sprintf($this->lang["Aff_admin_editAdminList"], $param["id"], $desc));
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 销售配置
	 * @description 接口说明:销售配置
	 * @author 萧十一郎
	 * @url /admin/sale/get_sale_enble
	 * @method GET
	 * @return sale_setting:设置0,1，2
	 * @return sale_reg_setting:设置0,1，2
	 * @return sale_auto_setting:分配设置1，2
	 * @return only_oneself_notice:分配设置1，2
	 */
	public function getSaleEnble()
	{
		$returndata = [];
		$config_files = ["sale_setting"];
		$config_files1 = ["sale_reg_setting"];
		$config_files2 = ["sale_auto_setting"];
		$config_files3 = ["only_oneself_notice"];
		$config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
		$config_data1 = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files1)->select()->toArray();
		$config_data2 = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files2)->select()->toArray();
		$config_data3 = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files3)->select()->toArray();
		if (empty($config_data) && empty($config_data1)) {
			$config_value["sale_setting"] = 0;
			$config_value["sale_reg_setting"] = 0;
			$config_value["sale_auto_setting"] = 0;
			$config_value["only_oneself_notice"] = 0;
		} else {
			$config_value = [];
			foreach ($config_data as $key => $val) {
				$config_value[$val["setting"]] = $val["value"];
			}
			foreach ($config_data1 as $key => $val) {
				$config_value[$val["setting"]] = $val["value"];
			}
			foreach ($config_data2 as $key => $val) {
				$config_value[$val["setting"]] = $val["value"];
			}
			foreach ($config_data3 as $key => $val) {
				$config_value[$val["setting"]] = $val["value"];
			}
		}
		$returndata["config_value"] = $config_value;
		return jsonrule(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 销售配置提交
	 * @param .name:sale_setting type:int require:0 default:1 other: desc:设置
	 * @param .name:sale_reg_setting type:int require:0 default:1 other: desc:注册设置
	 * @param .name:sale_auto_setting type:int require:0 default:1 other: desc:分配设置
	 * @param .name:only_oneself_notice type:int require:0 default:1 other: desc:仅自己客户的工单提醒邮件
	 * @author lgd
	 * @url /admin/sale/sale_enble
	 * @method post
	 */
	public function saleEnblePost()
	{
		if ($this->request->isPost()) {
			$param = $this->request->param();
			$trim = array_map("trim", $param);
			$param = array_map("htmlspecialchars", $trim);
			if ($param["sale_setting"] != null) {
				updateConfiguration("sale_setting", $param["sale_setting"]);
			}
			if ($param["sale_reg_setting"] != null) {
				updateConfiguration("sale_reg_setting", $param["sale_reg_setting"]);
			}
			if ($param["sale_auto_setting"] != null) {
				updateConfiguration("sale_auto_setting", $param["sale_auto_setting"]);
			}
			if ($param["only_oneself_notice"] != null) {
				updateConfiguration("only_oneself_notice", $param["only_oneself_notice"]);
			}
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	/**
	 * @title 销售可删除产品配置
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function editDelproduct()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（销售可删除产品配置）"]);
	}

	/**
	 * @title 销售模块调试
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function Test()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（销售模块调试）"]);
	}

}
