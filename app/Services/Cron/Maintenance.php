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
}
