<?php

namespace App\Http\Controllers\OpenApi;

use App\Http\HostOperationRequest;
use App\Services\Products\OpenApi\HostCancellation;
use App\Services\Products\OpenApi\HostDetails;
use App\Services\Products\OpenApi\HostModule;
use App\Services\Products\OpenApi\HostOperations;
use App\Services\Renewals\OpenApi\HostRenewal;
use App\Services\Upgrades\OpenApi\HostUpgrade;
use App\Support\ContactPermissions;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * @title 产品管理
 * @description 接口说明
 */
class HostController extends \cmf\controller\HomeBaseController
{
	public function initialize()
	{
		parent::initialize();
		$action = match ($this->request->action()) {
			"hardOff" => "hard_off",
			"hardReboot" => "hard_reboot",
			"repassword" => "crack_pass",
			default => $this->request->action(),
		};
		$verifiedActions = ["on", "off", "reboot", "hard_off", "hard_reboot", "bmc", "kvm", "ikvm", "crack_pass", "rescue", "reinstall", "vnc"];
		$needsVerification = in_array($action, $verifiedActions, true);
		$managesHost = $needsVerification || in_array($action, ["reinstallBuy", "flowPacketBuy"], true);
		if ($managesHost || in_array($action, ["status", "getReinstall", "module", "charts"], true)) {
			ContactPermissions::require(request(), $managesHost ? 'manageproducts' : 'products');
		}
		if ($managesHost || in_array($action, ["status", "getReinstall"], true)) {
			$id = HostOperationRequest::routeId(request());
			if (!HostOperationRequest::owns(request(), $id)) {
				$dedicatedAction = in_array($action, ["bmc", "kvm", "ikvm", "rescue", "getReinstall", "reinstallBuy", "flowPacketBuy"], true)
					|| ($action === "status" && $this->request->get("type") !== "host");
				$status = $dedicatedAction ? 400 : 406;
				throw new HttpResponseException(response()->json(["status" => $status, "msg" => lang("ID_ERROR")]));
			}
		}
		if ($needsVerification) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,second_verify")->where("id", request()->uid)->find();
			$second_verify_action_home = explode(",", configuration("second_verify_action_home"));
			if (in_array($action, $second_verify_action_home)) {
				$second_verify_action = 1;
			} else {
				$second_verify_action = 0;
			}
			$second_verify_home = configuration("second_verify_home");
			$verification_success_1 = \think\facade\Cache::get("verification_success" . $client["phone_code"] . $client["phonenumber"]);
			$verification_success_2 = \think\facade\Cache::get("verification_success" . $client["email"]);
			if ($client["second_verify"] == 1 && !empty($second_verify_home) && !empty($second_verify_action)) {
				if (empty($verification_success_1) && empty($verification_success_2)) {
					$type = explode(",", configuration("second_verify_action_home_type"));
					$all_type = config("second_verify_action_home_type");
					$second_verify = [];
					foreach ($all_type as $v) {
						foreach ($type as $vv) {
							if ($vv == $v["name"]) {
								if ($v["name"] == "email") {
									$v["account"] = !empty($client["email"]) ? str_replace(substr($client["email"], 3, 4), "****", $client["email"]) : "未绑定邮箱";
								} elseif ($v["name"] == "phone") {
									$v["account"] = !empty($client["phonenumber"]) ? str_replace(substr($client["phonenumber"], 3, 4), "****", $client["phonenumber"]) : "未绑定手机";
								}
								$second_verify[] = $v;
							}
						}
					}
					$result["second_verify"] = $second_verify;
					throw new HttpResponseException(response()->json(["status" => 400, "data" => $result, "msg" => "This operation requires secondary verification"]));
				}
			}
			$is_certifi = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.uid", request()->uid)->where("a.id", $id)->value("c.is_certifi");
			$is_certifi = json_decode((string) $is_certifi, true) ?: [];
			if (!empty($is_certifi)) {
				if (($is_certifi[$action] ?? 0) == 1 && !checkCertify(request()->uid)) {
					throw new HttpResponseException(response()->json(["status" => 400, "msg" => lang("DCIM_CHECK_CERTIFY_ERROR")]));
				}
			}
		}
	}

	public function getHostsCates()
	{
		return (new HostDetails($this->request))->getHostsCates();
	}

	public function getHosts()
	{
		return (new HostDetails($this->request))->getHosts();
	}

	public function getHostDetail($id = 0)
	{
		return (new HostDetails($this->request))->getHostDetail($id);
	}

	public function getHostLogs($id = 0)
	{
		return (new HostDetails($this->request))->getHostLogs($id);
	}

	public function getBillLog($id = 0)
	{
		return (new HostDetails($this->request))->getBillLog($id);
	}

	public function getHostDownloads($id = 0)
	{
		$uid = $this->request->uid;
		$host_id = $id;
		if (empty($host_id)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$host_exists = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->where("id", $host_id)->find();
		if (empty($host_exists)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->field("d.id,d.title name,d.create_time,d.downloads amount,d.productdownload")->alias("d")->leftJoin("product_downloads p", "p.download_id=d.id")->where("p.product_id", $host_exists["productid"])->select()->toArray();
		foreach ($download_data as $key => $val) {
			if ($val["productdownload"] == 1 && !in_array($host_exists["domainstatus"], ["Active"])) {
				unset($download_data[$key]);
				continue;
			}
			unset($download_data[$key]["productdownload"]);
		}
		$data["download"] = $download_data;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function hostDownloadFile($id = 0, $download = 0)
	{
		$uid = $this->request->uid;
		if (empty($id)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$host_exists = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->where("id", $id)->find();
		if (empty($host_exists)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (empty($download)) {
			return json(["status" => 400, "msg" => "Download ID error"]);
		}
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->where("id", $download)->find();
		if (empty($download_data)) {
			return json(["status" => 400, "msg" => "Download file not found"]);
		}
		$productdownload = $download_data["productdownload"];
		if ($productdownload) {
			$product_download_data = \App\Support\ThinkDbBridge::name("product_downloads")->field("id,product_id")->where("download_id", $download)->select()->toArray();
			$need_product = array_column($product_download_data, "product_id");
			if (!empty($need_product)) {
				$exists_data = \App\Support\ThinkDbBridge::name("host")->field("id, domainstatus")->where("uid", $uid)->whereIn("productid", $need_product[0])->where("domainstatus", "Active")->select()->toArray();
				if (empty($exists_data[0])) {
					return json(["status" => 400, "msg" => "Download ID error"]);
				}
			} else {
				return json(["status" => 400, "msg" => "Download ID error"]);
			}
		}
		$filename = $download_data["location"];
		if ($download_data["filetype"] == "remote") {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $download)->setInc("downloads");
			\ob_clean();
			return json(["status" => 200, "data" => $this->redirect($download_data["locationname"], 302)]);
			exit;
		}
		if (file_exists(UPLOAD_PATH_DWN . "support/" . $filename)) {
			\App\Support\ThinkDbBridge::name("downloads")->where("id", $download)->setInc("downloads");
			\ob_clean();
			return download(UPLOAD_PATH_DWN . "support/" . $filename, $download_data["locationname"]);
			return json(["status" => 200, "data" => $this->download(UPLOAD_PATH_DWN . "support/" . $filename, explode("^", $filename)[1])]);
			exit;
			return $this->download(UPLOAD_PATH_DWN . "support/" . $filename, $filename);
		} else {
			return json(["status" => 400, "msg" => "The resource is lost"]);
		}
	}

	public function renewPage()
	{
		return (new HostRenewal($this->request))->renewPage();
	}

	public function renew()
	{
		return (new HostRenewal($this->request))->renew();
	}

	public function renewAuto()
	{
		return (new HostRenewal($this->request))->renewAuto();
	}

	public function renewBatchPage()
	{
		return (new HostRenewal($this->request))->renewBatchPage();
	}

	public function renewBatch()
	{
		return (new HostRenewal($this->request))->renewBatch();
	}

	public function getCancelPage($id = 0)
	{
		return (new HostCancellation($this->request))->getCancelPage($id);
	}

	public function postCancel($id = 0)
	{
		return (new HostCancellation($this->request))->postCancel($id);
	}

	public function deleteCancel($id = 0)
	{
		return (new HostCancellation($this->request))->deleteCancel($id);
	}

	public function upgradeConfigPage()
	{
		return (new HostUpgrade($this->request))->upgradeConfigPage();
	}

	public function upgradeConfig()
	{
		return (new HostUpgrade($this->request))->upgradeConfig();
	}

	public function upgradeConfigPromo()
	{
		return (new HostUpgrade($this->request))->upgradeConfigPromo();
	}

	public function upgradeConfigPromoRemove()
	{
		return (new HostUpgrade($this->request))->upgradeConfigPromoRemove();
	}

	public function upgradeConfigCheckout()
	{
		return (new HostUpgrade($this->request))->upgradeConfigCheckout();
	}

	public function upgradeHostPage()
	{
		return (new HostUpgrade($this->request))->upgradeHostPage();
	}

	public function upgradeHost()
	{
		return (new HostUpgrade($this->request))->upgradeHost();
	}

	public function upgradeHostAddPromo()
	{
		return (new HostUpgrade($this->request))->upgradeHostAddPromo();
	}

	public function upgradeHostRemovePromo()
	{
		return (new HostUpgrade($this->request))->upgradeHostRemovePromo();
	}

	public function upgradeHostCheckout()
	{
		return (new HostUpgrade($this->request))->upgradeHostCheckout();
	}

	public function module()
	{
		return (new HostModule($this->request))->module();
	}

	public function reinstallBuy()
	{
		return (new HostOperations($this->request))->reinstallBuy();
	}

	public function flowPacketBuy()
	{
		return (new HostOperations($this->request))->flowPacketBuy();
	}

	public function status()
	{
		return (new HostOperations($this->request))->status();
	}

	public function repassword()
	{
		return (new HostOperations($this->request))->repassword();
	}

	public function getReinstall()
	{
		return (new HostOperations($this->request))->getReinstall();
	}

	public function reinstall()
	{
		return (new HostOperations($this->request))->reinstall();
	}

	public function rescue()
	{
		return (new HostOperations($this->request))->rescue();
	}

	public function on()
	{
		return (new HostOperations($this->request))->on();
	}

	public function off()
	{
		return (new HostOperations($this->request))->off();
	}

	public function reboot()
	{
		return (new HostOperations($this->request))->reboot();
	}

	public function hardOff()
	{
		return (new HostOperations($this->request))->hardOff();
	}

	public function hardReboot()
	{
		return (new HostOperations($this->request))->hardReboot();
	}

	public function bmc()
	{
		return (new HostOperations($this->request))->bmc();
	}

	public function kvm()
	{
		return (new HostOperations($this->request))->kvm();
	}

	public function ikvm()
	{
		return (new HostOperations($this->request))->ikvm();
	}

	public function vnc()
	{
		return (new HostOperations($this->request))->vnc();
	}

	public function charts()
	{
		return (new HostModule($this->request))->charts();
	}

	public function custom()
	{
		return (new HostModule($this->request))->custom();
	}
}
