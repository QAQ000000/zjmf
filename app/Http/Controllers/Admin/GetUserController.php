<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\SalesRevenue;
use App\Support\AdminClientScope;

/**
 * @title 获取指定用户
 * @description 接口说明
 */
class GetUserController extends AdminBaseController
{
	public $str = [];
	public $user;
	public function initialize()
	{
		parent::initialize();
		$this->user = array_intersect_key($this->authenticatedAdmin, array_flip([
			"id", "is_sale", "sale_is_use", "only_mine", "cat_ownerless",
		]));

		$this->str = AdminClientScope::restrictedClientIds($this->user) ?? [];
	}

	protected function restrictsClientScope(): bool
	{
		return AdminClientScope::restricts($this->user ?? []);
	}

	protected function mayAccessClient(array $client): bool
	{
		return AdminClientScope::allows($this->user ?? [], $client);
	}

	protected function mayAccessClientId(int $uid, bool $lock = false): bool
	{
		return $this->mayAccessClientIds([$uid], $lock);
	}

	protected function mayAccessClientIds(array $uids, bool $lock = false): bool
	{
		return AdminClientScope::allowsClientIds($this->user ?? [], $uids, $lock);
	}

	/**
	 * @title 获取销售员客户ids
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function getAdminSale($uid)
	{
		$sessionAdminId = $uid;
		$str = "";
		if (empty($uid)) {
			return $str;
		}
		$sales_client_ids = \App\Support\ThinkDbBridge::name("user")->alias("u")->leftJoin("clients c", "c.sale_id = u.id")->field("u.id as uid,u.user_login,u.is_sale,u.sale_is_use,u.only_mine")->where("u.id", $sessionAdminId)->where("u.is_sale", 1)->where("c.sale_id", $sessionAdminId)->column("c.id");
		$str = implode(",", $sales_client_ids);
		if (empty($sales_client_ids)) {
			return $str;
		} else {
			return $str ?? "-1";
		}
	}
	/**
	 * @title 检查当前用户是否为销售员 不可以查看sale_id为空的
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function check($uid = null)
	{
		$sessionAdminId = session("ADMIN_ID");
		$user = \App\Support\ThinkDbBridge::name("user")->field("is_sale,sale_is_use,only_mine,cat_ownerless")->where("id", $sessionAdminId)->find();
		if ($user["is_sale"] == 1 && $user["cat_ownerless"] == 1) {
			if (in_array($uid, $this->str)) {
				return true;
			}
		}
		if ($user["is_sale"] == 1 && $user["only_mine"] == 1) {
			if (in_array($uid, $this->str)) {
				return true;
			}
			return false;
		} else {
			return true;
		}
	}
	/**
	 * @title 检查当前用户是否为销售员  可以查看sale_id为空的
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function check1($uid, $hid = 0)
	{
		if ($hid != 0) {
			$host = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hid)->find();
			$uid = $host["uid"] ?? 0;
		}

		return AdminClientScope::allowsLegacyDetail($this->user ?? [], $uid);
	}

	/**
	 * @title 获取当前销售员的阶级统计
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function getLadder($uid)
	{
		$str = $this->getAdminSale($uid);
		if (!empty($str)) {
			$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->join("currencies cu", "cu.id = c.currency")->field("i.id as invoiceid,cu.suffix")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.sale_id", $uid)->select()->toArray();
			$sum = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("invoice_items item", "item.invoice_id=i.id")->join("host h", "h.id=item.rel_id")->join("clients c", "i.uid=c.id")->field("i.id,item.amount")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.sale_id", $uid)->sum("item.amount");
			$sum = round($sum, 2);
			if (is_array($rows) && count($rows) > 0) {
				$invoiceid_str = implode(",", array_column($rows, "invoiceid"));
				$accounts_sum_amount_out = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_in,amount_out,refund")->where("invoice_id", "IN", $invoiceid_str)->where("refund", ">", 0)->sum("amount_out");
				$sum = bcsub($sum, $accounts_sum_amount_out, 2);
			}
			$sale_ladder = \App\Support\ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->where("turnover", "<=", $sum)->order("turnover", DESC)->find();
			$sale_ladder1 = \App\Support\ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->where("turnover", ">", $sum)->order("turnover", ASC)->find();
			if (empty($sale_ladder)) {
				$sale_ladder = ["id" => null, "turnover" => null, "bates" => null];
			}
			if (empty($sale_ladder1)) {
				$sale_ladder1 = ["id" => null, "turnover" => null, "bates" => null];
			}
			$data = ["total" => floatval($sum), "turnover" => $sale_ladder, "last" => $sale_ladder1];
			return $data;
		}
	}
	/**
	 * @title 获取当前销售员的阶级统计(所有)
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function getLadderforall($uid)
	{
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->join("currencies cu", "cu.id = c.currency")->field("i.id as invoiceid,cu.suffix")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.sale_id", $uid)->select()->toArray();
		$rows1 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("invoice_items in", "in.invoice_id=i.id")->join("host h", "h.id=in.rel_id")->join("clients c", "i.uid=c.id")->field("i.id,in.amount")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.sale_id", $uid)->select()->toArray();
		$sum = 0;
		foreach ($rows1 as $key => $val) {
			$sum = bcadd($sum, $val["amount"], 2);
		}
		foreach ($rows as $key => $val) {
			$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_in,amount_out,refund")->where("invoice_id", $val["invoiceid"])->where("refund", ">", 0)->select()->toArray();
			foreach ($accounts as $key1 => $val1) {
				$sum = bcsub($sum, $val1["amount_out"], 2);
			}
		}
		$sale_ladder = \App\Support\ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->where("turnover", "<=", $sum)->order("turnover", DESC)->find();
		$sale_ladder1 = \App\Support\ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->where("turnover", ">", $sum)->order("turnover", ASC)->find();
		if (empty($sale_ladder)) {
			$sale_ladder = ["id" => null, "turnover" => null, "bates" => null];
		}
		if (empty($sale_ladder1)) {
			$sale_ladder1 = ["id" => null, "turnover" => null, "bates" => null];
		}
		$default_currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->find();
		$data = ["total" => floatval($sum), "totals" => round(floatval($this->getSum($uid, $sale_ladder)), 2), "turnover" => $sale_ladder, "last" => $sale_ladder1, "suffix" => $rows[0]["suffix"] ?? $default_currency["suffix"]];
		return $data;
	}
	/**
	 * @title 当前销售员时间周期获取业绩
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function getLaddersaleStatistics($time, $uid, $start_time = 1)
	{
		$wheres = SalesRevenue::paidTimeFilters($time, "paid_time", $start_time);
		if (empty($wheres[0]) || empty($start_time)) {
			$wheres = [];
		}
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("orders o", "i.id=o.invoiceid")->join("clients c", "i.uid=c.id")->field("i.id as invoiceid")->where("i.status", "=", "Paid")->where("o.delete_time", 0)->where($wheres)->where("c.sale_id", $uid)->whereRaw("i.use_credit_limit=0 OR (use_credit_limit=1 AND i.invoice_id>0)")->select()->toArray();
		$wheres1 = SalesRevenue::paidTimeFilters($time, "paid_time", $start_time);
		if (empty($wheres1[0]) || empty($start_time)) {
			$wheres1 = [];
		}
		$rowsun = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("orders o", "i.id=o.invoiceid")->join("clients c", "i.uid=c.id")->field("i.id as invoiceid")->where("i.status", "=", "Unpaid")->where("o.delete_time", 0)->where($wheres1)->where("c.sale_id", $uid)->whereRaw("i.use_credit_limit=0 OR (use_credit_limit=1 AND i.invoice_id>0)")->select()->toArray();
		$rowsm = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("orders o", "i.id=o.invoiceid")->join("clients c", "i.uid=c.id")->field("i.id as invoiceid")->where("o.delete_time", 0)->where($wheres1)->where("c.sale_id", $uid)->whereRaw("i.use_credit_limit=0 OR (use_credit_limit=1 AND i.invoice_id>0)")->select()->toArray();
		$wheres2 = SalesRevenue::paidTimeFilters($time, "paid_time", $start_time);
		if (empty($wheres2[0]) || empty($start_time)) {
			$wheres2 = [];
		}
		$rows2 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->field("i.id as invoiceid")->where("i.status", "=", "Paid")->where($wheres2)->where("i.delete_time", 0)->where("c.sale_id", $uid)->select()->toArray();
		$rows1 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("invoice_items in", "in.invoice_id=i.id")->join("host h", "h.id=in.rel_id")->join("clients c", "i.uid=c.id")->field("i.id,in.amount,in.type")->where("i.status", "=", "Paid")->where($wheres2)->where("i.delete_time", 0)->where("c.sale_id", $uid)->select()->toArray();
		$sum = 0;
		foreach ($rows1 as $key => $val) {
			$sum = bcadd($sum, $val["amount"], 2);
		}
		foreach ($rows2 as $key => $val) {
			$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_in,amount_out,refund")->where("invoice_id", $val["invoiceid"])->where("refund", ">", 0)->select()->toArray();
			if (!empty($accounts)) {
				foreach ($accounts as $key1 => $val1) {
					$sum = bcsub($sum, $val1["amount_out"], 2);
				}
			}
		}
		$data = ["ordercount" => count($rows1), "ordercountun" => count($rowsun), "ordercountsum" => count($rowsm), "total" => floatval($sum)];
		return $data;
	}
	/**
	 * @title 当前销售员时间周期获取业绩；仅统计总金额
	 * @description 接口说明:
	 */
	public function getLaddersaleStatisticsOnlyTotalAccount($time, $uid)
	{
		return SalesRevenue::total($time, $uid);
	}

