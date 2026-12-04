<?php

namespace App\Http\Controllers\Home;

use App\Services\Logic\UpgradeConfigCandidates;

/**
 * @title 产品升降级
 * @description 接口说明：产品升降级
 */
class UpgradeController extends CommonController
{
	/**
	 * @title 升降级产品可配置项页面
	 * @description 接口说明:升降级产品可配置项页面
	 * @author wyh
	 * @url /upgrade/index/:hid
	 * @method GET
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:currencyid type:number require:0 default: desc:货币ID（可选）
	 * @return   host:原产品信息@
	 * @host  oid:可配置项ID
	 * @host  option_name:可配置项名称
	 * @host  option_type:类型
	 * @host  qty:(类型为4时，qty为数量)
	 * @host  suboption_name:子项名称
	 * @host  subid:子项ID
	 * @host  fee:配置子项价格
	 * @host  setupfee:配置子项初装费
	 * @return   options:配置项信息,所有配置项@
	 * @option   id:配置项ID
	 * @option   option_name:配置项名称
	 * @option   option_type:配置项类型
	 * @option   qty_minimum：
	 * @option   qty_maximum：
	 * @option   sub:所有子项@
	 * @child   id:子项ID
	 * @child   config_id:配置项ID
	 * @child   option_name:子项名称
	 * @child   qty_minimum：
	 * @child   qty_maximum：
	 * @child   show_pricing：价格展示(下拉显示此值)
	 */
	public function index()
	{
		$hid = (int) $this->request->param("hid", 0);
		$uid = (int) $this->request->uid;
		if (!$hid || !$uid) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}

