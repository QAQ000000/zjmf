<?php

namespace App\Http\Controllers\Home;

use App\Services\Http\DownstreamBinding;
use App\Services\Logic\ClientHostDetails;
use App\Services\Products\Home\DedicatedHostDetails;
use App\Services\Products\Home\HostCancellation;
use App\Services\Products\Home\HostDetails;
use App\Services\Products\Home\HostHeader;
use App\Services\Products\Home\HostList;
use App\Services\Products\Home\HostModule;
use App\Services\Products\Home\HostTraffic;
use App\Services\Products\Home\HostTransfers;
use App\Services\Renewals\Home\HostRenewal;

/**
 * @title 前台产品功能及接口
 * @description 接口说明：前台产品功能及接口
 */
class HostController extends CommonController
{
	private $pid;
	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "svg";
	public function construct()
	{
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}

	public function getUpgradeHost()
	{
		$orderAmount = 0;
		if (ClientHostDetails::canView(request())) {
			$requestedIds = $this->request->param("ids");
			$ids = [];
			foreach (is_array($requestedIds) ? $requestedIds : [$requestedIds] as $value) {
				$id = ClientHostDetails::positiveId($value);
				if ($id > 0) {
					$ids[] = $id;
				}
			}
			if ($ids) {
				$orderAmount = \App\Support\ThinkDbBridge::name("orders")
					->where("uid", (int) $this->request->uid)->whereIn("id", array_unique($ids))->sum("amount");
			}
		}
		return jsons(["status" => 200, "msg" => "请求成功", "data" => ["order_amount" => $orderAmount]]);
	}

	public function getList(\think\Request $request)
	{
		return (new HostList($this->lang))->getList($request);
	}

	public function postRemark(\think\Request $request)
	{
		return (new HostList($this->lang))->postRemark($request);
	}

	public function postSaveCate(\think\Request $request)
	{
		return (new HostList($this->lang))->postSaveCate($request);
	}

	public function deleteCate(\think\Request $request)
	{
		return (new HostList($this->lang))->deleteCate($request);
	}

	public function postTransferCate(\think\Request $request)
	{
		return (new HostList($this->lang))->postTransferCate($request);
	}

	public function getDetails(\think\Request $request)
	{
		return (new HostDetails())->getDetails($request);
	}

	public function getProduct(\think\Request $request)
	{
		return (new HostDetails())->getProduct($request);
	}

	public function getDown(\think\Request $request)
	{
		return (new HostDetails())->getDown($request);
	}

	public function getCancel(\think\Request $request)
	{
		return (new HostDetails())->getCancel($request);
	}

	public function getCloudOs(\think\Request $request)
	{
		return (new HostModule())->getCloudOs($request);
	}

	public function getChart(\think\Request $request)
	{
		return (new HostModule())->getChart($request);
	}

	public function getMoudle(\think\Request $request)
	{
		return (new HostModule())->getMoudle($request);
	}

	public function getFlowpacket(\think\Request $request)
	{
		return (new HostTraffic())->getFlowpacket($request);
	}

	public function getHeader(\think\Request $request)
	{
		return (new HostHeader($this->request))->getHeader($request);
	}

	public function setSslConfig(&$host_data)
	{
		(new HostHeader($this->request))->setSslConfig($host_data);
	}

	public function postNameToUser(\think\Request $request)
	{
		return (new HostTransfers())->postNameToUser($request);
	}

	public function postTransfer(\think\Request $request)
	{
		return (new HostTransfers())->postTransfer($request);
	}

	public function postCancelTranfer(\think\Request $request)
	{
		return (new HostTransfers())->postCancelTranfer($request);
	}

	public function postReceiveTranfer(\think\Request $request)
	{
		return (new HostTransfers())->postReceiveTranfer($request);
	}

	public function postRefuseTranfer(\think\Request $request)
	{
		return (new HostTransfers())->postRefuseTranfer($request);
	}

	public function getRenewPage()
	{
		return (new HostRenewal($this->request))->getRenewPage();
	}

	public function getRenewPageView()
	{
		return (new HostRenewal($this->request))->getRenewPageView();
	}

	public function getHostRecharge()
	{
		return (new HostRenewal($this->request))->getHostRecharge();
	}

	public function postRenew()
	{
		return (new HostRenewal($this->request))->postRenew();
	}

	public function postAutoRenew()
	{
		return (new HostRenewal($this->request))->postAutoRenew();
	}

	public function postBatchRenewPage()
	{
		return (new HostRenewal($this->request))->postBatchRenewPage();
	}

	public function postBatchRenew()
	{
		return (new HostRenewal($this->request))->postBatchRenew();
	}

	public function postHourDayRenew(\think\Request $request)
	{
		return (new HostRenewal($this->request))->postHourDayRenew($request);
	}

	public function postCycleToMonYear(\think\Request $request)
	{
		return (new HostRenewal($this->request))->postCycleToMonYear($request);
	}

	public function getCancelPage(\think\Request $request)
	{
		return (new HostCancellation($this->request))->getCancelPage($request);
	}

	public function postCancel(\think\Request $request)
	{
		return (new HostCancellation($this->request))->postCancel($request);
	}

	public function deleteCancel()
	{
		return (new HostCancellation($this->request))->deleteCancel();
	}

	public function getTrafficUsage(\think\Request $request)
	{
		return (new HostTraffic())->getTrafficUsage($request);
	}
	/**
	 * @time 2020-08-27
	 * @title 二次验证页面
	 * @description 二次验证页面
	 * @url host/secondverifypage
	 * @method  POST
	 * @author wyh
	 * @version v1
	 * @param   .name:type type:int require:1 desc:验证方式：email、phone等
	 * @param   .name:type type:int require:1 desc:验证方式：email、phone等
	 */
	public function postSecondVerify()
	{
		return 1;
	}
	/**
	 * 时间 2020-09-30
	 * @title 关联下游ID
	 * @description 关联下游ID
	 * @url host/setdownstream
	 * @method  POST
	 * @author hh
	 * @version v1
	 */
	public function postSetDownStream(\think\Request $request)
	{
		$uid = $request->uid;
		$params = input("post.");
		$params["id"] ??= 0;
		$host = \App\Support\ThinkDbBridge::name("host")->where("id", $params["id"])->where("uid", $uid)->find();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "产品ID错误";
			return json($result);
		}
		if ($host["productid"] != $params["pid"]) {
			$result["status"] = 406;
			$result["msg"] = "不是同一商品";
			return json($result);
		}
		try {
			$binding = app(DownstreamBinding::class)->fromInput($params);
		} catch (\InvalidArgumentException $error) {
			return json(["status" => 400, "msg" => $error->getMessage()]);
		}
		if ($binding === null) {
			return json(["status" => 400, "msg" => "参数错误"]);
		}
		app(DownstreamBinding::class)->save((int) $host["id"], (int) $uid, $binding);
		$result["status"] = 200;
		$result["msg"] = "关联成功";
		return json($result);
	}

	public function getDedicatedServer(\think\Request $request)
	{
		return (new DedicatedHostDetails())->getDedicatedServer($request);
	}

	public function getHostStatus(\think\Request $request)
	{
		return (new HostModule())->getHostStatus($request);
	}
}
