<?php

namespace App\Services\Admin;

use App\Support\ThinkDbBridge;

final class SalesRevenue
{
	public static function total($time, $uid)
	{
		$paidTime = self::paidTimeFilters($time === "month" ? "this_month" : $time, "paid_time");
		$paidInvoices = static fn () => ThinkDbBridge::name("invoices")->alias("i")
			->join("clients c", "i.uid=c.id")->where("i.status", "Paid")->where($paidTime)
			->where("i.delete_time", 0)->where("c.sale_id", $uid)
			->whereRaw("(i.use_credit_limit = 0 OR (i.use_credit_limit = 1 AND i.invoice_id > 0))");

		$items = $paidInvoices()->join("invoice_items ii", "ii.invoice_id=i.id")
			->join("host h", "h.id=ii.rel_id")->field("ii.amount")->select();
		$sum = 0;
		foreach ($items as $item) {
			$sum = bcadd($sum, $item["amount"], 2);
		}
		$refunds = $paidInvoices()->join("accounts a", "a.invoice_id=i.id")
			->fieldRaw("sum(a.amount_out) as amount_out")->where("a.refund", ">", 0)
			->group("i.id")->select();
		foreach ($refunds as $refund) {
			$sum = bcsub($sum, $refund["amount_out"], 2);
		}
		return floatval($sum);
	}
	public static function paidTimeFilters($time, $str = "paid_time", $start_time = "")
	{
		if (is_array($start_time) && isset($start_time[0], $start_time[1])) {
			$start_time[0] = intval($start_time[0]) / 1000;
			$start_time[1] = intval($start_time[1]) / 1000;
		}
		if ($time == "last_month") {
			$lastmonth_end = \think\helper\Time::lastMonth();
			$wheres[] = ["i." . $str, ">=", $lastmonth_end[0]];
			$wheres[] = ["i." . $str, "<", $lastmonth_end[1]];
		} elseif ($time == "this_month") {
			$wheres[] = ["i." . $str, ">=", strtotime(date("Y-m-01", time()))];
			$wheres[] = ["i." . $str, "<", strtotime(date("Y-m", time()) . "+1 month")];
		} elseif ($time == "last_three_month") {
			$wheres[] = ["i." . $str, ">=", strtotime(date("Y-m-01", strtotime("-0 year -2 month -0 day")))];
			$wheres[] = ["i." . $str, "<", time()];
		} elseif ($time == "last_six_month") {
			$wheres[] = ["i." . $str, ">=", strtotime(date("Y-m-01", strtotime("-0 year -5 month -0 day")))];
			$wheres[] = ["i." . $str, "<", strtotime(date("Y-m-01", strtotime("-0 year -2 month -0 day")))];
		} elseif ($time == "diy_time") {
			$wheres[] = ["i." . $str, ">=", $start_time[0]];
			$wheres[] = ["i." . $str, "<", $start_time[1]];
		} elseif ($time == "last_diy_time") {
			$time = $start_time[1] - $start_time[0];
			$wheres[] = ["i." . $str, ">=", $start_time[0] - $time];
			$wheres[] = ["i." . $str, "<", $start_time[0]];
		} elseif ($time == "allmonth") {
			$wheres[] = ["i." . $str, ">=", strtotime($start_time)];
			$wheres[] = ["i." . $str, "<", strtotime($start_time . "+1 month")];
		} elseif ($time == "alltime") {
			$wheres[] = [];
		} elseif ($time == "today") {
			$wheres[] = ["i." . $str, ">=", strtotime(date("Y-m-d", time()))];
			$wheres[] = ["i." . $str, "<", strtotime(date("Y-m-d", time()) . "+1 day")];
		} elseif ($time == "week") {
			$wheres[] = ["i." . $str, ">=", strtotime(date("Y-m-d", strtotime("this week Monday", time())))];
			$wheres[] = ["i." . $str, "<", strtotime(date("Y-m-d", strtotime("this week Sunday", time())))];
		} else {
			$wheres[] = ["i." . $str, ">=", strtotime($time)];
			$wheres[] = ["i." . $str, "<", strtotime($time . "+1 day")];
		}
		return $wheres;
	}
}
