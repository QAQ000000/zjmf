<?php

namespace App\Http\Controllers\Admin;

use app\admin\model\AdminMenuModel;
use App\Services\Admin\Search\{SearchContext, GlobalSearch, ClientSearch, ProductSearch, OrderSearch, InvoiceSearch, TicketSearch, SearchMetadata};
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\Cache;

/**
 * @title 后台首页 菜单
 * @description 接口说明
 */
class IndexController extends AdminBaseController
{
	public $data2 = [];
	public $data = [];
	public $getUserCtol;

    private function searchContext(): SearchContext
    {
        return new SearchContext($this->getUserCtol, $this->data, $this->data2);
    }

	public function initialize()
	{
		$adminSettings = cmf_get_option("admin_settings");
		if (empty($adminSettings["admin_password"]) || $this->request->path() == $adminSettings["admin_password"]) {
		}
		$app_lang = app_lang();
		$this->data2 = [["name" => "Client", "value" => $app_lang["tablelist_client"]], ["name" => "Products", "value" => $app_lang["tablelist_products"]], ["name" => "Tickets", "value" => $app_lang["tablelist_tickets"]], ["name" => "Invoice", "value" => $app_lang["tablelist_invoice"]], ["name" => "Orders", "value" => $app_lang["tablelist_orders"]]];
		$customfields = \App\Support\ThinkDbBridge::name("customfields")->field("id,fieldname")->where("type", "client")->select()->toArray();
		$this->data["Client"] = [["name" => "cli.id", "value" => $app_lang["tablelist_client_id"], "type" => 0, "ab_name" => "ID"], ["name" => "cli.username", "value" => $app_lang["tablelist_client_username"], "type" => 1, "ab_name" => "username"], ["name" => "cli.email", "value" => $app_lang["tablelist_client_email"], "type" => 1, "ab_name" => "email"], ["name" => "cli.qq", "value" => "qq", "type" => 1, "ab_name" => "qq"], ["name" => "cli.phonenumber", "value" => $app_lang["tablelist_client_phonenumber"], "type" => 1, "ab_name" => "phonenumber"], ["name" => "cli.companyname", "value" => $app_lang["tablelist_client_companyname"], "type" => 1, "ab_name" => "companyname"], ["name" => "cli.groupid", "value" => $app_lang["tablelist_client_group"], "type" => 0, "ab_name" => "groupid"], ["name" => "cli.sale_id", "value" => $app_lang["tablelist_client_sale"], "type" => 0, "ab_name" => "sale_id"]];
		foreach ($customfields as $v) {
			$tmp = ["name" => $v["id"], "value" => $v["fieldname"], "type" => 0, "ab_name" => $v["id"], "fixed" => "customfields"];
			array_push($this->data["Client"], $tmp);
		}
		$this->data["Products"] = [["name" => "h.id", "value" => $app_lang["tablelist_products_id"], "type" => 0, "ab_name" => "ID"], ["name" => "h.domainstatus", "value" => $app_lang["tablelist_products_domainstatus"], "type" => 0, "ab_name" => "status"], ["name" => "p.id", "value" => $app_lang["tablelist_products_name"], "type" => 0, "ab_name" => "PID"], ["name" => "h.domain", "value" => $app_lang["tablelist_products_domain"], "type" => 1, "ab_name" => "domain"], ["name" => "h.dedicatedip", "value" => "IP", "type" => 1, "ab_name" => "IP"], ["name" => "h.nextduedate", "value" => $app_lang["tablelist_products_nextduedate"], "type" => 0, "ab_name" => "nextduedate"], ["name" => "c.username", "value" => $app_lang["tablelist_client_username"], "type" => 1, "ab_name" => "username"], ["name" => "h.username", "value" => $app_lang["tablelist_products_username"], "type" => 1, "ab_name" => "husername"], ["name" => "c.sale_id", "value" => $app_lang["tablelist_client_sale"], "type" => 2, "ab_name" => "saleID"], ["name" => "h.billingcycle", "value" => $app_lang["tablelist_products_billingcycle"], "type" => 2, "ab_name" => "cycle"], ["name" => "p.type", "value" => $app_lang["tablelist_products_type"], "type" => 2, "ab_name" => "type"]];
		$this->data["Tickets"] = [["name" => "a.tid", "value" => $app_lang["tablelist_tickets_id"], "type" => 0, "ab_name" => "TID"], ["name" => "d.username", "value" => $app_lang["tablelist_client_username"], "type" => 1, "ab_name" => "username"], ["name" => "a.title", "value" => $app_lang["tablelist_tickets_title"], "type" => 1, "ab_name" => "title"], ["name" => "a.status", "value" => $app_lang["tablelist_tickets_status"], "type" => 2, "ab_name" => "status"], ["name" => "c.id", "value" => $app_lang["tablelist_tickets_cid"], "type" => 2, "ab_name" => "CID"]];
		$this->data["Invoice"] = [["name" => "i.id", "value" => $app_lang["tablelist_invoice_id"], "type" => 0, "ab_name" => "ID"], ["name" => "c.username", "value" => $app_lang["tablelist_client_username"], "type" => 1, "ab_name" => "username"], ["name" => "i.subtotal", "value" => $app_lang["tablelist_invoice_subtotal"], "type" => 0, "ab_name" => "subtotal"], ["name" => "i.paid_time", "value" => $app_lang["tablelist_invoice_paid_time"], "type" => 0, "ab_name" => "paidtime"], ["name" => "i.status", "value" => $app_lang["tablelist_invoice_status"], "type" => 2, "ab_name" => "status"], ["name" => "c.sale_id", "value" => $app_lang["tablelist_client_sale"], "type" => 2, "ab_name" => "saleID"], ["name" => "i.type", "value" => $app_lang["tablelist_invoice_type"], "type" => 2, "ab_name" => "type"]];
		$this->data["Orders"] = [["name" => "o.id", "value" => $app_lang["tablelist_orders_id"], "type" => 0, "ab_name" => "ID"], ["name" => "c.sale_id", "value" => $app_lang["tablelist_client_sale"], "type" => 2, "ab_name" => "saleID"], ["name" => "o.amount", "value" => $app_lang["tablelist_invoice_subtotal"], "type" => 0, "ab_name" => "amount"], ["name" => "c.username", "value" => $app_lang["tablelist_client_username"], "type" => 1, "ab_name" => "username"], ["name" => "o.create_time", "value" => $app_lang["tablelist_orders_create_time"], "type" => 0, "ab_name" => "createtime"]];
		$this->getUserCtol = new GetUserController();
		parent::initialize();
	}
	/**
	 * 后台首页
	 */
	public function index()
	{
		$date = $this->journalDate($this->request->param()["time"] ?? null);
		if ($date === null) {
			return jsonrule(["status" => 400, "msg" => "日期格式错误"]);
		}
		$content = hook_one("admin_index_index_view");
		if (!empty($content)) {
			return $content;
		}
		$menus = $this->adminMenuTree();
		$this->assign("menus", $menus);
		$result = \App\Support\ThinkDbBridge::name("AdminMenu")->order(["app" => "ASC", "controller" => "ASC", "action" => "ASC"])->select();
		$menusTmp = [];
		foreach ($result as $item) {
			$indexTmp = $item["app"] . $item["controller"] . $item["action"];
			$indexTmp = preg_replace("/[\\/|_]/", "", $indexTmp);
			$indexTmp = strtolower($indexTmp);
			$menusTmp[$indexTmp] = $item;
		}
		$this->assign("menus_js_var", json_encode($menusTmp));
		[$logs, $num] = $this->readJournal($date);
		$this->assign("content", $logs);
		$this->assign("time", $date);
		$this->assign("num", $num);
		return "";
	}
	/**
	 * @title 后台 首页菜单
	 * @description 接口说明:
	 * @return menus:  菜单列表@
	 * @menus admin:客户菜单@ 110user:管理员菜单同上 1admin:插件菜单同上
	 * @admin id:菜单id name:菜单名 url:菜单url parent:父级菜单 lang:多语言key
	 * @return .content:  管理员日志
	 * @throws
	 **@author 上官磨刀
	 * @url /ad_index
	 * @method get
	 */
	public function ad_index()
	{
		$date = $this->journalDate($this->request->param()["time"] ?? null);
		if ($date === null) {
			return jsonrule(["status" => 400, "msg" => "日期格式错误"]);
		}
		$content = hook_one("admin_index_index_view");
		if (!empty($content)) {
			return $content;
		}
		$menus = $this->adminMenuTree();
		[$logs, $num] = $this->readJournal($date);
		$data = ["menus" => $menus, "content" => $logs, "time" => $date, "num" => $num];
		return jsonrule(["data" => $data, "status" => 200, "msg" => "ok"]);
	}

