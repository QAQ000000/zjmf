<?php

namespace App\Services\Products\Home;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostListRelations;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ContactPermissions;
use think\db\Query;

final class HostList
{
	public function __construct(private readonly mixed $lang)
	{
	}

	/**
	 * @title 获取主机列表
	 * @description 接口说明:无
	 * @author 萧十一郎
	 * @url host/list
	 * @method GET
	 * @param .name:groupid type:string require:0 default:other other: desc:分组id
	 * @param .name:dcim_area type:string require:0 default:other other: desc:区域搜索(传名称)
	 * @param .name:domain_status type:string require:0 default:other other: desc:按状态搜索(数组方式传参)
	 * @param .name:orderby type:string require:0 default:id other: desc:排序方式('id','domainstatus','productname','regdate','nextduedate','amount'）
	 * @param .name:sort type:string require:0 default:id other:DESC desc:排序类型DESC/ASC
	 * @param .name:show_type type:string require:0 default:id other:DESC desc:首页index，列表页list
	 * @return list:主机列表数据@
	 * @list  id:主机id
	 * @list  domainstatus:机器状态(Pending待审核,Active已激活,Suspended暂停,Terminated已删除,Cancelled已取消,Fraud有欺诈,Completed已完成)
	 * @list  dedicatedip:主ip
	 * @list  assignedips:分配的IP
	 * @list  nextinvoicedate:下次续约日期
	 * @list  regdate:开通时间
	 * @list  nextduedate:到期时间
	 * @list  notes:备注
	 * @list  amount:续费金额
	 * @list  billingcycle:周期
	 * @list  productname:产品名称
	 * @list  cycle_desc:展示周期
	 * @list  price_desc:展示价格
	 * @list  os:操作系统
	 * @list  svg:操作系统图标
	 * @list  area_code:区域代码
	 * @list  area_name:区域名称
	 * @return page:当前页数
	 * @return limit:每页条数
	 * @return sum:总条数
	 * @return max_page:总页数
	 * @return orderby:排序字段
	 * @return sort:排序方向
	 * @return auth.traffic:流量图(on开启off关闭)
	 * @return auth.kvm:kvm(on开启off关闭)
	 * @return auth.ikvm:ikvm(on开启off关闭)
	 * @return auth.bmc:重置bmc(on开启off关闭)
	 * @return auth.reinstall:重装系统(on开启off关闭)
	 * @return auth.reboot:重启(on开启off关闭)
	 * @return auth.on:开机(on开启off关闭)
	 * @return auth.off:关机(on开启off关闭)
	 * @return auth.novnc:novnc(on开启off关闭)
	 * @return auth.rescue:救援系统(on开启off关闭)
	 * @return auth.crack_pass:重置密码(on开启off关闭)
	 * @return area:区域信息@
	 * @area  code:区域代码
	 * @area  name:区域名称
	 * @return domainstatus:产品状态
	 */
	public function getList(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'products');
		$uid = $request->uid;
		$groupid = input("get.groupid", 0);
		$page = $request->page ?? input("get.page", 1, "intval");
		$limit = $request->limit ?? input("get.limit", 10, "intval");
		$orderby = $request->orderby ?? input("get.orderby", "id");
		$sort = $request->sort ?? input("get.sort", "DESC");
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
		if ($type != "list") {
			$where[] = ["h.domainstatus", "eq", "Active"];
		}
		$where[] = ["h.agent_client", "=", 0];
		$areaMatches = [];
		if (!empty($dcim_area)) {
			$search_server = \App\Support\ThinkDbBridge::name("dcim_servers")->field("serverid,area")->where("area", "<>", "")->select()->toArray();
			foreach ($search_server as $v) {
				$a = ClientHostDetails::decodeOptionalArray($v["area"] ?? "");
				foreach ($a as $vv) {
					if (is_array($vv) && isset($vv["id"]) && ($vv["name"] ?? "") == $dcim_area) {
						$areaMatches[] = [$v["serverid"], $vv["id"]];
						break;
					}
				}
			}
		}
		if ($areaMatches !== []) {
			$whereArea = static function (Query $query) use ($areaMatches): void {
				foreach ($areaMatches as [$serverId, $areaId]) {
					$query->whereOr(static function (Query $match) use ($serverId, $areaId): void {
						$match->where("h.serverid", $serverId)->where("h.dcim_area", $areaId);
					});
				}
			};
			$count = \App\Support\ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")->where($where)->where($whereArea)->count();
			$max_page = ceil($count / $page);
			$data = \App\Support\ThinkDbBridge::name("host")->field("h.orderid")->field("h.id,h.domain,h.initiative_renew,h.domainstatus,h.regdate,h.dedicatedip,h.assignedips,h.nextduedate,h.remark  notes,h.nextinvoicedate,h.firstpaymentamount,h.amount,h.billingcycle,h.os,h.os_url,h.dcimid,h.dcim_os,b.os server_os,p.name as productname,p.id as pid,p.pay_type")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("dcim_servers b", "h.serverid=b.serverid")->where($where)->where($whereArea)->withAttr("assignedips", function ($value) {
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
			$data = \App\Support\ThinkDbBridge::name("host")->field("h.orderid")->field("h.id,h.domain,h.initiative_renew,h.domainstatus,h.regdate,h.dedicatedip,h.assignedips,h.nextduedate,h.remark  notes,h.nextinvoicedate,h.firstpaymentamount,h.amount,h.billingcycle,h.os,h.os_url,h.dcimid,h.dcim_os,b.os server_os,p.name as productname,p.id as pid,p.pay_type")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("dcim_servers b", "h.serverid=b.serverid")->where($where)->withAttr("assignedips", function ($value) {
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
			$data[$key]["host_cancel"] = $host_cancel ?? "";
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
			$data[$key]["notes"] = html_entity_decode((string) $val["notes"]);
			unset($data[$key]["dcim_os"]);
			unset($data[$key]["server_os"]);
		}
		$data = ClientHostListRelations::appendOrderAndOptions($data);
		$grou = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $groupid)->find();
		$result["group"] = $grou;
		$result["status"] = 200;
		$result["data"]["page"] = $page;
		$result["data"]["limit"] = $limit;
		$result["data"]["sum"] = $count;
		$result["data"]["max_page"] = $max_page;
		$result["data"]["orderby"] = $orderby;
		$result["data"]["sort"] = $sort;
		$result["data"]["list"] = $data;
		$domainstatus = config("public.domainstatus");
		$result["data"]["domainstatus"] = $domainstatus;
		return jsons($result);
	}

	/**
	 * @time 2020-05-19
	 * @title 修改备注
	 * @description description
	 * @url /host/remark
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:hostID
	 * @param   .name:remark type:string require:1 desc:备注信息
	 */
	public function postRemark(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'manageproducts');
		$uid = $request->uid;
		$id = input("post.id", 0, "intval");
		$remark = input("post.remark", "");
		$host = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->where("id", $id)->find();
		if (empty($host)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return json($result);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->field("remark")->where("id", $id)->find();
		\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["remark" => $remark]);
		$result["status"] = 200;
		$result["msg"] = lang("UPDATE SUCCESS");
		active_log_final(sprintf($this->lang["Host_home_postRemark"], $id, $host["remark"], $remark), $uid, 2, $id, 2);
		return json($result);
	}

	/**
	 * @title 添加/修改分类
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/savecate
	 * @method POST
	 * @param .name:cate_id type:int require:0 default: other: desc:分类id，不传递时为添加
	 * @param .name:cate_name type:string require:1 default: other: desc:分类名
	 */
	public function postSaveCate(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'manageproducts');
		$uid = $request->uid;
		$cate_id = $request->param("cate_id");
		$cate_name = $request->param("cate_name");
		if (empty($cate_name)) {
			return json(["status" => 406, "msg" => lang("CATEGORY_NAME_CANNOT_BE_EMPTY")]);
		}
		if (!empty($cate_id)) {
			$cate_data = \App\Support\ThinkDbBridge::name("host_category")->where("uid", $uid)->where("id", $cate_id)->find();
			if (empty($cate_data)) {
				return json(["status" => 406, "msg" => lang("THE_CATEGORY_WAS_NOT_FOUND")]);
			}
			\App\Support\ThinkDbBridge::name("host_category")->where("id", $cate_id)->update(["name" => $cate_name]);
		} else {
			\App\Support\ThinkDbBridge::name("host_category")->insert(["uid" => $uid, "name" => $cate_name]);
		}
		active_logs(sprintf($this->lang["Host_home_postSaveCate"], $uid, $cate_id, $cate_name), $uid);
		active_logs(sprintf($this->lang["Host_home_postSaveCate"], $uid, $cate_id, $cate_name), $uid, "", 2);
		return json(["status" => 200, "msg" => lang("SAVE_SUCCESSFULLY")]);
	}

