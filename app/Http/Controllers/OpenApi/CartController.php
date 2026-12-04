<?php

namespace App\Http\Controllers\OpenApi;

use App\Models\Product;
use App\Services\Logic\Cart;
use App\Services\Http\DownstreamBinding;
use App\Services\Cart\CheckoutCompletion;
use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\CheckoutOrderWriter;
use App\Services\Cart\UpstreamPurchaseConstraints;

class CartController extends \cmf\controller\HomeBaseController
{
	public function products()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$logic = new \app\common\logic\Product();
		$lists = $logic->getListCache();
		if (empty($lists)) {
			$logic->updateListCache();
			$lists = $logic->getListCache();
		}
		$lists = is_array($lists) ? $lists : [];
		$pid = null;
		$group_id = null;
		$fgid = null;
		if (isset($param["product_id"])) {
			$pid = intval($param["product_id"]);
			$group_id = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("gid") ?: 0;
			$fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
		} elseif (isset($param["group_id"])) {
			$group_id = intval($param["group_id"]);
			$fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
		} elseif (isset($param["first_group_id"])) {
			$fgid = intval($param["first_group_id"]);
		}
		$gid = 0;
		if ($uid) {
			$gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
		}
		$fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($fgid) {
			if (isset($fgid)) {
				$query->where("id", $fgid);
			}
		})->order("order", "asc")->order("id", "asc")->select()->toArray();
		foreach ($fgs as &$fg) {
			$fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
			$gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($fg, $group_id) {
				$query->where("gid", $fg["id"]);
				if (isset($group_id)) {
					$query->where("id", $group_id);
				}
			})->order("order", "asc")->select()->toArray();
			foreach ($gs as &$g) {
				$g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
				$tmp = array_filter($lists, function ($v) use($g) {
					if ($v["gid"] != $g["id"]) {
						return false;
					}
					return true;
				});
				$filter = [];
				foreach ($tmp as $v) {
					if ($v["ontrial"]) {
						$v["ontrial"] = ["ontrial" => $v["ontrial"], "ontrial_cycle" => $v["ontrial_cycle"], "ontrial_cycle_type" => $v["ontrial_cycle_type"], "ontrial_price" => $v["ontrial_price"], "ontrial_setup_fee" => $v["ontrial_setup_fee"]];
					} else {
						$v["ontrial"] = ["ontrial" => 0];
					}
					unset($v["ontrial_cycle"]);
					unset($v["ontrial_cycle_type"]);
					unset($v["ontrial_price"]);
					unset($v["ontrial_setup_fee"]);
					unset($v["billingcycle_zh"]);
					if ($v["gid"] = $g["id"]) {
						if ($gid && isset($v["cgs"][$gid])) {
							$v["sale_price"] = $v["cgs"][$gid]["sale_price"];
							$v["bates"] = $v["cgs"][$gid]["bates"];
						}
						unset($v["cgs"]);
						unset($v["gid"]);
						$filter[] = $v;
					}
				}
				if (isset($pid)) {
					$filter = array_filter($filter, function ($v) use($pid) {
						if ($pid != $v["id"]) {
							return false;
						}
						return true;
					});
				}
				$g["products"] = array_values($filter);
			}
			$fg["group"] = $gs;
		}
		$data = ["first_group" => $fgs, "currency" => getUserCurrency($uid)];
		return json(["status" => 200, "msg" => "Success message", "data" => $data]);
	}
	public function productsConfig()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$currencyid = priorityCurrency($uid);
		$currency = get_currency();
		$pid = null;
		$group_id = null;
		$fgid = null;
		if (isset($param["product_id"])) {
			$pid = intval($param["product_id"]);
			$group_id = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("gid") ?: 0;
			$fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
		} elseif (isset($param["group_id"])) {
			$group_id = intval($param["group_id"]);
			$fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
		} elseif (isset($param["first_group_id"])) {
			$fgid = intval($param["first_group_id"]);
		}
		if (empty($fgid) && empty($group_id) && empty($pid)) {
			return json(["status" => 400, "msg" => "param miss"]);
		}
		$fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($fgid) {
			if (isset($fgid)) {
				$query->where("id", $fgid);
			}
		})->order("order", "asc")->order("id", "asc")->select()->toArray();
		if (empty($fgs)) {
			$fgs[] = ["id" => 0, "name" => "", "fields" => [], "group" => []];
		}
		foreach ($fgs as &$fg) {
			$fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
			$gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline")->where("hidden", 0)->where(function (\think\db\Query $query) use($fg, $group_id) {
				if ($fg["id"] == 0) {
					$query->where("order_frm_tpl", "uuid");
				} else {
					$query->where("gid", $fg["id"]);
				}
				if (isset($group_id)) {
					$query->where("id", $group_id);
				}
			})->order("order", "asc")->select()->toArray();
			foreach ($gs as &$g) {
				$g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
				if ($pid) {
					$pids = [$pid];
				} else {
					$pids = \App\Support\ThinkDbBridge::name("products")->where("gid", $g["id"])->column("id");
				}
				foreach ($pids as $productId) {
					$cart = new \app\common\logic\Cart();
					$product = $cart->getProductCycle($productId, $currencyid);
					$customfields = new \app\common\logic\Customfields();
					$fields = $customfields->getCartCustomField($productId);
					$config_logic = new \app\common\logic\ConfigOptions();
					$alloption = $config_logic->openAPIConfig($productId);
					$configoptions_cycle = array_column($product["cycle"], "billingcycle");
					foreach ($alloption as $con_k => $con_v) {
						if (!empty($con_v["sub"])) {
							foreach ($con_v["sub"] as $sub_k => $sub_v) {
								$alloption[$con_k]["sub"][$sub_k]["pricing"][0] = $this->subPricing($configoptions_cycle, array_slice($sub_v["pricing"] ?? [], 0, 1));
							}
						}
					}
					$product["configoptions"] = $alloption;
					$product["custom_fields"] = $fields;
					$g["products"][] = $product;
				}
			}
			$fg["group"] = $gs;
		}
		$data = ["currency" => $currency, "first_group" => $fgs];
		return json(["status" => 200, "msg" => "Success message", "data" => $data]);
	}
	public function subPricing($configoptions_cycle, $pricings)
	{
		$configoptions_pricing = [];
		foreach ($pricings as $key => $pricing) {
			if ($pricing["hour"] >= 0 && in_array("hour", $configoptions_cycle)) {
				$configoptions_pricing["hour"] = $pricing["hour"];
				$configoptions_pricing["hour_setup_fee"] = $pricing["hsetupfee"];
			}
			if ($pricing["day"] >= 0 && in_array("day", $configoptions_cycle)) {
				$configoptions_pricing["day"] = $pricing["day"];
				$configoptions_pricing["day_setup_fee"] = $pricing["dsetupfee"];
			}
			if ($pricing["monthly"] >= 0 && in_array("monthly", $configoptions_cycle)) {
				$configoptions_pricing["monthly"] = $pricing["monthly"];
				$configoptions_pricing["monthly_setup_fee"] = $pricing["msetupfee"];
			}
			if ($pricing["quarterly"] >= 0 && in_array("quarterly", $configoptions_cycle)) {
				$configoptions_pricing["quarterly"] = $pricing["quarterly"];
				$configoptions_pricing["quarterly_setup_fee"] = $pricing["qsetupfee"];
			}
			if ($pricing["semiannually"] >= 0 && in_array("semiannually", $configoptions_cycle)) {
				$configoptions_pricing["semiannually"] = $pricing["semiannually"];
				$configoptions_pricing["semiannually_setup_fee"] = $pricing["ssetupfee"];
			}
			if ($pricing["annually"] >= 0 && in_array("annually", $configoptions_cycle)) {
				$configoptions_pricing["annually"] = $pricing["annually"];
				$configoptions_pricing["annually_setup_fee"] = $pricing["asetupfee"];
			}
			if ($pricing["biennially"] >= 0 && in_array("biennially", $configoptions_cycle)) {
				$configoptions_pricing["biennially"] = $pricing["biennially"];
				$configoptions_pricing["biennially_setup_fee"] = $pricing["bsetupfee"];
			}
			if ($pricing["triennially"] >= 0 && in_array("triennially", $configoptions_cycle)) {
				$configoptions_pricing["triennially"] = $pricing["triennially"];
				$configoptions_pricing["triennially_setup_fee"] = $pricing["tsetupfee"];
			}
			if ($pricing["fourly"] >= 0 && in_array("fourly", $configoptions_cycle)) {
				$configoptions_pricing["fourly"] = $pricing["fourly"];
				$configoptions_pricing["fourly_setup_fee"] = $pricing["foursetupfee"];
			}
			if ($pricing["fively"] >= 0 && in_array("fively", $configoptions_cycle)) {
				$configoptions_pricing["fively"] = $pricing["fively"];
				$configoptions_pricing["fively_setup_fee"] = $pricing["fivesetupfee"];
			}
			if ($pricing["sixly"] >= 0 && in_array("sixly", $configoptions_cycle)) {
				$configoptions_pricing["sixly"] = $pricing["sixly"];
				$configoptions_pricing["sixly_setup_fee"] = $pricing["sixsetupfee"];
			}
			if ($pricing["sevenly"] >= 0 && in_array("sevenly", $configoptions_cycle)) {
				$configoptions_pricing["sevenly"] = $pricing["sevenly"];
				$configoptions_pricing["sevenly_setup_fee"] = $pricing["sevensetupfee"];
			}
			if ($pricing["eightly"] >= 0 && in_array("eightly", $configoptions_cycle)) {
				$configoptions_pricing["eightly"] = $pricing["eightly"];
				$configoptions_pricing["eightly_setup_fee"] = $pricing["eightsetupfee"];
			}
			if ($pricing["ninely"] >= 0 && in_array("ninely", $configoptions_cycle)) {
				$configoptions_pricing["ninely"] = $pricing["ninely"];
				$configoptions_pricing["ninely_setup_fee"] = $pricing["ninesetupfee"];
			}
			if ($pricing["tenly"] >= 0 && in_array("tenly", $configoptions_cycle)) {
				$configoptions_pricing["tenly"] = $pricing["tenly"];
				$configoptions_pricing["tenly_setup_fee"] = $pricing["tensetupfee"];
			}
			if ($pricing["ontrial"] >= 0 && in_array("ontrial", $configoptions_cycle)) {
				$configoptions_pricing["ontrial"] = $pricing["ontrial"];
				$configoptions_pricing["ontrial_setup_fee"] = $pricing["ontrialfee"];
			}
			if ($pricing["onetime"] >= 0 && in_array("onetime", $configoptions_cycle)) {
				$configoptions_pricing["onetime"] = $pricing["onetime"];
				$configoptions_pricing["onetime_setup_fee"] = $pricing["osetupfee"];
			}
		}
		return $configoptions_pricing;
	}
	public function productsTotal()
	{
		$param = $this->request->only(["product_id", "billingcycle", "configoption", "qty"]);
		$qty = CheckoutCartInput::positiveInteger($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be a positive integer"]);
		}
		$uid = (int) request()->uid;
		$currency = getUserCurrency($uid);
		$quote = app(\App\Services\Cart\CheckoutProductQuote::class)->quote(
			intval($param["product_id"] ?? 0), $param["billingcycle"] ?? "", $param["configoption"] ?? [], $uid, (int) ($currency["id"] ?? 0)
		);
		if (isset($quote["error"])) {
			$message = match ($quote["error"]) {
				"product" => "Product Dose Not Exist",
				"configuration" => "Operate error",
				default => "Billingcycle error",
			};
			return json(["status" => 400, "msg" => $message]);
		}
		$data = [
			"total" => (float) bcmul($quote["price"]["total"], $qty, 2),
			"sale_total" => (float) bcmul($quote["price"]["sale_total"], $qty, 2),
		];
		return json(["status" => 200, "msg" => "Success message", "data" => $data]);
	}
	public function addProducts()
	{
		$uid = request()->uid;
		if (!buyProductMustBindPhone($uid)) {
			return json(["status" => 400, "msg" => "Need to bind a mobile number"]);
		}
		$rule = ["product_id" => "require|number", "configoption" => "array", "customfield" => "array", "currecncyid" => "number", "qty" => "number"];
		$msg = ["product_id.require" => "Product ID is require", "product_id.number" => "Product ID is number", "configoption.array" => "Configoption is array", "customfield.array" => "Custom fields is array", "qty.number" => "Quantity is number"];
		$param = $this->request->param();
		$validate = new \think\Validate($rule, $msg);
		$result = $validate->check($param);
		if (!$result) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$pid = $param["product_id"];
		$billingcycle = $param["billingcycle"] ?? "";
		$configoption = $param["configoption"] ?? [];
		$customfield = $param["customfield"] ?? [];
		$currency = getUserCurrency($uid);
		if (!$currency) {
			return json(["status" => 400, "msg" => "Currency is not configured"]);
		}
		$currencyid = $currency["id"];
		$product = \App\Support\ThinkDbBridge::name("products")->field("host,password,name,is_truename,stock_control,qty,zjmf_api_id,upstream_pid,api_type")->where("id", $pid)->find();
		if (!$product) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		if (empty($billingcycle)) {
			$product_model = new \app\common\model\ProductModel();
			$billingcycle = $product_model->getProductCycle($pid, $currencyid)[0]["billingcycle"] ?? "";
		}
		$qty = CheckoutCartInput::quantity($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Quantity is greater than 0"]);
		}
		$os = isset($param["os"]) ? $param["os"] : [];
		$shop = new \app\common\logic\Shop($uid);
		if (!judgeOntrialNum($pid, $uid, $qty) && $billingcycle == "ontrial") {
			return json(["status" => 400, "msg" => "Exceeded number of trials"]);
		}
		if (!empty($product["stock_control"]) && $product["qty"] <= 0) {
			return json(["msg" => "Inventory shortage", "status" => 400]);
		}
		if (!empty($product["stock_control"]) && $product["qty"] < $qty) {
			return json(["msg" => "Inventory shortage", "status" => 400]);
		}
		if ($product["api_type"] == "zjmf_api" || $product["api_type"] == "resource") {
			$result = zjmfCurl($product["zjmf_api_id"], "cart/stock_control", ["pid" => $product["upstream_pid"]], 30, "GET");
			try {
				$upstream_product = UpstreamPurchaseConstraints::stock($result);
			} catch (\UnexpectedValueException $error) {
				return json(["status" => 400, "msg" => $error->getMessage()]);
			}
			if ($upstream_product["hidden"] === 1) {
				\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["hidden" => 1]);
				return json(["status" => 400, "msg" => "Product does not exist"]);
			}
			if ($upstream_product["stock_control"] === 1 && $upstream_product["qty"] <= 0) {
				return json(["status" => 400, "msg" => "Inventory shortage"]);
			}
		}
		$host_data = json_decode($product["host"] ?? "", true);
		if (!empty($host_data["show"]) && !isset($param["host"])) {
			return json(["status" => 400, "msg" => "Please fill in the hostname"]);
		}
		$host = $param["host"] ?? "";
		if (!empty($host_data["show"]) && isset($param["host"])) {
			$check_res = verifyHostname($pid, $host);
			if ($check_res["status"] == 400) {
				return json($check_res);
			}
		}
		$password_data = json_decode($product["password"] ?? "", true);
		if (!empty($password_data["show"]) && !isset($param["password"])) {
			return json(["status" => 400, "msg" => "Please fill in the password"]);
		}
		$password = $param["password"] ?? "";
		if (!empty($password_data["show"]) && isset($param["password"])) {
			$check_res2 = $shop->checkHostPassword1($password, $pid);
			if ($check_res2["status"] == 400) {
				return json($check_res2);
			}
		}
		$hostid = intval($param["hostid"] ?? 0);
		$res = $shop->addProduct($pid, $billingcycle, 0, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
		if ($res["status"] == "success") {
			return json(["status" => 200, "msg" => "Added successfully"]);
		} else {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
	}
	public function handleLinkAgeLevel($data)
	{
		$req = $this->request;
		if (!$data) {
			return $data;
		}
		$data = array_column($data, null, "id");
		$configOption = new \app\common\logic\ConfigOptions();
		foreach ($data as $k => $v) {
			if ($v["option_type"] != 20 || $v["linkage_pid"] != 0) {
				continue;
			}
			$req->cid = $cid = $v["id"];
			$all_list = $configOption->webGetLinkAgeList($req);
			$linkAge = $configOption->webSetLinkAgeListDefaultVal($all_list, $req);
			$linkAge_ids = $linkAge ? array_column($linkAge, "id") : [];
			foreach ($linkAge as $val) {
				if (isset($data[$val["id"]])) {
					$data[$val["id"]]["checkSubId"] = $val["checkSubId"];
				}
			}
			$data = array_filter($data, function ($v) use($linkAge_ids, $cid) {
				if ($v["option_type"] != 20) {
					return true;
				}
				if ($v["linkage_top_pid"] != $cid) {
					return true;
				}
				if (in_array($v["id"], $linkAge_ids)) {
					return true;
				}
				return false;
			});
		}
		return $configOption->getTree($data);
	}
	public function handleTreeArr($data)
	{
		if (!$data) {
			return $data;
		}
		foreach ($data as $key => $val) {
			if (isset($val["son"]) && $val["son"]) {
				$data[$key]["son"] = changeTwoArr($val["son"]);
			}
		}
		return $data;
	}
	public function cartPage()
	{
		$param = $this->request->param();
		$pos = [];
		if (isset($param["position"]) && is_array($param["position"]) && !empty($param["position"])) {
			$pos = $param["position"];
		}
		$uid = request()->uid;
		$shop = new \app\common\logic\Shop($uid);
		$pagedata = $shop->getShopPageDataOpenAPI(0, $pos);
		$pagedata["gateway_list"] = gateway_list_openapi("gateways");
		$pagedata["default_gateway"] = getGateway($uid);
		if ($uid) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("username,email,address1,phonenumber,credit,credit_limit,is_open_credit_limit")->where("id", $uid)->find();
			$client["is_open_credit_limit"] = configuration("shd_credit_limit") ? configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0 : 0;
			$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $uid)->sum("total");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $uid)->sum("total");
			$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
			$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
			unset($client["credit_limit"]);
			unset($client["amount_to_be_settled"]);
			unset($client["credit_limit_used"]);
			$pagedata["client"] = $client;
		}
		return json(["status" => 200, "msg" => "Success message", "data" => $pagedata]);
	}
	public function cartRemove()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$index = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($index === false || $index < 0) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$position = [$index];
		$shop = new \app\common\logic\Shop($uid);
		$shop->removeProduct($position);
		return json(["status" => 200, "msg" => "Success message"]);
	}
	public function cartClear()
	{
		$uid = request()->uid;
		$cart_data = \App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->value("cart_data");
		$cart_data = json_decode($cart_data ?? "", true);
		$cart_data = is_array($cart_data["products"] ?? null) ? $cart_data["products"] : [];
		\App\Support\ThinkDbBridge::name("cart_session")->where("uid", $uid)->update(["cart_data" => ""]);
		if (!empty($cart_data)) {
			$hook_data = [];
			foreach ($cart_data as $v) {
				if (!is_array($v) || !isset($v["pid"], $v["billingcycle"])) {
					continue;
				}
				$hook_data[] = ["pid" => $v["pid"], "billingcycle" => $v["billingcycle"], "num" => $v["qty"] ?? $v["num"] ?? 1];
			}
			hook("shopping_cart_clear", ["data" => $hook_data]);
		}
		return json(["status" => 200, "msg" => "Success message"]);
	}
	public function cartAddPromo()
	{
		$param = $this->request->param();
		$promo = $param["promo"] ?? "";
		if (empty($promo)) {
			return json(["status" => 400, "msg" => "Promo code is require"]);
		}
		$uid = $this->request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$res = $shop->addPromo($promo);
		if ($res["status"] != "success") {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
		return json(["status" => 200, "msg" => "Coupon code added successfully"]);
	}
	public function cartRemovePromo()
	{
		$param = $this->request->param();
		$uid = $this->request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$res = $shop->removePromo();
		if ($res["status"] != "success") {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
		return json(["status" => 200, "msg" => "Successfully removed coupon code"]);
	}
	public function cartCheckout()
	{
		$uid = (int) $this->request->uid;
		if (!CheckoutCartInput::canOrder($uid, (int) $this->request->contactid)) {
			return json(["status" => 400, "msg" => "This account is not allowed to place orders"]);
		}
		$downstream_data = null;
		$is_downstream = false;
		if ($this->request->is_api == 1) {
			try {
				$downstream_data = app(DownstreamBinding::class)->fromInput(input("post."));
			} catch (\InvalidArgumentException $error) {
				return json(["status" => 400, "msg" => $error->getMessage()]);
			}
			$is_downstream = $downstream_data !== null;
			if ($is_downstream && ($existing_host = findDownstreamHostForUser($uid, $downstream_data))) {
				return json(["status" => 1001, "msg" => "Successful purchase", "data" => ["hostid" => [$existing_host["id"]]]]);
			}
		}
		$payment = input("post.payment", "");
		$checkout = input("post.checkout", 0);
		$user_info = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (!$user_info) {
			return json(["status" => 400, "msg" => "Client does not exist"]);
		}
		$default_payment = $user_info["defaultgateway"] ?? "";
		$pos_param = $this->request->param();
		try {
			$input = app(CheckoutCartInput::class)->prepare($uid, $pos_param, "position", false);
		} catch (\InvalidArgumentException $error) {
			return json(["status" => 400, "msg" => $error->getMessage()]);
		}
		["cart" => $cart_data, "remaining" => $new_cart_data, "insert" => $insertCart, "direct" => $is_direct_purchase] = $input;
		$prod = [];
		foreach ($cart_data["products"] as $k => $value) {
			$product = \App\Support\ThinkDbBridge::name("products")->field("id,name,is_truename,clientscount,api_type,upstream_pid,zjmf_api_id,pay_type")->where("id", $value["pid"])->find();
			if (!$product) {
				return json(["status" => 400, "msg" => "Product does not exist"]);
			}
			$api = \App\Support\ThinkDbBridge::name("api_user_product")->field("ontrial,qty")->where("uid", $uid)->where("pid", $value["pid"])->find();
			if (!empty($api)) {
				$product["clientscount"] = intval($api["qty"]);
			}
			if ($product["api_type"] == "zjmf_api") {
				$res = zjmfCurl($product["zjmf_api_id"], "cart/ontrialmax", ["pid" => $product["upstream_pid"]], 5, "GET");
				try {
					$upstream_limit = UpstreamPurchaseConstraints::quota($res);
				} catch (\UnexpectedValueException $error) {
					return json(["status" => 400, "msg" => $error->getMessage()]);
				}
				if ($upstream_limit !== null) {
					$product["clientscount"] = $upstream_limit;
				}
			}
			if (empty($prod[$value["pid"]])) {
				$prod[$value["pid"]]["name"] = $product["name"];
				$prod[$value["pid"]]["clientscount"] = $product["clientscount"];
				$prod[$value["pid"]]["qty"] = $value["qty"];
			} else {
				$prod[$value["pid"]]["qty"] += $value["qty"];
			}
			$pay_type = json_decode($product["pay_type"], true);
			$prod[$value["pid"]]["clientscount_rule"] = !getEdition() ? 0 : $pay_type["clientscount_rule"] ?? 0;
		}
		foreach ($prod as $k => $value) {
			if ($value["clientscount"] > 0) {
				$pay_ontrial_num_rule = $value["clientscount_rule"];
				$whereMap = [];
				if ($pay_ontrial_num_rule) {
					$whereMap["domainstatus"] = "Active";
				}
				$productcounbt = \App\Support\ThinkDbBridge::name("host")->field("id")->where("productid", $k)->where("uid", $uid)->where($whereMap)->count();
				if ($value["clientscount"] < $productcounbt + $value["qty"]) {
					$result["status"] = 400;
					$result["msg"] = "Exceeds the amount customers can buy";
					return json($result);
				}
			}
		}
		$msg = $msg1 = $res_msg1 = $res_msg2 = [];
		$flag = checkCertify($uid);
		$flag1 = $user_info["phonenumber"];
		foreach ($cart_data["products"] as $k => $value) {
			$product = \App\Support\ThinkDbBridge::name("products")->field("name,is_truename,is_bind_phone")->where("id", $value["pid"])->find();
			if (!$product) {
				return json(["status" => 400, "msg" => "Product does not exist"]);
			}
			if (!$flag && ($product["is_truename"] == 1 || configuration("certifi_isrealname") == 1)) {
				$msg[] = $product["name"];
			}
			if (!$flag1 && $product["is_bind_phone"] == 1) {
				$msg1[] = $product["name"];
			}
		}
		if (!$flag && count($msg) >= 1) {
			$msg = array_unique($msg);
			$res_msg1 = ["status" => 410, "msg" => "The product you purchased requires real-name authentication, please complete the real-name authentication before purchasing"];
		}
		if (!$flag1 && count($msg1) >= 1) {
			$res_msg2 = ["status" => 415, "msg" => "The product you purchased needs to be bound with a mobile phone number, please bind the mobile phone number before purchasing"];
		}
		if ($res_msg1 && $res_msg2) {
			$res_msg["status"] = $res_msg1["status"];
			$res_msg["msg"] = $res_msg1["msg"];
			$res_msg["msg_phone"] = $res_msg2["msg"];
			return json($res_msg);
		} else {
			if ($res_msg1) {
				return json($res_msg1);
			} else {
				if ($res_msg2) {
					return json($res_msg2);
				}
			}
		}
		$gateway = gateway_list1();
		if (!empty($payment) && !in_array($payment, array_column($gateway, "name"))) {
			$result["status"] = 400;
			$result["msg"] = "Wrong payment method";
			return json($result);
		}
		$product_items = [];
		$product_error = [];
		$create_invoice = false;
		$pricingCalculator = app(\App\Services\Cart\CheckoutPricingCalculator::class);
		$promo = $pricingCalculator->resolveCartPromo((int) $uid, $cart_data, (int) $checkout);
		$one_time = false;
		$currency_info = \App\Support\ThinkDbBridge::name("currencies")->field("id")->where("id", $user_info["currency"])->find();
		if (empty($currency_info)) {
			$currency_info = \App\Support\ThinkDbBridge::name("currencies")->field("id")->where("default", 1)->find();
		}
		if (!$currency_info) {
			return json(["status" => 400, "msg" => "Currency is not configured"]);
		}
		$currency = $currency_info["id"];
		$total = "0.00";
		$products = [];
		$price_type = config("price_type");
		bcscale(2);
		foreach ($cart_data["products"] as $k => $v) {
			$qty = $v["qty"];
			if ($v["billingcycle"] == "free") {
				$product = \App\Support\ThinkDbBridge::name("products")->where("id", $v["pid"])->find();
			} else {
				$product_price_type = $price_type[$v["billingcycle"]] ?? [];
				if (empty($product_price_type)) {
					$result["status"] = 400;
					$result["msg"] = "Cycle is error";
					return json($result);
				}
				$product_price_field = "b." . implode(",b.", $product_price_type);
				$product = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.*," . $product_price_field)->leftJoin("pricing b", "b.type=\"product\" and a.id=b.relid and currency=" . $currency)->where("a.id", $v["pid"])->find();
			}
			$products[] = $product;
			if (empty($product)) {
				$result["status"] = 400;
				$result["msg"] = "ID is Error";
				return json($result);
			}
			$pay_type = json_decode((string) $product["pay_type"], true);
			if (!is_array($pay_type) || !Product::isPurchaseCycleAvailable($pay_type, $product, $v["billingcycle"])) {
				return json(["status" => 400, "msg" => "Cycle is error"]);
			}
			if ($v["billingcycle"] == "ontrial" && !judgeOntrialNum($v["pid"], $uid, $qty, false, true, includeCart: !$is_direct_purchase)) {
				return json(["status" => 400, "msg" => "The product you purchased exceeds the trial quantity limit, please re-select this product cycle"]);
			}
			if (!empty($pay_type["pay_ontrial_condition"]) && $v["billingcycle"] == "ontrial") {
				$one_error = [];
				foreach ($pay_type["pay_ontrial_condition"] as $vv) {
					if ($vv == "realname" && !checkCertify($uid)) {
						$one_error[] = "实名认证";
					}
					if ($vv == "email" && empty($user_info["email"])) {
						$one_error[] = "邮箱验证";
					}
					if ($vv == "phone" && empty($user_info["phonenumber"])) {
						$one_error[] = "手机验证";
					}
					if ($vv == "wechat" && empty($user_info["wechat_id"])) {
						$one_error[] = "微信验证";
					}
				}
				if (!empty($one_error)) {
					$product_error[] = "产品" . $product["name"] . ",试用需要" . implode(",", $one_error);
				}
			}
			if (!empty($product_error)) {
				continue;
			}
			if (!empty($product["retired"])) {
				$result["status"] = 400;
				$result["msg"] = lang("CART_SETTLE_PRO_RETIRED", [$product["name"]]);
				return json($result);
			}
			if (!empty($product["stock_control"]) && $product["qty"] <= 0) {
				$result["status"] = 400;
				$result["msg"] = lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]]);
				return json($result);
			}
			$nextduedate = time();
			$customfields = \App\Support\ThinkDbBridge::name("customfields")->where("relid", $v["pid"])->where("type", "product")->order("sortorder", "asc")->select()->toArray();
			$item_desc = [];
			if ($v["billingcycle"] === "free") {
				$product_items[] = $pricingCalculator->buildFreeProductItem(
					$product,
					$v,
					(int) $uid,
					(int) $currency,
					(string) $payment,
					$customfields
				);
			} else {
				$create_invoice = true;
				try {
					$product_items[] = $pricingCalculator->buildPaidProductItem(
						$product,
						$v,
						$pay_type,
						(int) $uid,
						(int) $currency,
						(string) $payment,
						(int) $nextduedate,
						$customfields,
						$promo,
						$one_time,
						$total,
						true
					);
				} catch (\DomainException) {
					return json(["status" => 400, "msg" => "Cycle is error"]);
				}
			}
		}
		if (!empty($product_error)) {
			$result["status"] = 400;
			$result["msg"] = implode("\n", $product_error);
			return json($result);
		}
		$total = $total > 0 ? $total : 0;
		try {
			$checkoutOrder = app(CheckoutOrderWriter::class)->persist(
				uid: $uid,
				total: $total,
				payment: $payment,
				defaultPayment: $default_payment,
				createInvoice: $create_invoice,
				productItems: $product_items,
				products: $products,
				promo: $promo,
				cartData: $new_cart_data,
				insertCart: $insertCart,
				notes: $pos_param["notes"] ?? null,
				downstream: $downstream_data,
				logFormats: [
					"order" => $this->lang["Cart_home_settle_success1"],
					"invoice" => $this->lang["Cart_home_settle_success"],
				],
				invoiceErrorMessage: "Bill generation failed",
				stockErrorMessage: static fn (string $productName) => "Item '{$productName}' is out of stock"
			);
		} catch (\Throwable $e) {
			$result["status"] = 400;
			$result["msg"] = $e->getMessage();
			return json($result);
		}
		if (isset($checkoutOrder["existing_host_id"])) {
			return json(["status" => 1001, "msg" => "Successful purchase", "data" => ["hostid" => [$checkoutOrder["existing_host_id"]]]]);
		}
		if ($is_direct_purchase) {
			think_cookie("shop_cookie", null);
		}
		$url = app(CheckoutCompletion::class)->run($checkoutOrder, $total, $product_items, homeSmsFormat: false);
		$all_host = array_column($checkoutOrder["hosts"], "hid");
		$result["msg"] = "Successful purchase";
		if ($total == 0) {
			$result["status"] = 1001;
			$result["data"]["hostid"] = $all_host;
			$result["data"]["url"] = $url;
		} else {
			$result["status"] = 200;
			$result["data"]["invoiceid"] = $checkoutOrder["invoice_id"];
			if ($is_downstream) {
				$result["data"]["hostid"] = $all_host;
			}
		}
		return json($result);
	}
	public function goods()
	{
		$param = $this->request->param();
		$uid = request()->uid;
		$logic = new \app\common\logic\Product();
		$lists = $logic->getListCache();
		if (empty($lists)) {
			$logic->updateListCache();
			$lists = $logic->getListCache();
		}
		$lists = is_array($lists) ? $lists : [];
		$gid = 0;
		if ($uid) {
			$gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
		}
		$fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($param) {
			if (isset($param["fgid"])) {
				$query->where("id", $param["fgid"]);
			}
		})->order("order", "asc")->order("id", "asc")->select()->toArray();
		foreach ($fgs as &$fg) {
			$fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
			$gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($fg, $param) {
				$query->where("gid", $fg["id"]);
				if (isset($param["gid"])) {
					$query->where("id", $param["gid"]);
				}
			})->order("order", "asc")->select()->toArray();
			foreach ($gs as &$g) {
				$g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
				$tmp = array_filter($lists, function ($v) use($g) {
					if ($v["gid"] != $g["id"]) {
						return false;
					}
					return true;
				});
				$filter = [];
				foreach ($tmp as $v) {
					if ($v["gid"] = $g["id"]) {
						if ($gid && isset($v["cgs"][$gid])) {
							$v["sale_price"] = $v["cgs"][$gid]["sale_price"];
							$v["bates"] = $v["cgs"][$gid]["bates"];
						}
						unset($v["cgs"]);
						$filter[] = $v;
					}
				}
				if (isset($param["pid"])) {
					$filter = array_filter($filter, function ($v) use($param) {
						if ($param["pid"] != $v["id"]) {
							return false;
						}
						return true;
					});
				}
				$g["products"] = $filter;
			}
			$fg["group"] = $gs;
		}
		$data = ["fgs" => $fgs];
		return json(["status" => 200, "msg" => "请求成功", "data" => $data]);
	}
	public function goodsConfig()
	{
		$param = $this->request->param();
		$pid = intval($param["pid"] ?? 0);
		$billingcycle = $param["billingcycle"] ?? "";
		if (!$pid || !\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->count()) {
			return json(["status" => 400, "msg" => "param miss"]);
		}
		$uid = request()->uid;
		$currencyid = priorityCurrency($uid);
		$currency = get_currency();
		$cart = new Cart();
		$product = $cart->getProductCycle($pid, $currencyid);
		if (!$product) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		if ($billingcycle === "") {
			$billingcycle = Cart::defaultProductCycle($product);
		} elseif (!in_array($billingcycle, array_column($product["cycle"], "billingcycle"), true)) {
			return json(["status" => 400, "msg" => "Cycle is error"]);
		}
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getCartCustomField($pid);
		$config_logic = new \app\common\logic\ConfigOptions();
		$alloption = $config_logic->getConfigInfo($pid);
		$hook_filter = hook_one("pre_cart_product_config", ["uid" => $uid, "pid" => $pid, "options" => $alloption]);
		if ($hook_filter) {
			$alloption = $hook_filter;
		}
		$alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
		$data = ["currency" => $currency, "product" => $product, "option" => $alloption, "custom_fields" => $fields];
		if (getEdition()) {
			$alloption = $this->handleLinkAgeLevel($alloption);
			$alloption = $this->handleTreeArr($alloption);
			$cids = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id")->leftJoin("product_config_links b", "b.gid = a.gid")->leftJoin("product_config_groups c", "a.gid = c.id")->where("b.pid", $pid)->order("a.order", "asc")->order("a.id", "asc")->column("a.id");
			$links = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIN("config_id", $cids)->where("type", "condition")->where("relation_id", 0)->withAttr("sub_id", function ($value) {
				return json_decode($value, true);
			})->select()->toArray();
			if (!empty($links[0])) {
				foreach ($links as &$link) {
					$result = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("relation_id", $link["id"])->withAttr("sub_id", function ($value) {
						return json_decode($value, true);
					})->select()->toArray();
					$link["result"] = $result;
				}
			}
			$data["option"] = $alloption;
			$data["links"] = $links;
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function goodsTotal()
	{
		$param = $this->request->only(["pid", "billingcycle", "configoption", "qty"]);
		$qty = CheckoutCartInput::positiveInteger($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be a positive integer"]);
		}
		$uid = (int) request()->uid;
		$currency = getUserCurrency($uid);
		$calculator = app(\App\Services\Cart\CheckoutProductQuote::class);
		$quote = $calculator->quote(
			intval($param["pid"] ?? 0), $param["billingcycle"] ?? "", $param["configoption"] ?? [], $uid, (int) ($currency["id"] ?? 0)
		);
		if (isset($quote["error"])) {
			$message = match ($quote["error"]) {
				"product" => "CART_GETTOTAL_PRODUCT_ERROR",
				"configuration" => "ERROR_OPERATE",
				default => "CART_GETTOTAL_PRICE_ERROR",
			};
			return json(["status" => 400, "msg" => lang($message)]);
		}
		$product = $calculator->productFields($quote, $qty);
		return json(["status" => 200, "msg" => "请求成功", "data" => ["products" => $product]]);
	}
	public function addGoods()
	{
		$uid = request()->uid;
		if (!buyProductMustBindPhone($uid)) {
			return json(["status" => 400, "msg" => lang("CART_ADDTOSHOP_PHONE_ERROR")]);
		}
		$rule = ["pid" => "require|number", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currecncyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer", "checkout" => "number|in:0,1"];
		$msg = ["pid.require" => lang("CART_ADDTOSHOP_VERIFY_PID_REQUIRE"), "pid.number" => lang("CART_ADDTOSHOP_VERIFY_PID_NUMBER"), "serverid.number" => lang("CART_ADDTOSHOP_VERIFY_SERVERID_REQUIRE"), "configoption.array" => lang("CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY"), "customfield.array" => lang("CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
		$param = $this->request->param();
		$validate = new \think\Validate($rule, $msg);
		$result = $validate->check($param);
		if (!$result) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$pid = $param["pid"];
		$billingcycle = $param["billingcycle"] ?? "";
		$serverid = $param["serverid"] ?? 0;
		$configoption = $param["configoption"] ?? [];
		$customfield = $param["customfield"] ?? [];
		$currencyid = priorityCurrency($uid, intval($param["currencyid"] ?? 0));
		$checkout = intval($param["checkout"] ?? 0);
		$product = \App\Support\ThinkDbBridge::name("products")->field("host,password,name,is_truename,stock_control,qty,zjmf_api_id,upstream_pid,api_type")->where("id", $pid)->find();
		if (!$product) {
			return json(["status" => 400, "msg" => "商品不存在"]);
		}
		if (empty($billingcycle)) {
			$product_model = new \app\common\model\ProductModel();
			$billingcycle = $product_model->getProductCycle($pid, $currencyid)[0]["billingcycle"] ?? "";
		}
		$qty = CheckoutCartInput::quantity($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be an integer between 1 and " . CheckoutCartInput::MAX_QUANTITY]);
		}
		$os = isset($param["os"]) ? $param["os"] : [];
		$shop = new \app\common\logic\Shop($uid);
		if (!judgeOntrialNum($pid, $uid, $qty) && $billingcycle == "ontrial") {
			return json(["status" => 400, "msg" => lang("CART_ONTRIAL_NUM", [$product["name"]])]);
		}
		if (!empty($product["stock_control"]) && $product["qty"] <= 0) {
			return json(["msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]]), "status" => 400]);
		}
		if ($product["api_type"] == "zjmf_api" || $product["api_type"] == "resource") {
			$result = zjmfCurl($product["zjmf_api_id"], "cart/stock_control", ["pid" => $product["upstream_pid"]], 30, "GET");
			try {
				$upstream_product = UpstreamPurchaseConstraints::stock($result);
			} catch (\UnexpectedValueException $error) {
				return json(["status" => 400, "msg" => $error->getMessage()]);
			}
			if ($upstream_product["hidden"] === 1) {
				\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["hidden" => 1]);
				return json(["status" => 400, "msg" => "商品不存在"]);
			}
			if ($upstream_product["stock_control"] === 1 && $upstream_product["qty"] <= 0) {
				return json(["status" => 400, "msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]])]);
			}
		}
		$host_data = json_decode($product["host"] ?? "", true);
		if (!empty($host_data["show"]) && !isset($param["host"])) {
			return json(["status" => 400, "msg" => "Please fill in the hostname"]);
		}
		$host = $param["host"] ?? "";
		if (!empty($host_data["show"]) && isset($param["host"])) {
			$check_res = $shop->checkHostName($host, $pid);
			if ($check_res["status"] == 400) {
				return json($check_res);
			}
		}
		$password_data = json_decode($product["password"] ?? "", true);
		if (!empty($password_data["show"]) && !isset($param["password"])) {
			return json(["status" => 400, "msg" => "Please fill in the password"]);
		}
		$password = $param["password"] ?? "";
		if (!empty($password_data["show"]) && isset($param["password"])) {
			$check_res2 = $shop->checkHostPassword($password, $pid);
			if ($check_res2["status"] == 400) {
				return json($check_res2);
			}
		}
		$hostid = intval($param["hostid"] ?? 0);
		$res = $shop->addProduct($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid, $checkout);
		if ($res["status"] == "success") {
			if ($checkout == 1) {
				return json(["status" => 200, "msg" => lang("ADD SUCCESS"), "data" => ["i" => $res["i"]]]);
			} else {
				return json(["status" => 200, "msg" => lang("ADD SUCCESS")]);
			}
		} else {
			return json(["status" => 400, "msg" => $res["msg"]]);
		}
	}
	public function cartEditPage()
	{
		$param = $this->request->param();
		$i = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($i === false || $i < 0) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$uid = request()->uid;
		$shop = new \app\common\logic\Shop($uid);
		$cart_data = $shop->getProductSession($i);
		if (empty($cart_data["pid"]) || !is_string($cart_data["billingcycle"] ?? null) || !db("products")->where("id", $cart_data["pid"])->value("id")) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$pid = $cart_data["pid"];
		$billingcycle = $cart_data["billingcycle"];
		foreach (["configoptions", "customfield"] as $field) {
			if (!is_array($cart_data[$field] ?? [])) {
				return json(["status" => 400, "msg" => "Cart product data is invalid"]);
			}
			$cart_data[$field] ??= [];
		}
		$quantity = CheckoutCartInput::quantity($cart_data["qty"] ?? 1);
		if (!$quantity) {
			return json(["status" => 400, "msg" => "Cart product data is invalid"]);
		}
		$currencyid = priorityCurrency(intval($uid));
		$currency = get_currency();
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getCartCustomField($pid);
		$cart = new \app\common\logic\Cart();
		$product = $cart->getProductCycle($pid, $currencyid);
		$config_logic = new \app\common\logic\ConfigOptions();
		$alloption = $config_logic->getConfigInfo($pid);
		$alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
		$data = ["currency" => $currency, "product" => $product, "option" => $alloption, "custom_fields" => $fields, "config_options" => $cart_data["configoptions"], "custom_fields_value" => $cart_data["customfield"], "billingcyle" => $billingcycle, "host" => $cart_data["host"] ?? "", "password" => $cart_data["password"] ?? "", "qty" => $quantity, "hostid" => intval($cart_data["hostid"] ?? 0)];
		if (getEdition()) {
			$alloption_ids = $alloption ? array_column($alloption, "id") : [];
			$cart_data_ids = $cart_data["configoptions"] ? array_keys($cart_data["configoptions"]) : [];
			if (array_intersect($alloption_ids, $cart_data_ids)) {
				foreach ($alloption as $key => $val) {
					if (!in_array($val["id"], $cart_data_ids)) {
						unset($alloption[$key]);
					}
				}
			}
			$alloption = $this->handleLinkAgeLevel($alloption);
			$alloption = $this->handleTreeArr($alloption);
			$cids = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id")->leftJoin("product_config_links b", "b.gid = a.gid")->leftJoin("product_config_groups c", "a.gid = c.id")->where("b.pid", $pid)->order("a.order", "asc")->order("a.id", "asc")->column("a.id");
			$links = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIN("config_id", $cids)->where("type", "condition")->where("relation_id", 0)->withAttr("sub_id", function ($value) {
				return json_decode($value, true);
			})->select()->toArray();
			if (!empty($links[0])) {
				foreach ($links as &$link) {
					$result = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("relation_id", $link["id"])->withAttr("sub_id", function ($value) {
						return json_decode($value, true);
					})->select()->toArray();
					$link["result"] = $result;
				}
			}
			$data["option"] = $alloption;
			$data["links"] = $links;
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function cartEdit()
	{
		$rule = ["position" => "require|number", "billingcycle" => "require", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currencyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer"];
		$msg = ["position.require" => lang("CART_EDIT_TOSHOP_VERIFY_I_REQUIRE"), "position.number" => lang("CART_EDIT_TOSHOP_VERIFY_I_NUMBER"), "billingcycle.require" => lang("CART_EDIT_TOSHOP_VERIFY_bill_REQUIRE"), "serverid.number" => lang("CART_EDIT_TOSHOP_VERIFY_SID_NUMBER"), "configoption.array" => lang("CART_EDIT_TOSHOP_VERIFY_CONF_ARRAY"), "customfield.array" => lang("CART_EDIT_TOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
		$param = $this->request->param();
		$validate = new \think\Validate($rule, $msg);
		$result = $validate->check($param);
		if (!$result) {
			return jsons(["status" => 400, "msg" => $validate->getError()]);
		}
		$i = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($i === false || $i < 0) {
			return jsons(["status" => 400, "msg" => "Product does not exist"]);
		}
		$billingcycle = $param["billingcycle"];
		$configoption = $param["configoption"] ?? [];
		$customfield = $param["customfield"] ?? [];
		$qty = CheckoutCartInput::quantity($param["qty"] ?? 1);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be an integer between 1 and " . CheckoutCartInput::MAX_QUANTITY]);
		}
		$os = isset($param["os"]) ? $param["os"] : [];
		$uid = $this->request->uid;
		$shop = new \app\common\logic\Shop($uid);
		$cart_data = $shop->getShoppingCart();
		$line = $cart_data["products"][$i] ?? [];
		if (!is_array($line) || empty($line["pid"])) {
			return jsons(["status" => 400, "msg" => "Product does not exist"]);
		}
		$pid = $line["pid"];
		$serverid = $param["serverid"] ?? $line["serverid"] ?? 0;
		$currencyid = $param["currencyid"] ?? $line["currencyid"] ?? priorityCurrency((int) $uid);
		$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $pid)->find();
		if (!$product) {
			return jsons(["status" => 400, "msg" => "Product does not exist"]);
		}
		if (!judgeOntrialNum($pid, $uid, $qty, false, false, $i) && $billingcycle == "ontrial") {
			return jsons(["status" => 400, "msg" => lang("CART_ONTRIAL_NUM", [$product["name"]])]);
		}
		if (isset($param["host"])) {
			$host = $param["host"];
			$check_res = $shop->checkHostName($host, $pid);
			if ($check_res["status"] == 400) {
				return jsons($check_res);
			}
		} else {
			$host = "";
		}
		if (isset($param["password"])) {
			$password = $param["password"];
			$check_res2 = $shop->checkHostPassword($password, $pid);
			if ($check_res2["status"] == 400) {
				return jsons($check_res2);
			}
		} else {
			$password = "";
		}
		$hostid = intval($param["hostid"] ?? $line["hostid"] ?? 0);
		$res = $shop->editProduct($i, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
		if ($res["status"] == "success") {
			return jsons(["status" => 200, "msg" => lang("ADD SUCCESS")]);
		} else {
			return jsons(["status" => 400, "msg" => $res["msg"]]);
		}
	}
	public function cartModifyQty()
	{
		$param = $this->request->param();
		$i = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
		if ($i === false || $i < 0) {
			return json(["status" => 400, "msg" => "Product does not exist"]);
		}
		$qty = CheckoutCartInput::quantity($param["qty"] ?? null);
		if (!$qty) {
			return json(["status" => 400, "msg" => "Product quantity must be an integer between 1 and " . CheckoutCartInput::MAX_QUANTITY]);
		}
		$pos = [];
		if (isset($param["pos"]) && is_array($param["pos"]) && !empty($param["pos"])) {
			$pos = $param["pos"];
		}
		$uid = \request()->uid;
		$shop_logic = new \app\common\logic\Shop($uid);
		$res = $shop_logic->modifyQty($i, $qty);
		if ($res["status"] != "success") {
			return json($res);
		}
		$pagedata = $shop_logic->getShopPageData(0, $pos);
		$pagedata["gateway_list"] = gateway_list("gateways");
		$pagedata["default_gateway"] = getGateway($uid);
		if ($uid) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit")->where("id", request()->uid)->find();
			$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
			$client["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total");
			$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
			$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
			$pagedata["client"] = $client;
		}
		$pagedata["is_open_shd_credit_limit"] = configuration("shd_credit_limit");
		return jsons(["status" => 200, "msg" => lang("CART_FETDATA_SUCCESS"), "data" => $pagedata]);
	}
}
