<?php

namespace App\Services\Clients\Home;

use App\Support\ContactPermissions;

final class AffiliateHistory
{

	public function affpage(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$id = $request->uid;
		$userinfo = db("clients")->field("activation")->where("id", $id)->find();
		return json(["status" => 200, "aff" => $userinfo["activation"], "msg" => lang("SUCCESS MESSAGE")]);
	}

	public function affindex(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$id = $request->uid;
		$data = \App\Support\ThinkDbBridge::name("affiliates")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("a.*,cu.suffix,cu.prefix")->where("uid", $id)->find();
		$affiliate_withdraw = configuration("affiliate_withdraw") ?: 0;
		if (!$data) {
			return jsons(["status" => 200, "data" => [], "datarr" => [], "is_withdraw" => false,
				"affiliate_withdraw" => $affiliate_withdraw, "msg" => lang("SUCCESS MESSAGE")]);
		}
		if (empty($data["url_identy"])) {
			$code = getRandch(8);
			\App\Support\ThinkDbBridge::name("affiliates")->where("id", $data["id"])->update(["url_identy" => $code]);
			$data["url_identy"] = $code;
		}
		$affiliate_url = $request->domain() . "/aff/";
		$data["url"] = $affiliate_url . $data["url_identy"];
		$flag = true;
		if ($data["balance"] < $affiliate_withdraw) {
			$flag = false;
		}
		$aus = \App\Support\ThinkDbBridge::name("affiliates_user_setting")->where("uid", $id)->find() ?? [];
		$data1 = [];
		if (($aus["affiliate_enabled"] ?? 0) == 1) {
			$affiliate_type = $aus["affiliate_type"];
			if ($affiliate_type == 1) {
				$data1[] = ["affiliate_name" => "推介收益", "affiliate_des" => "推介的用户注册购买产品后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", $aus["affiliate_bates"])];
			} else {
				$data1[] = ["affiliate_name" => "推介收益", "affiliate_des" => "推介的用户注册购买产品后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => $aus["affiliate_bates"] . "%"];
			}
		} else {
			$data["affiliate_enabled"] = configuration("affiliate_enabled");
			if ($data["affiliate_enabled"]) {
				$affiliate_type = configuration("affiliate_type");
				if ($affiliate_type == 1) {
					$data1[] = ["affiliate_name" => "推介收益", "affiliate_des" => "推介的用户注册购买产品后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", configuration("affiliate_bates"))];
				} else {
					$data1[] = ["affiliate_name" => "推介收益", "affiliate_des" => "推介的用户注册购买产品后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => configuration("affiliate_bates") . "%"];
				}
			}
		}
		if (($aus["affiliate_is_renew"] ?? 0) == 1) {
			$affiliate_type = $aus["affiliate_renew_type"];
			if ($affiliate_type == 1) {
				$data1[] = ["affiliate_name" => "续费收益", "affiliate_des" => "推介的用户产品续费后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", $aus["affiliate_renew"])];
			} else {
				$data1[] = ["affiliate_name" => "续费收益", "affiliate_des" => "推介的用户产品续费后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => $aus["affiliate_renew"] . "%"];
			}
		} else {
			$data["affiliate_is_renew"] = configuration("affiliate_is_renew");
			if ($data["affiliate_is_renew"]) {
				$affiliate_type = configuration("affiliate_renew_type");
				if ($affiliate_type == 1) {
					$data1[] = ["affiliate_name" => "续费收益", "affiliate_des" => "推介的用户产品续费后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", configuration("affiliate_renew"))];
				} else {
					$data1[] = ["affiliate_name" => "续费收益", "affiliate_des" => "推介的用户产品续费后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => configuration("affiliate_renew") . "%"];
				}
			}
		}
		if (($aus["affiliate_is_reorder"] ?? 0) == 1) {
			$affiliate_type = $aus["affiliate_reorder_type"];
			if ($affiliate_type == 1) {
				$data1[] = ["affiliate_name" => "二次购买", "affiliate_des" => "推介的用户二次购买产品后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", $aus["affiliate_reorder"])];
			} else {
				$data1[] = ["affiliate_name" => "二次购买", "affiliate_des" => "推介的用户二次购买产品后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => $aus["affiliate_reorder"] . "%"];
			}
		} else {
			$data["affiliate_is_reorder"] = configuration("affiliate_is_reorder");
			if ($data["affiliate_is_reorder"]) {
				$affiliate_type = configuration("affiliate_reorder_type");
				if ($affiliate_type == 1) {
					$data1[] = ["affiliate_name" => "二次购买", "affiliate_des" => "推介的用户二次购买产品后返佣金额", "affiliate_type" => "固定金额", "affiliate_bates" => $data["prefix"] . sprintf("%.2f", configuration("affiliate_reorder"))];
				} else {
					$data1[] = ["affiliate_name" => "二次购买", "affiliate_des" => "推介的用户二次购买产品后返佣金额", "affiliate_type" => "百分比", "affiliate_bates" => configuration("affiliate_reorder") . "%"];
				}
			}
		}
		return jsons(["status" => 200, "data" => $data, "datarr" => $data1, "is_withdraw" => $flag, "affiliate_withdraw" => $affiliate_withdraw, "msg" => lang("SUCCESS MESSAGE")]);
	}

