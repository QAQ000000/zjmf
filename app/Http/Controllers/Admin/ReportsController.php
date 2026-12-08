<?php

namespace App\Http\Controllers\Admin;

/**
 * @title 后台统计报表模块
 * @description 年度收入统计、新客户、 收入排名、产品收入
 */
class ReportsController extends AdminBaseController
{
	/**
	 * @title 年度收入统计
	 * @description 接口说明:按月统计，每一个月的收入、支出、剩余，按照时间倒序
	 * @author zhoufei
	 * @url /admin/year_reports
	 * @method GET
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @return  month_data:月份统计数据列表@
	 * @month_data  month:月份值
	 * @month_data  income:收入
	 * @month_data  expenses:支出d
	 * @month_data  last:剩余
	 *
	 * @return  all:全年统计数据@
	 * @all  income:收入
	 * @all  expenses:支出
	 * @all  last:剩余
	 */
	public function getYearIncomeStatistics()
	{
		$params = $data = $this->request->param();
		$page = $params["page"] ?? config("page");
		$limit = $params["limit"] ?? config("limit");
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->select();
		$data = [];
		if ($currencies) {
			foreach ($currencies as $currency) {
				$data_temp["currency"] = $currency["code"];
				$data_temp["is_default_currency"] = $currency["default"];
				$data_temp["year_count"] = \App\Support\ThinkDbBridge::name("accounts")->where("delete_time", 0)->where("currency", $currency["code"])->fieldRaw("FROM_UNIXTIME(pay_time,'%Y年%c月') as date")->fieldRaw("sum(amount_in) as income")->fieldRaw("sum(amount_out) as expenses")->fieldRaw("sum(amount_in - amount_out) as last")->group("date")->limit($limit)->page($page)->order("pay_time desc")->select()->toArray();
				$data_temp["year_count_num"] = \App\Support\ThinkDbBridge::name("accounts")->where("delete_time", 0)->where("currency", $currency["code"])->fieldRaw("FROM_UNIXTIME(pay_time,'%Y年%c月') as date")->fieldRaw("sum(amount_in) as income")->fieldRaw("sum(amount_out) as expenses")->fieldRaw("sum(amount_in - amount_out) as last")->group("date")->count();
				$data[] = $data_temp;
			}
		}
		$return_year_count = ["year_count" => [], "year_count_num" => 0];
		foreach ($data as $d_item) {
			if ($d_item["is_default_currency"] === 1) {
				$return_year_count["year_count"] = $d_item["year_count"];
				$return_year_count["year_count_num"] = $d_item["year_count_num"];
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return_year_count]);
	}
	/**
	 * @title 年度收入统计--图表数据
	 * @description 接口说明: 上面的图表数据+页面下面的总统计
	 * @author zhoufei
	 * @url /admin/year_reports_chart
	 * @method GET
	 * @return  month_data:月份统计数据列表@
	 * @month_data  month:月份值
	 * @month_data  income:收入
	 * @month_data  expenses:支出d
	 * @month_data  last:剩余
	 * @return  all:全年统计数据@
	 * @all  income:收入
	 * @all  expenses:支出
	 * @all  last:剩余
	 */
	public function getYearIncomeStatisticsForChart()
	{
		$currencies = \App\Support\ThinkDbBridge::name("currencies")->select();
		$data = [];
		if ($currencies) {
			foreach ($currencies as $currency) {
				$data_temp["currency"] = $currency["code"];
				$data_temp["is_default_currency"] = $currency["default"];
				$all = \App\Support\ThinkDbBridge::name("accounts")->where("delete_time", 0)->where("currency", $currency["code"])->fieldRaw("sum(amount_in) as income")->fieldRaw("sum(amount_out) as expenses")->fieldRaw("sum(amount_in - amount_out) as last")->find();
				$all["currency_code"] = $currency["code"];
				$all["currency_prefix"] = $currency["prefix"];
				$data_temp["chart"] = $this->getStatisticYears($currency["code"], $currency["prefix"]);
				$data_temp["all"] = $all;
				$data[] = $data_temp;
			}
		}
		$return_year_count = ["all" => ["income" => 0, "expenses" => 0, "last" => 0, "currency_code" => "", "currency_prefix" => ""], "chart" => ["years" => [], "list" => []]];
		foreach ($data as $d_item) {
			if ($d_item["is_default_currency"] === 1) {
				$return_year_count["all"] = $d_item["all"];
				$return_year_count["chart"] = $d_item["chart"];
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return_year_count]);
	}
	private function getStatisticYears($currency_code = "", $prefix = "")
	{
		$data["years"] = [];
		$data["list"] = [];
		$years = \App\Support\ThinkDbBridge::name("accounts")->where("delete_time", 0)->where("currency", $currency_code)->distinct("year")->fieldRaw("FROM_UNIXTIME(pay_time,'%Y') as year")->column('year');
		if ($years) {
			$data["years"] = $years;
			foreach ($years as $item) {
				$list_temp["year"] = $item;
				$list_temp["data"] = [];
				$start_time = strtotime($item . "-01-01");
				$end_time = strtotime(((int) $item + 1) . "-01-01");
				$years_month_data = \App\Support\ThinkDbBridge::name("accounts")->where("delete_time", 0)->where("currency", $currency_code)->where("pay_time", ">=", $start_time)->where("pay_time", "<", $end_time)->fieldRaw("FROM_UNIXTIME(pay_time,'%c') as month")->fieldRaw("sum(amount_in) as income")->fieldRaw("sum(amount_out) as expenses")->fieldRaw("sum(amount_in - amount_out) as last")->group("month")->order("month asc")->select()->toArray();
				$years_months = array_column($years_month_data, "month");
				$years_months_data = array_column($years_month_data, "last", "month");
				for ($i = 1; $i <= 12; $i++) {
					if (!in_array($i, $years_months)) {
						$list_temp["data"][] = 0;
					} else {
						$list_temp["data"][] = $years_months_data[$i];
					}
				}
				$list_temp["prefix"] = $prefix;
				$data["list"][] = $list_temp;
			}
			foreach ($data["years"] as &$item) {
				$item .= "年";
			}
		}
		return $data;
	}
	/**
	 * @title 新客户统计
	 * @description 接口说明:搜索条件：年/月，显示维度：天
	 * @author zhoufei
	 * @url /admin/new_client
	 * @method GET
	 * @param  .name:date type:string require:0 default:本年年月值，如2020,08 desc:年月份值
	 * @return  day_string:日期
	 * @return  new_clients_count:新客户数
	 * @return  new_order_count:新订单数
	 * @return  complete_order_count:完成订单数
	 * @return  new_ticket_count:工单数
	 * @return  reply_ticket_count:回复工单数
	 * @return  cancel_requests_count:取消申请数
	 *
	 */
	public function getNewClientStatistics()
	{
		return jsonrule(['status' => 200, 'msg' => lang('SUCCESS MESSAGE'),
			'data' => app(\App\Services\Admin\Reports\NewClientStatistics::class)->read($this->request->param())]);
	}
	/**
	 * @title 收入排名
	 * @description 统计系统中给钱最多的客户。包含：客户名称 公司名 收入   支出  剩余
	 * @author zhoufei
	 * @url /admin/forward_client
	 * @method GET
	 * @param .name:currency type:string require:0 desc:币种代码，默认系统默认币种；不同币种独立排名
	 * @return currencies:可选币种列表(code,prefix,suffix)
	 * @return currency_code:当前排名币种
	 * @return  data:统计数据列表@
	 * @data  id:客户id
	 * @data  client_name:客户名称
	 * @data  company_name:公司名称
	 * @data  income_sum:收入
	 * @data  expense_sum:支出
	 * @data  last:剩余
	 */
	public function rankForwardClient()
	{
		$currencies = [];
		$default_currency = "";
		$configured_currencies = \App\Support\ThinkDbBridge::name("currencies")->field("code,prefix,suffix,default")->order("code", "asc")->select()->toArray();
		foreach ($configured_currencies as $currency) {
			$currencies[$currency["code"]] = ["code" => $currency["code"], "prefix" => $currency["prefix"], "suffix" => $currency["suffix"]];
			if ((int) $currency["default"] === 1) {
				$default_currency = $currency["code"];
			}
		}
		// Keep historical currencies selectable even if their configuration was removed.
		$account_currencies = \App\Support\ThinkDbBridge::name("clients")->alias("c")->join("accounts a", "a.uid = c.id")->where("c.status", 1)->where("a.delete_time", 0)->distinct(true)->order("a.currency", "asc")->column("a.currency");
		foreach ($account_currencies as $code) {
			if (!isset($currencies[$code])) {
				$currencies[$code] = ["code" => $code, "prefix" => "", "suffix" => ""];
			}
		}
		$currency_code = $this->request->get("currency", "");
		if (!is_string($currency_code) || ($currency_code !== "" && !isset($currencies[$currency_code]))) {
			return jsonrule(["status" => 400, "msg" => "请选择有效的币种", "data" => []]);
		}
		if ($currency_code === "") {
			$currency_code = $default_currency !== "" ? $default_currency : ($account_currencies[0] ?? array_key_first($currencies) ?? "");
		}
		$clients = [];
		if (isset($currencies[$currency_code])) {
			// Filter before aggregation and ranking: no exchange rate is implied.
			$clients = \App\Support\ThinkDbBridge::name("clients")->alias("c")->join("accounts a", "a.uid = c.id")->where("c.status", 1)->where("a.delete_time", 0)->where("a.currency", $currency_code)->field("c.id,c.username,c.companyname")->fieldRaw("sum(a.amount_in) as income_sum,sum(a.amount_out) as expense_sum")->group("c.id,c.username,c.companyname")->select()->toArray();
			foreach ($clients as &$client) {
				$client["income_sum"] = round($client["income_sum"], 2);
				$client["expense_sum"] = round($client["expense_sum"], 2);
				$client["last"] = round($client["income_sum"] - $client["expense_sum"], 2);
				$client["prefix"] = $currencies[$currency_code]["prefix"];
				$client["suffix"] = $currencies[$currency_code]["suffix"];
			}
			unset($client);
			usort($clients, static fn ($a, $b) => ($b["last"] <=> $a["last"]) ?: ($a["id"] <=> $b["id"]));
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => array_slice($clients, 0, 10), "currencies" => array_values($currencies), "currency_code" => $currency_code]);
	}
	/**
	 * @title 产品收入
	 * @description 旧版：统计系统中每一个产品产品组的新订购，续费的收入; <br>选择产品分组时，将返回产品组名（name）；<br>选择产品名称时，将返回具体的产品名称（name）
	 * @description 新版：按产品组所包含产品显示
	 * @author zhoufei
	 * @url /admin/product_income
	 * @method GET
	 *
	 * @param  .name:year type:number require:0 default:本年数字，如2020 desc:年份值
	 * @param  .name:month type:number require:0 default:本月数组，如8月：8 desc:月份值
	 * @param  .name:search_type type:string require:0 default:product_group desc:搜素类型：product_group(产品组)_product_name(产品名)
	 * @param       .name:limit type:int require:0 default:10 other: desc:条数
	 * @param       .name:page type:int require:0 default:1 other: desc:页数
	 *
	 * @return  data:统计数据列表@
	 * @data  id:产品组id/产品id
	 * @data  name:产品组名/产品名
	 * @data  total_amount:总金额
	 * @data  new_order_amount:新订购收入
	 * @data  new_order_num:新订购数量
	 * @data  renew_order_amount:续费收入
	 * @data  renew_order_num:续费数量
	 */
	public function productIncome()
	{
		return jsonrule(app(\App\Services\Admin\Reports\ProductIncomeReport::class)->read($this->request->param()));
	}
}
