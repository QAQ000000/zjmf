<?php

namespace App\Services\Products\OpenApi;

final class HostCancellation
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	public function getCancelPage($id = 0)
	{
		$uid = $this->request->uid;
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.productid,h.billingcycle,h.domainstatus,h.dedicatedip,p.name as productname,g.name as groupname")->alias("h")->leftJoin("products p", "p.id = h.productid")->leftJoin("product_groups g", "g.id=p.gid")->where("h.id", $id)->where("h.uid", $uid)->find();
		if (empty($host_data)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!in_array($host_data["domainstatus"], ["Active", "Suspended"])) {
			return json(["status" => 400, "msg" => "Only activated or suspended products can apply for cancellation"]);
		}
		$info = "";
		$info .= "请求取消:" . $host_data["groupname"] . " - " . $host_data["productname"];
		if (!empty($host_data["dedicatedip"])) {
			$info .= "(" . $host_data["dedicatedip"] . ")";
		}
		$returndata = [];
		$host_cancel = \App\Support\ThinkDbBridge::name("cancel_requests")->field("type,reason")->where("relid", $id)->find();
		$returndata["cancel"] = $host_cancel ?? [];
		return json(["status" => 200, "data" => $returndata]);
	}

	public function postCancel($id = 0)
	{
		$param = $this->request->param();
		$uid = $this->request->uid;
		$type = $param["type"] ?? "";
		$reason = $param["reason"] ?? "";
		if (empty($id)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!in_array($type, ["Immediate", "Endofbilling"], true)) {
			return json(["status" => 400, "msg" => "Type error"]);
		}
		if (!is_string($reason) || trim($reason) === "") {
			return json(["status" => 400, "msg" => "You must submit the reasons for the withdrawal"]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,domainstatus,productid")->where("id", $id)->where("uid", $uid)->find();
		if (empty($host_data)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!in_array($host_data["domainstatus"], ["Active", "Suspended"])) {
			return json(["status" => 400, "msg" => "Only activated or suspended products can apply for cancellation"]);
		}
		$product_data = \App\Support\ThinkDbBridge::name("products")->where("id", $host_data["productid"])->find();
		if (empty($product_data["cancel_control"])) {
			return json(["status" => 400, "msg" => "The product cannot be cancelled"]);
		}
		$cancel_data = \App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $id)->where("delete_time", 0)->find();
		if (!empty($cancel_data)) {
			return json(["status" => 400, "msg" => "A cancellation request for this product already exists"]);
		}
		$udata = ["relid" => $id, "type" => $type ?? "Immediate", "reason" => $reason, "create_time" => time()];
		$cancelid = \App\Support\ThinkDbBridge::name("cancel_requests")->insertGetId($udata);
		if (!empty($cancelid)) {
			active_log_final("产品 #Host ID:{$id}进行停用", $uid, 2, $id, 2);
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		} else {
			return json(["status" => 400, "msg" => "Request failed, please try again or contact customer service"]);
		}
	}

	public function deleteCancel($id = 0)
	{
		$uid = intval($this->request->uid);
		$id = intval($id);
		$host = \App\Support\ThinkDbBridge::name("host")->field("id")->where("id", $id)->where("uid", $uid)->find();
		if (empty($host)) {
			return json(["status" => 404, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		\App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $id)->where("delete_time", 0)->delete();
		active_log_final("产品 #Host ID:{$id} 取消停用请求成功", $uid, 2, $id, 2);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
}
