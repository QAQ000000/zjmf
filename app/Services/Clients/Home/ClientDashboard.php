<?php

namespace App\Services\Clients\Home;

use App\Services\Content\PublicArticles;
use App\Support\ClientRequestRecord;

final class ClientDashboard
{

	public function read(\think\Request $request)
	{
		$uid = $request->uid;
		$data = [];
		$client_currency = getUserCurrency($uid);
		$suffix = $client_currency["suffix"];
		$client = ClientRequestRecord::project((int) $uid, "username,phonenumber,credit,marketing_emails_opt_in");
		$client["credit"] = $client["credit"] . $suffix;
		$data["client"] = $client;
		$ticket_count = \App\Support\ThinkDbBridge::name("ticket")->where("uid", $uid)->where("status", ["<>", 1], ["<>", 4])->count();
		$data["ticket_count"] = $ticket_count;
		$order_count = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("delete_time", 0)->where("is_delete", 0)->where("status", "Unpaid")->where("type", "<>", "recharge")->where("type", "<>", "renew")->count();
		$data["order_count"] = $order_count;
		$data["host"] = \App\Support\ThinkDbBridge::name("host")->where("domainstatus", "<>", "Cancelled")->where("uid", $uid)->count();
		$this_month_start = strtotime(date("Y-m-01"));
		$this_month_end = strtotime("+1 month -1 seconds", $this_month_start);
		$inTotal = \App\Support\ThinkDbBridge::name("accounts")->whereBetweenTime("create_time", $this_month_start, $this_month_end)->where("uid", $uid)->sum("amount_in");
		$data["intotal"] = number_format(round($inTotal, 2), 2) . $suffix;
		$invoices_unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Unpaid")->where("uid", $uid)->where("delete_time", 0)->where("is_delete", 0)->where("type", "<>", "recharge")->whereBetweenTime("create_time", $this_month_start, $this_month_end)->sum("total");
		$data["invoice_unpaid"] = bcsub($invoices_unpaid, 0, 2) . $suffix;
		if (!!configuration("addfunds_enabled")) {
			$data["allow_recharge"] = 1;
		} else {
			$data["allow_recharge"] = 0;
		}
		$datan = [];
		$pid = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->whereIn("domainstatus", ["Active", "Verifiy_Active", "Issue_Active"])->column("productid");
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
		$data["host_nav"] = $datan;
		$data["news"] = PublicArticles::query(1)->join('news_type as nt', 'nt.id', '=', 'm.parent_id')
			->where('nt.parent_id', 1)->orderByDesc('m.push_time')->limit(10)->get(['nt.*', 'm.*'])
			->map(static fn ($row) => (array) $row)->all();
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
