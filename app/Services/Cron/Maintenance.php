<?php

namespace App\Services\Cron;



final class Maintenance
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function updateCommission()
	{
		CronEffects::app(\App\Services\Logic\AffiliateCommissionSettlement::class)->confirmAll(static function (int $uid, string $before, string $after): void {
			CronEffects::active_log_final("更新用户可提现余额余额: " . $before . " 改为 :" . $after, $uid, 5);
		});
	}
	public function deleteLogs()
	{
		$directory = CronEffects::storage_path("logs");
		if (!is_dir($directory)) {
			return;
		}

		$retention = (int) CronEffects::configuration("deletelogtime");
		$cutoff = CronEffects::now(CronEffects::config("app.timezone"))->startOfDay()->subDays($retention > 0 ? $retention : 15);
		$configuredPaths = array_map("realpath", array_column(CronEffects::config("logging.channels"), "path"));
		foreach (new \FilesystemIterator($directory) as $file) {
			if (!$file->isFile() || $file->isLink() || !preg_match('/^laravel-((\d{4})-(\d{2})-(\d{2}))\.log$/D', $file->getFilename(), $matches)
				|| !checkdate((int) $matches[3], (int) $matches[4], (int) $matches[2])
				|| $matches[1] >= $cutoff->toDateString() || $file->getMTime() >= $cutoff->timestamp
				|| in_array($file->getRealPath(), $configuredPaths, true)) {
				continue;
			}
			if (!\Illuminate\Support\Facades\File::delete($file->getPathname()) && is_file($file->getPathname())) {
				throw new \RuntimeException("无法删除过期日志 " . $file->getFilename());
			}
		}
		CronEffects::updateConfiguration("lastdeletelogtime", CronEffects::time());
	}
	public function getAppHeat()
	{
		$app_get_heat_time = !!CronEffects::configuration("app_get_heat_time") ? CronEffects::strtotime(CronEffects::configuration("app_get_heat_time")) : 0;
		$now = CronEffects::date("Y-m-d H") . ":00";
		$date = CronEffects::date("Y-m-d") . " 10:00";
		if (CronEffects::strtotime($date) >= $app_get_heat_time + 86400 && $now == $date) {
			CronEffects::updateConfiguration("app_get_heat_time", $date);
		} else {
			return false;
		}
		$products = \App\Support\ThinkDbBridge::name("products")->field("id")->where("p_uid", ">", 0)->where("app_status", 1)->where("retired", 0)->where("hidden", 0)->select()->toArray();
		foreach ($products as $key => $value) {
			$count = \App\Support\ThinkDbBridge::name("host")->field("id")->where("productid", $value["id"])->where("domainstatus", "Active")->count();
			$count2 = \App\Support\ThinkDbBridge::name("evaluation")->field("id")->where("rid", $value["id"])->where("type", "products")->where("score", ">", "4")->count();
			$heat = $count * 7 + $count2 * 2;
			\App\Support\ThinkDbBridge::name("products")->where("id", $value["id"])->update(["app_hot_heat" => $heat]);
		}
		$products = \App\Support\ThinkDbBridge::name("products")->where("p_uid", ">", 0)->where("hidden", 0)->where("retired", 0)->where("app_status", 1)->where("app_hot_lock!=1")->order("app_hot_heat", "desc")->select()->toArray();
		foreach ($products as $key => $value) {
			\App\Support\ThinkDbBridge::name("products")->where("id", $value["id"])->update(["app_hot_order" => $key + 1]);
		}
		$unlocks = \App\Support\ThinkDbBridge::name("products")->where("p_uid", ">", 0)->where("hidden", 0)->where("retired", 0)->where("app_status", 1)->where("app_hot_lock!=1")->where("app_hot_order!=0")->order("app_hot_heat", "desc")->select()->toArray();
		$unlocks = array_column($unlocks, "id", "app_hot_order");
		$locks = \App\Support\ThinkDbBridge::name("products")->where("p_uid", ">", 0)->where("hidden", 0)->where("retired", 0)->where("app_status", 1)->where("app_hot_lock=1")->where("app_hot_order!=0")->order("app_hot_order", "asc")->select()->toArray();
		$locks = array_column($locks, "id", "app_hot_order");
		$data = CronEffects::getNewOrderArr($unlocks, $locks);
		foreach ($data as $key => $value) {
			\App\Support\ThinkDbBridge::name("products")->where("id", $value)->update(["app_hot_order" => $key]);
		}
	}
	public function getHotOrder()
	{
		$app_hot_order = \App\Support\ThinkDbBridge::name("products")->order("app_hot_order", "desc")->select()->toArray();
		$app_hot_order = !empty($app_hot_order[0]) ? $app_hot_order[0]["app_hot_order"] : 0;
		$products = \App\Support\ThinkDbBridge::name("products")->where("p_uid", ">", 0)->where("hidden", 0)->where("retired", 0)->where("app_status", 1)->where("app_hot_order", 0)->order("app_hot_heat", "desc")->select()->toArray();
		foreach ($products as $key => $value) {
			$app_hot_order++;
			\App\Support\ThinkDbBridge::name("products")->where("id", $value["id"])->update(["app_hot_order" => $app_hot_order]);
		}
	}
}
