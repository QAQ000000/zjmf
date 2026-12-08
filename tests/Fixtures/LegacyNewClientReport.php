<?php

namespace Tests\Fixtures;

/** Frozen new-client report from 626ccd1; parity oracle only. */
final class LegacyNewClientReport extends \App\Http\Controllers\Admin\ReportsController
{
	public function getNewClientStatistics()
	{
		$params = $data = $this->request->param();
		$year = isset($params["year"]) && $params["year"] ? $params["year"] : date("Y");
		$month = isset($params["month"]) && $params["month"] ? $params["month"] : date("m");
		$client_data = [];
		$new_client_years_group = $this->getNewClientYearsGroup();
		$month_day = date("t", strtotime($year . "-" . $month . "-01"));
		for ($i = 1; $i <= $month_day; $i++) {
			$start_time = strtotime($year . "-" . $month . "-" . $i);
			$end_time = strtotime($year . "-" . $month . "-" . $i . " 23:59:59");
			$client_lists = \App\Support\ThinkDbBridge::name("clients")->where("create_time", "between", [$start_time, $end_time])->where("status", 1)->field("id,username")->select()->toArray();
			$day_data["day_string"] = $month . "月" . $i . "日";
			$day_data["new_clients_count"] = count($client_lists);
			$day_data["new_order_count"] = $this->getClientNewOrderNum($start_time, $end_time, 0);
			$day_data["complete_order_count"] = $this->getClientNewOrderNum($start_time, $end_time, 1);
			$day_data["new_ticket_count"] = $this->getNewTicketNum($start_time, $end_time);
			$day_data["reply_ticket_count"] = $this->getReplyTicketNum($start_time, $end_time);
			$day_data["cancel_requests_count"] = $this->getCanceRequestslNum($start_time, $end_time);
			$client_data[] = $day_data;
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["client_data" => $client_data, "new_client_years_group" => $new_client_years_group]]);
	}

	private function getNewClientYearsGroup()
	{
		$year = \App\Support\ThinkDbBridge::name("clients")->where("status", 1)->order("create_time asc")->fieldRaw("FROM_UNIXTIME(create_time,'%Y') as year")->value('year');
		$years_arr = [];
		$now_year = date("Y");
		if (!$year) {
			$temp["label"] = $now_year . "年";
			$temp["value"] = $now_year;
			$years_arr[] = $temp;
		} else {
			for ($i = $year; $i <= $now_year; $i++) {
				$temp["label"] = $i . "年";
				$temp["value"] = $i;
				$years_arr[] = $temp;
			}
		}
		return $years_arr;
	}

	private function getClientNewOrderNum($start_time = "", $end_time = "", $paid = 0)
	{
		if (!$paid) {
			$num = \App\Support\ThinkDbBridge::name("orders")->where("delete_time", 0)->whereBetweenTime("create_time", $start_time, $end_time)->count();
		} else {
			$num = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("invoices nv", "o.invoiceid = nv.id")->where("o.delete_time", 0)->where("nv.status", "Active")->whereBetweenTime("o.create_time", $start_time, $end_time)->count();
		}
		return $num;
	}

	private function getNewTicketNum($start_time = "", $end_time = "")
	{
		$num = \App\Support\ThinkDbBridge::name("ticket")->whereBetweenTime("create_time", $start_time, $end_time)->count();
		return $num;
	}

	private function getReplyTicketNum($start_time = "", $end_time = "")
	{
		$num = \App\Support\ThinkDbBridge::name("ticket")->whereBetweenTime("create_time", $start_time, $end_time)->where("status", "<>", 1)->distinct("id")->count();
		return $num;
	}

	private function getCanceRequestslNum($start_time = "", $end_time = "")
	{
		$num = \App\Support\ThinkDbBridge::name("cancel_requests")->whereBetweenTime("create_time", $start_time, $end_time)->count();
		return $num;
	}
}