	/**
	 * @title 删除分类
	 * @description 接口说明:删除分类会将分类下的产品转移到默认分类
	 * @author 萧十一郎
	 * @url host/cate
	 * @method DELETE
	 * @param .name:cate_id type:int require:0 default: other: desc:分类id，不传递时为添加
	 */
	public function deleteCate(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'manageproducts');
		$uid = $request->uid;
		$cate_id = $request->param("cate_id");
		if (empty($cate_id)) {
			return json(["status" => 406, "msg" => lang("CATEGORY_NOT_FOUND")]);
		}
		$cate_data = \App\Support\ThinkDbBridge::name("host_category")->where("uid", $uid)->where("id", $cate_id)->find();
		if (empty($cate_data)) {
			return json(["status" => 406, "msg" => lang("CATEGORY_NOT_FOUND")]);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->field("user_cate_id")->where("user_cate_id", $cate_id)->find();
		\App\Support\ThinkDbBridge::name("host")->where("user_cate_id", $cate_id)->update(["user_cate_id" => 0]);
		\App\Support\ThinkDbBridge::name("host_category")->where("id", $cate_id)->delete();
		active_logs(sprintf($this->lang["Host_home_postSaveCate"], $uid, $cate_id, $host["user_cate_id"], 0), $uid);
		active_logs(sprintf($this->lang["Host_home_postSaveCate"], $uid, $cate_id, $host["user_cate_id"], 0), $uid, "", 2);
		return json(["status" => 200, "msg" => lang("DELETE_CLASSIFICATION_SUCCEEDED")]);
	}

