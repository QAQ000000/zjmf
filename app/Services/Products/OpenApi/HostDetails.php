<?php

namespace App\Services\Products\OpenApi;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostListRelations;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Theme\ThemeSelection;
use App\Support\LogListSort;
use app\common\logic\ClientActivityLog;

final class HostDetails
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	public function getHostsCates()
	{
		$param = $this->request->param();
		$list = $this->getHostType();
		foreach ($list as $key => $value) {
			$list[$key] = ["id" => $value["id"], "name" => $value["name"]];
		}
		$data = ["cate" => $list];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getHosts()
	{
		$param = $this->request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sort = $param["sort"] ?? "DESC";
		$id = intval($param["cate_id"] ?? 0);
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
		$request->navRelid = array_filter(explode(",", $nav_info["relid"] ?? ""));
		$domain_status_empty = 0;
		if (!$request->param("domainstatus")) {
			$domain_status_empty = 1;
			$request->domainstatus = ["Pending", "Active", "Suspended"];
		}
		if ($nav_info["templatePage"] == "service_ssl") {
			if ($domain_status_empty) {
				$request->domainstatus = ["Pending", "Active", "Verifiy_Active", "Overdue_Active", "Issue_Active", "Cancelled", "Deleted"];
			}
		}
		$uid = $request->uid;
		$groupid = input("get.groupid", 0);
		$search = $request->search ?? "";
		$domain_status = $request->domainstatus ?? [];
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if (!in_array($orderby, ["id", "domainstatus", "product_name", "regdate", "nextduedate", "firstpaymentamount", "dedicatedip"])) {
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
		$count = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")->where($where)->count();
		$max_page = ceil($count / $page);
		$data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.domain,h.initiative_renew,h.domainstatus,h.regdate,h.dedicatedip,h.assignedips,h.nextduedate,h.remark,h.firstpaymentamount,h.amount,h.billingcycle,p.name as product_name,p.id as product_id")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("dcim_servers b", "h.serverid=b.serverid")->where($where)->withAttr("assignedips", function ($value) {
			if (!empty($value)) {
				return explode(",", $value);
			} else {
				return [];
			}
		})->group("h.id")->page($page)->limit($limit);
		HostUpstreamBinding::project($data, 'h', 'p', ['type']);
		if ($orderby === "domainstatus") {
			$data = $data->orderField("domainstatus", ["Suspended", "Active", "Pending"], $sort)->select()->toArray();
		} else {
			$data = $data->order($orderby === "product_name" ? $orderby : "h." . $orderby, $sort)->select()->toArray();
		}
		$cancellations = ClientHostListRelations::cancellations($data);
		foreach ($data as $key => $val) {
			$host_cancel = $cancellations[$val["id"]] ?? null;
			$data[$key]["host_cancel"] = $host_cancel ?? [];
			$data[$key]["remark"] = html_entity_decode((string) $val["remark"]);
		}
		$result["data"]["total"] = $count;
		$result["data"]["host"] = $data;
		$domainstatus = config("public.domainstatus");
		$result["data"]["domainstatus"] = $domainstatus;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $result["data"]]);
	}

	public function getHostDetail($id = 0)
	{
		$uid = (int) $this->request->uid;
		$hostId = ClientHostDetails::positiveId($id);
		$details = new ClientHostDetails();
		$host = $details->find(request(), $hostId, ClientHostDetails::OPENAPI_HOST);
		if (!$host) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$id = $hostId;
		$group = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $host["group_id"])->find();
		$host["group_name"] = $group["groupname"] ?? null;
		$currency = getUserCurrency($uid);
		$suspendReason = explode("-", (string) $host["suspendreason"]);
		$host["suspend_type"] = $suspendReason[0] ?: "";
		$host["suspend_reason"] = ($suspendReason[1] ?? "") ?: "";
		unset($host["suspendreason"]);
		$host["assignedips"] = !empty($host["assignedips"]) ? explode(",", $host["assignedips"]) : [];
		$host["password"] = cmf_decrypt($host["password"]);
		$host["ip_num"] = count($host["assignedips"]);
		$host["bwusage"] = round($host["bwusage"], 2);
		$host["remark"] = html_entity_decode((string) $host["remark"]);
		$returndata["host"] = $host;
		$productid = $host["product_id"];
		$config_logic = new \app\common\logic\ConfigOptions();
		$configuration = $config_logic->projectHostConfiguration($productid, $id, $currency ?? [], $host["billingcycle"], false);
		$config_options = array_values($configuration["options"]);
		foreach ($config_options as $k => $v) {
			$config_options[$k]["key"] = $v["name_k"];
			$config_options[$k]["type"] = $v["option_type"];
			$config_options[$k]["value"] = $v["sub_name"];
			unset($config_options[$k]["pid"]);
			unset($config_options[$k]["name_k"]);
			unset($config_options[$k]["option_type"]);
			unset($config_options[$k]["sub_name"]);
		}
		$returndata["host"]["config_option"] = array_values($config_options);
		$customFields = $details->customFields($productid, $id);
		$returndata["host"]["custom_field"] = array_map(static fn (array $field): array => [
			"id" => $field["id"], "name" => $field["fieldname"], "value" => $field["value"],
		], $customFields);
		unset($returndata["host"]["dcimid"]);
		if (empty($host["username"])) {
			$os_config_option_id = ConfigOptions::osOptionId($productid);
			$returndata["host"]["username"] = ClientHostDetails::defaultUsername((int) $id, $os_config_option_id, $configuration["selections"]);
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $returndata]);
	}

	public function getHostLogs($id = 0)
	{
		$uid = $this->request->uid;
		$param = $this->request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		[$orderby, $sorting] = LogListSort::resolve($param, ["id", "create_time", "ipaddr", "description", "uid", "user", "port"]);
		$order = ClientActivityLog::buildPaginationOrder($orderby, $sorting, "id");
		$fun = function (\think\db\Query $query) use($uid, $id) {
			$query->where("uid", $uid);
			$query->where("activeid", $uid);
			$query->where(function (\think\db\Query $query) {
				$query->where("usertype", "Client")->whereOr("usertype", "Sub-Account");
			});
			$query->where("type", 2);
			$query->where("type_data_id", $id);
		};
		$visibility = function (\think\db\Query $query) {
			ClientActivityLog::applyVisibilityFilter($query->getBuilder());
		};
		$logs = \App\Support\ThinkDbBridge::name("activity_log")->field("create_time,id,ipaddr,description,uid,user,port")->where($fun)->where($visibility)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->order($order)->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("activity_log")->where($fun)->where($visibility)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->whereOr("description", "like", "%{$search_desc}%");
				$query->whereOr("ipaddr", "like", "%{$search_desc}%");
			}
		})->count();
		$data = [];
		$data["count"] = $count;
		$data["list"] = $logs;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getBillLog($id = 0)
	{
		$data = [];
		$uid = request()->uid;
		$params = $this->request->only(["limit", "page", "hostid"]);
		$hostid = $id;
		if (!$hostid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$gateways = gateway_list();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.trans_id,a.pay_time,a.gateway,a.refund,a.amount_out,ii.type,ii.amount as amount_in")->leftJoin("invoice_items ii", "a.invoice_id = ii.invoice_id")->withAttr("type", function ($value) {
			if ($value == "renew") {
				return "续费";
			} elseif ($value == "host") {
				return "产品";
			} elseif ($value == "upgrade") {
				return "升降级";
			} else {
				return "";
			}
		})->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
		})->where("ii.rel_id", $hostid)->where("a.uid", $uid)->where("a.delete_time", 0)->whereIn("ii.type", ["host", "renew", "upgrade"])->select()->toArray();
		$invoices = \App\Support\ThinkDbBridge::name("invoice_items")->distinct(true)->field("invoice_id")->where("rel_id", $hostid)->whereIn("type", ["host", "renew"])->select()->toArray();
		$ids = array_column($invoices, "invoice_id") ?? [];
		if (!empty($ids[0])) {
			$credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->alias("f")->leftJoin("invoice_items ii", "f.relid = ii.invoice_id")->field("f.id as trans_id,f.create_time as pay_time,ii.amount as amount_in,f.description as gateway,ii.type")->withAttr("type", function ($value) {
				if ($value == "renew") {
					return "续费";
				} elseif ($value == "host") {
					return "产品";
				} elseif ($value == "upgrade") {
					return "升降级";
				} else {
					return "";
				}
			})->whereIn("f.relid", $ids)->whereIn("ii.type", ["host", "renew", "upgrade"])->where(function (\think\db\Query $query) use($ids) {
				$query->where("f.description", "like", "%Credit Applied to Invoice #%");
				foreach ($ids as $vv) {
					$query->whereOr("f.description", "Credit Removed from Invoice #{$vv}");
					$query->whereOr("f.description", "Credit Applied to Renew Invoice #{$vv}");
				}
			})->select()->toArray();
			foreach ($credit_log_uses as &$credit_log_use) {
				if (preg_match("/Credit Applied to Invoice #/", $credit_log_use["gateway"])) {
					$credit_log_use["gateway"] = "余额支付";
				} elseif (preg_match("/Credit Removed from Invoice #/", $credit_log_use["gateway"])) {
					$credit_log_use["gateway"] = "移除余额";
				} elseif (preg_match("/Credit Applied to Renew Invoice #/", $credit_log_use["gateway"])) {
					$credit_log_use["gateway"] = "余额支付";
				}
				$credit_log_use["refund"] = 0;
				$credit_log_use["amount_out"] = 0;
				array_push($accounts, $credit_log_use);
			}
		}
		$count = count($accounts);
		$offset = ($page - 1) * $limit;
		$length = $limit;
		$accounts = array_slice($accounts, $offset, $length);
		$data["count"] = $count;
		$data["invoices"] = $accounts;
		$data["currency"] = getUserCurrency($uid);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	private function getHostType($pid = 0)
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
}
