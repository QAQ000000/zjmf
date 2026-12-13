<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Orders\LegacyOrderListActions;
use App\Http\Requests\Admin\OrderHostsRequest;
use App\Services\Orders\AdminOrderClosure;
use App\Services\Orders\AdminOrderCreation;
use App\Services\Orders\AdminOrderDetail;
use App\Services\Orders\AdminOrderHosts;
use App\Services\Orders\AdminOrderLifecycle;
use App\Services\Orders\AdminOrderList;
use App\Services\Orders\AdminOrderQuote;

/**
 * @title 后台订单管理
 */
class OrderController extends GetUserController
{
	use LegacyOrderListActions;

	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "jpg";

	public function initialize()
	{
		parent::initialize();
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}
	/**
	 * @title 搜索页面
	 * @description 接口说明:
	 * @author wyh
	 * @url admin/order/search_page
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 */
	public function searchPage()
	{
		session_write_close();
		$pay_status = config("invoice_payment_status");
		if ($this->user["id"] != 1) {
			$sessionAdminId = session("ADMIN_ID");
			$list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->where("id", $sessionAdminId)->select()->toArray();
			$users = [];
		} else {
			$list = [];
			$users = [];
			$list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->select()->toArray();
		}
		$order_status = [];
		foreach (config("order_status") as $k => $v) {
			$order_status[$k] = $v["name"];
		}
		$gateway = gateway_list1();
		$other_pay = [["id" => 0, "name" => "creditPay", "title" => "余额支付", "status" => 1], ["id" => -1, "name" => "creditLimitPay", "title" => "信用额支付", "status" => 1]];
		array_unshift($pay_status, lang("NO_INVOICE"));
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "gateway" => array_merge($gateway, $other_pay), "user" => $users, "type" => $order_status, "pay_status" => $pay_status, "list" => $list]);
	}
	/**
	 * @title 订单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:uid type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @param .name:sale_id type:int require:0  other: desc:1,
	 * @param .name:product_name type:string require:0  other: desc:按产品名称搜索,精确搜索
	 * @return  list:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  ordernum：订单号
	 * @list  create_time:
	 * @list  username:
	 * @list  payment:付款方式
	 * @list  amount:总计
	 * @list  pay_status:付款状态
	 * @list  status:状态
	 * @author 上官🔪
	 * @url admin/order/search
	 * @method get
	 */
	public function index(?\think\Request $request = null)
	{
		session_write_close();
		$params = ($request ?? $this->request)->param();
		$page = $params["page"] ?? config("page");
		$limit = $params["limit"] ?? config("limit");
		$order = $params["order"] ?? "id";
		$sort = $params["sort"] ?? "desc";
		$params["end_time"] ??= time();
		$result = $this->validate(["page" => $page, "limit" => $limit, "order" => $order, "sort" => $sort], "app\\admin\\validate\\OrderValidate");
		if ($result !== true) {
			return jsonrule($result, 400);
		}
		$clientIds = $this->restrictsClientScope() ? $this->str : null;
		$listing = app(AdminOrderList::class)->listing($params, $page, $limit, $order, $sort, $clientIds);
		session_write_close();
		return jsonrule($listing);
	}

	public function orderHosts(OrderHostsRequest $request, AdminOrderHosts $hosts, AdminOrderList $orderList)
	{
		$hostOwners = $this->restrictsClientScope() ? $this->str : null;
		$order = $orderList->forHostPage($request->orderId(), $hostOwners);
		if ($order === null) {
			return jsonrule(["status" => 404, "msg" => lang("ID_ERROR")]);
		}

		return jsonrule(["status" => 200, "data" => $hosts->page($order, $request->page(), $request->limit(), hostOwners: $hostOwners)]);
	}
	/**
	 * @title 订单提成
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:username type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @return  rows:列表@
	 * @list  sum:提成
	 * @author 上官🔪
	 * @url admin/order/order_commission
	 * @method post
	 */
	public function indexPost(?\think\Request $request = null)
	{
		session_write_close();
		$params = ($request ?? $this->request)->param();
		$page = $params["page"] ?? config("page");
		$limit = $params["limit"] ?? config("limit");
		$order = $params["order"] ?? "id";
		$sort = $params["sort"] ?? "desc";
		$params["end_time"] ??= time();
		$result = $this->validate(["page" => $page, "limit" => $limit, "order" => $order, "sort" => $sort], "app\\admin\\validate\\OrderValidate");
		if ($result !== true) {
			return jsonrule($result, 400);
		}
		$clientIds = $this->restrictsClientScope() ? $this->str : null;
		$commission = app(AdminOrderList::class)->commission($params, $page, $limit, $order, $sort, $clientIds, $this->getLadder(...));
		session_write_close();
		return jsonrule($commission);
	}
	/**
	 * @title 订单审核
	 * @description 接口说明:订单审核，单个或批量审核
	 * @author wyh
	 * @url admin/order/check
	 * @method get
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function check($uid = null)
	{
		return app(AdminOrderLifecycle::class)->check($this->orderIds(), $this->mayAccessClientIds(...), $this->lang["Order_admin_check_success"]);
	}

	/**
	 * @title 取消订单
	 * @description 接口说明:取消订单，单个或批量审核
	 * @author wyh
	 * @url admin/order/cancel
	 * @method get
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function cancel()
	{
		return $this->closeOrders(false);
	}

	/**
	 * @title 删除订单(可批量)
	 * @description 接口说明:
	 * @param .status:ids type:int require:0  other: desc:订单ID：ids或者ids[]
	 * @throws
	 * @author wyh
	 * @url /admin/orders/delete
	 * @method delete
	 */
	public function delete()
	{
		return $this->closeOrders(true);
	}

	private function orderIds(): array
	{
		$ids = array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]), (array) $this->request->param("ids"));
		return in_array(false, $ids, true) ? [] : array_values(array_unique($ids));
	}

	private function closeOrders(bool $delete)
	{
		return app(AdminOrderClosure::class)->close($this->orderIds(), $delete,
			$this->restrictsClientScope(...), $this->mayAccessClientIds(...), function (string $key, array $order): void {
				$message = sprintf($this->lang[$key], $order["uid"], $order["id"]);
				active_log($message, $order["uid"]);
				active_log($message, $order["uid"], "", 2);
			});
	}

	/**
	 * @title 获取创建订单的基本展示数据
	 * @param .name:uid type:int require:1 default:1 other: desc:用户ID
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:flag type:int require:1 default:1 other: desc:获取周期
	 * @return users:用户组@
	 * @users id:用户id name:用户名
	 * @return payment:支付方式
	 * @return promo_code: 优惠码
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 * @return cycle:可选周期(free免费.onetime一次性,hour小时,day天,ontrial试用...
	 * @author 上官🔪
	 * @url /admin/order/create_page
	 * @method get
	 * @description 接口说明:
	 */
	public function createPage()
	{
		session_write_close();
		return app(AdminOrderQuote::class)->createPage($this->request->param(), $this->mayAccessClientId(...));
	}

	/**
	 * @title 选择配置页面
	 * @description 接口说明:选择配置页面
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:billingcycle type:int require:1 default:1 other: desc:所选周期
	 * @author wyh
	 * @url /admin/orders/set_config
	 * @method get
	 */
	public function setConfig()
	{
		return app(AdminOrderQuote::class)->setConfig($this->request->param(), $this->mayAccessClientId(...), $this->request);
	}

	/**
	 * @title 多产品--异步请求计算总价
	 * @description 接口说明:多产品--异步请求计算总价
	 * @param .name:pid[] type:string require:1 default: other: desc:产品id（数组）所有参数必传,值可以为空
	 * @param .name:billingcycle[] type:string require: default:1 other: desc:周期名称(比如：day、one time、ontrial、monthly)
	 * @param .name:configoption[0][配置项ID] type:string require: default:1 other: desc:配置子项ID(或者数量)后端根据配置项ID的类型判断是子项ID还是数量！
	 * @param .name:price_override[] type:int require: default:1 other: desc:内部价格(首付价格)
	 * @param .name:price_override_renew[] type:int require: default:1 other: desc:内部价格(续费价格)
	 * @param .name:qty[] type:int require: default:1 other: desc:产品数量
	 * @param .name:uid type:int require:0 default: other: desc:用户id
	 * @param .name:customfield[0][自定义字段ID] type:int require:0 default: other: desc:值
	 * @param .name:code type:int require:0 default: other: desc:优惠码（非必传参数,选了传code字符串）
	 * @return currency:货币信息
	 * @return credit:客户余额
	 * @return products:产品信息@
	 * @products  name:名称
	 * @products  billingcycle:周期
	 * @products  product_setup_fee:产品初装费
	 * @products  product_price:产品价格
	 * @products  product_price_total_recurring:循环周期价格
	 * @products  child:配置项+子项+价格@
	 * @child  option_name:配置项名称
	 * @child  suboption_name:子项名称
	 * @child  suboption_setup_fee:子项初装费
	 * @child  suboption_price:子项价格
	 * @child  suboption_price_total:子项总价
	 * @child  qty:数量(拉条的数量，前端需要判断是否有此值)
	 * @return subtotal:小计
	 * @return discount:优惠折扣
	 * @return total:总计
	 * @author wyh
	 * @url /admin/get_total
	 * @method POST
	 */
	public function getMultiTotal()
	{
		$params = $this->request->only(["pid", "billingcycle", "configoption", "price_override", "price_override_renew", "qty", "uid", "customfield", "code"]);
		return app(AdminOrderQuote::class)->getMultiTotal($params, $this->mayAccessClientId(...), $this->allowSystem);
	}

	/**
	 * @title 获取用户
	 * @description 接口说明:获取用户
	 * @param .name:username type:int require:0  other: desc:用户名
	 * @throws
	 * @author lgd
	 * @url /admin/order/getclients
	 * @method get
	 */
	public function getClients()
	{
		$params = $this->request->param();
		$username = $params["username"] ?? "";
		$where = [];
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$where[] = ["id", "in", $this->str];
		}
		$clents = (new \app\common\model\ClientModel())->checkclient($username, $where);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $clents]);
	}
	/**
	 * @title 提交订单
	 * @description 接口说明:前端json格式传递数据
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @param .name:payment type:string require:1  other: desc:支付方式
	 * @param .name:promo_code type:string require:0  other: desc:优惠码
	 * @param .name:status type:string require:0  other: desc:订单状态
	 * @param .name:adminorderconf type:string require:0  other: desc:确认订单
	 * @param .name:admingenerateinvoice type:string require:0  other: desc:生成账单
	 * @param .name:adminsendinvoice type:string require:0  other: desc:发送邮件
	 * @param .name:use_credit type:int require:0  other: desc:使用余额(1or0)
	 *
	 * @param .name:ops{} type:string require:1  other: desc:产品配置
	 * @param .name:pid type:string require:1  other: desc:产品ID
	 * @param .name:billingcycle type:string require:1  other: desc:付款周期
	 * @param .name:qty type:int require:0  other: desc:产品数量
	 * @param .name:interior_price type:int require:0  other: desc:内部价格(首付价格)
	 * @param .name:interior_price_renew type:int require:0  other: desc:内部价格(续费价格)
	 * @param .name:configoptions type:int require:0  other: desc:配置项+子项ID或数量的json对象
	 * @return .status:
	 * @throws
	 * @author 上官
	 * @url admin/order/create
	 * @method post
	 */
	public function save()
	{
		$param = request()->only(["ops", "uid", "promo_code", "payment", "use_credit", "status", "adminorderconf", "admingenerateinvoice", "adminsendinvoice"]);
		return app(AdminOrderCreation::class)->create($param, $this->mayAccessClientId(...),
			function (int $uid, int $orderId): void {
				$log = sprintf($this->lang["Order_admin_save_success"], $uid, $orderId);
				active_log($log, $uid);
				active_log($log, $uid, "", 2);
			},
		);
	}
	/**
	 * @title 订单详情
	 * @description 接口说明:
	 * @param .name:id type:int require:0  other: desc:订单id
	 * @return .username:用户名
	 * @return .ip:用户ip
	 * @return .country:国家
	 * @return .id:订单id
	 * @return .uid:用户id
	 * @return .status:订单状态('订单状态：Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈')
	 * @return .create_time:时间
	 * @return .amount:金额
	 * @return .promo_code:优惠码
	 * @return .payment:支付方式
	 * @return .invoice_id:账单id 为0表示’无账单‘
	 * @return server:订单项目@
	 * @server id:host_id name:产品名 billingcycle:周期 amount:金额 username:用户名 @server_group服务器 welcome_email:发送产品开通邮件
	 * @server_group id:服务id name:服务器名称
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/:id
	 * @method get
	 */
	public function read($id)
	{
		return app(AdminOrderDetail::class)->read($id, $this->mayAccessClientId(...));
	}

	/**
	 * @title 添加备注
	 * @description 接口说明:添加备注
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @param .name:notes type:string require:0  other: desc:备注
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/notes
	 * @method post
	 */
	public function notes()
	{
		return app(AdminOrderDetail::class)->notes($this->request->param(), $this->mayAccessClientId(...), $this->lang["Order_admin_notes"]);
	}

	/**
	 * @title 审核通过
	 * @description 接口说明: 审核通过
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/active
	 * @method post
	 */
	public function active()
	{
		return app(AdminOrderLifecycle::class)->active($this->request->param(), $this->mayAccessClientId(...), $this->lang["Order_admin_active"]);
	}

	/**
	 * @title 修改订单状态
	 * @description 接口说明: 修改订单状态
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @param .name:status type:int require:0  other: desc:产品状态
	 * @throws
	 * @author wyh
	 * @url /admin/orders/change_status
	 * @method post
	 */
	public function changeStatus()
	{
		return app(AdminOrderLifecycle::class)->changeStatus($this->request->param(), $this->mayAccessClientId(...), $this->lang["Order_admin_ordersttaus"]);
	}

	/**
	 * @title 创建定制优惠码页面
	 * @description 创建定制优惠码页面
	 * @author wyh
	 * @url         admin/order/promo_code_page
	 * @method      GET
	 * @time        2020-05-02
	 */
	public function customPromoPage()
	{
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "type" => config("promo_code_type")]);
	}
	/**
	 * @title 创建定制优惠码
	 * @description 编辑优惠码
	 * @param       .name:code type:string require:1 default: other: desc:优惠码
	 * @param       .name:type type:string require:0 default: other: desc:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @param       .name:recurring type:int require:0 default: other: desc:是否循环优惠 0不是 1是
	 * @param       .name:recurfor type:int require:0 default: other: desc:循环优惠重复执行次数
	 * @param       .name:value type:float require:0 default: other: desc:价值
	 * @author wyh
	 * @url         admin/order/save_promo_code
	 * @method      POST
	 * @time        2020-05-02
	 */
	public function customPromo()
	{
		if ($this->request->isPost()) {
			$params = $this->request->only(["code", "type", "recurring", "recurfor", "value"]);
			$rule = ["code" => "require|max:10", "type" => "in:percent,fixed,override,free", "value" => "float", "recurring" => "in:0,1", "recurfor" => "number"];
			$msg = ["code.require" => lang("PROMO_CODE_REQUIRE"), "type.in" => lang("PROMO_CODE_TYPE_ERROR"), "value.float" => lang("PROMO_CODE_VALUE_ERROR"), "recurfor.number" => lang("PROMO_CODE_CYCLE_TIMES_ERROR")];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], $validate->getError()));
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			$code_exist = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $params["code"])->find();
			if (!empty($code_exist)) {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], lang("PROMO_CODE_ALLREADY_EXIST")));
				$result["status"] = 400;
				$result["msg"] = lang("PROMO_CODE_ALLREADY_EXIST");
				return jsonrule($result);
			}
			$r = \App\Support\ThinkDbBridge::name("promo_code")->insertGetId($params);
			if ($r) {
				active_log(lang("PROMO_CODE_ADD_SUCCESS", [$params["code"], $r]));
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], $r));
				$result["status"] = 200;
				$result["msg"] = lang("ADD SUCCESS");
				return jsonrule($result);
			} else {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], lang("ADD FAIL")));
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	public function checkProduct($payontrial_condition, $uid)
	{
		return app(AdminOrderCreation::class)->checkProduct($payontrial_condition, $uid);
	}

	/**
	 * @title 订单金额汇总
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function getTotal()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（订单金额汇总）"]);
	}


	/**
	 * @title 订单搜索
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function search()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（订单搜索）"]);
	}

}
