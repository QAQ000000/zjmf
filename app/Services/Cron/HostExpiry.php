<?php

namespace App\Services\Cron;

use App\Services\Logic\Host;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class HostExpiry
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function host($config)
	{
		$logic_host = CronEffects::app(Host::class);
		$logic_host->is_admin = true;
		$now = CronEffects::time();
		$logic_run_map = new \app\common\logic\RunMap();
		$model_host = new \app\common\model\HostModel();
		if (!empty($config["cron_host_suspend"])) {
			$time = intval($config["cron_host_suspend_time"]);
			$send = $config["cron_host_suspend_send"] ?? 0;
			$host = \App\Support\ThinkDbBridge::name("host")->field("id,uid,overideautosuspend,overidesuspenduntil")->whereIn("domainstatus", "Active")->where("nextduedate", ">", 0)->where("nextduedate", "<=", CronEffects::time() - $time * 24 * 3600)->where("billingcycle", "<>", "free")->select();
			$reason = CronEffects::lang("SERVICE_HAS_EXPIRED");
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
						CronEffects::active_log_final("产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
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
						$this->context->audit(1, 2, 1, $v["id"]);
						$logic_run_map->cronSuccess(CronEffects::time(), 1, $v["id"]);
					} else {
						CronEffects::active_log_final("产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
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
						$this->context->audit(1, 2, 0, $v["id"]);
					}
				}
			} else {
				CronEffects::active_log_final("产品到期暂停 - 无到期产品", 0, 5);
			}
		}
		$invoice_logic = new \app\common\logic\Invoices();
		if (!empty($config["cron_host_terminate"])) {
			$product_type = array_keys(CronEffects::config("product_type"));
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
								if ($v["nextduedate"] <= CronEffects::time() - $time * 24 * 3600) {
									$result1 = $this->runHostExpiry($v, $config, $logic_host, true);
									if ($result1 === null) {
										continue;
									}
									if ($result1["status"] == 200) {
										$invoice_logic->cancelInvoices($v["id"]);
										\App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $v["id"])->update(["delete_time" => CronEffects::time(), "status" => 1]);
										CronEffects::active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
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
										$this->context->audit(4, 4, 1, $v["id"]);
										$logic_run_map->cronSuccess(CronEffects::time(), 4, $v["id"]);
									} else {
										CronEffects::active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result1["msg"], $v["uid"], 5);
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
										$this->context->audit(4, 4, 0, $v["id"]);
									}
								}
							}
						}
					}
				} else {
					CronEffects::active_log_final("产品到期后删除 - 无到期产品", 0, 5);
				}
			} else {
				$time = intval($config["cron_host_terminate_time"]);
				$host = \App\Support\ThinkDbBridge::name("host")->field("id,uid")->where(function (\think\db\Query $query) {
					$query->where("domainstatus", "Suspended")->whereOr("domainstatus", "Active");
				})->where("nextduedate", ">", 0)->where("nextduedate", "<=", CronEffects::time() - $time * 24 * 3600)->select()->toArray();
				if (!empty($host[0])) {
					foreach ($host as $v) {
						$result1 = $this->runHostExpiry($v, $config, $logic_host, true);
						if ($result1 === null) {
							continue;
						}
						if ($result1["status"] == 200) {
							$invoice_logic->cancelInvoices($v["id"]);
							\App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $v["id"])->update(["delete_time" => CronEffects::time(), "status" => 1]);
							CronEffects::active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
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
							$this->context->audit(4, 4, 1, $v["id"]);
							$logic_run_map->cronSuccess(CronEffects::time(), 4, $v["id"]);
						} else {
							CronEffects::active_log_final("产品到期后删除 - 删除到期产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result1["msg"], $v["uid"], 5);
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
							$this->context->audit(4, 4, 0, $v["id"]);
						}
					}
				} else {
					CronEffects::active_log_final("产品到期后删除 - 无到期产品", 0, 5);
				}
			}
		}
	}
	public function runHostExpiry(array $candidate, array $config, Host $module, bool $terminate, string $reason = "", $send = 0): ?array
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
				$combination = CronEffects::app(InvoiceCombination::class);
				foreach ($invoices as $invoice) {
					if (!in_array((int) $invoice["id"], $currentInvoiceIds, true)) {
						continue;
					}
					if ($invoice["status"] === "Paid" || $invoice["payment_status"] === "Paid") {
						$paidIds[] = $invoice["id"];
					} elseif (in_array($invoice["status"], InvoiceBalance::PAYABLE_STATUSES, true)) {
						if ($terminate && ($combination->isReserved($invoice) || bccomp((string) $invoice["credit"], "0", 2) > 0)) {
							return null;
						}
						$payableIds[] = $invoice["id"];
					}
				}
				if ($paidIds && $this->hasPendingPaidRenewal($paidIds, $hostId, $uid, (int) $host["nextduedate"])) {
					return null;
				}
				if (!$terminate || !$payableIds) {
					return $terminate ? $module->terminate($hostId, "cron") : $module->suspend($hostId, "due", $reason, $send);
				}

				// Cancelling an invoice also affects every other item and any payment on it.
				$otherItem = ThinkDbBridge::name("invoice_items")->whereIn("invoice_id", $payableIds)->where("delete_time", 0)
					->where(function (\think\db\Query $query) use ($uid, $hostId) {
						$query->where("uid", "<>", $uid)->whereOr("rel_id", "<>", $hostId)
							->whereNotIn("type", ["renew", "discount"], "or");
					})->value("id");
				if ($otherItem) {
					return null;
				}
				foreach (CronEffects::app(InvoiceBalance::class)->netReceiptsByInvoice($payableIds, lock: true) as $received) {
					if (bccomp($received, "0", 2) > 0) {
						return null;
					}
				}

				// Failure to cancel a payable renewal must abort before the irreversible module call.
				$cancelled = ThinkDbBridge::name("invoices")->whereIn("id", $payableIds)->where("delete_time", 0)
					->whereIn("status", InvoiceBalance::PAYABLE_STATUSES)->update(["status" => "Cancelled", "update_time" => CronEffects::time()]);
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
			CronEffects::report($e);
			return ["status" => 406, "msg" => "产品到期操作结果待确认"];
		}
	}
	private function hasPendingPaidRenewal(array $invoiceIds, int $hostId, int $uid, int $dueDate): bool
	{
		return DB::table("invoice_items as item")->join("renew_cycle as cycle", "item.id", "=", "cycle.relid")
			->join("invoices as invoice", "item.invoice_id", "=", "invoice.id")
			->whereIn("item.invoice_id", $invoiceIds)->where("item.uid", $uid)->where("item.type", "renew")
			->where("item.rel_id", $hostId)->where("item.delete_time", 0)
			->where("cycle.delete_time", 0)->where("cycle.status", "Pending")
			->where(function (Builder $query) use ($dueDate) {
				// Legacy automatic renewal advanced the term without updating the cycle record.
				$query->where("cycle.paid", "Y")->orWhere("cycle.expire_time", ">=", $dueDate)
					->orWhereExists(function (Builder $dispatch) {
						$dispatch->selectRaw("1")->from("paid_invoice_dispatches as dispatch")
							->whereColumn("dispatch.invoice_id", "invoice.id")->whereColumn("dispatch.paid_time", "invoice.paid_time")
							->whereIn("dispatch.status", ["pending", "queued", "failed"]);
					});
			})->exists();
	}
	public function hostRenewalInvoiceIds(int $hostId, int $uid): array
	{
		$payableOrPaid = [...InvoiceBalance::PAYABLE_STATUSES, "Paid"];
		$ids = ThinkDbBridge::name("invoice_items")->alias("i")->join("invoices b", "i.invoice_id = b.id")
			->where("i.uid", $uid)->where("i.type", "renew")->where("i.rel_id", $hostId)->where("i.delete_time", 0)
			->where("b.delete_time", 0)->whereIn("b.status", $payableOrPaid)->column("i.invoice_id");
		return array_map("intval", array_unique($ids));
	}
	public function hostStillExpired(array $host, array $config, bool $terminate): bool
	{
		$now = CronEffects::time();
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
			if ($type === null || !array_key_exists($type, CronEffects::config("product_type"))) {
				return false;
			}
			$key .= "_{$type}";
		}
		return $host["nextduedate"] <= $now - (int) ($config[$key] ?? 0) * 86400;
	}
}
