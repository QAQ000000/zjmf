<?php

namespace App\Services\Admin\Hosts;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Upgrade;
use App\Support\ThinkDbBridge;

final class HostUpdate
{
	public function save(array $param, callable $checkClient, array|string $lang): array
	{
		$param += [
			"username" => "", "password" => "", "termination_date" => 0, "initiative_renew" => 0,
			"promoid" => 0, "dedicatedip" => "", "assignedips" => "", "overideautosuspend" => 0,
			"overidesuspenduntil" => 0, "auto_terminate_reason" => "", "notes" => "", "custom" => [],
		];
		$hostid = filter_var($param['hostid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		if (!$hostid) {
			return ['status' => 406, 'msg' => '产品未找到'];
		}
		$host_data = ThinkDbBridge::name("host")->where("id", $hostid)->find();
		if (empty($host_data)) {
			return ["status" => 406, "msg" => "产品未找到"];
		}
		$log_desc = "";
		$uid = $host_data["uid"];
		if (!$checkClient($uid)) {
			return ["status" => 400, "msg" => \lang("NOT_USER_ID")];
		}
		$info = "";
		$oldproductid = (int) $host_data["productid"];
		$productid = (int) ($param["productid"] ?? $oldproductid);
		$product_info = ThinkDbBridge::name("products")->where("id", $oldproductid)->find();
		$binding = HostUpstreamBinding::apply($host_data, $product_info);
		$productChanges = [];
		if ($oldproductid !== $productid) {
			$target = ThinkDbBridge::name("products")->where("id", $productid)->find();
			if (!$target) {
				return ["status" => 400, "msg" => "更改到" . $productid . "失败，未找到该产品"];
			}
			if (!Upgrade::canChangeProductBinding($binding, $target, runModule: false)) {
				return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
			}
			$log_desc .= "产品/服务由“" . ($product_info["name"] ?? "") . "”更改为“" . $target["name"] . "”，";
			$productChanges = ["productid" => $productid] + HostUpstreamBinding::snapshot($target);
		}
		$validate = new \app\admin\validate\HostValidate();
		$param = $validate->normalize($param, $host_data);
		if (!$validate->check($param)) {
			return ['status' => 406, 'msg' => $validate->getError()];
		}
		foreach (['regdate', 'nextduedate', 'termination_date', 'overidesuspenduntil'] as $field) {
			if (!is_numeric($param[$field]) || $param[$field] < 0 || $param[$field] > 2147483647) {
				return ['status' => 406, 'msg' => '日期超出允许范围'];
			}
		}
		$udata = ["regdate" => $param["regdate"], "firstpaymentamount" => $param["firstpaymentamount"], "amount" => $param["amount"], "nextduedate" => $param["nextduedate"], "termination_date" => $param["termination_date"] ?? 0, "username" => $param["username"] ?? "", "password" => $param["password"] ? cmf_encrypt($param["password"]) : "", "billingcycle" => $param["billingcycle"], "payment" => $param["payment"], "domain" => $param["domain"], "domainstatus" => $param["domainstatus"], "promoid" => $param["promoid"] ?? 0, "dedicatedip" => $param["dedicatedip"] ?? "", "assignedips" => $param["assignedips"] ?? "", "overideautosuspend" => $param["overideautosuspend"] ?? 0, "overidesuspenduntil" => $param["overidesuspenduntil"] ?? 0, "auto_terminate_end_cycle" => (int) $param["auto_terminate_end_cycle"], "auto_terminate_reason" => $param["auto_terminate_reason"] ?? "", "notes" => \App\Support\Credentials\HostNotes::redact((string) ($param["notes"] ?? "")), "port" => $param["port"] ?? 0, "initiative_renew" => $param["initiative_renew"] ?? 0, "upstream_cost" => $param["upstream_cost"] ?? 0] + $productChanges;

		$product_type = $binding["type"];
		if ($binding["api_type"] === "normal" && ($product_type == "dcimcloud" || $product_type == "dcim")) {
			$udata["dcimid"] = \intval($param["dcimid"]);
			if ($host_data["dcimid"] > 0 && $param["dcimid"] <= 0) {
				$udata["username"] = "";
				$udata["password"] = "";
				$udata["dedicatedip"] = "";
				$udata["assignedips"] = "";
			}
		}
		if ($binding["api_type"] === "zjmf_api" && $param["dcimid"] != $host_data["dcimid"]) {
			if (!empty($param["dcimid"])) {
				$post_data["id"] = $param["dcimid"];
				$post_data["pid"] = $binding["upstream_pid"];
				$post_data["downstream_url"] = request()->domain() . request()->rootUrl();
				$post_data["downstream_token"] = md5(randStr(16) . time() . $param["dcimid"]);
				$post_data["downstream_id"] = $hostid;
				$res = zjmfCurl($binding["zjmf_api_id"], "/host/setdownstream", $post_data);
				if ($res["status"] == 200) {
					$update_data = [];
					$update_data["dcimid"] = $param["dcimid"];
					$stream_info = json_decode($host_data["stream_info"], true) ?: [];
					$stream_info["token"] = $post_data["downstream_token"];
					$update_data["stream_info"] = json_encode($stream_info);
					ThinkDbBridge::name("host")->where("id", $hostid)->update($update_data);
				} else {
					return ["status" => 400, "msg" => "保存失败,原因:" . $res["msg"]];
				}
			}
		}
		if ($host_data["regdate"] != $param["regdate"]) {
			$log_desc .= "开通时间由“" . Date("Y-m-d H:i:s", $host_data["regdate"]) . "”改为“" . Date("Y-m-d H:i:s", $param["regdate"]) . "”，";
		}
		if ($host_data["firstpaymentamount"] != $param["firstpaymentamount"]) {
			$log_desc .= "首付金额从由“" . $host_data["firstpaymentamount"] . "”改为“" . $param["firstpaymentamount"] . "”，";
		}
		if ($host_data["amount"] != $param["amount"]) {
			$log_desc .= "续费金额由“" . $host_data["amount"] . "”改为“" . $param["amount"] . "”，";
		}
		if ($host_data["amount"] != $param["amount"]) {
			$udata["flag"] = 1;
			$udata["flag_cycle"] = $param["billingcycle"];
		}
		foreach (["nextduedate" => "下次到期时间", "termination_date" => "终止时间"] as $field => $label) {
			if ($host_data[$field] != $param[$field]) {
				$log_desc .= $label . "由“" . date("Y-m-d H:i:s", $host_data[$field]) . "”改为“" . date("Y-m-d H:i:s", $param[$field]) . "”，";
			}
		}
		if ($host_data["username"] != $param["username"]) {
			$log_desc .= "用户名由“" . $host_data["username"] . "”改为“" . $param["username"] . "”，";
		}
		if (cmf_decrypt($host_data["password"]) != $param["password"]) {
			$log_desc .= "密码发生修改，";
		}
		$arr = Config("billing_cycle");
		if ($host_data["billingcycle"] != $param["billingcycle"]) {
			$log_desc .= "付款周期由“" . $arr[$host_data["billingcycle"]] . "”改为“" . $arr[$param["billingcycle"]] . "”，";
		}
		unset($arr);
		if ($host_data["payment"] != $param["payment"]) {
			$arr = gateway_list();
			$arr = array_column($arr, "title", "name");
			$log_desc .= "支付方式由“" . ($arr[$host_data["payment"]] ?? $host_data["payment"])
				. "”改为“" . ($arr[$param["payment"]] ?? $param["payment"]) . "”，";
		}
		if ($host_data["domain"] != $param["domain"]) {
			$log_desc .= "主机名由“" . $host_data["domain"] . "”改为“" . $param["domain"] . "”，";
		}
		if ($host_data["initiative_renew"] != $param["initiative_renew"]) {
			if ($param["initiative_renew"] == 1) {
				$log_desc .= "自动续费由“关闭”改为“开启”，";
			} else {
				$log_desc .= "自动续费由“开启”改为“关闭”，";
			}
		}
		if ($host_data["promoid"] != $param["promoid"]) {
			$new_product_data1 = ThinkDbBridge::name("promo_code")->field("code")->find($host_data["promoid"]);
			$new_product_data = ThinkDbBridge::name("promo_code")->field("code")->find($param["promoid"]);
			$log_desc .= "优惠码由“" . ($new_product_data1["code"] ?? "") . "”改为“" . ($new_product_data["code"] ?? "") . "”，";
		}
		if ($host_data["dedicatedip"] != $param["dedicatedip"]) {
			$log_desc .= "ip地址由“" . $host_data["dedicatedip"] . "”改为“" . $param["dedicatedip"] . "”，";
		}
		if ($host_data["assignedips"] != $param["assignedips"]) {
			$log_desc .= "其他ip由“" . $host_data["assignedips"] . "”改为“" . $param["assignedips"] . "”，";
		}
		if ($host_data["overideautosuspend"] != $param["overideautosuspend"]) {
			$log_desc .= "暂停时间由“" . $host_data["overideautosuspend"] . "”改为“" . $param["overideautosuspend"] . "”，";
		}
		if ($host_data["overidesuspenduntil"] != $param["overidesuspenduntil"]) {
			$log_desc .= "暂停时间戳由“" . $host_data["overidesuspenduntil"] . "”改为“" . $param["overidesuspenduntil"] . "”，";
		}
		if ($host_data["auto_terminate_end_cycle"] != $udata["auto_terminate_end_cycle"]) {
			if ($param["auto_terminate_end_cycle"] == 1) {
				$log_desc .= "到期后自动删除由“关闭”改为“开启”，";
			} else {
				$log_desc .= "到期后自动删除由“开启”改为“关闭”，";
			}
		}
		if ($host_data["auto_terminate_reason"] != $param["auto_terminate_reason"]) {
			$log_desc .= "到期自动删除原因由“" . $host_data["auto_terminate_reason"] . "”更改为“" . $param["auto_terminate_reason"] . "”，";
		}
		if ((string) ($host_data["notes"] ?? "") !== $udata["notes"]) {
			$log_desc .= "管理员备注发生修改，";
		}
		if ($binding["api_type"] !== "normal") {
			$udata["serverid"] = 0;
		} else {
			$oldserver = $host_data["serverid"];
			$server = $param["serverid"];
			if ($oldserver != $server) {
				$server_data = ThinkDbBridge::name("servers")->field("name")->where("id", intval($server))->find();
				$server_data1 = ThinkDbBridge::name("servers")->field("name")->where("id", intval($oldserver))->find();
				$log_desc .= "服务器由“" . ($server_data1["name"] ?? "") . "”更改为“" . ($server_data["name"] ?? "") . "”，";
				$udata["serverid"] = $server;
			}
		}
		$termination_date = $param["termination_date"];
		if (!empty($termination_date)) {
			if (in_array($param["domainstatus"], ["Terminated", "Cancelled"])) {
				$udata["termination_date"] = time();
			} else {
				$info = "忽略终止日期，因为它只能对产品的取消或终止状态进行设置。";
			}
		}
		if ($param["domainstatus"] != $host_data["domainstatus"]) {
			$status = config("domainstatus");
			$log_desc .= "状态由“" . $status[$host_data["domainstatus"]] . "”更改为“" . $status[$param["domainstatus"]] . "”";
		}
		if ($binding["api_type"] === "normal" && $product_type == "dcimcloud") {
			$old_traffic_bill_type = ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,a.configid,a.optionid,b.option_name,b.option_type,b.upgrade")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->where("a.relid", $hostid)->whereLike("b.option_name", "traffic_bill_type|%")->find();
		}
		$configoption = $param["configoption"];
		$upgrade_logic = new \app\common\logic\Upgrade();
		$log_text = $upgrade_logic->checkChangeText($hostid, $configoption);
		if ($log_text["data"]) {
			active_log_final($log_text["data"], $uid, 2, $hostid);
		}
		if (!empty($configoption) && is_array($configoption)) {
			$config_option_logic = new \app\common\logic\ConfigOptions();
			$config_option_logic->updateConfig($hostid, $configoption, $param["productid"], $product_info);
		}
		$customfield = $param["custom"];
		if (!empty($customfield) && is_array($customfield)) {
			$customfield_logic = new \app\common\logic\Customfields();
			$customfield_logic->saveCustomField($hostid, $customfield, "product", $param["productid"], $product_info);
		}
		$os = ThinkDbBridge::name("host_config_options")->field("a.id,c.option_name")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $hostid)->where("b.option_type", 5)->find();
		if (!empty($os)) {
			$os = explode("|", $os["option_name"])[0];
			if (strpos($os, "^") !== false) {
				$os_arr = explode("^", $os);
				$udata["os"] = $os_arr[1] ?? "";
				$udata["os_url"] = $os_arr[0];
			} else {
				$udata["os"] = $os;
				$udata["os_url"] = "";
			}
		}
		if (in_array($host_data["domainstatus"], ["Pending", "Active", "Suspended"])) {
			if (in_array($param["domainstatus"], ["Cancelled", "Fraud", "Deleted"])) {
				ThinkDbBridge::name("products")->where("id", $host_data["productid"])->setInc("qty", 1);
			}
		} else {
			if (in_array($host_data["domainstatus"], ["Cancelled", "Fraud", "Deleted"])) {
				if (in_array($param["domainstatus"], ["Pending", "Active", "Suspended"])) {
					$product_info = ThinkDbBridge::name("products")->where("id", $host_data["productid"])->find();
					if ($product_info["qty"] < 1) {
						return ["status" => 400, "msg" => "此产品库存不足，无法切换产品到此状态，请前往添加库存"];
					}
					ThinkDbBridge::name("products")->where("id", $host_data["productid"])->setDec("qty", 1);
				}
			}
		}
		if (isset($udata["serverid"]) && $binding["api_type"] === "normal" && in_array($product_type, ["dcim", "dcimcloud"], true)) {
			\App\Services\Logic\DcimCreationAllocation::saveServerChange($hostid, $udata);
		} else {
			ThinkDbBridge::name("host")->where("id", $hostid)->update($udata);
		}
		$amount = $param["amount"] ?: 0;
		$provision_logic = new \app\common\logic\Provision();
		$provision_logic->adminSave($hostid);
		if (!empty($log_desc)) {
			active_log(sprintf($lang["ClientsServices_admin_postInfo"], $uid, $hostid, $log_desc), $uid);
		}
		if (!empty($old_traffic_bill_type) && $configoption[$old_traffic_bill_type["configid"]] != $old_traffic_bill_type["optionid"]) {
			$dcimcloud = new \app\common\logic\DcimCloud();
			$dcimcloud->updateResetFlowDay($hostid);
		}
		return ["status" => 200, "msg" => "更改保存成功！", "info" => $info];
	}

	public function upgradeConfig(\think\Request $request, callable $checkHost): array
	{
		try {
			if ($request->isPost()) {
				$params = $request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return ["status" => 400, "msg" => lang("ID_ERROR")];
				}
				if (!$checkHost($hid)) {
					return ["status" => 400, "msg" => \lang("NOT_USER_ID")];
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				$configoptions = $params["configoption"];
				$log_text = $upgrade_logic->checkChangeText($hid, $configoptions);
				$uid = ThinkDbBridge::name("host")->where("id", $hid)->value("uid");
				if ($log_text["data"]) {
					active_log_final($log_text["data"], $uid, 2, $hid);
				}
				$data["hid"] = $hid;
				$data["configoptions"] = $configoptions;
				if (!empty($configoptions) && is_array($configoptions)) {
					$re = $upgrade_logic->upgradeConfigAdmin($hid, $configoptions);
					return $re;
				} else {
					return ["status" => 400, "msg" => lang("ILLEGAL_PARAM")];
				}
			}
			return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
		} catch (\Throwable $e) {
			return ["status" => 400, "msg" => $e->getMessage()];
		}
	}
}
