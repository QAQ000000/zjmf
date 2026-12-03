<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ClientCertificationRequest;
use App\Http\Requests\Admin\ClientProfileRequest;
use App\Models\Customfield;
use App\Services\Logic\AdminClientService;
use App\Services\Logic\Currencies;
use App\Services\Logic\Host;
use App\Services\Logic\Invoices;
use App\Support\AdminLogDescription;
use App\Support\AdminRequestInput;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/**
 * @title 后台用户管理
 * @description 接口说明
 */
class UserManageController extends GetUserController
{
	private $saveImage;
	private $getImage;
	private $cardType;
	private $getAvatar;
	private $saveAvatar;

	public function __construct(private readonly AdminClientService $clients)
	{
		parent::__construct();
	}

	public function initialize()
	{
		parent::initialize();
		$this->saveImage = config("certificate");
		$this->getImage = request()->getHttpHost() . config("certificate_url");
		$this->saveAvatar = config("client_avatar");
		$this->getAvatar = config("client_avatar");
		$this->cardType = [0, 1];
	}
	public function getUser(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = isset($params["uid"]) ? intval($params["uid"]) : "";
		if (!$uid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("id,currency,username,companyname,activation,is_open_credit_limit")->where("id", $uid)->find();
		$developer = \App\Support\ThinkDbBridge::name("developer")->where("uid", $uid)->where("status", "Active")->order("id", "desc")->find();
		$client["developer"] = !empty($developer) ? 1 : 0;
		$client["edition"] = getEdition();
		$client["uncertifi"] = checkCertify($uid) ? 1 : 0;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $client]);
	}
	/**
	 * @title 客户列表
	 * @description 接口说明:客户列表页(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:username type:string require:0 default:1 other: desc:按客户名搜索
	 * @param .name:companyname type:string require:0 default:1 other: desc:按公司名搜索
	 * @param .name:email type:string require:0 default:1 other: desc:按邮件搜索
	 * @param .name:phonenumber type:string require:0 default:1 other: desc:按手机号搜索
	 * @param .name:status type:string require:0 default:1 other: desc:按客户状态搜索
	 * @param .name:qq type:string require:0 default:1 other: desc:按qq搜索
	 * @param .name:custom[自定义字段ID] type:array require:0 default:1 other: desc:值
	 * @param .name:level type:int require:0 default:1 other: desc:等级ID
	 * @return  total:客户总数
	 * @return  list:客户列表数据@
	 * @return  search:搜索字段+自定义字段搜索 键为ID的是自定义字段
	 * @return  search_level:客户等级搜索@
	 * @search_level  id:等级ID
	 * @search_level  level_name:名称
	 * @list  id:客户ID
	 * @list  username:客户用户名
	 * @list  company:公司
	 * @list  phonenumber:手机号
	 * @list  email:邮件
	 * @list  sale:所属销售
	 * @list  amount_in:收入
	 * @list  amount_out:支出
	 * @list  credit:余额
	 * @list  create_time:创建时间
	 * @list  company_status:企业认证状态（空：未认证，1已认证，2未通过，3待审核）
	 * @list  person_status:个人认证状态（空：未认证，1已认证，2未通过，3待审核）
	 * @list  wechat_id:微信绑定（空：未绑定；有值：绑定）
	 * @list  lastlogin:最后登录时间
	 * @list  client_status:客户状态(1激活，0未激活，2关闭)
	 * @list  level:客户等级 新增 20201124
	 * @list  track_status:跟踪状态 新增 20201124
	 * @list  track_status_zh:跟踪状中文 新增 20201124
	 * @list  group_name:客户分类
	 * @list  group_colour:客户分类颜色
	 * @list  credit_limit:信用额
	 * @list  api_open:api状态,1开启，0关闭，2锁定 api_open_zh:对应中文
	 * @list  free_products:豁免产品数量
	 * @return api_status:第一个搜索框选择API状态时，对应的第二个搜索框数据
	 * @return allow_resource_api:当该值为0时,不显示api状态
	 * @author wyh
	 *
	 * @url /admin/client_list
	 * @method POST
	 */
	public function clientList(Request $request)
	{
		$search1 = ["username" => "姓名", "companyname" => "公司名", "email" => "邮件", "phonenumber" => "手机号", "status" => "客户状态", "qq" => "QQ", "api_status" => "API状态", "client_groups" => "客户分组", "sale" => "销售"];
		$api_status = ["关闭", "开启", "锁定"];
		[$clientGroups, $customfields, $level_search] = $this->clients->listingMetadata();
		$clientGroupsFilter = [];
		foreach ($clientGroups as $key => $clientGroup) {
			$clientGroupsFilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $clientGroup);
		}
		array_unshift($clientGroupsFilter, ["id" => 0, "group_name" => lang("NULL")]);
		$search2 = [];
		foreach ($customfields as $customfield) {
			$search2[$customfield["id"]] = $customfield["fieldname"];
		}
		$search = $search1 + $search2;
		$params = $data = AdminRequestInput::all($request);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		if ($order != "amount_in" && $order != "amount_out") {
			$order = "cli." . $order;
		}
		$scope = $this->restrictsClientScope() ? $this->str : null;
		[$total, $list] = $this->clients->clientPage($data, $scope, $page, $limit, $order, $sort);
		$listFilter = [];
		$salespeople = get_sale();
		$sale = array_column($salespeople, "user_nickname", "id");
		[$accounts, $hosts, $freeProducts, $balances] = $this->clients->listClientTotals(array_column($list, "id"));
		foreach ($list as $key => $value) {
			$uid = $value["id"];
			$value["amount_in"] = round($accounts[$uid]["amount_in"] ?? 0, 2);
			$value["amount_out"] = round($accounts[$uid]["amount_out"] ?? 0, 2);
			$host_total = $hosts[$uid]["total"] ?? 0;
			$host_active = $hosts[$uid]["active"] ?? 0;
			$value["host_total"] = $host_active . "(" . $host_total . ")";
			$value["status"] = $value["client_status"];
			$value["sale"] = $sale[$value["sale_id"]] ?? (object) [];
			$value["client_status"] = config("client_status")[$value["client_status"]]["status"];
			$value["company_status"] = config("client_certifi_status")[$value["company_status"]];
			$value["person_status"] = config("client_certifi_status")[$value["person_status"]];
			$value["wechat_id"] = empty($value["wechat_id"]) ? lang("USER_WECHAT_NO") : lang("USER_WECHAT_IS");
			$value["track_status_zh"] = config("client_track_status")[$value["track_status"]];
			$value["api_open_zh"] = $api_status[$value["api_open"]];
			$value["free_products"] = (int) ($freeProducts[$uid] ?? 0);
			$value["amount_to_be_settled"] = ($balances[$uid]["unsettled"] ?? 0) + 0;
			$unpaid = $balances[$uid]["unpaid"] ?? 0;
			$value["credit_limit_used"] = round($value["amount_to_be_settled"] + $unpaid, 2);
			$listFilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $value);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $listFilter, "search" => $search ?? [], "level_search" => $level_search ?? [], "api_status" => $api_status, "seachData" => ["sale" => $salespeople, "client_groups" => $clientGroupsFilter], "allow_resource_api" => configuration("allow_resource_api") ?? 0]);
	}

	/**
	 * @title 单个客户资料详情
	 * @description 接口说明:单个客户资料详情
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @return  summary:客户资料@
	 * @summary  username:用户名
	 * @summary  companyname:公司
	 * @summary  country:国家
	 * @summary  province:省
	 * @summary  city:城市
	 * @summary  address1:地址1
	 * @summary  know_us:从何了解我们
	 * @summary  phonenumber:手机号
	 * @summary  email:邮箱
	 * @summary  sale_id:销售id
	 * @summary  initiative_renew:余额是否自动续费(1是0否)
	 * @summary  certifi_status:认证情况
	 * @return  invoices:财务/账单@
	 * @invoices  paid:已支付@
	 * @paid  status_zh:中文名
	 * @paid  num:数量
	 * @paid  total:总价
	 * @return  intotal:总收入
	 * @return  outtotal:总支出
	 * @return  income:收入
	 * @return  credit:余额
	 * @return  other_info:其他信息@
	 * @other_info  status:用户状态
	 * @other_info  groupname:用户组
	 * @other_info  create_time:创建时间
	 * @other_info  register_time:注册时长
	 * @other_info  last_login:最后登录时间
	 * @other_info  last_login_ip:最后登录IP
	 * @other_info  host:最后登录主机
	 * @return  hsot_server:产品/服务@
	 * @hsot_server  server:VPS/独服@
	 * @server  total:总量
	 * @server  active:激活数
	 * @server  type_zh:中文名
	 * @return  hosts:产品/服务列表@
	 * @hosts  hid:产品/服务ID
	 * @hosts  hostname:产品/服务
	 * @hosts  amount:金额
	 * @hosts  billingcycle:付款周期
	 * @hosts  regdate:开通时间
	 * @hosts  nextduedate:到期时间
	 * @hosts  domainstatus:状态('Pending':待审核,'Active'已激活,'Suspended'已暂停,'Terminated'已终止,'Cancelled'已取消,'Fraud'欺诈,'Completed'已完成)
	 * @return  hid:hostid
	 * @return  accounts_count:总收入 笔数
	 * @return  accounts_out_count:总支出 笔数
	 * @return  being_due_host:即将过期 count笔数，total总计
	 * @return  due_host:已过期 count笔数，total总计
	 * @return  ticket:工单，total总数，reply已回复，deal处理中，close已关闭
	 * @author wyh
	 * @url /admin/summary
	 * @method GET
	 */
	public function summary(Request $request)
	{
		$re = [];
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		$clientId = (int) ($request->input("client_id", $request->route("client_id")) ?? 0);
		if (!$this->check1($clientId)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$summary = $this->clients->summary($clientId);
		if (!isset($summary["username"])) {
			active_log(sprintf($this->lang["UserManage_user_summary_fail"], $clientId, lang("USER_NOT")));
			return jsonrule(["status" => 404, "msg" => lang("USER_NOT"), "data" => (object) []]);
		}
		$summary["status"] = config("client_status")[$summary["status"]]["status"];
		$summary["certifi_status"] = getClientCeritfi($clientId);
		$currencyId = $summary["currency"];
		$currency = app(Currencies::class)->displayCurrency($currencyId);
		$currencyId = $currency["id"];
		$re["currency"] = $currency;
		$invoices = [];
		$unpaid = $this->getInvoice2($clientId, "Unpaid", $currency);
		$invoices["unpaid"] = $unpaid;
		$re["invoices"] = $invoices;
		$accounts = $this->clients->accountSummary($clientId);
		$inTotal = $accounts["amount_in"] ?? 0;
		$outTotal = $accounts["amount_out"] ?? 0;
		$feeTotal = $accounts["fees"] ?? 0;
		$re["accounts_count"] = (int) $accounts["accounts_count"];
		$re["accounts_out_count"] = (int) $accounts["accounts_out_count"];
		$income = $inTotal - $outTotal - $feeTotal;
		$credit = $summary["credit"];
		$re["intotal"] = $currency["prefix"] . number_format(round($inTotal, 2), 2) ?? "0" . $currency["suffix"];
		$re["outtotal"] = $currency["prefix"] . number_format(round($outTotal, 2), 2) ?? "0" . $currency["suffix"];
		$re["income"] = $currency["prefix"] . number_format(round($income, 2), 2) ?? "0" . $currency["suffix"];
		$re["credit"] = $currency["prefix"] . number_format(round($credit, 2), 2) ?? "0" . $currency["suffix"];
		$otherInfo = [];
		$otherInfo["status"] = $summary["status"];
		$otherInfo["groupname"] = !empty($summary["group_name"]) ? $summary["group_name"] : config("custom_brokerage")["none"];
		$otherInfo["create_time"] = $summary["create_time"];
		$otherInfo["register_time"] = floor((time() - $summary["create_time"]) / 24 / 60 / 60) . config("billing_cycle")["day"];
		$otherInfo["last_login"] = $summary["lastlogin"];
		$otherInfo["last_login_ip"] = $summary["lastloginip"];
		$otherInfo["host"] = $summary["host"];
		$re["other_info"] = $otherInfo;
		$due = app(Host::class)->clientDueSummary($clientId, time());
		$re["being_due_host"] = ["count" => $due["upcoming_count"], "total" => $currency["prefix"] . number_format(round($due["upcoming_amount"] ?? 0.0, 2), 2)];
		$re["due_host"] = ["count" => $due["overdue_count"], "total" => $currency["prefix"] . number_format(round($due["overdue_amount"] ?? 0.0, 2), 2)];
		$hostserver = [];
		$gethost = $this->getHost1($clientId);
		$hostserver = $gethost;
		$ticket = [];
		$ticketCounts = $this->clients->ticketSummary($clientId);
		$ticket["total"] = "总数量 " . $ticketCounts["total"];
		$ticket["active"] = (int) $ticketCounts["active"];
		$ticket["type_zh"] = "工单";
		$hostserver["ticket"] = $ticket;
		$re["ticket"] = [
			"total" => (int) $ticketCounts["total"], "deal" => (int) $ticketCounts["deal"],
			"reply" => (int) $ticketCounts["reply"], "close" => (int) $ticketCounts["close"],
		];
		$re["host_server"] = $hostserver;
		$re["contacts"] = $this->clients->contacts($clientId);
		unset($summary["currency"]);
		unset($summary["credit"]);
		unset($summary["status"]);
		unset($summary["group_name"]);
		unset($summary["create_time"]);
		unset($summary["lastlogin"]);
		unset($summary["lastloginip"]);
		unset($summary["host"]);
		$re["summary"] = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $summary);
		$re["hid"] = $this->clients->activeHostId($clientId);
		$re["customfields"] = $this->clients->customValues($clientId, "fieldname");
		$plugins_oauth = [];
		$list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => "oauth", "status" => 1])->order("order", "asc")->select();
		$clients_oauth = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["uid" => $clientId])->select()->toArray();
		$clients_oauth = array_column($clients_oauth, "oauth", "type");
		foreach ($list as $k => $plugin) {
			if (!$plugin["config"]) {
				continue;
			}
			if (!empty($clients_oauth[$plugin["name"]])) {
				$oauth = json_decode($clients_oauth[$plugin["name"]], true);
				$plugins_oauth[$k]["username"] = $oauth["username"];
				$plugins_oauth[$k]["oauth"] = "bind";
				$plugins_oauth[$k]["name"] = $plugin["title"];
				$plugins_oauth[$k]["dirName"] = $plugin["name"];
				$class = "oauth\\{$plugin["name"]}\\{$plugin["name"]}";
				$obj = new $class();
				$meta = $obj->meta();
				$oauth_img = plugin_root() . "oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				if (!file_exists($oauth_img)) {
					$oauth_img = CMF_ROOT . "public/plugins/oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				}
				if (stripos($oauth_img, ".svg") === false) {
					$plugins_oauth[$k]["img"] = "<img width=30 height=30 src=\"" . base64EncodeImage($oauth_img) . "\" />";
				} else {
					$plugins_oauth[$k]["img"] = file_get_contents($oauth_img);
				}
			}
		}
		$re["plugins_oauth"] = array_merge($plugins_oauth);
		return jsonrule($re);
	}
	/**
	 * @title 客户资源列表
	 * @description 接口说明:客户资源列表(含搜索)
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:username type:string require:0 default:1 other: desc:按客户名搜索
	 * @param .name:companyname type:string require:0 default:1 other: desc:按公司名搜索
	 * @param .name:email type:string require:0 default:1 other: desc:按邮件搜索
	 * @param .name:phonenumber type:string require:0 default:1 other: desc:按手机号搜索
	 * @param .name:status type:string require:0 default:1 other: desc:按客户状态搜索
	 * @param .name:qq type:string require:0 default:1 other: desc:按qq搜索
	 * @return total:客户总数
	 * @return list:客户列表数据@
	 * @list  id:客户ID
	 * @list  username:客户用户名
	 * @list  amount_in:收入
	 * @list  credit:余额
	 * @list  create_time:创建时间
	 * @author wyh
	 *
	 * @url /admin/client_list_resource
	 * @method GET
	 */
	public function clientListRe(Request $request)
	{
		$params = $data = AdminRequestInput::all($request);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		if ($order != "amount_in" && $order != "amount_out") {
			$order = "cli." . $order;
		}
		$scope = $this->restrictsClientScope() ? $this->str : null;
		[$total, $list] = $this->clients->resourceClientPage($data, $scope, $page, $limit, $order, $sort);
		$listFilter = [];
		foreach ($list as $key => $value) {
			$listFilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $value);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $listFilter]);
	}
	/**
	 * @title 绑定销售
	 * @description 接口说明:绑定销售
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:sale_id type:int require:1 default:1 other: desc:销售ID
	 * @author lgd
	 * @url /admin/bind_sale
	 * @method POST
	 */
	public function hostBindSale(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = $params["uid"] ?? 0;
		$sale_id = $params["sale_id"] ?? 0;
		if (empty($uid) || empty($sale_id)) {
			return jsonrule(["status" => 400, "msg" => "用户id或者销售id为空"]);
		}
		$re = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["sale_id" => $sale_id]);
		if ($re) {
			return jsonrule(["status" => 200, "msg" => "绑定成功"]);
		} else {
			return jsonrule(["status" => 400, "msg" => "绑定失败"]);
		}
	}
	/**
	 * @title 单个客户产品
	 * @description 接口说明:单个客户产品
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:currency type:int require:1 default:1 other: desc:货币id
	 * @param .name:search_all type:int require:1 default:1 other: desc:1是否查询全部
	 * @param .name:source type:string require:1 default:1 other: desc:工单ticket
	 * @param .name:hostid type:int require:1 default:1 other: desc:hostid
	 * @return  :客户资料@
	 * @return  hosts:产品/服务列表@
	 * @hosts  hid:产品/服务ID
	 * @hosts  hostname:产品/服务
	 * @hosts  amount:金额
	 * @hosts  billingcycle:付款周期
	 * @hosts  regdate:开通时间
	 * @hosts  nextduedate:到期时间
	 * @hosts  domainstatus:状态('Pending':待审核,'Active'已激活,'Suspended'已暂停,'Terminated'已终止,'Cancelled'已取消,'Fraud'欺诈,'Completed'已完成)
	 * @return  hid:hostid
	 * @author wyh
	 * @url /admin/hostbyuid
	 * @method GET
	 */
	public function hostByUid(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = intval($params["uid"] ?? 0);
		if ($uid <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->mayAccessClientId($uid)) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$page = max(1, intval($params["page"] ?? config("page")));
		$limit = max(1, intval($params["limit"] ?? config("limit")));
		if (($params["source"] ?? null) == "ticket") {
			$searchAll = (int) ($params["search_all"] ?? 0) === 1;
			$order = $params["order"] ?? "h.id";
			$sort = $params["sort"] ?? "desc";
			$hostid = intval($params["hostid"] ?? 0);
			[$count, $host_list] = $this->clients->ticketHostPage($uid, $searchAll, $page, $limit, $order, $sort);
			$tmp = app(Currencies::class)->getCurrencies();
			$currency = array_column($tmp, null, "id");
			foreach ($host_list as &$v) {
				if ($v["id"] == $hostid) {
					$v["related"] = 1;
				} else {
					$v["related"] = 0;
				}
				$v["domainstatus_en"] = $v["domainstatus"];
				$v["billingcycle"] = config("billing_cycle")[$v["billingcycle"]] ?? "";
				$v["billingcycle_en"] = [$v["billingcycle"]];
				if ($v["type"] == "ssl") {
					$v["status_color"] = config("public.sslDomainStatus")[$v["domainstatus"]]["color"] ?? "";
					$v["domainstatus"] = config("public.sslDomainStatus")[$v["domainstatus"]]["name"] ?? "";
				} else {
					$v["status_color"] = config("public.domainstatus")[$v["domainstatus"]]["color"] ?? "";
					$v["domainstatus"] = config("public.domainstatus")[$v["domainstatus"]]["name"] ?? "";
				}
				$v["amount"] = ($currency[$v["currency"]]["prefix"] ?? "") . $v["amount"] . ($currency[$v["currency"]]["suffix"] ?? "");
				$v["firstpaymentamount"] = ($currency[$v["currency"]]["prefix"] ?? "") . $v["firstpaymentamount"] . ($currency[$v["currency"]]["suffix"] ?? "");
			}
			$result["status"] = 200;
			$result["hosts"] = $host_list;
			$result["total"] = $count;
			return jsonrule($result);
			exit;
		}
		if (!empty($params["order"])) {
			$order = "h." . $params["order"];
		} else {
			$order = "h.id";
		}
		$sort = $params["sort"] ?? "desc";
		$currencyId = $params["currency"] ?? 0;
		if ($currencyId) {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("id", $currencyId)->find();
		} else {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
		}
		$product_type = config("product_type");
		[$count, $hosts] = $this->clients->hostPage($uid, $page, $limit, $order, $sort);
		$hostsFilter = [];
		foreach ($hosts as $hkey => $host) {
			$host["host_type"] = $product_type[$host["host_type"]] ?? "";
			$host["billingcycle"] = config("billing_cycle")[$host["billingcycle"]] ?? "";
			if ($host["billingcycle"] == "一次性") {
				$host["amount"] = ($currency["prefix"] ?? "") . $host["firstpaymentamount"] . ($currency["suffix"] ?? "");
			} else {
				$host["amount"] = ($currency["prefix"] ?? "") . $host["amount"] . ($currency["suffix"] ?? "");
			}
			$host["domainstatus_en"] = $host["domainstatus"];
			if ($host["ptype"] == "ssl") {
				$host["status_color"] = config("public.sslDomainStatus")[$host["domainstatus"]]["color"] ?? "";
				$host["domainstatus"] = config("sslDomainStatus")[$host["domainstatus"]] ?? "";
			} else {
				$host["status_color"] = config("public.domainstatus")[$host["domainstatus"]]["color"] ?? "";
				$host["domainstatus"] = config("domainstatus")[$host["domainstatus"]] ?? "";
			}
			$hostsFilter[$hkey] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $host);
		}
		$re["status"] = 200;
		$re["total"] = $count;
		$re["hosts"] = $hostsFilter;
		return jsonrule($re);
	}
	private function getHost($clientId, $type)
	{
		[$total, $active] = $this->clients->countHostsByType($clientId, $type);
		$re["total"] = "总数量 " . $total;
		$re["active"] = $active;
		$re["type_zh"] = config("product_type")[$type];
		return $re;
	}
	private function getHost1($clientId)
	{
		$counts = $this->clients->hostStatusByType($clientId);
		$hostserver = ["server", "hostingaccount", "other", "dcimcloud", "dcim", "cdn", "software", "cloud", "ssl"];
		$arr = [];
		foreach ($hostserver as $type) {
			$arr[$type] = [
				"active" => $counts[$type]["active"] ?? 0,
				"type_zh" => config("product_type")[$type],
				"total" => "总数量 " . ($counts[$type]["total"] ?? 0),
			];
		}
		return $arr;
	}
	private function getInvoice2($clientId, $status, $currency)
	{
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$re = [];
		$re["status_zh"] = config("invoice_payment_status")[$status];
		$subtotals = app(Invoices::class)->clientSubtotal($clientId, $status);
		$re["num"] = $subtotals["count"];
		$re["total"] = $prefix . number_format(round($subtotals["subtotal"] ?? 0.0, 2), 2);
		return $re;
	}
	private function getInvoice1($clientId, $currency)
	{
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$re = [];
		$subtotals = $this->clients->invoiceStatusTotals($clientId);
		$arr = [];
		foreach (config("invoice_payment_status") as $key => $value) {
			$flag = false;
			foreach ($subtotals as $k => $v) {
				if ($v["status"] == $key) {
					$flag = true;
					$re["status_zh"] = $value["name"];
					$re["num"] = $v["count"];
					$re["total"] = $prefix . number_format(round($v["subtotal"], 2), 2) . $suffix;
					break;
				}
			}
			if (!$flag) {
				$re["status_zh"] = $value["name"];
				$re["num"] = 0;
				$re["total"] = $prefix . number_format(round(0, 2), 2) . $suffix;
			}
			$arr[$key] = $re;
		}
		return $arr;
	}
	private function getInvoices($clientId, $status, $currencyId)
	{
		if ($currencyId) {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->field("code,prefix,suffix")->where("id", $currencyId)->find();
		} else {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->field("code,prefix,suffix")->where("default", 1)->find();
		}
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$re = [];
		$re["status_zh"] = config("invoice_payment_status")[$status];
		$subtotals = app(Invoices::class)->clientSubtotal($clientId, $status);
		$num = $subtotals["count"];
		$total = $subtotals["subtotal"] ?? 0;
		$re["num"] = $num;
		$re["total"] = $prefix . number_format(round($total, 2), 2) . $suffix;
		return $re;
	}
	/**
	 * @title 客户资料修改页
	 * @description 接口说明:客户资料修改页
	 * @param  .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @return profile:客户基本信息@
	 * @profile  username:用户名
	 * @profile  sex:性别
	 * @profile  avatar:头像
	 * @profile  profession:职业
	 * @profile  signature:个性签名
	 * @profile  companyname:所在公司
	 * @profile  email:邮件
	 * @profile  country:国家
	 * @profile  province:省份
	 * @profile  city:城市
	 * @profile  region:区
	 * @profile  address1:具体地址1
	 * @profile  postcode:邮编
	 * @profile  phone_code:电话区号
	 * @profile  phonenumber:电话
	 * @profile  currency:使用货币ID
	 * @profile  defaultgateway:选择默认支付接口
	 * @profile  notes:管理员备注
	 * @profile  groupid:用户组ID
	 * @profile  status:状态（1激活，0未激活，2关闭）
	 * @profile  language:语言
	 * @profile  sale_id:销售id
	 * @profile  know_us:了解途径
	 * @return currencies:货币种类(所有默认值都在profile中找)
	 * @return country:国家列表
	 * @return areas:区域列表
	 * @return sms_country:国际电话区号:nicename(名称)+phone_code(区号)
	 * @return gateway:支付方式
	 * @return language:语言列表
	 * @return sale:销售列表
	 * @return client_groups:用户组列表
	 * @return client_status:用户状态列表
	 * @return customs:用户自定义字段@
	 * @customs  id:自定义字段ID
	 * @customs  fieldname:字段名称
	 * @customs  fieldtype:类型:text 文本框 link 链接 password 密码 dropdown 下拉 tickbox 选项框 textarea 文本区
	 * @customs  description:描述
	 * @customs  fieldoptions:选项
	 * @customs  regexpr:正则匹配
	 * @customs  required:1必填，0非必填
	 * @customs  sortorder:排序
	 * @return custom_value:用户自定义字段的值@
	 * @custom_value  id:自定义字段ID
	 * @custom_value  value:值
	 * @author wyh
	 * @url /admin/profile/:client_id
	 * @method GET
	 */
	public function profile(Request $request)
	{
		$re = [];
		$clientId = $request->input("client_id", $request->route("client_id"));
		if (!$this->check1($clientId)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$customs = $this->clients->customFields();
		$client_customs = $this->clients->customValues($clientId);
		$profile = $this->clients->clientProfile($clientId);
		// 客户不存在时 find() 返回 null（PHP 8 下 array_map(null) 致命错误）
		if (empty($profile)) {
			return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
		}
		$profileFilter = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $profile);
		$profileFilter["currency"] = empty($profileFilter["currency"]) ? "" : $profileFilter["currency"];
		$profileFilter["aff_id_uid"] = $this->clients->affiliateUid($clientId);
		if ($profileFilter["aff_id_uid"] > 0) {
			$profileFilter["aff_id_username"] = \App\Support\ThinkDbBridge::name("clients")->where("id", $profileFilter["aff_id_uid"])->value("username");
		}
		$profileFilter["aff_id_uid"] = $profileFilter["aff_id_uid"] ?: 0;
		$profileFilter["aff_id_username"] = ($profileFilter["aff_id_username"] ?? "") ?: "";
		$country = config("country.country");
		$language = get_language_list();
		$re["sale"] = get_sale();
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		$re["profile"] = $profileFilter;
		$re["language"] = $language;
		$re["client_status"] = config("client_status");
		$re["custom"] = $customs;
		$re["custom_value"] = $client_customs;
		return jsonrule($re);
	}
	/**
	 * @title 获取推介人
	 * @description 接口说明:获取除了自己以外的用户
	 * @param .name:username type:int require:0  other: desc:用户名
	 * @author xiong
	 * @url /admin/profile/getclients/:client_id
	 * @method get
	 */
	public function getClients(Request $request)
	{
		$clientId = $request->input("client_id", $request->route("client_id"));
		if ((int) $clientId <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->check1($clientId)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$params = AdminRequestInput::all($request);
		$username = $params["username"] ?? "";
		$where[] = ["id", "<>", $clientId];
		$clents = (new \app\common\model\ClientModel())->checkclient($username, $where);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $clents]);
	}
	/**
	 * @title 客户资料修改页提交
	 * @description 接口说明:客户资料修改页提交(文件name:idfront,idback,license)
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @param .name:username type:string require:1 default:1 other: desc:用户名
	 * @param .name:sex type:int require:1 default:1 other: desc:性别（0未知，1男，2女）
	 * @param .name:avatar type:string require:0 default:1 other: desc:头像
	 * @param .name:profession type:string require:0 default:1 other: desc:职业
	 * @param .name:signature type:string require:0 default:1 other: desc:个性签名
	 * @param .name:companyname type:string require:0 default:1 other: desc:所在公司
	 * @param .name:email type:string require:0 default:0 other: desc:邮件
	 * @param .name:qq type:string require:0 default:0 other: desc:qq
	 * @param .name:sale_id type:string require:0 default:0 other: desc:销售id
	 * @param .name:country type:string require:0 default:0 other: desc:国家
	 * @param .name:province type:string require:0 default:0 other: desc:省份
	 * @param .name:city type:string require:0 default:0 other: desc:城市
	 * @param .name:region type:string require:0 default:0 other: desc:区
	 * @param .name:address1 type:string require:0 default:1 other: desc:具体地址1
	 * @param .name:postcode type:string require:0 default:1 other: desc:邮编
	 * @param .name:phone_code type:int require:0 default:1 other: desc:电话区号
	 * @param .name:phonenumber type:string require:0 default:1 other: desc:电话
	 * @param .name:currency type:int require:0 default:1 other: desc:使用货币ID
	 * @param .name:defaultgateway type:string require:1 default:1 other: desc:选择默认支付接口
	 * @param .name:notes type:string require:0 default:0 other: desc:管理员备注
	 * @param .name:groupid type:int require:0 default:0 other: desc:用户组ID
	 * @param .name:status type:int require:0 default:0 other: desc:状态（0未激活，1激活，2关闭）
	 * @param .name:language type:string require:0 default:0 other: desc:语言(传zh_cn/zh_xg/en_us等)
	 * @param .name:know_us type:string require:0 default:0 other: desc:了解途径
	 * @param .name:custom[id] type:string require:1 default:0 other: desc:自定义字段值.形式：custom[id] = value;此参数必传，没有值传custom[];
	 * @author wyh
	 * @url /admin/profile_post
	 * @method POST
	 */
	public function profilePost(ClientProfileRequest $request)
	{
		if ($request->isMethod("POST")) {
			$params = $request->validationData();
			$uid = filter_var($params["client_id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			if ($uid === false) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if (!$this->check1($uid)) {
				return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
			}
			if ($this->hasInvalidClientFields($params)) {
				return jsonrule(["status" => 400, "msg" => "客户资料格式错误"]);
			}
			$resultuid = $this->clients->client($uid);
			if (!$resultuid) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if (($error = $request->validationError()) !== null) {
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			$params = $request->validated();
			if (empty($params["email"]) && empty($params["phonenumber"])) {
				return jsonrule(["status" => 400, "msg" => lang("SERVER_USER_PHONE_EMAIL")]);
			}
			if (!empty($params["phonenumber"])) {
				$phone_exist = \App\Support\ThinkDbBridge::name("clients")->where("id", "<>", $uid)->where("phonenumber", $params["phonenumber"])->count();
				if ($phone_exist > 0) {
					return jsonrule(["status" => 400, "msg" => lang("手机已存在用户使用")]);
				}
			}
			if (!empty($params["email"])) {
				$email_exist = \App\Support\ThinkDbBridge::name("clients")->where("id", "<>", $uid)->where("email", $params["email"])->count();
				if ($email_exist > 0) {
					return jsonrule(["status" => 400, "msg" => lang("邮箱已存在用户使用")]);
				}
			}
			if (!empty($params["password"])) {
				$params["password"] = cmf_password($params["password"]);
			} else {
				unset($params["password"]);
			}
			$currency = filter_var($params["currency"] ?? $resultuid["currency"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			if ($currency === false || !ThinkDbBridge::name("currencies")->where("id", $currency)->value("id")) {
				return jsonrule(["status" => 400, "msg" => lang("CURRENCY_INVALID")]);
			}
			if (isset($params["currency"])) {
				$params["currency"] = $currency;
			}
			$group = $params["groupid"] ?? 0;
			if ($group != 0) {
				$groupValid = \App\Support\ThinkDbBridge::name("client_groups")->where("id", $group)->find();
				if (!$groupValid) {
					return jsonrule(["status" => 400, "msg" => lang("GROUP_INVALID")]);
				}
			}
			$language = isset($params["language"]) ? trim($params["language"]) : null;
			if ($language !== null && !array_key_exists($language, get_language_list())) {
				return jsonrule(["status" => 400, "msg" => lang("LANUAGE_INVALID")]);
			}
			if ($language !== null) {
				$params["language"] = $language;
			}
			if (isset($params["defaultgateway"]) && !in_array($params["defaultgateway"], array_column(gateway_list(), "name"), true)) {
				return jsonrule(["status" => 400, "msg" => lang("无效支付方式")]);
			}
			$affiliate = $params["aff_id_uid"] ?? null;
			if ($affiliate !== null && $affiliate !== "") {
				$affiliate = filter_var($affiliate, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
				if ($affiliate === false) {
					return jsonrule(["status" => 400, "msg" => "推荐用户ID格式错误"]);
				}
			}
			$customs = $params["custom"] ?? null;
			if ($customs !== null && ($error = $this->clientCustomError($customs)) !== null) {
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			unset($params["client_id"], $params["aff_id_uid"], $params["custom"]);
			if (empty($params["avatar"])) {
				unset($params["avatar"]);
			}
			$params["update_time"] = time();
			try {
				$saved = $this->clients->updateClient($uid, $currency, $params, $customs, $affiliate, $this->moveClientAvatar(...));
			} catch (\Throwable $e) {
				report($e);
				return jsonrule(["status" => 400, "msg" => $e instanceof \DomainException ? $e->getMessage() : lang("UPDATE FAIL")]);
			}
			if (isset($saved["error"])) {
				return jsonrule(["status" => 400, "msg" => $saved["error"]]);
			}
			if ($resultuid = $saved["client"] ?? null) {
				hook("client_edit", ["userid" => $uid] + $this->clientHookDetails($params + $resultuid));
				if (isset($params["password"])) {
					\think\facade\Cache::set("client_user_update_pass_" . $uid, ($_SERVER["REQUEST_TIME"] ?? time()), 7200);
				}
				$dec = "";
				if (!empty($params["username"]) && $params["username"] != $resultuid["username"]) {
					$dec .= "客户名由“" . $resultuid["username"] . "”改为“" . $params["username"] . "”，";
				}
				if (!empty($params["password"]) && $params["password"] != $resultuid["password"]) {
					$dec .= "修改密码，";
				}
				if (!empty($params["sex"]) && $params["sex"] != $resultuid["sex"]) {
					$arr = ["未知", "男", "女"];
					$dec .= "性别由“" . $arr[$resultuid["sex"]] . "”改为“" . $arr[$params["sex"]] . "”，";
				}
				if (!empty($params["qq"]) && $params["qq"] != $resultuid["qq"]) {
					$dec .= "qq由“" . $resultuid["qq"] . "”改为“" . $params["qq"] . "”，";
				}
				if (!empty($params["avatar"]) && $params["avatar"] != $resultuid["avatar"]) {
					$dec .= "头像由“" . $resultuid["avatar"] . "”改为“" . $params["avatar"] . "”，";
				}
				if (!empty($params["profession"]) && $params["profession"] != $resultuid["profession"]) {
					$dec .= "职业由“" . $resultuid["profession"] . "”改为“" . $params["profession"] . "”，";
				}
				if (!empty($params["signature"]) && $params["signature"] != $resultuid["signature"]) {
					$dec .= "个性签名由”" . $resultuid["signature"] . "“改为”" . $params["signature"] . "“，";
				}
				if (!empty($params["companyname"]) && $params["companyname"] != $resultuid["companyname"]) {
					$dec .= "所在公司由“" . $resultuid["companyname"] . "”改为“" . $params["companyname"] . "”，";
				}
				if (!empty($params["email"]) && $params["email"] != $resultuid["email"]) {
					$dec .= "邮件由“" . $resultuid["email"] . "”改为“" . $params["email"] . "”，";
				}
				if (!empty($params["country"]) && $params["country"] != $resultuid["country"]) {
					$dec .= "国家由“" . $resultuid["country"] . "”改为“" . $params["country"] . "”，";
				}
				if (!empty($params["province"]) && $params["province"] != $resultuid["province"]) {
					$dec .= "省份由“" . $resultuid["province"] . "”改为“" . $params["province"] . "”，";
				}
				if (!empty($params["city"]) && $params["city"] != $resultuid["city"]) {
					$dec .= "城市由“" . $resultuid["city"] . "”改为“" . $params["city"] . "”，";
				}
				if (!empty($params["region"]) && $params["region"] != $resultuid["region"]) {
					$dec .= "区由“" . $resultuid["region"] . "”改为“" . $params["region"] . "”，";
				}
				if (!empty($params["address1"]) && $params["address1"] != $resultuid["address1"]) {
					$dec .= "具体地址1由“" . $resultuid["address1"] . "”改为“" . $params["address1"] . "”，";
				}
				if (!empty($params["address2"]) && $params["address2"] != $resultuid["address2"]) {
					$dec .= "具体地址2由“" . $resultuid["address2"] . "”改为“" . $params["address2"] . "”，";
				}
				if (!empty($params["postcode"]) && $params["postcode"] != $resultuid["postcode"]) {
					$dec .= "邮编由“" . $resultuid["postcode"] . "”改为“" . $params["postcode"] . "”，";
				}
				if (!empty($params["phone_code"]) && $params["phone_code"] != $resultuid["phone_code"]) {
					$dec .= "国际电话区号由“" . $resultuid["phone_code"] . "”改为“" . $params["phone_code"] . "”，";
				}
				if (!empty($params["phonenumber"]) && $params["phonenumber"] != $resultuid["phonenumber"]) {
					$dec .= "电话由“" . $resultuid["phonenumber"] . "”改为“" . $params["phonenumber"] . "”，";
				}
				if (!empty($params["defaultgateway"]) && $params["defaultgateway"] != $resultuid["defaultgateway"]) {
					$arr = gateway_list();
					$arr = array_column($arr, "title", "name");
					$dec .= "选择默认支付接口由“" . ($arr[$resultuid["defaultgateway"]] ?? $resultuid["defaultgateway"]) . "”改为“" . ($arr[$params["defaultgateway"]] ?? $params["defaultgateway"]) . "”，";
				}
				if (!empty($params["notes"]) && $params["notes"] != $resultuid["notes"]) {
					$dec .= "管理员备注由“" . $resultuid["notes"] . "”改为“" . $params["notes"] . "”，";
				}
				if (!empty($params["groupid"]) && $params["groupid"] != $resultuid["groupid"]) {
					$clientGroups = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name")->where("id", $resultuid["groupid"])->find();
					$clientGroups1 = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name")->where("id", $params["groupid"])->find();
					$dec .= "客户分组由“" . ($clientGroups["group_name"] ?? "") . "”改为“" . ($clientGroups1["group_name"] ?? "") . "”，";
				}
				if ($params["status"] != $resultuid["status"]) {
					$str = "";
					switch ($resultuid["status"]) {
						case 1:
							$str = "正常";
							break;
						case 2:
							$str = "关闭";
							break;
						default:
							$str = "禁用";
							break;
					}
					if ($params["status"] == 1) {
						$dec .= "状态由\"" . $str . "\"改为\"正常\"，";
					} elseif ($params["status"] == 2) {
						$dec .= "状态由\"" . $str . "\"改为\"关闭\"，";
					} else {
						$dec .= "状态由\"" . $str . "\"改为\"禁用\"，";
					}
				}
				if (!empty($params["language"]) && $params["language"] != $resultuid["language"]) {
					$arr = ["zh-xg" => "中文繁体", "zh-cn" => "中文简体", "en-us" => "英语"];
					$dec .= "语言由“" . ($arr[$resultuid["language"]] ?? $resultuid["language"]) . "”改为“" . ($arr[$params["language"]] ?? $params["language"]) . "”，";
				}
				if (!empty($params["know_us"]) && $params["know_us"] != $resultuid["know_us"]) {
					$dec .= "了解途径由“" . $resultuid["know_us"] . "”改为“" . $params["know_us"] . "”，";
				}
				if (!empty($params["sale_id"]) && $params["sale_id"] != $resultuid["sale_id"]) {
					$uspre = \App\Support\ThinkDbBridge::name("user")->where("id", $resultuid["sale_id"])->field("user_nickname")->find();
					$us = \App\Support\ThinkDbBridge::name("user")->where("id", $params["sale_id"])->field("user_nickname")->find();
					$dec .= "销售由“" . ($uspre["user_nickname"] ?? "") . "”改为“" . ($us["user_nickname"] ?? "") . "”，";
				}
				if ($dec == "") {
					$dec = "什么也没修改";
				}
				active_log(sprintf($this->lang["UserManage_user_profilePost_success"], $uid, $dec), $uid, "", 1, 1, true);
				active_log(sprintf($this->lang["UserManage_user_profilePost_success_home"]), $uid, "", 2);
				unset($dec);
				return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 创建客户页面
	 * @description 接口说明:创建客户页面
	 * @return currencies:货币种类(所有默认值都在profile中找)
	 * @return country:国家列表
	 * @return areas:区域列表
	 * @return sms_country:国际电话区号:nicename(名称)+phone_code(区号)
	 * @return gateway:支付方式
	 * @return language:语言列表
	 * @return client_groups:用户组列表
	 * @return client_status:用户状态列表（0未激活，1激活，2关闭）
	 * @return customs:用户自定义字段@
	 * @customs  id:自定义字段ID
	 * @customs  fieldname:字段名称
	 * @customs  fieldtype:类型:text 文本框 link 链接 password 密码 dropdown 下拉 tickbox 选项框 textarea 文本区
	 * @customs  description:描述
	 * @customs  fieldoptions:选项
	 * @customs  regexpr:正则匹配
	 * @customs  required:1必填，0非必填
	 * @customs  sortorder:排序
	 * @author wyh
	 * @url /admin/create_client
	 * @method GET
	 */
	public function createClient()
	{
		$re = [];
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->select();
		foreach ($currencies as $key => $currency) {
			$currenciesFilter[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $currency);
		}
		$country = config("country.country");
		$language = get_language_list();
		$customs = $this->clients->customFields();
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		$re["currencies"] = $currenciesFilter;
		$re["language"] = $language;
		$re["sale"] = get_sale();
		$re["client_status"] = config("client_status");
		$re["country"] = $country;
		$re["customs"] = $customs;
		return jsonrule($re);
	}
	/**
	 * @title 创建客户页面提交
	 * @description 接口说明:创建客户页面提交
	 * @param .name:username type:string require:1 default:1 other: desc:用户名
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:sex type:int require:1 default:1 other: desc:性别（0未知，1男，2女）
	 * @param .name:avatar type:string require:0 default:1 other: desc:头像
	 * @param .name:profession type:string require:0 default:1 other: desc:职业
	 * @param .name:signature type:string require:0 default:1 other: desc:个性签名
	 * @param .name:companyname type:string require:0 default:1 other: desc:所在公司
	 * @param .name:email type:string require:0 default:0 other: desc:邮件
	 * @param .name:country type:string require:0 default:0 other: desc:国家
	 * @param .name:province type:string require:0 default:0 other: desc:省份
	 * @param .name:city type:string require:0 default:0 other: desc:城市
	 * @param .name:region type:string require:0 default:0 other: desc:区
	 * @param .name:address1 type:string require:0 default:1 other: desc:具体地址1
	 * @param .name:postcode type:string require:0 default:1 other: desc:邮编
	 * @param .name:phone_code type:int require:0 default:1 other: desc:电话区号
	 * @param .name:phonenumber type:string require:0 default:1 other: desc:电话
	 * @param .name:currency type:int require:0 default:1 other: desc:使用货币ID
	 * @param .name:defaultgateway type:string require:1 default:1 other: desc:选择默认支付接口
	 * @param .name:notes type:string require:0 default:0 other: desc:管理员备注
	 * @param .name:groupid type:int require:0 default:0 other: desc:用户组ID
	 * @param .name:status type:int require:0 default:0 other: desc:状态（0未激活，1激活，2关闭）
	 * @param .name:language type:string require:0 default:0 other: desc:语言(传zh_cn/zh_xg/en_us等)
	 * @param .name:know_us type:string require:0 default:0 other: desc:了解途径
	 * @param .name:custom[id] type:string require:0 default:0 other: desc:自定义字段值.形式：custom[id] = value;
	 * @param .name:is_sale type:string require:0 default:0 other: desc:是否是销售;
	 * @param .name:sale_is_use type:string require:0 default:0 other: desc:销售是否启用;
	 * @author wyh
	 * @url /admin/create_client_post
	 * @method POST
	 */
	public function createClientPost(ClientProfileRequest $request)
	{
		if ($request->isMethod("POST")) {
			$params = $request->validationData();
			if ($this->hasInvalidClientFields($params)) {
				return jsonrule(["status" => 400, "msg" => "客户资料格式错误"]);
			}
			$hookreturns = hook("client_details_validate", [
				"username" => $params["username"] ?? "", "marketing_emails_opt_in" => $params["marketing_emails_opt_in"] ?? null,
			] + $this->clientHookDetails($params));
			if (is_array($hookreturns) && !empty($hookreturns[0])) {
				active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], implode("\r\n", $hookreturns)));
				return jsonrule(["status" => 400, "msg" => implode("\r\n", $hookreturns)]);
			}
			if (($error = $request->validationError()) !== null) {
				active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], $error));
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			$params = $request->validated();
			if (empty($params["email"]) && empty($params["phonenumber"])) {
				active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], lang("SERVER_USER_PHONE_EMAIL")));
				return jsonrule(["status" => 400, "msg" => lang("SERVER_USER_PHONE_EMAIL")]);
			}
			if (!empty($params["password"])) {
				$params["password"] = cmf_password($params["password"]);
			}
			if (!empty($params["phonenumber"])) {
				$phone_exist = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $params["phonenumber"])->count();
				if ($phone_exist > 0) {
					active_log(sprintf($this->lang["UserManage_user_createClientPost_fail_phone"]));
					return jsonrule(["status" => 400, "msg" => lang("手机已存在用户使用")]);
				}
			}
			if (!empty($params["email"])) {
				$email_exist = \App\Support\ThinkDbBridge::name("clients")->where("email", $params["email"])->count();
				if ($email_exist > 0) {
					active_log(sprintf($this->lang["UserManage_user_createClientPost_fail_email"]));
					return jsonrule(["status" => 400, "msg" => lang("邮箱已存在用户使用")]);
				}
			}
			$default_id = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
			$currency = filter_var($params["currency"] ?? $default_id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			if ($currency === false || !ThinkDbBridge::name("currencies")->where("id", $currency)->value("id")) {
				active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], lang("CURRENCY_INVALID")));
				return jsonrule(["status" => 400, "msg" => lang("CURRENCY_INVALID")]);
			}
			$group = $params["groupid"] ?? 0;
			if ($group != 0) {
				$groupValid = \App\Support\ThinkDbBridge::name("client_groups")->where("id", $group)->find();
				if (!$groupValid) {
					active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], lang("GROUP_INVALID")));
					return jsonrule(["status" => 400, "msg" => lang("GROUP_INVALID")]);
				}
			}
			$language = isset($params["language"]) ? trim($params["language"]) : "zh-cn";
			if (!array_key_exists($language, get_language_list())) {
				active_log(sprintf($this->lang["UserManage_user_createClientPost_fail"], lang("LANGUAGE_INVALID")));
				return jsonrule(["status" => 400, "msg" => lang("LANGUAGE_INVALID")]);
			}
			$params["create_time"] = time();
			$customs = $params["custom"] ?? [];
			unset($params["custom"]);
			if (($error = $this->clientCustomError($customs)) !== null) {
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			$gateways = array_column(gateway_list(), "name");
			$defaultgateway = $params["defaultgateway"] ?? $gateways[0] ?? null;
			if ($defaultgateway === null || !in_array($defaultgateway, $gateways, true)) {
				return jsonrule(["status" => 400, "msg" => lang("无效支付方式")]);
			}
			$params["currency"] = $currency;
			$params["language"] = $language;
			$params["defaultgateway"] = $defaultgateway;
			$hasAvatar = !empty($params["avatar"]);
			if (!$hasAvatar) {
				$params["avatar"] = "用户头像2-" . rand(10, 20) . ".jpg";
			}
			$params["api_password"] = aesPasswordEncode(randStrToPass(12, 0));
			$params["api_open"] = 0;
			try {
				$userid = $this->clients->createClient($params, $customs, $hasAvatar, $this->moveClientAvatar(...));
			} catch (\Throwable $e) {
				report($e);
				return jsonrule(["status" => 400, "msg" => $e instanceof \DomainException ? $e->getMessage() : lang("ADD FAIL")]);
			}
			hook("client_add", ["userid" => $userid, "username" => $params["username"], "password" => $params["password"] ?? "",
				"initiative_renew" => 0] + $this->clientHookDetails($params));
			active_log(sprintf($this->lang["UserManage_user_createClientPost_success"], $params["username"], $userid), $userid);
			active_log(sprintf($this->lang["UserManage_user_createClientPost_success"], $params["username"], $userid), $userid, "", 2);
			return json(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	private function hasInvalidClientFields(array $params): bool
	{
		foreach ($params as $key => $value) {
			if ($key !== "custom" && $value !== null && !is_scalar($value)) {
				return true;
			}
		}
		return false;
	}

	private function clientHookDetails(array $params): array
	{
		$keys = ["sex", "avatar", "profession", "signature", "companyname", "email", "country", "province", "city", "region",
			"address1", "postcode", "phone_code", "phonenumber", "notes", "groupid"];
		$defaults = array_fill_keys($keys, null);
		return array_replace($defaults, array_intersect_key($params, $defaults));
	}

	private function clientCustomError(mixed $values): ?string
	{
		if (!is_array($values)) {
			return "客户自定义字段格式错误";
		}
		foreach ($values as $value) {
			if ($value !== null && !is_scalar($value)) {
				return "客户自定义字段格式错误";
			}
		}
		$fields = (new Customfield())->getCustomfields(0, "client", "id,fieldname,fieldtype,fieldoptions,required,regexpr");
		foreach ($fields as $field) {
			$value = (string) ($values[$field["id"]] ?? "");
			if ($value === "" && $field["required"]) {
				return $field["fieldname"] . "必须";
			}
			if ($value === "") {
				continue;
			}
			$pattern = $field["regexpr"];
			if (($pattern && !preg_match("/" . str_replace("/", "\\/", $pattern) . "/", $value))
				|| ($field["fieldtype"] === "dropdown" && !in_array($value, explode(",", $field["fieldoptions"]), true))) {
				return $field["fieldname"] . "格式错误";
			}
		}
		return null;
	}

	private function moveClientAvatar(string $filename): void
	{
		$avatar = app(\App\Services\Logic\Upload::class)->moveTo($filename, config("client_avatar"));
		if (is_array($avatar) && isset($avatar["error"])) {
			throw new \DomainException($avatar["error"]);
		}
	}
	/**
	 * @title 关闭(或者开启)客户
	 * @description 接口说明:关闭(或者开启)客户
	 * @param .name:uid type:int require:1 default:0 other: desc:客户ID
	 * @author wyh
	 * @url /admin/close_client/:uid
	 * @param .name:type type:string require:1 default:1 other: desc:类型：close关闭客户，open开启
	 * @method GET
	 */
	public function closeClient(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = isset($params["uid"]) ? intval($params["uid"]) : "";
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$type = isset($params["type"]) ? $params["type"] : "close";
		if ($type == "close") {
			try {
				$clients = $this->clients->closeClient($uid);
				active_log(sprintf($this->lang["UserManage_user_closeClient_success"], $clients["username"], $uid), $uid);
				hook("client_close", ["userid" => $uid]);
			} catch (\Exception $e) {
				return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		} elseif ($type == "open") {
			\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["status" => 1]);
			$clients = \App\Support\ThinkDbBridge::name("clients")->field("status,username")->where("id", $uid)->find();
			active_log(sprintf($this->lang["UserManage_user_openClient_success"], $clients["username"], $uid), $uid);
			return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => "错误操作"]);
		}
	}
	/**
	 * @title 删除客户
	 * @description 接口说明:删除客户
	 * @param .name:uid type:int require:1 default:0 other: desc:客户ID
	 * @author wyh
	 * @url /admin/delete_client/:uid
	 * @method GET
	 */
	public function deleteClient(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = filter_var($params["uid"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		if ($uid === false) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 400, "msg" => \lang("NOT_USER_ID")]);
		}
		try {
			$result = $this->clients->deleteClient($uid);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
		}
		if ($result["status"] !== 200) {
			return jsonrule($result);
		}
		$client = $result["client"];
		$avatar = $client["avatar"];
		$avatarDirectory = (string) $this->getAvatar;
		if ($avatarDirectory !== "" && $avatar && basename($avatar) === $avatar && !str_starts_with($avatar, "用户头像")
			&& !ThinkDbBridge::name("clients")->where("avatar", $avatar)->value("id")) {
			@unlink(rtrim($avatarDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $avatar);
		}
		active_log(sprintf($this->lang["UserManage_user_deleteClient_success"], $client["username"], $uid), $uid);
		active_log(sprintf($this->lang["UserManage_user_deleteClient_success"], $client["username"], $uid), $uid, "", 2);
		hook("client_delete", ["userid" => $uid]);
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
	/**
	 * @title 日志记录
	 * @description 接口说明:日志记录
	 * @author 刘国栋
	 * @url log_record
	 * @method GET
	 * @time 2020-05-21
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页条数
	 * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
	 * @param name:search_desc type:string  require:0  default: other: desc:通过描述查询
	 * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:type type:string  require:0  default:asc other: desc:可选参数(值：host),服务器里的日志
	 * @param name:keywords type:string  require:0  default:asc other: desc:keywords关键字搜索
	 * @param name:uid type:int  require:0  default:1 other: desc:用户id
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  description:描述
	 * @log_list  user:用户
	 * @log_list  ipaddr:ip地址
	 * @return count:数量
	 */
	public function logRecord(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"] ?? 0);
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$page = isset($param["page"]) ? intval($param["page"]) : config("page");
		$limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sorting = $param["sorting"] ?? "DESC";
		[$count, $logs] = $this->clients->activityPage($uid, $param, $page, $limit, $orderby, $sorting);
		foreach ($logs as &$log) {
			if (!empty($log["port"])) {
				$log["ipaddr"] .= ":" . $log["port"];
			}
		}
		unset($log);
		$returndata = [];
		$returndata["count"] = $count;
		$returndata["log_list"] = AdminLogDescription::rows($logs, "description");
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}
	/**
	 * @title 认证列表
	 * @description 接口说明:认证列表
	 * @param .name:order type:string require:0 default:id other: desc:排序字段
	 * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
	 * @param .name:type type:int require:1 default:1 other: desc:认证类型1=公司2=个人
	 * @return .auth_user_id:用户id
	 * @return .auth_rela_name:真实姓名
	 * @return .auth_card_type:认证方式1=大陆 0 =非大陆
	 * @return .auth_card_number:认证卡号
	 * @return .company_name:公司名称
	 * @return .company_organ_code:公司代码
	 * @return .img_one:正面照片
	 * @return .img_two:反面照片
	 * @return .img_three:公司执照
	 * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
	 * @return .cerify_id:阿里认证id
	 * @return .auth_fail:失败原因
	 * @return .create_time:创建时间
	 * @return .update_time:修改时间
	 * @author liyongjun
	 * @url /admin/cerify_list
	 * @method GET
	 */
	public function cerify_list(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$page = isset($param["page"][0]) && $param["page"] >= 1 ? \intval($param["page"]) : 1;
		$limit = isset($param["limit"][0]) && $param["limit"] >= 10 ? \intval($param["limit"]) : 10;
		$order = isset($param["order"][0]) ? \strval($param["order"]) : "id";
		$sort = isset($param["sort"][0]) && $param["sort"] === "ASC" ? "ASC" : "DESC";
		$where = [];
		$table_name = "certifi_person";
		if (isset($param["type"]) === 2) {
			$table_name = "certifi_company";
		}
		$list = \App\Support\ThinkDbBridge::name($table_name)->where($where)->order($order, $sort)->page($page, $limit)->select();
		$count = \App\Support\ThinkDbBridge::name($table_name)->where($where)->count();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $list, "total" => $count, "page" => $page, "limit" => $limit]]);
	}
	/**
	 * @title 实名认证日志列表
	 * @description 接口说明:实名认证日志列表
	 * @param .name:order type:string require:0 default:id other: desc:排序字段
	 * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
	 * @param .name:type type:int require:0 default:1 other: desc:认证类型1=公司2=个人3=个人转公司
	 * @param .name:status  type:int require:0 default:1 other: desc:1已认证，2未通过，3待审核，4已提交资料
	 * @param .name:uid  type:int require:0 default:1 other: desc:用户id
	 * @param .name:keywords  type:string require:0 default:1 other: desc:关键字
	 * @return .auth_user_id:用户id
	 * @return .auth_rela_name:真实姓名
	 * @return .auth_card_type:认证方式1=大陆 0 =非大陆
	 * @return .auth_card_number:认证卡号
	 * @return .company_name:公司名称
	 * @return .company_organ_code:公司代码
	 * @return .pic:照片集合
	 * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
	 * @return .error:失败原因
	 * @return .create_time:创建时间
	 * @return .type:认证类型1=个人2=企业3=个人转企业
	 * @return .is_newest:是否最新false/true
	 * @author liyongjun
	 * @url /admin/cerify_log_list
	 * @method GET
	 */
	public function cerifyLogList22(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$page = isset($param["page"][0]) && $param["page"] >= 1 ? \intval($param["page"]) : 1;
		$limit = isset($param["limit"][0]) && $param["limit"] >= 10 ? \intval($param["limit"]) : 10;
		$order = isset($param["order"][0]) ? \strval($param["order"]) : "id";
		$sort = isset($param["sort"][0]) && $param["sort"] === "ASC" ? "ASC" : "DESC";
		$where = [];
		if (isset($param["type"]) && $param["type"] > 0) {
			$where[] = ["a.type", "=", $param["type"]];
		}
		if (isset($param["status"]) && $param["status"] > 0) {
			$where[] = ["a.status", "=", $param["status"]];
		}
		if (isset($param["uid"]) && $param["uid"] > 0) {
			$where[] = ["a.uid", "=", $param["uid"]];
		}
		[$count, $list] = $this->clients->certificationLogDetails($where, $param["keywords"] ?? "", $page, $limit, $order, $sort);
		[$latest, $clients, $plugins] = $this->clients->certificationRelations(array_column($list, "uid"));
		$url = $this->getImage;
		foreach ($list as &$v) {
			$v["is_newest"] = false;
			$v["is_newest"] = $v["id"] === ($latest[$v["uid"]] ?? null);
			if (isset($v["pic"][0])) {
				$tmp = explode(",", $v["pic"]);
				$v["pic"] = array_map(function ($v1) use($url) {
					return $url . $v1;
				}, $tmp);
			} else {
				$v["pic"] = [];
			}
			$v["user"] = $clients[$v["uid"]] ?? (object) [];
			$name = $plugins[$v["certifi_type"]] ?? null;
			$v["certype"] = $name ?: "人工审核";
			$v["custom_fields_log"] = json_decode($v["custom_fields_log"], true) ?: [];
			$v["custom_fields_log_arr"] = [];
			if ($v["custom_fields_log"]) {
				$cname = cmf_parse_name($v["certifi_type"]);
				$customfields = getCertificationCustomFields($cname, "certification");
				$i = 0;
				foreach ($customfields as $customfield) {
					$i++;
					$i <= 10 && ($v["custom_fields_log_arr"][] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $v["custom_fields_log"]["custom_fields" . $i] ?? ""]);
				}
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $list, "total" => $count, "page" => $page, "limit" => $limit]]);
	}
	/**
	 * @title 实名认证日志列表
	 * @description 接口说明:实名认证日志列表
	 * @param .name:order type:string require:0 default:id other: desc:排序字段
	 * @param .name:sort type:string require:0 default:DESC other: desc:排序规则
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:10 other: desc:每页数据量
	 * @param .name:type type:int require:0 default:1 other: desc:认证类型1=公司2=个人3=个人转公司
	 * @param .name:status  type:int require:0 default:1 other: desc:1已认证，2未通过，3待审核，4已提交资料
	 * @param .name:uid  type:int require:0 default:1 other: desc:用户id
	 * @param .name:keywords  type:string require:0 default:1 other: desc:关键字
	 * @return .auth_user_id:用户id
	 * @return .auth_rela_name:真实姓名
	 * @return .auth_card_type:认证方式1=大陆 0 =非大陆
	 * @return .auth_card_number:认证卡号
	 * @return .company_name:公司名称
	 * @return .company_organ_code:公司代码
	 * @return .pic:照片集合
	 * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
	 * @return .error:失败原因
	 * @return .create_time:创建时间
	 * @return .type:认证类型1=个人2=企业3=个人转企业
	 * @return .is_newest:是否最新false/true
	 * @author liyongjun
	 * @url /admin/cerify_log_list
	 * @method GET
	 */
	public function cerifyLogList(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$page = max(1, intval($param["page"] ?? config("page")));
		$limit = max(1, intval($param["limit"] ?? config("limit")));
		[$count, $model] = $this->clients->certificationLogPage($param, $page, $limit);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $this->getCerifyPackData($model), "total" => $count, "page" => $page, "limit" => $limit]]);
	}
	/**
	 * @title 实名认证日志历史记录列表
	 * @description 接口说明:实名认证日志历史记录列表
	 * @param .name:id  type:int require:1 default: other: desc:记录id
	 * @return .auth_user_id:用户id
	 * @return .auth_rela_name:真实姓名
	 * @return .auth_card_type:认证方式1=大陆 0 =非大陆
	 * @return .auth_card_number:认证卡号
	 * @return .company_name:公司名称
	 * @return .company_organ_code:公司代码
	 * @return .pic:照片集合
	 * @return .status:认证状态1已认证，2未通过，3待审核，4已提交资料
	 * @return .error:失败原因
	 * @return .create_time:创建时间
	 * @return .type:认证类型1=个人2=企业3=个人转企业
	 * @return .is_newest:是否最新false/true
	 * @author xue
	 * @url /admin/cerify_history_log
	 * @method GET
	 */
	public function getCerifyHistoryLog(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$id = intval($param["id"] ?? 0);
		if ($id <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$record = ThinkDbBridge::name("certifi_log")->where("id", $id)->find();
		if (!$record) {
			return jsonrule(["status" => 400, "msg" => "记录不存在"]);
		}
		if (!$this->mayAccessClientId((int) ($record["uid"] ?? 0))) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$page = max(1, intval($param["page"] ?? config("page")));
		$limit = max(1, intval($param["limit"] ?? config("limit")));
		[$count, $model] = $this->clients->certificationHistory($id);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["list" => $this->getCerifyPackData($model), "total" => $count, "page" => $page, "limit" => $limit]]);
	}
	protected function getCerifyPackData($model)
	{
		$plugin_name = \App\Support\ThinkDbBridge::name("plugin")->where("module", "certification")->select()->toArray();
		$certifi_type = $plugin_name ? array_column($plugin_name, "title", "name") : [];
		$url = $this->getImage;
		foreach ($model as &$v) {
			$v["is_newest"] = true;
			if (isset($v["pic"][0])) {
				$tmp = explode(",", $v["pic"]);
				$v["pic"] = array_map(function ($v1) use($url) {
					return $v1 ? $url . $v1 : "";
				}, $tmp);
			} else {
				$v["pic"] = [];
			}
			$v["certype"] = $certifi_type[$v["certifi_type"]] ?? "人工审核";
			$v["custom_fields_log"] = json_decode($v["custom_fields_log"], true) ?: [];
			$v["custom_fields_log_arr"] = [];
			if ($v["custom_fields_log"]) {
				$cname = cmf_parse_name($v["certifi_type"]);
				$customfields = getCertificationCustomFields($cname, "certification");
				$i = 0;
				foreach ($customfields as $customfield) {
					$i++;
					$i <= 10 && ($v["custom_fields_log_arr"][] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $v["custom_fields_log"]["custom_fields" . $i] ?? ""]);
				}
			}
		}
		return $model;
	}
	/**
	 * @title 客户个人实名认证详情
	 * @description 接口说明:客户个人实名认证详情
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @return .uid:用户id
	 * @return .name:用户名
	 * @return .card_type:身份证类型：1大陆，0非大陆
	 * @return .idcard:身份证号码
	 * @return .status:认证状态(1已认证，2未通过，3待审核，4提交资料）
	 * @return .img_one:身份证正面地址
	 * @return .img_two:身份证反面地址
	 * @return .img_three:执照照片
	 * @return .auth_fail:认证失败原因
	 * @return .certify_id:认证ID
	 * @return .create_time:认证时间
	 * @return .company_name:企业名称
	 * @return .company_organ_code:企业代码
	 * @return .update_time:
	 * @return .type:认证类型1=个人2=企业
	 * @author wyh
	 * @url /admin/certifi_person_detail/:client_id
	 * @method GET
	 */
	public function certifiPersonDetail(Request $request)
	{
		$data = ["status" => 0];
		$params = AdminRequestInput::all($request);
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", intval($params["client_id"]))->order("id", "DESC")->find();
		if (!isset($log["id"])) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $data, "card_type" => $this->cardType]);
		}
		if (!$this->check1($params["client_id"])) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$type = 1;
		$table = "certifi_person";
		if (isset($log["id"]) && $log["type"] > 1) {
			$type = 2;
			$table = "certifi_company";
			$status = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", intval($params["client_id"]))->value("status");
			if ($status == 2) {
				$type = 1;
				$table = "certifi_person";
			}
		}
		$detail = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", intval($params["client_id"]))->find();
		$person = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $detail);
		$data["uid"] = $person["auth_user_id"];
		$data["name"] = $person["auth_real_name"];
		$data["card_type"] = $person["auth_card_type"];
		$data["idcard"] = $person["auth_card_number"];
		$data["company_name"] = $person["company_name"] ?? "";
		$data["company_organ_code"] = $person["company_organ_code"] ?? "";
		$data["status"] = $person["status"];
		$data["auth_fail"] = $person["auth_fail"];
		$data["certify_id"] = $person["certify_id"];
		$data["create_time"] = $person["create_time"];
		$data["update_time"] = $person["update_time"];
		$data["img_one"] = $person["img_one"] ? $this->getImage . $person["img_one"] : "";
		$data["img_two"] = $person["img_two"] ? $this->getImage . $person["img_two"] : "";
		$data["img_three"] = $person["img_three"] ? $this->getImage . $person["img_three"] : "";
		$data["type"] = $type;
		if (empty($person) && $status == 2 && $table == "certifi_person") {
			$data["status"] = 2;
			$data["type"] = 2;
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $data, "card_type" => $this->cardType]);
	}
	/**
	 * @title 客户个人实名认证修改
	 * @description 接口说明:客户个人实名认证修改
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @param .name:real_name type:int require:1 default:1 other: desc:真实姓名
	 * @param .name:card_type type:int require:1 default:1 other: desc:卡类型：0非大陆，1大陆(默认)
	 * @param .name:idcard type:int require:1 default:1 other: desc:身份证号
	 * @param .name:idimage[] type:int require:1 default:1 other: desc:多文件上传:身份证正面照片、身份证反面照片
	 * @author wyh
	 * @url /admin/certifi_person_modify
	 * @method POST
	 */
	public function certifiPersonModify(ClientCertificationRequest $request)
	{
		if ($request->isMethod("POST")) {
			$re = [];
			$data = $request->validationData();
			$clientid = $data["client_id"];
			if (!$this->check1($clientid)) {
				return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
			}
			$idcard = $data["idcard"];
			if (!is_string($idcard)) {
				return jsonrule(["status" => 406, "msg" => $request->validationError()]);
			}
			$result = checkOtherUsed($idcard, $clientid);
			if ($result["status"] == 1001) {
				return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
			}
			$certifi["auth_user_id"] = $clientid;
			$cardtype = $data["card_type"] ?? 1;
			if (!is_scalar($cardtype) || ($cardtype != 0 && $cardtype != 1)) {
				return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_TYPE_INVALID")]);
			}
			if (($error = $request->validationError()) !== null) {
				return jsonrule(["status" => 406, "msg" => $error]);
			}
			if ($cardtype == 0 && !preg_match("/^((\\s?[A-Za-z])|([A-Za-z]{2}))\\d{6}(\\([0−9aA]\\)|[0-9aA])\$/", $idcard) && !preg_match("/^[a-zA-Z][0-9]{9}\$/", $idcard) && !preg_match("/^[1|5|7][0-9]{6}\\([0-9Aa]\\)/", $idcard)) {
				return jsonrule(["status" => 406, "msg" => lang("CERTIFI_CARD_INVALID")]);
			}
			$data = $request->validated();
			$certifi["auth_real_name"] = $data["real_name"];
			$certifi["auth_card_type"] = $data["card_type"];
			$certifi["auth_card_number"] = $data["idcard"];
			$files = $request->file("idimage", []);
			$files = is_array($files) ? $files : [];
			if (empty($files[0])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_FRONT");
				return jsonrule($re);
			}
			if (empty($files[1])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_BACK");
				return jsonrule($re);
			}
			$upload = new \app\common\logic\Upload();
			$result = $upload->uploadMultiHandle($files);
			if ($result["status"] == 200) {
				$addresses = explode(",", $result["savename"]);
				$certifi["img_one"] = $addresses[0];
				$certifi["img_two"] = $addresses[1];
			} else {
				return jsonrule($result);
			}
			$certifi["status"] = 3;
			$checkuser = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->find();
			if (!empty($checkuser)) {
				$imgone = $checkuser["img_one"];
				$imgtwo = $checkuser["img_two"];
				if ($imgone) {
					unlink($this->getImage . $imgone);
				}
				if ($imgtwo) {
					unlink($this->getImage . $imgtwo);
				}
				$certifi["update_time"] = time();
				$res = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $clientid)->update($certifi);
			} else {
				$certifi["create_time"] = time();
				$res = \App\Support\ThinkDbBridge::name("certifi_person")->insertGetId($certifi);
			}
			if ($res) {
				$description = "客户个人实名认证修改 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . "- 成功";
				active_log($description, $clientid);
				$re["status"] = 200;
				$re["msg"] = lang("UPLOAD SUCCESS");
				return jsonrule($re);
			} else {
				$description = "客户个人实名认证修改 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - " . lang("UPLOAD FAIL");
				active_log($description, $clientid);
				$re["status"] = 400;
				$re["msg"] = lang("UPLOAD FAIL");
				return jsonrule($re);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 客户企业实名认证详情
	 * @description 接口说明:客户企业实名认证详情
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @return .uid:用户id
	 * @return .name:用户名
	 * @return .card_type:身份证类型：1大陆，0非大陆
	 * @return .idcard:身份证号码
	 * @return .company_name:企业名称
	 * @return .company_organ_code:营业执照号码
	 * @return .status:认证状态:（空：未认证，1已认证，2未通过，3待审核，4提交资料）
	 * @return .img_one:身份证正面地址
	 * @return .img_two:身份证反面地址
	 * @return .img_three:公司营业执照地址
	 * @return .auth_fail:认证失败原因
	 * @return .certify_id:认证ID
	 * @return .create_time:
	 * @return .update_time:
	 * @author wyh
	 * @url /admin/certifi_company_detail/:client_id
	 * @method GET
	 */
	public function certifiCompanyDetail(Request $request)
	{
		$params = AdminRequestInput::all($request);
		if (!$this->check1($params["client_id"])) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$company = \App\Support\ThinkDbBridge::name("certifi_company")->field("auth_user_id,auth_real_name,auth_card_type,auth_card_number,
            company_name,company_organ_code,
            status,img_one,img_two,img_three,auth_fail,certify_id,create_time,update_time")->where("auth_user_id", intval($params["client_id"]))->find();
		// 该客户未提交企业认证时 find() 返回 null，PHP 8 下 array_map(null) 会致命错误
		if (empty($company)) {
			return jsonrule(["status" => 400, "msg" => "该客户暂无企业认证信息"]);
		}
		$company = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $company);
		$companyFilter["uid"] = $company["auth_user_id"];
		$companyFilter["name"] = $company["auth_real_name"];
		$companyFilter["card_type"] = $company["auth_card_type"];
		$companyFilter["idcard"] = $company["auth_card_number"];
		$companyFilter["company_name"] = $company["company_name"];
		$companyFilter["company_organ_code"] = $company["company_organ_code"];
		$companyFilter["status"] = $company["status"];
		$companyFilter["img_one"] = $company["img_one"] ? $this->getImage . $company["img_one"] : "";
		$companyFilter["img_two"] = $company["img_two"] ? $this->getImage . $company["img_two"] : "";
		$companyFilter["img_three"] = $company["img_three"] ? $this->getImage . $company["img_three"] : "";
		$companyFilter["auth_fail"] = $company["auth_fail"];
		$companyFilter["create_time"] = $company["create_time"];
		$companyFilter["update_time"] = $company["update_time"];
		$description = "查看客户企业实名认证详情 -  User ID:" . $params["client_id"] . " - 成功";
		active_log($description, $params["client_id"]);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "certifi_message" => $companyFilter, "card_type" => $this->cardType]);
	}
	/**
	 * @title 客户企业实名认证修改
	 * @description 接口说明:客户企业实名认证修改
	 * @param .name:company_name type:string require:1 default:1 other: desc:企业名称
	 * @param .name:company_organ_code type:string require:1 default:1 other: desc:营业执照号码
	 * @param .name:real_name type:string require:1 default:1 other: desc:提交人姓名
	 * @param .name:card_type type:tinyint require:1 default:1 other: desc:card类型：1内地身份证(默认)；0港澳台身份证
	 * @param .name:idcard type:string require:1 default:1 other: desc:身份证号
	 * @param .name:idimage[] type:image require:1 default:1 other: desc:身份证正面、反面、公司营业执照（多文件上传）
	 * @author wyh
	 * @url /admin/certifi_company_modify
	 * @method POST
	 */
	public function certifiCompanyModify(ClientCertificationRequest $request)
	{
		if ($request->isMethod("POST")) {
			$re = [];
			$data = $request->validationData();
			$clientid = $data["client_id"];
			$idcard = $data["idcard"];
			if (!is_string($idcard)) {
				return jsonrule(["status" => 406, "msg" => $request->validationError()]);
			}
			$result = checkOtherUsed($idcard, $clientid);
			if ($result["status"] == 1001) {
				return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
			}
			$certifi["auth_user_id"] = $clientid;
			if (!$this->check1($clientid)) {
				return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
			}
			$cardtype = $data["card_type"] ?? 1;
			if (!is_scalar($cardtype) || ($cardtype != 0 && $cardtype != 1)) {
				return jsonrule(["status" => 400, "msg" => lang("CERTIFI_CARD_TYPE_INVALID")]);
			}
			if (($error = $request->validationError()) !== null) {
				return jsonrule(["status" => 406, "msg" => $error]);
			}
			if ($cardtype == 0 && !preg_match("/^((\\s?[A-Za-z])|([A-Za-z]{2}))\\d{6}(\\([0−9aA]\\)|[0-9aA])\$/", $idcard) && !preg_match("/^[a-zA-Z][0-9]{9}\$/", $idcard) && !preg_match("/^[1|5|7][0-9]{6}\\([0-9Aa]\\)/", $idcard)) {
				return jsonrule(["status" => 406, "msg" => lang("CERTIFI_CARD_INVALID")]);
			}
			$data = $request->validated();
			$certifi["company_name"] = $data["company_name"];
			$certifi["company_organ_code"] = $data["company_organ_code"];
			$certifi["auth_real_name"] = $data["real_name"];
			$certifi["auth_card_number"] = $data["idcard"];
			$certifi["auth_card_type"] = $data["card_type"];
			$files = $request->file("idimage", []);
			$files = is_array($files) ? $files : [];
			if (empty($files[0])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_FRONT");
				return jsonrule($re);
			}
			if (empty($files[1])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_BACK");
				return jsonrule($re);
			}
			if (empty($files[2])) {
				$re["status"] = 400;
				$re["msg"] = lang("LICENSE_SCAN");
				return $re;
			}
			$upload = new \app\common\logic\Upload();
			$result = $upload->uploadMultiHandle($files);
			if ($result["status"] == 200) {
				$addresses = explode(",", $result["savename"]);
				$certifi["img_one"] = $addresses[0];
				$certifi["img_two"] = $addresses[1];
				$certifi["img_three"] = $addresses[2];
			} else {
				return jsonrule($result);
			}
			$certifi["status"] = 3;
			$checkuser = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
			if (!empty($checkuser)) {
				$imgone = $checkuser["img_one"];
				$imgtwo = $checkuser["img_two"];
				$imgthree = $checkuser["img_three"];
				if ($imgone) {
					unlink($this->getImage . $imgone);
				}
				if ($imgtwo) {
					unlink($this->getImage . $imgtwo);
				}
				if ($imgthree) {
					unlink($this->getImage . $imgthree);
				}
				$certifi["update_time"] = time();
				$res = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->update($certifi);
			} else {
				$certifi["create_time"] = time();
				$res = \App\Support\ThinkDbBridge::name("certifi_company")->insertGetId($certifi);
			}
			if ($res) {
				$description = "客户企业实名认证修改成功 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - 成功";
				active_log($description, $clientid);
				$re["status"] = 200;
				$re["msg"] = lang("UPLOAD SUCCESS");
				return jsonrule($re);
			} else {
				$description = "客户企业实名认证修改成功 -  User ID:" . $clientid . " - 修改前身份证:" . $certifi["auth_card_number"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $certifi["auth_real_name"] . " - 卡类型:" . $certifi["auth_card_type"] . " -- 修改后身份证:" . $data["idcard"] . " -- 企业名称:" . $data["company_name"] . " -- 营业执照:" . $data["company_organ_code"] . " - 真实姓名:" . $data["real_name"] . " - 卡类型:" . $data["card_type"] . " - 错误:" . lang("UPLOAD FAIL");
				active_log($description, $clientid);
				$re["status"] = 400;
				$re["msg"] = lang("UPLOAD FAIL");
				return jsonrule($re);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 客户个人认证图片下载
	 * @description 接口说明:客户个人认证图片下载
	 * @param .name:client_id type:int require:1 default:1 other: desc:客户ID
	 * @param .name:type type:string require:0 default:1 other: desc:图片类型：type=idfront(身份证正面照)或者type=idback(身份证反面)
	 * @author wyh
	 * @url /admin/certifi_person_download
	 * @method GET
	 */
	public function certifiPersonDownload(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$clientId = $params["client_id"] ?? 0;
		if (!$this->check1($clientId)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$type = $params["type"] ?? "";
		$imageAddress = \App\Support\ThinkDbBridge::name("certifi_person")->field("img_one,img_two")->where("id", $clientId)->find();
		if ($type == "idfront" && !empty($imageAddress["img_one"])) {
			$file_dir = $this->saveImage . $imageAddress["img_one"];
			$download = new \think\response\Download($file_dir);
			return $download->name($clientId . "_idfront", true);
		}
		if ($type == "idback" && !empty($imageAddress["img_two"])) {
			$file_dir = $this->saveImage . $imageAddress["img_two"];
			$download = new \think\response\Download($file_dir);
			return $download->name($clientId . "_idback", true);
		}
		$description = "下载客户个人认证图片 -  User ID:" . $clientId . "- 类型:" . $type . " - 成功";
		active_log($description, $clientId);
		return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
	}
	/**
	 * @title 客户认证图片下载
	 * @description 接口说明:客户认证图片下载
	 * @param .name:id type:int require:1 default:1 other: desc:记录id
	 * @param .name:type type:int require:1 default:1 other: desc:图片类型0=正面1=反面2=执照
	 * @author wyh
	 * @url /admin/certifi_download
	 * @method GET
	 */
	public function certifiDownload(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$id = intval($params["id"] ?? 0);
		$type = filter_var($params["type"] ?? null, FILTER_VALIDATE_INT);
		if ($id <= 0 || $type === false || $type < 0) {
			return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
		}
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $id)->find();
		if ($log && !$this->mayAccessClientId((int) ($log["uid"] ?? 0))) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$pic = isset($log["pic"][0]) ? explode(",", $log["pic"]) : [];
		if (isset($pic[$type][0])) {
			$filenameParts = explode("^", $pic[$type]);
			return download($this->saveImage . $pic[$type], end($filenameParts));
		}
		$description = "下载客户认证图片 -  认证id:" . $id . "- 类型:" . $type . " - 成功";
		active_log($description);
		return jsonrule(["status" => 400, "msg" => lang("USER_CERTIFI_FILE_NO_EXIST")]);
	}
	/**
	 * @title 修改认证状态
	 * @description 接口说明:修改认证状态
	 * @param .name:uid type:int require:1 default:1 other: desc:用户id
	 * @param .name:type type:int require:1 default:1 other: desc:认证类型1=个人2=企业
	 * @param .name:status type:int require:1 default:1 other: desc:状态1已认证，2未通过，3待审核，4已提交资料
	 * @param .name:error type:int require:0 default:1 other: desc:驳回原因
	 * @author wyh
	 * @url /admin/certifi_status
	 * @method POST
	 */
	public function certifiStatus(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$error = "";
		if (isset($params["error"][0])) {
			$error = $params["error"];
		}
		if (!isset($params["status"]) || $params["status"] >= 5 || $params["status"] <= 0) {
			return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
		}
		$uid = $params["uid"] ?? 0;
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		if (!in_array((int) ($params["type"] ?? 0), [1, 2], true)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$table = $params["type"] == 1 ? "certifi_person" : "certifi_company";
		$certifi = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
		if (empty($certifi["id"])) {
			active_log("修改认证状态 -  User ID:" . $uid . " - 类型:" . $table . " - 错误:" . lang("USER_UNCERTIFI"), $uid);
			return jsonrule(["status" => 400, "msg" => lang("USER_UNCERTIFI")]);
		}
		if ($params["status"] == 1) {
			$certifimodel = new \app\home\model\CertificationModel();
			if ($certifimodel->checkOtherUsed($certifi["auth_card_number"], $uid)) {
				$description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . lang("CERTIFI_CARD_HAS_USED_BY_OTHER");
				active_log($description, $params["uid"]);
				return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
			}
		}
		if ($certifi["status"] == $params["status"]) {
			$description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . lang("CERTIFI_CARD_INVALID");
			active_log($description, $params["uid"]);
			return jsonrule(["status" => 406, "msg" => lang("CERTIFI_CARD_INVALID")]);
		}
		try {
			$this->clients->setCertificationStatus($table, $uid, $certifi["id"], $params, $error, $this->passSendSms(...));
		} catch (\Exception $e) {
			$description = "修改认证状态 -  User ID:" . $params["uid"] . " - 类型:" . $table . " - 变化前status:" . $certifi["status"] . " - 变化后:" . $params["status"] . " - certifi_log:(status)=>" . $params["status"] . " - 错误:" . $e->getMessage();
			active_log($description, $params["uid"]);
			return jsonrule(["status" => 406, "msg" => $e->getMessage()]);
		}
		unsuspendAfterCertify($uid);
		$description = "";
		switch ($params["status"]) {
			case 1:
				$description = "实名认证通过 -  User ID:" . $params["uid"];
				break;
			case 2:
				$description = "实名认证驳回 -  User ID:" . $params["uid"];
				break;
			case 3:
				$description = "实名认证待审核通过 -  User ID:" . $params["uid"];
				break;
			case 4:
				$description = "实名认证已提交资料 -  User ID:" . $params["uid"];
				break;
		}
		active_log($description, $params["uid"]);
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
	/**
	 * @title 用户账单列表
	 * @description 接口说明:
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @param .name:hostid type:int require:0  other: desc:产品id
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:页长
	 * @param .name:order type:mix require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序desc/sort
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
	 * @author wyh
	 * @url /admin/user_invoice
	 * @method get
	 */
	public function userInvoice(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = isset($params["uid"]) ? intval($params["uid"]) : "";
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
		}
		$page = (int) ($request->query("page") ?? 1);
		$limit = (int) ($request->query("limit") ?? 10);
		$order = ($request->query("order") ?? "id");
		$sort = ($request->query("sort") ?? "DESC");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
			$order = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		[$count, $invocies] = $this->clients->invoicePage($params, $page, $limit, $order, $sort);
		$type_arr = config("invoice_type_all");
		$gateway = gateway_list();
		$invocies = $this->formatClientInvoices($invocies, $type_arr, $gateway);
		$status = config("invoice_payment_status");
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invocies" => $invocies, "invoice_status" => $status]);
	}
	/**
	 * @title 交易流水列表
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/user_productaccounts
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 * @param .name:hid type:int require:0 default:1 other: desc:可选参数,产品ID
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段,username,create_time,gateway,description,amount_in,fees,amount_out
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:show type:string require:0  other: desc:显示类型(amount_in/amount_out)
	 * @param .name:description type:string require:0  other: desc:描述
	 * @param .name:trans_id type:int require:0  other: desc:付款流水号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:gateway type:int require:0  other: desc:支付方式
	 * @return
	 */
	public function userProductaccounts(Request $request)
	{
		$data = AdminRequestInput::all($request);
		$order = isset($data["order"]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"]) ? trim($data["sort"]) : "DESC";
		if (!in_array($order, ["id", "username", "create_time", "gateway", "description", "amount_in", "fees", "amount_out"])) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$limit = isset($data["limit"]) ? intval($data["limit"]) : config("limit");
		$page = isset($data["page"]) ? intval($data["page"]) : config("page");
		$scope = $this->restrictsClientScope() ? $this->str : null;
		[$count, $rows] = $this->clients->accountPage($data, $scope, $page, $limit, $order, $sort);
		$sale = array_column(get_sale(), "user_nickname", "id");
		$gateways = array_column(gateway_list(), "title", "name");
		foreach ($rows as &$row) {
			foreach (["amount_in", "fees", "amount_out"] as $field) {
				$row[$field] = $row["prefix"] . $row[$field] . $row["suffix"];
			}
			$row["gateway"] = $gateways[$row["gateway"]] ?? null;
			$row["sale_id"] = $sale[$row["sale_id"]] ?? null;
		}
		unset($row);
		$currencies = app(Currencies::class);
		$currency_code = $currencies->findDefault()["code"] ?? null;
		$totals = $this->clients->accountTotalsByCurrency($data["uid"] ?? null);
		$total = [];
		foreach ($currencies->getCurrencies("id,code,prefix,suffix") as $item) {
			$amount_in = $totals[$item["code"]]["amount_in"] ?? 0;
			$amount_out = $totals[$item["code"]]["amount_out"] ?? 0;
			$fees = $totals[$item["code"]]["fees"] ?? 0;
			$surplus = bcsub(bcsub($amount_in, $amount_out, 2), $fees, 2);
			$total[$item["code"]] = ["amount_in" => $item["prefix"] . bcsub($amount_in, 0, 2) . $item["suffix"], "amount_out" => $item["prefix"] . bcsub($amount_out, 0, 2) . $item["suffix"], "fees" => $item["prefix"] . bcsub($fees, 0, 2) . $item["suffix"], "surplus" => $item["prefix"] . bcsub($surplus, 0, 2) . $item["suffix"]];
		}
		$pages = ["total" => $count];
		return jsonrule(["data" => $rows, "page" => $pages, "count" => $total, "currency_id" => $currency_code, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 用户账单列表
	 * @description 接口说明:
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @param .name:hid type:int require:0  other: desc:产品ID
	 * @param .name:hostid type:int require:0  other: desc:产品id
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:页长
	 * @param .name:order type:mix require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序desc/sort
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
	 * @author wyh
	 * @url /admin/user_productinvoice
	 * @method get
	 */
	public function userProductInvoice(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = isset($params["uid"]) ? intval($params["uid"]) : "";
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
		}
		$page = (int) ($request->query("page") ?? 1);
		$limit = (int) ($request->query("limit") ?? 10);
		$order = ($request->query("order") ?? "id");
		$sort = ($request->query("sort") ?? "DESC");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
			$order = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$invocies = $this->clients->productInvoices($params, $order, $sort);
		$count = count($invocies);
		$type_arr = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "产品升降级", "credit_limit" => "信用额"];
		$invocies = $this->formatClientInvoices($invocies, $type_arr, gateway_list());
		$status = config("invoice_payment_status");
		$gateway = gateway_list();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invocies" => $invocies, "gateway" => $gateway, "invoice_status" => $status]);
	}
	public function get_search($param)
	{
		return $this->clients->invoiceFilters($param);
	}

	private function formatClientInvoices(array $invoices, array $types, array $gateways): array
	{
		$titles = array_column($gateways, "title", "name");
		foreach ($invoices as &$invoice) {
			$payment = $titles[$invoice["payment"]] ?? null;
			if ($invoice["status"] == "Paid") {
				if ($invoice["use_credit_limit"] == 1) {
					$payment = "信用额";
				} elseif ($invoice["sub"] == $invoice["credit"]) {
					$payment = "余额支付";
				} elseif ($payment !== null && $invoice["sub"] > $invoice["credit"] && $invoice["credit"] > 0) {
					$payment = "部分余额支付+" . $payment;
				}
			}
			$invoice["payment"] = $payment;
			if ($invoice["status"] == "Unpaid" || $invoice["status"] == "Cancelled") {
				$invoice["paid_time"] = "";
			}
			$invoice["subtotal"] = $invoice["prefix"] . $invoice["subtotal"] . $invoice["suffix"];
			$invoice["type"] = $types[$invoice["type"]];
		}
		unset($invoice);
		return $invoices;
	}
	/**
	 * @title  添加账单
	 * @description 接口说明: 添加当前客户的账单，状态为‘已草稿’
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @data id:账单ID
	 * @throws
	 * @author wyh
	 * @url admin/add_user_invoice
	 * @method post
	 */
	public function addUserInvoice(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = $params["uid"];
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => \lang("ID_ERROR")]);
		}
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$defaultgateway = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
		foreach (gateway_list() as $v) {
			if ($v["id"] == $defaultgateway) {
				$gateway = $v["name"];
			}
		}
		$invoice_data = ["uid" => $uid, "status" => "Unpaid", "payment" => $gateway ?? gateway_list()[0]["name"], "create_time" => time(), "due_time" => strtotime("+1 month")];
		$r = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoice_data);
		if ($r) {
			active_log(sprintf($this->lang["UserManage_user_addUserInvoice_success"], $params["uid"], $r), $params["uid"]);
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "invoice_id" => $r]);
		} else {
			active_log(sprintf($this->lang["UserManage_user_addUserInvoice_fail"], $params["uid"], lang("ADD FAIL")), $params["uid"]);
			return jsonrule(["status" => 40, "msg" => lang("ADD FAIL")]);
		}
	}
	/**
	 * @title  以该客户登录
	 * @description 接口说明: 以该客户登录
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @return  data:账单列表@
	 * @data id:账单ID
	 * @throws
	 * @author wyh
	 * @url admin/login_by_user/:uid
	 * @method get
	 */
	public function loginByUser(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"]);
		if (!$this->check1($uid)) {
			return jsonrule(["status" => 409, "msg" => \lang("NOT_USER_ID")]);
		}
		$result = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("id", $uid)->find();
		if ($result) {
			$userinfo["id"] = $result["id"];
			$userinfo["username"] = $result["username"];
			$userinfo["credential_type"] = "impersonation";
			active_log(sprintf($this->lang["UserManage_user_loginByUser_success"], $uid), $uid);
			$jwt = createJwt($userinfo);
			userSetCookie($jwt);
			return jsonrule(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
		}
		active_log(sprintf($this->lang["UserManage_user_loginByUser_fail"], $uid, lang("登录失败")), $uid);
		return jsonrule(["status" => 400, "msg" => lang("登录失败")]);
	}
	protected function download($file_dir)
	{
		return is_file($file_dir) ? download($file_dir) : ["status" => 400, "msg" => "文件不存在"];
	}
	public function relationUserList()
	{
		$users = model("client")->userList();
		return $users;
	}
	/**
	 * @title  创建充值账单
	 * @description 接口说明: 创建充值账单
	 * @param .name:uid type:int require:0  other: desc:用户ID
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:notes type:int require:0  other: desc:备注
	 * @throws
	 * @author wyh
	 * @url admin/add_recharge_invoice/:uid
	 * @method post
	 */
	public function addRechargeInvoice(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$uid = intval($params["uid"]);
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$amount = floatval($params["amount"]);
		if ($amount <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("充值金额大于0")]);
		}
		$rate = 1;
		$userMinRecharge = configuration("addfunds_minimum") * $rate;
		if ($amount < $userMinRecharge) {
			$tmp_userMinRecharge = ceil($userMinRecharge * 100) / 100;
			return jsons(["msg" => "最小充值金额:{$tmp_userMinRecharge}", "status" => 400]);
		}
		$userMaxRecharge = configuration("addfunds_maximum") * $rate;
		if ($userMaxRecharge < $amount) {
			return jsons(["msg" => "最大充值金额:{$userMaxRecharge}", "status" => 400]);
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->field("defaultgateway")->where("id", $uid)->find();
		$data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $amount, "total" => $amount, "status" => "Unpaid", "payment" => $clients["defaultgateway"], "type" => "recharge", "notes" => trim($params["notes"])];
		$data2 = ["uid" => $uid, "type" => "recharge", "description" => "用户充值", "amount" => $amount, "due_time" => strtotime("+365 day")];
		try {
			$id = $this->clients->createRechargeInvoice($data, $data2);
		} catch (\Exception $e) {
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
		return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "invoiceid" => $id]);
	}
	/**
	 * @title  请求取消列表
	 * @description 接口说明: 请求取消列表
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @throws
	 * @author wyh
	 * @url admin/request_cancel_list
	 * @method get
	 */
	public function requestCancelList(Request $request)
	{
		$params = $data = AdminRequestInput::all($request);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$type = ["Immediate" => "立即", "Endofbilling" => "到期"];
		if (!in_array($order, ["username", "companyname", "create_time", "name", "domain", "dedicatedip", "type", "reason", "domainstatus", "nextduedate"])) {
			$order = "a.id";
		}
		if ($order == "create_time") {
			$order = "a.create_time";
		} elseif ($order == "type") {
			$order = "a.type";
		} elseif ($order == "name") {
			$order = "d.name";
		} elseif ($order == "reason") {
			$order = "a.reason";
		} elseif ($order == "domainstatus") {
			$order = "b.domainstatus";
		}
		$scope = $this->restrictsClientScope() ? $this->str : null;
		[$count, $list, $hostsById] = $this->clients->cancelRequestPage($scope, $page, $limit, $order, $sort);
		$billingcycle = config("billing_cycle");
		foreach ($list as &$row) {
			$row["type"] = $type[$row["type"]] ?? "";
			$row["company_status"] = config("client_certifi_status")[$row["company_status"]];
			$row["person_status"] = config("client_certifi_status")[$row["person_status"]];
			$row["cancel_status"] = config("cancel_requests_status")[$row["cancel_status"]];
			$row["domainstatus"] = config("public.domainstatus")[$row["domainstatus"]] ?? [];
			$host = $hostsById[$row["hid"]] ?? null;
			if ($host !== null) {
				$host["billingcycle"] = $billingcycle[$host["billingcycle"]];
				$host["firstpaymentamount"] = $host["prefix"] . $host["firstpaymentamount"] . $host["suffix"];
			}
			$row["hosts"] = $host === null ? [] : [$host];
		}
		unset($row);
		$data = ["total" => $count ?? 0, "list" => $list ?? []];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title  取消请求原因管理
	 * @description 接口说明: 取消请求原因管理
	 * @throws
	 * @author wyh
	 * @url admin/request_cancel_reason
	 * @method get
	 */
	public function requestCancelReason()
	{
		$cancel_reason = \App\Support\ThinkDbBridge::name("cancel_reason")->select()->toArray();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $cancel_reason]);
	}
	/**
	 * @title  取消请求原因增加修改
	 * @description 接口说明: 取消请求原因增加修改
	 * @param .name:type type:int require:1 default:1 other: desc:1添加2修改
	 * @param .name:id type:int require:1 default:1 other: desc:id
	 * @param .name:reason type:int require:1 default:10 other: desc:原因
	 * @throws
	 * @author wyh
	 * @url admin/request_cancel_reason_post
	 * @method post
	 */
	public function requestCancelReasonPost(Request $request)
	{
		$params = AdminRequestInput::all($request);
		$data = $params["reason"];
		foreach ($data as $key => $val) {
			if ($val["id"] == 0 || $val["id"] == "") {
				$id = \App\Support\ThinkDbBridge::name("cancel_reason")->insertGetId(["reason" => htmlspecialchars_decode($val["reason"])]);
				active_log(sprintf($this->lang["Usermanage_add_reason"], $id, $val["reason"]));
			} else {
				$cr = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val["id"])->find();
				$desc = "";
				$data1 = ["reason" => htmlspecialchars_decode($val["reason"])];
				if ($cr["reason"] != $data1["reason"]) {
					$desc .= "原因由:“" . $cr["reason"] . "”改为“" . $data1["reason"] . "”，";
				}
				$res = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val["id"])->update($data1);
				if ($desc != "") {
					active_log(sprintf($this->lang["Usermanage_edit_reason"], $res, $desc));
				}
			}
		}
		$del = $params["del"];
		foreach ($del as $key => $val) {
			$cancel = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val)->find();
			active_log(sprintf($this->lang["Usermanage_del_reason"], $val, $cancel["reason"]));
			\App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $val)->delete();
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 删除请求原因
	 * @description 接口说明: 删除请求原因
	 * @param .name:id type:int require:1 default:1 other: desc:id
	 * @throws
	 * @author lgd
	 * @url admin/del_reason
	 * @method get
	 */
	public function DelReason(Request $request)
	{
		$params = $data = AdminRequestInput::all($request);
		$id = $params["id"] ?? "";
		$cancel = \App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $id)->find();
		active_log(sprintf($this->lang["Usermanage_del_reason"], $id, $cancel["reason"]));
		\App\Support\ThinkDbBridge::name("cancel_reason")->where("id", $id)->delete();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title  删除取消请求
	 * @description 接口说明: 删除取消请求
	 * @param .name:id type:int require:1 default:1 other: desc:id
	 * @throws
	 * @author wyh
	 * @url admin/request_cancel_list/:id
	 * @method DELETE
	 */
	public function deleteCancelRequest(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$id = $param["id"];
		$cancel = $this->clients->cancelRequestHostStatus($id);
		if ($cancel["domainstatus"] == "Deleted") {
			return jsonrule(["status" => 400, "msg" => "取消已被删除"]);
		}
		\App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $id)->delete();
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}
	/**
	 * @title  添加跟踪记录
	 * @description 接口说明: 添加跟踪记录
	 * @param .name:stime type:int require:1 default:1 other: desc:时间戳(前端除1000,用秒)
	 * @param .name:record type:string require:1 default:1 other: desc:记录
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @throws
	 * @author wyh
	 * @time 2020-11-24
	 * @url admin/add_record_log
	 * @method POST
	 */
	public function addRecordLog(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"]);
		$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($client)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		if (empty($param["record"])) {
			return jsonrule(["status" => 400, "msg" => "请填写记录"]);
		}
		$record = trim($param["record"]);
		$time = intval($param["stime"]);
		$id = \App\Support\ThinkDbBridge::name("clients_track_record")->insertGetId(["uid" => $uid, "des" => $record, "create_time" => $time ?: time(), "update_time" => 0]);
		if ($id) {
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
	}
	/**
	 * @title  添加跟踪记录 补充说明
	 * @description 接口说明: 添加跟踪记录 补充说明
	 * @param .name:id type:int require:1 default:1 other: desc:记录ID
	 * @param .name:remark type:string require:1 default:1 other: desc:补充说明
	 * @throws
	 * @author wyh
	 * @time 2020-11-24
	 * @url admin/add_remark_log
	 * @method POST
	 */
	public function addRemarkLog(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$id = intval($param["id"]);
		$tmp = \App\Support\ThinkDbBridge::name("clients_track_record")->where("id", $id)->find();
		if (empty($tmp)) {
			return jsonrule(["status" => 400, "msg" => "记录不存在"]);
		}
		if (empty($param["remark"])) {
			return jsonrule(["status" => 400, "msg" => "请填写补充说明"]);
		}
		\App\Support\ThinkDbBridge::name("clients_track_remark")->insert(["track_id" => $id, "remark" => trim($param["remark"]), "create_time" => time()]);
		if ($id) {
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
	}
	/**
	 * @title  获取跟踪记录
	 * @description 接口说明: 获取跟踪记录
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:start_time type:int require:0 default:1 other: desc:非必传 搜索 开始时间 时间戳(s 除1000)
	 * @param .name:end_time type:int require:0 default:1 other: desc:非必传 搜索 结束时间时间 时间戳(s 除1000)
	 * @return  track_status:跟踪状态,1待开始，2跟进中，3已完成
	 * @return  track_status_zh:跟踪状态,1待开始，2跟进中，3已完成
	 * @return  list:记录@
	 * @list  id:记录ID
	 * @list  des:记录
	 * @list  remark:补充说明@
	 * @remark  remark:补充说明
	 * @list  create_time:创建时间
	 * @throws
	 * @author wyh
	 * @time 2020-11-24
	 * @url admin/track_record
	 * @method GET
	 */
	public function getTrackRecord(Request $request)
	{
		$data = [];
		$track_status = config("client_track_status");
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"] ?? 0);
		$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($client)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		if (!$this->mayAccessClient($client)) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$list = $this->clients->trackingRecords($uid, $param);
		$data["list"] = $list;
		$data["track_status"] = $client["track_status"];
		$data["track_status_zh"] = $track_status[$client["track_status"]] ?? "";
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title  修改跟踪记录状态
	 * @description 接口说明: 修改跟踪记录状态
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:track_status type:int require:1 default:1 other: desc:跟踪状态：1待开始，2跟进中，3已完成
	 * @throws
	 * @author wyh
	 * @time 2020-11-24
	 * @url admin/track_status
	 * @method POST
	 */
	public function clientTrackStatus(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"] ?? 0);
		$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (empty($client)) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		if (!$this->mayAccessClient($client)) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$track_status = intval($param["track_status"] ?? 0);
		if (!in_array($track_status, array_keys(config("client_track_status")))) {
			return jsonrule(["status" => 400, "msg" => "状态只能为1,2,3"]);
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["track_status" => $track_status]);
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
	/**
	 * @title  获取备注
	 * @description 接口说明: 获取备注
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @throws
	 * @author wyh
	 * @time 2020-12-11
	 * @url admin/get_client_notes
	 * @method GET
	 */
	public function getClientNotes(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"] ?? 0);
		$client = ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (!$client) {
			return jsonrule(["status" => 400, "msg" => "客户不存在"]);
		}
		if (!$this->mayAccessClient($client)) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$data = ["notes" => ($client["notes"] ?? "") ?: ""];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title  获取备注
	 * @description 接口说明: 获取备注
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @param .name:notes type:string require:1 default:1 other: desc:备注
	 * @throws
	 * @author wyh
	 * @time 2020-12-11
	 * @url admin/post_client_notes
	 * @method POST
	 */
	public function postClientNotes(Request $request)
	{
		$param = AdminRequestInput::all($request);
		$uid = intval($param["uid"] ?? 0);
		if ($uid <= 0 || !array_key_exists("notes", $param)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->mayAccessClientId($uid)) {
			return jsonrule(["status" => 409, "msg" => lang("NOT_USER_ID")]);
		}
		$notes = $param["notes"];
		if (strlen($notes) > 500) {
			return jsonrule(["status" => 400, "msg" => "备注不超过500个字符"]);
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["notes" => $notes, "update_time" => time()]);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title  后台实名认证
	 * @description 接口说明: 后台实名认证
	 * @param .name:uid type:int require:1 default:1 other: desc:客户ID
	 * @throws
	 * @author xue
	 * @time 2020-12-11
	 * @url admin/post_client_notes
	 * @method get
	 */
	public function authorInfo(Request $request)
	{
		try {
			$param = AdminRequestInput::all($request);
			$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $param["uid"])->order("id", "desc")->find();
			if ($log) {
				if ($log["pic"]) {
					$tmp = explode(",", $log["pic"]);
					$log["pic"] = array_map(function ($v) {
						return $v ? $this->getImage . $v : "";
					}, $tmp);
				}
				if ($log["status"] != 1) {
					$log["status"] = 2;
				}
				$log["custom_fields_log"] = json_decode($log["custom_fields_log"], true) ?: [];
				$log["custom_fields_log_arr"] = [];
				if ($log["custom_fields_log"]) {
					$cname = cmf_parse_name($log["certifi_type"]);
					$customfields = getCertificationCustomFields($cname, "certification");
					$i = 0;
					foreach ($customfields as $customfield) {
						$i++;
						$i <= 10 && ($log["custom_fields_log_arr"][$customfield["field"]] = ["type" => $customfield["type"], "title" => $customfield["title"], "val" => $log["custom_fields_log"]["custom_fields" . $i] ?? ""]);
					}
				}
			}
			$config = $this->getConfInfo();
			$config["certifi_business_is_author"] = getEdition() ? 1 : 0;
			return jsons(["status" => 200, "data" => ["log" => $log, "company" => $this->getPluginsInfo("enterprises"), "person" => $this->getPluginsInfo("personal"), "config" => $config]]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	protected function passSendSms($param)
	{
		$conf = $this->getConfInfo();
		if (!$conf["artificial_auto_send_msg"] || !getEdition()) {
			return false;
		}
		$message_template_type = array_column(config("message_template_type"), "id", "name");
		$sms = new \app\common\logic\Sms();
		$sms_template = strtolower("realname_pass_remind");
		$client = check_type_is_use($message_template_type[$sms_template], $param["uid"], $sms);
		if ($client) {
			$sms->sendSms($message_template_type[$sms_template], $client["phone_code"] . $client["phonenumber"], ["username" => $client["username"]], false, $param["uid"]);
		}
	}
	/**
	 * @title  后台实名认证提交
	 * @description 接口说明: 后台实名认证提交
	 * @throws
	 * @author xue
	 * @time 2020-12-11
	 * @url admin/authorSubmit
	 * @method POST
	 */
	public function authorSubmit(Request $request)
	{
		try {
			$param = AdminRequestInput::all($request);
			$user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $param["uid"])->find();
			if (!$user_info) {
				throw new \Exception("用户信息不存在");
			}
			$this->checkOtherUsed($param["idcard"], $param["uid"]);
			if (!$param["certifi_type"]) {
				throw new \think\Exception("认证方式不能为空!");
			}
			$this->pluginIdcsmartauthor($param["certifi_type"]);
			if ($param["type"] == 1) {
				$this->authorPersonSubmit($param);
			}
			if ($param["type"] == 2) {
				$this->authorCompanySubmit($param);
			}
			return jsons(["status" => 200, "msg" => "修改成功"]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	protected function authorPersonSubmit($param)
	{
		$customField = $this->pluginCustomField($param);
		$data["auth_user_id"] = $param["uid"];
		$data["bank"] = $param["bank"] ?: "";
		$data["phone"] = $param["phone"] ?: "";
		$data["auth_real_name"] = $param["auth_real_name"] ?: "";
		$data["auth_card_type"] = $param["auth_card_type"] ?: 1;
		$data["auth_card_number"] = $param["idcard"] ?: "";
		$data["img_one"] = $param["img_one"] ?: "";
		$data["img_two"] = $param["img_two"] ?: "";
		if ($param["status"] == 1) {
			$data["status"] = 1;
		}
		$customField = array_map(function ($v) {
			return is_null($v) ? "" : $v;
		}, $customField);
		$data = array_merge($data, $customField);
		$checkuser = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $param["uid"])->find();
		if (!isset($data["status"])) {
			$data["status"] = $checkuser ? $checkuser["status"] : 3;
		}
		if ($data["status"] == 1 && $checkuser && $checkuser["status"] == 1 && $param["status"] == 2) {
			$data["status"] = 3;
		}
		if ($checkuser) {
			if ($data["status"] == 1 && $checkuser["status"] != 1) {
				$this->passSendSms($param);
			}
			$data["update_time"] = time();
			\App\Support\ThinkDbBridge::name("certifi_person")->where("id", $checkuser["id"])->update($data);
		} else {
			if ($data["status"] == 1) {
				$this->passSendSms($param);
			}
			$data["create_time"] = time();
			\App\Support\ThinkDbBridge::name("certifi_person")->insertGetId($data);
		}
		if ($data["status"] == 1) {
			unsuspendAfterCertify($param["uid"]);
		}
		$data["pic"] = implode(",", [$data["img_one"], $data["img_two"]]);
		$this->save_log($data, 1, $param["certifi_type"], $data["status"], $customField);
	}
	protected function authorCompanySubmit($param)
	{
		$customField = $this->pluginCustomField($param);
		$data["auth_user_id"] = $param["uid"];
		$data["bank"] = $param["bank"] ?: "";
		$data["phone"] = $param["phone"] ?: "";
		$data["company_name"] = $param["company_name"] ?: "";
		$data["company_organ_code"] = $param["company_organ_code"] ?: "";
		$data["auth_real_name"] = $param["auth_real_name"] ?: "";
		$data["auth_card_number"] = $param["idcard"] ?: "";
		$data["img_one"] = $param["img_one"] ?: "";
		$data["img_two"] = $param["img_two"] ?: "";
		$data["img_three"] = $param["img_three"] ?: "";
		$data["img_four"] = $param["img_four"] ?: "";
		$data["auth_card_type"] = $param["card_type"] ?: 1;
		if ($param["status"] == 1) {
			$data["status"] = 1;
		}
		$customField = array_map(function ($v) {
			return is_null($v) ? "" : $v;
		}, $customField);
		$data = array_merge($data, $customField);
		$checkuser = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $param["uid"])->find();
		if (!isset($data["status"])) {
			$data["status"] = $checkuser ? $checkuser["status"] : 3;
		}
		if ($data["status"] == 1 && $checkuser && $checkuser["status"] == 1 && $param["status"] == 2) {
			$data["status"] = 3;
		}
		if ($checkuser) {
			if ($data["status"] == 1 && $checkuser["status"] != 1) {
				$this->passSendSms($param);
			}
			$data["update_time"] = time();
			\App\Support\ThinkDbBridge::name("certifi_company")->where("id", $checkuser["id"])->update($data);
		} else {
			if ($data["status"] == 1) {
				$this->passSendSms($param);
			}
			$data["create_time"] = time();
			\App\Support\ThinkDbBridge::name("certifi_company")->insertGetId($data);
		}
		if ($data["status"] == 1) {
			unsuspendAfterCertify($param["uid"]);
		}
		$data["pic"] = implode(",", [$data["img_one"], $data["img_two"], $data["img_three"], $data["img_four"]]);
		$this->save_log($data, 2, $param["certifi_type"], $data["status"], $customField);
	}
	protected function pluginCustomField($param)
	{
		$data = [];
		$certifi_type = $param["certifi_type"];
		if ($certifi_type == "artificial") {
			return $data;
		}
		$cname = cmf_parse_name($certifi_type);
		$customfields = getCertificationCustomFields($cname, "certification");
		if (empty($customfields)) {
			return $data;
		}
		$i = 0;
		foreach ($customfields as $customfield) {
			$i++;
			if ($i <= 10) {
				$data["custom_fields" . $i] = $param[$customfield["field"]];
			}
		}
		return $data;
	}
	private function save_log($arr, $type, $certifi_type, $status, $custom_fields_log = [])
	{
		$data = ["uid" => $arr["auth_user_id"], "certifi_name" => $arr["auth_real_name"], "card_type" => $arr["auth_card_type"], "idcard" => $arr["auth_card_number"], "company_name" => $arr["company_name"] ?? "", "bank" => $arr["bank"] ?? "", "phone" => $arr["phone"] ?? "", "company_organ_code" => $arr["company_organ_code"] ?? "", "pic" => $arr["pic"], "status" => $status, "type" => $type, "certifi_type" => $certifi_type, "custom_fields_log" => json_encode($custom_fields_log)];
		$data["create_time"] = ($_SERVER["REQUEST_TIME"] ?? time());
		return \App\Support\ThinkDbBridge::name("certifi_log")->insert($data);
	}
	protected function checkOtherUsed($idcard, $clientid)
	{
		$where = [["auth_card_number", "=", $idcard], ["status", "<>", 2]];
		$companyUsed = \App\Support\ThinkDbBridge::name("certifi_company")->where($where)->find();
		$personalUsed = \App\Support\ThinkDbBridge::name("certifi_person")->where($where)->find();
		if (isset($companyUsed["id"]) && $companyUsed["auth_user_id"] != $clientid) {
			throw new \think\Exception("该身份信息已被他人使用!");
		}
		if (isset($personalUsed["id"]) && $personalUsed["auth_user_id"] != $clientid) {
			throw new \think\Exception("该身份信息已被他人使用!");
		}
	}
	protected function pluginIdcsmartauthor($pluginName, $type = "personal")
	{
		$class = cmf_get_plugin_class_shd($pluginName, "certification");
		$methods = get_class_methods($class);
		if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
			$res = pluginIdcsmartauthorize($pluginName);
			if ($res["status"] != 200) {
				throw new \think\Exception($res["msg"]);
			}
		}
		$all_type = array_column(getPluginsList("certification", $type), "name") ?: [];
		array_unshift($all_type, "artificial");
		if (!in_array($pluginName, $all_type)) {
			throw new \think\Exception("认证方式错误");
		}
	}
	protected function getPluginsInfo($type = "personal")
	{
		$all_plugins = getPluginsList("certification", $type);
		if (empty($all_plugins[0])) {
			$arr[] = ["name" => "人工审核", "value" => "artificial", "custom_fields" => []];
		} else {
			foreach ($all_plugins as $all_plugin) {
				$arr[] = ["name" => $all_plugin["title"], "value" => $all_plugin["name"], "custom_fields" => $all_plugin["custom_fields"] ?: []];
			}
		}
		return $arr ?? [];
	}
	protected function getConfInfo()
	{
		$conf = configuration(["certifi_open", "artificial_auto_send_msg", "certifi_is_upload", "certifi_business_btn", "certifi_business_open", "certifi_business_is_upload", "certifi_business_is_author", "certifi_business_author_path", "certifi_isbindphone"]);
		$conf["certifi_is_upload"] = $conf["certifi_is_upload"] == 2 ? 0 : 1;
		$conf["certifi_open"] = $conf["certifi_open"] == 2 ? 0 : 1;
		if (!$conf["certifi_open"]) {
			$conf["certifi_business_open"] = 0;
		}
		$data = ["artificial_auto_send_msg" => $conf["artificial_auto_send_msg"], "certifi_isbindphone" => $conf["certifi_isbindphone"], "certifi_is_upload" => $conf["certifi_open"] ? $conf["certifi_is_upload"] : 0, "certifi_business_is_author" => $conf["certifi_business_open"] ? $conf["certifi_business_is_author"] : 0, "certifi_business_author_path" => $conf["certifi_business_author_path"] ? config("author_attachments_url") . $conf["certifi_business_author_path"] : ""];
		$data["certifi_business_is_upload"] = $conf["certifi_business_open"] ? $conf["certifi_business_is_upload"] : $data["certifi_is_upload"];
		return $data;
	}
}