	/**
	 * @title 将主机转移到某个分类
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/transfercate
	 * @method POST
	 * @param .name:host_id type:int require:1 default: other: desc:主机id
	 * @param .name:cate_id type:int require:1 default: other: desc:分类id
	 */
	public function postTransferCate(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'manageproducts');
		$uid = $request->uid;
		$param = $request->param();
		$host_id = $param["host_id"] ?? 0;
		$cate_id = $param["cate_id"] ?? 0;
		if (empty($host_id) || empty($cate_id)) {
			return json(["status" => 406, "msg" => lang("DATA_ERROR")]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->where("id", $host_id)->where("uid", $uid)->find();
		if (empty($host_data)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$cate_data = \App\Support\ThinkDbBridge::name("host_category")->where("uid", $uid)->where("id", $cate_id)->find();
		if (empty($cate_data)) {
			return json(["status" => 406, "msg" => lang("CATEGORY_NOT_FOUND")]);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->field("user_cate_id")->where("id", $host_id)->find();
		\App\Support\ThinkDbBridge::name("host")->where("id", $host_id)->update(["user_cate_id" => $cate_id]);
		active_log_final(sprintf($this->lang["Host_home_postTransferCate"], $uid, $host_id, $cate_id, $host["user_cate_id"], $cate_id), $uid, 2, $host_id, 2);
		return json(["status" => 406, "msg" => lang("CATEGORY_MODIFIED_SUCCESSFULLY")]);
	}
}
