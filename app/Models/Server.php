<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Server extends Model
{
    protected $table = 'servers';
    protected $guarded = ['id'];
    public $timestamps = false;

	public function getServerGroups($field = "*", $type = "normal")
	{
		$columns = is_string($field) ? preg_split('/\s*,\s*/', trim($field) ?: "*") : (is_array($field) ? $field : ["*"]);
		$server_groups = DB::table("server_groups")->where("system_type", $type)->get($columns)
			->map(static fn ($row) => (array) $row)->all();
		if ($type == "normal") {
			$server = $server_groups === [] ? [] : $this->newQuery()->toBase()
				->whereIn("gid", array_column($server_groups, "id"))->groupBy("gid")->pluck("type", "gid")->all();
			$modules = (new \App\Services\Logic\Provision())->getModules();
			if ($modules) {
				$modules = array_column($modules, "name", "value");
			}
		}
		foreach ($server_groups as $k => &$v) {
			if ($v["system_type"] == "dcim") {
				$server_groups[$k]["name"] = $v["name"] . "(魔方DCIM)";
			} elseif ($v["system_type"] == "dcimcloud") {
				$server_groups[$k]["name"] = $v["name"] . "(智简魔方云)";
			} else {
				$v["type"] = $server[$v["id"]] ?? "";
				if (!$v["type"]) {
					unset($server_groups[$k]);
					continue;
				}
				$server_groups[$k]["name"] = $v["name"] . "(" . ($modules[$v["type"]] ?? $v["type"]) . ")";
			}
		}
		return $server_groups ?: [];
	}
	public function getServers($field = "*")
	{
		$columns = is_string($field) ? preg_split('/\s*,\s*/', trim($field) ?: "*") : (is_array($field) ? $field : ["*"]);
		return $this->newQuery()->toBase()->get($columns)->map(static fn ($row) => (array) $row)->all();
	}
	public function getLink()
	{
		$server_groups = $this->getServerGroups();
		$server_link = [];
		foreach ($server_groups as $k => $v) {
			$v["child"] = $this->newQuery()->toBase()->where("gid", $v["id"])
				->get(["id", "name", "ip_address", "disabled"])->map(static fn ($row) => (array) $row)->all();
			$server_link[$k] = $v;
		}
		return $server_link ?: [];
	}
}