	public function withdrawrecord(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$page = $request->param("page") ?? config("page");
		$limit = $request->param("limit") ?? config("limit");
		$order = $request->param("order") ?? "a.id";
		$sort = $request->param("sort") ?? "desc";
		$param = $request->param();
		$id = $request->uid;
		$query = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")
			->leftJoin("user u", "a.admin_id=u.id")->join("clients c", "c.id=a.uid")
			->leftJoin("currencies cu", "cu.id = c.currency")->where("a.uid", $id)
			->where(function (\think\db\Query $query) use ($param) {
				if (!empty($param["keywords"])) {
					$search_desc = $param["keywords"];
					$query->whereOr("a.num", "like", "%{$search_desc}%");
					$query->whereOr("u.user_nickname", "like", "%{$search_desc}%");
					$query->whereOr("a.reason", "like", "%{$search_desc}%");
				}
				if (!empty($param["type"])) {
					$query->whereOr("a.type", $param["type"]);
				}
				if (!empty($param["status"])) {
					$query->whereOr("a.status", $param["status"]);
				}
			});
		$searchTime = filter_var($param["search_time"] ?? $param["time"] ?? null, FILTER_VALIDATE_INT);
		if ($searchTime !== false && $searchTime > 0) {
			$startTime = strtotime(date("Y-m-d", $searchTime));
			$query->where("a.create_time", ">=", $startTime)
				->where("a.create_time", "<", strtotime("+1 day", $startTime));
		}
		$total = $query->count();
		$rows = $query->field("a.*,u.user_nickname,cu.suffix")
			->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		return jsons(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => $total]);
	}

	public function affbuyrecord(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$page = $request->param("page") ?? config("page");
		$limit = $request->param("limit") ?? config("limit");
		$order = $request->param("order") ?? "i.id";
		$sort = $request->param("sort") ?? "desc";
		if (!!$request->param("order")) {
			$order = "i." . $request->param("order");
		} else {
			$order = "i.id";
		}
		$param = $request->param();
		$id = $request->uid;
		$uids = getids($id);
		$ladder = getLadder($id, $uids);
		$this->updateCommission($id, $uids, $ladder);
		$total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->where(function (\think\db\Query $q) use($search_desc) {
					$q->where("c.username", "like", "%{$search_desc}%")->whereOr("i.subtotal", "like", "%{$search_desc}%")->whereOr("i.create_time", "like", "%{$search_desc}%");
				});
			}
			if (!empty($param["type"])) {
				$query->where("i.type", $param["type"]);
			}
		})->order($order, $sort)->select()->toArray();
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->where(function (\think\db\Query $q) use($search_desc) {
					$q->where("c.username", "like", "%{$search_desc}%")->whereOr("i.subtotal", "like", "%{$search_desc}%")->whereOr("i.create_time", "like", "%{$search_desc}%");
				});
			}
			if (!empty($param["type"])) {
				$query->where("i.type", $param["type"]);
			}
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$calculated = dealCommissionaff(array_merge($total, $rows), $ladder, $id);
		$rows = $this->formatCommission(array_splice($calculated, count($total)));
		$total = $this->formatCommission($calculated);
		$rows = array_values($rows);
		return jsons(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => count($total)]);
	}

	public function getCommission($rows, $ladder, $id)
	{
		return $this->formatCommission(dealCommissionaff($rows, $ladder, $id));
	}

	private function formatCommission($rows)
	{
		$delay = (int) configuration("affiliate_delay_commission") * 86400;
		foreach ($rows as $k => $value) {
			$rows[$k]["aff_type"] = "推荐链接";
			$paidTime = (int) $value["paid_time"];
			$rows[$k]["paid_time"] = $paidTime > 0 ? $paidTime + $delay : 0;
			if ($rows[$k]["is_aff"] == 1) {
				$rows[$k]["commission"] = $rows[$k]["aff_commission"];
				$rows[$k]["commission_bates"] = $rows[$k]["aff_commmission_bates"];
				$rows[$k]["commission_bates_type"] = $rows[$k]["aff_commmission_bates_type"];
			}
			$rows[$k]["commission"] = round(floatval($rows[$k]["commission"]), 2);
			switch ($value["type"]) {
				case "renew":
					$rows[$k]["type"] = "续费";
					break;
				case "product":
					$rows[$k]["type"] = "新订购";
					break;
				case "product2":
					$rows[$k]["type"] = "二次订购";
					break;
				case "upgrade":
					$rows[$k]["type"] = "升降级";
					break;
				case "zjmf_flow_packet":
					$rows[$k]["type"] = "流量包订购";
					break;
				case "zjmf_reinstall_times":
					$rows[$k]["type"] = "重装次数";
					break;
			}
		}
		foreach ($rows as $k => $value) {
			if ($rows[$k]["commission_bates"] == "0.00" || $rows[$k]["commission_bates"] == "") {
				unset($rows[$k]);
			}
		}
		return $rows;
	}

	public function updateCommission($id, $uids, $ladder)
	{
		app(\App\Services\Logic\AffiliateCommissionSettlement::class)->confirmForAffiliate((int) $id);
	}

	public function useraffilist(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'affiliates');
		$page = $request->param("page") ?? config("page");
		$limit = $request->param("limit") ?? config("limit");
		$order = $request->param("order") ?? "a.id";
		$sort = $request->param("sort") ?? "desc";
		if (!!$request->param("order")) {
			$order = "c." . $request->param("order");
		} else {
			$order = "a.id";
		}
		$uid = $request->uid;
		$params = $request->param();
		$data = \App\Support\ThinkDbBridge::name("affiliates")->field("id")->where("uid", $uid)->find();
		$rows = \App\Support\ThinkDbBridge::name("affiliates_user")->alias("a")->join("clients c", "a.uid=c.id")->field("c.id,c.create_time,c.username,c.companyname,c.lastlogin,c.email,c.phonenumber")->where("a.affid", $data["id"])->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["username"])) {
				$search_desc = $params["username"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates_user")->alias("a")->join("clients c", "a.uid=c.id")->where("a.affid", $data["id"])->where(function (\think\db\Query $query) use($params) {
			if (!empty($params["username"])) {
				$search_desc = $params["username"];
				$query->where("c.username", "like", "%{$search_desc}%");
			}
		})->count();
		$data = ["rows" => $rows, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
