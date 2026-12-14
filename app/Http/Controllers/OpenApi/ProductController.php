<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Theme\ThemeSelection;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostListRelations;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\OpenApiBatchRenewalPreview;
use App\Support\ClientRequestRecord;
use App\Services\Products\OpenApiProductUpgrade;

/**
 * @title 产品管理
 * @description 接口说明
 */
class ProductController extends \cmf\controller\HomeBaseController
{
	public function getProductsCates()
	{
		$param = $this->request->param();
		$list = $this->getProductType();
		foreach ($list as $key => $value) {
			$list[$key] = ["id" => $value["id"], "name" => $value["name"]];
		}
		$data = ["cates" => $list];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function getProducts()
	{
		$param = $this->request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sort = $param["sort"] ?? "DESC";
		$id = intval($param["cate"] ?? 0);
		$request = $this->request;
		$request->search = $param["keywords"] ?? "";
		$nav_list = (new \app\common\logic\Menu())->getOneNavs("client", null);
		$nav_info = $nav_list[$id] ?? [];
		if (!getEdition()) {
			$nav_info["orderFuc"] = 0;
		}
		if (ThemeSelection::clientareaTemplateTheme(ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes")), $nav_info["templatePage"] ?? "") === null) {
			$nav_info["templatePage"] = "service";
		}
		$request->navRelid = explode(",", $nav_info["relid"] ?? "");
		$domain_status_empty = 0;
		if (!$request->param("domain_status")) {
			$domain_status_empty = 1;
			$request->domain_status = ["Pending", "Active", "Suspended"];
		}
		if ($nav_info["templatePage"] == "service_ssl") {
			if ($domain_status_empty) {
				$request->domain_status = ["Pending", "Active", "Verifiy_Active", "Overdue_Active", "Issue_Active", "Cancelled", "Deleted"];
			}
		}
		$uid = $request->uid;
		$groupid = input("get.groupid", 0);
		$search = $request->search ?? "";
		$dcim_area = input("get.dcim_area", "");
		$domain_status = $request->domain_status ?? [];
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if (!in_array($orderby, ["id", "domainstatus", "productname", "regdate", "nextduedate", "firstpaymentamount", "dedicatedip"])) {
			$orderby = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "DESC";
		}
		if ($request->navRelid) {
			$where[] = ["p.id", "in", $request->navRelid];
		}
		if ($groupid != 0 && !$request->navRelid) {
			$where[] = ["p.groupid", "=", $groupid];
		}
		$where[] = ["h.uid", "=", $uid];
		if (!empty($search)) {
			$where[] = ["h.dedicatedip|h.assignedips|h.remark|p.name|h.domain", "LIKE", "%{$search}%"];
		}
		if (!empty($domain_status)) {
			$where[] = ["h.domainstatus", "in", $domain_status];
		}
		$developer_app_product_type = array_keys(config("developer_app_product_type"));
		$where[] = ["p.type", "not in", $developer_app_product_type];
		$type = $request->type ?? input("get.type", "list");
		if ($type == "list") {
			$where[] = ["h.domainstatus", "<>", "Cancelled"];
		} else {
			$where[] = ["h.domainstatus", "eq", "Active"];
		}
		$where[] = ["h.agent_client", "=", 0];
		$areaMatches = [];
		if (!empty($dcim_area)) {
			$search_server = \App\Support\ThinkDbBridge::name("dcim_servers")->field("serverid,area")->where("area", "<>", "")->select()->toArray();
			foreach ($search_server as $v) {
				$a = json_decode($v["area"] ?? "", true);
				$a = is_array($a) ? $a : [];
				foreach ($a as $vv) {
					if (is_array($vv) && isset($vv["id"]) && is_scalar($vv["id"]) && ($vv["name"] ?? "") == $dcim_area) {
						$areaMatches[] = [$v["serverid"], $vv["id"]];
						break;
					}
				}
			}
		}
		if ($areaMatches) {
			$whereArea = static function ($query) use ($areaMatches): void {
				foreach ($areaMatches as [$serverId, $areaId]) {
					$query->whereOr(static function ($pair) use ($serverId, $areaId): void {
						$pair->where("h.serverid", $serverId)->where("h.dcim_area", $areaId);
					});
				}
			};
			$count = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")->where($where)->where($whereArea)->count();
			$max_page = ceil($count / $page);
			$data = \App\Support\ThinkDbBridge::name("host")->field("h.orderid")->field("h.id,h.domain,h.initiative_renew,h.domainstatus,h.regdate,h.dedicatedip,h.assignedips,h.nextduedate,h.remark  notes,h.nextinvoicedate,h.firstpaymentamount,h.amount,h.billingcycle,h.os,h.os_url,h.dcimid,h.dcim_os,h.dcim_area,b.os server_os,p.name as productname,b.area,b.auth,p.id as pid,p.pay_type")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("dcim_servers b", "h.serverid=b.serverid")->where($where)->where($whereArea)->withAttr("assignedips", function ($value) {
				if (!empty($value)) {
					return explode(",", $value);
				} else {
					return [];
				}
			})->withAttr("pay_type", function ($value) {
				return json_decode((string) $value, true);
			})->page($page)->limit($limit);
		} else {
			$count = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")->where($where)->count();
			$max_page = ceil($count / $page);
			$data = \App\Support\ThinkDbBridge::name("host")->field("h.orderid")->field("h.id,h.domain,h.initiative_renew,h.domainstatus,h.regdate,h.dedicatedip,h.assignedips,h.nextduedate,h.remark  notes,h.nextinvoicedate,h.firstpaymentamount,h.amount,h.billingcycle,h.os,h.os_url,h.dcimid,h.dcim_os,h.dcim_area,b.os server_os,p.name as productname,b.area,b.auth,p.id as pid,p.pay_type")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("dcim_servers b", "h.serverid=b.serverid")->where($where)->withAttr("assignedips", function ($value) {
				if (!empty($value)) {
					return explode(",", $value);
				} else {
					return [];
				}
			})->withAttr("pay_type", function ($value) {
				return json_decode((string) $value, true);
			})->group("h.id")->page($page)->limit($limit);
		}
		HostUpstreamBinding::project($data, 'h', 'p', ['api_type', 'zjmf_api_id', 'product_type' => 'type']);
		if ($orderby === "domainstatus") {
			$data = $data->orderField("domainstatus", ["Suspended", "Active", "Pending"], $sort)->select()->toArray();
		} else {
			$data = $data->order($orderby === "productname" ? $orderby : "h." . $orderby, $sort)->select()->toArray();
		}
		$currency = getUserCurrency($uid);
		$billing_cycle = config("billing_cycle");
		$cancellations = ClientHostListRelations::cancellations($data);
		$certificates = ClientHostListRelations::certificates($data);
		foreach ($data as $key => $val) {
			$host_cancel = $cancellations[$val["id"]] ?? null;
			if (!empty($host_cancel)) {
				if ($host_cancel["type"] == "Immediate") {
					$host_cancel["type"] = "立即停用";
				} else {
					$host_cancel["type"] = "到期时停用";
				}
			}
			$data[$key]["host_cancel"] = $host_cancel ?? [];
			$data[$key]["cycle_desc"] = $billing_cycle[$val["billingcycle"]] ?? null;
			if ($val["product_type"] == "ssl") {
				$cert_data = [];
				if ($val["api_type"] == "zjmf_api") {
					$zjmf_data = zjmfCurl($val["zjmf_api_id"], "/provision/sslCertFunc", ["func" => "getAllInfo", "id" => $val["dcimid"]]);
					if ($zjmf_data["status"] == 200) {
						$cert_data = $zjmf_data["data"]["orderInfo"];
					}
				} else {
					$cert_data = $certificates[$val["id"]] ?? [];
				}
				$data[$key]["cycle_desc"] = "-";
				if ($cert_data && isset($cert_data["due_time"])) {
					if ($cert_data["due_time"]) {
						if ($cert_data["due_time"] > time() && $cert_data["due_time"] < time() + 5184000) {
							$val["domainstatus"] = "Overdue_Active";
						}
						if ($cert_data["due_time"] <= time()) {
							$val["domainstatus"] = "Deleted";
						}
					}
					$data[$key]["cycle_desc"] = $cert_data["due_time"] ? date("Y-m-d", $cert_data["due_time"]) : "-";
				}
				$data[$key]["used_domainNames"] = $cert_data["used_domainNames"] ?? "-";
				$data[$key]["domainNames_arr"] = $cert_data["domainNames_arr"] ?? [];
				$data[$key]["domainstatus_desc"] = config("sslDomainStatus")[$val["domainstatus"]] ?? null;
			} else {
				$data[$key]["domainstatus_desc"] = config("domainstatus")[$val["domainstatus"]] ?? null;
			}
			if ($val["billingcycle"] == "onetime") {
				$data[$key]["price_desc"] = ($currency["prefix"] ?? "") . $val["firstpaymentamount"] . ($currency["suffix"] ?? "");
			} else {
				$data[$key]["price_desc"] = ($currency["prefix"] ?? "") . $val["amount"] . ($currency["suffix"] ?? "");
			}
			$auth = json_decode((string) $val["auth"], true);
			$data[$key]["auth"] = is_array($auth) ? $auth : [];
			$data[$key]["notes"] = html_entity_decode((string) $val["notes"]);
			unset($data[$key]["dcim_os"]);
			unset($data[$key]["server_os"]);
			$data[$key]["area_code"] = "";
			$data[$key]["area_name"] = "";
			if (!empty($val["dcim_area"])) {
				$area = json_decode((string) $val["area"], true);
				foreach (is_array($area) ? $area : [] as $k => $v) {
					if (is_array($v) && ($v["id"] ?? null) == $val["dcim_area"]) {
						$data[$key]["area_code"] = $v["area"] ?? "";
						$data[$key]["area_name"] = $v["name"] ?? "";
						break;
					}
				}
			} else {
				$data[$key]["area_code"] = "";
				$data[$key]["area_name"] = "";
			}
			unset($data[$key]["area"]);
			unset($data[$key]["dcim_area"]);
		}
		$data = ClientHostListRelations::appendOrderAndOptions($data);
		$result["data"]["total"] = $count;
		$result["data"]["list"] = $data;
		if ($type == "dcim") {
			$result["data"]["area"] = get_all_dcim_area();
		} else {
			$result["data"]["area"] = [];
		}
		$domainstatus = config("public.domainstatus");
		$result["data"]["domainstatus"] = $domainstatus;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $result["data"]]);
	}
	public function getProductDetail($id = 0)
	{
		$uid = (int) $this->request->uid;
		$host_id = ClientHostDetails::positiveId($id);
		$details = new ClientHostDetails();
		$product = $details->find(request(), $host_id, ClientHostDetails::OPENAPI_PRODUCT);
		if (!$product) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$grou = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $product["groupid"])->find();
		$product["group"] = $grou;
		$domainstatus_config = config("domainstatus");
		$currency = getUserCurrency($uid);
		$billing_cycle = config("billing_cycle");
		$suspendReason = explode("-", (string) $product["suspendreason"]);
		$product["suspendreason_type"] = $suspendReason[0] ?: "";
		$product["suspendreason"] = ($suspendReason[1] ?? "") ?: "";
		$product["assignedips"] = !empty($product["assignedips"]) ? explode(",", $product["assignedips"]) : [];
		$product["domainstatus_desc"] = $domainstatus_config[$product["domainstatus"]];
		$product["password"] = cmf_decrypt($product["password"]);
		$product["firstpaymentamount_desc"] = $currency["prefix"] . $product["firstpaymentamount"] . $currency["suffix"];
		$product["amount_desc"] = $currency["prefix"] . $product["amount"] . $currency["suffix"];
		$product["billingcycle_desc"] = $billing_cycle[$product["billingcycle"]];
		$product["ip_num"] = count($product["assignedips"]);
		$product["bwusage"] = round($product["bwusage"], 2);
		$product["remark"] = html_entity_decode((string) $product["remark"]);
		$returndata["product"] = $product;
		$productid = $product["productid"];
		$config_logic = new \app\common\logic\ConfigOptions();
		$configuration = $config_logic->projectHostConfiguration($productid, $host_id, $currency ?? [], $product["billingcycle"], false);
		$returndata["config_options"] = array_values($configuration["options"]);
		$returndata["custom_field_data"] = $details->customFields($productid, $host_id);
		if (in_array($product["api_type"], ["zjmf_api", "resource"], true)) {
			if ($product["api_type"] === "zjmf_api") {
				$returndata["product"]["serverid"] = $product["zjmf_api_id"];
			}
			$upstream = $product["api_type"] === "zjmf_api" ? HostHeaderUpstream::zjmf($product) : HostHeaderUpstream::resource($product);
			if (!ClientHostDetails::stillOwned((int) $host_id, (int) $uid)) {
				return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
			$returndata["dcim"]["flowpacket"] = HostHeaderUpstream::arraySection($upstream["dcim"]["flowpacket"] ?? null);
			$usage = HostHeaderUpstream::arraySection($upstream["product"] ?? null) + ($upstream["host_data"] ?? []);
			$returndata["product"] = array_replace($returndata["product"], HostHeaderUpstream::usage($usage));
		} elseif ($product["api_type"] == "manual") {
			$upper_reaches = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $product["upper_reaches_id"])->find();
			$returndata["manual"] = ["id" => $product["upper_reaches_id"], "name" => $upper_reaches["name"]];
			$upper_reaches_res = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("hid", $host_id)->find();
			$returndata["product"]["upper_reaches_res"] = $upper_reaches_res["id"] ?? "";
			$returndata["product"]["upper_reaches_control_mode"] = $upper_reaches_res["control_mode"] ?? "";
		}
		$os_config_option_id = ConfigOptions::osOptionId($product["productid"]);
		$returndata["product"]["os_config_option_id"] = $os_config_option_id;
		if (empty($product["username"])) {
			$returndata["product"]["username"] = ClientHostDetails::defaultUsername((int) $host_id, $os_config_option_id, $configuration["selections"]);
		}
		$userinfo = ClientRequestRecord::read($uid);
		$returndata["second"]["second_verify"] = $userinfo["second_verify"] ?? null;
		$returndata["second"]["allow_second_verify"] = intval(configuration("second_verify_home"));
		$returndata["second"]["second_verify_action_home"] = explode(",", (string) configuration("second_verify_action_home"));
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}
	private function getProductType($pid = 0)
	{
		$list = (new \app\common\logic\Menu())->getOneNavs("client", null);
		$p_list = array_filter($list, function ($v) {
			return $v["nav_type"] == 2;
		});
		if ($pid) {
			foreach ($p_list as $key => $val) {
				$p_list[$key]["is_active"] = 0;
				if (in_array($pid, explode(",", $val["relid"]))) {
					$p_list[$key]["is_active"] = 1;
				}
			}
		}
		return array_values($p_list);
	}
	public function renewPage()
	{
		$data = [];
		$param = $this->request->param();
		$hid = $param["id"] ?? null;
		if (empty($hid)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.initiative_renew,a.productid,a.uid,a.firstpaymentamount,a.amount,a.create_time,a.nextduedate,a.billingcycle,a.productid,c.status,c.id,a.domainstatus,a.regdate,a.flag,a.promoid")->leftJoin("orders b", "b.id = a.orderid")->leftJoin("invoices c", "b.invoiceid = c.id")->where("a.id", $hid)->where("a.uid", intval($this->request->uid))->find();
		if (empty($host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if ($host["billingcycle"] != "onetime" && $host["billingcycle"] != "free" && $host["billingcycle"] != "hour" && $host["billingcycle"] != "day") {
			if ($host["nextduedate"] - $host["regdate"] < 3600) {
				if ($host["status"] == "Cancelled") {
					$host["status"] = "Paid";
				} else {
					$host["status"] = "Unpaid";
				}
			} else {
				$host["status"] = "Paid";
			}
		}
		$host["billingcycle_zh"] = config("billing_cycle", [])[$host["billingcycle"]] ?? "";
		$uid = $this->request->uid;
		$currency = getUserCurrency($uid);
		$currency_id = $currency["id"] ?? null;
		$rawPayType = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->value("pay_type");
		if ($currency_id === null || $rawPayType === null) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$pay_type = json_decode((string) $rawPayType, true);
		$renew = new \app\common\logic\Renew();
		$host["pay_type"] = $rawPayType;
		$data["currency"] = $currency;
		$product_model = new \app\common\model\ProductModel();
		$cycle = $product_model->getProductCycle($host["productid"], $currency_id, $hid, $host["billingcycle"], $host["amount"], "", "", "", $host["flag"]);
		$cycles = [];
		foreach ($cycle as $k => $v) {
			if (!in_array($v["billingcycle"], ["free", "ontrial"], true)
				&& $renew->renewalEndTime($host, $v["billingcycle"]) !== null) {
				$cycles[] = $v;
			}
		}
		$flag = getSaleProductUser($host["productid"], $host["uid"]);
		if (!$flag) {
			if ($renew->unchangePrice($hid, $host["billingcycle"], $currency_id) != -1 && round($renew->calculatedPrice($hid, $host["billingcycle"]), 2) != round($host["amount"], 2) && $host["promoid"] == 0) {
				$cycles = [];
			}
			if (\App\Services\Logic\Renew::isBatchRenewalCycle($host["billingcycle"])
				&& $renew->renewalEndTime($host, $host["billingcycle"]) !== null
				&& !in_array($host["billingcycle"], array_column($cycles, "billingcycle"))) {
				$cycles[] = ["billingcycle" => $host["billingcycle"], "billingcycle_zh" => $host["billingcycle_zh"], "setup_fee" => 0, "price" => 0, "amount" => $host["amount"], "saleproducts" => 0];
			}
		}
		$exposedHost = $renew->previewCyclePrice($host, $param["billingcycle"] ?? null, $cycles, (int) $hid, $currency_id);
		if ($exposedHost === null) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$data["host"] = $exposedHost;
		$data["cycle"] = $renew->previewResourceCycles($cycles, (int) $hid, (int) $host["flag"]);
		$data["pay_type"] = $pay_type;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function renew()
	{
		$param = $this->request->param();
		$hid = $param["id"] ?? 0;
		$billingcycle = $param["billingcycle"] ?? "";
		if (!is_string($billingcycle) || !isset(config("billing_cycle", [])[$billingcycle])) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$uid = intval($this->request->uid);
		$owned_host = \App\Support\ThinkDbBridge::name("host")->field("id,payment")->where("id", $hid)->where("uid", $uid)->find();
		if (empty($owned_host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$renew = new \app\common\logic\Renew();
		$res = $renew->renew($hid, $billingcycle);
		$payment = $owned_host["payment"];
		$gateway_list = gateway_list("gateways");
		$payment_name_list = array_column($gateway_list, "name");
		$payment = $payment ?: ($payment_name_list[0] ?? "");
		if ($res["status"] == 200 || $res["status"] == 1001) {
			$data["invoiceid"] = $res["data"]["invoice_id"] ?? 0;
			$data["payment"] = $payment;
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
		} else {
			return json($res);
		}
	}
	public function renewAuto()
	{
		$uid = intval(request()->uid);
		$param = $this->request->param();
		$hid = $param["id"] ?? 0;
		$initiative_renew = $param["initiative_renew"] ?? null;
		if (!in_array($initiative_renew, [0, 1, "0", "1"], true)) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$initiative_renew = intval($initiative_renew);
		$owned_host = \App\Support\ThinkDbBridge::name("host")->field("id")->where("id", $hid)->where("uid", $uid)->find();
		if (empty($owned_host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", $uid)->update(["initiative_renew" => $initiative_renew]);
		$text = ["关闭", "开启"];
		active_log_final("设置产品-Host ID:{$hid} 的自动续费功能为: {$text[$initiative_renew]}", $uid, 2, $hid, 2);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	public function renewBatchPage()
	{
		return json((new OpenApiBatchRenewalPreview())->quote(request()));
	}
	public function renewBatch()
	{
		$param = $this->request->param();
		$host_ids = $param["ids"] ?? [];
		$billincycles = $param["billingcycles"] ?? [];
		$uid = intval($this->request->uid);
		$check_ids = is_array($host_ids) ? $host_ids : [$host_ids];
		foreach ($check_ids as $id) {
			if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || intval($id) <= 0) {
				return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
		}
		$check_ids = array_values(array_unique(array_map("intval", $check_ids)));
		if (empty($check_ids) || \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->whereIn("id", $check_ids)->count() !== count($check_ids)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!is_array($billincycles)) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		foreach ($check_ids as $id) {
			if (!is_string($billincycles[$id] ?? null) || !isset(config("billing_cycle", [])[$billincycles[$id]])) {
				return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
		}
		$renew_logci = new \app\common\logic\Renew();
		$res = $renew_logci->batchRenew($check_ids, $billincycles);
		if ($res["status"] == 200 || $res["status"] == 1001) {
			$uid = request()->uid;
			$payment = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
			if (!$payment) {
				$gateway_list = gateway_list("gateways");
				$payment_name_list = array_column($gateway_list, "name");
				$payment = $payment_name_list[0] ?? "";
			}
			$res["data"]["payment"] = $payment;
		}
		return json($res);
	}
	public function upgradeConfig1()
	{
		return (new OpenApiProductUpgrade())->upgradeConfig1($this->request);
	}
	public function upgradeConfig()
	{
		return (new OpenApiProductUpgrade())->upgradeConfig($this->request);
	}
	public function upgradeConfigPromo()
	{
		return (new OpenApiProductUpgrade())->upgradeConfigPromo($this->request);
	}
	public function upgradeConfigPromoRemove()
	{
		return (new OpenApiProductUpgrade())->upgradeConfigPromoRemove($this->request);
	}
	public function upgradeConfigCheckout1()
	{
		return (new OpenApiProductUpgrade())->upgradeConfigCheckout1($this->request);
	}
	public function upgradeConfigCheckout()
	{
		return (new OpenApiProductUpgrade())->upgradeConfigCheckout($this->request);
	}
	public function upgradeProductPage()
	{
		return (new OpenApiProductUpgrade())->upgradeProductPage($this->request);
	}
	public function upgradeProduct()
	{
		return (new OpenApiProductUpgrade())->upgradeProduct($this->request);
	}
	public function upgradeProductAddPromo()
	{
		return (new OpenApiProductUpgrade())->upgradeProductAddPromo($this->request);
	}
	public function upgradeProductRemovePromo()
	{
		return (new OpenApiProductUpgrade())->upgradeProductRemovePromo($this->request);
	}
	public function upgradeProductCheckout()
	{
		return (new OpenApiProductUpgrade())->upgradeProductCheckout($this->request);
	}
}
