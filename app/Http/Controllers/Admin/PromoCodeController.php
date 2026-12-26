<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Promotions\PromotionCodeWriter;

/**
 * @title 后台优惠码
 * @description 接口说明
 */
class PromoCodeController extends AdminBaseController
{
	/**
	 * @title 添加优惠码页面
	 * @description 接口说明:添加优惠码页面
	 * @author wyh
	 * @url admin/add_promo_code/page
	 * @method GET
	 * @return type:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @return products:产品列表@
	 * @products  pid:产品ID
	 * @products  gname: 产品组名称
	 * @products  pname: 产品名称
	 * @return cycles:结算周期
	 * @return config_options:可配置选项@
	 * @config_options id:可配置选ID
	 * @config_options option_name:可配置项名称
	 * @config_options name:可配置选项组名称
	 **/
	public function addPage()
	{
		$param = $this->request->param();
		$order = isset($param["order"][0]) ? trim($param["order"]) : "b.id";
		$sort = isset($param["sort"][0]) ? trim($param["sort"]) : "DESC";
		$groups = get_product_groups();
		foreach ($groups as $k => $v) {
			$groupid = $v["id"];
			$groups[$k]["product"] = db("products")->field("id,name,type")->withAttr("type", function ($value) {
				return config("product_type")[$value];
			})->where("gid", $groupid)->where("retired", 0)->order("order", "asc")->select()->toArray();
		}
		$configoptions = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id,a.option_name,b.name")->leftJoin("product_config_groups b", "a.gid = b.id")->select()->toArray();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "type" => config("promo_code_type"), "products" => $groups, "cycles" => config("coupon_cycle_promo"), "config_options" => $configoptions, "type_upgrade" => config("promo_code_type_upgrade")]);
	}
	/**
	 * @title 添加优惠码
	 * @description 添加优惠码
	 * @author huanghao
	 * @url         admin/add_promo_code
	 * @method      POST
	 * @time        2019-11-22
	 * @param       .name:code type:string require:1 default: other: desc:优惠码
	 * @param       .name:type type:string require:0 default:percent other: desc:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @param       .name:recurring type:int require:0 default:0 other: desc:是否循环优惠 0不是 1是
	 * @param       .name:recurfor type:int require:0 default:0 other: desc:循环优惠重复执行次数
	 * @param       .name:value type:float require:0 default:0 other: desc:价值
	 * @param       .name:appliesto type:array require:0 default: other: desc:适用的产品id
	 * @param       .name:requires type:array require:0 default: other: desc:需要的产品id
	 * @param       .name:requires_exist type:int require:0 default:0 other: desc:也可以用于账户中现有的产品
	 * @param       .name:cycles type:array require:0 default: other: desc:结算周期
	 * @param       .name:start_time type:date require:0 default: other: desc:开始日期
	 * @param       .name:expiration_time type:date require:0 default: other: desc:失效日期
	 * @param       .name:max_times type:int require:0 default: other: desc:最大使用次数
	 * @param       .name:lifelong type:int require:0 default: other: desc:终身优惠
	 * @param       .name:one_time type:int require:0 default: other: desc:一次性
	 * @param       .name:only_new_client type:int require:0 default: other: desc:仅适用于新用户
	 * @param       .name:only_old_client type:int require:0 default: other: desc:仅用于老客户
	 * @param       .name:once_per_client type:int require:0 default: other: desc:每个用户只能使用一次
	 * @param       .name:upgrades type:int require:0 default: other: desc:启用产品升级优惠（1启用，0禁用）
	 * @param       .name:upgrade_type type:string require:0 default: other: desc:product产品,option可配置选项
	 * @param       .name:upgrade_value type:float require:0 default: other: desc:升级优惠值
	 * @param       .name:upgrade_value_type type:string require:0 default:percent other: desc:percent百分比,fixed固定金额
	 * @param       .name:upgrade_options type:array require:0 default: other: desc:升级配置选项id
	 * @param       .name:notes type:string require:0 default: other: desc:管理员备注
	 * @param       .name:is_discount type:string require:0 default: other: desc:那么下单时享有客户折扣的同时，也可使用优惠码
	 */
	public function add()
	{
		return app(PromotionCodeWriter::class)->create($this->request->param());
	}
	/**
	 * @title 编辑优惠码页面
	 * @description 接口说明:编辑优惠码页面
	 * @author wyh
	 * @url admin/save_promo_code/page
	 * @method GET
	 * @param  .name:id type:int require:1 default: other: desc:优惠码id
	 * @return type:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @return products:产品列表@
	 * @products  pid:产品ID
	 * @products  gname: 产品组名称
	 * @products  pname: 产品名称
	 * @return cycles:结算周期
	 * @return config_options:可配置选项@
	 * @config_options id:可配置选ID
	 * @config_options option_name:可配置项名称
	 * @config_options name:可配置选项组名称
	 **/
	public function savePage()
	{
		$params = $this->request->param();
		$id = isset($params["id"]) ? intval($params["id"]) : "";
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$promo_code = \App\Support\ThinkDbBridge::name("promo_code")->where("id", $id)->find();
		if (!empty($promo_code["cycles"])) {
			$promo_code["cycles"] = explode(",", $promo_code["cycles"]);
		}
		$fun = function ($value) {
			return intval($value);
		};
		if (!empty($promo_code["appliesto"])) {
			$promo_code["appliesto"] = array_map($fun, explode(",", $promo_code["appliesto"]));
		} else {
			$promo_code["appliesto"] = [];
		}
		if (!empty($promo_code["requires"])) {
			$promo_code["requires"] = array_map($fun, explode(",", $promo_code["requires"]));
		} else {
			$promo_code["requires"] = [];
		}
		$promo_code["upgrade_type"] = "";
		$promo_code["upgrade_value"] = 0.0;
		$promo_code["upgrade_value_type"] = "percent";
		$promo_code["upgrade_options"] = [];
		if (!empty($promo_code["upgrades"])) {
			if (!empty($promo_code["upgrade_config"])) {
				$upgrade_config = @unserialize($promo_code["upgrade_config"], ["allowed_classes" => false]);
				if (is_array($upgrade_config)) {
					foreach (["upgrade_type", "upgrade_value", "upgrade_value_type", "upgrade_options"] as $field) {
						$promo_code[$field] = $upgrade_config[$field] ?? $promo_code[$field];
					}
				}
			}
		}
		unset($promo_code["upgrade_config"]);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "promo_code" => $promo_code, "type" => config("promo_code_type"), "cycles" => config("coupon_cycle_promo"), "type_upgrade" => config("promo_code_type_upgrade")]);
	}
	/**
	 * @title 编辑优惠码
	 * @description 编辑优惠码
	 * @author huanghao
	 * @url         admin/save_promo_code
	 * @method      POST
	 * @time        2019-11-22
	 * @param       .name:id type:int require:1 default: other: desc:优惠码id
	 * @param       .name:code type:string require:1 default: other: desc:优惠码
	 * @param       .name:type type:string require:0 default: other: desc:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @param       .name:recurring type:int require:0 default: other: desc:是否循环优惠 0不是 1是
	 * @param       .name:recurfor type:int require:0 default: other: desc:循环优惠重复执行次数
	 * @param       .name:value type:float require:0 default: other: desc:价值
	 * @param       .name:appliesto type:array require:0 default: other: desc:适用的产品id
	 * @param       .name:requires type:array require:0 default: other: desc:需要的产品id
	 * @param       .name:requires_exist type:int require:0 default: other: desc:也可以用于账户中现有的产品
	 * @param       .name:cycles type:array require:0 default: other: desc:结算周期
	 * @param       .name:start_time type:date require:0 default: other: desc:开始日期
	 * @param       .name:expiration_time type:date require:0 default: other: desc:失效日期
	 * @param       .name:max_times type:int require:0 default: other: desc:最大使用次数
	 * @param       .name:lifelong type:int require:0 default: other: desc:终身优惠
	 * @param       .name:one_time type:int require:0 default: other: desc:一次性
	 * @param       .name:only_new_client type:int require:0 default: other: desc:仅适用于新用户
	 * @param       .name:only_old_client type:int require:0 default: other: desc:仅用于老客户
	 * @param       .name:once_per_client type:int require:0 default: other: desc:每个用户只能使用一次
	 * @param       .name:upgrades type:int require:0 default: other: desc:启用产品升级优惠
	 * @param       .name:upgrade_type type:string require:0 default: other: desc:product产品,option可配置选项
	 * @param       .name:upgrade_value type:float require:0 default: other: desc:升级优惠值
	 * @param       .name:upgrade_value_type type:string require:0 default: other: desc:percent百分比,fixed固定金额
	 * @param       .name:upgrade_options type:array require:0 default: other: desc:升级配置选项id
	 * @param       .name:notes type:string require:0 default: other: desc:管理员备注
	 * @param       .name:is_discount type:string require:0 default: other: desc:那么下单时享有客户折扣的同时，也可使用优惠码
	 */
	public function save()
	{
		return app(PromotionCodeWriter::class)->update(input("post."));
	}
	/**
	 * @title 删除优惠码
	 * @description 删除优惠码
	 * @author huanghao
	 * @url         admin/delete_promo_code
	 * @method      POST
	 * @time        2019-11-22
	 * @param       .name:id type:int require:1 default: other: desc:优惠码id
	 */
	public function delete()
	{
		$id = intval(input("post.id"));
		$exist = \App\Support\ThinkDbBridge::name("promo_code")->field("id,code")->where("id", $id)->find();
		if (empty($exist)) {
			$result["status"] = 200;
			$result["msg"] = lang("PROMO_CODE_ALLREADY_DELETE");
			return jsonrule($result);
		}
		\App\Support\ThinkDbBridge::name("promo_code")->where("id", $id)->delete();
		active_log(lang("PROMO_CODE_DELETE_SUCCESS", [$exist["code"], $exist["id"]]));
		$result["status"] = 200;
		$result["msg"] = lang("DELETE SUCCESS");
		return jsonrule($result);
	}
	/**
	 * @title 优惠码立即过期
	 * @description 优惠码立即过期
	 * @author huanghao
	 * @url         admin/expired_promo_code
	 * @method      POST
	 * @time        2019-11-22
	 * @param       .name:id type:int require:1 default: other: desc:优惠码id
	 */
	public function expireImmediately()
	{
		$id = intval(input("post.id"));
		$exist = \App\Support\ThinkDbBridge::name("promo_code")->field("id,expiration_time,code")->where("id", $id)->find();
		if (empty($exist)) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		if ($exist["expiration_time"] > 0 && $exist["expiration_time"] < time()) {
			$result["status"] = 200;
			$result["msg"] = lang("PROMO_CODE_HAS_EXPIRED");
			return jsonrule($result);
		}
		\App\Support\ThinkDbBridge::name("promo_code")->where("id", $id)->update(["expiration_time" => strtotime("-1 day")]);
		active_log(lang("PROMO_CODE_EXPIRED_IMMEDIATELY", [$exist["code"], $exist["id"]]));
		$result["status"] = 200;
		$result["msg"] = lang("SUCCESS MESSAGE");
		return jsonrule($result);
	}
	/**
	 * @title 获取优惠码列表
	 * @description 获取优惠码列表:数据量少，返回所有数据，前端分页
	 * @author huanghao
	 * @url         admin/list_promo_code
	 * @method      GET
	 * @time        2019-11-22
	 * @param       .name:type type:string require:0 default:active other: desc:all全部,expired过期,active未过期
	 * @return      .id:优惠码id
	 * @return      .code:优惠码
	 * @return      .type:优惠码类型,percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @return      .recurring:循环优惠 0否 1是
	 * @return      .max_times:最多使用次数 0无限制
	 * @return      .used:已使用次数
	 * @return      .start_time:开始时间
	 * @return      .expiration_time:失效时间
	 */
	public function getList(?\think\Request $request = null)
	{
		$type = ($request ?? $this->request)->get("type");
		$db = \App\Support\ThinkDbBridge::name("promo_code")->field("id,code,type,value,recurring,max_times,used,start_time,expiration_time,promotion_scope");
		$now = time();
		if ($type == "all") {
		} elseif ($type == "expired") {
			$db = $db->whereRaw("(expiration_time>0 AND expiration_time<?) OR (max_times>0 && used>=max_times)", [$now]);
		} else {
			$db = $db->whereRaw("(expiration_time=0 OR expiration_time>?) AND (max_times=0 || used<max_times)", [$now]);
		}
		$data = $db->order("id", "DESC")->select()->toArray();
		foreach ($data as $k => $v) {
			$data[$k]["start_time"] = $v["start_time"] == 0 ? "-" : date("Y-m-d H:i:s", $v["start_time"]);
			$data[$k]["expiration_time"] = $v["expiration_time"] == 0 ? "-" : date("Y-m-d H:i:s", $v["expiration_time"]);
		}
		$result["status"] = 200;
		$result["data"] = $data;
		$result["msg"] = lang("SUCCESS MESSAGE");
		return jsonrule($result);
	}
	/**
	 * @title 自动生成优惠码
	 * @description 自动生成优惠码
	 * @author wyh
	 * @url         admin/auto_promo_code
	 * @method      GET
	 * @time        2020-04-08
	 * @return      rand:优惠码
	 */
	public function autoPromoCode()
	{
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "rand" => randStr()]);
	}

	/**
	 * @title 优惠码详情
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function getDetail()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（优惠码详情）"]);
	}

}
