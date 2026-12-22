<?php

namespace App\Services\Admin\Suppliers;

use App\Support\Credentials\CredentialCipher;
use think\Request;

final class ManualResourceManager
{
	/**
	 * @title 资源管理列表
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/upperindex
	 * @method get
	 * @param .name:api_id type:string require:0  other: desc:接口ID(接口里传)
	 * @param .name:in_ip type:string require:0  other: desc:主ip
	 * @param .name:pid type:string require:0  other: desc:上游 ID
	 * @param .name:keyword type:string require:0  other: desc:关键字
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:type type:string require:0  other: desc:查询类型(all为查全部)
	 * @return data:基础数据@
	 * @data  id:id
	 * @data  uname:上游姓名
	 * @data  ip:ip
	 * @data  pz:配置
	 * @data  mark:备注
	 * @data  ipmi:ipmi
	 * @data  ipmijq:ipmi鉴权
	 * @data  total:成本
	 * @data  names:关联客户
	 * @data  nextduedate:到期时间1
	 * @data  paidtime:到期时间2
	 * @data  button:控制方式支持功能(status电源状态,on开机,off关机,reboot重启,vnc)
	 * @data  username:用户名
	 * @data  password:密码
	 * @return apis:上游@
	 * @id 上游ID
	 * @name 名称
	 */
	public function upperIndex(Request $request, array $ipmiButtons, array $dcimClientButtons)
	{
		try {
			$params = $request->param();
			$where = [];
			$id = !empty($params["id"]) ? trim($params["id"]) : "";
			if (!empty($id)) {
				$where[] = ["urr.id", "=", $id];
			}
			if (!empty($params["api_id"])) {
				$where[] = ["urr.pid", "=", $params["api_id"]];
			}
			$in_ip = !empty($params["in_ip"]) ? trim($params["in_ip"]) : "";
			if (!empty($in_ip)) {
				$where[] = ["urr.in_ip", "like", "%" . $in_ip . "%"];
			}
			$pid = !empty($params["pid"]) ? trim($params["pid"]) : "";
			if (!empty($pid)) {
				$where[] = ["urr.pid", "=", $pid];
			}
			$page = input("page") ?? config("page");
			$limit = input("limit") ?? config("limit");
			$order = input("order");
			$sort = input("sort") ?? "desc";
			$type = !empty($params["type"]) ? trim($params["type"]) : "";
			if ($type == "all") {
				$data = \App\Support\ThinkDbBridge::name("upper_reaches_res")->alias("urr")->join("zjmf_finance_api ur", "ur.id=urr.pid")->leftJoin("host h", "h.id=urr.hid")->leftJoin("clients c", "c.id=h.uid")->leftJoin("products p", "p.id=h.productid")->where("ur.is_resource", 0)->field("urr.*,p.name,c.username as cname,ur.name as uname,h.nextduedate,h.domainstatus,h.id as hostid,c.id as uid")->withAttr("domainstatus", function ($value) {
					$domainstatus = [];
					$domainstatus["color"] = config("public.domainstatus")[$value]["color"] ?? "";
					$domainstatus["name"] = $value;
					$domainstatus["name_zh"] = config("public.domainstatus")[$value]["name"] ?? "";
					return $domainstatus;
				})->where(function (\think\db\Query $query) use($params) {
					$keyword = $params["keyword"] ?? "";
					if (!empty($keyword)) {
						$query->where(function (\think\db\Query $q) use($keyword) {
							$q->where("ur.name", "like", "%{$keyword}%")->whereOr("c.username", "like", "%{$keyword}%")->whereOr("p.name", "like", "%{$keyword}%")->whereOr("urr.ip", "like", "%{$keyword}%")->whereOr("urr.pz", "like", "%{$keyword}%")->whereOr("urr.total", "like", "%{$keyword}%");
						});
					}
				})->where($where)->order($order, $sort)->withAttr("password", CredentialCipher::manualPassword(...))->select()->toArray();
			} else {
				$data = \App\Support\ThinkDbBridge::name("upper_reaches_res")->alias("urr")->join("zjmf_finance_api ur", "ur.id=urr.pid")->leftJoin("host h", "h.id=urr.hid")->leftJoin("clients c", "c.id=h.uid")->leftJoin("products p", "p.id=h.productid")->where("ur.is_resource", 0)->field("urr.*,p.name,c.username as cname,ur.name as uname,h.nextduedate,h.domainstatus,h.id as hostid,c.id as uid")->withAttr("domainstatus", function ($value) {
					$domainstatus = [];
					$domainstatus["color"] = config("public.domainstatus")[$value]["color"] ?? "";
					$domainstatus["name"] = $value;
					$domainstatus["name_zh"] = config("public.domainstatus")[$value]["name"] ?? "";
					return $domainstatus;
				})->where(function (\think\db\Query $query) use($params) {
					$keyword = $params["keyword"] ?? "";
					if (!empty($keyword)) {
						$query->where(function (\think\db\Query $q) use($keyword) {
							$q->where("ur.name", "like", "%{$keyword}%")->whereOr("c.username", "like", "%{$keyword}%")->whereOr("p.name", "like", "%{$keyword}%")->whereOr("urr.ip", "like", "%{$keyword}%")->whereOr("urr.pz", "like", "%{$keyword}%")->whereOr("urr.total", "like", "%{$keyword}%");
						});
					}
				})->where($where)->page($page)->limit($limit)->order($order, $sort)->withAttr("password", CredentialCipher::manualPassword(...))->select()->toArray();
			}
			$total = \App\Support\ThinkDbBridge::name("upper_reaches_res")->alias("urr")->join("zjmf_finance_api ur", "ur.id=urr.pid")->leftJoin("host h", "h.id=urr.hid")->leftJoin("clients c", "c.id=h.uid")->leftJoin("products p", "p.id=h.productid")->where("ur.is_resource", 0)->field("urr.*,p.name,c.username as cname,ur.name as uname,h.nextduedate,h.domainstatus,h.id as hostid,c.id as uid")->withAttr("domainstatus", function ($value) {
				$domainstatus = [];
				$domainstatus["color"] = config("public.domainstatus")[$value]["color"] ?? "";
				$domainstatus["name"] = $value;
				$domainstatus["name_zh"] = config("public.domainstatus")[$value]["name"] ?? "";
				return $domainstatus;
			})->where(function (\think\db\Query $query) use($params) {
				$keyword = $params["keyword"] ?? "";
				if (!empty($keyword)) {
					$query->where(function (\think\db\Query $q) use($keyword) {
						$q->where("ur.name", "like", "%{$keyword}%")->whereOr("c.username", "like", "%{$keyword}%")->whereOr("p.name", "like", "%{$keyword}%")->whereOr("urr.ip", "like", "%{$keyword}%")->whereOr("urr.pz", "like", "%{$keyword}%")->whereOr("urr.total", "like", "%{$keyword}%");
					});
				}
			})->where($where)->count();
			foreach ($data as $k => $v) {
				if (!empty($v["hostid"])) {
					$str = $data[$k]["cname"] . "-" . $data[$k]["name"];
					$data[$k]["names"] = "<a class=\"el-link el-link--primary is-underline\"\x20
                href=\"#/customer-view/product-innerpage?hid=" . $v["hostid"] . "&id=" . $v["uid"] . "\">
                <span class=\"el-link--inner\" style=\"display: block;height: 24px;line-height: 24px;color:" . $v["domainstatus"]["color"] . "\">" . $str . "</span></a>";
				} else {
					$data[$k]["names"] = "";
				}
				$ip = \App\Support\ThinkDbBridge::name("upper_reaches_ip")->field("ip")->where("resid", $v["id"])->select()->toArray();
				if (count($ip) >= 1) {
					$data[$k]["ips"] = true;
				} else {
					$data[$k]["ips"] = false;
				}
				$data[$k]["ipcount"] = count($ip) + 1;
				array_unshift($ip, ["ip" => $data[$k]["in_ip"]]);
				$data[$k]["ip"] = $ip;
				if (!empty($v["root"]) && !empty($v["pwd"])) {
					$data[$k]["ipmijq"] = $v["root"] . "/" . $v["pwd"];
				}
				if ($v["control_mode"] == "ipmi") {
					$data[$k]["button"] = $ipmiButtons;
				} elseif ($v["control_mode"] == "dcim_client") {
					$data[$k]["button"] = $dcimClientButtons;
				} else {
					$data[$k]["button"] = [];
				}
			}
			$apis = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->whereIn("type", ["manual", "zjmf_api"])->where("is_resource", 0)->select()->toArray();
			return jsonrule(["status" => 200, "total" => $total, "data" => $data, "apis" => $apis]);
		} catch (\think\Exception $e) {
			report($e);
		}
	}
	/**
	 * @title 资源配置添加界面
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/addupperpage
	 * @method get
	 * @return data:基础数据@
	 * @data  id:id
	 * @data  name:上游姓名
	 * @data  phone:手机
	 * @data  bz:配置
	 */
	public function addUpperPage(array $controlModes)
	{
		$data = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("id,name,contact_way as phone,des as bz")->where("is_resource", 0)->select()->toArray();
		return jsonrule(["status" => 200, "data" => $data, "control_mode" => $controlModes]);
	}
	/**
	 * @title 资源配置添加
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/addupperpost
	 * @method post
	 * @param .name:in_ip type:string require:1  other: desc:主ip
	 * @param .name:ip type:string require:1  other: desc:ip
	 * @param .name:ipmi type:string require:1  other: desc:ipmi
	 * @param .name:pz type:string require:1  other: desc:配置
	 * @param .name:id type:string require:1  other: desc:上游id
	 * @param .name:root type:string require:1  other: desc:用户名
	 * @param .name:pwd type:string require:1  other: desc:密码
	 * @param .name:total type:float require:1  other: desc:成本
	 * @param .name:paid_time type:int require:1  other: desc:到期时间
	 * @param .name:control_mode type:string require:1  other: desc:控制方式(ipmi,not_support)
	 * @param .name:ipmi_version type:string require:1  other: desc:ipmi版本(1.5,2.0)
	 * @param .name:dcim_client_url type:string require:1  other: desc:DCIM客户端地址(http头加域名)
	 * @param .name:dcim_client_id type:int require:1  other: desc:服务器ID(用户名为IP时可不传)
	 * @param .name:mark type:string require:0  other: desc:备注
	 */
	public function addUpperPost(Request $request, mixed $lang)
	{
		try {
			$params = $request->param();
			$data["in_ip"] = !empty($params["in_ip"]) ? trim($params["in_ip"]) : "";
			if (!checkip($data["in_ip"])) {
				return jsonrule(["status" => 400, "msg" => "主ip地址不合法"]);
			}
			$exist = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("in_ip", $data["in_ip"])->find();
			if (!empty($exist)) {
				return jsons(["status" => 400, "msg" => "主ip地址已存在,不可重复添加"]);
			}
			$data["username"] = !empty($params["username"]) ? trim($params["username"]) : "";
			if (empty($data["username"])) {
				return jsonrule(["status" => 400, "msg" => "用户名不能为空"]);
			}
			$data["password"] = !empty($params["password"]) ? html_entity_decode(trim($params["password"]), ENT_QUOTES) : "";
			if (empty($data["password"])) {
				return jsonrule(["status" => 400, "msg" => "密码不能为空"]);
			}
			$ip = $params["ip"] ?? [];
			$data["pid"] = !empty($params["pid"]) ? trim($params["pid"]) : "";
			if (empty($data["pid"])) {
				return jsonrule(["status" => 400, "msg" => "上游未选择"]);
			}
			$data["control_mode"] = !empty($params["control_mode"]) ? trim($params["control_mode"]) : "";
			if (empty($data["control_mode"])) {
				return jsonrule(["status" => 400, "msg" => "未选择控制方式"]);
			} else {
				if (!in_array($data["control_mode"], ["ipmi", "not_support", "dcim_client"])) {
					return jsonrule(["status" => 400, "msg" => "控制方式有误"]);
				}
			}
			if ($data["control_mode"] == "ipmi") {
				$data["ipmi_version"] = !empty($params["ipmi_version"]) ? trim($params["ipmi_version"]) : "";
				if (empty($data["ipmi_version"])) {
					return jsonrule(["status" => 400, "msg" => "未选择IPMI版本"]);
				} else {
					if (!in_array($data["ipmi_version"], ["1.5", "2.0"])) {
						return jsonrule(["status" => 400, "msg" => "IPMI版本有误"]);
					}
				}
				$data["ipmi"] = !empty($params["ipmi"]) ? trim($params["ipmi"]) : "";
				if (empty($data["ipmi"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI IP不能为空"]);
				} else {
					if (!checkip($data["ipmi"])) {
						return jsonrule(["status" => 400, "msg" => "ip地址不合法"]);
					}
				}
				$data["root"] = !empty($params["root"]) ? trim($params["root"]) : "";
				if (empty($data["root"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI用户名不能为空"]);
				}
				$data["pwd"] = !empty($params["pwd"]) ? html_entity_decode(trim($params["pwd"]), ENT_QUOTES) : "";
				if (empty($data["pwd"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI密码不能为空"]);
				}
			} elseif ($data["control_mode"] == "dcim_client") {
				$data["dcim_client_url"] = !empty($params["dcim_client_url"]) ? trim($params["dcim_client_url"]) : "";
				if (empty($data["dcim_client_url"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端地址不能为空"]);
				}
				if (!checkip($params["root"] ?? "")) {
					$data["dcim_client_id"] = !empty($params["dcim_client_id"]) ? intval($params["dcim_client_id"]) : 0;
					if (empty($data["dcim_client_id"])) {
						return jsonrule(["status" => 400, "msg" => "服务器ID不能为空"]);
					}
				} else {
					$data["dcim_client_id"] = !empty($params["dcim_client_id"]) ? intval($params["dcim_client_id"]) : 0;
				}
				$data["root"] = !empty($params["root"]) ? trim($params["root"]) : "";
				if (empty($data["root"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端用户名不能为空"]);
				}
				$data["pwd"] = !empty($params["pwd"]) ? html_entity_decode(trim($params["pwd"]), ENT_QUOTES) : "";
				if (empty($data["pwd"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端密码不能为空"]);
				}
			}
			$data["pz"] = !empty($params["pz"]) ? trim($params["pz"]) : "";
			// TP5's request filters and typed bindings normalized empty numbers to zero.
			$data["total"] = trim((string) ($params["total"] ?? "")) ?: 0;
			$data["paid_time"] = (int) ($params["paid_time"] ?? 0);
			$data["create_time"] = time();
			$data["mark"] = $params["mark"] ?? "";
			$res = \App\Support\ThinkDbBridge::name("upper_reaches_res")->insertGetId(array_replace($data, ["password" => CredentialCipher::encrypt($data["password"], 'manual')]));
			if ($res) {
				foreach ($ip as $key => $value) {
					$data1["ip"] = $value;
					$data1["resid"] = $res;
					\App\Support\ThinkDbBridge::name("upper_reaches_ip")->insertGetId($data1);
				}
			}
			active_log(sprintf($lang["Ur_admin_addupper"], $res));
			if ($data) {
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "id" => $res]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		} catch (\think\Exception $e) {
			report($e);
		}
	}
	/**
	 * @title 资源配置修改界面
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/editupperpage
	 * @method get
	 * @param .name:id type:string require:0  other: desc:id
	 *
	 */
	public function editUpperPage(Request $request, array $controlModes)
	{
		$params = $request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$data = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("id,name,contact_way as phone,des as bz")->where("is_resource", 0)->select()->toArray();
		$data1 = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->withAttr("password", CredentialCipher::manualPassword(...))->find();
		$data2 = \App\Support\ThinkDbBridge::name("upper_reaches_ip")->field("ip")->where("resid", $id)->select()->toArray();
		return jsonrule(["status" => 200, "data" => $data, "res" => $data1, "ip" => $data2, "control_mode" => $controlModes]);
	}
	/**
	 * @title 资源配置修改
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/editupperpost
	 * @method post
	 * @param .name:in_ip type:string require:1  other: desc:主ip
	 * @param .name:ip type:string require:1  other: desc:ip
	 * @param .name:ipmi type:string require:1  other: desc:ipmi
	 * @param .name:pz type:string require:1  other: desc:配置
	 * @param .name:id type:string require:1  other: desc:上游id
	 * @param .name:root type:string require:1  other: desc:用户名
	 * @param .name:pwd type:string require:1  other: desc:密码
	 * @param .name:total type:float require:1  other: desc:成本
	 * @param .name:paid_time type:int require:1  other: desc:到期时间
	 * @param .name:control_mode type:string require:1  other: desc:控制方式(ipmi,not_support)
	 * @param .name:ipmi_version type:string require:1  other: desc:ipmi版本(1.5,2.0)
	 * @param .name:dcim_client_url type:string require:1  other: desc:DCIM客户端地址(http头加域名)
	 * @param .name:dcim_client_id type:int require:0  other: desc:服务器ID(用户名为IP时可不传)
	 * @param .name:mark type:string require:0  other: desc:备注
	 */
	public function editUpperPost(Request $request, mixed $lang)
	{
		try {
			$params = $request->param();
			$id = !empty($params["id"]) ? trim($params["id"]) : "";
			$res1 = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
			if (empty($res1)) {
				return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
			}
			$data["in_ip"] = !empty($params["in_ip"]) ? trim($params["in_ip"]) : "";
			if (!checkip($data["in_ip"])) {
				return jsonrule(["status" => 400, "msg" => "主ip地址不合法"]);
			}
			$exist = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("in_ip", $data["in_ip"])->where("id", "<>", intval($id))->find();
			if (!empty($exist)) {
				return jsons(["status" => 400, "msg" => "主ip地址已存在,不可重复添加"]);
			}
			$data["username"] = !empty($params["username"]) ? trim($params["username"]) : "";
			if (empty($data["username"])) {
				return jsonrule(["status" => 400, "msg" => "用户名不能为空"]);
			}
			$data["password"] = !empty($params["password"]) ? html_entity_decode(trim($params["password"]), ENT_QUOTES) : "";
			if (empty($data["password"])) {
				return jsonrule(["status" => 400, "msg" => "密码不能为空"]);
			}
			$ip = $params["ip"] ?? [];
			$data["pid"] = !empty($params["pid"]) ? trim($params["pid"]) : "";
			if (empty($data["pid"])) {
				return jsonrule(["status" => 400, "msg" => "上游未选择"]);
			}
			$data["control_mode"] = !empty($params["control_mode"]) ? trim($params["control_mode"]) : "";
			if (empty($data["control_mode"])) {
				return jsonrule(["status" => 400, "msg" => "未选择控制方式"]);
			} else {
				if (!in_array($data["control_mode"], ["ipmi", "not_support", "dcim_client"])) {
					return jsonrule(["status" => 400, "msg" => "控制方式有误"]);
				}
			}
			if ($data["control_mode"] == "ipmi") {
				$data["ipmi_version"] = !empty($params["ipmi_version"]) ? trim($params["ipmi_version"]) : "";
				if (empty($data["ipmi_version"])) {
					return jsonrule(["status" => 400, "msg" => "未选择IPMI版本"]);
				} else {
					if (!in_array($data["ipmi_version"], ["1.5", "2.0"])) {
						return jsonrule(["status" => 400, "msg" => "IPMI版本有误"]);
					}
				}
				$data["ipmi"] = !empty($params["ipmi"]) ? trim($params["ipmi"]) : "";
				if (empty($data["ipmi"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI IP不能为空"]);
				} else {
					if (!checkip($data["ipmi"])) {
						return jsonrule(["status" => 400, "msg" => "ip地址不合法"]);
					}
				}
				$data["root"] = !empty($params["root"]) ? trim($params["root"]) : "";
				if (empty($data["root"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI用户名不能为空"]);
				}
				$data["pwd"] = !empty($params["pwd"]) ? html_entity_decode(trim($params["pwd"]), ENT_QUOTES) : "";
				if (empty($data["pwd"])) {
					return jsonrule(["status" => 400, "msg" => "IPMI密码不能为空"]);
				}
			} elseif ($data["control_mode"] == "dcim_client") {
				$data["dcim_client_url"] = !empty($params["dcim_client_url"]) ? trim($params["dcim_client_url"]) : "";
				if (empty($data["dcim_client_url"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端地址不能为空"]);
				}
				if (!checkip($params["root"] ?? "")) {
					$data["dcim_client_id"] = !empty($params["dcim_client_id"]) ? intval($params["dcim_client_id"]) : 0;
					if (empty($data["dcim_client_id"])) {
						return jsonrule(["status" => 400, "msg" => "服务器ID不能为空"]);
					}
				} else {
					$data["dcim_client_id"] = !empty($params["dcim_client_id"]) ? intval($params["dcim_client_id"]) : 0;
				}
				$data["root"] = !empty($params["root"]) ? trim($params["root"]) : "";
				if (empty($data["root"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端用户名不能为空"]);
				}
				$data["pwd"] = !empty($params["pwd"]) ? html_entity_decode(trim($params["pwd"]), ENT_QUOTES) : "";
				if (empty($data["pwd"])) {
					return jsonrule(["status" => 400, "msg" => "DCIM客户端密码不能为空"]);
				}
			}
			$data["pz"] = !empty($params["pz"]) ? trim($params["pz"]) : "";
			$data["total"] = trim((string) ($params["total"] ?? "")) ?: 0;
			$data["paid_time"] = (int) ($params["paid_time"] ?? 0);
			$data["update_time"] = time();
			$data["mark"] = $params["mark"] ?? "";
			$desc = "";
			if ($res1["in_ip"] != $data["in_ip"]) {
				$desc = "ip由“" . $res1["in_ip"] . "“改为”" . $data["in_ip"] . "”，";
			}
			if ($res1["pid"] != $data["pid"]) {
				$name1 = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $data["pid"])->value("name");
				$name = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $res1["pid"])->value("name");
				$desc = "上游由“" . $name . "“改为”" . $name1 . "”，";
			}
			if ($res1["pz"] != $data["pz"]) {
				$desc = "配置由“" . $res1["pz"] . "“改为”" . $data["pz"] . "”，";
			}
			if (isset($data["root"]) && $res1["root"] != $data["root"]) {
				$desc = "root由“" . $res1["root"] . "“改为”" . $data["root"] . "”，";
			}
			if (isset($data["pwd"]) && $res1["pwd"] != $data["pwd"]) {
				$desc = "密码有修改，";
			}
			if ($res1["total"] != $data["total"]) {
				$desc = "成本由“" . $res1["total"] . "“改为”" . $data["total"] . "”，";
			}
			if ($res1["paid_time"] != $data["paid_time"]) {
				$desc = "到期时间由“" . $res1["paid_time"] . "“改为”" . $data["paid_time"] . "”，";
			}
			if ($res1["control_mode"] != $data["control_mode"]) {
				$desc = "控制方式由“" . $res1["control_mode"] . "“改为”" . $data["control_mode"] . "”，";
			}
			if (isset($data["ipmi"]) && $res1["ipmi"] != $data["ipmi"]) {
				$desc = "IPMI IP由“" . $res1["ipmi"] . "“改为”" . $data["ipmi"] . "”，";
			}
			if (isset($data["ipmi_version"]) && $res1["ipmi_version"] != $data["ipmi_version"]) {
				$desc = "IPMI版本由“" . $res1["ipmi_version"] . "“改为”" . $data["ipmi_version"] . "”，";
			}
			if (isset($data["dcim_client_url"]) && $res1["dcim_client_url"] != $data["dcim_client_url"]) {
				$desc = "DCIM客户端地址由“" . $res1["dcim_client_url"] . "“改为”" . $data["dcim_client_url"] . "”，";
			}
			if (isset($data["dcim_client_id"]) && $res1["dcim_client_id"] != $data["dcim_client_id"]) {
				$desc = "服务器ID由“" . $res1["dcim_client_id"] . "“改为”" . $data["dcim_client_id"] . "”，";
			}
			if ($res1["mark"] != $data["mark"]) {
				$desc = "备注由“" . $res1["mark"] . "“改为”" . $data["mark"] . "”，";
			}
			$res = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(array_replace($data, ["password" => CredentialCipher::encrypt($data["password"], 'manual')]));
			$ips = \App\Support\ThinkDbBridge::name("upper_reaches_ip")->where("resid", $id)->select()->toArray();
			\App\Support\ThinkDbBridge::name("upper_reaches_ip")->where("resid", $id)->delete();
			foreach ($ip as $key => $value) {
				$data1["ip"] = $value;
				$data1["resid"] = $id;
				\App\Support\ThinkDbBridge::name("upper_reaches_ip")->insertGetId($data1);
			}
			if (empty($desc)) {
				$desc .= "没有任何修改";
			}
			active_log(sprintf($lang["Ur_admin_editupper"], $id, $desc));
			if (!empty($res1["hid"])) {
				\App\Support\ThinkDbBridge::name("host")->where("id", $res1["hid"])->update(["dedicatedip" => $data["in_ip"], "assignedips" => implode(",", $ip), "username" => $data["username"], "password" => cmf_encrypt($data["password"])]);
			}
			if ($data) {
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		} catch (\think\Exception $e) {
			report($e);
		}
	}
	/**
	 * @title 资源配置删除
	 * @description 接口说明:
	 * @author lgd
	 * @url /admin/upper/delupper
	 * @method post
	 * @param .name:id type:int require:0  other: desc:id
	 */
	public function delUpper(Request $request, mixed $lang)
	{
		$params = $request->param();
		$id = !empty($params["id"]) ? trim($params["id"]) : "";
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if (!empty($re["hid"])) {
			return jsonrule(["status" => 400, "msg" => "此资源配置关联了用户,不能删除"]);
		}
		$data = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->delete();
		active_log(sprintf($lang["Ur_admin_delupper"], $id));
		if ($data) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
	/**
	 * @title 资源分配
	 * @description 接口说明:资源分配
	 * @author xj
	 * @url /admin/upper/allotupper
	 * @method post
	 * @param .name:id type:int require:0  other: desc:id
	 * @param .name:hid type:int require:0  other: desc:主机id
	 */
	public function allotUpper(Request $request)
	{
		$params = $request->param();
		$id = !empty($params["id"]) ? intval($params["id"]) : 0;
		$hid = !empty($params["hid"]) ? intval($params["hid"]) : 0;
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if (!empty($re["hid"])) {
			$host = \App\Support\ThinkDbBridge::name("host")->where("id", $re["hid"])->find();
			if (!empty($host)) {
				return jsonrule(["status" => 400, "msg" => "此资源配置已经关联了用户,不能再次分配"]);
			} else {
				\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["hid" => 0]);
			}
		}
		$host = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->find();
		if (empty($host)) {
			return jsonrule(["status" => 400, "msg" => "没有此主机"]);
		}
		$products = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->find();
		if ($products["api_type"] != "manual") {
			return jsonrule(["status" => 400, "msg" => "产品类型不是手动资源类型,不可分配"]);
		}
		$password = cmf_encrypt(CredentialCipher::manualPassword($re["password"]));
		\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("hid", $hid)->update(["hid" => 0]);
		$data = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["hid" => $hid]);
		\App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->update(["upper_reaches_id" => $re["pid"]]);
		$ip = \App\Support\ThinkDbBridge::name("upper_reaches_ip")->field("ip")->where("resid", $id)->select()->toArray();
		$ip = array_column($ip, "ip");
		\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->update(["dedicatedip" => $re["in_ip"], "assignedips" => implode(",", $ip), "username" => $re["username"], "password" => $password]);
		active_log(sprintf("分配主机%d到资源配置#%d", $hid, $id));
		if ($data) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
	/**
	 * @title 资源空闲
	 * @description 接口说明:资源空闲
	 * @author xj
	 * @url /admin/upper/emptyupper
	 * @method post
	 * @param .name:id type:int require:0  other: desc:id
	 */
	public function emptyUpper(Request $request)
	{
		$params = $request->param();
		$id = !empty($params["id"]) ? intval($params["id"]) : 0;
		$re = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->find();
		if (empty($re)) {
			return jsonrule(["status" => 400, "msg" => "没有此资源配置"]);
		}
		if (empty($re["hid"])) {
			return jsonrule(["status" => 400, "msg" => "此资源配置未关联主机,无需空闲"]);
		}
		$data = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("id", $id)->update(["hid" => 0]);
		\App\Support\ThinkDbBridge::name("host")->where("id", $re["hid"])->update(["dedicatedip" => "", "assignedips" => "", "username" => "", "password" => ""]);
		active_log(sprintf("空闲资源配置#%d,主机%d", $id, $re["hid"]));
		if ($data) {
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
	}
}
