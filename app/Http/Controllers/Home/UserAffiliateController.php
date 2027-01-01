<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\AffiliateHistory;
use App\Support\ContactPermissions;

/**
 * @title 前台用户
 * @description 接口说明
 */
class UserAffiliateController extends CommonController
{
	/**
	 * @title 推荐计划页面
	 * @description 接口说明:
	 * @author lgd
	 * @url /affpage
	 * @method get
	 */
	public function affpage(\think\Request $request)
	{
		return app(AffiliateHistory::class)->affpage($request);
	}
	/**
	 * @title 推荐计划激活
	 * @description 接口说明:
	 * @author lgd
	 * @url /activation
	 * @method get
	 */
	public function activation(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$id = $request->uid;
		if (configuration("affiliate_enabled") != 1) {
			return json(["status" => 400, "msg" => "未开启推介计划"]);
		}
		$userinfo = db("clients")->field("activation")->where("id", $id)->find();
		$affiliate_url = $request->domain() . "/aff/";
		if ($userinfo["activation"] == 1) {
			$aid = \App\Support\ThinkDbBridge::name("affiliates")->field("id,url_identy")->where("uid", $id)->find();
			if (empty($aid)) {
				db("clients")->where("id", $id)->update(["activation" => 0]);
				return json(["status" => 400, "msg" => "请重新激活"]);
			}
			$url = $affiliate_url . $aid["url_identy"];
			return json(["status" => 400, "url" => $url, "msg" => "你已经激活,无需再激活"]);
		} else {
			$aid = \App\Support\ThinkDbBridge::name("affiliates")->field("id")->where("uid", $id)->find();
			if (!empty($aid)) {
				db("clients")->where("id", $id)->update(["activation" => 1]);
				return json(["status" => 400, "msg" => "你已经激活,无需再激活"]);
			}
			$data = ["date" => time(), "uid" => $id, "created_time" => time()];
			$data1 = ["uid" => $id, "create_time" => time()];
			$affiliates_user_temp = \App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("affid_uid", $id)->select()->toArray();
			if (is_array($affiliates_user_temp)) {
				$data["registcount"] = count($affiliates_user_temp);
			}
			$aid = \App\Support\ThinkDbBridge::name("affiliates")->insertGetId($data);
			$res = \App\Support\ThinkDbBridge::name("affiliates_user_setting")->insertGetId($data1);
			$affiliate_bonusde_posit = configuration("affiliate_bonusde_posit");
			if (is_array($affiliates_user_temp) && count($affiliates_user_temp) > 0) {
				foreach ($affiliates_user_temp as $user_temp) {
					$affiliates_user[] = ["uid" => $user_temp["uid"], "affid" => $aid, "create_time" => time()];
				}
				if (is_array($affiliates_user_temp) && count($affiliates_user_temp) > 0) {
					$res = \App\Support\ThinkDbBridge::name("affiliates_user")->insertAll($affiliates_user);
				}
				\App\Support\ThinkDbBridge::name("affiliates_user_temp")->where("affid_uid", $id)->delete();
			}
			$code = getRandch(8);
			$aff = \App\Support\ThinkDbBridge::name("affiliates")->field("uid,balance")->where("id", $aid)->find();
			\App\Support\ThinkDbBridge::name("affiliates")->where("id", $aid)->update(["balance" => bcadd($aff["balance"], $affiliate_bonusde_posit, 2), "url_identy" => $code]);
			Db("clients")->where("id", $id)->update(["activation" => 1]);
			$clients = Db("clients")->where("id", $aff["uid"])->find();
			active_logs(sprintf($this->lang["Aff_home_activation"], $clients["id"], $clients["username"], $id), $id);
			active_logs(sprintf($this->lang["Aff_home_activation"], $clients["id"], $clients["username"], $id), $id, "", 2);
			$url = $affiliate_url . $code;
			return json(["status" => 200, "url" => $url, "msg" => "激活成功"]);
		}
	}
	/**
	 * @title 推荐计划用户激活页面
	 * @description 接口说明:
	 * @author lgd
	 * @url /affindex
	 * @method get
	 * @return data:基础数据@
	 * @data  visitors:访问数量
	 * @data  registcount:注册数量
	 * @data  url:推荐链接
	 * @data  payamount:购买数量
	 * @data  balance:可提现佣金
	 * @data  withdrawn:已提现佣金
	 * @data  withdrawn:冻结金额
	 * @data  withdrawn:已提现佣金
	 * @data  withdrawn:已提现佣金
	 */
	public function affindex(\think\Request $request)
	{
		return app(AffiliateHistory::class)->affindex($request);
	}
	/**
	 * @title 推荐计划提现
	 * @description 接口说明:
	 * @param .name:num type:float require:1 default:0 other: desc:提现金额
	 * @author lgd
	 * @url /withdraw
	 * @method post
	 */
	public function withdraw(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		if ($this->request->isPost()) {
			$id = $request->uid;
			$param = $this->request->param();
			$datas["num"] = isset($param["num"]) ? floatval($param["num"]) : 0;
			if ($datas["num"] <= 0) {
				return jsons(["status" => 400, "msg" => "无效的提现金额！"]);
			}
			$affiliate_is_authentication = configuration("affiliate_is_authentication");
			if ($affiliate_is_authentication == 1) {
				if (!checkCertify($id)) {
					return jsons(["status" => 400, "msg" => "未实名认证不能提现！"]);
				}
			}
			$affiliate_withdraw = configuration("affiliate_withdraw");
			if ($affiliate_withdraw && $datas["num"] < $affiliate_withdraw) {
				return jsons(["status" => 400, "msg" => "提现金额小于最低提现金额"]);
			}
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$data = \App\Support\ThinkDbBridge::name("affiliates")->where("uid", $id)->lock()->find();
				$balance = $data["balance"] ?? 0;
				if ($balance <= 0 || $balance < $datas["num"]) {
					\App\Support\ThinkDbBridge::rollback();
					return jsons(["status" => 400, "msg" => "可以提现余额不足"]);
				}
				$now_balance = bcsub($balance, $datas["num"], 2);
				if ($now_balance < 0) {
					\App\Support\ThinkDbBridge::rollback();
					return jsons(["status" => 400, "msg" => "可提现余额不足"]);
				}
				\App\Support\ThinkDbBridge::name("affiliates")->where("uid", $id)->update(["balance" => $now_balance, "withdraw_ing" => bcadd($data["withdraw_ing"], $datas["num"], 2), "updated_time" => time()]);
				$res = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->insertGetId(["uid" => $id, "create_time" => time(), "type" => 0, "num" => $datas["num"], "status" => 1]);
				if ($res) {
					active_logs(sprintf($this->lang["Aff_home_withdraw"], $id, $datas["num"], $res), $id);
					active_logs(sprintf($this->lang["Aff_home_withdraw"], $id, $datas["num"], $res), $id, "", 2);
					\App\Support\ThinkDbBridge::commit();
					return jsons(["status" => 200, "msg" => "提现成功,等待后台管理员审核"]);
				} else {
					\App\Support\ThinkDbBridge::rollback();
					return jsons(["status" => 400, "msg" => "提现失败"]);
				}
			} catch (\Throwable $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsons(["status" => 400, "msg" => $e->getMessage()]);
			}
		}
	}
	/**
	 * @title 推荐计划提现记录
	 * @description 接口说明:
	 * @author lgd
	 * @url /withdrawrecord
	 * @method get
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param name:keywords type:int  require:0  default: other: desc:关键字
	 * @param name:type type:int  require:0  default: other: desc:类型
	 * @param name:status type:int  require:0  default: other: desc:状态
	 * @param name:search_time type:int  require:0  default: other: desc:时间
	 * @return data:基础数据@
	 * @data  num:金额
	 * @data  type:1余额2仅记录3流水支持
	 * @data  user_nickname:操作人
	 * @data  status:1待审核2审核通过3拒绝
	 * @data  reason:拒绝原因
	 * @data  create_time:时间
	 */
	public function withdrawrecord(\think\Request $request)
	{
		return app(AffiliateHistory::class)->withdrawrecord($request);
	}
	/**
	 * @title 推荐计划购买记录
	 * @description 接口说明:购买记录
	 * @author lgd
	 * @url /affbuyrecord
	 * @method post
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param name:keywords type:int  require:0  default: other: desc:关键字
	 * @param name:status type:int  require:0  default: other: desc:状态
	 * @return data:基础数据@
	 * @data  create_time:购买时间
	 * @data  subtotal:订购金额
	 * @data  aff_type:方式
	 * @data  type:类型
	 * @data  commission:佣金
	 * @data  commission_bates:佣金比例
	 * @data  commission_bates_type:佣金比例类型1固定2比例
	 * @data  paid_time:确认时间
	 */
	public function affbuyrecord(\think\Request $request)
	{
		return app(AffiliateHistory::class)->affbuyrecord($request);
	}
	public function getCommission($rows, $ladder, $id)
	{
		return app(AffiliateHistory::class)->getCommission($rows, $ladder, $id);
	}
	public function updateCommission($id, $uids, $ladder)
	{
		return app(AffiliateHistory::class)->updateCommission($id, $uids, $ladder);
	}
	/**
	 * @title 客户注册列表
	 * @description 接口说明:
	 * @author lgd
	 * @url /useraffi_list
	 * @method get
	 * @param .name:username type:string require:0  other: desc:用户名
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return data:用户推介数据@
	 * @data id:用户id
	 * @data create_time:创建时间
	 * @data username:用户名
	 * @data companyname:公司名
	 * @data lastlogin:登录时间
	 * @return total:总条数@
	 */
	public function useraffilist()
	{
		return app(AffiliateHistory::class)->useraffilist($this->request);
	}
}
