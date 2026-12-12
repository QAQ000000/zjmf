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
			$this->runModules(array_keys($data), 'UsageUpdate', fn ($key) => $provision->usageUpdate($key, $data[$key]));
		}
	}
	public function moduleCron($type = "FiveMinuteCron")
	{
		$dir = CronEffects::plugin_root() . "servers/";
		$dir2 = CMF_ROOT . "public/plugins/servers/";
		$module = \App\Support\ThinkDbBridge::name("servers")->where("server_type", "normal")->column("type");
		$this->runModules(array_unique($module), $type, static function ($name) use ($dir, $dir2, $type) {
			$file = "$name/$name.php";
			$path = is_file($dir.$file) ? $dir.$file : $dir2.$file;
			if (is_file($path)) {
				require_once $path;
				$func = $name.'_'.$type;
				if (function_exists($func)) {
					$func();
				}
			}
		});
	}

    private function runModules(array $modules, string $task, callable $run): void
    {
        $failed = [];
        foreach ($modules as $module) {
            try {
                $run($module);
            } catch (\Throwable $error) {
                $first ??= $error;
                $failed[] = $module;
            }
        }
        if ($failed) {
            throw new \RuntimeException($task.' failed: '.implode(', ', $failed), 0, $first);
        }
    }
}
