<?php

namespace App\Services\Clients\Home;

use App\Services\Content\PublicArticles;
use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;
use App\Support\ThinkDbBridge;

final class ClientDashboard
{

	public function read(\think\Request $request)
	{
		$auth = $request->laravelRequest();
		ContactPermissions::require($auth, ...ContactPermissions::DASHBOARD);
		$uid = (int) $request->uid;
		$data = ["client" => [], "host_nav" => [], "allow_recharge" => 0];
		if (ContactPermissions::allows($auth, 'profile')) {
			$data["client"] = ClientRequestRecord::project($uid, "username,phonenumber,marketing_emails_opt_in") ?? [];
		}
		if (ContactPermissions::allows($auth, 'tickets')) {
			$data["ticket_count"] = ThinkDbBridge::name("ticket")->where("uid", $uid)->where("status", ["<>", 1], ["<>", 4])->count();
		}
		if (ContactPermissions::allows($auth, 'invoices')) {
			$suffix = getUserCurrency($uid)["suffix"];
			$data["client"]["credit"] = ClientRequestRecord::read($uid)["credit"] . $suffix;
			$data["order_count"] = ThinkDbBridge::name("invoices")->where("uid", $uid)->where("delete_time", 0)
				->where("is_delete", 0)->where("status", "Unpaid")->where("type", "<>", "recharge")->where("type", "<>", "renew")->count();
			$start = strtotime(date("Y-m-01"));
			$end = strtotime("+1 month -1 seconds", $start);
			$inTotal = ThinkDbBridge::name("accounts")->whereBetweenTime("create_time", $start, $end)->where("uid", $uid)->sum("amount_in");
			$data["intotal"] = number_format(round($inTotal, 2), 2) . $suffix;
			$unpaid = ThinkDbBridge::name("invoices")->where("status", "Unpaid")->where("uid", $uid)->where("delete_time", 0)
				->where("is_delete", 0)->where("type", "<>", "recharge")->whereBetweenTime("create_time", $start, $end)->sum("total");
			$data["invoice_unpaid"] = bcsub($unpaid, 0, 2) . $suffix;
			$data["allow_recharge"] = (int) (bool) configuration("addfunds_enabled");
		}
		if (ContactPermissions::allows($auth, 'products')) {
			$data["host"] = ThinkDbBridge::name("host")->where("domainstatus", "<>", "Cancelled")->where("uid", $uid)->count();
			$data["host_nav"] = $this->hostNavigation($uid);
		}
		$data["news"] = PublicArticles::query(1)->join('news_type as nt', 'nt.id', '=', 'm.parent_id')
			->where('nt.parent_id', 1)->orderByDesc('m.push_time')->limit(10)->get(['nt.*', 'm.*'])
			->map(static fn ($row) => (array) $row)->all();
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	private function hostNavigation(int $uid): array
	{
		$datan = [];
		$pid = ThinkDbBridge::name("host")->where("uid", $uid)->whereIn("domainstatus", ["Active", "Verifiy_Active", "Issue_Active"])->column("productid");
		$p_nav = (new \app\common\logic\Menu())->getOneNavs("client", null);
		if ($pid) {
			foreach ($p_nav as $key => $val) {
				if ($val["nav_type"] == 2) {
					$relid = explode(",", $val["relid"]);
					$count = array_filter($pid, function ($v) use($relid) {
						return in_array($v, $relid);
					});
					if (count($count) == 0) {
						continue;
					}
					if ($val["lang"]) {
						$_lang = json_decode($val["lang"], true);
						$lang = get_lang("all");
						$language = load_lang($lang);
						$val["name"] = $_lang[$language] ?? $val["name"];
					}
					$datan[] = ["groupname" => $val["name"], "id" => $val["id"], "count" => count($count), "type" => ""];
				}
			}
		}
		return $datan;
	}
}
