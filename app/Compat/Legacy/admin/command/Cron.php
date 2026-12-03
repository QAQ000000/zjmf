<?php

namespace app\admin\command;

use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Services\Logic\PaidInvoiceDispatches;
use App\Services\Logic\ScheduledDatabaseBackup;
use App\Services\Upstream\ExpiryMonitor;
use App\Services\Upstream\UpstreamProbeFailures;
use App\Support\HostSyncSignature;
use App\Support\ThinkDbBridge;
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
		$lock = Cache::lock("zjmf:cron", 3600);
		if (!$lock->get()) {
			$output->writeln("跳过自动任务，已有任务正在运行");
			return 0;
		}

		try {
			$this->failedSteps = [];
			$output->writeln("自动任务开始:" . date("Y-m-d H:i:s"));
			$config = $this->getCronConfig();
			updateConfiguration("cron_last_run_time", time());
			$this->runCronStep("before_cron", fn () => hook("before_cron"));
			$this->runCronStep("dispatch-paid-invoices", function () {
				if (!app(PaidInvoiceDispatches::class)->recover()) {
					throw new \RuntimeException("Paid invoice dispatches remain pending");
				}
			});
			$this->runCronStep("daily", fn () => $this->dailyCronJob($config));
			$this->runCronStep("database-backup", fn () => $this->databaseBackup($config));
			$this->runCronStep("hourly", fn () => $this->hourlyCronJob($config));
			$this->runCronStep("upstream-expiry", fn () => app(ExpiryMonitor::class)->run());
			$this->runCronStep("half-hour", fn () => $this->halfHourCronJob($config, $output));
			$this->runCronStep("five-minute", fn () => $this->fiveMinuteCronJob($config));
			$this->runCronStep("only-once", fn () => $this->onlyOnce());
			$this->runCronStep("after_cron", fn () => hook("after_cron"));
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
		$this->hostInfo();
		hook("after_five_minute_cron");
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
		$this->runCronStep("half-hour:after_half_hour_minute_cron", fn () => hook("after_half_hour_minute_cron"));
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
		$lastRun = (int) ($config["last_dailycron_invocation_time"] ?? 0);
		if ($now->hour < $startHour || ($lastRun > 0 && $now->isSameDay($now->copy()->setTimestamp($lastRun)))) {
			return null;
		}
		// Record the attempt before sending reminders or calling upstream modules.
		updateConfiguration("last_dailycron_invocation_time", $now->timestamp);
		$steps = [
			"before_daily_cron" => fn () => hook("before_daily_cron"),
			"invoice" => fn () => $this->invoice($config),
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
			"after_daily_cron" => fn () => hook("after_daily_cron"),
		];
		foreach ($steps as $step => $operation) {
			$this->runCronStep("daily:" . $step, $operation);
		}
	}
	public function onlyOnce()
	{
		foreach (["get_hot_order_only_once" => $this->getHotOrder(...), "update_dcim_only_once" => $this->updateDcim(...)] as $flag => $operation) {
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
	public function cancellations()
	{
		$cancels = \App\Support\ThinkDbBridge::name("cancel_requests")->field("id,relid")->where("type", "Immediate")->where("delete_time", 0)->select()->toArray();
		$host_logic = new \app\common\logic\Host();
		foreach ($cancels as $cancel) {
			$hid = $cancel["relid"];
			$host = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->find();
			if ($host["domainstatus"] != "Deleted") {
				$result = $host_logic->terminate($hid);
				$logic_run_map = new \app\common\logic\RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hid;
				$data_i["active_type_param"] = [$hid, "cron"];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 用户提交 - 删除 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 4);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 4);
					}
				} else {
					$data_i["description"] = " 用户提交 - 删除 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 4);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 4);
					}
				}
				if ($result["status"] == 200) {
					\App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $cancel["id"])->update(["delete_time" => time(), "status" => 1]);
				} else {
					\App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $cancel["id"])->update(["status" => 2]);
				}
			}
		}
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
	public function hostInfo()
	{
		$pushes = ThinkDbBridge::name("zjmf_pushhost")->field("id,host_id,num,url,post_data")
			->where("status", 0)->where("num", "<", 5)->select()->toArray();
		foreach ($pushes as $push) {
			$attempt = (int) $push["num"] + 1;
			$claimed = ThinkDbBridge::name("zjmf_pushhost")->where("id", $push["id"])
				->where("status", 0)->where("num", $push["num"])
				->update(["time" => time(), "num" => $attempt]);
			if ($claimed !== 1) {
				continue;
			}
			$data = json_decode($push["post_data"] ?? "", true);
			if (!is_array($data)) {
				continue;
			}
			if (HostSyncSignature::hasEnvelope($data)) {
				$stream = ThinkDbBridge::name("host")->where("id", $push["host_id"])->value("stream_info");
				$binding = json_decode($stream ?? "", true);
				$endpoint = $binding["downstream_url"] ?? null;
				$token = $binding["downstream_token"] ?? null;
				$boundId = $binding["downstream_id"] ?? null;
				$retryId = $data["id"] ?? null;
				if (!is_string($endpoint) || !is_string($token) || $push["url"] !== rtrim($endpoint, "/") . "/api/host/sync"
					|| (!is_int($boundId) && !is_string($boundId)) || (!is_int($retryId) && !is_string($retryId))
					|| (string) $boundId !== (string) $retryId
					|| ($data = HostSyncSignature::refreshForRetry($data, $token)) === null) {
					continue;
				}
			}
			try {
				$result = app(\App\Services\Http\LegacyHttpClient::class)->downstreamRequest($push["url"], $data);
				if (($result["status"] ?? null) == 200) {
					ThinkDbBridge::name("zjmf_pushhost")->where("id", $push["id"])
						->where("status", 0)->where("num", $attempt)->update(["status" => 1]);
				}
			} catch (\Throwable $e) {
				report($e);
			}
		}

		$hostQuery = ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.dcimid")
			->leftJoin("products b", "a.productid=b.id")->where("a.domainstatus", "Pending")
			->where("a.regdate", "<", time() - 300);
		$hosts = HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "resource")->select()->toArray();
		$createPending = [];
		$failures = new UpstreamProbeFailures("pending-host");
		foreach ($hosts as $host) {
			if (empty($host["dcimid"])) {
				$createPending[] = ["url" => "async_create", "data" => ["hid" => $host["id"], "is_admin" => false, "ip" => ""]];
				continue;
			}
			if (!function_exists("resourceCurl")) {
				continue;
			}
			$host = HostUpstreamBinding::apply($host);
			$supplierId = (int) $host["zjmf_api_id"];
			if ($failures->isOpen($supplierId)) {
				continue;
			}
			try {
				$result = HostUpstreamBinding::resourceCall($host, "/host/header", ["host_id" => $host["dcimid"]], 30, "GET");
			} catch (\Throwable $error) {
				report($error);
				$failures->record($supplierId, false);
				continue;
			}
			$success = ($result["status"] ?? null) == 200 && is_array($result["data"] ?? null);
			$failures->record($supplierId, $success);
			if (!$success) {
				continue;
			}
			$detail = $result["data"]["host_data"] ?? null;
			if (!is_array($detail) || ($detail["domainstatus"] ?? null) !== "Active") {
				continue;
			}
			$update = ["domainstatus" => "Active"] + HostUpstreamBinding::snapshot($host);
			foreach (["dedicatedip", "domain", "username", "os"] as $field) {
				if (is_string($detail[$field] ?? null)) {
					$update[$field] = $detail[$field];
				}
			}
			if (is_array($detail["assignedips"] ?? null)) {
				$update["assignedips"] = implode(",", array_filter($detail["assignedips"], "is_string"));
			} elseif (is_string($detail["assignedips"] ?? null)) {
				$update["assignedips"] = $detail["assignedips"];
			}
			if (is_string($detail["password"] ?? null)) {
				$update["password"] = cmf_encrypt($detail["password"]);
			}
			if (is_numeric($detail["port"] ?? null)) {
				$update["port"] = (int) $detail["port"];
			}
			if (is_numeric($detail["nextduedate"] ?? null) && $detail["nextduedate"] > 0) {
				$update["nextduedate"] = (int) $detail["nextduedate"];
			}
			$updated = ThinkDbBridge::name("host")->where("id", $host["id"])->where("dcimid", $host["dcimid"])
				->where("domainstatus", "Pending")->update($update);
			if ($updated === 1) {
				pushHostInfo($host["id"]);
			}
		}
		if ($createPending) {
			$auth = \de_authorize(configuration("zjmf_authorize"));
			if (!empty($auth["domain"])) {
				request()->queue_domain = $auth["domain"];
				asyncCurlMulti($createPending);
			}
		}
	}
	public function host($config)
	{
		$logic_host = app(Host::class);
		$logic_host->is_admin = true;
		$now = time();
		$logic_run_map = new \app\common\logic\RunMap();
		$model_host = new \app\common\model\HostModel();
		if (!empty($config["cron_host_suspend"])) {
			$time = intval($config["cron_host_suspend_time"]);
			$send = $config["cron_host_suspend_send"] ?? 0;
			$host = \App\Support\ThinkDbBridge::name("host")->field("id,uid,overideautosuspend,overidesuspenduntil")->whereIn("domainstatus", "Active")->where("nextduedate", ">", 0)->where("nextduedate", "<=", time() - $time * 24 * 3600)->where("billingcycle", "<>", "free")->select();
			$reason = lang("SERVICE_HAS_EXPIRED");
			if (!empty($host[0])) {
				foreach ($host as $v) {
					if ($v["overideautosuspend"] > 0 && $now < $v["overidesuspenduntil"]) {
						continue;
					}
					$result = $this->runHostExpiry($v, $config, $logic_host, false, $reason, $send);
					if ($result === null) {
						continue;
					}
					if ($result["status"] == 200) {
						active_log_final("产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "产品到期暂停 Host ID:{$v["id"]}成功";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
						$this->ad_log(1, 2, 1, $v["id"]);
						$logic_run_map->cronSuccess(time(), 1, $v["id"]);
					} else {
						active_log_final("产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "产品到期暂停 Host ID:{$v["id"]}失败。原因:{$result["msg"]}";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
						$this->ad_log(1, 2, 0, $v["id"]);
					}
				}
			} else {
				active_log_final("产品到期暂停 - 无到期产品", 0, 5);
			}
		}
		$invoice_logic = new \app\common\logic\Invoices();
		if (!empty($config["cron_host_terminate"])) {
			$product_type = array_keys(config("product_type"));
			if ($config["cron_host_terminate_high"]) {
				$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.suspend_time,b.type,a.nextduedate")->leftJoin("products b", "a.productid = b.id")->where(function (\think\db\Query $query) {
					$query->where("a.domainstatus", "Suspended")->whereOr("a.domainstatus", "Active");
				})->where("a.nextduedate", ">", 0)->select()->toArray();
				if (!empty($host[0])) {
					foreach ($host as $v) {
						foreach ($product_type as $vv) {
							if ($v["type"] == $vv) {
								$cron_name = "cron_host_terminate_time_{$vv}";
								$time = intval($config[$cron_name]);
								if ($v["nextduedate"] <= time() - $time * 24 * 3600) {
									$result1 = $this->runHostExpiry($v, $config, $logic_host, true);
									if ($result1 === null) {
										continue;
									}
									if ($result1["status"] == 200) {
										$invoice_logic->cancelInvoices($v["id"]);
										\App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $v["id"])->update(["delete_time" => time(), "status" => 1]);
										active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
										$data_i["host_id"] = $v["id"];
										$data_i["description"] = "产品到期删除 Host ID:{$v["id"]}成功";
										$data_i["active_type_param"] = [$v["id"], "cron"];
										$is_zjmf = $model_host->isZjmfApi($v["id"]);
										if ($is_zjmf) {
											$logic_run_map->saveMap($data_i, 1, 400, 4);
										}
										if (!$is_zjmf) {
											$logic_run_map->saveMap($data_i, 1, 100, 4);
										}
										$this->ad_log(4, 4, 1, $v["id"]);
										$logic_run_map->cronSuccess(time(), 4, $v["id"]);
									} else {
										active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result1["msg"], $v["uid"], 5);
										$data_i["host_id"] = $v["id"];
										$data_i["description"] = "产品到期删除 Host ID:{$v["id"]}失败。原因:{$result1["msg"]}";
										$data_i["active_type_param"] = [$v["id"], "cron"];
										$is_zjmf = $model_host->isZjmfApi($v["id"]);
										if ($is_zjmf) {
											$logic_run_map->saveMap($data_i, 0, 400, 4);
										}
										if (!$is_zjmf) {
											$logic_run_map->saveMap($data_i, 0, 100, 4);
										}
										$this->ad_log(4, 4, 0, $v["id"]);
									}
								}
							}
						}
					}
				} else {
					active_log_final("产品到期后删除 - 无到期产品", 0, 5);
				}
			} else {
				$time = intval($config["cron_host_terminate_time"]);
				$host = \App\Support\ThinkDbBridge::name("host")->field("id,uid")->where(function (\think\db\Query $query) {
					$query->where("domainstatus", "Suspended")->whereOr("domainstatus", "Active");
				})->where("nextduedate", ">", 0)->where("nextduedate", "<=", time() - $time * 24 * 3600)->select()->toArray();
				if (!empty($host[0])) {
					foreach ($host as $v) {
						$result1 = $this->runHostExpiry($v, $config, $logic_host, true);
						if ($result1 === null) {
							continue;
						}
						if ($result1["status"] == 200) {
							$invoice_logic->cancelInvoices($v["id"]);
							\App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $v["id"])->update(["delete_time" => time(), "status" => 1]);
							active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
							$data_i["host_id"] = $v["id"];
							$data_i["description"] = "产品到期删除 Host ID:{$v["id"]}成功";
							$data_i["active_type_param"] = [$v["id"], "cron"];
							$is_zjmf = $model_host->isZjmfApi($v["id"]);
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 400, 4);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 100, 4);
							}
							$this->ad_log(4, 4, 1, $v["id"]);
							$logic_run_map->cronSuccess(time(), 4, $v["id"]);
						} else {
							active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result1["msg"], $v["uid"], 5);
							$data_i["host_id"] = $v["id"];
							$data_i["description"] = "产品到期删除 Host ID:{$v["id"]}失败。原因:{$result1["msg"]}";
							$data_i["active_type_param"] = [$v["id"], "cron"];
							$is_zjmf = $model_host->isZjmfApi($v["id"]);
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 400, 4);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 100, 4);
							}
							$this->ad_log(4, 4, 0, $v["id"]);
						}
					}
				} else {
					active_log_final("产品到期后删除 - 无到期产品", 0, 5);
				}
			}
		}
	}

	private function runHostExpiry(array $candidate, array $config, Host $module, bool $terminate, string $reason = "", $send = 0): ?array
	{
		$hostId = (int) $candidate["id"];
		$uid = (int) $candidate["uid"];
		$invoiceIds = $this->hostRenewalInvoiceIds($hostId, $uid);
		$declined = null;

		try {
			return ThinkDbBridge::transaction(function () use ($hostId, $uid, $invoiceIds, $config, $module, $terminate, $reason, $send, &$declined) {
				// Payment and renewal take the invoice lock before the host lock.
				$invoices = ThinkDbBridge::name("invoices")
					->whereIn("id", $invoiceIds)->where("uid", $uid)->where("delete_time", 0)->order("id", "asc")->lock()->select()->toArray();
				$host = ThinkDbBridge::name("host")->where("id", $hostId)->lock()->find();
				if (!$host || (int) $host["uid"] !== $uid || !$this->hostStillExpired($host, $config, $terminate)) {
					return null;
				}
				// A newly linked invoice can be checked on the next pass with the correct lock order.
				$currentInvoiceIds = $this->hostRenewalInvoiceIds($hostId, $uid);
				if (array_diff($currentInvoiceIds, $invoiceIds)) {
					return null;
				}
				$paidIds = [];
				$payableIds = [];
				$combination = app(InvoiceCombination::class);
				foreach ($invoices as $invoice) {
					if (!in_array((int) $invoice["id"], $currentInvoiceIds, true)) {
						continue;
					}
					if ($invoice["status"] === "Paid" || $invoice["payment_status"] === "Paid") {
						$paidIds[] = $invoice["id"];
					} elseif (in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true)) {
						if ($terminate && $combination->isReserved($invoice)) {
							return null;
						}
						$payableIds[] = $invoice["id"];
					}
				}
				if ($paidIds && ThinkDbBridge::name("invoice_items")->alias("i")->join("renew_cycle r", "i.id = r.relid")
					->whereIn("i.invoice_id", $paidIds)->where("i.uid", $uid)->where("i.type", "renew")->where("i.rel_id", $hostId)
					->where("i.delete_time", 0)->where("r.delete_time", 0)->where("r.status", "Pending")
					->where(function (\think\db\Query $query) use ($host) {
						// Legacy automatic renewal advanced the term without updating the cycle record.
						$query->where("r.paid", "Y")->whereOr("r.expire_time", ">=", $host["nextduedate"]);
					})->value("i.id")) {
					return null;
				}
				if (!$terminate || !$payableIds) {
					return $terminate ? $module->terminate($hostId, "cron") : $module->suspend($hostId, "due", $reason, $send);
				}

				// Failure to cancel a payable renewal must abort before the irreversible module call.
				$cancelled = ThinkDbBridge::name("invoices")->whereIn("id", $payableIds)->where("delete_time", 0)
					->whereIn("status", InvoiceBalance::PAYABLE_STATUSES)->update(["status" => "Cancelled", "update_time" => time()]);
				if ($cancelled !== count($payableIds)) {
					throw new \RuntimeException("Expiry renewal invoices changed before cancellation");
				}
				$result = $module->terminate($hostId, "cron");
				if ($result["status"] != 200) {
					$declined = $result;
					throw new \RuntimeException("Expiry termination failed");
				}
				return $result;
			});
		} catch (\Throwable $e) {
			if ($declined !== null) {
				return $declined;
			}
			report($e);
			return ["status" => 406, "msg" => "产品到期操作结果待确认"];
		}
	}

	private function hostRenewalInvoiceIds(int $hostId, int $uid): array
	{
		$payableOrPaid = [...InvoiceBalance::PAYABLE_STATUSES, "Paid"];
		$ids = ThinkDbBridge::name("invoice_items")->alias("i")->join("invoices b", "i.invoice_id = b.id")
			->where("i.uid", $uid)->where("i.type", "renew")->where("i.rel_id", $hostId)->where("i.delete_time", 0)
			->where("b.delete_time", 0)->whereIn("b.status", $payableOrPaid)->column("i.invoice_id");
		return array_map("intval", array_unique($ids));
	}

	private function hostStillExpired(array $host, array $config, bool $terminate): bool
	{
		$now = time();
		if ($host["nextduedate"] <= 0) {
			return false;
		}
		if (!$terminate) {
			return $host["domainstatus"] === "Active" && $host["billingcycle"] !== "free"
				&& $host["nextduedate"] <= $now - (int) $config["cron_host_suspend_time"] * 86400
				&& ($host["overideautosuspend"] <= 0 || $host["overidesuspenduntil"] <= $now);
		}
		if (!in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
			return false;
		}
		$key = "cron_host_terminate_time";
		if ($config["cron_host_terminate_high"]) {
			$type = ThinkDbBridge::name("products")->where("id", $host["productid"])->value("type");
			if ($type === null || !array_key_exists($type, config("product_type"))) {
				return false;
			}
			$key .= "_{$type}";
		}
		return $host["nextduedate"] <= $now - (int) ($config[$key] ?? 0) * 86400;
	}

	public function invoice($config)
	{
		$recharge = $config["cron_invoice_recharge_delete"];
		$time = $config["cron_invoice_recharge_delete_time"];
		$start_time = 0;
		$end_time = time() - $time * 24 * 3600;
		if (!empty($recharge)) {
			$ids = \App\Support\ThinkDbBridge::name("invoices")->where("type", "recharge")->where("status", "Unpaid")->where("create_time", ">=", $start_time)->where("create_time", "<=", $end_time)->where("delete_time", 0)->column("id");
			if ($ids) {
				$res = \App\Support\ThinkDbBridge::name("invoices")->where("type", "recharge")->where("status", "Unpaid")->where("create_time", ">=", $start_time)->where("create_time", "<=", $end_time)->where("delete_time", 0)->delete();
				$str = [];
				foreach ($ids as $key => $value) {
					$str[] = "Invoice ID:" . $value;
				}
				if ($res) {
					active_log_final("未付款充值账单 - User ID:" . $res["uid"] . "删除未付款充值账单" . implode(", ", $str) . "成功", $res["uid"], 5);
				} else {
					active_log_final("未付款充值账单 - User ID:" . $res["uid"] . "删除未付款充值账单" . implode(", ", $str) . "失败", $res["uid"], 5);
				}
			} else {
				active_log_final("未付款充值账单 - 无未付款充值账单", 0, 5);
			}
		}
		$days = $config["cron_invoice_create_default_days"];
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.initiative_renew,a.nextduedate")->leftJoin("clients b", "a.uid=b.id")->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate", ">", 0)->where("a.nextduedate", "<=", strtotime(date("Y-m-d")) + $days * 24 * 3600 + 86400)->where("a.billingcycle", "<>", "free")->where("a.billingcycle", "<>", "onetime")->where("a.billingcycle", "<>", "ontrial")->select()->toArray();
		if (!empty($host[0])) {
			$invoice = new \app\common\logic\Invoices();
			foreach ($host as $v) {
				if (checkHostIsCancel($v["id"])) {
					continue;
				}
				$result = $invoice->createRenew($v["id"], $v["initiative_renew"], true, (int) $v["nextduedate"]);
				if ($result["status"] == 200) {
					$this->ad_log(13, 0, 1);
				}
			}
		} else {
			active_log_final("续费账单 - 无续费账单", 0, 5);
		}
		if ($config["cron_invoice_pay_email"] > 0 && $config["cron_invoice_unpaid_email"] > 0) {
			$day = $config["cron_invoice_unpaid_email"];
			$host_second = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.initiative_renew,a.uid,p.name,a.domain,a.nextinvoicedate,a.create_time,a.nextduedate")->leftJoin("clients b", "a.uid=b.id")->join("products p", "p.id=a.productid")->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate", ">=", strtotime(date("Y-m-d")) + $day * 24 * 3600)->where("a.nextduedate", "<=", strtotime(date("Y-m-d")) + $day * 24 * 3600 + 86400 - 1)->where("a.billingcycle", "<>", "free")->where("a.billingcycle", "<>", "onetime")->where("a.billingcycle", "<>", "ontrial")->select()->toArray();
			if (!empty($host_second[0])) {
				$email = new \app\common\logic\Email();
				foreach ($host_second as $vv) {
					if (!cancelRequest($vv["id"])) {
						$result = $email->sendEmailBase($vv["id"], "产品到期续费提示(第二次)", "invoice", true);
						$message_template_type = array_column(config("message_template_type"), "id", "name");
						$sms = new \app\common\logic\Sms();
						$client = check_type_is_use($message_template_type[strtolower("second_renew_product_reminder")], $vv["uid"], $sms);
						if ($client) {
							$params = ["product_name" => $vv["name"], "hostname" => $vv["domain"], "product_end_time" => date("Y-m-d H:i:s", $vv["nextduedate"]), "product_terminate_time" => date("Y-m-d H:i:s", $vv["nextduedate"])];
							$sms->sendSms($message_template_type[strtolower("second_renew_product_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $vv["uid"]);
						}
						if ($result) {
							active_log_final("账单未付款提醒 -  User ID:" . $vv["uid"] . "产品#Host ID:" . $vv["id"] . "发送邮件成功", $vv["uid"], 5);
							$this->ad_log(12, 0, 1);
						} else {
							active_log_final("账单未付款提醒 -  User ID:" . $vv["uid"] . "产品#Host ID:" . $vv["id"] . "发送邮件失败", $vv["uid"], 5);
						}
					}
				}
			} else {
				active_log_final("账单未付款提醒 - 无续费产品", 0, 5);
			}
		}
		if (!empty($config["cron_invoice_pay_email"])) {
			if ($config["cron_invoice_third_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 2);
			}
			if ($config["cron_invoice_second_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 1);
			}
			if ($config["cron_invoice_first_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 0);
			}
		}
	}
	private function invoiceDueSend($config, $times = 0)
	{
		if ($times == 0) {
			$str = "first";
		} elseif ($times == 1) {
			$str = "second";
		} else {
			$str = "third";
		}
		$day = $config["cron_invoice_{$str}_overdue_email"];
		$before_day_start_time = strtotime("-{$day} days", strtotime(date("Y-m-d")));
		$before_day_end_time = strtotime("+1 days -1 seconds", $before_day_start_time);
		$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid,f.id as hostid,p.name,f.domain,e.create_time")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->leftJoin("orders e", "e.invoiceid = b.id")->leftJoin("host f", "e.id = f.orderid")->leftJoin("products p", "p.id = f.productid")->withAttr("total", function ($value, $data) {
			return $value . $data["suffix"];
		})->where("b.status", "Unpaid")->where("b.due_time", "<=", $before_day_end_time)->where("b.due_email_times", $times)->where("b.delete_time", 0)->select()->toArray();
		if (!empty($host[0])) {
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$hostids = [];
			foreach ($host as $v) {
				if ($times == 0) {
					$times_zh = "First";
					$email_name = "订单未支付提示(第一次)";
				} elseif ($times == 1) {
					$times_zh = "Second";
					$email_name = "订单未支付提示(第二次)";
				} else {
					$email_name = "订单未支付提示(第三次)";
					$times_zh = "Third";
				}
				if ($v["hostid"]) {
					$email = new \app\common\logic\Email();
					$result = $email->sendEmailBase($v["hostid"], $email_name, "invoice", true);
					$smsType = $message_template_type[strtolower($times_zh . "_Invoice_Payment_Reminder")] ?? null;
					if ($smsType !== null) {
						$sms = new \app\common\logic\Sms();
						$client = check_type_is_use($smsType, $v["uid"], $sms);
						if ($client) {
							$params = ["product_first_time" => date("Y-m-d", (int) $v["create_time"]), "product_name" => $v["name"], "hostname" => $v["domain"]];
							$sms->sendSms($smsType, $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
						}
					}
					if ($result) {
						active_log_final("账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒成功", $v["uid"], 5);
						\App\Support\ThinkDbBridge::name("invoices")->where("id", $v["id"])->where("delete_time", 0)->where("due_email_times", $times)->setInc("due_email_times");
						$this->ad_log(12, 0, 1);
					} else {
						active_log_final("账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒失败", $v["uid"], 5);
					}
				} else {
					$hostids[] = $v["id"];
				}
			}
			if (count($host) == count($hostids)) {
				active_log_final("账单逾期提醒 - 无第" . ($times + 1) . "次逾期提醒账单", 0, 5);
			}
		} else {
			active_log_final("账单逾期提醒 - 无第" . ($times + 1) . "次逾期提醒账单", 0, 5);
		}
	}
	public function ticket($config)
	{
		$hour = $config["cron_ticket_close_time"];
		if ($hour > 0) {
			$tickets = \App\Support\ThinkDbBridge::name("ticket")->field("tid,id,uid")->where("status", "<>", 4)->where("status", 2)->where("last_reply_time", ">", 0)->where("last_reply_time", "<=", time() - $hour * 3600)->select()->toArray();
			$id = array_column($tickets, "id") ?: [];
			if (!empty($id)) {
				$result = \App\Support\ThinkDbBridge::name("ticket")->whereIn("id", $id)->update(["status" => 4, "update_time" => time()]);
				if ($result) {
					foreach ($id as $v) {
						$email_logic = new \app\common\logic\Email();
						$email_logic->sendEmailBase($v, "工单自动关闭提醒", "support", true);
					}
					foreach ($tickets as $key => $value) {
						active_log_final("关闭工单:工单未回复,自动关闭成功#Ticket ID:" . $value["tid"] . " - User ID:" . $value["uid"], $value["uid"], 5);
						$this->ad_log(9, 0, 1);
					}
				} else {
					active_log_final("自动关闭工单 - 关闭工单" . implode(",", $id) . "失败", 0, 5);
				}
			} else {
				active_log_final("账单逾期提醒 - 无需要关闭工单", 0, 5);
			}
		}
	}
	public function order($config)
	{
		$staleBefore = time() - 7200;
		$abandoned = \App\Support\ThinkDbBridge::name("invoices")->where("type", "<>", "credit_limit")
			->where("status", "Unpaid")->where("payment_status", "<>", "Paid")->where("is_delete", 1)->where("delete_time", 0)
			->where("create_time", "<", $staleBefore)->column("id");
		foreach ($abandoned as $invoiceId) {
			\App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $staleBefore): void {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)
					->where("type", "<>", "credit_limit")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
					->where("is_delete", 1)->where("delete_time", 0)->where("create_time", "<", $staleBefore)->lock()->find();
				if (!$invoice) {
					return;
				}
				self::restoreUnpaidInvoiceBalance($invoice);
				app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($invoice);
				\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->delete();
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->delete();
			});
		}

		$day = (int) $config["cron_order_unpaid_time"];
		if ($config["cron_order_unpaid_time_high"] != 1 || $day <= 0) {
			return;
		}
		$delete = $config["cron_order_unpaid_action"] === "Delete";
		$cutoff = strtotime("tomorrow -{$day} days") - 1;
		$invoiceIds = \App\Support\ThinkDbBridge::name("orders")->alias("a")
			->join("invoices b", "a.invoiceid = b.id")->where("a.create_time", "<=", $cutoff)
			->where("a.delete_time", 0)->where("b.delete_time", 0)->where("b.type", "<>", "credit_limit")
			->where("b.status", "Unpaid")->where("b.payment_status", "<>", "Paid")->column("b.id");

		foreach (array_unique($invoiceIds) as $invoiceId) {
			$orders = $this->closeUnpaidOrders((int) $invoiceId, $cutoff, $delete);
			foreach ($orders as $order) {
				$action = $delete ? "删除" : "取消";
				active_log_final("{$action}未付款订单成功 -#Order ID:{$order["id"]} - User ID:{$order["uid"]}", $order["uid"], 5);
				$this->ad_log(6, 0, 1, $order["id"]);
			}
		}
	}
	private function closeUnpaidOrders(int $invoiceId, int $cutoff, bool $delete): array
	{
		return \App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $cutoff, $delete): array {
			$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("delete_time", 0)
				->where("type", "<>", "credit_limit")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")->lock()->find();
			if (!$invoice || app(InvoiceCombination::class)->isReserved($invoice)) {
				return [];
			}
			$orders = \App\Support\ThinkDbBridge::name("orders")->where("invoiceid", $invoiceId)
				->where("delete_time", 0)->order("id")->lock()->select()->toArray();
			if (!$orders || max(array_column($orders, "create_time")) > $cutoff) {
				return [];
			}
			$orderIds = array_column($orders, "id");
			$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("orderid", $orderIds)
				->field("id,productid,domainstatus")->order("id")->lock()->select()->toArray();
			self::restoreUnpaidInvoiceBalance($invoice);
			app(\App\Services\Logic\DcimAddOnCancellation::class)->releasePendingReservation($invoice);
			$hostIds = array_column($hosts, "id");
			$releasedProductIds = array_column(array_filter($hosts, static fn (array $host): bool => in_array($host["domainstatus"], ["Pending", "Active", "Suspended"], true)), "productid");
			$now = time();

			if ($delete) {
				$customFieldIds = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")
					->whereIn("relid", array_column($hosts, "productid"))->column("id");
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $customFieldIds)->whereIn("relid", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("host_config_options")->whereIn("relid", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hostIds)->delete();
				\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["delete_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["delete_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["delete_time" => $now]);
			} else {
				\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["status" => "Cancelled", "update_time" => $now]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["status" => "Cancelled", "update_time" => $now]);
				\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hostIds)->whereNotIn("domainstatus", ["Cancelled", "Deleted"])
					->update(["domainstatus" => "Cancelled"]);
			}
			$quantities = array_count_values($releasedProductIds);
			ksort($quantities);
			foreach ($quantities as $productId => $quantity) {
				\App\Support\ThinkDbBridge::name("products")->where("id", $productId)->where("stock_control", 1)->setInc("qty", $quantity);
			}
			return $orders;
		});
	}
	private static function restoreUnpaidInvoiceBalance(array $invoice): void
	{
		if (bccomp((string) ($invoice["credit"] ?? 0), "0", 2) > 0 && !(new \App\Services\Logic\InvoiceBalance())->remove($invoice)) {
			throw new \RuntimeException("未付款账单余额退回失败");
		}
	}
	public function unCertifi($config)
	{
		$use = $config["certifi_is_stop"];
		$day = intval($config["certifi_stop_day"]);
		$certifi_open = intval($config["certifi_open"]);
		if (!empty($use) && $day >= 0 && $certifi_open == 1) {
			$before_day_start_time = strtotime("-{$day} days", strtotime(date("Y-m-d")));
			$before_day_end_time = strtotime("+1 days -1 seconds", $before_day_start_time);
			$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("domainstatus", "Active")->where("regdate", "<=", $before_day_end_time)->select()->toArray();
			$hids = [];
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			foreach ($hosts as $host) {
				$uid = $host["uid"];
				if (!checkCertify($uid)) {
					$hids[] = $host["id"];
					$host_logic = new \app\common\logic\Host();
					$host_logic->is_admin = true;
					$res = $host_logic->suspend($host["id"], "uncertifi", "未实名认证");
					if ($res["status"] == 200) {
						$email = new \app\common\logic\Email();
						$email->sendEmailBase($host["id"], "未实名暂停提示", "product", true);
						$message_template_type = array_column(config("message_template_type"), "id", "name");
						$tmp = \App\Support\ThinkDbBridge::name("host")->field("uid,productid,domain,billingcycle,regdate")->where("id", $host["id"])->find();
						$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $tmp["productid"])->find();
						$sms = new \app\common\logic\Sms();
						$client = check_type_is_use($message_template_type[strtolower("uncertify_reminder")], $tmp["uid"], $sms);
						if ($client && $tmp["billingcycle"] != "free") {
							$params = ["product_name" => $product["name"], "hostname" => $tmp["domain"], "product_end_time" => date("Y-m-d H:i:s", $tmp["regdate"])];
							$sms->sendSms($message_template_type[strtolower("uncertify_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $tmp["uid"]);
						}
						active_log_final("未实名客户产品暂停 - 暂停 Host ID:{$host["id"]}的产品成功", $host["uid"], 5);
						$data_i["host_id"] = $host["id"];
						$data_i["description"] = "未实名客户产品暂停 Host ID:{$host["id"]}成功";
						$data_i["active_type_param"] = [$host["id"], "uncertifi", "未实名认证", 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
						$this->ad_log(2, 2, 1, $host["id"]);
						$logic_run_map->cronSuccess(time(), 2, $host["id"]);
					} else {
						active_log_final("未实名客户产品暂停 - 暂停 Host ID:{$host["id"]}的产品失败,失败原因:" . $res["msg"], $host["uid"], 5);
						$data_i["host_id"] = $host["id"];
						$data_i["description"] = "未实名客户产品暂停 Host ID:{$host["id"]}失败。原因:{$res["msg"]}";
						$data_i["active_type_param"] = [$host["id"], "uncertifi", "未实名认证", 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
						$this->ad_log(2, 2, 0, $host["id"]);
					}
				}
			}
		}
	}
	public function updateCommission()
	{
		app(\App\Services\Logic\AffiliateCommissionSettlement::class)->confirmAll(static function (int $uid, string $before, string $after): void {
			active_log_final("更新用户可提现余额余额: " . $before . " 改为 :" . $after, $uid, 5);
		});
	}
	public function autoReply()
	{
		$ticket = \App\Support\ThinkDbBridge::name("ticket")->where("is_auto_reply", 0)->select()->toArray();
		foreach ($ticket as $key => $value) {
			$ticket_deliver = \App\Support\ThinkDbBridge::name("ticket_deliver")->alias("a")->leftJoin("ticket_deliver_products b", "b.tdid = a.id")->leftJoin("ticket_deliver_department c", "c.tdid=b.tdid")->leftJoin("ticket d", "d.dptid=c.dptid")->leftJoin("host e", "e.id=d.host_id")->leftJoin("products f", "f.id=e.productid")->leftJoin("ticket_department_upstream g", "g.dptid=c.dptid AND f.zjmf_api_id=g.api_id")->field("a.is_open_auto_reply,a.bz,a.id")->where("e.productid=b.pid")->where("d.id", $value["id"])->find();
			$td = \App\Support\ThinkDbBridge::name("ticket_department")->where("id", $value["dptid"])->find();
			if (!empty($ticket_deliver["id"])) {
				$td["is_open_auto_reply"] = $ticket_deliver["is_open_auto_reply"];
				$td["bz"] = $ticket_deliver["bz"];
			}
			if ($td["is_open_auto_reply"] == 1) {
				if ($td["time_type"] == 1) {
					$td["minutes"] = $td["minutes"] * 60;
				}
				if ($value["create_time"] + $td["minutes"] <= time()) {
					$data["tid"] = $value["id"];
					$data["uid"] = intval($value["uid"]);
					$data["create_time"] = time();
					$data["content"] = $td["bz"];
					$data["admin_id"] = 1;
					$data["admin"] = "admin";
					$data["attachment"] = "";
					\App\Support\ThinkDbBridge::name("ticket_reply")->insertGetId($data);
					\App\Support\ThinkDbBridge::name("ticket")->where("id", $data["tid"])->update(["is_auto_reply" => 1, "admin_unread" => 1, "last_reply_time" => time()]);
					active_log_final(sprintf("自动回复工单成功#User ID:%d - Ticket ID:%s - %s", $value["uid"], $value["tid"], $value["title"]), $value["uid"], 5);
				}
			}
		}
	}
	public function dcimFlowCls()
	{
		$time = time();
		$date = date("Y-m-d");
		$month = date("Y-m-01");
		$today = strtotime(date("Y-m-d 00:00:00"));
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.dcimid,a.regdate,a.nextduedate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->leftJoin("dcim_servers d", "a.serverid=d.serverid")->leftJoin("dcim_percent e", "a.id=e.hostid")->where("c.server_type", "dcim")->where("a.dcimid", ">", 0)->where("a.domainstatus=\"Active\" OR a.domainstatus=\"Suspended\"")->where("a.nextduedate=0 OR a.nextduedate>" . $time);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcim");
		HostUpstreamBinding::where($hostQuery, "a", "b", "config_option1", "rent");
		$host = $hostQuery->select()->toArray();
		$dcim = new \app\common\logic\Dcim();
		foreach ($host as $v) {
			$dcim->init($v);
			if ($v["bill_type"] == "last_30days") {
				$diff = $today - $v["regdate"];
				$diff = floor($diff / 24 / 3600 / 30) - 1;
				$i = $diff >= 1 ? $diff : 1;
				$max = $i + 30;
				while ($i < $max) {
					$target = date("Y-m-d", strtotime(date("Y-m-d", $v["regdate"]) . " +" . $i . " month"));
					if ($target == $date) {
						$result = $dcim->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"]);
						$logic_run_map = new \app\common\logic\RunMap();
						$data_i = [];
						$data_i["host_id"] = $v["id"];
						$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"]];
						if ($result["status"] == 200) {
							$data_i["description"] = "DCIM流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品成功";
							$logic_run_map->saveMap($data_i, 1, 100, 7);
							$this->ad_log(7, 7, 1, $v["id"]);
							$logic_run_map->cronSuccess(time(), 7, $v["id"]);
						} else {
							$data_i["description"] = "DCIM流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
							$logic_run_map->saveMap($data_i, 0, 100, 7);
							$this->ad_log(7, 7, 0, $v["id"]);
						}
					}
					$i++;
				}
			} else {
				if ($date == $month) {
					$result = $dcim->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$data_i = [];
					$data_i["host_id"] = $v["id"];
					$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"]];
					if ($result["status"] == 200) {
						$data_i["description"] = "DCIM流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品成功";
						$logic_run_map->saveMap($data_i, 1, 100, 7);
						$this->ad_log(7, 7, 1, $v["id"]);
						$logic_run_map->cronSuccess(time(), 7, $v["id"]);
					} else {
						$data_i["description"] = "DCIM流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						$logic_run_map->saveMap($data_i, 0, 100, 7);
						$this->ad_log(7, 7, 0, $v["id"]);
					}
				}
			}
		}
	}
	public function updateDcimOs()
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("server_type", "dcim")->select()->toArray();
		$data = [];
		foreach ($server_info as $v) {
			$protocol = $v["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $v["hostname"];
			if (!empty($v["port"])) {
				$url .= ":" . $v["port"];
			}
			$data[$v["id"]] = ["url" => $url . "/index.php?m=api&a=getAllMirrorOs", "data" => ["username" => $v["username"], "password" => aesPasswordDecode($v["password"]) ?? ""]];
		}
		if (!empty($data)) {
			$res = batch_curl_post($data, 15);
			foreach ($res as $k => $v) {
				if ($v["http_code"] == 200 && $v["data"]["status"] == "success") {
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->update(["os" => json_encode($v["data"]["data"]) ?? ""]);
				}
			}
		}
	}
	public function updateDcimArea()
	{
		$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("server_type", "dcim")->select()->toArray();
		$data = [];
		foreach ($server_info as $v) {
			$protocol = $v["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $v["hostname"];
			if (!empty($v["port"])) {
				$url .= ":" . $v["port"];
			}
			$data[$v["id"]] = ["url" => $url . "/index.php?m=api&a=getArea", "data" => ["username" => $v["username"], "password" => aesPasswordDecode($v["password"]) ?? ""]];
		}
		if (!empty($data)) {
			$res = batch_curl_post($data, 15);
			foreach ($res as $k => $v) {
				if ($v["http_code"] == 200 && $v["status"] == 200 && empty($v["data"]["status"]) && !empty($v["data"])) {
					$area = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->value("area");
					if (!empty($area)) {
						$area = json_decode($area, true);
						$area = is_array($area) ? $area : [];
						$area_name = [];
						foreach ($area as $kk => $vv) {
							if (is_array($vv) && isset($vv["id"])) {
								$area_name[$vv["id"]] = \strval($vv["name"] ?? "");
							}
						}
						foreach ($v["data"] as $kk => $vv) {
							$v["data"][$kk]["name"] = $area_name[$vv["id"]] ?? "";
						}
					} else {
						foreach ($v["data"] as $kk => $vv) {
							$v["data"][$kk]["name"] = "";
						}
					}
					\App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $k)->update(["area" => json_encode($v["data"]) ?? ""]);
				}
			}
		}
	}
	public function updateHostFlow()
	{
		$time = time();
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.serverid,a.dcimid,a.regdate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->leftJoin("dcim_servers d", "a.serverid=d.serverid")->leftJoin("dcim_percent e", "a.id=e.hostid")->where("c.server_type", "dcim")->where("a.dcimid", ">", 0)->where("a.domainstatus", "Active")->where("a.nextduedate=0 OR a.nextduedate>" . $time);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcim");
		HostUpstreamBinding::where($hostQuery, "a", "b", "config_option1", "rent");
		$host = $hostQuery->select()->toArray();
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$email = new \app\common\logic\Email();
		$email->is_admin = true;
		foreach ($host as $v) {
			$dcim->init($v);
			$res = $dcim->serverDetailflowData($v["id"], $v["dcimid"]);
			if ($res["status"] == "success") {
				$bill_type = $v["bill_type"] ?: "month";
				if ($res["limit"] != 0) {
					$res["limit"] = $res["limit"] + $res["temp_traffic"];
				}
				$update["bwlimit"] = \intval($res["limit"]);
				$update["bwusage"] = round(str_replace("GB", "", $res["data"][$bill_type][$res["type"]]), 2);
				$update["lastupdate"] = $time;
				\App\Support\ThinkDbBridge::name("host")->where("id", $v["id"])->update($update);
				$data = $res["data"];
				$now_percent = str_replace("%", "", $data[$bill_type]["used_percent"]);
				$flow_remind = json_decode($v["flow_remind"] ?? "", true);
				if (is_array($flow_remind)) {
					$template = 0;
					$over = false;
					$set_over_percent = 0;
					foreach ($flow_remind as $threshold) {
						if ($threshold["percent"] < $now_percent && $threshold["percent"] >= $set_over_percent) {
							$over = true;
							$template = $threshold["tid"];
							$set_over_percent = $threshold["percent"];
						}
					}
					$alreadySent = $v["percent"] == $set_over_percent && $v["send_email"] == 1;
					if ($over && !$alreadySent) {
						$result = $email->sendEmail($template, $v["id"]);
						$sent = $result === true || ($result["status"] ?? null) === "success";
						if ($sent) {
							$template_name = \App\Support\ThinkDbBridge::name("email_templates")->where("id", $template)->value("name");
							$description = "流量使用超过{$set_over_percent}%, 邮件发送成功, 模板{$template_name} - Host ID:{$v["id"]}";
						} else {
							$description = "流量使用超过{$set_over_percent}%, 邮件发送失败 - Host ID:{$v["id"]}";
						}
						active_log_final($description, $v["uid"], 5);
						$is_set = \App\Support\ThinkDbBridge::name("dcim_percent")->where("hostid", $v["id"])->find();
						$reminder = ["percent" => $set_over_percent, "send_email" => (int) $sent];
						if (!empty($is_set)) {
							\App\Support\ThinkDbBridge::name("dcim_percent")->where("hostid", $v["id"])->update($reminder);
						} else {
							\App\Support\ThinkDbBridge::name("dcim_percent")->insert(["hostid" => $v["id"]] + $reminder);
						}
					}
				}
				if ($now_percent >= 100) {
					$dcim->overTraffic($v["id"], $v["dcimid"], $bill_type);
				}
			}
		}
	}
	public function updateDcimCloudHostFlow()
	{
		$time = time();
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->where("a.dcimid", ">", 0)->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate=0 OR a.nextduedate>" . $time);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcimcloud");
		$host_count = $hostQuery->count();
		$pagelimit = 50;
		$dcimcloud_hostflow = intval(configuration("cron_update_dcimcloud_hostflow")) ?? 1;
		$page_sum = ceil($host_count / $pagelimit);
		if ($dcimcloud_hostflow <= 0 || $page_sum < $dcimcloud_hostflow) {
			$dcimcloud_hostflow = 1;
		}
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.serverid,a.dcimid,a.regdate,a.domainstatus,a.suspendreason,c.hostname,c.username,c.password,c.secure,c.port,c.accesshash")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->where("a.dcimid", ">", 0)->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate=0 OR a.nextduedate>" . $time)->page($dcimcloud_hostflow, $pagelimit);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcimcloud");
		$host = $hostQuery->select()->toArray();
		$page = $dcimcloud_hostflow + 1;
		updateConfiguration("cron_update_dcimcloud_hostflow", $page);
		$dcimcloud = new \app\common\logic\DcimCloud();
		$dcimcloud->is_admin = true;
		$serverid = array_unique(array_column($host, "serverid"));
		$token = [];
		foreach ($serverid as $k => $v) {
			$dcimcloud->setUrl($v);
			$access_token = $dcimcloud->login();
			if (!empty($access_token)) {
				$token[$v] = $access_token;
			}
		}
		$host_obj = new \app\common\logic\Host();
		$data = [];
		$host_status = [];
		foreach ($host as $v) {
			if (!empty($token[$v["serverid"]])) {
				$url = $v["secure"] == 1 ? "https://" : "http://";
				$url .= $v["hostname"];
				if (!empty($v["port"])) {
					$url .= ":" . $v["port"];
				}
				$host_status[$v["id"]]["domainstatus"] = $v["domainstatus"];
				$host_status[$v["id"]]["suspendreason"] = $v["suspendreason"];
				$data[$v["id"]] = ["url" => $url . "/v1/net_info?host_id=" . $v["dcimid"], "data" => [], "header" => ["access-token: " . $token[$v["serverid"]]]];
			}
		}
		$res = batch_curl($data, "GET", 300);
		foreach ($res as $k => $v) {
			if ($v["status"] == 200 && $v["http_code"] == 200 && !empty($v["data"]["meta"])) {
				if ($v["data"]["meta"]["traffic_quota"] != 0) {
					$v["data"]["meta"]["traffic_quota"] += $v["data"]["meta"]["tmp_traffic"];
				}
				$update["bwlimit"] = \intval($v["data"]["meta"]["traffic_quota"]);
				$usage = 0;
				if ($v["data"]["meta"]["traffic_type"] == 1) {
					$usage = round($v["data"]["info"]["30_day"]["accept"] / pow(1024, 3), 2);
				} elseif ($v["data"]["meta"]["traffic_type"] == 2) {
					$usage = round($v["data"]["info"]["30_day"]["send"] / pow(1024, 3), 2);
				} elseif ($v["data"]["meta"]["traffic_type"] == 3) {
					$usage = round($v["data"]["info"]["30_day"]["total"] / pow(1024, 3), 2);
				}
				$update["bwusage"] = $usage;
				$update["lastupdate"] = time();
				\App\Support\ThinkDbBridge::name("host")->where("id", $k)->update($update);
				if ($host_status[$k]["domainstatus"] == "Active" && $v["data"]["info"]["30_day"]["float"] > 100) {
					$host_obj->is_admin = true;
					$result = $host_obj->suspend($k, "flow", "流量使用超额");
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $k;
					$data_i["active_type_param"] = [$k, "flow", "流量使用超额", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
					} else {
						$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
					}
				}
				if ($host_status[$k]["domainstatus"] == "Suspended" && $v["data"]["info"]["30_day"]["float"] < 100 && (explode("-", $host_status[$k]["suspendreason"])[0] == "用量超额" || explode("-", $host_status[$k]["suspendreason"])[0] == "flow")) {
					$host_obj->is_admin = true;
					$result = $host_obj->unsuspend($k);
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $k;
					$data_i["active_type_param"] = [$k, 0, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 满足超额解除暂停条件 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 3);
						}
					} else {
						$data_i["description"] = " 满足超额解除暂停条件 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 3);
						}
					}
				}
			}
		}
	}
	public function UsageUpdate()
	{
		$time = time();
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,c.type,a.uid")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->where("a.domainstatus", "Active")->where("a.nextduedate=0 OR a.nextduedate>" . $time)->where("a.serverid", ">", 0)->where("c.server_type", "normal")->where("c.type", "<>", "");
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
	public function dcimCloudFlowCls()
	{
		$time = time();
		$date = date("Y-m-d");
		$month = date("Y-m-01");
		$today = strtotime(date("Y-m-d 00:00:00"));
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.dcimid,a.domainstatus,a.regdate,a.nextduedate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->leftJoin("dcim_servers d", "a.serverid=d.serverid")->leftJoin("dcim_percent e", "a.id=e.hostid")->where("a.dcimid", ">", 0)->where("a.domainstatus=\"Active\" OR a.domainstatus=\"Suspended\"")->where("a.nextduedate=0 OR a.nextduedate>" . $time);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcimcloud");
		$host = $hostQuery->select()->toArray();
		$dcimcloud = new \app\common\logic\DcimCloud();
		$dcimcloud->is_admin = true;
		$config_option_ids = [];
		$options = [];
		foreach ($host as $v) {
			$dcimcloud->setUrlByServer($v);
			if (!isset($config_option_ids[$v["productid"]])) {
				$gids = \App\Support\ThinkDbBridge::name("product_config_links")->where("pid", $v["productid"])->column("gid");
				if (empty($gids)) {
					$config_option_ids[$v["productid"]] = 0;
				} else {
					$config_option_ids[$v["productid"]] = \App\Support\ThinkDbBridge::name("product_config_options")->whereIn("gid", $gids)->whereLike("option_name", "traffic_bill_type|%")->value("id") ?? 0;
				}
			}
			$traffic_bill_type_config_options = [];
			if (!empty($config_option_ids[$v["productid"]])) {
				$optionid = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $v["id"])->where("configid", $config_option_ids[$v["productid"]])->value("optionid");
				if (!empty($optionid)) {
					if (isset($options[$optionid])) {
						$traffic_bill_type_config_options = $options[$optionid];
					} else {
						$traffic_bill_type_config_options = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $optionid)->value("option_name");
						$traffic_bill_type_config_options = explode("|", $traffic_bill_type_config_options);
						$traffic_bill_type_config_options = $traffic_bill_type_config_options[0];
						$options[$optionid] = $traffic_bill_type_config_options;
					}
				}
			}
			if ($traffic_bill_type_config_options == "last_30days") {
				$diff = $today - $v["regdate"];
				$diff = floor($diff / 24 / 3600 / 30) - 1;
				$i = $diff >= 1 ? $diff : 1;
				$max = $i + 30;
				while ($i < $max) {
					$target = date("Y-m-d", strtotime(date("Y-m-d", $v["regdate"]) . " +" . $i . " month"));
					if ($target == $date) {
						$result = $dcimcloud->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"], $v["domainstatus"]);
						$logic_run_map = new \app\common\logic\RunMap();
						$data_i = [];
						$data_i["host_id"] = $v["id"];
						$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"], $v["domainstatus"]];
						if ($result["status"] == 200) {
							$data_i["description"] = "魔方云流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品成功";
							$logic_run_map->saveMap($data_i, 1, 100, 8);
							$this->ad_log(8, 8, 1, $v["id"]);
							$logic_run_map->cronSuccess(time(), 8, $v["id"]);
						} else {
							$data_i["description"] = "魔方云流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
							$logic_run_map->saveMap($data_i, 0, 100, 8);
							$this->ad_log(8, 8, 0, $v["id"]);
						}
					}
					$i++;
				}
			} else {
				if ($date == $month) {
					$result = $dcimcloud->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"], $v["domainstatus"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$data_i = [];
					$data_i["host_id"] = $v["id"];
					$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"]];
					if ($result["status"] == 200) {
						$data_i["description"] = "魔方云流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品成功";
						$logic_run_map->saveMap($data_i, 1, 100, 8);
						$this->ad_log(8, 8, 1, $v["id"]);
						$logic_run_map->cronSuccess(time(), 8, $v["id"]);
					} else {
						$data_i["description"] = "魔方云流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						$logic_run_map->saveMap($data_i, 0, 100, 8);
						$this->ad_log(8, 8, 0, $v["id"]);
					}
				}
			}
		}
		unset($config_option_ids);
		unset($options);
	}
	public function syncUpstreamProductInfo()
	{
		(new \app\common\logic\Product())->cronSyncProduct();
	}
	public function syncUpstreamProductInfo1()
	{
		$products = \App\Support\ThinkDbBridge::name("products")->where("api_type", "zjmf_api")->where("upstream_version", ">", 0)->select()->toArray();
		$percent = [];
		if (!empty($products[0])) {
			$i = 0;
			foreach ($products as $product) {
				$pid = $product["id"];
				$rate = $product["rate"];
				$group = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $product["gid"])->find();
				$res = getZjmfUpstreamProductConfig($product["zjmf_api_id"], $product["upstream_pid"]);
				if ($res["data"]["products"] && $res["data"]["products"]["location_version"] > $product["upstream_version"]) {
					if ($product["upstream_price_type"] == "percent") {
						$percent[] = $pid;
						$product_model = new \app\common\model\ProductModel();
						$res = $product_model->syncProductInfo($pid, $product["api_type"], $product["zjmf_api_id"], $product["upstream_pid"], false, false, true, $rate);
					} else {
						$product_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.pay_type")->leftJoin("products b", "a.relid = b.id")->where("a.type", "product")->where("b.id", $pid)->select()->toArray();
						$configoptions_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,f.type")->leftJoin("product_config_options_sub b", "a.relid = b.id")->leftJoin("product_config_options c", "b.config_id = c.id")->leftJoin("product_config_links d", "c.gid = d.gid")->leftJoin("product_config_groups e", "d.gid = e.id")->leftJoin("products f", "d.pid = f.id")->where("a.type", "configoptions")->where("f.id", $pid)->select()->toArray();
						$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->where("default", 1)->select()->toArray();
						$price_type = config("price_type");
						$origin_price_cost = [];
						foreach ($price_type as $kkk => $vvv) {
							$currency_cost = [];
							foreach ($currencies as $currency) {
								$cost = 0;
								foreach ($product_pricings as $k => $v) {
									if ($currency["id"] == $v["currency"]) {
										$x1 = $v[$vvv[0]] < 0 ? 0 : $v[$vvv[0]];
										$y1 = $v[$vvv[1]] < 0 ? 0 : $v[$vvv[1]];
										$cost += floatval($x1) + floatval($y1);
										foreach ($configoptions_pricings as $kk => $vv) {
											if ($v["currency"] == $vv["currency"]) {
												$cost += $vv[$vvv[0]] + $vv[$vvv[1]];
											}
										}
									}
								}
								$currency_cost[$currency["code"]] = $cost;
							}
							$origin_price_cost[$kkk] = $currency_cost;
						}
						$upstream_product_pricings = $res["data"]["product_pricings"];
						$upstream_config_groups = $res["data"]["config_groups"];
						$upstream_price_cost = [];
						foreach ($price_type as $jjj => $hhh) {
							$upstream_currency_cost = [];
							foreach ($currencies as $currency) {
								$upstream_cost = 0;
								foreach ($upstream_product_pricings as $j => $h) {
									if ($currency["code"] == $h["code"]) {
										$x = $h[$hhh[0]] < 0 ? 0 : $h[$hhh[0]];
										$y = $h[$hhh[1]] < 0 ? 0 : $h[$hhh[1]];
										$upstream_cost += floatval($x) + floatval($y);
										foreach ($upstream_config_groups as $jj => $hh) {
											$options = $hh["options"];
											foreach ($options as $j4 => $h4) {
												$subs = $h4["sub"];
												foreach ($subs as $j5 => $h5) {
													$pricings = $h5["pricings"];
													foreach ($pricings as $j6 => $h6) {
														if ($h["code"] == $h6["code"]) {
															$upstream_cost += $h6[$hhh[0]] + $h6[$hhh[1]];
														}
													}
												}
											}
										}
									} else {
										$x = $h[$hhh[0]] < 0 ? 0 : $h[$hhh[0]] * $rate;
										$y = $h[$hhh[1]] < 0 ? 0 : $h[$hhh[1]] * $rate;
										$upstream_cost += floatval($x) + floatval($y);
										foreach ($upstream_config_groups as $jj => $hh) {
											$options = $hh["options"];
											foreach ($options as $j4 => $h4) {
												$subs = $h4["sub"];
												foreach ($subs as $j5 => $h5) {
													$pricings = $h5["pricings"];
													foreach ($pricings as $j6 => $h6) {
														if ($h["code"] == $h6["code"]) {
															$upstream_cost += $h6[$hhh[0]] + $h6[$hhh[1]];
														} else {
															$upstream_cost += ($h6[$hhh[0]] + $h6[$hhh[1]]) * $rate;
														}
													}
												}
											}
										}
									}
								}
								$upstream_currency_cost[$currency["code"]] = $upstream_cost;
							}
							$upstream_price_cost[$jjj] = $upstream_currency_cost;
						}
						$bilingcycle = config("billing_cycle");
						$dec = [];
						$pay_type = json_decode($product["pay_type"], true);
						$origin_price_cost_filter = [];
						if ($pay_type["pay_type"] == "onetime") {
							$origin_price_cost_filter["onetime"] = $origin_price_cost["onetime"];
						} elseif ($pay_type["pay_type"] == "recurring") {
							unset($origin_price_cost["onetime"]);
							unset($origin_price_cost["ontrial"]);
							$origin_price_cost_filter = $origin_price_cost;
						}
						if ($pay_type["pay_ontrial_status"]) {
							$origin_price_cost_filter["ontrial"] = $origin_price_cost["ontrial"];
						}
						foreach ($origin_price_cost_filter as $u => $w) {
							foreach ($currencies as $currency) {
								if ($w[$currency["code"]] < $upstream_price_cost[$u][$currency["code"]]) {
									$info = "系统检测到产品组'{$group["name"]}'中产品'{$product["name"]}'在货币为{$currency["code"]},周期为{$bilingcycle[$u]}时, 销售价低于成本价,已开启此产品库存控制,请尽快同步更新!";
									$dec[] = $info;
								}
							}
						}
						if (!empty($dec)) {
							\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["stock_control" => 1, "qty" => 0]);
							$info = implode("\n", $dec) ?? "";
							$exist = \App\Support\ThinkDbBridge::name("info_notice")->where("relid", $pid)->where("type", "product")->where("admin", 1)->find();
							if ($exist) {
								\App\Support\ThinkDbBridge::name("info_notice")->where("relid", $pid)->where("type", "product")->where("admin", 1)->update(["info" => $info, "update_time" => time()]);
							} else {
								\App\Support\ThinkDbBridge::name("info_notice")->insert(["relid" => $pid, "type" => "product", "info" => $info, "admin" => 1, "create_time" => time(), "update_time" => 0]);
							}
						}
					}
					active_log_final("自动任务同步上游产品信息#PRODUCT ID:" . $pid, 0, 5);
					$i++;
					if ($i > 5) {
						break;
					}
				}
			}
		}
		if (empty($percent)) {
			active_log_final("同步上游产品信息至本地-无产品需要同步", 0, 5);
		}
	}
	public function updateUpstreamBw()
	{
		return null;
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.dcimid,b.zjmf_api_id")->leftJoin("products b", "a.productid=b.id")->whereIn("b.api_type", "zjmf_api")->where("a.dcimid", ">", 0)->where("a.domainstatus", "Active")->where("a.nextduedate=0 OR a.nextduedate>" . time())->select()->toArray();
		if (empty($host)) {
			return null;
		}
		$zjmf_api_id = array_column($host, "zjmf_api_id");
		$token = [];
		foreach ($zjmf_api_id as $v) {
			$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->field("hostname,username,password")->where("id", $v)->find();
			$url = rtrim($api["hostname"], "/");
			$login_url = $url . "/zjmf_api_login";
			$login_data = ["username" => $api["username"], "password" => aesPasswordDecode($api["password"])];
			$jwt = zjmfApiLogin($v, $login_url, $login_data);
			if ($jwt["status"] == 200) {
				$token[$v] = ["url" => $url, "jwt" => $jwt["jwt"]];
			}
		}
		$data = [];
		foreach ($host as $v) {
			if (empty($token[$v["zjmf_api_id"]])) {
				continue;
			}
			$data[$v["id"]] = ["url" => $token[$v["zjmf_api_id"]]["url"] . "/host/header?host_id=" . $v["dcimid"], "header" => ["Authorization: Bearer " . $token[$v["zjmf_api_id"]]["jwt"]]];
		}
		$res = batch_curl($data, "GET", 30);
		foreach ($res as $k => $v) {
			if ($v["status"] == 200 && $v["http_code"] == 200 && $v["data"]["status"] == 200) {
				$update["dedicatedip"] = $v["data"]["data"]["host_data"]["dedicatedip"] ?? "";
				$update["assignedips"] = implode(",", $v["data"]["data"]["host_data"]["assignedips"]) ?? "";
				$update["domain"] = $v["data"]["data"]["host_data"]["domain"] ?? "";
				$update["bwlimit"] = \intval($v["data"]["data"]["host_data"]["bwlimit"]);
				$update["bwusage"] = \floatval($v["data"]["data"]["host_data"]["bwusage"]);
				$update["username"] = $v["data"]["data"]["host_data"]["username"] ?? "";
				$update["password"] = cmf_encrypt($v["data"]["data"]["host_data"]["password"]);
				$update["port"] = \intval($v["data"]["data"]["host_data"]["port"]);
				\App\Support\ThinkDbBridge::name("host")->where("id", $k)->update($update);
			}
		}
	}
	public function deleteLogs()
	{
		$directory = storage_path("logs");
		if (!is_dir($directory)) {
			return;
		}

		$retention = (int) configuration("deletelogtime");
		$cutoff = now(config("app.timezone"))->startOfDay()->subDays($retention > 0 ? $retention : 15);
		$configuredPaths = array_map("realpath", array_column(config("logging.channels"), "path"));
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
		updateConfiguration("lastdeletelogtime", time());
	}
	public function updateDcim()
	{
		$svg = [1 => "Windows", 2 => "CentOS", 3 => "Ubuntu", 4 => "Debian", 5 => "ESXi", 6 => "XenServer", 7 => "FreeBSD", 8 => "Fedora", 9 => "其他"];
		$server = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("a.id,a.gid,b.area,b.os")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.server_type", "dcim")->select()->toArray();
		if (empty($server)) {
			return false;
		}
		$group_area = [];
		$group_os = [];
		$product_area_config = [];
		$product_os_config = [];
		$price = [];
		foreach ($server as $k => $v) {
			$v["area"] = json_decode($v["area"], true);
			if (!empty($v["area"])) {
				foreach ($v["area"] as $vv) {
					$group_area[$v["gid"]][] = ["id" => $vv["id"], "option_name" => $vv["id"] . "|" . $vv["area"] . "^" . ($vv["name"] ?: $vv["area"])];
				}
			}
			$v["os"] = json_decode($v["os"], true);
			$os_group = array_column($v["os"]["group"], "svg", "id");
			foreach ($v["os"]["os"] as $vv) {
				$group_os[$v["gid"]][] = ["id" => $vv["id"], "option_name" => $vv["id"] . "|" . $svg[$os_group[$vv["group_id"]]] . "^" . $vv["name"]];
			}
		}
		$products = \App\Support\ThinkDbBridge::name("products")->field("id,server_group")->where("type", "dcim")->whereIn("server_group", array_column($server, "gid"))->whereIn("api_type", ["", "normal"])->select()->toArray();
		if (empty($products)) {
			return false;
		}
		foreach ($products as $k => $v) {
			$gid = \App\Support\ThinkDbBridge::name("product_config_links")->where("pid", $v["id"])->value("gid");
			if (empty($gid)) {
				continue;
			}
			$configid = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("option_type", 12)->value("id");
			if (empty($configid)) {
				$configid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId(["gid" => $gid, "option_name" => "area|区域", "option_type" => 12, "qty_minimum" => 0, "qty_maximum" => 0, "order" => 0, "hidden" => 0, "upgrade" => 0, "upstream_id" => 0]);
			}
			$product_area_config[$v["id"]] = $configid;
			foreach ($group_area[$v["server_group"]] as $vv) {
				$is_add = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $configid)->whereLike("option_name", $vv["id"] . "|%")->value("id");
				if ($is_add) {
					continue;
				}
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId(["config_id" => $configid, "qty_minimum" => 0, "qty_maximum" => 0, "option_name" => $vv["option_name"]]);
				$pricing[] = ["type" => "configoptions", "relid" => $sub_id, "monthly" => 0];
			}
			$configid = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("option_type", 5)->value("id");
			if (empty($configid)) {
				$configid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId(["gid" => $gid, "option_name" => "os|操作系统", "option_type" => 5, "qty_minimum" => 0, "qty_maximum" => 0, "order" => 1, "hidden" => 0, "upgrade" => 0, "upstream_id" => 0]);
			}
			$product_os_config[$v["id"]] = $configid;
			foreach ($group_os[$v["server_group"]] as $vv) {
				$is_add = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $configid)->whereLike("option_name", $vv["id"] . "|%")->value("id");
				if ($is_add) {
					continue;
				}
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId(["config_id" => $configid, "qty_minimum" => 0, "qty_maximum" => 0, "option_name" => $vv["option_name"]]);
				$pricing[] = ["type" => "configoptions", "relid" => $sub_id, "monthly" => 0];
			}
		}
		if (!empty($pricing)) {
			$currency = \App\Support\ThinkDbBridge::name("currencies")->column("id");
			foreach ($currency as $v) {
				foreach ($pricing as $kk => $vv) {
					$pricing[$kk]["currency"] = $v;
				}
				\App\Support\ThinkDbBridge::name("pricing")->data($pricing)->limit(50)->insertAll();
			}
			unset($pricing);
		}
		$product_ids = array_column($products, "id");
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.dcim_area,a.os,b.gid")->leftJoin("servers b", "a.serverid=b.id")->whereIn("a.productid", $product_ids)->select()->toArray();
		foreach ($host as $v) {
			if (!empty($product_area_config[$v["productid"]])) {
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $product_area_config[$v["productid"]])->whereLike("option_name", $v["dcim_area"] . "|%")->value("id");
				if (!empty($sub_id)) {
					$r = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $v["id"])->where("configid", $product_area_config[$v["productid"]])->value("id");
					if (!empty($r)) {
						\App\Support\ThinkDbBridge::name("host_config_options")->where("id", $r)->update(["optionid" => $sub_id, "qty" => 0]);
					} else {
						\App\Support\ThinkDbBridge::name("host_config_options")->insert(["relid" => $v["id"], "configid" => $product_area_config[$v["productid"]], "optionid" => $sub_id, "qty" => 0]);
					}
				}
			}
			if (!empty($product_os_config[$v["productid"]])) {
				$sub = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("id,option_name")->where("config_id", $product_os_config[$v["productid"]])->whereLike("option_name", "%" . $v["os"] . "%")->find();
				if (!empty($sub)) {
					$r = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $v["id"])->where("configid", $product_os_config[$v["productid"]])->value("id");
					if (!empty($r)) {
						\App\Support\ThinkDbBridge::name("host_config_options")->where("id", $r)->update(["optionid" => $sub["id"], "qty" => 0]);
					} else {
						\App\Support\ThinkDbBridge::name("host_config_options")->insert(["relid" => $v["id"], "configid" => $product_os_config[$v["productid"]], "optionid" => $sub["id"], "qty" => 0]);
					}
					$os_url = explode("^", explode($sub["option_name"], "|")[1])[0] ?: "";
					\App\Support\ThinkDbBridge::name("host")->strict(false)->where("id", $v["id"])->update(["os_url" => $os_url]);
				}
			}
		}
		return true;
	}
	public function moduleCron($type = "FiveMinuteCron")
	{
		$dir = plugin_root() . "servers/";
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
		$keys = array_keys($cron_config);
		$keys[] = "auto_pay_renew";
		$config = getConfig($keys);
		$config = array_merge($cron_config, $config);
		return $config;
	}
	private function doSyustemqueue()
	{
		$sys = system("php -v", $retval);
		var_dump($retval);
		exit;
	}
	private function getAppHeat()
	{
		$app_get_heat_time = !!configuration("app_get_heat_time") ? strtotime(configuration("app_get_heat_time")) : 0;
		$now = date("Y-m-d H") . ":00";
		$date = date("Y-m-d") . " 10:00";
		if (strtotime($date) >= $app_get_heat_time + 86400 && $now == $date) {
			updateConfiguration("app_get_heat_time", $date);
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
		$data = getNewOrderArr($unlocks, $locks);
		foreach ($data as $key => $value) {
			\App\Support\ThinkDbBridge::name("products")->where("id", $value)->update(["app_hot_order" => $key]);
		}
	}
	private function getHotOrder()
	{
		$app_hot_order = \App\Support\ThinkDbBridge::name("products")->order("app_hot_order", "desc")->select()->toArray();
		$app_hot_order = !empty($app_hot_order[0]) ? $app_hot_order[0]["app_hot_order"] : 0;
		$products = \App\Support\ThinkDbBridge::name("products")->where("p_uid", ">", 0)->where("hidden", 0)->where("retired", 0)->where("app_status", 1)->where("app_hot_order", 0)->order("app_hot_heat", "desc")->select()->toArray();
		foreach ($products as $key => $value) {
			$app_hot_order++;
			\App\Support\ThinkDbBridge::name("products")->where("id", $value["id"])->update(["app_hot_order" => $app_hot_order]);
		}
	}
	private function generateRepaymentBill()
	{
		$year = \intval(date("Y"));
		$month = \intval(date("m"));
		$day = \intval(date("d"));
		$days = date("t", strtotime($year . "-" . $month));
		if ($day == $days) {
			if ($day == 28) {
				$whereIn = [28, 29, 30, 31];
			} elseif ($day == 29) {
				$whereIn = [29, 30, 31];
			} elseif ($day == 30) {
				$whereIn = [30, 31];
			} else {
				$whereIn = [31];
			}
		} else {
			$whereIn = [$day];
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->field("id")->whereIn("bill_generation_date", $whereIn)->select()->toArray();
		if (count($clients) == 0) {
			return false;
		}
		$invoice = new \app\common\logic\Invoices();
		foreach ($clients as $value) {
			$invoice->createCreditLimit($value["id"]);
		}
	}
	public function creditLimitInvoice($config)
	{
		if ($config["cron_credit_limit_invoice_unpaid_email"] > 0) {
			$day = $config["cron_credit_limit_invoice_unpaid_email"];
			$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
				return $value . $data["suffix"];
			})->where("b.status", "Unpaid")->where("b.due_time", ">=", strtotime(date("Y-m-d")) + $day * 24 * 3600)->where("b.due_time", "<=", strtotime(date("Y-m-d")) + $day * 24 * 3600 + 86400 - 1)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
			if (!empty($host[0])) {
				foreach ($host as $vv) {
					if (!cancelRequest($vv["id"])) {
						$email = new \app\common\logic\Email();
						$result = $email->sendEmailBase($vv["id"], "信用额账单已生成", "credit_limit", true);
						$message_template_type = array_column(config("message_template_type"), "id", "name");
						$tmp = \App\Support\ThinkDbBridge::name("invoices")->field("id,total")->where("id", $vv["id"])->find();
						$sms = new \app\common\logic\Sms();
						$client = check_type_is_use($message_template_type[strtolower("credit_limit_invoice_notice")], $vv["uid"], $sms);
						if ($client) {
							$params = ["invoiceid" => $vv["id"], "total" => $vv["total"]];
							$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $vv["uid"]);
						}
						if ($result) {
							active_log_final("信用额账单未付款提醒 -  User ID:" . $vv["uid"] . "发送邮件成功", $vv["uid"], 5);
							$this->ad_log(10, 0, 1);
						} else {
							active_log_final("信用额账单未付款提醒 -  User ID:" . $vv["uid"] . "发送邮件失败", $vv["uid"], 5);
						}
					}
				}
			}
		}
		if ($config["cron_credit_limit_invoice_third_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 2);
		}
		if ($config["cron_credit_limit_invoice_second_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 1);
		}
		if ($config["cron_credit_limit_invoice_first_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 0);
		}
	}
	private function creditLimitInvoiceDueSend($config, $times = 0)
	{
		if ($times == 0) {
			$str = "first";
		} elseif ($times == 1) {
			$str = "second";
		} else {
			$str = "third";
		}
		$day = $config["cron_credit_limit_invoice_{$str}_overdue_email"];
		$before_day_start_time = strtotime("-{$day} days", strtotime(date("Y-m-d")));
		$before_day_end_time = strtotime("+1 days -1 seconds", $before_day_start_time);
		$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
			return $value . $data["suffix"];
		})->where("b.status", "Unpaid")->where("b.due_time", "<=", $before_day_end_time)->where("b.due_email_times", $times)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
		if (!empty($host[0])) {
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$hostids = [];
			foreach ($host as $v) {
				$email = new \app\common\logic\Email();
				$result = $email->sendEmailBase($v["id"], "信用额账单逾期提醒", "credit_limit", true);
				$sms = new \app\common\logic\Sms();
				$client = check_type_is_use($message_template_type[strtolower("credit_limit_invoice_payment_reminder")], $v["uid"], $sms);
				if ($client) {
					$params = ["invoiceid" => $v["id"], "total" => $v["total"]];
					$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_payment_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
				}
				if ($result) {
					active_log_final("信用额账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒成功", $v["uid"], 5);
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $v["id"])->where("delete_time", 0)->where("due_email_times", $times)->setInc("due_email_times");
					$this->ad_log(11, 0, 1);
				} else {
					active_log_final("信用额账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒失败", $v["uid"], 5);
				}
			}
		}
	}
	public function creditLimit($config)
	{
		$logic_host = new \app\common\logic\Host();
		$logic_host->is_admin = true;
		$now = time();
		$shd_credit_limit_liquidated_damages = configuration("shd_credit_limit_liquidated_damages") ?? 0;
		$shd_credit_limit_liquidated_damages_percent = configuration("shd_credit_limit_liquidated_damages_percent") ?? 0;
		if ($shd_credit_limit_liquidated_damages == 1 && (float) $shd_credit_limit_liquidated_damages_percent > 0) {
			$this->applyCreditLimitLateFees($now, (float) $shd_credit_limit_liquidated_damages_percent);
		}
		$time = intval($config["cron_credit_limit_suspend_time"]);
		if ($time > 0) {
			$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
				return $value . $data["suffix"];
			})->where("b.status", "Unpaid")->where("b.due_time", ">=", 0)->where("b.due_time", "<=", time() - $time * 24 * 3600)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
			if (count($invoices) > 0) {
				$host = \App\Support\ThinkDbBridge::name("host")->alias("b")->field("b.id,b.uid,b.domain,b.nextinvoicedate,e.name")->leftJoin("orders c", "c.id = b.orderid")->leftJoin("invoices d", "d.id=c.invoiceid")->leftJoin("products e", "e.id = b.productid")->whereIn("b.domainstatus", "Active")->whereIn("d.invoice_id", array_column($invoices, "id"))->select()->toArray();
				$reason = lang("SERVICE_HAS_EXPIRED");
				$message_template_type = array_column(config("message_template_type"), "id", "name");
				if (!empty($host[0])) {
					foreach ($host as $v) {
						$result = $logic_host->suspend($v["id"], "due", $reason);
						$logic_run_map = new \app\common\logic\RunMap();
						$model_host = new \app\common\model\HostModel();
						$data_i = [];
						$data_i["host_id"] = $v["id"];
						$data_i["active_type_param"] = [$v["id"], "due", $reason, 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($result["status"] == 200) {
							$data_i["description"] = "信用额账单未支付 - 暂停 Host ID:{$data_i["host_id"]}的产品成功";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 400, 2);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 100, 2);
							}
							$this->ad_log(3, 2, 1, $v["id"]);
							$logic_run_map->cronSuccess(time(), 3, $v["id"]);
						} else {
							$data_i["description"] = "信用额账单未支付 - 暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 400, 2);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 100, 2);
							}
							$this->ad_log(3, 2, 0, $v["id"]);
						}
						$email = new \app\common\logic\Email();
						$result = $email->sendEmailBase($v["id"], "信用额账单未支付暂停产品", "product", true);
						$sms = new \app\common\logic\Sms();
						$client = check_type_is_use($message_template_type[strtolower("credit_limit_invoice_payment_reminder_host_suspend")], $v["uid"], $sms);
						if ($client) {
							$params = ["product_name" => $v["name"], "hostname" => $v["domain"], "product_end_time" => date("Y-m-d H:i:s", $v["nextinvoicedate"]), "product_terminate_time" => date("Y-m-d H:i:s", $v["nextinvoicedate"])];
							$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_payment_reminder_host_suspend")], $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
						}
						if ($result["status"] == 200) {
							active_log_final("信用额账单未支付产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
						} else {
							active_log_final("信用额账单未支付产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
						}
					}
				}
			}
		}
	}
	private function applyCreditLimitLateFees(int $now, float $percent): void
	{
		$invoiceIds = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
			->where("due_time", ">", 0)->where("due_time", "<=", $now)->where("delete_time", 0)->where("type", "credit_limit")->column("id");
		$description = date("Y-m-d", $now) . "逾期违约金";
		foreach ($invoiceIds as $invoiceId) {
			\App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $now, $percent, $description): void {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("status", "Unpaid")
					->where("payment_status", "<>", "Paid")->where("due_time", ">", 0)->where("due_time", "<=", $now)
					->where("delete_time", 0)->where("type", "credit_limit")->lock()->find();
				if (!$invoice || \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
					->where("type", "liquidated_damages")->where("description", $description)->find()) {
					return;
				}
				$principal = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
					->where("type", "credit_limit")->where("delete_time", 0)->sum("amount");
				$amount = round($principal * $percent / 100, 2);
				if ($amount <= 0) {
					return;
				}
				\App\Support\ThinkDbBridge::name("invoice_items")->insert([
					"invoice_id" => $invoiceId, "uid" => $invoice["uid"], "type" => "liquidated_damages", "rel_id" => 0,
					"description" => $description, "amount" => $amount,
				]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update([
					"subtotal" => bcadd($invoice["subtotal"], $amount, 2), "total" => bcadd($invoice["total"], $amount, 2),
				]);
			});
		}
	}
	public function contractHostSuspended()
	{
		$host_logic = new \app\common\logic\Host();
		$host_logic->is_admin = true;
		$contracts = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->where("force", 1)->select()->toArray();
		$all = \App\Support\ThinkDbBridge::name("clients")->column("id");
		foreach ($contracts as $contract) {
			if ($contract["suspended_type"] !== "suspended") {
				continue;
			}
			$signed = \App\Support\ThinkDbBridge::name("contract_pdf")->where("contract_id", $contract["id"])->whereIn("status", [1, 3, 4])->column("uid");
			$day = intval($contract["suspended"]);
			$hosts = [];
			if ($contract["base"]) {
				$unsigned = array_diff($all, $signed);
				if ($unsigned !== []) {
					$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("uid", $unsigned)->where("domainstatus", "Active")->where("regdate", "<", time() - $day * 24 * 3600)->select()->toArray();
				}
			} else {
				$pids = array_filter(explode(",", (string) $contract["product_id"]));
				if ($pids !== []) {
					$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $pids)->whereNotIn("uid", $signed)->where("domainstatus", "Active")->where("regdate", "<", time() - $day * 24 * 3600)->select()->toArray();
				}
			}
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$reason = "强制合同未签订暂停";
			$send = 0;
			if ($hosts !== []) {
				foreach ($hosts as $v) {
					$result = $host_logic->suspend($v["id"], "contract", $reason);
					if ($result["status"] == 200) {
						active_log_final("强制合同未签订暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "强制合同未签订暂停 Host ID:{$v["id"]}成功";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
						$this->ad_log(1, 2, 1, $v["id"]);
						$logic_run_map->cronSuccess(time(), 1, $v["id"]);
					} else {
						active_log_final("强制合同未签订暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "强制合同未签订暂停 Host ID:{$v["id"]}失败。原因:{$result["msg"]}";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
						$this->ad_log(1, 2, 0, $v["id"]);
					}
				}
			}
		}
		return true;
	}
}