		try {
			$currencyId = (int) $this->request->param("currencyid", 0);
			$data = app(UpgradeConfigCandidates::class)->forHost($hid, $uid, $currencyId, includeLinks: true);
		} catch (\think\Exception|\App\Server\CustomException $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}

		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 升降级产品可配置项页面提交(包括使用优惠码)
	 * @description 接口说明:升降级产品可配置项页面提交
	 * @author wyh
	 * @url /upgrade/upgrade_config_post
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:currencyid type:number require:0 default: desc:货币ID（可选）
	 * @param  .name:pormo_code type:number require:0 default: desc: 优惠码(可选)
	 * @param  .name:configoption[配置项ID] type:string require:1 default:1 other: desc:所选择的子项ID,拉条传数量(当所有配置项都无变化时,不请求接口)
	 */
	public function upgradeConfigPost()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, null);
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => lang("当前产品无法升级或降级可配置项")]);
				}
				$configoptions = $params["configoption"];
				if (!$upgrade_logic->checkChange($hid, $configoptions)) {
					return jsons(["status" => 400, "msg" => lang("请选择配置项")]);
				}
				$data["hid"] = $hid;
				$data["configoptions"] = $configoptions;
				$data["currencyid"] = intval($params["currencyid"] ?? 0);
				if (!empty($configoptions) && is_array($configoptions)) {
					foreach ($configoptions as $k => $v) {
                        $option = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $k)->find();
                        if (in_array($option["option_type"], [13, 14])) {
                            $old_sub = \App\Support\ThinkDbBridge::name("host_config_options")->field("optionid,qty")->where("relid", $hid)->where("configid", $k)->find();
                            if (0 < $old_sub["qty"] && $v < $old_sub["qty"]) {
                                return jsons(["status" => 400, "msg" => lang("数据盘不可降级")]);
                            }
                        }
                    }
					tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
					return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
				} else {
					return jsons(["status" => 400, "msg" => "配置项非数组"]);
				}
			} else {
				return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品可配置项页面
	 * @description 接口说明:升降级产品可配置项
	 * @author wyh
	 * @url /upgrade/upgrade_config_page
	 * @method GET
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 */
	public function getUpgradeConfigPage()
	{
		try {
			$params = $this->request->param();
			$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
			if (!$hid) {
				return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
				return jsons(["status" => 400, "msg" => lang("当前产品无法升级或降级可配置项")]);
			}
			$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
			if (!$data) {
				return jsons(["status" => 400, "msg" => "请重新选择配置"]);
			}
			$configoptions = $data["configoptions"];
			if (!$upgrade_logic->checkChange($hid, $configoptions)) {
                return jsons(["status" => 400, "msg" => lang("请选择配置项")]);
            }
			$promo_code = $data["promo_code"] ?? "";
			$currencyid = intval($params["currencyid"] ?? $data["currencyid"] ?? 0);
			$uid = request()->uid;
			$currencyid = priorityCurrency($uid, $currencyid);
			$upgrade_logic = new \app\common\logic\Upgrade();
			$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code);
			if ($re["status"] == 200 && $currencyid !== ($data["currencyid"] ?? null)) {
				$data["currencyid"] = $currencyid;
				tp_cache("upgrade_down_config_" . $uid . "_" . $hid, $data, 86400);
			}
			return jsons($re);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品可配置项--应用优惠码
	 * @description 接口说明:升降级产品可配置项--应用优惠码
	 * @author wyh
	 * @url /upgrade/add_promo_code
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:pormo_code type:number require:0 default: desc: 优惠码(可选)
	 */
	public function addPromoCodeToConfig()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => lang("优惠码无效")]);
				}
				$promo_code = $params["pormo_code"];
				$result = $upgrade_logic->checkUpgradePromo($promo_code, $hid);
				if ($result["status"] != 200) {
					$result["msg"] = "优惠码无效";
					return jsons($result);
				}
				$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
				if (!$data) {
					return jsons(["status" => 400, "msg" => "优惠码无效"]);
				}
				$data["promo_code"] = $promo_code;
				tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				return jsons(["status" => 200, "msg" => "应用优惠码成功"]);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品可配置项--移除优惠码
	 * @description 接口说明:升降级产品可配置项--移除优惠码
	 * @author wyh
	 * @url /upgrade/remove_promo_code
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 */
	public function removePromoCodeFromConfig()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => lang("当前产品无法升级或降级可配置项")]);
				}
				$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
				if (!$data) {
					return jsons(["status" => 400, "msg" => "请重新选择配置"]);
				}
				$data["promo_code"] = "";
				tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				return jsons(["status" => 200, "msg" => "移除优惠码成功"]);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品可配置项--结算
	 * @description 接口说明:升降级产品可配置项--结算
	 * @author wyh
	 * @url /upgrade/checkout_config_upgrade
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 */
	public function checkoutConfigUpgrade()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "configoptions", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => lang("当前产品无法升级或降级可配置项")]);
				}
				$data = tp_cache("upgrade_down_config_" . intval(request()->uid) . "_" . $hid);
				if (!$data) {
					return jsons(["status" => 400, "msg" => "请重新选择配置"]);
				}
				$configoptions = $data["configoptions"];
				$promo_code = $data["promo_code"] ?? "";
				$currencyid = isset($data["currencyid"]) ? intval($data["currencyid"]) : "";
				$uid = request()->uid;
				$currencyid = priorityCurrency($uid, $currencyid);
				$payment = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("payment");
				$desc = "";
				if (tp_cache(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()))) {
					return jsons(["status" => 400, "msg" => "请求过于频繁"]);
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
					return jsons(["status" => 400, "msg" => $msg]);
				}
				if (!empty($configoptions) && is_array($configoptions)) {
					$re = $upgrade_logic->upgradeConfigCommon($hid, $configoptions, $currencyid, false, $promo_code, $payment, true);
					return jsons($re);
				} else {
					return jsons(["status" => 400, "msg" => "配置项非数组"]);
				}
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品页面
	 * @description 接口说明:升降级产品页面
	 * @author wyh
	 * @url /upgrade/upgrade_product/:hid
	 * @method GET
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:currencyid type:number require:0 default: desc: 货币ID（可选）
	 * @return  currency:使用货币信息
	 * @return  old_host:当前产品@
	 * @old_host  host:产品组+产品名
	 * @old_host  domain:域名
	 * @old_host  description:描述
	 * @old_host  pid:产品ID
	 * @return  host:可升级的产品选项@
	 * @host  pid:产品ID
	 * @host  host:产品组+产品名
	 * @host  description:描述
	 * @host  cycle:可选周期项@
	 * @cycle  price:产品价格
	 * @cycle  setup_fee:初装费
	 * @cycle  billingcycle:周期
	 * @cycle  billingcycle_zh:中文周期
	 */
	public function upgradeProduct()
	{
		try {
			$re = $data = [];
			$re["status"] = 200;
			$re["msg"] = lang("SUCCESS MESSAGE");
			$params = $this->request->param();
			$hid = isset($params["hid"]) && !empty($params["hid"]) ? intval($params["hid"]) : "";
			if (!$hid) {
				return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
			}
			$currency = $params["currencyid"] ?? "";
			$uid = request()->uid;
			$currency_id = priorityCurrency($uid, $currency);
			$oldhost = \App\Support\ThinkDbBridge::name("product_groups")->alias("pg")->field("p.name as host,h.domain,p.description,p.id as pid,h.uid,h.flag,h.firstpaymentamount,h.billingcycle")->withAttr("billingcycle", function ($value) {
				return config("app.billing_cycle_unit." . $value);
			})->leftJoin("products p", "p.gid = pg.id")->leftJoin("host h", "h.productid = p.id")->where("h.id", $hid)->find();
			if ($oldhost["uid"] != $uid) {
				return json(["status" => 400, "msg" => "非法操作"]);
			}
			$oldhost = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $oldhost);
			$host = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("p.id as pid,p.name as host,p.description")->leftJoin("product_groups pg", "p.gid = pg.id")->select()->toArray();
			$upgrade_logic = new \app\common\logic\Upgrade();
			$pids = $upgrade_logic->allowUpgradeProducts($oldhost["pid"]);
			$host_filter = [];
			foreach ($host as $k => $product) {
				if ($product["pid"] != $oldhost["pid"] && in_array($product["pid"], $pids) && (!isset($params["need_pids"]) || isset($params["need_pids"]) && is_array($params["need_pids"]) && in_array($product["pid"], $params["need_pids"]))) {
					$product_model = new \app\common\model\ProductModel();
					$cycle = $product_model->getProductCycle($product["pid"], $currency_id, "", "", "", $uid, "", "", $oldhost["flag"] ?? "", 1);
					$product["cycle"] = $cycle;
					$host_filter[] = $product;
				}
			}
			$currency = $currency_id ? (new \app\common\logic\Currencies())->displayCurrency($currency_id) : null;
			if (!$currency) {
				return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			$data["currency"] = $currency;
			$data["old_host"] = $oldhost;
			$data["host"] = $host_filter;
			$re["data"] = $data;
			return jsons($re);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品页面提交(包括使用优惠码的情况)
	 * @description 接口说明:升降级产品页面提交
	 * @author wyh
	 * @url /upgrade/upgrade_product_post
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:pid type:number require:1 default: desc: 新产品ID(host表的ID)
	 * @param  .name:billingcycle type:number require:1 default: desc: 周期
	 * @param  .name:currencyid type:number require:0 default: desc: 货币ID（可选）
	 * @return  old_host:原产品信息@
	 * @old_host  host:产品组+产品名
	 * @old_host  domain:域名
	 * @return  des:描述
	 * @return  amount:差价
	 * @return  discount:优惠
	 * @return  amount_total:支付金额
	 * @return  payment:支付方式
	 * @return  hid:原产品ID
	 * @return  pid:产品ID
	 * @return  billingcycle:周期
	 */
	public function upgradeProductPost()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) && !empty($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$new_pid = isset($params["pid"]) && !empty($params["pid"]) ? intval($params["pid"]) : "";
				if (!$new_pid) {
					return jsons(["status" => 400, "msg" => lang("PLEASE_SELECT_THE_PRODUCT")]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product")) {
					return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
				}
				$currency_id = isset($params["currencyid"]) && !empty($params["currencyid"]) ? intval($params["currencyid"]) : "";
				$billingcycle = isset($params["billingcycle"]) && !empty($params["billingcycle"]) ? strtolower(trim($params["billingcycle"])) : "";
				$uid = request()->uid;
				$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
				if ($host["uid"] != $uid) {
					return json(["status" => 400, "msg" => "非法操作"]);
				}
				$data = [];
				$data["hid"] = $hid;
				$data["pid"] = $new_pid;
				$data["billingcycle"] = $billingcycle;
				$data["currencyid"] = $currency_id;
				tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品页面
	 * @description 接口说明:升降级产品页面
	 * @author wyh
	 * @time 2020-06-22
	 * @url /upgrade/upgrade_product_page
	 * @return  old_host:原产品信息@
	 * @old_host id:原产品ID
	 * @old_host host:产品名称
	 * @old_host domain:产品主机
	 * @return des:新产品描述
	 * @return amount:小计
	 * @return discount:折扣
	 * @return amount_total:总计
	 * @return currency:货币
	 * @return promo_code:优惠码
	 * @return billingcycle:周期
	 * @return billingcycle_zh:周期中文
	 * @method GET
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 */
	public function getUpgradeProductPage()
	{
		try {
			$params = $this->request->param();
			$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
			if (!$hid) {
				return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$uid = request()->uid;
			$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
			if ($host["uid"] != $uid) {
				return json(["status" => 400, "msg" => "非法操作"]);
			}
			$upgrade_logic = new \app\common\logic\Upgrade();
			if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
				return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
			}
			$data = tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
			if (!$data) {
				return jsons(["status" => 400, "msg" => "请重新选择产品"]);
			}
			$hid = $data["hid"];
			$new_pid = $data["pid"];
			$billingcycle = $data["billingcycle"];
			$currency_id = $data["currencyid"];
			$promo_code = $data["promo_code"] ?? "";
			$upgrade_logic = new \app\common\logic\Upgrade();
			$re = $upgrade_logic->upgradeProductCommon($hid, $new_pid, $billingcycle, $currency_id, $promo_code);
			return jsons($re);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品--应用优惠码
	 * @description 接口说明:升降级产品--应用优惠码
	 * @author wyh
	 * @url /upgrade/add_promo_code_product
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:pormo_code type:number require:0 default: desc: 优惠码(可选)
	 */
	public function addPromoToProduct()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				$data = tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$uid = request()->uid;
				$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
				if ($host["uid"] != $uid) {
					return json(["status" => 400, "msg" => "非法操作"]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, $params["upgrade_type"] ?? "product", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
				}
				$promo_code = $params["pormo_code"] ?? "";
				$new_pid = null;
				$upgrade_type = "option";
				if ($params["upgrade_type"] == "product") {
					$new_pid = $data["pid"];
					$upgrade_type = "product";
				}
				$new_billingcycle = $data["billingcycle"];
				$result = $upgrade_logic->checkUpgradePromo($promo_code, $hid, $new_pid, $new_billingcycle, $upgrade_type);
				if ($result["status"] != 200) {
					return jsons($result);
				}
				if (!$data) {
					return jsons(["status" => 400, "msg" => "优惠码无效"]);
				}
				$data["promo_code"] = $promo_code;
				tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				return jsons(["status" => 200, "msg" => "应用优惠码成功"]);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品--移除优惠码
	 * @description 接口说明:升降级产品--移除优惠码
	 * @author wyh
	 * @url /upgrade/remove_promo_code_product
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 */
	public function RemovePromoFromProduct()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) ? intval($params["hid"]) : "";
				$data = tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$uid = request()->uid;
				$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
				if ($host["uid"] != $uid) {
					return json(["status" => 400, "msg" => "非法操作"]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product", intval(request()->uid))) {
					return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
				}
				if (!$data) {
					return jsons(["status" => 400, "msg" => "请重新选择产品"]);
				}
				\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", intval(request()->uid))->update(["promoid" => 0]);
				$data["promo_code"] = "";
				tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid, $data, 86400);
				return jsons(["status" => 200, "msg" => "移除优惠码成功"]);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	/**
	 * @title 升降级产品结算
	 * @description 接口说明:升降级产品结算
	 * @author wyh
	 * @url /upgrade/checkout_upgrade_product
	 * @method POST
	 * @param  .name:hid type:number require:1 default: desc: 产品ID(host表的ID)
	 * @param  .name:payment type:number require:1 default: desc: 支付方式
	 * @return  old_host:原产品信息@
	 * @old_host  host:产品组+产品名
	 * @old_host  domain:域名
	 * @return  des:描述
	 * @return  amount:差价
	 * @return  discount:优惠
	 * @return  amount_total:支付金额
	 * @return  payment:支付方式
	 * @return  order_id:订单ID
	 * @return  invoice_id:账单ID
	 */
	public function checkoutProductUpgrade()
	{
		try {
			if ($this->request->isPost()) {
				$params = $this->request->param();
				$hid = isset($params["hid"]) && !empty($params["hid"]) ? intval($params["hid"]) : "";
				if (!$hid) {
					return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
				}
				$upgrade_logic = new \app\common\logic\Upgrade();
				if (!$upgrade_logic->judgeUpgradeConfigError($hid, "product")) {
					return jsons(["status" => 400, "msg" => "当前产品无法升级或降级"]);
				}
				$uid = request()->uid;
				$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
				if ($host["uid"] != $uid) {
					return json(["status" => 400, "msg" => "非法操作"]);
				}
				$payment = isset($params["payment"]) && !empty($params["payment"]) ? $params["payment"] : "";
				$data = tp_cache("upgrade_down_product_" . intval(request()->uid) . "_" . $hid);
				if (!$data) {
					return jsons(["status" => 400, "msg" => "请重新选择产品"]);
				}
				if (tp_cache(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()))) {
					return jsons(["status" => 400, "msg" => "请求过于频繁"]);
				}
				tp_cache(md5(serialize($data) . "-" . intval(request()->uid) . "-" . $hid . "-" . get_client_ip()), "upgrade", 20);
				$newpid = $data["pid"];
				$billingcycle = $data["billingcycle"];
				$currencyid = $data["currencyid"];
				$promocode = $data["promo_code"] ?? "";
				$upgrade_logic = new \app\common\logic\Upgrade();
				$result = $upgrade_logic->upgradeProductCommon($hid, $newpid, $billingcycle, $currencyid, $promocode, $payment, true);
				return jsons($result);
			}
			return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
}
