<?php

namespace App\Services\Cart\Home;

use App\Models\Product;
use App\Services\Logic\Cart;

final class ProductConfiguration
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 选择配置页面
	 * @description 接口说明:选择配置页面 + (可选数量 --wyh20200705新增)
	 * @author wyh
	 * @url /cart/set_config
	 * @method get
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:billingcycle type:int require:1 default:1 other: desc:周期
	 * @return  product:当周期为ontrial时,会多一个参数pay_ontrial_cycle(试用天数)
	 */
	public function setConfig()
	{
		$data = $this->context->request->param();
		$pid = intval($data["pid"] ?? 0);
		$billingcycle = isset($data["billingcycle"]) ? $data["billingcycle"] : "";
		$pro = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
		if (!$pro) {
			return jsons(["status" => 400, "msg" => "商品不存在"]);
		}
		if ($pro["hidden"] == 1 && $pro["api_type"] == "resource") {
			return jsons(["status" => 400, "msg" => "商品不存在"]);
		}
		if ($pro["api_type"] == "zjmf_api") {
			$zjmf_finance_api_id = $pro["zjmf_api_id"];
			$upstream_pid = $pro["upstream_pid"];
			$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $zjmf_finance_api_id)->find();
			if (($api["auto_update"] ?? 0) == 1) {
				$param = ["pid" => $pid, "zjmf_finance_api_id" => $zjmf_finance_api_id, "upstream_pid" => $upstream_pid, "timeout" => 2, "page_type" => "set_config_page", "upstream_price_type" => $pro["upstream_price_type"], "upstream_price_value" => $pro["upstream_price_value"]];
				(new \app\common\logic\Product())->syncProduct($param);
			}
		}
		$servers = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("s.id,s.name,s.noc")->leftJoin("server_groups sg", "sg.id = p.server_group")->leftJoin("servers s", "s.gid = sg.id")->where("p.id", $pid)->select()->toArray();
		$serversfilter = [];
		foreach ($servers as $key => $server) {
			$serversfilter[$key]["id"] = $server["id"];
			$serversfilter[$key]["name"] = $server["name"];
			if (!empty($server["noc"])) {
				$noc = $this->context->imageaddress . $server["noc"];
				$serversfilter[$key]["noc"] = base64EncodeImage($noc);
			} else {
				$serversfilter[$key]["noc"] = "";
			}
		}
		$uid = request()->uid;
		$currencyid = priorityCurrency($uid);
		$currency = get_currency();
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getCartCustomField($pid);
		$cart = new Cart();
		$product = $cart->getProductCycle($pid, $currencyid);
		if (!$product) {
			return jsons(["status" => 400, "msg" => "商品不存在"]);
		}
		if ($billingcycle === "") {
			$billingcycle = Cart::defaultProductCycle($product);
		} elseif (!in_array($billingcycle, array_column($product["cycle"], "billingcycle"), true)) {
			return jsons(["status" => 400, "msg" => lang("CART_GETTOTAL_PRICE_ERROR")]);
		}
		$config_logic = new \app\common\logic\ConfigOptions();
		$alloption = $config_logic->getConfigInfo($pid);
		$hook_filter = $this->context->hook_one("pre_cart_product_config", ["uid" => $uid, "pid" => $pid, "options" => $alloption]);
		if ($hook_filter) {
			$alloption = $hook_filter;
		}
		$alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
		$alloption = $this->context->handleLinkAgeLevel($alloption);
		$alloption = $this->context->handleTreeArr($alloption);
		$allow_qty = $product["allow_qty"];
		$developer_app = checkDeveloperApp($pid);
		if (!empty($developer_app)) {
			$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.name,a.dedicatedip")->leftJoin("products b", "a.productid = b.id")->leftJoin("customfields c", "c.relid = b.id")->where("c.type", "product")->where("a.domainstatus", "Active")->where(function (\think\db\Query $query) use($developer_app) {
				if ($developer_app["type"] == "finance") {
					$query->where("c.fieldname", "type_zjmffinance");
				} elseif ($developer_app["type"] == "zjmf_cloud") {
					$query->where("c.fieldname", "type_zjmfcloud");
				} elseif ($developer_app["type"] == "zjmf_dcim") {
					$query->where("c.fieldname", "type_dcim");
				}
			})->where("a.uid", $uid)->select()->toArray();
		}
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
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "servers" => $serversfilter, "currency" => $currency, "dafault_currencyid" => $currencyid, "product" => $product, "option" => $alloption, "custom_fields" => $fields, "allow_qty" => $allow_qty, "developer_app" => !empty($developer_app) ? 1 : 0, "hosts" => $hosts ?? [], "links" => $links ?? []]);
	}

	public function getLinkAgeListJson()
	{
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $this->context->getLinkAgeList()]);
	}

	public function getLinkAgeList()
	{
		$req = $this->context->request;
		$currencyid = priorityCurrency($req->uid);
		$product = (new Cart())->getProductCycle($req->pid, $currencyid);
		$billingcycle = Cart::defaultProductCycle($product);
		if ($billingcycle === "") {
			return [];
		}
		$config_logic = new \app\common\logic\ConfigOptions();
		$alloption = $config_logic->getConfigInfo($req->pid);
		$alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
		if (!$alloption) {
			return $alloption;
		}
		$data = array_column($alloption, null, "id");
		$all_list = $config_logic->webGetLinkAgeList($req);
		$linkAge = $config_logic->webSetLinkAgeListDefaultVal($all_list, $req);
		$list = [];
		foreach ($linkAge as $val) {
			if (isset($data[$val["id"]])) {
				$data[$val["id"]]["checkSubId"] = $val["checkSubId"];
				$list[] = $data[$val["id"]];
			}
		}
		$list = $config_logic->getTree($list);
		return $this->context->handleTreeArr($list);
	}

	public function handleLinkAgeLevel($data)
	{
		$req = $this->context->request;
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

	/**
	 * @title 重新编辑产品到购物车--页面
	 * @description 接口说明:重新编辑产品到购物车--页面
	 * @author wyh
	 * @url /cart/edit_to_shop_page
	 * @method GET
	 * @param  .name:i type:number require:1 default: desc:产品在购物车位置标识
	 */
	public function editToshopPage()
	{
		$params = $this->context->request->param();
		$i = filter_var($params["i"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0]]);
		if ($i === false) {
			return jsons(["status" => 400, "msg" => lang("CART_EDIT_TOSHOPPAGE_I_ISNUM")]);
		}
		$uid = \request()->uid;
		$shop = new \app\common\logic\Shop($uid);
		$cart_data = $shop->getProductSession($i);
		$pid = $cart_data["pid"] ?? 0;
		if (!$pid || !is_string($cart_data["billingcycle"] ?? null) || !db("products")->where("id", $pid)->value("id")) {
			return jsons(["status" => 400, "msg" => "商品不存在"]);
		}
		$cart_data += ["configoptions" => [], "customfield" => [], "qty" => 1, "hostid" => 0];
		$billingcycle = $cart_data["billingcycle"];
		$servers = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("s.id,s.name,s.noc")->leftJoin("server_groups sg", "sg.id = p.server_group")->leftJoin("servers s", "s.gid = sg.id")->where("p.id", $pid)->select()->toArray();
		$serversfilter = [];
		foreach ($servers as $key => $server) {
			$serversfilter[$key]["id"] = $server["id"];
			$serversfilter[$key]["name"] = $server["name"];
			if (!empty($server["noc"])) {
				$noc = $this->context->imageaddress . $server["noc"];
				$serversfilter[$key]["noc"] = base64EncodeImage($noc);
			} else {
				$serversfilter[$key]["noc"] = "";
			}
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
		$alloption_ids = $alloption ? array_column($alloption, "id") : [];
		$cart_data_ids = $cart_data["configoptions"] ? array_keys($cart_data["configoptions"]) : [];
		if (array_intersect($alloption_ids, $cart_data_ids)) {
			foreach ($alloption as $key => $val) {
				if (!in_array($val["id"], $cart_data_ids)) {
					unset($alloption[$key]);
				}
			}
		}
		$alloption = $this->context->handleLinkAgeLevel($alloption);
		$alloption = $this->context->handleTreeArr($alloption);
		$developer_app = checkDeveloperApp($pid);
		if (!empty($developer_app)) {
			$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.name")->leftJoin("products b", "a.productid = b.id")->leftJoin("customfields c", "c.relid = b.id")->where("c.type", "product")->where("a.domainstatus", "Active")->where(function (\think\db\Query $query) use($developer_app) {
				if ($developer_app["type"] == "finance") {
					$query->where("c.fieldname", "type_zjmffinance");
				} elseif ($developer_app["type"] == "cloud") {
					$query->where("c.fieldname", "type_zjmfcloud");
				} elseif ($developer_app["type"] == "dcim") {
					$query->where("c.fieldname", "dcim");
				}
			})->where("a.uid", $uid)->select()->toArray();
		}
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
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "servers" => $serversfilter, "currency" => $currency, "dafault_currencyid" => $currencyid, "product" => $product, "option" => $alloption, "custom_fields" => $fields, "config_options" => $cart_data["configoptions"], "custom_fields_value" => $cart_data["customfield"] ?? [], "billingcyle" => $billingcycle, "host" => $cart_data["host"] ?? "", "password" => $cart_data["password"] ?? "", "qty" => $cart_data["qty"], "hostid" => $cart_data["hostid"], "hosts" => $hosts ?? [], "links" => $links ?? [], "developer_app" => !empty($developer_app) ? 1 : 0]);
	}
}
