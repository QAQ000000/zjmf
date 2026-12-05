<?php

namespace App\Services\Logic;

use App\Services\DcimCloud as Cloud;

class DcimCloud
{
	public $url = "";
	public $username = "";
	public $password = "";
	public $error = false;
	public $link_error_msg = "";
	public $curl_error = "";
	public $is_admin = false;
	public $server_type = "dcimcloud";
	public $serverid = 0;
	public $account_type = "";
	private $dir = CMF_ROOT . "public/vendor/dcimcloud";
	public $user_prefix = "";
	public $log_prefix_error = "魔方云模块错误:";
	private static $supplierDiagnosticSeen = [];
	private $lastHttpCode = 0;
	private function sanitizeSupplierDiagnostic($value, $key = "", $depth = 0)
	{
		if ($key !== "" && preg_match('/(?:pass(?:word)?|pwd|secret|token|api[_-]?key|accesshash|authorization|cookie|credential|crackpwd)/i', $key)) {
			return "[redacted]";
		}
		if ($depth >= 6) {
			return "[truncated]";
		}
		if (is_array($value)) {
			$result = [];
			$count = 0;
			foreach ($value as $itemKey => $itemValue) {
				if (++$count > 100) {
					$result["__truncated__"] = true;
					break;
				}
				$result[$itemKey] = $this->sanitizeSupplierDiagnostic($itemValue, (string) $itemKey, $depth + 1);
			}
			return $result;
		}
		if (is_object($value)) {
			return $this->sanitizeSupplierDiagnostic((array) $value, $key, $depth + 1);
		}
		if (!is_string($value)) {
			return $value;
		}
		$value = preg_replace('#(https?://)[^/@\s]+@#i', '$1[redacted]@', $value);
		return preg_replace('/((?:pass(?:word)?|pwd|secret|token|api[_-]?key|accesshash|authorization|cookie|credential|crackpwd)"?\s*[:=]\s*"?)[^"\s,;&}]+/i', '$1[redacted]', $value);
	}
	private function recordSupplierDiagnostic($response, $action)
	{
		$safeResponse = $this->sanitizeSupplierDiagnostic($response);
		$responseJson = json_encode($safeResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($responseJson === false || $responseJson === "") {
			$responseJson = "无法编码供应商响应";
		}
		if (strlen($responseJson) > 4096) {
			$responseJson = (function_exists("mb_strcut") ? mb_strcut($responseJson, 0, 4096, "UTF-8") : substr($responseJson, 0, 4096)) . "...[truncated]";
		}
		$key = sha1(intval($this->serverid) . "|" . $action . "|" . $responseJson);
		if (isset(self::$supplierDiagnosticSeen[$key])) {
			return;
		}
		self::$supplierDiagnosticSeen[$key] = true;
		$context = json_encode([
			"server_id" => intval($this->serverid),
			"action" => (string) $action,
			"response" => $responseJson,
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		try {
			\think\facade\Log::record("DcimCloud supplier request failed: " . $context, "error");
		} catch (\Throwable $e) {
			error_log("Failed to record DcimCloud supplier diagnostic: " . $e->getMessage());
		}
	}
	public function supplierFailureForClient($response, $action)
	{
		$this->recordSupplierDiagnostic($response, $action);
		if ($this->is_admin) {
			return is_array($response) ? $response : ["status" => "error", "msg" => (string) $response];
		}
		return ["status" => "error", "msg" => "操作失败，请稍后重试或联系管理员"];
	}
	public function __construct($serverid = 0)
	{
		$this->setUrl($serverid);
	}
	/** @see Cloud\ServerConnection::setUrl() */
	public function setUrl($serverid)
	{
		return (new Cloud\ServerConnection($this->cloudContext()))->setUrl($serverid);
	}
	/** @see Cloud\ServerConnection::setUrlByHost() */
	public function setUrlByHost($hostid)
	{
		return (new Cloud\ServerConnection($this->cloudContext()))->setUrlByHost($hostid);
	}
	/** @see Cloud\ServerConnection::setUrlByServer() */
	public function setUrlByServer($server_info = [])
	{
		return (new Cloud\ServerConnection($this->cloudContext()))->setUrlByServer($server_info);
	}
	/** @see Cloud\ServerConnection::formatAccesshash() */
	public function formatAccesshash($accesshash)
	{
		return (new Cloud\ServerConnection($this->cloudContext()))->formatAccesshash($accesshash);
	}

	/** @see Cloud\ServerConnection::accessSettings() */
	public static function accessSettings(?string $accesshash): array
	{
		return Cloud\ServerConnection::accessSettings($accesshash);
	}
	/** @see Cloud\Catalogue::getOs() */
	public function getOs()
	{
		return (new Cloud\Catalogue($this->cloudContext()))->getOs();
	}
	/** @see Cloud\Catalogue::getArea() */
	public function getArea()
	{
		return (new Cloud\Catalogue($this->cloudContext()))->getArea();
	}
	/** @see Cloud\ClientArea::moduleClientArea() */
	public function moduleClientArea($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->moduleClientArea($id);
	}
	/** @see Cloud\HostQueries::findCloudHost() */
	private function findCloudHost($id, bool $allowUpstream = false, array $columns = ["a.serverid", "a.dcimid", "a.uid"]): ?array
	{
		return (new Cloud\HostQueries($this->cloudContext()))->findCloudHost($id, $allowUpstream, $columns);
	}
	/** @see Cloud\ClientArea::moduleClientAreaDetail() */
	public function moduleClientAreaDetail($id, $key, $api_url = "", $v10 = false)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->moduleClientAreaDetail($id, $key, $api_url, $v10);
	}
	/** @see Cloud\ClientArea::getNatInfo() */
	public function getNatInfo($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->getNatInfo($id);
	}
	/** @see Cloud\ClientArea::supportReinstallRandomPort() */
	public function supportReinstallRandomPort($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->supportReinstallRandomPort($id);
	}
	/** @see Cloud\ClientArea::moduleAllowFunction() */
	public function moduleAllowFunction()
	{
		return (new Cloud\ClientArea($this->cloudContext()))->moduleAllowFunction();
	}
	/** @see Cloud\Snapshots::listSnapBackup() */
	public function listSnapBackup($id)
	{
		return (new Cloud\Snapshots($this->cloudContext()))->listSnapBackup($id);
	}
	/** @see Cloud\Snapshots::createSnap() */
	public function createSnap($id)
	{
		return (new Cloud\Snapshots($this->cloudContext()))->createSnap($id);
	}
	/** @see Cloud\Snapshots::deleteSnap() */
	public function deleteSnap($id)
	{
		return (new Cloud\Snapshots($this->cloudContext()))->deleteSnap($id);
	}
	/** @see Cloud\Snapshots::restoreSnap() */
	public function restoreSnap($id)
	{
		return (new Cloud\Snapshots($this->cloudContext()))->restoreSnap($id);
	}
	/** @see Cloud\Backups::createBackup() */
	public function createBackup($id)
	{
		return (new Cloud\Backups($this->cloudContext()))->createBackup($id);
	}
	/** @see Cloud\Backups::deleteBackup() */
	public function deleteBackup($id)
	{
		return (new Cloud\Backups($this->cloudContext()))->deleteBackup($id);
	}
	/** @see Cloud\Backups::restoreBackup() */
	public function restoreBackup($id)
	{
		return (new Cloud\Backups($this->cloudContext()))->restoreBackup($id);
	}
	/** @see Cloud\BootSettings::mountIso() */
	public function mountIso($id)
	{
		return (new Cloud\BootSettings($this->cloudContext()))->mountIso($id);
	}
	/** @see Cloud\BootSettings::unmountIso() */
	public function unmountIso($id)
	{
		return (new Cloud\BootSettings($this->cloudContext()))->unmountIso($id);
	}
	/** @see Cloud\BootSettings::setBootOrder() */
	public function setBootOrder($id)
	{
		return (new Cloud\BootSettings($this->cloudContext()))->setBootOrder($id);
	}
	/** @see Cloud\SecurityGroups::createSecurityGroup() */
	public function createSecurityGroup($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->createSecurityGroup($id);
	}
	/** @see Cloud\SecurityGroups::showSecurityRules() */
	public function showSecurityRules($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->showSecurityRules($id);
	}
	/** @see Cloud\SecurityGroups::createSecurityRule() */
	public function createSecurityRule($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->createSecurityRule($id);
	}
	/** @see Cloud\SecurityGroups::delSecurityGroup() */
	public function delSecurityGroup($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->delSecurityGroup($id);
	}
	/** @see Cloud\SecurityGroups::delSecurityRule() */
	public function delSecurityRule($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->delSecurityRule($id);
	}
	/** @see Cloud\SecurityGroups::linkSecurityGroup() */
	public function linkSecurityGroup($id)
	{
		return (new Cloud\SecurityGroups($this->cloudContext()))->linkSecurityGroup($id);
	}
	/** @see Cloud\NatRules::addNatAcl() */
	public function addNatAcl($id)
	{
		return (new Cloud\NatRules($this->cloudContext()))->addNatAcl($id);
	}
	/** @see Cloud\NatRules::delNatAcl() */
	public function delNatAcl($id)
	{
		return (new Cloud\NatRules($this->cloudContext()))->delNatAcl($id);
	}
	/** @see Cloud\NatRules::addNatWeb() */
	public function addNatWeb($id)
	{
		return (new Cloud\NatRules($this->cloudContext()))->addNatWeb($id);
	}
	/** @see Cloud\NatRules::delNatWeb() */
	public function delNatWeb($id)
	{
		return (new Cloud\NatRules($this->cloudContext()))->delNatWeb($id);
	}
	/** @see Cloud\Reinstallation::exitRescue() */
	public function exitRescue($id)
	{
		return (new Cloud\Reinstallation($this->cloudContext()))->exitRescue($id);
	}
	/** @see Cloud\ClientArea::remoteInfo() */
	public function remoteInfo($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->remoteInfo($id);
	}
	/** @see Cloud\PowerControl::on() */
	public function on($id)
	{
		return (new Cloud\PowerControl($this->cloudContext()))->on($id);
	}
	/** @see Cloud\PowerControl::off() */
	public function off($id)
	{
		return (new Cloud\PowerControl($this->cloudContext()))->off($id);
	}
	/** @see Cloud\PowerControl::reboot() */
	public function reboot($id)
	{
		return (new Cloud\PowerControl($this->cloudContext()))->reboot($id);
	}
	/** @see Cloud\PowerControl::hardOff() */
	public function hardOff($id)
	{
		return (new Cloud\PowerControl($this->cloudContext()))->hardOff($id);
	}
	/** @see Cloud\PowerControl::hardReboot() */
	public function hardReboot($id)
	{
		return (new Cloud\PowerControl($this->cloudContext()))->hardReboot($id);
	}
	/** @see Cloud\PowerControl::changePower() */
	private function changePower($id, string $action, string $success, string $failure): array
	{
		return (new Cloud\PowerControl($this->cloudContext()))->changePower($id, $action, $success, $failure);
	}
	/** @see Cloud\Console::vnc() */
	public function vnc($id, ?int $expectedUid = null)
	{
		return (new Cloud\Console($this->cloudContext()))->vnc($id, $expectedUid);
	}

	/** @see Cloud\Console::vncError() */
	private function vncError(mixed $message = null): array
	{
		return (new Cloud\Console($this->cloudContext()))->vncError($message);
	}
	/** @see Cloud\Reinstallation::reinstall() */
	public function reinstall($id, $os, $port = 0, int $formatDataDisk = 0)
	{
		return (new Cloud\Reinstallation($this->cloudContext()))->reinstall($id, $os, $port, $formatDataDisk);
	}

	/** @see Cloud\Reinstallation::reinstallCloud() */
	private function reinstallCloud(array $host, mixed $os, int $port, int $formatDataDisk): array
	{
		return (new Cloud\Reinstallation($this->cloudContext()))->reinstallCloud($host, $os, $port, $formatDataDisk);
	}
	/** @see Cloud\Lifecycle::sync() */
	public function sync($id)
	{
		return (new Cloud\Lifecycle($this->cloudContext()))->sync($id);
	}
	/** @see Cloud\FlowOperations::buyFlowPacket() */
	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		return (new Cloud\FlowOperations($this->cloudContext()))->buyFlowPacket($params, $deliveryAccepted);
	}
	/** @see Cloud\Lifecycle::getCloudStatus() */
	public function getCloudStatus($id, ?\Closure $canSend = null)
	{
		return (new Cloud\Lifecycle($this->cloudContext()))->getCloudStatus($id, $canSend);
	}
	/** @see Cloud\Lifecycle::suspend() */
	public function suspend($id, $reason_type = "")
	{
		return (new Cloud\Lifecycle($this->cloudContext()))->suspend($id, $reason_type);
	}
	/** @see Cloud\Lifecycle::unsuspend() */
	public function unsuspend($id)
	{
		return (new Cloud\Lifecycle($this->cloudContext()))->unsuspend($id);
	}
	/** @see Cloud\Lifecycle::terminate() */
	public function terminate($id)
	{
		return (new Cloud\Lifecycle($this->cloudContext()))->terminate($id);
	}
	/** @see Cloud\ClientArea::moduleClientButton() */
	public function moduleClientButton($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->moduleClientButton($id);
	}
	/** @see Cloud\ClientArea::execCustomButton() */
	public function execCustomButton($id, $func = "")
	{
		return (new Cloud\ClientArea($this->cloudContext()))->execCustomButton($id, $func);
	}
	/** @see Cloud\Upgrade::upgrade() */
	public function upgrade($id, $old, ?DcimUpgradeProgress $progress = null)
	{
		return (new Cloud\Upgrade($this->cloudContext()))->upgrade($id, $old, $progress);
	}

	/** @see Cloud\Upgrade::runCloudUpgradeMutations() */
	private function runCloudUpgradeMutations(int $id, string $path, array $params, mixed $old, DcimUpgradeProgress $progress): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->runCloudUpgradeMutations($id, $path, $params, $old, $progress);
	}

