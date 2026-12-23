<?php

namespace App\Http\Controllers\Admin;

use App\Services\Servers\Admin\ServerGroups;
use App\Services\Servers\ServerAccessHash;
use App\Services\Servers\ServerPassword;

/**
 * @title 后台服务器配置
 * @description 接口说明
 */
class ConfigServersController extends AdminBaseController
{
	const MODE = ServerGroups::MODE;
	protected $imagesave;
	private $imageaddress;
	public function initialize()
	{
		parent::initialize();
		$this->imagesave = config("servers");
		$this->imageaddress = config("servers");
	}
	/**
	 * @title 服务器列表
	 * @description 接口说明:服务器列表
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:gid type:int require:0 default:null other: desc:组id
	 * @return .data:服务器列表
	 * @return .data.group_id:服务器组ID
	 * @return .data.gname:服务器组名称
	 * @return .data.type:接口类型
	 * @return .data.server_id:服务器ID
	 * @return .data.server_name:服务器名称
	 * @return .data.disabled:1禁用，0使用(默认)
	 * @return .data.link_status:连接状态(1成功0失败)
	 * @author wyh
	 * @url /admin/servers_list
	 * @method GET
	 */
	public function serverList()
	{
		$data = $this->request->param();
		$servers = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal");
		if (!empty($data["gid"])) {
			$servers->where("gid", $data["gid"]);
		}
		if (!empty($data["search"])) {
			$search = $data["search"];
			$servers->where(function (\think\db\Query $q) use($search) {
				$q->where("name", "like", "%{$search}%")->whereOr("hostname", "like", "%{$search}%");
			});
		}
		$count = $servers->count();
		$servers = $servers->order("id", "desc")->page(max(1, $data["page"] ?? 1), min(50, max(1, $data["limit"] ?? config("limit"))))->select()->toArray();
		$provision = (new \app\common\logic\Provision())->getModules();
		if (!empty($provision)) {
			$provision = array_column($provision, "name", "value");
		}
		$server_groups = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")->select()->toArray();
		if (!empty($server_groups)) {
			$server_groups = array_column($server_groups, "name", "id");
		}
		$counts = $servers === [] ? [] : \Illuminate\Support\Facades\DB::table('host')->whereIn('serverid', array_column($servers, 'id'))
			->select('serverid')->selectRaw('COUNT(*) AS used')->groupBy('serverid')->pluck('used', 'serverid')->all();
		$servers = array_map(function ($v) use($server_groups, $provision, $counts) {
			unset($v["password"], $v["accesshash"]);
			$v["gname"] = $server_groups[$v["gid"]] ?? "";
			$v["type"] = $provision[$v["type"]] ?? "";
			$v["open_num"] = ($counts[$v['id']] ?? 0) . "/" . $v["max_accounts"];
			return $v;
		}, $servers);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $servers, "count" => $count]);
	}
	/**
	 * @title 添加服务器页面
	 * @description 接口说明:添加服务器
	 * @return .data.modules:接口类型
	 * @return .data.groups:接口组
	 * @return .data.groups.id:
	 * @return .data.groups.name:服务器名称
	 * @return .data.groups.type:模块名称
	 * @return .data.groups.meta:模块原数据@
	 * @meta  DefaultNonSSLPort:非安全连接默认端口
	 * @meta  DefaultSSLPort:安全连接默认端口
	 * @author wyh
	 * @url /admin/servers_add
	 * @method GET
	 */
	public function addServers()
	{
		$provision = new \app\common\logic\Provision();
		$groups = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")
			->field("id,name,type")->order("id", "asc")->select()->toArray();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["modules" => $provision->getModules(), "groups" => $groups]]);
	}
	/**
	 * @title 获取模块对应服务器组
	 * @description 接口说明:获取模块对应服务器组
	 * @param .name:modules type:string require:1 default:'' other: desc:服务器模块名称
	 * @return .data.groups:服务器组
	 * @author xue
	 * @url /admin/get_modules_group
	 * @method POST
	 */
	public function getModulesGroup()
	{
		$params = $this->request->only(["modules"]);
		if (!isset($params["modules"])) {
			return jsonrule(["status" => 400, "msg" => "请选择模块"]);
		}
		$gid = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->where("type", $params["modules"])->column("gid");
		$groups = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")->select()->toArray();
		$modules = array_filter($groups, function ($v) use($gid) {
			if (in_array($v["id"], $gid)) {
				return true;
			}
			$is_null = \App\Support\ThinkDbBridge::name("servers")->where("gid", $v["id"])->find();
			if (empty($is_null)) {
				return true;
			}
			return false;
		});
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["groups" => $modules]]);
	}
	/**
	* @title 添加服务器提交
	* @description 接口说明:添加服务器提交
	* @author wyh
	* @url /admin/servers_add_post
	* @method POST
	* @param .name:name type:int require:0 default:1 other: desc:名称
	* @param .name:type type:string require:1 default:'' other: desc:接口类型
	* @param .name:ip_address type:int require:0 default:1 other: desc:ip地址
	* @param .name:assigned_ips type:int require:0 default:1 other: desc:其他IP地址
	* @param .name:hostname type:int require:0 default:1 other: desc:主机名
	* @param .name:gid type:int require:0 default:1 other: desc:服务器组ID（下拉框）单选
	@param .name:monthly_cost type:int require:0 default:1 other: desc:每月成本
	* @param .name:noc type:img require:0 default:1 other: desc:数据中心(图片上传)
	* @param .name:status_address type:int require:0 default:1 other: desc:服务器状态地址
	@param .name:max_accounts type:int require:0 default:1 other: desc:最大账号数量（默认为200）
	* @param .name:username type:int require:0 default:1 other: desc:用户名
	* @param .name:password type:int require:0 default:1 other: desc:密码
	* @param .name:accesshash type:int require:0 default:1 other: desc:访问散列值
	@param .name:secure type:int require:0 default:1 other: desc:安全，1选中复选框使用（默认选中） SSL 连接模式;0不选中
	@param .name:port type:int require:0 default:1 other: desc:访问端口(默认80)
	  @param .name:active type:int require:0 default:1 other: desc:1.当前模块类型激活的服务器(或默认服务器),0非默认
	* @param .name:disabled type:int require:0 default:1 other: desc:1勾选禁用，0使用(默认)(单选框)
	*/
	public function addServersPost()
	{
		if ($this->request->isPost()) {
			$params = $this->request->only(["name", "ip_address", "assigned_ips", "hostname", "noc", "status_address", "username", "password", "accesshash", "secure", "port", "disabled", "type", "max_accounts", "gid"]);
			$module = $params["type"] ?? "";
			if ($module === "") {
				return jsonrule(["status" => 400, "msg" => "请选择模块"]);
			}
			if (file_exists(WEB_ROOT . "plugins/servers/" . $module . "/" . $module . ".php")) {
				require_once WEB_ROOT . "plugins/servers/" . $module . "/" . $module . ".php";
			}
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = serverModuleIdcsmartauthorize($module);
				if ($res["status"] != 200) {
					$result["status"] = "error";
					$result["msg"] = "模块未授权";
					return jsonrule($result);
				}
			}
			if (\App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->where("name", trim((string) ($params["name"] ?? "")))->find()) {
				return jsonrule(["status" => 400, "msg" => lang("该接口已存在")]);
			}
			if (!empty($params["gid"])) {
				$modules_type = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->where("gid", $params["gid"])->column("type");
				$modules_type[] = $params["type"];
				if (count(array_unique($modules_type)) != 1) {
					return jsonrule(["status" => 400, "msg" => lang("同一个接口分组下的接口，服务器模块类型应保持一致！")]);
				}
			}
			$validate = new \app\admin\validate\ConfigServersValidate();
			if (!$validate->scene("create_servers")->check($params)) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			if (!empty($params["gid"])) {
				$group = \App\Support\ThinkDbBridge::name("server_groups")->where("id", $params["gid"])->where("system_type", "normal")->find();
				if (!$group) {
					return jsonrule(["status" => 400, "msg" => lang("服务器组不存在")]);
				}
			}
			$params["password"] = ServerPassword::encrypt($params["password"] ?? "");
			if ($params["password"] === null) {
				return jsonrule(["status" => 400, "msg" => ServerPassword::INVALID]);
			}
			$data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $params);
			$data["accesshash"] = ServerAccessHash::encrypt($data["accesshash"] ?? "");
			if ($data["accesshash"] === null) {
				return jsonrule(["status" => 400, "msg" => ServerAccessHash::INVALID]);
			}
			$serverid = \App\Support\ThinkDbBridge::name("servers")->insertGetId($data);
			if ($serverid) {
				active_log(sprintf($this->lang["Configserver_admin_addServersPost"], $serverid));
				return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
			}
			return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 编辑服务器页面
	 * @description 接口说明:编辑服务器页面
	 * @author wyh
	 * @url /admin/edit_servers/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:服务器ID
	 * @param .name:noc_address type:int require:1 default:1 other: desc:图片地址
	 */
	public function editServers()
	{
		$provision = new \app\common\logic\Provision();
		$params = $this->request->param();
		$serverid = intval($params["id"] ?? 0);
		$server = \App\Support\ThinkDbBridge::name("servers")->where("id", $serverid)->find();
		if (!$server) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		unset($server["password"], $server["accesshash"]);
		$server["noc"] = isset($server["noc"][0]) ? base64EncodeImage(config("servers") . $server["noc"]) : "";
		$server = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $server);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "groups" => [], "modules" => $provision->getModules(), "server" => $server]);
	}
	/**
	* @title 编辑服务器提交
	* @description 接口说明:编辑服务器提交
	* @author wyh
	* @url /admin/edit_servers_post
	* @method POST
	* @param .name:id type:int require:1 default:1 other: desc:服务器ID
	* @param .name:name type:string require:0 default:1 other: desc:服务器名称
	* @param .name:ip_address type:string require:0 default:1 other: desc:服务器地址
	* @param .name:gid type:string require:0 default:1 other: desc:服务器组ID
	* @param .name:assigned_ips type:string require:0 default:1 other: desc:其他地址
	    @param .name:monthly_cost type:decimal(10,2) require:0 default:1 other: desc:每月成本
	* @param .name:noc type:img require:0 default:1 other: desc:数据中心(图片上传)
	@param .name:max_accounts type:int require:1 default:200 other: desc:最大账号数量，默认200
	* @param .name:status_address type:int require:0 default:1 other: desc:状态地址
	   @param .name:type type:string require:0 default:1 other: desc:模块类型
	* @param .name:username type:string require:0 default:1 other: desc:用户名
	* @param .name:password type:string require:0 default:1 other: desc:密码
	* @param .name:accesshash type:string require:0 default:1 other: desc:访问散列值
	* @param .name:secure type:string require:0 default:1 other: desc:安全，1:选中复选框使用 SSL 连接模式
	* @param .name:port type:int require:0 default:1 other: desc:端口
	* @param .name:disabled type:tinyint require:1 default:1 other: desc:是否显示，1默认显示，0不显示(单选框)
	*/
	public function editServersPost()
	{
		if ($this->request->isPost()) {
			$params = $this->request->only(["id", "name", "ip_address", "assigned_ips", "hostname", "gid", "noc", "status_address", "username", "password", "accesshash", "secure", "port", "disabled", "type", "max_accounts"]);
			$module = $params["type"] ?? "";
			if ($module === "") {
				return jsonrule(["status" => 400, "msg" => "请选择模块"]);
			}
			if (file_exists(WEB_ROOT . "plugins/servers/" . $module . "/" . $module . ".php")) {
				require_once WEB_ROOT . "plugins/servers/" . $module . "/" . $module . ".php";
			}
			if (function_exists($module . "_idcsmartauthorize")) {
				$res = serverModuleIdcsmartauthorize($module);
				if ($res["status"] != 200) {
					return jsonrule(["status" => "error", "msg" => "模块未授权"]);
				}
			}
			$serverid = intval($params["id"] ?? 0);
			$server = \App\Support\ThinkDbBridge::name("servers")->where("id", $serverid)->where("id", ">", 0)->where("server_type", "normal")->find();
			if (!$server) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if (\App\Support\ThinkDbBridge::name("servers")->where("name", trim((string) ($params["name"] ?? "")))->where("server_type", "normal")->where("id", "<>", $serverid)->find()) {
				return jsonrule(["status" => 400, "msg" => lang("该接口已存在")]);
			}
			if (!empty($params["gid"])) {
				$modules_type = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->where("gid", $params["gid"])->where("id", "<>", $serverid)->column("type");
				$modules_type[] = $params["type"];
				if (count(array_unique($modules_type)) != 1) {
					return jsonrule(["status" => 400, "msg" => lang("同一个接口分组下的接口，服务器模块类型应保持一致！")]);
				}
			}
			$validate = new \app\admin\validate\ConfigServersValidate();
			if (!$validate->scene("create_servers")->check($params)) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			if (!empty($params["gid"])) {
				$group = \App\Support\ThinkDbBridge::name("server_groups")->where("id", $params["gid"])->where("system_type", "normal")->find();
				if (!$group) {
					return jsonrule(["status" => 400, "msg" => lang("服务器组不存在")]);
				}
			}
			$data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $params);
			$dec = "";
			$error = $this->prepareServerSecrets($data, $server, $dec);
			if ($error !== null) {
				return jsonrule(["status" => 400, "msg" => $error]);
			}
			$noc = $server["noc"];
			if (isset($params["noc"][0]) && is_string($params["noc"]) && $params["noc"] !== $noc) {
				$upload = new \app\common\logic\Upload();
				$avatar = $upload->moveTo($params["noc"], config("servers"));
				if (isset($avatar["error"])) {
					return jsonrule(["status" => 400, "msg" => $avatar["error"]]);
				}
				$data["noc"] = is_string($avatar) ? trim($avatar) : $avatar;
			}
			if (!empty($data["name"]) && $data["name"] != $server["name"]) {
				$dec .= "名称由“" . $server["name"] . "”改为“" . $data["name"] . "”，";
			}
			if (!empty($data["ip_address"]) && $data["ip_address"] != $server["ip_address"]) {
				$dec .= " ip地址由“" . $server["ip_address"] . "”改为“" . $data["ip_address"] . "”，";
			}
			if (!empty($data["assigned_ips"]) && $data["assigned_ips"] != $server["assigned_ips"]) {
				$dec .= " 其他ip地址由“" . $server["assigned_ips"] . "改为" . $data["assigned_ips"] . "”，";
			}
			if (!empty($data["hostname"]) && $data["hostname"] != $server["hostname"]) {
				$dec .= " 主机名由“" . $server["hostname"] . "”改为“" . $data["hostname"] . "”，";
			}
			if (!empty($data["gid"]) && $data["gid"] != $server["gid"]) {
				$result = \App\Support\ThinkDbBridge::name("server_groups")->field("name")->where("id", $data["gid"])->find();
				$result1 = \App\Support\ThinkDbBridge::name("server_groups")->field("name")->where("id", $server["gid"])->find();
				$dec .= " 服务器组由“" . $result1["name"] . "”改为“" . $result["name"] . "”，";
			}
			if (!empty($data["noc"]) && $data["noc"] != $server["noc"]) {
				$dec .= "上传由“" . $server["noc"] . "”改为“" . $server["noc"] . "”，";
			}
			if (!empty($data["status_address"]) && $data["status_address"] != $server["status_address"]) {
				$dec .= "服务器状态地址由“" . $server["status_address"] . "”改为“" . $data["status_address"] . "”，";
			}
			if (!empty($data["username"]) && $data["username"] != $server["username"]) {
				$dec .= "用户名由“" . $server["username"] . "”改为“" . $data["username"] . "”，";
			}
			if (isset($data["secure"]) && $data["secure"] != $server["secure"]) {
				if ($data["secure"] == 1) {
					$dec .= "使用SSL连接模式“关闭”改为“开启”，";
				} else {
					$dec .= "使用SSL连接模式“开启”改为“关闭”，";
				}
			}
			if (!empty($data["port"]) && $data["port"] != $server["port"]) {
				$dec .= "端口由“" . $server["port"] . "”改为“" . $data["port"] . "”";
			}
			if (isset($data["disabled"]) && $data["disabled"] != $server["disabled"]) {
				if ($data["disabled"] == 1) {
					$dec .= "由“禁用”改为“启用”，";
				} else {
					$dec .= "由“启用”改为“禁用”，";
				}
			}
			$edit = \App\Support\ThinkDbBridge::name("servers")->where("id", $serverid)->where("server_type", "normal")->update($data);
			if ($edit) {
				if (array_key_exists("noc", $data) && $noc !== "" && $data["noc"] !== $noc && is_file($this->imageaddress . $noc)) {
					unlink($this->imageaddress . $noc);
				}
				active_log(sprintf($this->lang["Configserver_admin_editServersPost"], $serverid, $dec ?: "没有任何修改"));
			}
			return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	private function prepareServerSecrets(#[\SensitiveParameter] array &$data, #[\SensitiveParameter] array $server, string &$changes): ?string
	{
		foreach (["password" => ServerPassword::class, "accesshash" => ServerAccessHash::class] as $field => $codec) {
			$input = $data[$field] ?? "";
			if ($input === "") {
				unset($data[$field]);
				continue;
			}
			$data[$field] = $codec::encrypt($input);
			if ($data[$field] === null) {
				return $codec::INVALID;
			}
			if ((string) $input !== $codec::decode($server[$field])) {
				$changes .= $field === "password" ? "密码有修改，" : "访问散列值有修改，";
			}
		}
		return null;
	}

	/**
	 * @title 删除服务器
	 * @description 接口说明:删除服务器
	 * @author wyh
	 * @url /admin/delete_servers/:id
	 * @method GET
	 */
	public function deleteServers()
	{
		$data = $this->request->param();
		$id = intval($data["id"]);
		$server = \App\Support\ThinkDbBridge::name("host")->where("serverid", $id)->find();
		if (!empty($server)) {
			return jsonrule(["status" => 400, "msg" => lang("此接口已被使用，不能删除")]);
		} else {
			$serverdelete = \App\Support\ThinkDbBridge::name("servers")->where("id", $id)->where("server_type", "normal")->find();
			$noc = $serverdelete["noc"] ?? "";
			if ($noc !== "" && is_file($this->imageaddress . $noc)) {
				unlink($this->imageaddress . $noc);
			}
			$result = \App\Support\ThinkDbBridge::name("servers")->where("id", $id)->where("server_type", "normal")->delete();
			if ($result) {
				active_log(sprintf($this->lang["Configserver_admin_delete"], $id));
				return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
			} else {
				return jsonrule(["status" => 200, "msg" => lang("DELETE FAIL")]);
			}
		}
	}
	/**
	 * @title 组列表
	 * @description 接口说明:组列表
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @return .data:组列表
	 * @author wyh
	 * @url /admin/groups_list
	 * @method GET
	 */
	public function groupsList()
	{
		return app(ServerGroups::class)->groupsList($this->request);
	}
	/**
	 * @title 创建服务器组页面
	 * @description 接口说明:创建服务器组页面
	 * @author wyh
	 * @url /admin/create_groups
	 * @method GET
	 * @return .data.servers:接口列表
	 * @return .data.mode:分配方式
	 */
	public function createGroups()
	{
		return app(ServerGroups::class)->createGroups();
	}
	/**
	 * @title 创建服务器组提交
	 * @description 接口说明:创建服务器组提交
	 * @author wyh
	 * @url /admin/create_groups_post
	 * @method POST
	 * @param .name:group_name type:string require:0 default:0 other: desc:服务器组名称
	 * @param .name:mode type:int require:1 default:1 other: desc:分配方式
	 * @param .name:sid type:array|string require:0 default:'' other: desc:接口列表
	 */
	public function createGroupsPost()
	{
		return app(ServerGroups::class)->createGroupsPost($this->request, $this->lang);
	}
	/**
	 * @title 编辑服务器组页面
	 * @description 接口说明:编辑服务器组页面
	 * @author wyh
	 * @url /admin/edit_server_groups/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:服务器组ID
	 * @return .server_group:服务器组信息
	 * @return .server_group.name:服务器组名称
	 * @return .server_group.type:选中的模块
	 * @return .module:模块列表
	 */
	public function editServerGroups()
	{
		return app(ServerGroups::class)->editServerGroups($this->request);
	}
	/**
	 * @title 编辑服务器组页面提交
	 * @description 接口说明:编辑服务器组提交
	 * @author wyh
	 * @url /admin/edit_server_groups_post
	 * @method POST
	 * @param .name:id type:int require:1 default:1 other: desc:服务器组ID
	 * @param .name:group_name type:string require:0 default:1 other: desc:服务器组名称
	 * @param .name:type type:int require:0 default:1 other: desc:选中模块
	 */
	public function editServerGroupsPost()
	{
		return app(ServerGroups::class)->editServerGroupsPost($this->request, $this->lang);
	}
	/**
	 * @title 删除服务器组
	 * @description 接口说明:删除服务器组
	 * @author wyh
	 * @url /admin/delete_server_groups/:id
	 * @method GET
	 * @param .name:id type:int require:1 default:1 other: desc:服务器组ID
	 */
	public function deleteServerGroups()
	{
		return app(ServerGroups::class)->deleteServerGroups($this->request, $this->lang);
	}
	/**
	 * 时间 2020-07-17
	 * @title 服务器连接测试
	 * @desc 服务器连接测试
	 * @url admin/server_test_link/:id
	 * @method  GET
	 * @author hh
	 * @version v1
	 * @return  .name:server_status type:int require:1 default:1 other: desc:连接状态(0连接失败,1成功)
	 * @return  .name:msg type:string require:0 default:0 other: desc:失败原因
	 */
	public function testLink($id)
	{
		session_write_close();
		$data = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("a.*,b.name group_name,b.type module_type,b.system_type system_module_type,a.type server_module_type,a.server_type servers_module_type")->leftJoin("server_groups b", "a.gid=b.id")->where("a.id", $id)->find();
		if (empty($data)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if ($data["system_module_type"] == "dcim") {
			unset($data["server_module_type"]);
			unset($data["servers_module_type"]);
			$dcim = new \app\common\logic\Dcim();
			$dcim->is_admin = true;
			$link_status = $dcim->init($data)->testLink();
			if (!empty($dcim->curl_error) || !empty($dcim->link_error_msg)) {
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 0]);
				$result["status"] = 200;
				if (!empty($dcim->curl_error)) {
					$result["data"]["msg"] = "连接失败curl错误：" . $dcim->curl_error;
				} else {
					$result["data"]["msg"] = $dcim->link_error_msg;
				}
				$result["data"]["server_status"] = 0;
			} else {
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 1]);
				$result["status"] = 200;
				$result["data"]["server_status"] = 1;
			}
		} elseif ($data["system_module_type"] == "dcimcloud") {
			unset($data["server_module_type"]);
			unset($data["servers_module_type"]);
			$dcimcloud = new \app\common\logic\DcimCloud($id);
			$dcimcloud->is_admin = true;
			$link_status = $dcimcloud->login(true);
			if (!empty($dcimcloud->curl_error) || !empty($dcimcloud->link_error_msg)) {
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 0]);
				$result["status"] = 200;
				if (!empty($dcimcloud->curl_error)) {
					$result["data"]["msg"] = "连接失败curl错误：" . $dcimcloud->curl_error;
				} else {
					$result["data"]["msg"] = $dcimcloud->link_error_msg;
				}
				$result["data"]["server_status"] = 0;
			} else {
				\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $id)->update(["api_status" => 1]);
				$result["status"] = 200;
				$result["data"]["server_status"] = 1;
			}
		} else {
			if ($data["system_module_type"] == "normal" || $data["servers_module_type"] == "normal") {
				if (!empty($data["server_module_type"])) {
					$data["server_ip"] = $data["ip_address"];
					$data["server_host"] = $data["hostname"];
					$data["accesshash"] = ServerAccessHash::decode($data["accesshash"]);
					$data["server_password"] = $data["password"] = ServerPassword::decode($data["password"]);
					$data["server_username"] = $data["username"];
					$module = $data["server_module_type"];
					unset($data["module_type"]);
					unset($data["system_module_type"]);
					unset($data["server_module_type"]);
					unset($data["servers_module_type"]);
					if ($data["secure"] == 1) {
						$data["server_http_prefix"] = "https";
					} else {
						$data["server_http_prefix"] = "http";
					}
					$provision = new \app\common\logic\Provision();
					$result = $provision->testLink($module, $data);
					if ($result["status"] == 200) {
						if ($result["data"]["server_status"] == 1) {
							\App\Support\ThinkDbBridge::name("servers")->where("id", $id)->update(["link_status" => 1]);
						} else {
							\App\Support\ThinkDbBridge::name("servers")->where("id", $id)->update(["link_status" => 0]);
						}
					}
				} else {
					$result["status"] = 200;
					$result["data"]["server_status"] = 0;
					$result["data"]["msg"] = "接口没有模块";
				}
			} else {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
		}
		return jsonrule($result);
	}
}
