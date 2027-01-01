<?php

namespace App\Services\Products\Home;

use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class HostCancellation
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	/**
	 * @title 请求取消页面
	 * @description 接口说明:请求取消页面
	 * @author 萧十一郎
	 * @url host/cancelpage
	 * @method GET
	 * @param .name:id type:int require:1 default: other: desc:申请取消的产品id
	 * @return info:显示在页面上的提示信息
	 * @return reason:默认两个原因,可选，可填
	 * @return type:类型，Immediate(立即)，Endofbilling(等待账单周期结束)。写死在页面上
	 */
	public function getCancelPage(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'products');
		$id = intval($request->id);
		$uid = $request->uid;
		if (empty($id)) {
			return json(["status" => 406, "msg" => "未找到该产品"]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.productid,h.billingcycle,h.domainstatus,h.dedicatedip,p.name as productname,g.name as groupname")->alias("h")->leftJoin("products p", "p.id = h.productid")->leftJoin("product_groups g", "g.id=p.gid")->where("h.id", $id)->where("h.uid", $uid)->find();
		if (empty($host_data)) {
			return json(["status" => 406, "msg" => "未找到该产品"]);
		}
		if (!in_array($host_data["domainstatus"], ["Active", "Suspended"])) {
			return json(["status" => 406, "msg" => "产品为已激活或者暂停的产品才能申请取消"]);
		}
		$info = "";
		$info .= "请求取消:" . $host_data["groupname"] . " - " . $host_data["productname"];
		if (!empty($host_data["dedicatedip"])) {
			$info .= "(" . $host_data["dedicatedip"] . ")";
		}
		$returndata = [];
		$returndata["info"] = $info;
		$reason = [];
		$cancel_reason = \App\Support\ThinkDbBridge::name("cancel_reason")->select()->toArray();
		foreach ($cancel_reason as $key => $value) {
			$reason[] = $value["reason"];
		}
		$returndata["reason"] = $reason;
		return jsons(["status" => 200, "msg" => "", "data" => $returndata]);
	}

	/**
	 * @title 提交请求取消请求
	 * @description 接口说明:提交请求取消请求
	 * @author 萧十一郎
	 * @url host/cancel
	 * @method POST
	 * @param .name:id type:int require:1 default: other: desc:申请取消的产品id
	 * @param .name:type type:string require:1 default: other: desc:Immediate(立即),Endofbilling(等待账单周期结束)
	 * @param .name:reason type:string require:1 default: other: desc:申请取消该产品的描述信息
	 * @return  other:成功后的描述信息：感謝您。 您的撤銷申請已經被送出，我們將盡速處理。若您不慎誤操作本功能，請立即建立服務單告知我們取消本次撤銷申請，以免您的服務帳戶被移除。
	 */
	public function postCancel(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$param = $request->param();
		$id = intval($param["id"] ?? 0);
		$uid = $request->uid;
		$type = $param["type"] ?? "";
		$reason = $param["reason"] ?? "";
		if (empty($id)) {
			return json(["status" => 406, "msg" => "未找到该产品"]);
		}
		if (!in_array($type, ["Immediate", "Endofbilling"])) {
			return json(["status" => 406, "msg" => "取消类型错误"]);
		}
		if (empty($reason)) {
			return json(["status" => 406, "msg" => "您必须提交申请撤销的理由"]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,domainstatus,productid")->where("id", $id)->where("uid", $uid)->find();
		if (empty($host_data)) {
			if ($request->is_api) {
                return json(["status" => 200, "msg" => "请求成功"]);
            }
			return json(["status" => 406, "msg" => "产品未找到"]);
		}
		if (!in_array($host_data["domainstatus"], ["Active", "Suspended"])) {
			if ($request->is_api && $host_data["domainstatus"] == "Deleted") {
                return json(["status" => 200, "msg" => "请求成功"]);
            }
			return json(["status" => 406, "msg" => "产品为已激活或者暂停的产品才能申请取消"]);
		}
		$product_data = \App\Support\ThinkDbBridge::name("products")->where("id", $host_data["productid"])->find();
		if (!$product_data["cancel_control"]) {
			return json(["status" => 406, "msg" => "产品不能申请取消"]);
		}
		$cancel_data = \App\Support\ThinkDbBridge::name("cancel_requests")->where("relid", $id)->where("delete_time", 0)->find();
		if (!empty($cancel_data)) {
			return json(["status" => 406, "msg" => "已存在该产品的取消请求"]);
		}
		$udata = ["relid" => $id, "type" => $type ?? "Immediate", "reason" => $reason, "create_time" => time()];
		$cancelid = \App\Support\ThinkDbBridge::name("cancel_requests")->insertGetId($udata);
		if (!empty($cancelid)) {
			active_log_final("产品 #Host ID:{$id}进行停用", $uid, 2, $id, 2);
			return json(["status" => 200, "msg" => "请求成功"]);
		} else {
			return json(["status" => 406, "msg" => "请求失败，请重试或联系客服"]);
		}
	}

	/**
	 * @title 删除 产品取消请求
	 * @description 接口说明:删除 产品取消请求
	 * @author wyh
	 * @url host/cancel
	 * @method DELETE
	 * @param .name:id type:int require:1 default: other: desc:产品id
	 */
	public function deleteCancel()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'orders');
		$uid = (int) $this->request->uid;
		$hid = (int) $this->request->param("id", 0);
		$host = DB::table("host")->where("id", $hid)->where("uid", $uid);
		if (!$hid || !$host->exists()) {
			return jsons(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		DB::table("cancel_requests")->whereIn("relid", $host->select("id"))->where("delete_time", 0)->delete();
		active_log_final("产品 #Host ID:{$hid} 取消停用请求成功", $uid, 2, $hid, 2);
		return jsons(["status" => 200, "msg" => lang("取消停用请求成功")]);
	}
}
