<?php

namespace app\admin\command;

use App\Services\Cron\DailyCronStepState;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\ScheduledDatabaseBackup;
use App\Services\Upstream\ExpiryMonitor;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Cron extends \think\console\Command
{
	private array $failedSteps = [];

	protected function configure()
	{
		$this->setName("cron");
	}
	public function execute(\think\console\Input $input, \think\console\Output $output): int
	{
		$retry = $input->getOption('retry-daily-step');
		$lock = Cache::lock("zjmf:cron", 3600);
		if (!$lock->get()) {
			$output->writeln("跳过自动任务，已有任务正在运行");
			return $retry === null ? 0 : 1;
		}

		try {
			$this->failedSteps = [];
			if ($retry !== null) {
				return $this->retryDailyStep($retry, $output);
			}
			$output->writeln("自动任务开始:" . date("Y-m-d H:i:s"));
			$config = $this->getCronConfig();
			updateConfiguration("cron_last_run_time", time());
			$this->runCronStep("dispatch-paid-invoices", function () {
				if (!app(PaidInvoiceDispatches::class)->recover()) {
					throw new \RuntimeException("Paid invoice dispatches remain pending");
				}
			});
			$this->runCronStep("dispatch-bot-notifications", fn () => app(\App\Services\Bots\BotPublisher::class)->recover());
			$this->runCronStep("daily", fn () => $this->dailyCronJob($config));
			$this->runCronStep("database-backup", fn () => $this->databaseBackup($config));
			$this->runCronStep("hourly", fn () => $this->hourlyCronJob($config));
			$this->runCronStep("upstream-expiry", fn () => app(ExpiryMonitor::class)->run());
			$this->runCronStep("half-hour", fn () => $this->halfHourCronJob($config, $output));
			$this->runCronStep("five-minute", fn () => $this->fiveMinuteCronJob($config));
			$this->runCronStep("only-once", fn () => $this->onlyOnce());
			$finished = time();
			updateConfiguration("cron_last_run_time_over", $finished);
			updateConfiguration("cron_last_run_time_over_in", $finished);
			if ($this->failedSteps !== []) {
				$output->writeln("自动任务失败步骤 " . implode(", ", $this->failedSteps));
			}
			$output->writeln("自动任务结束:" . date("Y-m-d H:i:s"));
			return $this->failedSteps === [] ? 0 : 1;
		} finally {
			$lock->release();
		}
	}

	private function runCronStep(string $step, callable $operation): bool
	{
		try {
			$operation();
			return true;
		} catch (\Throwable $error) {
			$this->failedSteps[] = $step;
			Log::error("ZJMF cron step failed", ["step" => $step, "exception" => $error]);
			return false;
		}
	}
	public function fiveMinuteCronJob($config)
	{
		$this->runCronStep("dispatch-checkout-creations", fn () => app(\App\Services\Cron\CheckoutCreationRecovery::class)->run());
		$this->hostInfo();
	}
	public function halfHourCronJob($config, $output)
	{
		$this_time = now()->timestamp;
		if ($this_time - (int) ($config["last_halfhourcron_invocation_time"] ?? 0) < 1800) {
			return null;
		}
		updateConfiguration("last_halfhourcron_invocation_time", $this_time);
		$steps = [
			"updateHostFlow" => ["更新流量结束", $this->updateHostFlow(...)],
			"updateDcimCloudHostFlow" => ["更新魔方云流量结束", $this->updateDcimCloudHostFlow(...)],
			"UsageUpdate" => ["模块定时任务结束", $this->UsageUpdate(...)],
			"updateUpstreamBw" => ["更新代理商品流量结束", $this->updateUpstreamBw(...)],
			"host" => ["自动暂停、删除结束", fn () => $this->host($config)],
			"moduleCron" => ["模块五分钟定时任务结束", fn () => $this->moduleCron("FiveMinuteCron")],
			"contractHostSuspended" => ["未签订合同产品暂停结束", $this->contractHostSuspended(...)],
			"syncUpstreamProductInfo" => ["同步商品信息结束", $this->syncUpstreamProductInfo(...)],
		];
		foreach ($steps as $step => [$message, $operation]) {
			if ($this->runCronStep("half-hour:" . $step, $operation)) {
				$output->writeln($message . ":" . date("Y-m-d H:i:s"));
			}
		}
	}
	public function hourlyCronJob($config)
	{
		$this_time = now()->timestamp;
		if ($this_time - (int) ($config["last_hourlycron_invocation_time"] ?? 0) < 3600) {
			return null;
		}
		updateConfiguration("last_hourlycron_invocation_time", $this_time);
	}
	public function dailyCronJob($config)
	{
		$now = now(config("app.timezone"));
		$startHour = (int) ($config["cron_day_start_time"] ?? 0);
		if ($startHour < 0 || $startHour > 23) {
			throw new \UnexpectedValueException("cron_day_start_time 必须介于 0 和 23 之间");
		}
		if ($now->hour < $startHour) {
			return null;
		}
		$date = $now->toDateString();
		$storage = app(DailyCronStepState::class);
		$state = $storage->read($date);
		if ($state === null) {
			$lastRun = (int) ($config["last_dailycron_invocation_time"] ?? 0);
			if ($lastRun > 0 && $now->isSameDay($now->copy()->setTimestamp($lastRun))) {
				return null;
			}
			$storage->start($date, $now->timestamp);
			$state = [];
		}
		foreach ($this->dailySteps($config) as $step => $operation) {
			if (!array_key_exists($step, $state)) {
				$this->runDailyStep($date, $state, $step, $operation);
			}
		}
	}

	private function retryDailyStep(string $step, \think\console\Output $output): int
	{
		$date = now(config('app.timezone'))->toDateString();
		$state = app(DailyCronStepState::class)->read($date);
		$steps = $this->dailySteps($this->getCronConfig());
		if (($state[$step] ?? null) !== 'failed' || !isset($steps[$step])) {
			$output->writeln('指定步骤没有当天可重试的失败记录');
			return 1;
		}
		$success = $this->runDailyStep($date, $state, $step, $steps[$step]);
		$output->writeln(($success ? '每日任务步骤重试成功 ' : '每日任务步骤重试失败 ') . $step);

		return $success ? 0 : 1;
	}

	private function runDailyStep(string $date, array &$steps, string $step, callable $operation): bool
	{
		$storage = app(DailyCronStepState::class);
		$steps[$step] = 'running';
		$storage->write($date, $steps);
		$success = $this->runCronStep('daily:' . $step, $operation);
		$steps[$step] = $success ? 'succeeded' : 'failed';
		$storage->write($date, $steps);

		return $success;
	}

	private function dailySteps(array $config): array
	{
		return [
			"invoice" => fn () => $this->invoice($config),
			"bot-reminders" => fn () => app(\App\Services\Bots\BotReminders::class)->run($config),
			"ticket" => fn () => $this->ticket($config),
			"dcimFlowCls" => $this->dcimFlowCls(...),
			"dcimCloudFlowCls" => $this->dcimCloudFlowCls(...),
			"order" => fn () => $this->order($config),
			"unCertifi" => fn () => $this->unCertifi($config),
			"updateCommission" => $this->updateCommission(...),
			"cancellations" => $this->cancellations(...),
			"moduleCron" => fn () => $this->moduleCron("DailyCron"),
			"deleteLogs" => $this->deleteLogs(...),
			"generateRepaymentBill" => $this->generateRepaymentBill(...),
			"creditLimitInvoice" => fn () => $this->creditLimitInvoice($config),
			"creditLimit" => fn () => $this->creditLimit($config),
		];
	}
	public function onlyOnce()
	{
		foreach (["update_dcim_only_once" => $this->updateDcim(...)] as $flag => $operation) {
			if (!configuration($flag)) {
				$this->runCronStep("only-once:" . $flag, function () use ($operation, $flag): void {
					$operation();
					updateConfiguration($flag, 1);
				});
			}
		}
	}
	public function dataRetentionPruning()
	{
	}
	public function currencyRatesUpdate($config)
	{
	}
	/** @see \App\Services\Cron\HostRestrictions::cancellations() */
	public function cancellations()
	{
		return (new \App\Services\Cron\HostRestrictions($this->taskContext()))->cancellations();
	}
	public function atonSuspensions()
	{
	}
	public function fixedTermination()
	{
	}
	public function updateServerUsage()
	{
	}
	public function atonUserStatusSync()
	{
	}
	public function autoClientStatusSync()
	{
	}
	public function databaseBackup($config)
	{
		app(ScheduledDatabaseBackup::class)->run((int) ($config["cron_day_start_time"] ?? 0));
	}
	public function runJobsQueue()
	{
	}
	public function checkForCwxtUpdate()
	{
	}
	/** @see \App\Services\Cron\HostInventory::hostInfo() */
	public function hostInfo()
	{
		return (new \App\Services\Cron\HostInventory($this->taskContext()))->hostInfo();
	}
	/** @see \App\Services\Cron\HostExpiry::host() */
	public function host($config)
	{
		return (new \App\Services\Cron\HostExpiry($this->taskContext()))->host($config);
	}

	public function retryHostExpiry(int $hostId, int $uid, bool $terminate, ?array $binding = null): array
	{
		$config = $this->getCronConfig();
		$skip = ["status" => 409, "msg" => "产品不再符合到期处理条件，请核查当前状态及续费记录"];
		if ($uid <= 0 || empty($config[$terminate ? "cron_host_terminate" : "cron_host_suspend"])) {
			return $skip;
		}
		$module = app(\App\Services\Logic\Host::class);
		$module->is_admin = true;
		$expiry = new \App\Services\Cron\HostExpiry($this->taskContext());
		return $expiry->runHostExpiry(["id" => $hostId, "uid" => $uid, "retry_binding" => $binding], $config, $module, $terminate,
			lang("SERVICE_HAS_EXPIRED"), $config["cron_host_suspend_send"] ?? 0) ?? $skip;
	}
	/** @see \App\Services\Cron\InvoiceReminders::invoice() */
	public function invoice($config)
	{
		return (new \App\Services\Cron\InvoiceReminders($this->taskContext()))->invoice($config);
	}
	/** @see \App\Services\Cron\TicketTasks::ticket() */
	public function ticket($config)
	{
		return (new \App\Services\Cron\TicketTasks($this->taskContext()))->ticket($config);
	}
	/** @see \App\Services\Cron\OrderCleanup::order() */
	public function order($config)
	{
		return (new \App\Services\Cron\OrderCleanup($this->taskContext()))->order($config);
	}
	/** @see \App\Services\Cron\HostRestrictions::unCertifi() */
	public function unCertifi($config)
	{
		return (new \App\Services\Cron\HostRestrictions($this->taskContext()))->unCertifi($config);
	}
	/** @see \App\Services\Cron\Maintenance::updateCommission() */
	public function updateCommission()
	{
		return (new \App\Services\Cron\Maintenance($this->taskContext()))->updateCommission();
	}
	/** @see \App\Services\Cron\TicketTasks::autoReply() */
	public function autoReply()
	{
		return (new \App\Services\Cron\TicketTasks($this->taskContext()))->autoReply();
	}
	/** @see \App\Services\Cron\PhysicalTraffic::dcimFlowCls() */
	public function dcimFlowCls()
	{
		return (new \App\Services\Cron\PhysicalTraffic($this->taskContext()))->dcimFlowCls();
	}
	/** @see \App\Services\Cron\DcimCatalogue::updateDcimOs() */
	public function updateDcimOs()
	{
		return (new \App\Services\Cron\DcimCatalogue($this->taskContext()))->updateDcimOs();
	}
	/** @see \App\Services\Cron\DcimCatalogue::updateDcimArea() */
	public function updateDcimArea()
	{
		return (new \App\Services\Cron\DcimCatalogue($this->taskContext()))->updateDcimArea();
	}
	/** @see \App\Services\Cron\PhysicalTraffic::updateHostFlow() */
	public function updateHostFlow()
	{
		return (new \App\Services\Cron\PhysicalTraffic($this->taskContext()))->updateHostFlow();
	}
	/** @see \App\Services\Cron\CloudTraffic::updateDcimCloudHostFlow() */
	public function updateDcimCloudHostFlow()
	{
		return (new \App\Services\Cron\CloudTraffic($this->taskContext()))->updateDcimCloudHostFlow();
	}
	/** @see \App\Services\Cron\ModuleTasks::UsageUpdate() */
	public function UsageUpdate()
	{
		return (new \App\Services\Cron\ModuleTasks($this->taskContext()))->UsageUpdate();
	}
	/** @see \App\Services\Cron\CloudTraffic::dcimCloudFlowCls() */
	public function dcimCloudFlowCls()
	{
		return (new \App\Services\Cron\CloudTraffic($this->taskContext()))->dcimCloudFlowCls();
	}
	/** @see \App\Services\Cron\SupplierCatalogue::syncUpstreamProductInfo() */
	public function syncUpstreamProductInfo()
	{
		return (new \App\Services\Cron\SupplierCatalogue($this->taskContext()))->syncUpstreamProductInfo();
	}
	/** @see \App\Services\Cron\SupplierCatalogue::syncUpstreamProductInfo1() */
	public function syncUpstreamProductInfo1()
	{
		return (new \App\Services\Cron\SupplierCatalogue($this->taskContext()))->syncUpstreamProductInfo1();
	}
	/** @see \App\Services\Cron\SupplierCatalogue::updateUpstreamBw() */
	public function updateUpstreamBw()
	{
		return (new \App\Services\Cron\SupplierCatalogue($this->taskContext()))->updateUpstreamBw();
	}
	/** @see \App\Services\Cron\Maintenance::deleteLogs() */
	public function deleteLogs()
	{
		return (new \App\Services\Cron\Maintenance($this->taskContext()))->deleteLogs();
	}
	/** @see \App\Services\Cron\DcimCatalogue::updateDcim() */
	public function updateDcim()
	{
		return (new \App\Services\Cron\DcimCatalogue($this->taskContext()))->updateDcim();
	}
	/** @see \App\Services\Cron\ModuleTasks::moduleCron() */
	public function moduleCron($type = "FiveMinuteCron")
	{
		return (new \App\Services\Cron\ModuleTasks($this->taskContext()))->moduleCron($type);
	}
	private function ad_log($cron_type = 0, $active_type = 0, $status = 0, $unique_id = 0)
	{
		$datetime = date("Ymd");
		$idata = ["cron_type" => \intval($cron_type), "active_type" => \intval($active_type), "status" => \intval($status), "create_time" => time(), "datetime" => $datetime, "unique_tab" => $datetime . $cron_type . $unique_id];
		$id = \App\Support\ThinkDbBridge::name("run_croning")->insertGetId($idata);
		return $id;
	}
	private function getCronConfig()
	{
		$cron_config = config("cron_config");
		$cron_config["last_halfhourcron_invocation_time"] ??= 0;
		$config = getConfig(array_keys($cron_config));
		$config = array_merge($cron_config, $config);
		return $config;
	}
	/** @see \App\Services\Cron\CreditBilling::generateRepaymentBill() */
	private function generateRepaymentBill()
	{
		return (new \App\Services\Cron\CreditBilling($this->taskContext()))->generateRepaymentBill();
	}
	/** @see \App\Services\Cron\CreditBilling::creditLimitInvoice() */
	public function creditLimitInvoice($config)
	{
		return (new \App\Services\Cron\CreditBilling($this->taskContext()))->creditLimitInvoice($config);
	}
	/** @see \App\Services\Cron\CreditEnforcement::creditLimit() */
	public function creditLimit($config)
	{
		return (new \App\Services\Cron\CreditEnforcement($this->taskContext()))->creditLimit($config);
	}
	/** @see \App\Services\Cron\HostRestrictions::contractHostSuspended() */
	public function contractHostSuspended()
	{
		return (new \App\Services\Cron\HostRestrictions($this->taskContext()))->contractHostSuspended();
	}

    private function taskContext(): \App\Services\Cron\CronTaskContext
    {
        return new \App\Services\Cron\CronTaskContext(
            fn (...$arguments) => $this->ad_log(...$arguments),
        );
    }
}
