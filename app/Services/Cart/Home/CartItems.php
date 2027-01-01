<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;
use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\UpstreamPurchaseConstraints;
use App\Services\Products\StockAvailability;
use App\Support\ContactPermissions;

final class CartItems
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 添加产品到购物车
	 * @description 接口说明:添加产品到购物车
	 * @author 萧十一郎
	 * @url /cart/add_to_shop
	 * @method POST
	 * @param  .name:pid type:number require:1 default: orther: desc:产品ID
	 * @param  .name:billingcycle type:string require:1  default: orther: desc:产品周期
	 * @param  .name:qty type:string require:1  default: orther: desc:产品数量
	 * @param  .name:serverid type:number require:0 default: orther: desc:服务器可用区ID
	 * @param  .name:configoption type:array require:1 default: orther: desc:产品配置数组
	 * @param  .name:customfield type:array require:1 default: orther: desc:产品自定义字段数组
	 * @param  .name:currencyid type:array require:1 default: orther: desc:货币ID
	 * @param  .name:os[id] type:array require:1 default: orther: desc:值：操作系统name
	 * @param  .name:host type:string require:0 default: orther: desc:主机名
	 * @param  .name:password type:string require:0 default: orther: desc:密码
	 * @param  .name:hostid type:int require:0 default: orther: desc:应用产品ID(当产品为开发者应用时,此字段必传)
	 * @param  .name:checkout type:int require:0 default: orther: desc:1表示直接结算,0加到购物车
	 * @return  i:当前产品在购物车的位置0,1,2……
	 */
	public function addToShop(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		$uid = $request->uid;
		if (!buyProductMustBindPhone($uid)) {
			return jsons(["status" => 400, "msg" => lang("CART_ADDTOSHOP_PHONE_ERROR")]);
		}
		if ($request->isPost()) {
			$rule = ["pid" => "require|number", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currecncyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer", "checkout" => "number|in:0,1"];
			$msg = ["pid.require" => lang("CART_ADDTOSHOP_VERIFY_PID_REQUIRE"), "pid.number" => lang("CART_ADDTOSHOP_VERIFY_PID_NUMBER"), "serverid.number" => lang("CART_ADDTOSHOP_VERIFY_SERVERID_REQUIRE"), "configoption.array" => lang("CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY"), "customfield.array" => lang("CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
			$param = $request->param();
			$validate = new \think\Validate($rule, $msg);
			$result = $validate->check($param);
			if (!$result) {
				return jsons(["status" => 406, "msg" => $validate->getError()]);
			}
			$pid = $param["pid"];
			$billingcycle = $param["billingcycle"] ?? "";
			$serverid = $param["serverid"] ?? 0;
			$configoption = $param["configoption"] ?? [];
			$customfield = $param["customfield"] ?? [];
			$currencyid = $param["currencyid"] ?? priorityCurrency((int) $uid);
			$checkout = intval($param["checkout"] ?? 0);
			if (empty($billingcycle)) {
				$product_model = new \app\common\model\ProductModel();
				$billingcycle = $product_model->getProductCycle($pid, $currencyid)[0]["billingcycle"] ?? "";
			}
			$qty = CheckoutCartInput::quantity($param["qty"] ?? 1);
			if (!$qty) {
				return jsons(["status" => 400, "msg" => "商品数量必须是1至" . CheckoutCartInput::MAX_QUANTITY . "的整数"]);
			}
			$os = isset($param["os"]) ? $param["os"] : [];
			$shop = new \app\common\logic\Shop($uid);
			$product = \App\Support\ThinkDbBridge::name("products")->field("host,password,name,is_truename,stock_control,qty,zjmf_api_id,upstream_pid,api_type,upstream_stock_control,upstream_qty,hidden")->where("id", $pid)->find();
			if (!$product || ($product["api_type"] === "zjmf_api" && $product["hidden"])) {
				return jsons(["status" => 400, "msg" => "商品不存在"]);
			}
			if (!judgeOntrialNum($pid, $uid, $qty) && $billingcycle == "ontrial") {
				return jsons(["status" => 400, "msg" => lang("CART_ONTRIAL_NUM", [$product["name"]])]);
			}
			if ((!empty($product["stock_control"]) && $product["qty"] <= 0)
				|| (StockAvailability::supplierQuantity($product) ?? PHP_INT_MAX) < $qty) {
				return jsons(["msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]]), "status" => 400]);
			}
			if (!empty($product["stock_control"]) && isset($param["is_api"]) && $param["is_api"] && $product["qty"] < ($param["qty"] ?? 1)) {
				return jsons(["msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]]), "status" => 400]);
			}
			if (isset($param["is_api"]) && $param["is_api"]) {
				$prod = [];
				$cart_data["products"][] = ["pid" => $pid, "qty" => $qty];
				foreach ($cart_data["products"] as $k => $value) {
					$limitProduct = \App\Support\ThinkDbBridge::name("products")->field("id,name,is_truename,clientscount,api_type,upstream_pid,zjmf_api_id,pay_type")->where("id", $value["pid"])->find();
					$api = \App\Support\ThinkDbBridge::name("api_user_product")->field("ontrial,qty")->where("uid", $uid)->where("pid", $value["pid"])->find();
					if (!empty($api)) {
						$limitProduct["clientscount"] = intval($api["qty"]);
					}
					if ($limitProduct["api_type"] == "zjmf_api") {
						$res = $this->context->zjmfCurl($limitProduct["zjmf_api_id"], "cart/ontrialmax", ["pid" => $limitProduct["upstream_pid"]], 5, "GET");
						try {
							$quota = UpstreamPurchaseConstraints::quota($res);
						} catch (\UnexpectedValueException $error) {
							return jsons(["status" => 400, "msg" => $error->getMessage()]);
						}
						if ($quota !== null) {
							$limitProduct["clientscount"] = $quota;
						}
					}
					if (empty($prod[$value["pid"]])) {
						$prod[$value["pid"]]["name"] = $limitProduct["name"];
						$prod[$value["pid"]]["clientscount"] = $limitProduct["clientscount"];
						$prod[$value["pid"]]["qty"] = $value["qty"];
					} else {
						$prod[$value["pid"]]["qty"] += $value["qty"];
					}
					$pay_type = json_decode($limitProduct["pay_type"], true);
					$prod[$value["pid"]]["clientscount_rule"] = $pay_type["clientscount_rule"] ?? 0;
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
							return json(["status" => 400, "msg" => lang("CART_SETTLE_CLIENT_COUNT_ERROR", [$value["name"]])]);
						}
					}
				}
			}
			if ($product["api_type"] === "resource") {
				$result = $this->context->zjmfCurl($product["zjmf_api_id"], "cart/stock_control", ["pid" => $product["upstream_pid"]], 30, "GET");
				try {
					$upstream_data = ["product" => UpstreamPurchaseConstraints::stock($result)];
				} catch (\UnexpectedValueException $error) {
					return jsons(["status" => 400, "msg" => $error->getMessage()]);
				}
				if (empty($upstream_data["product"])) {
					return jsons(["status" => 400, "msg" => "商品缺货"]);
				}
				if ($upstream_data["product"]["hidden"] == 1) {
					\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["hidden" => 1]);
					return jsons(["status" => 400, "msg" => "商品不存在"]);
				}
				if ($upstream_data["product"]["stock_control"] && $upstream_data["product"]["qty"] < $qty) {
					return jsons(["status" => 400, "msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]])]);
				}
			}
			$host_data = json_decode($product["host"] ?? "", true);
			$host = $param["host"] ?? "";
			if (!empty($host_data["show"])) {
				$check_res = $shop->checkHostName($host, $pid);
				if ($check_res["status"] == 400) {
					return jsons($check_res);
				}
			}
			$password_data = json_decode($product["password"] ?? "", true);
			$password = $param["password"] ?? "";
			if (!empty($password_data["show"])) {
				$check_res2 = $shop->checkHostPassword($password, $pid);
				if ($check_res2["status"] == 400) {
					return jsons($check_res2);
				}
			}
			$developer_app = checkDeveloperApp($pid);
			if (!empty($developer_app)) {
				ContactPermissions::require($request->laravelRequest(), 'products');
				$hostid = intval($param["hostid"] ?? 0);
				if (empty($hostid)) {
					return jsons(["status" => 400, "msg" => lang("CART_CHECK_DEVELOPER_APP_HOST_ERROR")]);
				}
				$exist = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->where("id", $hostid)->find();
				if (empty($exist)) {
					return jsons(["status" => 400, "msg" => lang("CART_CHECK_EXIST_NOT_FOUND")]);
				}
			} else {
				$hostid = 0;
			}
			$res = $shop->addProduct($pid, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid, $checkout);
			if ($res["status"] == "success") {
				if ($checkout == 1) {
					return jsons(["status" => 200, "msg" => lang("ADD SUCCESS"), "data" => ["i" => $res["i"]]]);
				} else {
					return jsons(["status" => 200, "msg" => lang("ADD SUCCESS")]);
				}
			} else {
				return jsons(["status" => 406, "msg" => $res["msg"]]);
			}
		}
	}

	/**
	 * @title 重新编辑产品到购物车
	 * @description 接口说明:重新编辑产品到购物车
	 * @author 萧十一郎
	 * @url /cart/edit_to_shop
	 * @method POST
	 * @param  .name:i type:number require:1 default: desc:产品在购物车位置标识
	 * @param  .name:billingcycle type:string require:1 default:desc: 产品周期
	 * @param  .name:qty type:string require:1 default:desc: 产品数量
	 * @param  .name:serverid type:number require:0 default: desc:服务器可用区ID
	 * @param  .name:configoption type:array require:1 default: desc:产品配置数组
	 * @param  .name:customfield type:array require:1 default: desc:产品自定义字段数组
	 * @param  .name:currencyid type:int require:1 default: desc:货币ID
	 * @param  .name:os[id] type:array require:1 default: orther: desc:值：操作系统name
	 * @param  .name:hostid type:int require:0 default: orther: desc:应用产品ID(当产品为开发者应用时,此字段必传)
	 */
	public function editToShop(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'orders');
		if ($request->isPost()) {
			$rule = ["i" => "require|number", "billingcycle" => "require", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currencyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer"];
			$msg = ["i.require" => lang("CART_EDIT_TOSHOP_VERIFY_I_REQUIRE"), "i.number" => lang("CART_EDIT_TOSHOP_VERIFY_I_NUMBER"), "billingcycle.require" => lang("CART_EDIT_TOSHOP_VERIFY_bill_REQUIRE"), "serverid.number" => lang("CART_EDIT_TOSHOP_VERIFY_SID_NUMBER"), "configoption.array" => lang("CART_EDIT_TOSHOP_VERIFY_CONF_ARRAY"), "customfield.array" => lang("CART_EDIT_TOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
			$param = $request->param();
			$validate = new \think\Validate($rule, $msg);
			$result = $validate->check($param);
			if (!$result) {
				return jsons(["status" => 406, "msg" => $validate->getError()]);
			}
			$i = \intval($param["i"]);
			$billingcycle = $param["billingcycle"];
			$serverid = $param["serverid"] ?? 0;
			$configoption = $param["configoption"] ?? [];
			$customfield = $param["customfield"] ?? [];
			$currencyid = $param["currencyid"] ?? priorityCurrency((int) $request->uid);
			$qty = CheckoutCartInput::quantity($param["qty"] ?? 1);
			if (!$qty) {
				return jsons(["status" => 400, "msg" => "商品数量必须是1至" . CheckoutCartInput::MAX_QUANTITY . "的整数"]);
			}
			$os = isset($param["os"]) ? $param["os"] : [];
			$uid = $request->uid;
			$shop = new \app\common\logic\Shop($uid);
			$cart_data = $shop->getShoppingCart();
			$pid = $cart_data["products"][intval($i)]["pid"] ?? 0;
			$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $pid)->find();
			if (!$product) {
				return jsons(["status" => 400, "msg" => "商品不存在"]);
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
			$developer_app = checkDeveloperApp($pid);
			if (!empty($developer_app)) {
				ContactPermissions::require($request->laravelRequest(), 'products');
				$hostid = intval($param["hostid"] ?? 0);
				if (empty($hostid)) {
					return jsons(["status" => 400, "msg" => lang("CART_CHECK_DEVELOPER_APP_HOST_ERROR")]);
				}
				$exist = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->where("id", $hostid)->find();
				if (empty($exist)) {
					return jsons(["status" => 400, "msg" => lang("CART_CHECK_EXIST_NOT_FOUND")]);
				}
			} else {
				$hostid = 0;
			}
			$res = $shop->editProduct($i, $billingcycle, $serverid, $configoption, $customfield, $currencyid, $qty, $os, $host, $password, $hostid);
			if ($res["status"] == "success") {
				return jsons(["status" => 200, "msg" => lang("ADD SUCCESS")]);
			} else {
				return jsons(["status" => 406, "msg" => $res["msg"]]);
			}
		}
	}
}
