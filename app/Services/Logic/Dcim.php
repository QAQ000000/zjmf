<?php

namespace App\Services\Logic;

use App\Services\Dcim\Physical;

use Illuminate\Database\Query\Builder;

class Dcim
{
	public $url = "";
	public $username = "";
	public $password = "";
	public $error = false;
	public $link_error_msg = "";
	public $curl_error = "";
	public $is_admin = false;
	private $dir = CMF_ROOT . "public/vendor/dcim";
	public $user_prefix = "";
	public $log_prefix_error = "DCIM模块错误:";
	public function __construct($serverid = 0)
	{
		if (!empty($serverid)) {
			$this->setUrl($serverid);
		}
	}
	public function init($server_info = [])
	{
		return (new Physical\ConnectionSettings($this->dcimContext()))->init($server_info);
	}
	public function setUrl($serverid)
	{
		return (new Physical\ConnectionSettings($this->dcimContext()))->setUrl($serverid);
	}
	public function setUrlByHost($hostid)
	{
		return (new Physical\ConnectionSettings($this->dcimContext()))->setUrlByHost($hostid);
	}
	public function formatAccesshash($accesshash)
	{
		return (new Physical\ConnectionSettings($this->dcimContext()))->formatAccesshash($accesshash);
	}
	public function testLink()
	{
		return (new Physical\ConnectionSettings($this->dcimContext()))->testLink();
	}
	public function getIpsGroup()
	{
		return (new Physical\Catalogue($this->dcimContext()))->getIpsGroup();
	}
	public function getSaleGroup()
	{
		return (new Physical\Catalogue($this->dcimContext()))->getSaleGroup();
	}
	public function getArea()
	{
		return (new Physical\Catalogue($this->dcimContext()))->getArea();
	}
	public function getFormatOs()
	{
		return (new Physical\Catalogue($this->dcimContext()))->getFormatOs();
	}

	private function physicalHostQuery(
		$id,
		array $columns,
		array $drivers,
		array $bindingFields = ["config_option1", "api_type", "zjmf_api_id"],
	): Builder
	{
		return (new Physical\HostQueries($this->dcimContext()))->physicalHostQuery($id, $columns, $drivers, $bindingFields);
	}

	private function whmcsHostId($hostId, $productId): mixed
	{
		return (new Physical\HostQueries($this->dcimContext()))->whmcsHostId($hostId, $productId);
	}

	public function on($id, $log = true)
	{
		return (new Physical\Power($this->dcimContext()))->on($id, $log);
	}
	public function off($id, $log = true)
	{
		return (new Physical\Power($this->dcimContext()))->off($id, $log);
	}
	public function reboot($id, $log = true)
	{
		return (new Physical\Power($this->dcimContext()))->reboot($id, $log);
	}
	public function traffic($id, $params = [], ?int $expectedUid = null)
	{
		return (new Physical\HostRead($this->dcimContext()))->traffic($id, $params, $expectedUid);
	}
	public function kvm($id)
	{
		return (new Physical\LegacyConsole($this->dcimContext()))->kvm($id);
	}
	public function ikvm($id)
	{
		return (new Physical\LegacyConsole($this->dcimContext()))->ikvm($id);
	}
	public function bmc($id)
	{
		return (new Physical\Power($this->dcimContext()))->bmc($id);
	}
	public function novnc($id, $restart = false, $is_common = false, ?int $expectedUid = null)
	{
		return (new Physical\Console($this->dcimContext()))->novnc($id, $restart, $is_common, $expectedUid);
	}

	private function rentalConsole($id, array $host, bool $restart, bool $common): array
	{
		return (new Physical\Console($this->dcimContext()))->rentalConsole($id, $host, $restart, $common);
	}

	private function bmsConsole(array $host, bool $common): array
	{
		return (new Physical\Console($this->dcimContext()))->bmsConsole($host, $common);
	}

	private function whmcsConsole($id, array $host, bool $common): array
	{
		return (new Physical\Console($this->dcimContext()))->whmcsConsole($id, $host, $common);
	}

	private function consoleError(mixed $message): array
	{
		return (new Physical\Console($this->dcimContext()))->consoleError($message);
	}
	public function rescue($id, $system = 1)
	{
		return (new Physical\RescueAndPassword($this->dcimContext()))->rescue($id, $system);
	}
	public function crackPass($id, $params = [])
	{
		return (new Physical\RescueAndPassword($this->dcimContext()))->crackPass($id, $params);
	}
	public function reinstall($id, $params = [], ?int $expectedUid = null)
	{
		return (new Physical\Reinstall($this->dcimContext()))->reinstall($id, $params, $expectedUid);
	}

