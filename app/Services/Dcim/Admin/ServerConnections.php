<?php

namespace App\Services\Dcim\Admin;

use App\Services\Servers\ServerPassword;

final class ServerConnections
{
	private const CERTIFICATION_DEFAULTS = ["traffic" => 0, "kvm" => 0, "ikvm" => 0, "bmc" => 0, "reinstall" => 0, "reboot" => 0, "on" => 0, "off" => 0, "novnc" => 0, "rescue" => 0, "crack_pass" => 0, "enable_ip_custom" => 0];

	/**
	 * @time 2020-05-13
	 * @title 添加服务器
	 * @description 添加服务器
	 * @url /admin/dcim/server
	 * @method  POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:name type:string require:1 desc:名称
	 * @param  .name:hostname type:string require:1 desc:地址(IP或者域名)
	 * @param  .name:username type:string require:0 desc:用户名
	 * @param  .name:password type:string require:0 desc:密码
	 * @param  .name:port type:string require:0 desc:端口
	 * @param  .name:secure type:int require:0 desc:是否https(0不是1是) default:0
	 * @param  .name:disabled type:int require:0 desc:是否启用(0启用1禁用) default:1
	 * @param  .name:user_prefix type:string require:0 desc:财务标识
	 */
	public function addServer($messages)
	{
		$params = input("post.");
		$validate = new \app\admin\validate\DcimServerValidate();
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		$password = ServerPassword::encrypt(ServerPassword::fromDcimInput($params["password"] ?? ""));
		if ($password === null) {
			return jsonrule(["status" => 406, "msg" => ServerPassword::INVALID]);
		}
		$insert = ["name" => $params["name"], "hostname" => $params["hostname"] ?? "", "username" => $params["username"] ?? "", "password" => $password, "port" => $params["port"] ?? 0, "secure" => $params["secure"] ?? 0, "disabled" => $params["disabled"] ?? 0, "server_type" => "dcim"];
		if (!empty($params["user_prefix"])) {
			$insert["accesshash"] = "user_prefix:" . $params["user_prefix"];
		} else {
			$insert["accesshash"] = "";
		}
		$auth = ["traffic" => "off", "kvm" => "off", "ikvm" => "off", "bmc" => "on", "reinstall" => "off", "reboot" => "off", "on" => "off", "off" => "off", "novnc" => "off", "rescue" => "off", "crack_pass" => "off", "enable_ip_custom" => "off"];
		$is_certifi = self::CERTIFICATION_DEFAULTS;
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$group = \App\Support\ThinkDbBridge::name("server_groups")->insertGetId(["name" => $params["name"], "system_type" => "dcim"]);
			$insert["gid"] = $group;
			$id = \App\Support\ThinkDbBridge::name("servers")->insertGetId($insert);
			if (empty($id)) {
				throw new \Exception("error");
			}
			\App\Support\ThinkDbBridge::name("dcim_servers")->insert(["serverid" => $id, "auth" => json_encode($auth), "area" => "", "bill_type" => "month", "flow_remind" => "", "is_certifi" => json_encode($is_certifi)]);
			\App\Support\ThinkDbBridge::commit();
			active_log(sprintf($messages["Dcim_admin_addServer"], $id));
			$result["status"] = 200;
			$result["msg"] = lang("ADD SUCCESS");
			$dcim = new \app\common\logic\Dcim($id);
			$dcim->is_admin = true;
			$dcim->createApi($insert["hostname"]);
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			$result["status"] = 406;
			$result["msg"] = $e->getMessage();
		}
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 修改服务器
	 * @description 修改服务器
	 * @url /admin/dcim/server
	 * @method  PUT
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:int require:1 desc:服务器ID
	 * @param  .name:name type:string require:1 desc:名称
	 * @param  .name:hostname type:string require:1 desc:地址(IP或者域名)
	 * @param  .name:username type:string require:0 desc:用户名
	 * @param  .name:password type:string require:0 desc:密码
	 * @param  .name:port type:string require:0 desc:端口
	 * @param  .name:secure type:int require:0 desc:是否https(0不是1是) default:0
	 * @param  .name:disabled type:int require:0 desc:是否启用(0启用1禁用) default:1
	 * @param  .name:reinstall_times type:int require:0 desc:重装次数 default:0
	 * @param  .name:buy_times type:int require:0 desc:启用购买重装 default:0
	 * @param  .name:reinstall_price type:float require:0 desc:重装价格 default:0
	 * @param  .name:bill_type type:string require:0 desc:流量计费方式(month自然月last_30days订购日至下月)
	 * @param  .name:percent type:array require:0 desc:流量提醒比例(单个比例范围1-100)
	 * @param  .name:tid type:array require:0 desc:流量提醒邮件模板
	 * @param  .name:traffic type:string require:0 desc:流量图(on开启off关闭)
	 * @param  .name:kvm type:string require:0 desc:kvm(on开启off关闭)
	 * @param  .name:ikvm type:string require:0 desc:ikvm(on开启off关闭)
	 * @param  .name:bmc type:string require:0 desc:重置BMC(on开启off关闭)
	 * @param  .name:reinstall type:string require:0 desc:重装系统(on开启off关闭)
	 * @param  .name:reboot type:string require:0 desc:重启(on开启off关闭)
	 * @param  .name:on type:string require:0 desc:开机(on开启off关闭)
	 * @param  .name:off type:string require:0 desc:关机(on开启off关闭)
	 * @param  .name:novnc type:string require:0 desc:novnc(on开启off关闭)
	 * @param  .name:rescue type:string require:0 desc:救援系统(on开启off关闭)
	 * @param  .name:crack_pass type:string require:0 desc:重置密码(on开启off关闭)
	 * @param  .name:enable_ip_custom type:string require:0 desc:是否启用IP自定义字段(on开启off关闭)
	 * @param  .name:area type:array require:0 desc:对应区域名称
	 * @param  .name:ip_customid type:int require:0 desc:IP自定义字段ID
	 * @param  .name:is_certifi[操作] type:array require:0 desc:是否实名,1是,0否,详情返回的is_certifi里的操作
	 * @param  .name:user_prefix type:string require:0 desc:财务标识
	 */
	public function editServer($messages)
	{
		$params = input("post.");
		$id = $params["id"] ?? 0;
		$server_info = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("a.id,a.gid,a.name,a.hostname,a.username,a.password,a.port,a.secure,a.disabled,b.reinstall_times,b.buy_times,b.reinstall_price,b.auth,b.bill_type,b.area,b.is_certifi,b.flow_remind")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.server_type", "dcim")->where("a.id", $id)->find();
		if (empty($server_info)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$validate = new \app\admin\validate\DcimServerValidate();
		$validate_result = $validate->check($params);
		if (!$validate_result) {
			return jsonrule(["status" => 406, "msg" => $validate->getError()]);
		}
		$update_server = ["name" => $params["name"], "hostname" => $params["hostname"] ?? ""];
		$dec = "";
		if ($params["name"] != $server_info["name"]) {
			$dec .= "名称由“" . $server_info["name"] . "”改为“" . $params["name"] . "”，";
		}
		if ($params["hostname"] != $server_info["hostname"]) {
			$dec .= "主机名由“" . $server_info["hostname"] . "”改为“" . $params["hostname"] . "”，";
		}
		if (isset($params["username"])) {
			$update_server["username"] = $params["username"] ?? "";
		}
		if (isset($params["username"]) && $params["username"] != $server_info["username"]) {
			$dec .= "用户名由“" . $server_info["username"] . "”改为“" . $params["username"] . "”，";
		}
		if (isset($params["password"])) {
			$password = ServerPassword::fromDcimInput($params["password"]);
			$update_server["password"] = ServerPassword::encrypt($password);
			if ($update_server["password"] === null) {
				return jsonrule(["status" => 406, "msg" => ServerPassword::INVALID]);
			}

			if ($password !== ServerPassword::decode($server_info["password"])) {
				$dec .= "密码有修改，";
			}
		}
		if (isset($params["port"])) {
			$update_server["port"] = $params["port"] ?? 0;
		}
		if (isset($params["port"]) && $params["port"] != $server_info["port"]) {
			$dec .= "端口由“" . $server_info["port"] . "”改为“" . $params["port"] . "”，";
		}
		if (isset($params["secure"])) {
			$update_server["secure"] = $params["secure"] ?? 0;
		}
		if (isset($params["secure"]) && $params["secure"] != $server_info["secure"]) {
			if ($params["secure"] == 1) {
				$dec .= "使用SSL连接模式“关闭”改为“开启”，";
			} else {
				$dec .= "使用SSL连接模式“开启”改为“关闭”，";
			}
		}
		if (isset($params["disabled"])) {
			$update_server["disabled"] = $params["disabled"] ?? 0;
		}
		if (isset($params["disabled"]) && $params["disabled"] != $server_info["disabled"]) {
			if ($params["disabled"] == 1) {
				$dec .= "由“禁用”改为“启用”，";
			} else {
				$dec .= "由“启用”改为“禁用”，";
			}
		}
		$auth = json_decode($server_info["auth"] ?? "", true);
		$auth = is_array($auth) ? $auth : [];
		foreach ($auth as $k => $v) {
			if (isset($params[$k]) && $k != "enable_ip_custom") {
				$auth[$k] = $params[$k];
			}
		}
		$close_ip_custom = false;
		if (in_array($params["enable_ip_custom"] ?? "", ["on", "off"], true)) {
			if (($auth["enable_ip_custom"] ?? "off") == "on" && $params["enable_ip_custom"] == "off") {
				$close_ip_custom = true;
			}
			$auth["enable_ip_custom"] = $params["enable_ip_custom"];
		}
		$update_dcim_server = [];
		$update_dcim_server["auth"] = json_encode($auth);
		$update_dcim_server["is_certifi"] = isset($params["is_certifi"]) ? json_encode($params["is_certifi"]) : ($server_info["is_certifi"] ?? "");
		if (isset($params["reinstall_times"])) {
			$update_dcim_server["reinstall_times"] = $params["reinstall_times"];
		}
		if (isset($params["reinstall_times"]) && $params["reinstall_times"] != $server_info["reinstall_times"]) {
			$dec .= "每周重装次数由“" . $server_info["reinstall_times"] . "”改为“" . $params["reinstall_times"] . "”，";
		}
		if (isset($params["buy_times"])) {
			$update_dcim_server["buy_times"] = $params["buy_times"];
		}
		if (isset($params["buy_times"]) && $params["buy_times"] != $server_info["buy_times"]) {
			if ($params["buy_times"] == 0) {
				$dec .= "付费重装“启用”改为“禁用”，";
			} else {
				$dec .= "付费重装“禁用”改为“启用”，";
			}
		}
		if (isset($params["reinstall_price"])) {
			$update_dcim_server["reinstall_price"] = $params["reinstall_price"];
		}
		if (isset($params["reinstall_price"]) && $params["reinstall_price"] != $server_info["reinstall_price"]) {
			$dec .= "重装单次价格由“" . $server_info["reinstall_price"] . "”改为“" . $params["reinstall_price"] . "”，";
		}
		if (isset($params["bill_type"])) {
			$update_dcim_server["bill_type"] = $params["bill_type"];
		}
		if (isset($params["bill_type"]) && $params["bill_type"] != $server_info["bill_type"]) {
			$dec .= "流量计费方式由“" . $server_info["bill_type"] . "”改为“" . $params["bill_type"] . "”，";
		}
		if (isset($params["percent"]) && isset($params["tid"])) {
			if (count($params["percent"]) != count($params["tid"])) {
				$result["status"] = 400;
				$result["msg"] = "流量提醒设置错误";
				return jsonrule($result);
			}
			$update_dcim_server["flow_remind"] = [];
			foreach ($params["percent"] as $k => $v) {
				if (is_numeric($v) && ($v > 100 || $v <= 0)) {
					$result["status"] = 400;
					$result["msg"] = "比例只能是1-100";
					return jsonrule($result);
				}
				$update_dcim_server["flow_remind"][] = ["percent" => $v, "tid" => $params["tid"][$k]];
			}
			$update_dcim_server["flow_remind"] = json_encode($update_dcim_server["flow_remind"]);
			if ($update_dcim_server["flow_remind"] != $server_info["flow_remind"]) {
				$dec .= "流量提醒设置由“" . $server_info["flow_remind"] . "”改为“" . $update_dcim_server["flow_remind"] . "”，";
			}
		}
		if (isset($params["ip_customid"])) {
			$update_dcim_server["ip_customid"] = \intval($params["ip_customid"]);
		}
		if ($close_ip_custom) {
			$change_host = \App\Support\ThinkDbBridge::name("host")->field("id,dedicatedip,assignedips")->where("serverid", $id)->select()->toArray();
		}
		if (!empty($params["user_prefix"])) {
			$update_server["accesshash"] = "user_prefix:" . $params["user_prefix"];
		} else {
			$update_server["accesshash"] = "";
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("server_groups")->where("id", $server_info["gid"])->update(["name" => $params["name"]]);
			\App\Support\ThinkDbBridge::name("servers")->where("id", $id)->update($update_server);
			\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update($update_dcim_server);
			if (!empty($change_host)) {
				foreach ($change_host as $v) {
					if (empty($v["assignedips"])) {
						continue;
					}
					$v["assignedips"] = explode(",", $v["assignedips"]);
					foreach ($v["assignedips"] as $kk => $vv) {
						if ($vv == $v["dedicatedip"]) {
							unset($v["assignedips"][$kk]);
							continue;
						}
						if (strpos($vv, "(") === false) {
							continue;
						}
						$vv = explode("(", $vv);
						if (strpos($vv[0], "/") !== false) {
							continue;
						}
						$v["assignedips"][$kk] = $vv[0];
					}
					$v["assignedips"] = empty($v["assignedips"]) ? "" : implode(",", $v["assignedips"]);
					\App\Support\ThinkDbBridge::name("host")->where("id", $v["id"])->update(["assignedips" => $v["assignedips"]]);
				}
			}
			\App\Support\ThinkDbBridge::commit();
			active_log(sprintf($messages["Dcim_admin_editServer"], $id, $dec ?: "没有任何修改"));
			$result["status"] = 200;
			$result["msg"] = lang("UPDATE SUCCESS");
			$dcim = new \app\common\logic\Dcim($id);
			$dcim->is_admin = true;
			$dcim->createApi($update_server["hostname"]);
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			$result["status"] = 400;
			$result["msg"] = lang("UPDATE FAIL");
		}
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 服务器详情
	 * @description 服务器详情
	 * @url /admin/dcim/server/:id
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:服务器ID
	 * @return  id:服务器ID
	 * @return  name:名称
	 * @return  hostname:服务器地址
	 * @return  username:用户名
	 * @return  password:密码
	 * @return  port:端口
	 * @return  secure:是否https(0不是1是)
	 * @return  disabled:是否禁用(0启用1禁用)
	 * @return  reinstall_times:重装次数限制
	 * @return  buy_times:超出次数是否可以购买次数
	 * @return  reinstall_price:重装次数价格
	 * @return  traffic:流量图(on开启off关闭)
	 * @return  kvm:kvm(on开启off关闭)
	 * @return  ikvm:ikvm(on开启off关闭)
	 * @return  bmc:重置bmc(on开启off关闭)
	 * @return  reinstall:重装系统(on开启off关闭)
	 * @return  reboot:重启(on开启off关闭)
	 * @return  on:开机(on开启off关闭)
	 * @return  off:关机(on开启off关闭)
	 * @return  novnc:novnc(on开启off关闭)
	 * @return  rescue:救援系统(on开启off关闭)
	 * @return  crack_pass:重置密码(on开启off关闭)
	 * @return  enable_ip_custom:是否启用自定义IP(on开启off关闭)
	 * @return  area:区域@
	 * @area  id:区域ID
	 * @area  area:区域代码
	 * @area  name:区域名称
	 * @return  bill_type:流量计费方式(month自然月last_30days订购日至下月)
	 * @return  flow_remind:流量提醒设置@
	 * flow_remind  percent:比例
	 * flow_remind  tid:邮件模板ID
	 * @return  email_template:邮件模板@
	 * email_template  id:邮件模板ID
	 * email_template  name:邮件模板名称
	 * @return  ip_customid:IP自定义字段ID
	 * @return  is_certifi:操作实名认证情况(array)
	 * @return  user_prefix:财务标识
	 */
	public function serverDetail($id)
	{
		$data = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("a.id,a.name,a.hostname,a.username,a.password,a.port,a.secure,a.disabled,a.accesshash,b.reinstall_times,b.buy_times,b.reinstall_price,b.auth,b.area,b.bill_type,b.flow_remind,b.ip_customid,b.is_certifi")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.server_type", "dcim")->where("a.id", $id)->find();
		if (empty($data)) {
			return jsonrule(["status" => "error", "msg" => lang("ID_ERROR")]);
		}
		$data["password"] = ServerPassword::decode($data["password"]);
		$data["area"] = json_decode($data["area"], true) ?: [];
		$data["flow_remind"] = json_decode($data["flow_remind"], true) ?: [];
		$data["bill_type"] = $data["bill_type"] ?: "month";
		$auth = json_decode($data["auth"], true);
		unset($data["auth"]);
		$data = array_merge($data, $auth);
		$data["is_certifi"] = json_decode($data["is_certifi"], true) ?: self::CERTIFICATION_DEFAULTS;
		if (!isset($data["enable_ip_custom"])) {
			$data["enable_ip_custom"] = "off";
		}
		$data["ip_customid"] = $data["ip_customid"] ?: "";
		$accesshash = $data["accesshash"];
		unset($data["accesshash"]);
		if (!empty($accesshash)) {
			$accesshash = explode(":", trim($accesshash));
			unset($accesshash[0]);
			$data["user_prefix"] = trim(implode("", $accesshash));
		} else {
			$data["user_prefix"] = "";
		}
		$language = configuration("language");
		$config = config("language.list");
		$result["status"] = 200;
		$result["data"] = $data;
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-14
	 * @title 删除服务器
	 * @description 删除服务器
	 * @url /admin/dcim/server
	 * @method  DELETE
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:服务器ID
	 */
	public function delServer($messages)
	{
		$id = input("post.id", 0, "intval");
		$server = \App\Support\ThinkDbBridge::name("host")->where("serverid", $id)->find();
		$server_group = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("servers b", "a.serverid = b.id")->leftJoin("server_groups c", "c.id = b.gid")->where("c.system_type", "dcim")->where("b.id", $id)->find();
		if (!empty($server) || !empty($server_group)) {
			return jsonrule(["status" => 400, "msg" => lang("SERVER_USING")]);
		} else {
			$info = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "dcim")->where("id", $id)->find();
			if (empty($info)) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$product = \App\Support\ThinkDbBridge::name("products")->where("server_group", $info["gid"])->find();
			if (!empty($product)) {
				return jsonrule(["status" => 400, "msg" => lang("SERVER_USING")]);
			}
			\App\Support\ThinkDbBridge::startTrans();
			try {
				\App\Support\ThinkDbBridge::name("servers")->where("id", $id)->where("server_type", "dcim")->delete();
				\App\Support\ThinkDbBridge::name("server_groups")->where("id", $info["gid"])->where("system_type", "dcim")->delete();
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->delete();
				\App\Support\ThinkDbBridge::commit();
				active_log(sprintf($messages["Dcim_admin_delServer"], $id));
				$result["status"] = 200;
				$result["msg"] = lang("DELETE SUCCESS");
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				$result["status"] = 400;
				$result["msg"] = lang("DELETE FAIL");
			}
			return jsonrule($result);
		}
	}

	/**
	 * @time 2020-05-14
	 * @title 服务器列表
	 * @description 服务器列表
	 * @url /admin/dcim/server
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:orderby type:string require:0 desc:排序(id,name,hostname,server_num,api_status) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param   .name:search type:string require:0 desc:搜索
	 * @return  list:列表数据@
	 * @list  id:服务器ID
	 * @list  name:服务器名称
	 * @list  hostname:服务器地址
	 * @list  server_num:服务器数量
	 * @list  api_status:连接状态
	 * @list  removable:是否可以删除
	 */
	public function serverList(array $query)
	{
		$page = (int) ($query["page"] ?? 1);
		$limit = (int) ($query["limit"] ?? 10);
		$orderby = $query["orderby"] ?? "id";
		$sort = $query["sort"] ?? "asc";
		$search = $query["search"] ?? "";
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if (!in_array($orderby, ["id", "name", "hostname", "server_num", "api_status"])) {
			$orderby = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$count = \App\Support\ThinkDbBridge::name("servers")->alias("a")->where(function (\think\db\Query $q) use($search) {
			if ($search !== "") {
				$q->where("a.name", "like", "%{$search}%")->whereOr("a.hostname", "like", "%{$search}%");
			}
		})->where("a.server_type", "dcim")->count();
		$data = \App\Support\ThinkDbBridge::name("servers")->alias("a")->fieldRaw("a.id,a.name,a.hostname,count(DISTINCT b.id) server_num,c.api_status,count(DISTINCT d.id) product_num")->leftJoin("host b", "b.serverid=a.id AND (b.domainstatus=\"Active\" OR b.domainstatus=\"Suspended\")")->leftJoin("dcim_servers c", "c.serverid=a.id")->leftJoin("products d", "a.gid=d.server_group")->where(function (\think\db\Query $q) use($search) {
			if ($search !== "") {
				$q->where("a.name", "like", "%{$search}%")->whereOr("a.hostname", "like", "%{$search}%");
			}
		})->where("a.server_type", "dcim")->group("a.id")->order($orderby, $sort)->page($page)->limit($limit)->select()->toArray();
		$max_page = ceil($count / $limit);
		foreach ($data as $k => $v) {
			if ($v["server_num"] == 0 && $v["product_num"] == 0) {
				$data[$k]["removable"] = true;
			} else {
				$data[$k]["removable"] = false;
			}
		}
		$result["status"] = 200;
		$result["data"]["page"] = $page;
		$result["data"]["limit"] = $limit;
		$result["data"]["sum"] = $count;
		$result["data"]["max_page"] = $max_page;
		$result["data"]["orderby"] = $orderby;
		$result["data"]["sort"] = $sort;
		$result["data"]["list"] = $data;
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 获取服务器状态
	 * @description 获取服务器状态
	 * @url /admin/dcim/server/:id/status
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:服务器ID
	 * @return  server_status:服务器状态(1连接测试成功,0失败)
	 */
	public function refreshServerStatus($id)
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("id", $id)->where("server_type", "dcim")->find();
		if (empty($server_info)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$link_status = $dcim->init($server_info)->testLink();
		if (!empty($dcim->curl_error) || !empty($dcim->link_error_msg)) {
			\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 0]);
			$result["status"] = 200;
			if (!empty($dcim->curl_error)) {
				$result["msg"] = "连接失败curl错误：" . $dcim->curl_error;
			} else {
				$result["msg"] = $dcim->link_error_msg;
			}
			$result["server_status"] = 0;
		} else {
			$check_api = $dcim->checkApi($server_info["hostname"]);
			if ($check_api["status"] == 200) {
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 1]);
				$result["status"] = 200;
				$result["server_status"] = 1;
			} else {
				$create_api = $dcim->createApi($server_info["hostname"], false);
				if ($create_api["status"] == 200) {
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 1]);
					$result["status"] = 200;
					$result["server_status"] = 1;
				} else {
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 0]);
					$result["status"] = 200;
					$result["server_status"] = 0;
					$result["msg"] = "财务系统连接DCIM成功,但同步API未成功创建";
				}
			}
		}
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-14
	 * @title 刷新所有服务器状态
	 * @description 刷新所有服务器状态
	 * @url /admin/dcim/server/status
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @return  0:列表数据@
	 * @0  id:服务器ID
	 * @0  status:服务器状态(0连接失败1连接成功)
	 * @0  msg:连接描述
	 */
	public function refreshAllServerStatus()
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port")->where("server_type", "dcim")->select()->toArray();
		if (empty($server_info)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$data = [];
		foreach ($server_info as $v) {
			$protocol = $v["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $v["hostname"];
			if (!empty($v["port"])) {
				$url .= ":" . $v["port"];
			}
			$data[$v["id"]] = ["url" => $url . "/index.php?m=api&a=getHouse", "data" => ["username" => $v["username"], "password" => ServerPassword::decode($v["password"]) ?? ""]];
		}
		$res = batch_curl_post($data, 3);
		$result["data"] = [];
		foreach ($res as $k => $v) {
			$one["id"] = $k;
			if (($v["http_code"] ?? 0) != 200) {
				$one["status"] = 0;
				$one["msg"] = $v["msg"] ?? "";
			} else {
				$one["status"] = 1;
				$one["msg"] = "";
			}
			$result["data"][] = $one;
		}
		$result["status"] = 200;
		return jsonrule($result);
	}
}
