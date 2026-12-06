<?php

namespace Tests\Fixtures;

class AdminServerDirectoryBeforeBatch extends \App\Http\Controllers\Admin\ConfigServersController
{
	public function groupsList()
	{
		try {
			$data = $this->request->param();
			$groups = \App\Support\ThinkDbBridge::name("server_groups")->where("system_type", "normal");
			$count = $groups->count();
			$groups = $groups->page(max(1, $data["page"]), min(50, max(1, $data["limit"])))->order("id", "desc")->select()->toArray();
			foreach ($groups as $k => $v) {
				$servers_model = \App\Support\ThinkDbBridge::name("servers")->where("gid", $v["id"])->select()->toArray();
				$num = 0;
				$servers_ids = [];
				if (!empty($servers_model)) {
					$servers_ids = array_column($servers_model, "id");
					$num = array_sum(array_column($servers_model, "max_accounts"));
				}
				$use_num = \App\Support\ThinkDbBridge::name("host")->whereIn("serverid", $servers_ids)->where("serverid", "<>", 0)->count();
				$groups[$k]["open_num"] = $use_num . "/" . $num;
				$groups[$k]["mode"] = self::MODE[$groups[$k]["mode"]]["name"];
			}
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $groups, "count" => $count]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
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
		$servers = array_map(function ($v) use($server_groups, $provision) {
			$v["gname"] = $server_groups[$v["gid"]] ?? "";
			$v["type"] = $provision[$v["type"]] ?? "";
			$use_num = \App\Support\ThinkDbBridge::name("host")->where("serverid", $v["id"])->count();
			$v["open_num"] = $use_num . "/" . $v["max_accounts"];
			return $v;
		}, $servers);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $servers, "count" => $count]);
	}
}