	/**
	 * @title 获取提成总额
	 * @description 接口说明:
	 * @author 刘国栋
	 */
	public function getSum($uid, $ladder)
	{
		$where[] = ["i.paid_time", ">=", strtotime(date("Y-m", time()))];
		$where[] = ["i.paid_time", "<", strtotime(date("Y-m", time()) . "+1 month")];
		$rows1 = \App\Support\ThinkDbBridge::name("invoice_items")->alias("in")->join("host h", "h.id=in.rel_id")->join("products p", "p.id=h.productid")->leftJoin("sale_products sp", "p.id=sp.pid")->leftJoin("sales_product_groups spg", "spg.id=sp.gid")->join("invoices i", "i.id=in.invoice_id")->join("clients c", "i.uid=c.id")->join("currencies cu", "cu.id = c.currency")->field("i.uid,h.id as hostid,in.id,in.invoice_id,in.amount,spg.bates,p.name,c.username,c.companyname,in.type,spg.is_renew,spg.updategrade,cu.suffix,h.domain,h.dedicatedip")->where("i.status", "=", "Paid")->where("c.sale_id", $uid)->where($where)->whereRaw("i.use_credit_limit=0 OR (use_credit_limit=1 AND i.invoice_id>0)")->select()->toArray();
		$rows1 = array_values($rows1);
		$sum = 0;
		$sum1 = 0;
		$beats = 0;
		foreach ($rows1 as $key => $val) {
			if ($val["is_renew"] == 0 && $val["type"] == "renew") {
				$sum = bcadd(bcmul(0, $val["amount"], 2), $sum, 2);
				$rows1[$key]["sum"] = bcmul(0, $val["amount"], 2);
			} else {
				if ($val["updategrade"] == 0 && $val["type"] == "upgrade") {
					$sum = bcadd(bcmul(0, $val["amount"], 2), $sum, 2);
					$rows1[$key]["sum"] = bcmul(0, $val["amount"], 2);
				} else {
					$sum = bcadd(bcmul($val["bates"] / 100, $val["amount"], 2), $sum, 2);
					$rows1[$key]["sum"] = bcmul($val["bates"] / 100, $val["amount"], 2);
				}
			}
			if (!empty($ladder["turnover"])) {
				$sum1 = bcadd(bcmul($ladder["bates"] / 100, $val["amount"], 2), $sum1, 2);
				$rows1[$key]["sum1"] = bcmul($ladder["bates"] / 100, $val["amount"], 2);
			}
		}
		foreach ($rows1 as $key => $val) {
			if (!empty($arr[$val["invoice_id"]])) {
				$val["item_id"] = $val["invoice_id"] . "_" . rand(10000, 99999);
				$arr[$val["invoice_id"]]["child"][] = $val;
			} else {
				$val["item_id"] = $val["invoice_id"];
				$arr[$val["invoice_id"]] = $val;
				$arr[$val["invoice_id"]]["child"][] = $val;
			}
		}
		$arr1 = [];
		foreach ($arr as $key => $val) {
			$arr1[] = $val;
		}
		$refund = 0;
		$refund1 = 0;
		foreach ($arr1 as $key => $val) {
			$refund2 = 0;
			$refund3 = 0;
			$bates = 0;
			foreach ($val["child"] as $vals) {
				if ($vals["bates"] / 100 != 0) {
					$bates = $vals["bates"] / 100;
					continue;
				}
			}
			$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_out")->where("invoice_id", $val["invoice_id"])->where("refund", ">", 0)->select()->toArray();
			if (!empty($accounts)) {
				foreach ($accounts as $val2) {
					$refund2 = bcadd($refund2, bcmul($bates, $val2["amount_out"], 2), 2);
					if (!empty($ladder["turnover"])) {
						$refund3 = bcadd($refund3, bcmul($ladder["bates"] / 100, $val2["amount_out"], 2), 2);
					}
				}
			}
			$s = 0;
			$ss = 0;
			foreach ($val["child"] as $vals) {
				$s = bcadd($vals["sum"], $s, 2);
				$ss = bcadd($vals["sum1"], $ss, 2);
			}
			if ($s < $refund2) {
				$refund2 = $s;
			}
			if ($ss < $refund3) {
				$refund3 = $ss;
			}
			$refund = bcadd($refund2, $refund, 2);
			$refund1 = bcadd($refund3, $refund1, 2);
		}
		$val = bcsub(bcadd($sum, $sum1, 2), bcadd($refund, $refund1, 2), 2);
		if ($val < 0) {
			$val = 0;
		}
		return $val;
	}
}
