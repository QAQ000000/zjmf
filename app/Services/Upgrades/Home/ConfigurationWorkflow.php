<?php

namespace App\Services\Upgrades\Home;

use App\Services\Logic\UpgradeConfigCandidates;

final class ConfigurationWorkflow
{
    public function __construct(private readonly \think\Request $request) {}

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
}
