<?php

namespace App\Services\Cron;

use App\Services\Logic\FinanceHostPurchase;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\UpstreamHostActivation;
use App\Services\Upstream\UpstreamProbeFailures;
use App\Support\Credentials\CredentialCipher;
use App\Support\HostSyncSignature;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class HostInventory
{
    public function __construct(private readonly CronTaskContext $context) {}

	private function decodePushData(#[\SensitiveParameter] string $storedData): ?array
	{
		if (CredentialCipher::isEncrypted($storedData)) {
			try {
				$storedData = CredentialCipher::decrypt($storedData, 'pushhost');
			} catch (RuntimeException $error) {
				CronEffects::report($error);
				return null;
			}
		}
		$data = json_decode($storedData, true);
		return is_array($data) ? $data : null;
	}

	public function hostInfo()
	{
		$pushes = CandidateSnapshot::capture(ThinkDbBridge::name("zjmf_pushhost")->field("id,host_id,num,url,post_data")
			->where("status", 0)->where("num", "<", 5));
		foreach ($pushes as $push) {
			$data = $this->decodePushData($push["post_data"] ?? "");
			if ($data === null) {
				continue;
			}
			$attempt = (int) $push["num"] + 1;
			$claimed = ThinkDbBridge::name("zjmf_pushhost")->where("id", $push["id"])
				->where("status", 0)->where("num", $push["num"])
				->update(["time" => CronEffects::time(), "num" => $attempt]);
			if ($claimed !== 1) {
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
				$result = CronEffects::app(\App\Services\Http\LegacyHttpClient::class)->downstreamRequest($push["url"], $data);
				if (($result["status"] ?? null) == 200) {
					ThinkDbBridge::name("zjmf_pushhost")->where("id", $push["id"])
						->where("status", 0)->where("num", $attempt)->update(["status" => 1]);
				}
			} catch (\Throwable $e) {
				CronEffects::report($e);
			}
		}

		unset($pushes);
		$this->pendingResources();
		$this->pendingFinance();
	}

	private function pendingResources(): void
	{
		$hostQuery = ThinkDbBridge::name("host")->alias("a")->field("a.id,a.productid,a.dcimid")
			->leftJoin("products b", "a.productid=b.id")->where("a.domainstatus", "Pending")
			->where("a.regdate", "<", CronEffects::time() - 300);
		$hosts = CandidateSnapshot::capture(HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "resource"));
		$failures = new UpstreamProbeFailures("pending-host");
		foreach ($hosts as $host) {
			if (empty($host["dcimid"])) {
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
				CronEffects::report($error);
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
			$update = UpstreamHostActivation::fields($detail) + HostUpstreamBinding::snapshot($host);
			$updated = ThinkDbBridge::name("host")->where("id", $host["id"])->where("dcimid", $host["dcimid"])
				->where("domainstatus", "Pending")->update($update);
			if ($updated === 1) {
				CronEffects::pushHostInfo($host["id"]);
			}
		}
		$batch = [];
		foreach ($hosts as $host) {
			if (!empty($host["dcimid"])) {
				continue;
			}
			$batch[] = ["url" => "async_create", "data" => [
				"hid" => $host["id"], "is_admin" => false, "ip" => "", "pending_resource_retry" => true,
			]];
			if (count($batch) === CandidateSnapshot::BATCH_SIZE) {
				CronEffects::asyncCurlMulti($batch);
				$batch = [];
			}
		}
		if ($batch) {
			CronEffects::asyncCurlMulti($batch);
		}
	}

	private function pendingFinance(): void
	{
		// Only a saved instance binding identifies the supplier that accepted this purchase.
		if (!Schema::hasColumn('host', 'binding_api_type')) {
			return;
		}
		$query = ThinkDbBridge::name('host')->field('id,uid,productid,orderid,dcimid,domainstatus,binding_api_type,binding_zjmf_api_id,binding_upstream_pid')
			->where('domainstatus', 'Pending')->where('regdate', '<', CronEffects::time() - 300)
			->where('binding_api_type', 'zjmf_api')->where('binding_zjmf_api_id', '>', 0)->where('dcimid', '>', 0);
		$failures = new UpstreamProbeFailures('pending-finance-host');
		$tracksPurchases = Schema::hasTable('finance_host_purchases');
		foreach (CandidateSnapshot::capture($query) as $host) {
			$supplier = (int) $host['binding_zjmf_api_id'];
			if ($failures->isOpen($supplier)) {
				continue;
			}
			try {
				if ($tracksPurchases && !FinanceHostPurchase::reconcile($host, CronEffects::time())) {
					continue;
				}
			} catch (\Throwable $error) {
				CronEffects::report($error);
				$failures->record($supplier, false);
				continue;
			}
			$detail = HostHeaderUpstream::zjmf(['zjmf_api_id' => $supplier, 'dcimid' => $host['dcimid']])['host_data'] ?? [];
			$failures->record($supplier, $detail !== []);
			UpstreamHostActivation::activateFinance($host, $detail);
		}
	}
}