	private function reinstallDedicated(array $host, array $params): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->reinstallDedicated($host, $params);
	}

	private function reinstallSupplier(array $host, array $selection, array $params): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->reinstallSupplier($host, $selection, $params);
	}

	private function saveDedicatedReinstall(array $host, array $selection, string $os, string $group, array $update): void
	{
		(new Physical\Reinstall($this->dcimContext()))->saveDedicatedReinstall($host, $selection, $os, $group, $update);
	}

	private function dedicatedReinstallFailure(array $host, array $result): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->dedicatedReinstallFailure($host, $result);
	}
	public function getMirrorOsConfig($id)
	{
		return (new Physical\Reinstall($this->dcimContext()))->getMirrorOsConfig($id);
	}
	public function unsuspendReload($id, $disk_part)
	{
		return (new Physical\Reinstall($this->dcimContext()))->unsuspendReload($id, $disk_part);
	}
	public function cancelReinstall($id)
	{
		return (new Physical\Reinstall($this->dcimContext()))->cancelReinstall($id);
	}

	private function cancelReinstallTask(array $host): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->cancelReinstallTask($host);
	}
	public function reinstallStatus($id, ?\Closure $canSend = null)
	{
		return (new Physical\Reinstall($this->dcimContext()))->reinstallStatus($id, $canSend);
	}

	private function rentalReinstallStatus($id, array $response, bool $showLast): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->rentalReinstallStatus($id, $response, $showLast);
	}

	private static function reinstallStatusArray(mixed $value): array
	{
		return Physical\Reinstall::reinstallStatusArray($value);
	}

	public function detail($id, ?int $expectedUid = null)
	{
		return (new Physical\HostRead($this->dcimContext()))->detail($id, $expectedUid);
	}

	private function projectDetail(array $payload): array
	{
		return (new Physical\HostRead($this->dcimContext()))->projectDetail($payload);
	}
	public function sales($page, $limit, $group = "", $status = 1, $search = "")
	{
		return (new Physical\HostRead($this->dcimContext()))->sales($page, $limit, $group, $status, $search);
	}
	public function free($id)
	{
		return (new Physical\Lifecycle($this->dcimContext()))->free($id);
	}
	public function refreshPowerStatus($id, ?\Closure $canSend = null)
	{
		return (new Physical\PowerStatus($this->dcimContext()))->refreshPowerStatus($id, $canSend);
	}
	public function getTrafficUsage($id, $start, $end, ?int $expectedUid = null)
	{
		return (new Physical\HostRead($this->dcimContext()))->getTrafficUsage($id, $start, $end, $expectedUid);
	}
	public function suspend($id)
	{
		return (new Physical\Lifecycle($this->dcimContext()))->suspend($id);
	}
	public function unsuspend($id)
	{
		return (new Physical\Lifecycle($this->dcimContext()))->unsuspend($id);
	}
	public function terminate($id)
	{
		return (new Physical\Lifecycle($this->dcimContext()))->terminate($id);
	}
	public function getOs()
	{
		return (new Physical\Catalogue($this->dcimContext()))->getOs();
	}
	public function createApi($hostname = "", $check = true)
	{
		return (new Physical\Catalogue($this->dcimContext()))->createApi($hostname, $check);
	}
	public function checkApi($hostname = "")
	{
		return (new Physical\Catalogue($this->dcimContext()))->checkApi($hostname);
	}
	public function createAccount($hostid)
	{
		return (new Physical\AccountCreation($this->dcimContext()))->createAccount($hostid);
	}

	private function requestRentalCreation(int|string $hostId, array $host, array $params, ?int $customIpId, DcimCreationAllocation $allocation): array
	{
		return (new Physical\AccountCreation($this->dcimContext()))->requestRentalCreation($hostId, $host, $params, $customIpId, $allocation);
	}

	private function requestBmsCreation(array $params, DcimCreationAllocation $allocation): array
	{
		return (new Physical\AccountCreation($this->dcimContext()))->requestBmsCreation($params, $allocation);
	}

	private function creationRejected(array $response): array
	{
		return (new Physical\AccountCreation($this->dcimContext()))->creationRejected($response);
	}

	private function finishBmsCreation(DcimCreationAllocation $allocation, int $remoteId, mixed $message = null): array
	{
		return (new Physical\AccountCreation($this->dcimContext()))->finishBmsCreation($allocation, $remoteId, $message);
	}

	private function finishRentalCreation(int $hostId, array $host, array $params, bool $customIps, DcimCreationAllocation $allocation, int $remoteId, mixed $data = null, string $message = "开通成功"): array
	{
		return (new Physical\AccountCreation($this->dcimContext()))->finishRentalCreation($hostId, $host, $params, $customIps, $allocation, $remoteId, $data, $message);
	}

	public function upgrade($id, ?DcimUpgradeProgress $progress = null)
	{
		return (new Physical\Upgrade($this->dcimContext()))->upgrade($id, $progress);
	}

	private function upgradeRent(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		(new Physical\Upgrade($this->dcimContext()))->upgradeRent($progress, $id, $params);
	}

	private function submitRentalUpgrade(DcimUpgradeProgress $progress, int $remoteId, array $config, array $enabled): void
	{
		(new Physical\Upgrade($this->dcimContext()))->submitRentalUpgrade($progress, $remoteId, $config, $enabled);
	}

	private function readRentUpgradeTraffic(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType): array
	{
		return (new Physical\Upgrade($this->dcimContext()))->readRentUpgradeTraffic($progress, $id, $remoteId, $billType);
	}

	private function rentUpgradeWrite(DcimUpgradeProgress $progress, string $action, array $payload, int $limit = 20): void
	{
		(new Physical\Upgrade($this->dcimContext()))->rentUpgradeWrite($progress, $action, $payload, $limit);
	}

	private function upgradeRentTrafficStatus(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType, float $percent): void
	{
		(new Physical\Upgrade($this->dcimContext()))->upgradeRentTrafficStatus($progress, $id, $remoteId, $billType, $percent);
	}

	private function readRentUpgradeIps(DcimUpgradeProgress $progress, int $remoteId, array $settings): array
	{
		return (new Physical\Upgrade($this->dcimContext()))->readRentUpgradeIps($progress, $remoteId, $settings);
	}

	private function upgradeBms(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		(new Physical\Upgrade($this->dcimContext()))->upgradeBms($progress, $id, $params);
	}

	private function submitBmsUpgrade(DcimUpgradeProgress $progress, string $path, array $target): void
	{
		(new Physical\Upgrade($this->dcimContext()))->submitBmsUpgrade($progress, $path, $target);
	}

	private function syncBmsUpgrade(DcimUpgradeProgress $progress, int $id, string $path): void
	{
		(new Physical\Upgrade($this->dcimContext()))->syncBmsUpgrade($progress, $id, $path);
	}

	private function readBmsUpgradeDetail(DcimUpgradeProgress $progress, string $path): array
	{
		return (new Physical\Upgrade($this->dcimContext()))->readBmsUpgradeDetail($progress, $path);
	}

	private function readUpgradeResponse(DcimUpgradeProgress $progress, int $limit, string $message, \Closure $request): array
	{
		return (new Physical\Upgrade($this->dcimContext()))->readUpgradeResponse($progress, $limit, $message, $request);
	}

	private function bmsUpgradeWrite(DcimUpgradeProgress $progress, string $key, string $path, array $data, string $method, int $limit = 20): void
	{
		(new Physical\Upgrade($this->dcimContext()))->bmsUpgradeWrite($progress, $key, $path, $data, $method, $limit);
	}
	public function assignServer($id, $dcimid)
	{
		return (new Physical\ServerAssignment($this->dcimContext()))->assignServer($id, $dcimid);
	}
	public function resetFlow($hostid, $dcimid, $nextduedate = 0)
	{
		return (new Physical\Flow($this->dcimContext()))->resetFlow($hostid, $dcimid, $nextduedate);
	}
	public function savePanelPass($hostid, $pid, $password)
	{
		return (new Physical\Flow($this->dcimContext()))->savePanelPass($hostid, $pid, $password);
	}
	public function getPanelPass($hostid, $pid)
	{
		return (new Physical\Flow($this->dcimContext()))->getPanelPass($hostid, $pid);
	}
	public function overTraffic($hostid, $dcimid, $bill_type = "month")
	{
		return (new Physical\Flow($this->dcimContext()))->overTraffic($hostid, $dcimid, $bill_type);
	}
	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		return (new Physical\Flow($this->dcimContext()))->buyFlowPacket($params, $deliveryAccepted);
	}
	public function serverDetailflowData($hostid, $dcimid, $unit = "GB")
	{
		return (new Physical\Flow($this->dcimContext()))->serverDetailflowData($hostid, $dcimid, $unit);
	}
	public function post($action, $data = [], $timeout = 30)
	{
		return (new Physical\Transport($this->dcimContext()))->post($action, $data, $timeout);
	}
	public function curl_get($url, $timeout = 30)
	{
		return (new Physical\Transport($this->dcimContext()))->curl_get($url, $timeout);
	}
	public function bmsLcGroup()
	{
		return (new Physical\Catalogue($this->dcimContext()))->bmsLcGroup();
	}
	public function bmsOs()
	{
		return (new Physical\Catalogue($this->dcimContext()))->bmsOs();
	}
	public function moduleAdminButton($id)
	{
		return (new Physical\ModuleViews($this->dcimContext()))->moduleAdminButton($id);
	}
	public function moduleClientButton($id)
	{
		return (new Physical\ModuleViews($this->dcimContext()))->moduleClientButton($id);
	}
	public function moduleClientArea($id)
	{
		return (new Physical\ModuleViews($this->dcimContext()))->moduleClientArea($id);
	}
	public function moduleAllowFunction()
	{
		return (new Physical\ModuleViews($this->dcimContext()))->moduleAllowFunction();
	}
	public function createSnap($id)
	{
		return (new Physical\Snapshots($this->dcimContext()))->createSnap($id);
	}
	public function deleteSnap($id)
	{
		return (new Physical\Snapshots($this->dcimContext()))->deleteSnap($id);
	}
	public function restoreSnap($id)
	{
		return (new Physical\Snapshots($this->dcimContext()))->restoreSnap($id);
	}
	public function createBackup($id)
	{
		return (new Physical\Backups($this->dcimContext()))->createBackup($id);
	}
	public function deleteBackup($id)
	{
		return (new Physical\Backups($this->dcimContext()))->deleteBackup($id);
	}
	public function restoreBackup($id)
	{
		return (new Physical\Backups($this->dcimContext()))->restoreBackup($id);
	}
	public function moduleClientAreaDetail($id, $key, $api_url = "")
	{
		return (new Physical\ModuleViews($this->dcimContext()))->moduleClientAreaDetail($id, $key, $api_url);
	}
	public function execCustomButton($host_data, $func = "")
	{
		return (new Physical\RescueAndPassword($this->dcimContext()))->execCustomButton($host_data, $func);
	}
	public function bmsCrackPassword($id, $new_pass)
	{
		return (new Physical\RescueAndPassword($this->dcimContext()))->bmsCrackPassword($id, $new_pass);
	}
	public function bmsHardOff($id)
	{
		return (new Physical\Power($this->dcimContext()))->bmsHardOff($id);
	}
	public function bmsHardReboot($id)
	{
		return (new Physical\Power($this->dcimContext()))->bmsHardReboot($id);
	}
	public function bmsReinstall($id, $os, $os_name)
	{
		return (new Physical\Reinstall($this->dcimContext()))->bmsReinstall($id, $os, $os_name);
	}

	private function reinstallBms(array $host, mixed $os, string $name): array
	{
		return (new Physical\Reinstall($this->dcimContext()))->reinstallBms($host, $os, $name);
	}
	public function sync($id)
	{
		return (new Physical\HostSync($this->dcimContext()))->sync($id);
	}
	public function bmsCurl($action, $data = [], $request = "POST", $timeout = 30)
	{
		return (new Physical\Transport($this->dcimContext()))->bmsCurl($action, $data, $request, $timeout);
	}

    private function dcimContext(): Physical\DcimContext
    {
        return new Physical\DcimContext(
            driver: $this,
            directory: fn () => $this->dir,
            physicalHostQueryCallback: fn (...$arguments) => $this->physicalHostQuery(...$arguments),
            whmcsHostIdCallback: fn (...$arguments) => $this->whmcsHostId(...$arguments),
            effects: [
                'active_log_final' => static fn (...$arguments) => active_log_final(...$arguments),
                'zjmfCurl' => static fn (...$arguments) => zjmfCurl(...$arguments),
                'whmcsCurlPost' => static fn (...$arguments) => whmcsCurlPost(...$arguments),
                'commonCurl' => static fn (...$arguments) => commonCurl(...$arguments),
                'pushHostInfo' => static fn (...$arguments) => pushHostInfo(...$arguments),
                'time' => static fn (...$arguments) => time(...$arguments),
                'date' => static fn (...$arguments) => date(...$arguments),
                'file_put_contents' => static fn (...$arguments) => file_put_contents(...$arguments),
                'curl_init' => static fn (...$arguments) => curl_init(...$arguments),
                'curl_setopt' => static fn (...$arguments) => curl_setopt(...$arguments),
                'curl_exec' => static fn (...$arguments) => curl_exec(...$arguments),
                'curl_errno' => static fn (...$arguments) => curl_errno(...$arguments),
                'curl_error' => static fn (...$arguments) => curl_error(...$arguments),
                'curl_getinfo' => static fn (...$arguments) => curl_getinfo(...$arguments),
                'curl_close' => static fn (...$arguments) => curl_close(...$arguments),
            ],
        );
    }
}
