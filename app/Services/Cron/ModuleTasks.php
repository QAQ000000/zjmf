<?php

namespace App\Services\Cron;

use App\Services\Logic\HostUpstreamBinding;

final class ModuleTasks
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function UsageUpdate()
	{
		$time = CronEffects::time();
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,c.type,a.uid")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->where("a.domainstatus", "Active")->whereRaw("a.nextduedate=0 OR a.nextduedate>?", [$time])->where("a.serverid", ">", 0)->where("c.server_type", "normal")->where("c.type", "<>", "");
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		$host = $hostQuery->select()->toArray();
		$provision = new \app\common\logic\Provision();
		$data = [];
		if (!empty($host)) {
			foreach ($host as $v) {
				$data[$v["type"]][] = $v["id"];
			}
			foreach ($data as $k => $v) {
				$provision->usageUpdate($k, $v);
			}
		}
	}
	public function moduleCron($type = "FiveMinuteCron")
	{
		$dir = CronEffects::plugin_root() . "servers/";
		$dir2 = CMF_ROOT . "public/plugins/servers/";
		$module = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->column("type");
		$module = array_unique($module);
		foreach ($module as $v) {
			if (file_exists($dir . $v . "/" . $v . ".php")) {
				require_once $dir . $v . "/" . $v . ".php";
				$func = $v . "_" . $type;
				if (function_exists($func)) {
					call_user_func($func);
				}
			} else {
				if (file_exists($dir2 . $v . "/" . $v . ".php")) {
					require_once $dir2 . $v . "/" . $v . ".php";
					$func = $v . "_" . $type;
					if (function_exists($func)) {
						call_user_func($func);
					}
				}
			}
		}
	}
}
