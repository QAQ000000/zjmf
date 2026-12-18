<?php

namespace App\Services\Servers\Admin;

use think\Request;

final class ServerGroups
{
	public const MODE = [1 => ["name" => "平均分配", "value" => 1, "desc" => "产品优先分配给产品数量最少的接口"], 2 => ["name" => "逐个分配", "value" => 2, "desc" => "按最初创建的接口开始分配，满额后切换下一接口"]];

	public function groupsList(Request $request)
	{
		try {
			$data = $request->param();
			$groups = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal");
			$count = $groups->count();
			$groups = $groups->page(max(1, $data["page"]), min(50, max(1, $data["limit"])))->order("id", "desc")->select()->toArray();
			$ids = array_column($groups, 'id');
			$capacity = $usage = [];
			if ($ids !== []) {
				$capacity = \Illuminate\Support\Facades\DB::table('servers')->whereIn('gid', $ids)->select('gid')->selectRaw('SUM(max_accounts) AS capacity')->groupBy('gid')->pluck('capacity', 'gid')->all();
				$usage = \Illuminate\Support\Facades\DB::table('host as h')->join('servers as s', 's.id', '=', 'h.serverid')->whereIn('s.gid', $ids)
					->where('h.serverid', '<>', 0)->select('s.gid')->selectRaw('COUNT(*) AS used')->groupBy('s.gid')->pluck('used', 's.gid')->all();
			}
			foreach ($groups as &$group) {
				$group['open_num'] = ($usage[$group['id']] ?? 0).'/'.($capacity[$group['id']] ?? 0);
				$group['mode'] = self::MODE[$group['mode']]['name'];
			}
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $groups, "count" => $count]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	public function createGroups()
	{
		$servers = \App\Support\ThinkDbBridge::name("servers")->where("gid", 0)->select()->toArray();
		$modules = (new \app\common\logic\Provision())->getModules();
		if ($modules) {
			$modules = array_column($modules, "name", "value");
		}
		foreach ($servers as &$val) {
			$val["name"] .= "(" . ($modules[$val["type"]] ?? $val["type"]) . ")";
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["servers" => $servers, "select_servers" => [], "mode" => array_values(self::MODE)]]);
	}

	public function createGroupsPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			try {
				return \App\Support\ThinkDbBridge::transaction(function () use ($request, $messages) {
					$data = $request->param();
					$data = array_map(function ($v) {
						return is_array($v) ? $v : trim($v);
					}, $data);
					$datafilter["name"] = $data["group_name"];
					$datafilter["mode"] = $data["mode"];
					if (\App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")->where("name", $data["group_name"])->find()) {
						return jsonrule(["status" => 400, "msg" => lang("该接口组已存在!")]);
					}
					$sg = \App\Support\ThinkDbBridge::name("server_groups")->insertGetId($datafilter);
					if ($data["sid"]) {
						$sid = is_string($data["sid"]) ? explode(",", $data["sid"]) : $data["sid"];
						$servers_type = \App\Support\ThinkDbBridge::name("servers")->whereIn("id", $sid)->column("type");
						if (count(array_unique($servers_type)) != 1) {
							throw new \think\Exception(lang("同一个接口分组下的接口，服务器模块类型应保持一致！"));
						}
						$sid && \App\Support\ThinkDbBridge::name("servers")->whereIn("id", $sid)->update(["gid" => $sg]);
					}
					active_log(sprintf($messages["Configserver_admin_createGroupsPost"], $sg));
					return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
				});
			} catch (\Throwable $e) {
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function editServerGroups(Request $request)
	{
		$params = $request->param();
		$id = intval($params["id"]);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$servergroup = \App\Support\ThinkDbBridge::name("server_groups")->where("id", $id)->find();
		if (!$servergroup) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$servergroup = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $servergroup);
		$servers = \App\Support\ThinkDbBridge::name("servers")->whereIn("gid", [0, $id])->select()->toArray();
		$modules = (new \app\common\logic\Provision())->getModules();
		if ($modules) {
			$modules = array_column($modules, "name", "value");
		}
		foreach ($servers as &$val) {
			$val["name"] .= "(" . ($modules[$val["type"]] ?? $val["type"]) . ")";
		}
		$select_servers = array_filter($servers, function ($v) {
			if ($v["gid"]) {
				return true;
			}
			return false;
		});
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["server_group" => $servergroup, "servers" => $servers, "select_servers" => $select_servers ? array_column($select_servers, "id") : [], "mode" => array_values(self::MODE)]]);
	}

	public function editServerGroupsPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			try {
				return \App\Support\ThinkDbBridge::transaction(function () use ($request, $messages) {
					$data = $request->param();
					$id = filter_var($data["id"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
					$group = $id ? \App\Support\ThinkDbBridge::name("server_groups")->where("id", $id)->lock()->find() : null;
					if (!$group) {
						return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
					}
					$data = array_map(function ($v) {
						return is_array($v) ? $v : trim($v);
					}, $data);
					if (\App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")->where("name", $data["group_name"])->where("id", "<>", $id)->find()) {
						return jsonrule(["status" => 400, "msg" => lang("该接口组已存在!")]);
					}
					$dec = "";
					$datafilter["name"] = $data["group_name"];
					if (!empty($data["group_name"]) && $group["name"] != $data["group_name"]) {
						$dec .= "服务器组名由“" . $group["name"] . "”改为“" . $data["group_name"] . "”，";
					}
					$datafilter["mode"] = $data["mode"];
					if (!empty($data["mode"]) && $group["mode"] != $data["mode"]) {
						$dec .= "分配方式由“" . self::MODE[$group["mode"]]["name"] . "”改为“" . self::MODE[$data["mode"]]["name"] . "”，";
					}
					if (isset($data["sid"])) {
						\App\Support\ThinkDbBridge::name("servers")->whereIn("gid", $id)->update(["gid" => 0]);
						$sid = is_string($data["sid"]) ? explode(",", $data["sid"]) : $data["sid"];
						$servers_type = \App\Support\ThinkDbBridge::name("servers")->whereIn("id", $sid)->column("type");
						if ($sid && count(array_unique($servers_type)) != 1) {
							throw new \think\Exception(lang("同一个接口分组下的接口，服务器模块类型应保持一致！"));
						}
						$sid && \App\Support\ThinkDbBridge::name("servers")->whereIn("id", $sid)->update(["gid" => $id]);
					}
					\App\Support\ThinkDbBridge::name("server_groups")->where("id", $id)->update($datafilter);
					if (empty($dec)) {
						$dec .= "没有任何修改";
					}
					active_log(sprintf($messages["Configserver_admin_editServerGroupsPost"], $id, $dec));
					unset($dec);
					return jsonrule(["status" => 200, "msg" => lang("EDIT SUCCESS")]);
				});
			} catch (\Throwable $e) {
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function deleteServerGroups(Request $request, $messages)
	{
		$params = $request->param();
		$gid = intval($params["id"]);
		$servers = \App\Support\ThinkDbBridge::name("servers")->where("gid", $gid)->select();
		if (!empty($servers[0])) {
			return jsonrule(["status" => 400, "msg" => lang("此接口分组中已有接口，不能删除")]);
		} else {
			$result = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal")->where("id", $gid)->delete();
			if ($result) {
				active_log(sprintf($messages["Configserver_admin_deleteServerGroups"], $gid));
				return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
			} else {
				return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
			}
		}
	}
}
