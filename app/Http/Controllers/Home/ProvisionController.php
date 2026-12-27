<?php

namespace App\Http\Controllers\Home;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientHostCharts;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\UpstreamHostSnapshot;
use App\Services\Provisioning\Home as ProvisionHome;

/**
 * @title 前台service module及接口
 * @description 接口说明：前台模块功能及接口
 */
class ProvisionController extends CommonController
{
	/** @see ProvisionHome\ClientOperations::execute() */
	public function execute()
	{
		return (new ProvisionHome\ClientOperations($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), static fn (...$arguments) => secondVerifyResultHome(...$arguments)))->execute();
	}

	/** Return a read-only, customer-scoped projection of current upstream details. */
	public function upstreamInfo(\Illuminate\Http\Request $request)
	{
		$hostId = ClientHostDetails::positiveId($request->input("id"));
		$host = ClientHostDetails::operationHost($request, $hostId);
		if (!$host) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}

		return json(app(UpstreamHostSnapshot::class)->read($host, (int) $request->attributes->get("uid")));
	}

	/** @see ProvisionHome\ClientContent::getClientAreaContent() */
	public function getClientAreaContent()
	{
		return (new ProvisionHome\ClientContent(static fn (...$arguments) => zjmfCurl(...$arguments)))->getClientAreaContent();
	}
	public function ssl()
	{
	}
	/** @see ProvisionHome\ClientContent::postClientAreaContent() */
	public function postClientAreaContent(\think\Request $request)
	{
		return (new ProvisionHome\ClientContent(static fn (...$arguments) => zjmfCurl(...$arguments)))->postClientAreaContent($request);
	}
	/** @see ProvisionHome\ClientOperations::customFunc() */
	public function customFunc($id)
	{
		return (new ProvisionHome\ClientOperations($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), static fn (...$arguments) => secondVerifyResultHome(...$arguments)))->customFunc($id);
	}
	/**
	 * 时间 2020-07-06
	 * @title 获取模块图表数据
	 * @desc 获取模块图表数据
	 * @url /provision/chart/:id
	 * @method  GET
	 * @author hh
	 * @version v1
	 * @param   .name:type type:string require:1 default: other: desc:module_chart里面的type
	 * @param   .name:select type:string require:0 default: other: desc:module_chart里面的select的value
	 * @param   .name:start type:int require:0 default: desc:开始毫秒时间戳
	 * @param   .name:end type:int require:0 default: desc:结束毫秒时间戳
	 * @return  unit:单位
	 * @return  chart_type:line线性图
	 * @return  list:图表数据@
	 * @list  time:时间
	 * @value  value:值
	 * @return  label:对应list鼠标over显示内容
	 */
	public function getChartData($id)
	{
		$id = HostOperationRequest::id($id);
		$input = $this->request->get();
		$host = ClientHostDetails::operationHost(request(), $id);
		if (!$host) {
			return json(["status" => 406, "msg" => "ID错误"]);
		}
		if ($host["domainstatus"] !== "Active") {
			return json(["status" => 406, "msg" => "不能执行该操作"]);
		}
		if (!is_string($input["type"] ?? null) || $input["type"] === "") {
			return json(["status" => 406, "msg" => "类型错误"]);
		}
		$response = ClientHostCharts::read($host, $input, (int) $this->request->uid);
		if ($response["status"] === "success") {
			return json(["status" => 200, "data" => ClientHostCharts::data($response["data"] ?? null)]);
		}
		if (in_array($response["status"], [200, "200"], true)) {
			return json($response);
		}

		return json(["status" => 400, "msg" => $response["msg"]]);
	}
	/** @see ProvisionHome\ClientOperations::execCustomButton() */
	public function execCustomButton()
	{
		return (new ProvisionHome\ClientOperations($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), static fn (...$arguments) => secondVerifyResultHome(...$arguments)))->execCustomButton();
	}
	/** @see ProvisionHome\CertificateActions::sslCertCustomButton() */
	public function sslCertCustomButton()
	{
		return (new ProvisionHome\CertificateActions($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), fn (...$arguments) => $this->assembleDownloadInfo(...$arguments)))->sslCertCustomButton();
	}
	/** @see ProvisionHome\CertificateActions::sslCertDown() */
	public function sslCertDown($orderNo)
	{
		return (new ProvisionHome\CertificateActions($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), fn (...$arguments) => $this->assembleDownloadInfo(...$arguments)))->sslCertDown($orderNo);
	}
	/** @see ProvisionHome\CertificateActions::assembleDownloadInfo() */
	public function assembleDownloadInfo($model)
	{
		return (new ProvisionHome\CertificateActions($this->request, static fn (...$arguments) => zjmfCurl(...$arguments), fn (...$arguments) => $this->assembleDownloadInfo(...$arguments)))->assembleDownloadInfo($model);
	}
}