	/** @see Cloud\Upgrade::prepareCloudUpgradePlan() */
	private function prepareCloudUpgradePlan(int $id, string $path, array $params, array $old, DcimUpgradeProgress $progress): array
	{
		return (new Cloud\Upgrade($this->cloudContext()))->prepareCloudUpgradePlan($id, $path, $params, $old, $progress);
	}

	/** @see Cloud\Upgrade::restoreCloudPower() */
	private function restoreCloudPower(DcimUpgradeProgress $progress, string $path, ?string $initialPower): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->restoreCloudPower($progress, $path, $initialPower);
	}

	/** @see Cloud\Upgrade::confirmCloudOff() */
	private function confirmCloudOff(DcimUpgradeProgress $progress, string $path, string $initialPower, bool $resuming): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->confirmCloudOff($progress, $path, $initialPower, $resuming);
	}

	/** @see Cloud\Upgrade::waitForCloudOff() */
	private function waitForCloudOff(DcimUpgradeProgress $progress, string $path): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->waitForCloudOff($progress, $path);
	}

	/** @see Cloud\Upgrade::applyCloudUpgradePlan() */
	private function applyCloudUpgradePlan(DcimUpgradeProgress $progress, string $path, array $steps): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->applyCloudUpgradePlan($progress, $path, $steps);
	}

	/** @see Cloud\Upgrade::readUpgradeCloud() */
	private function readUpgradeCloud(DcimUpgradeProgress $progress, string $path, int $limit = 20): array
	{
		return (new Cloud\Upgrade($this->cloudContext()))->readUpgradeCloud($progress, $path, $limit);
	}

	/** @see Cloud\Upgrade::writeUpgradeCloud() */
	private function writeUpgradeCloud(DcimUpgradeProgress $progress, string $name, string $path, array $payload, string $method, ?\Closure $receipt = null): mixed
	{
		return (new Cloud\Upgrade($this->cloudContext()))->writeUpgradeCloud($progress, $name, $path, $payload, $method, $receipt);
	}

	/** @see Cloud\Upgrade::cloudUpgradeTimeout() */
	private function cloudUpgradeTimeout(DcimUpgradeProgress $progress, int $limit): int
	{
		return (new Cloud\Upgrade($this->cloudContext()))->cloudUpgradeTimeout($progress, $limit);
	}

	/** @see Cloud\Upgrade::syncCloudUpgrade() */
	private function syncCloudUpgrade(int $id, array $params, array $detail, DcimUpgradeProgress $progress): void
	{
		(new Cloud\Upgrade($this->cloudContext()))->syncCloudUpgrade($id, $params, $detail, $progress);
	}
	/** @see Cloud\ClientArea::chart() */
	public function chart($id, $host_id = 0)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->chart($id, $host_id);
	}
	/** @see Cloud\ClientArea::getChartData() */
	public function getChartData($id, $get, ?int $expectedUid = null)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->getChartData($id, $get, $expectedUid);
	}
	/** @see Cloud\Reinstallation::CrackPassword() */
	public function CrackPassword($id, $new_pass)
	{
		return (new Cloud\Reinstallation($this->cloudContext()))->CrackPassword($id, $new_pass);
	}
	/** @see Cloud\ClientArea::moduleAdminButton() */
	public function moduleAdminButton($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->moduleAdminButton($id);
	}
	/** @see Cloud\ClientArea::managePanel() */
	public function managePanel($id)
	{
		return (new Cloud\ClientArea($this->cloudContext()))->managePanel($id);
	}
	/** @see Cloud\Creation::createAccount() */
	public function createAccount($hostid)
	{
		return (new Cloud\Creation($this->cloudContext()))->createAccount($hostid);
	}

	/** @see Cloud\Creation::createCloudCustomer() */
	private function createCloudCustomer(array $params): array
	{
		return (new Cloud\Creation($this->cloudContext()))->createCloudCustomer($params);
	}

	/** @see Cloud\HostQueries::cloudOptionSelections() */
	private function cloudOptionSelections($hostid, array $names): array
	{
		return (new Cloud\HostQueries($this->cloudContext()))->cloudOptionSelections($hostid, $names);
	}

	/** @see Cloud\Creation::cloudVpcPlacement() */
	private function cloudVpcPlacement(array $payload): array
	{
		return (new Cloud\Creation($this->cloudContext()))->cloudVpcPlacement($payload);
	}

	/** @see Cloud\Creation::submitCloudCreation() */
	private function submitCloudCreation($hostid, array $params, DcimCreationAllocation $allocation, array $payload): array
	{
		return (new Cloud\Creation($this->cloudContext()))->submitCloudCreation($hostid, $params, $allocation, $payload);
	}

	/** @see Cloud\Creation::cloudCreationError() */
	private function cloudCreationError($message): array
	{
		return (new Cloud\Creation($this->cloudContext()))->cloudCreationError($message);
	}

	/** @see Cloud\Creation::finishCloudCreation() */
	private function finishCloudCreation($hostid, array $params, DcimCreationAllocation $allocation, int $cloudId): array
	{
		return (new Cloud\Creation($this->cloudContext()))->finishCloudCreation($hostid, $params, $allocation, $cloudId);
	}

	/** @see Cloud\HostQueries::validCloudDetail() */
	private function validCloudDetail(mixed $detail): bool
	{
		return (new Cloud\HostQueries($this->cloudContext()))->validCloudDetail($detail);
	}

	/** @see Cloud\FlowOperations::getTrafficUsage() */
	public function getTrafficUsage($id, $start, $end, ?int $expectedUid = null)
	{
		return (new Cloud\FlowOperations($this->cloudContext()))->getTrafficUsage($id, $start, $end, $expectedUid);
	}
	/** @see Cloud\FlowOperations::savePanelPass() */
	public function savePanelPass($hostid, $pid, $password)
	{
		return (new Cloud\FlowOperations($this->cloudContext()))->savePanelPass($hostid, $pid, $password);
	}
	/** @see Cloud\FlowOperations::resetFlow() */
	public function resetFlow($hostid, $dcimid, $nextduedate = 0, $domainstatus = "")
	{
		return (new Cloud\FlowOperations($this->cloudContext()))->resetFlow($hostid, $dcimid, $nextduedate, $domainstatus);
	}
	/** @see Cloud\FlowOperations::updateResetFlowDay() */
	public function updateResetFlowDay($hostid)
	{
		return (new Cloud\FlowOperations($this->cloudContext()))->updateResetFlowDay($hostid);
	}
	/** @see Cloud\Reinstallation::rescue() */
	public function rescue($id, $system, $temp_pass)
	{
		return (new Cloud\Reinstallation($this->cloudContext()))->rescue($id, $system, $temp_pass);
	}
	/** @see Cloud\Transport::curl() */
	public function curl($action = "", $data = [], $timeout = 30, $request = "POST", $relogin = true)
	{
		return (new Cloud\Transport($this->cloudContext()))->curl($action, $data, $timeout, $request, $relogin);
	}
	/** @see Cloud\Transport::login() */
	public function login($force = false)
	{
		return (new Cloud\Transport($this->cloudContext()))->login($force);
	}

	/** @see Cloud\Transport::loginRequest() */
	public function loginRequest(): array
	{
		return (new Cloud\Transport($this->cloudContext()))->loginRequest();
	}

	/** @see Cloud\Transport::loginAction() */
	private function loginAction(): string
	{
		return (new Cloud\Transport($this->cloudContext()))->loginAction();
	}

	/** @see Cloud\Transport::loginCredentials() */
	private function loginCredentials(): array
	{
		return (new Cloud\Transport($this->cloudContext()))->loginCredentials();
	}

	/** @see Cloud\Transport::endpoint() */
	private function endpoint(string $action): string
	{
		return (new Cloud\Transport($this->cloudContext()))->endpoint($action);
	}

	/** @see Cloud\Transport::basecurl() */
	public function basecurl($action = "", $data = [], $timeout = 30, $request = "POST", $header = [])
	{
		return (new Cloud\Transport($this->cloudContext()))->basecurl($action, $data, $timeout, $request, $header);
	}

    private function cloudContext(): Cloud\CloudContext
    {
        return new Cloud\CloudContext(
            cloud: $this,
            findCloudHostCallback: fn (...$arguments) => $this->findCloudHost(...$arguments),
            cloudOptionSelectionsCallback: fn (...$arguments) => $this->cloudOptionSelections(...$arguments),
            validCloudDetailCallback: fn (...$arguments) => $this->validCloudDetail(...$arguments),
            directoryCallback: fn () => $this->dir,
            httpCodeCallback: fn () => $this->lastHttpCode,
            setHttpCodeCallback: function ($code): void { $this->lastHttpCode = $code; },
            effects: [
                'active_log_final' => static fn (...$arguments) => active_log_final(...$arguments),
                'zjmfCurl' => static fn (...$arguments) => zjmfCurl(...$arguments),
                'date' => static fn (...$arguments) => date(...$arguments),
                'time' => static fn (...$arguments) => time(...$arguments),
                'input' => static fn (...$arguments) => input(...$arguments),
                'randStr' => static fn (...$arguments) => randStr(...$arguments),
                'aesPasswordDecode' => static fn (...$arguments) => aesPasswordDecode(...$arguments),
                'cmf_encrypt' => static fn (...$arguments) => cmf_encrypt(...$arguments),
                'curl_init' => static fn (...$arguments) => curl_init(...$arguments),
                'curl_setopt' => static fn (...$arguments) => curl_setopt(...$arguments),
                'curl_exec' => static fn (...$arguments) => curl_exec(...$arguments),
                'curl_error' => static fn (...$arguments) => curl_error(...$arguments),
                'curl_getinfo' => static fn (...$arguments) => curl_getinfo(...$arguments),
                'curl_close' => static fn (...$arguments) => curl_close(...$arguments),
            ],
        );
    }
}
