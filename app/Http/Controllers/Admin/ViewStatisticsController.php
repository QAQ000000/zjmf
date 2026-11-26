<?php

namespace App\Http\Controllers\Admin;

class ViewStatisticsController extends ViewAdminBaseController
{
	public function display($data)
	{
		// display() 的入参可能来自 jsonrule()，其默认返回 JsonResponse 而非数组；
		// 视图层需要原始数据，这里统一解包。
		if ($data instanceof \Symfony\Component\HttpFoundation\JsonResponse) {
			$data = $data->getData(true);
		} elseif ($data instanceof \Symfony\Component\HttpFoundation\Response) {
			$data = json_decode($data->getContent(), true) ?: [];
		}
		$data = is_array($data) ? $data : [];

		// REDIRECT_URL 是 Apache 专有变量，nginx / 内置服务器下不存在；
		// 统一交给 view() 按当前路由兜底推导模板名。
		$arr = preg_split("/\\//", $_SERVER["REDIRECT_URL"] ?? "");
		return $this->view($arr[2] ?? "", $data);
	}
	/**
	 * 年度收入统计
	 */
	public function annualstatistics(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
	/**
	 * 新客户
	 */
	public function newcustomer(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
	/**
	 * 产品收入
	 */
	public function productrevenue(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
	/**
	 * 收入排名
	 */
	public function revenueranking(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
}