	private function journalDate(mixed $value): ?string
	{
		if ($value === null) {
			return date("Y-m-d");
		}
		if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $date)
			|| !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
			return null;
		}

		return $value;
	}

	private function readJournal(string $date): array
	{
		$directory = realpath(base_path("data/journal"));
		if ($directory === false) {
			return [[], 0];
		}
		$path = realpath($directory . DIRECTORY_SEPARATOR . $date . ".log");
		if ($path === false || !str_starts_with($path, $directory . DIRECTORY_SEPARATOR) || !is_file($path)) {
			return [[], 0];
		}

		$handle = @fopen($path, "rb");
		if ($handle === false) {
			return [[], 0];
		}
		$entries = [];
		$count = 0;
		try {
			while (($line = fgets($handle)) !== false) {
				$count++;
				$entries[] = rtrim($line, "\r\n");
				if (count($entries) > 7) {
					array_shift($entries);
				}
			}
		} finally {
			fclose($handle);
		}

		return [array_map(static fn (string $line) => json_decode($line, true), array_values(array_filter($entries, 'strlen'))), $count];
	}

	private function adminMenuTree(): array
	{
		$model = new AdminMenuModel();
		$cache = Cache::store();
		if (!$cache->supportsTags()) {
			return $model->menuTree();
		}

		return $cache->tags("admin_menus")->rememberForever("admin_menus_" . cmf_get_current_admin_id(), $model->menuTree(...));
	}
	/**
	 * 时间 2020/9/08 16:48
	 * @title 搜索
	 * @desc void
	 * @url searchlist
	 * @param .name:value type:number require:0 default:1 other: desc:全局搜索字段
	 * @method  get
	 * @return  array list - 搜索返回列表
	 * @author lgd
	 * @version v1
	 */
	public function search()
	{
		$datas = $this->request->param();
		$value = trim($datas["value"] ?? "");
		if (empty($value) || $value == "") {
			return jsons(["status" => 400, "data" => []]);
		}
		$data = [];
		$data[] = ["Client" => ["name" => "用户", "list" => $this->getClients($value, "client")], "Products" => ["name" => "产品", "list" => $this->getProducts($value)], "Tickets" => ["name" => "工单", "list" => $this->getTickets($value)], "Invoice" => ["name" => "账单", "list" => $this->getInvoice($value)], "Customfields" => ["name" => "自定义字段", "list" => $this->getClients($value, "custom")]];
		return jsons(["status" => 200, "data" => $data]);
	}
	public function search1()
	{
		$datas = $this->request->param();
		$value = trim($datas["value"] ?? "");
		if (empty($value) || $value == "") {
			return jsons(["status" => 200, "data" => []]);
		}
		$data[]["Ticket"] = ["name" => "工单", "list" => $this->getClients($value)];
		return json(["status" => 200, "data" => $data]);
	}
	private function getClients($value, $type = "client")
	{
		$datac = [];
		$datac = array_merge_recursive($datac, $this->searchClients($value, "", 0, $type));
		return second_array_unique_bykey($datac, "id");
	}
	private function getProducts($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, $this->searchProducts($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function getOrders($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, $this->searchOrders($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function getInvoice($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, $this->searchInvoice($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function getTickets($value)
	{
		$datac = [];
		$datac = array_merge_recursive($datac, $this->searchTickets($value, ""));
		return second_array_unique_bykey($datac, "url");
	}
	private function searchClients($value, $key, $flag = 0, $type = "client")
	{
		return (new GlobalSearch($this->searchContext()))->searchClients($value, $key, $flag, $type);
	}
	private function searchCeriClients($value, $flag = 0)
	{
		return (new GlobalSearch($this->searchContext()))->searchCeriClients($value, $flag);
	}
	private function searchProducts($value, $key, $flag = 0)
	{
		return (new GlobalSearch($this->searchContext()))->searchProducts($value, $key, $flag);
	}
	private function searchOrders($value, $key, $flag = 0)
	{
		return (new GlobalSearch($this->searchContext()))->searchOrders($value, $key, $flag);
	}
	private function searchInvoice($value, $key, $flag = 0)
	{
		return (new GlobalSearch($this->searchContext()))->searchInvoice($value, $key, $flag);
	}
	private function searchTickets($value, $key, $flag = 0)
	{
		return (new GlobalSearch($this->searchContext()))->searchTickets($value, $key, $flag);
	}
	private function searchClients_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new ClientSearch($this->searchContext()))->searchClients_left($value, $key, $flag, $page, $limit);
	}
	private function searchClients_left_custom($page, $limit, $custom = [])
	{
		return (new ClientSearch($this->searchContext()))->searchClients_left_custom($page, $limit, $custom);
	}
	private function searchProducts_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new ProductSearch($this->searchContext()))->searchProducts_left($value, $key, $flag, $page, $limit);
	}
	private function searchOrders_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new OrderSearch($this->searchContext()))->searchOrders_left($value, $key, $flag, $page, $limit);
	}
	private function searchInvoice_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new InvoiceSearch($this->searchContext()))->searchInvoice_left($value, $key, $flag, $page, $limit);
	}
	private function searchTickets_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new TicketSearch($this->searchContext()))->searchTickets_left($value, $key, $flag, $page, $limit);
	}
	private function searchOrderspost_left($value, $key, $flag = 0, $page = null, $limit = 10)
	{
		return (new OrderSearch($this->searchContext()))->searchOrderspost_left($value, $key, $flag, $page, $limit);
	}

	private function advancedOrderQuery($value, array $key, int $flag): ThinkQueryBuilder
	{
		return (new OrderSearch($this->searchContext()))->advancedOrderQuery($value, $key, $flag);
	}
	/**
	 * 时间 2020/9/08 16:48
	 * @title 更改配置文件
	 * @desc void
	 * @param .name:type type:int require:0 default:1 other: desc:0关闭1开启
	 * @url editlog
	 * @method  get
	 * @author lgd
	 * @version v1
	 */
	public function editLog()
	{
		$datas = $this->request->param();
		$type = trim($datas["type"] ?? "");
		if ($type == 1) {
			config("log.close", true);
		} else {
			config("log.close", false);
		}
		return jsons(["status" => 200, "msg" => "success"]);
	}
	/**
	 * 时间 2020/9/08 16:48
	 * @title 条件搜索页面
	 * @desc void
	 * @url tablelist
	 * @method  get
	 * @return  array list - 搜索返回列表
	 * @author lgd
	 * @version v1
	 */
	public function tableList()
	{
		return (new SearchMetadata($this->searchContext()))->tableList();
	}
	/**
	 * 时间 2020/9/08 16:48
	 * @title 条件搜索
	 * @desc void
	 * @url searchfornamelist
	 * @param .name:table type:string require:0 default:1 other: desc:表名
	 * @param .name:key type:string require:0 default:1 other: desc:全局搜索字段
	 * @param .name:value type:string require:0 default:1 other: desc:全局搜索字段
	 * @param .name:type type:string require:0 default:1 other: desc:精确还是多选
	 * @param .name:customfields[自定义字段id(即返回的ab_name的值)] type:array require:0 default:1 other: desc:值
	 * @method  post
	 * @return  array list - 搜索返回列表
	 * @author lgd
	 * @version v1
	 */
	public function searchfornameList()
	{
		$datas = $this->request->param();
		$table = $datas["table"] ?? null;
		$key = $datas["key"] ?? null;
		$value = $datas["value"] ?? null;
		$flag = $datas["flag"] ?? 0;
		$page = $datas["page"] ?? config("page");
		$limit = $datas["limit"] ?? config("limit");
		if (!is_string($table) || (!is_string($key) && !is_int($key))) {
			return jsons(["status" => 400, "data" => []]);
		}
		$table = trim($table);
		$key = trim((string) $key);
		$searchField = null;
		foreach ($this->data[$table] ?? [] as $field) {
			if ((string) $field["ab_name"] === $key) {
				$searchField = $field;
				break;
			}
		}
		if ($searchField === null || !is_scalar($searchField["name"])) {
			return jsons(["status" => 400, "data" => []]);
		}
		$key = $searchField["name"];
		$type = $searchField["type"];
		if ($type == 2) {
			if (!is_array($value) || $value === [] || count(array_filter($value, 'is_scalar')) !== count($value)
				|| !isset($value[0]) || $value[0] === "") {
				return jsons(["status" => 400, "data" => []]);
			}
		} elseif (!is_scalar($value) || $value === "") {
			return jsons(["status" => 400, "data" => []]);
		}
		if (array_key_exists("customfields", $datas) && $datas["customfields"] !== null && !is_array($datas["customfields"])) {
			return jsons(["status" => 400, "data" => []]);
		}
		$data = [];
		if ($table == "Client") {
			if (isset($datas["customfields"])) {
				$custom = $datas["customfields"];
			} else {
				$custom = [];
			}
			if (!empty($custom)) {
				$data = $this->searchClients_left_custom($page, $limit, $custom);
			} else {
				$data = $this->searchClients_left($value, [$key], $type, $page, $limit);
			}
			return jsonrule(["status" => 200, "total" => $data["total"], "list" => $data["data"]]);
		} elseif ($table == "Products") {
			$data = $this->searchProducts_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200]);
		} elseif ($table == "Invoice") {
			$data = $this->searchInvoice_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200, "price" => $data["price"], "totalprice" => $data["totalprice"], "count" => $data["count"]]);
		} elseif ($table == "Orders") {
			if ($flag == 0) {
				$data = $this->searchOrders_left($value, [$key], $type, $page, $limit);
				return jsonrule(["list" => $data["data"], "status" => 200, "count" => $data["count"], "price_total" => $data["price_total"], "price_total_page" => $data["price_total_page"]]);
			} else {
				$data = $this->searchOrderspost_left($value, [$key], $type, $page, $limit);
				return jsonrule(["list" => $data["data"], "status" => 200, "price" => $data["price"], "totalprice" => $data["totalprice"]]);
			}
		} elseif ($table == "Tickets") {
			$data = $this->searchTickets_left($value, [$key], $type, $page, $limit);
			return jsonrule(["data" => $data["data"], "status" => 200, "ticket_status" => $data["ticket_status"], "sum" => $data["sum"], "max_page" => $data["max_page"], "page" => $data["page"]]);
		}
		return jsons(["status" => 200, "data" => $data]);
	}
	/**
	 * 时间 2020/9/08 16:48
	 * @title 条件搜索页面
	 * @desc void
	 * @url namelist
	 * @param .name:value type:string require:0 default:1 other: desc:搜索字段
	 * @method  get
	 * @return  array list - 搜索返回列表
	 * @author lgd
	 * @version v1
	 */
	public function nameList()
	{
		$email = new \app\common\logic\Email();
		$email->is_admin = true;
		$phone = 1234567;
		$ret = sendmsglimit($phone);
		if ($ret["status"] == 200) {
			var_dump($ret["msg"]);
		} else {
			var_dump($ret["msg"]);
		}
		exit;
		$datas = $this->request->param();
		$value = trim($datas["value"]);
		if (empty($value) || $value == "") {
			return jsons(["status" => 400, "data" => []]);
		}
		if ($value == "Client") {
			$data[] = ["c.id" => "ClientID", "c.username" => "姓名", "c.email" => "邮箱", "c.qq" => "qq", "c.country" => "国家", "c.province" => "省", "c.city" => "城市", "c.region" => "区域", "c.address1" => "详细地址", "c.postcode" => "邮编", "c.phonenumber" => "手机", "c.credit" => "余额", "c.ip" => "ip", "c.lastloginip" => "最近登陆ip", "cl.bank" => "银行", "cl.certifi_name" => "真实姓名", "cl.company_name" => "公司名字", "cl.idcard" => "身份证号", "cl.company_organ_code" => "营业执照"];
		} elseif ($value == "Products") {
			$data[] = ["h.id" => "HostID", "s.id" => "ServiceID", "p.id" => "ProductID", "s.name" => "ServiceName", "p.name" => "产品名", "p.description" => "产品描述", "h.domain" => "主机名", "h.firstpaymentamount" => "第一次支付价格", "h.amount" => "续费价格", "h.username" => "用户名", "h.notes" => "备注", "h.suspendreason" => "暂停原因", "h.dedicatedip" => "独立ip地址", "h.assignedips" => "分配的ip地址", "h.ns1" => "域名服务器1", "h.ns2" => "域名服务器2", "h.os" => "操作系统", "h.port" => "端口"];
		} elseif ($value == "Invoice") {
			$data[] = ["i.id" => "InvoiceID", "i.invoice_num" => "账单编号", "i.subtotal" => "总付款金额", "i.credit" => "用余额付款金额", "i.total" => "剩余付款金额"];
		} elseif ($value == "Orders") {
			$data[] = ["o.id" => "OrderID", "o.ordernum" => "订单编号", "o.amount" => "订单金额"];
		} elseif ($value == "Tickets") {
			$data[] = ["t.name" => "姓名", "t.email" => "邮箱", "t.title" => "标题", "t.content" => "内容"];
		}
		return jsons(["status" => 200, "data" => $data]);
	}
}
