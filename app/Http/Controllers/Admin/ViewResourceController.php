<?php

namespace App\Http\Controllers\Admin;

class ViewResourceController extends ViewAdminBaseController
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
	 * 手动资源
	 */
	public function munualresource(\think\Request $request)
	{
		$param = $request->param();
		$result["navTabs"] = [["label" => "资源管理", "name" => "zy"], ["label" => "上游设置", "name" => "sy"]];
		$result["seleTab"] = ($this->originalQuery()["seleTab"] ?? null) ?: "zy";
		$result["tip"] = "详细统计收入、支出记录及总额。<a href='https://bbs.idcsmart.com/forum.php?mod=viewthread&tid=354&fromuid=39' target='_blank'>帮助文档</a>";
		if ($result["seleTab"] == "zy") {
			$result["btnText"] = "添加资源";
			$res = controller("upperReaches");
			$options = $res->index($request, app(\App\Services\Admin\Suppliers\ManualSupplierRegistry::class));
			$list = [["label" => "", "value" => ""]];
			foreach ($options["data"] as $op) {
				$option["label"] = $op["name"];
				$option["value"] = $op["id"];
				array_push($list, $option);
			}
			$result["seachList"] = [["type" => "text", "label" => "主IP", "name" => "in_ip", "content" => ""], ["type" => "select", "label" => "上游", "name" => "pid", "content" => "", "list" => $list]];
			$result["titleList"] = ["重装/破解", "电源", "IP", "配置", "用户名/密码", "上游", "成本", "关联客户（产品）", "到期时间", "操作"];
			$result["modalTitle"] = $result["btnText"];
			$result["page"] = ($param["page"] ?? null) ?: 1;
			$upperReaches = controller("upperReaches");
			$res = $upperReaches->upperIndex($request, app(\App\Services\Admin\Suppliers\ManualResourceManager::class));
			$result["pageSize"] = $this->ajaxPages($res["data"], 10, $result["page"], $res["total"]);
			foreach ($res["data"] as &$item) {
				$item["names"] = str_replace("#/customer-view/product-innerpage", "/admin/clientsviewservices", $item["names"]);
				$item["nextduedate"] = $item["nextduedate"] ? date("Y-m-d", $item["nextduedate"]) : "-";
				$item["paid_time"] = $item["paid_time"] ? date("Y-m-d", $item["paid_time"]) : "-";
				$item["ipcount"] = count($item["ip"]);
			}
			$result["data"] = $res["data"];
			$result["total"] = $res["total"];
		} else {
			$result["btnText"] = "添加上游";
		}
		return $this->display($result);
	}
	/**
	 * 添加资源
	 */
	public function addOrEditresource(\think\Request $request)
	{
		$param = $request->param();
		$result["id"] = $param["id"] ?? 0;
		$res = controller("upperReaches");
		$options = $res->index($request, app(\App\Services\Admin\Suppliers\ManualSupplierRegistry::class));
		$list = [["label" => "", "value" => ""]];
		foreach ($options["data"] as $op) {
			$option["label"] = $op["name"];
			$option["value"] = $op["id"];
			array_push($list, $option);
		}
		$result["sylist"] = $list;
		$options2 = $res->addupperpage($request, app(\App\Services\Admin\Suppliers\ManualResourceManager::class));
		$result["kzfslist"] = $options2;
		if (!empty($param["id"])) {
			$result["title"] = "编辑资源管理";
		} else {
			$result["title"] = "添加资源管理";
		}
		return $this->display($result);
	}
	/**
	 * 添加上游
	 */
	public function upStreamedit(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
	/**
	 * API对接
	 */
	public function zjmfapi(\think\Request $request)
	{
		$result["data"] = "test";
		return $this->display($result);
	}
}
