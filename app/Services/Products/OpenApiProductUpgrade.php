<?php

namespace App\Services\Products;

use Illuminate\Support\Facades\Cache;

final class OpenApiProductUpgrade
{
	public function upgradeConfig1(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Configurable items cannot be upgraded or downgraded for the current product"]);
			}
			$configoptions = $param["configoption"] ?? [];
			if (!is_array($configoptions) || $configoptions === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			if (!$upgrade_logic->checkChange($hid, $configoptions)) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			$data["hid"] = $hid;
			$data["configoptions"] = $configoptions;
			if (!empty($configoptions) && is_array($configoptions)) {
				\think\facade\Cache::set("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				$promo_code = ($data["promo_code"] ?? "") ?: "";
				$uid = request()->uid;
				$currencyid = priorityCurrency($uid);
				$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code);
				$page = $re["data"];
				$alloptions = $page["alloption"];
				$filter = [];
				foreach ($alloptions as $alloption) {
					$tmp = ["oid" => $alloption["oid"], "option_name" => $alloption["option_name"], "option_type" => $alloption["option_type"], "suboption_name" => $alloption["suboption_name"], "old_suboption_name" => $alloption["old_suboption_name"]];
					if (isset($alloption["old_qty"])) {
						$tmp["old_qty"] = $alloption["old_qty"];
					}
					if (isset($alloption["qty"])) {
						$tmp["qty"] = $alloption["qty"];
					}
					$filter[] = $tmp;
				}
				$return = ["currency" => $page["currency"], "name" => $page["name"], "billingcycle" => $page["billingcycle"], "payment" => $page["payment"], "saleproducts" => $page["saleproducts"], "subtotal" => $page["subtotal"], "total" => $page["total"], "promo_code" => $page["promo_code"], "configoptions" => $page["configoptions"], "alloption" => $filter];
				return json(["status" => 200, "msg" => "Success message", "data" => $return]);
			} else {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeConfig(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "The current product cannot upgrade or downgrade configurable items"]);
			}
			$configoptions = $param["configoption"] ?? [];
			if (!is_array($configoptions) || $configoptions === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			if (!$upgrade_logic->checkChange($hid, $configoptions)) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			$data["hid"] = $hid;
			$data["configoptions"] = $configoptions;
			if (!empty($configoptions) && is_array($configoptions)) {
				$uid = request()->uid;
				$data["currencyid"] = priorityCurrency($uid, intval($param["currencyid"] ?? 0));
				$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $data["currencyid"]);
				if ($re["status"] != 200) {
					return json($re);
				}
				tp_cache("upgrade_down_config_" . intval($uid) . "_" . $hid, $data, 86400);
				$return = $re["data"];
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
			} else {
				return json(["status" => 400, "msg" => "Configuration item is not an array"]);
			}
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeConfigPromo(\think\Request $request)
	{
		try {
			$param = $request->param();
			$promo_code = $param["pormo_code"] ?? "";
			if (!is_string($promo_code) || trim($promo_code) === "") {
				return json(["status" => 400, "msg" => "Invalid offer code"]);
			}
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Invalid offer code"]);
			}
			$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
			if (!is_array($data) || !is_array($data["configoptions"] ?? null) || $data["configoptions"] === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			$result = $upgrade_logic->checkUpgradePromo($promo_code, $hid);
			if ($result["status"] != 200) {
				$result["msg"] = "Invalid offer code";
				return json($result);
			}
			$data["promo_code"] = $promo_code;
			tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
			$currencyid = \App\Http\HostOperationRequest::id($data["currencyid"] ?? null);
			$configoptions = $data["configoptions"];
			$uid = request()->uid;
			$currencyid = priorityCurrency($uid, $currencyid);
			$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code);
			if (($re["status"] ?? 400) != 200) {
				return json($re);
			}
			$return = $re["data"];
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeConfigPromoRemove(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "The current product cannot upgrade or downgrade configurable items"]);
			}
			$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
			if (!is_array($data) || !is_array($data["configoptions"] ?? null) || $data["configoptions"] === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", intval(request()->uid))->update(["promoid" => 0]);
			$data["promo_code"] = "";
			tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
			$currencyid = \App\Http\HostOperationRequest::id($data["currencyid"] ?? null);
			$configoptions = $data["configoptions"];
			$uid = request()->uid;
			$currencyid = priorityCurrency($uid, $currencyid);
			$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, "");
			if (($re["status"] ?? 400) != 200) {
				return json($re);
			}
			$return = $re["data"];
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeConfigCheckout1(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Configurable items cannot be upgraded or downgraded for the current product"]);
			}
			$data = Cache::get("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
			if (!is_array($data) || !is_array($data["configoptions"] ?? null) || $data["configoptions"] === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			$configoptions = $data["configoptions"];
			$promo_code = ($data["promo_code"] ?? "") ?: "";
			$uid = request()->uid;
			$currencyid = priorityCurrency($uid);
			$payment = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("payment");
			if (Cache::get(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()))) {
				return json(["status" => 400, "msg" => "Requests are too frequent"]);
			}
			\think\facade\Cache::set(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()), "upgrade config", 20);
			$productid = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("productid");
			$configoption_res = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hid)->select()->toArray();
			$configoption = [];
			foreach ($configoption_res as $k => $v) {
				$configoption[$v["configid"]] = $v["qty"] ?: $v["optionid"];
			}
			foreach ($configoptions as $ks => $vs) {
				$configoption[$ks] = $vs;
			}
			$senior = new \app\common\logic\SeniorConf();
			$msg = $senior->checkConf($productid, $configoption);
			if ($msg) {
				return json(["status" => 400, "msg" => $msg]);
			}
			if (!empty($configoptions) && is_array($configoptions)) {
				$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code, $payment, true);
				return json($re);
			} else {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeConfigCheckout(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Configurable items cannot be upgraded or downgraded for the current product"]);
			}
			$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
			if (!is_array($data) || !is_array($data["configoptions"] ?? null) || $data["configoptions"] === []) {
				return json(["status" => 400, "msg" => "Please select a configuration item"]);
			}
			$configoptions = $data["configoptions"];
			$promo_code = ($data["promo_code"] ?? "") ?: "";
			$currencyid = intval($data["currencyid"] ?? 0);
			$uid = request()->uid;
			$currencyid = priorityCurrency($uid, $currencyid);
			$payment = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("payment");
			$desc = "";
			if (tp_cache(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()))) {
				return json(["status" => 400, "msg" => "Requests are too frequent"]);
			}
			tp_cache(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()), "upgrade config", 20);
			$productid = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("productid");
			$configoption_res = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hid)->select()->toArray();
			$configoption = [];
			foreach ($configoption_res as $k => $v) {
				$configoption[$v["configid"]] = $v["qty"] ?: $v["optionid"];
			}
			foreach ($configoptions as $ks => $vs) {
				$configoption[$ks] = $vs;
			}
			$senior = new \app\common\logic\SeniorConf();
			$msg = $senior->checkConf($productid, $configoption);
			if ($msg) {
				return json(["status" => 400, "msg" => $msg]);
			}
			if (!empty($configoptions) && is_array($configoptions)) {
				$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code, $payment, true);
				return json($re);
			} else {
				return json(["status" => 400, "msg" => "Configuration item is not an array"]);
			}
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeProductPage(\think\Request $request)
	{
		try {
			$re = $data = [];
			$re["status"] = 200;
			$re["msg"] = "Success message";
			$param = $request->param();
			$hid = intval($param["id"] ?? 0);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Current product cannot be upgraded or downgraded"]);
			}
			$uid = request()->uid;
			$currency_id = priorityCurrency($uid);
			$oldhost = \App\Support\ThinkDbBridge::name("product_groups")->alias("pg")->field("p.name as host,h.domain,p.description,p.id as pid,h.uid,h.flag")->leftJoin("products p", "p.gid = pg.id")->leftJoin("host h", "h.productid = p.id")->where("h.id", $hid)->find();
			if (empty($oldhost) || $oldhost["uid"] != $uid) {
				return json(["status" => 400, "msg" => "Illegal operation"]);
			}
			$oldhost = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $oldhost);
			$host = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("p.id as pid,p.name as host,p.description")->leftJoin("product_groups pg", "p.gid = pg.id")->select()->toArray();
			$pids = $upgrade_logic->allowUpgradeProducts($oldhost["pid"]);
			$host_filter = [];
			foreach ($host as $k => $product) {
				if ($product["pid"] != $oldhost["pid"] && in_array($product["pid"], $pids)) {
					$product_model = new \app\common\model\ProductModel();
					$cycle = $product_model->getProductCycle($product["pid"], $currency_id, "", "", "", $uid, "", "", $oldhost["flag"] ?? "", 1);
					$product["cycle"] = $cycle;
					$host_filter[] = $product;
				}
			}
			$currency = $currency_id ? (new \app\common\logic\Currencies())->displayCurrency($currency_id) : null;
			if (!$currency) {
				return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			$data["currency"] = $currency;
			unset($oldhost["uid"]);
			unset($oldhost["flag"]);
			$data["old_host"] = $oldhost;
			$data["host"] = $host_filter;
			$re["data"] = $data;
			return json($re);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeProduct(\think\Request $request)
	{
		try {
			$param = $request->param();
			if ((isset($param["billingcycle"]) && !is_string($param["billingcycle"]))
				|| (isset($param["promo_code"]) && !is_string($param["promo_code"]))) {
				return json(["status" => 400, "msg" => "Parameter error"]);
			}
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$new_pid = \App\Http\HostOperationRequest::id($param["product_id"] ?? null);
			if (!$new_pid) {
				return json(["status" => 400, "msg" => "Please select an item"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Current product cannot be upgraded or downgraded"]);
			}
			$billingcycle = ($param["billingcycle"] ?? "") ?: "";
			$uid = request()->uid;
			$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
			if (empty($host) || $host["uid"] != $uid) {
				return json(["status" => 400, "msg" => "Illegal operation"]);
			}
			$data = [];
			$data["hid"] = $hid;
			$data["pid"] = $new_pid;
			$data["billingcycle"] = $billingcycle;
			\think\facade\Cache::set("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
			$promo_code = ($param["promo_code"] ?? "") ?: "";
			$re = $upgrade_logic->upgradeProductCommon($hid, $new_pid, $billingcycle, "", $promo_code);
			if (($re["status"] ?? 400) != 200) {
				return json($re);
			}
			$return = $re["data"];
			$return["name"] = $return["des"];
			unset($return["des"]);
			unset($return["amount"]);
			unset($return["discount"]);
			unset($return["billingcycle_zh"]);
			unset($return["flag"]);
			unset($return["has_renew"]);
			return json(["status" => 200, "msg" => "Success message", "data" => $return]);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeProductAddPromo(\think\Request $request)
	{
		try {
			$param = $request->param();
			$promo_code = $param["pormo_code"] ?? "";
			if (!is_string($promo_code) || trim($promo_code) === "") {
				return json(["status" => 400, "msg" => lang("未检测到优惠码")]);
			}
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			$data = Cache::get("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$uid = request()->uid;
			$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
			if (empty($host) || $host["uid"] != $uid) {
				return json(["status" => 400, "msg" => "Illegal operation"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Current product cannot be upgraded or downgraded"]);
			}
			if (!is_array($data) || !\App\Http\HostOperationRequest::id($data["pid"] ?? null) || !is_string($data["billingcycle"] ?? null)) {
				return json(["status" => 400, "msg" => "Please select a new product"]);
			}
			$new_pid = $data["pid"];
			$upgrade_type = "product";
			$new_billingcycle = $data["billingcycle"];
			$result = $upgrade_logic->checkUpgradePromo($promo_code, $hid, $new_pid, $new_billingcycle, $upgrade_type);
			if ($result["status"] != 200) {
				return json($result);
			}
			$data["promo_code"] = $promo_code;
			\think\facade\Cache::set("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
			return json(["status" => 200, "msg" => "Promo code applied successfully"]);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeProductRemovePromo(\think\Request $request)
	{
		try {
			$param = $request->param();
			$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
			$data = Cache::get("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
			if (!$hid) {
				return json(["status" => 400, "msg" => "ID error"]);
			}
			$uid = request()->uid;
			$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
			if (empty($host) || $host["uid"] != $uid) {
				return json(["status" => 400, "msg" => "Illegal operation"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return json(["status" => 400, "msg" => "Current product cannot be upgraded or downgraded"]);
			}
			if (!is_array($data) || !\App\Http\HostOperationRequest::id($data["pid"] ?? null) || !is_string($data["billingcycle"] ?? null)) {
				return json(["status" => 400, "msg" => "Please select a new product"]);
			}
			\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", intval(request()->uid))->update(["promoid" => 0]);
			$data["promo_code"] = "";
			\think\facade\Cache::set("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
			return json(["status" => 200, "msg" => "Successfully removed promo code"]);
		} catch (\Throwable $e) {
			return \App\Support\ApiErrorResponse::fromException($e);
		}
	}
	public function upgradeProductCheckout(\think\Request $request)
	{
		$param = $request->param();
		if (isset($param["payment"]) && !is_string($param["payment"])) {
			return json(["status" => 400, "msg" => "Parameter error"]);
		}
		$hid = \App\Http\HostOperationRequest::id($param["id"] ?? null);
		if (!$hid) {
			return json(["status" => 400, "msg" => "ID error"]);
		}
		$upgrade_logic = new \app\common\logic\Upgrade();
		if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
			return json(["status" => 400, "msg" => "Current product cannot be upgraded or downgraded"]);
		}
		$uid = request()->uid;
		$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
		if (empty($host) || $host["uid"] != $uid) {
			return json(["status" => 400, "msg" => "Illegal operation"]);
		}
		$payment = ($param["payment"] ?? "") ?: "";
		$data = Cache::get("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
		if (!is_array($data) || empty($data["pid"]) || !is_string($data["billingcycle"] ?? null)) {
			return json(["status" => 400, "msg" => "Please select a new product"]);
		}
		if (Cache::get(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()))) {
			return json(["status" => 400, "msg" => "Requests are too frequent"]);
		}
		\think\facade\Cache::set(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()), "upgrade", 20);
		$newpid = $data["pid"];
		$billingcycle = $data["billingcycle"];
		$promocode = ($data["promo_code"] ?? "") ?: "";
		$result = $upgrade_logic->upgradeProductCommon($hid, $newpid, $billingcycle, "", $promocode, $payment, true);
		return json($result);
	}
}
