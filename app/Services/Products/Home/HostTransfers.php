<?php

namespace App\Services\Products\Home;

final class HostTransfers
{
	/**
	 * @title 产品转移根据邮箱或手机号获取用户信息
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/nametouser
	 * @method POST
	 * @param .name:tranfer_name type:string require:1 default: other: desc:查找到邮箱或者手机号
	 * @return id:用户id(调用转移时需要)
	 * @return username:用户名(展示给客户确认)
	 */
	public function postNameToUser(\think\Request $request)
	{
		$uid = $request->uid;
		$tranfer_name = $request->tranfer_name;
		$tranfer_info = null;
		if (\think\facade\Validate::isEmail($tranfer_name)) {
			$tranfer_info = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("email", $tranfer_name)->find();
		} else {
			if (\think\facade\Validate::isMobile($tranfer_name)) {
				$tranfer_info = \App\Support\ThinkDbBridge::name("clients")->field("id,username")->where("phonenumber", "like", "%" . $tranfer_name)->find();
			}
		}
		if (empty($tranfer_info)) {
			return json(["status" => 400, "msg" => "账户不存在"]);
		}
		if ($tranfer_info["id"] == $uid) {
			return json(["status" => 406, "msg" => lang("YOU_CANNOT_TRANSFER_THE_PRODUC")]);
		}
		$system_certifi = configuration("certifi_open");
		$Cloents = new \app\home\model\ClientsModel();
		$user_certifi = $Cloents->getUserCertifi($tranfer_info["id"]);
		if ($system_certifi == 1 && empty($user_certifi)) {
			return json(["status" => 406, "msg" => lang("THE_SYSTEM_REQUIRES_THE_RECEIVER_TO_PASS_THE_REAL_NAME_VERIFICATION")]);
		}
		if (!empty($tranfer_info)) {
			return json(["status" => 200, "data" => $tranfer_info]);
		} else {
			return json(["status" => 406, "msg" => lang("USER_NOT_FOUND_PLEASE_CHECK")]);
		}
	}

