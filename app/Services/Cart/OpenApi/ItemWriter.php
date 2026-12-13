<?php

namespace App\Services\Cart\OpenApi;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Cart\UpstreamPurchaseConstraints;
use App\Services\Products\StockAvailability;

final class ItemWriter
{
    public function addProducts($request, \Closure $upstream)
    {
        $uid = request()->uid;
        if (!buyProductMustBindPhone($uid)) {
            return json(["status" => 400, "msg" => "Need to bind a mobile number"]);
        }
        $rule = ["product_id" => "require|number", "configoption" => "array", "customfield" => "array", "currecncyid" => "number", "qty" => "number"];
        $msg = ["product_id.require" => "Product ID is require", "product_id.number" => "Product ID is number", "configoption.array" => "Configoption is array", "customfield.array" => "Custom fields is array", "qty.number" => "Quantity is number"];
        $param = $request->param();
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
        $product = \App\Support\ThinkDbBridge::name("products")->field("host,password,name,is_truename,stock_control,qty,zjmf_api_id,upstream_pid,api_type,upstream_stock_control,upstream_qty,hidden")->where("id", $pid)->find();
        if (!$product || ($product["api_type"] === "zjmf_api" && $product["hidden"])) {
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
        if ((!empty($product["stock_control"]) && $product["qty"] <= 0)
            || (StockAvailability::supplierQuantity($product) ?? PHP_INT_MAX) < $qty) {
            return json(["msg" => "Inventory shortage", "status" => 400]);
        }
        if (!empty($product["stock_control"]) && $product["qty"] < $qty) {
            return json(["msg" => "Inventory shortage", "status" => 400]);
        }
        if ($product["api_type"] === "resource") {
            $result = $upstream($product["zjmf_api_id"], "cart/stock_control", ["pid" => $product["upstream_pid"]], 30, "GET");
            try {
                $upstream_product = UpstreamPurchaseConstraints::stock($result);
            } catch (\UnexpectedValueException $error) {
                return json(["status" => 400, "msg" => $error->getMessage()]);
            }
            if ($upstream_product["hidden"] === 1) {
                \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["hidden" => 1]);
                return json(["status" => 400, "msg" => "Product does not exist"]);
            }
            if ($upstream_product["stock_control"] === 1 && $upstream_product["qty"] < $qty) {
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

    public function addGoods($request, \Closure $upstream)
    {
        $uid = request()->uid;
        if (!buyProductMustBindPhone($uid)) {
            return json(["status" => 400, "msg" => lang("CART_ADDTOSHOP_PHONE_ERROR")]);
        }
        $rule = ["pid" => "require|number", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currecncyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer", "checkout" => "number|in:0,1"];
        $msg = ["pid.require" => lang("CART_ADDTOSHOP_VERIFY_PID_REQUIRE"), "pid.number" => lang("CART_ADDTOSHOP_VERIFY_PID_NUMBER"), "serverid.number" => lang("CART_ADDTOSHOP_VERIFY_SERVERID_REQUIRE"), "configoption.array" => lang("CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY"), "customfield.array" => lang("CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
        $param = $request->param();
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
        $product = \App\Support\ThinkDbBridge::name("products")->field("host,password,name,is_truename,stock_control,qty,zjmf_api_id,upstream_pid,api_type,upstream_stock_control,upstream_qty,hidden")->where("id", $pid)->find();
        if (!$product || ($product["api_type"] === "zjmf_api" && $product["hidden"])) {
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
        if ((!empty($product["stock_control"]) && $product["qty"] <= 0)
            || (StockAvailability::supplierQuantity($product) ?? PHP_INT_MAX) < $qty) {
            return json(["msg" => lang("CART_SETTLE_PRO_STOCK_CONTROL", [$product["name"]]), "status" => 400]);
        }
        if ($product["api_type"] === "resource") {
            $result = $upstream($product["zjmf_api_id"], "cart/stock_control", ["pid" => $product["upstream_pid"]], 30, "GET");
            try {
                $upstream_product = UpstreamPurchaseConstraints::stock($result);
            } catch (\UnexpectedValueException $error) {
                return json(["status" => 400, "msg" => $error->getMessage()]);
            }
            if ($upstream_product["hidden"] === 1) {
                \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->update(["hidden" => 1]);
                return json(["status" => 400, "msg" => "商品不存在"]);
            }
            if ($upstream_product["stock_control"] === 1 && $upstream_product["qty"] < $qty) {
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

    public function cartEdit($request)
    {
        $rule = ["position" => "require|number", "billingcycle" => "require", "serverid" => "number", "configoption" => "array", "customfield" => "array", "currencyid" => "number", "qty" => "number", "os" => "array", "hostid" => "integer"];
        $msg = ["position.require" => lang("CART_EDIT_TOSHOP_VERIFY_I_REQUIRE"), "position.number" => lang("CART_EDIT_TOSHOP_VERIFY_I_NUMBER"), "billingcycle.require" => lang("CART_EDIT_TOSHOP_VERIFY_bill_REQUIRE"), "serverid.number" => lang("CART_EDIT_TOSHOP_VERIFY_SID_NUMBER"), "configoption.array" => lang("CART_EDIT_TOSHOP_VERIFY_CONF_ARRAY"), "customfield.array" => lang("CART_EDIT_TOSHOP_VERIFY_CUSTOM_ARRAY"), "qty.number" => lang("CART_ADDTOSHOP_VERIFY_QTY_NUMBER"), "os.array" => lang("CART_ADDTOSHOP_VERIFY_OS_ARRAY"), "hostid.integer" => lang("CART_ADDTOSHOP_VERIFY_HOSTID_INTEGER")];
        $param = $request->param();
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
        $uid = $request->uid;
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
}