	/**
	 * @title 提交转移请求
	 * @description 接口说明:提交转移请求
	 * @author 萧十一郎
	 * @url host/transfer
	 * @method POST
	 * @param .name:host_id type:number require:1 default: other: desc:主机id
	 * @param .name:remarks type:string require:1 default: other: desc:备注
	 * @param .name:transfer_uid type:number require:1 default: other: desc:接收人id
	 */
	public function postTransfer(\think\Request $request)
	{
		$uid = $request->uid;
		$param = $request->param();
		$host_id = intval($param["host_id"] ?? 0); // unguarded read was a 500 on transfer
		$remarks = $param["remarks"] ?? "";
		$transfer_uid = intval($param["transfer_uid"] ?? 0);
		if ($uid == $transfer_uid) {
			return json(["status" => 406, "msg" => lang("YOU_CANNOT_TRANSFER_THE_PRODUC")]);
		}
		if (empty($param["host_id"])) {
			return json(["status" => 406, "msg" => lang("TRANSFERRED_PRODUCT_CANNOT")]);
		}
		if (empty($remarks)) {
			return json(["status" => 406, "msg" => lang("NOTE_CANNOT_BE_EMPTY")]);
		}
		if (empty($transfer_uid)) {
			return json(["status" => 406, "msg" => lang("TRANSFER_TO_USER_CANNOT_BE_EMP")]);
		}
		$transfer_user_data = \App\Support\ThinkDbBridge::name("clients")->find($transfer_uid);
		if (empty($transfer_user_data)) {
			return json(["status" => 406, "msg" => lang("RECEIVER_DOES_NOT_EXIST")]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.productid,h.domainstatus,h.billingcycle,p.pay_method  as payment_type")->alias("h")->leftJoin("products p", "p.id=h.productid")->where("h.id", $host_id)->where("h.uid", $uid)->find();
		if (empty($host_data)) {
			return json(["status" => 406, "msg" => lang("TRANSFERRED_PRODUCT_NOT_FOUND")]);
		}
		if ($host_data["domainstatus"] != "Active") {
			return json(["status" => 406, "msg" => lang("PRODUCT_STATUS_MUST_BE_ACTIVE")]);
		}
		if (in_array($host_data["billingcycle"], ["ontrial", "hour", "day"]) || $host_data["payment_type"] == "postpaid") {
			return json(["status" => 406, "msg" => lang("TRIAL_OR_POSTPAID_PRODUCTS")]);
		}
		$has_transfer = \App\Support\ThinkDbBridge::name("transfer")->where("host_id", $host_id)->find();
		if (!empty($has_transfer)) {
			return json(["status" => 406, "msg" => lang("THE_TRANSFER_REQUEST_HAS_BEEN")]);
		}
		$idata = ["uid" => $uid, "host_id" => $host_id, "transfer_uid" => $transfer_uid, "remarks" => $remarks, "status" => 0, "create_time" => time()];
		$transfer_id = \App\Support\ThinkDbBridge::name("transfer")->insertGetId($idata);
		$description = "提交转移请求成功 - transfer ID:" . $transfer_id . "，Host ID:" . $host_id;
		active_logs($description, $uid);
		active_logs($description, $uid, "", 2);
		return json(["status" => 200, "msg" => lang("THE_TRANSFER_REQUEST_HAS_AUTO_CANCEL")]);
	}

	/**
	 * @title 取消产品转移(发起端)
	 * @description 接口说明:用户取消转移
	 * @author 萧十一郎
	 * @url host/canceltranfer
	 * @method POST
	 * @param .name:transfer_id type:number require:1 default: other: desc:转移id(有请求时会显示到产品内页)
	 */
	public function postCancelTranfer(\think\Request $request)
	{
		$uid = $request->uid;
		$transfer_id = $request->transfer_id;
		if (empty($transfer_id)) {
			return json(["status" => 406, "msg" => "取消的请求不存在"]);
		}
		$tranfer_data = \App\Support\ThinkDbBridge::name("transfer")->where("uid", $uid)->where("id", $transfer_id)->find();
		if (empty($tranfer_data)) {
			return json(["status" => 406, "msg" => "取消的请求不存在"]);
		}
		\App\Support\ThinkDbBridge::name("transfer")->delete($transfer_id);
		$description = "取消转移产品成功 - transfer ID:" . $transfer_id;
		active_logs($description, $uid);
		active_logs($description, $uid, "", 2);
		return json(["status" => 200, "msg" => "取消转移成功"]);
	}

	/**
	 * @title 接收产品转移(接收端)
	 * @description 接口说明:接收产品转移
	 * @author 萧十一郎
	 * @url host/teceivetranfer
	 * @method POST
	 * @param .name:transfer_id type:number require:1 default: other: desc:转移id
	 */
	public function postReceiveTranfer(\think\Request $request)
	{
		$uid = $request->uid;
		$transfer_id = $request->transfer_id;
		$transfer_data = \App\Support\ThinkDbBridge::name("transfer")->where("transfer_uid", $uid)->where("id", $transfer_id)->where("status", 0)->find();
		if (empty($transfer_data)) {
			return json(["status" => 406, "msg" => "转移请求未找到"]);
		}
		$host_id = $transfer_data["host_id"];
		\App\Support\ThinkDbBridge::startTrans();
		try {
			\App\Support\ThinkDbBridge::name("host")->where("id", $host_id)->update(["uid" => $uid]);
			\App\Support\ThinkDbBridge::name("transfer")->where("id", $transfer_id)->update(["status" => 1]);
			\App\Support\ThinkDbBridge::commit();
			$description = "接收产品成功 - transfer ID:" . $transfer_id . " - Host ID:" . $host_id;
			active_logs($description, $uid);
			active_logs($description, $uid, "", 2);
			return json(["status" => 200, "msg" => "接收产品成功"]);
		} catch (\think\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return json(["status" => 406, "msg" => "接收产品失败"]);
		}
	}

	/**
	 * @title 拒绝产品转移(接收端)
	 * @description 接口说明:拒绝产品转移
	 * @author 萧十一郎
	 * @url host/refusetranfer
	 * @method POST
	 * @param .name:transfer_id type:number require:1 default: other: desc:转移id
	 */
	public function postRefuseTranfer(\think\Request $request)
	{
		$uid = $request->uid;
		$transfer_id = $request->transfer_id;
		$transfer_data = \App\Support\ThinkDbBridge::name("transfer")->where("transfer_uid", $uid)->where("id", $transfer_id)->where("status", 0)->find();
		if (empty($transfer_data)) {
			return json(["status" => 406, "msg" => "转移请求未找到"]);
		}
		\App\Support\ThinkDbBridge::name("transfer")->where("id", $transfer_id)->update(["status" => 2]);
		return json(["status" => 200, "msg" => "已取消接收该产品"]);
	}
}
