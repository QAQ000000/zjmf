<?php

namespace App\Services\Billing\Home;

use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class AccountHistory
{
    public function __construct(private readonly mixed $request) {}

	/**
	 * @title 交易流水记录
	 * @description 接口说明:交易流水记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:总计
	 * @return accounts:基础数据@
	 * @accounts  id:
	 * @accounts  invoice_id:账单ID
	 * @accounts  pay_time:时间
	 * @accounts  gateway:支付方式
	 * @accounts  payment_zh:支付方式 中文
	 * @accounts  description:描述
	 * @accounts  type:类型
	 * @accounts  type_zh:类型 中文
	 * @accounts  amount_in:金额
	 * @accounts  invoice_id:账单ID
	 * @accounts  trans_id:流水号
	 * @accounts  refund:退款@
	 * @refund  id:退款记录ID
	 * @refund  amount_out:退款金额，取负值
	 * @throws
	 * @author wyh
	 * @time 2020-12-03
	 * @url /accounts_record
	 * @method GET
	 */
	public function accountsRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($uid) {
			$query->where("a.uid", $uid)->whereIn("b.type", ["renew", "product", "upgrade", "zjmf_reinstall_times", "zjmf_flow_packet", "combine"])->where("a.refund", 0)->where("a.invoice_id", ">", 0)->where("b.delete_time", 0);
		};
		$items = config("invoice_type_all");
		$gateways = gateway_list();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->field("a.id,a.invoice_id,a.pay_time,a.gateway,a.gateway as payment_zh,a.description,b.type,b.type as type_zh,a.amount_in,a.trans_id")->where($where)->withAttr("type_zh", function ($value, $data) use($items) {
			if ($value == "combine") {
				return "订购产品";
			} else {
				return $items[$value] ?? "";
			}
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
			return $value;
		})->order($order, $sort)->order("a.pay_time", "desc")->page($page)->limit($limit)->select()->toArray();
		$accounts = self::withAccountRefunds($accounts);
		$total = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->where($where)->count();
		$client_currency = getUserCurrency($uid);
		$data = ["total" => $total, "accounts" => $accounts, "currency" => $client_currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 余额支付记录
	 * @description 接口说明:余额支付记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:总计
	 * @return accounts:基础数据@
	 * @accounts  id:
	 * @accounts  create_time:时间
	 * @accounts  relid:账单ID
	 * @accounts  description:描述
	 * @accounts  type:类型
	 * @accounts  amount:金额
	 * @throws
	 * @author wyh
	 * @time 2020-12-03
	 * @url /credit_record
	 * @method GET
	 */
	public function creditRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$where = function (\think\db\Query $query) {
			$query->where("a.description", "like", "%Credit Applied to Invoice #%")->whereOr("a.description", "like", "%Credit Applied to Renew Invoice #%");
		};
		$accounts = \App\Support\ThinkDbBridge::name("credit")->alias("a")->field("a.id,a.relid,a.create_time,a.description,a.description as type,a.amount")->where("a.uid", $uid)->where($where)->withAttr("description", function ($value, $data) {
			if (preg_match("/Credit Applied to Invoice #/", $value)) {
				return "余额支付";
			} elseif (preg_match("/Credit Applied to Renew Invoice #/", $value)) {
				return "余额支付";
			}
			return $value;
		})->withAttr("type", function ($value) {
			if (preg_match("/Credit Applied to Invoice #/", $value)) {
				return "订购产品";
			} elseif (preg_match("/Credit Applied to Renew Invoice #/", $value)) {
				return "续费";
			}
			return $value;
		})->order($order, $sort)->order("a.create_time", "desc")->page($page)->limit($limit)->select()->toArray();
		$refunds = $refundFlags = [];
		if ($accounts !== []) {
			$rows = \App\Support\ThinkDbBridge::name("credit")->alias("a")->field("a.id,a.amount,a.relid,a.aff_refund")
				->where("a.uid", $uid)->whereIn("a.relid", array_unique(array_column($accounts, "relid")))
				->where("a.description", "like", "%Credit Removed from Invoice #%")->select()->toArray();
			foreach ($rows as $row) {
				$refunds[$row["relid"]][] = ["id" => $row["id"], "amount" => $row["amount"]];
				$refundFlags[$row["relid"]][(string) $row["aff_refund"]] = true;
			}
			foreach ($refundFlags as $relid => $flags) {
				if (count($flags) > 1) {
					// Mixed flags can change legacy index order when queried in a batch.
					$refunds[$relid] = \App\Support\ThinkDbBridge::name("credit")->alias("a")->field("a.id,a.amount")
						->where("a.uid", $uid)->where("a.relid", $relid)
						->where("a.description", "like", "%Credit Removed from Invoice #%")->select()->toArray();
				}
			}
		}
		foreach ($accounts as &$vv) {
			$vv["refund"] = ($refunds[$vv["relid"]] ?? []) ?: (object) [];
		}
		$client_currency = getUserCurrency($uid);
		$total = \App\Support\ThinkDbBridge::name("credit")->alias("a")->where("a.uid", $uid)->where($where)->count();
		$data = ["total" => $total, "accounts" => $accounts, "currency" => $client_currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 信用额支付记录
	 * @description 接口说明:信用额支付记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:总计
	 * @return accounts:基础数据@
	 * @accounts  id:
	 * @accounts  create_time:时间
	 * @accounts  relid:账单ID
	 * @accounts  description:描述
	 * @accounts  type:类型
	 * @accounts  amount:金额
	 * @throws
	 * @author wyh
	 * @time 2020-12-03
	 * @url /credit_limit_record
	 * @method GET
	 */
	public function creditLimitRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->only(["limit", "page", "order", "sort", "status"]);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$status = !empty($params["status"]) ? trim($params["status"]) : "";
		$data = [];
		$client_currency = getUserCurrency($uid);
		$fun = function (\think\db\Query $query) use($uid, $status) {
			$query->where("delete_time", 0)->where("is_delete", 0)->where("use_credit_limit", 1)->where("type", "<>", "combine")->where("status", "<>", "Cancelled")->where("uid", $uid);
			if (!empty($status)) {
				$query->where("status", $status);
			}
		};
		$total = \App\Support\ThinkDbBridge::name("invoices")->where($fun)->count();
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$invoice_type = config("invoice_type_all");
		$accounts = \App\Support\ThinkDbBridge::name("invoices")->field("id,invoice_num,subtotal,type,paid_time,due_time,status,payment,create_time as status_zh,update_time as payment_zh,delete_time as type_zh")->where($fun)->withAttr("status_zh", function ($value, $data) use($invoice_payment_status) {
			return ($invoice_payment_status[$data["status"]] ?? "") ?: "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $data["payment"]) {
					return $v["title"];
				}
			}
			return $value;
		})->withAttr("type_zh", function ($value, $data) use($invoice_type) {
			return ($invoice_type[$data["type"]] ?? "") ?: "";
		})->order($order, $sort)->order("paid_time", "desc")->order("id", "desc")->limit($limit)->page($page)->select()->toArray();
		$data = ["total" => $total, "accounts" => $accounts, "currency" => $client_currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 充值记录
	 * @description 接口说明:充值记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:总计
	 * @return accounts:基础数据@
	 * @accounts  id:
	 * @accounts  pay_time:时间
	 * @accounts  gateway:支付方式
	 * @accounts  payment_zh:支付方式 中文
	 * @accounts  description:描述
	 * @accounts  type:类型
	 * @accounts  type_zh:类型 中文
	 * @accounts  amount_in:金额
	 * @accounts  invoice_id:账单ID
	 * @accounts  trans_id:流水号
	 * @throws
	 * @author wyh
	 * @time 2020-12-03
	 * @url /recharge_record
	 * @method GET
	 */
	public function rechargeRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($uid) {
			$query->where("a.uid", $uid)->where("a.delete_time", 0)->where("b.type", "recharge");
		};
		$items = config("invoice_type");
		$gateways = gateway_list("gateways", 0);
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.gateway as payment_zh,a.description,b.type as type_zh,a.amount_in,a.invoice_id,a.trans_id")->leftJoin("invoices b", "a.invoice_id = b.id")->withAttr("type_zh", function ($value, $data) use($items) {
			return $items[$value] ?? "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $data["gateway"]) {
					return $v["title"];
				}
			}
			return $value;
		})->where($where)->order($order, $sort)->order("a.pay_time", "desc")->page($page)->limit($limit)->select()->toArray();
		$accounts = self::withAccountRefunds($accounts);
		$total = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->where($where)->count();
		$client_currency = getUserCurrency($uid);
		$data = ["total" => $total, "accounts" => $accounts, "currency" => $client_currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 退款记录
	 * @description 接口说明:退款记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @return total:总计
	 * @return accounts:基础数据@
	 * @accounts  id:
	 * @accounts  pay_time:时间
	 * @accounts  description:退款方式
	 * @accounts  amount_out:金额
	 * @accounts  invoice_id:账单ID
	 * @accounts  trans_id:流水号
	 * @throws
	 * @author wyh
	 * @time 2020-11-27
	 * @url /refund_record
	 * @method GET
	 */
	public function refundRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($uid) {
			$query->where("a.uid", $uid)->where("a.delete_time", 0)->where("a.refund", ">", 0)->where("a.invoice_id", ">", 0);
		};
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.description,a.amount_out,a.invoice_id,a.trans_id")->where($where)->order($order, $sort)->order("a.pay_time", "desc")->page($page)->limit($limit)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->where($where)->count();
		$client_currency = getUserCurrency($uid);
		$data = ["total" => $total, "accounts" => $accounts, "currency" => $client_currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 提现记录
	 * @description 接口说明:提现记录
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:user_nickname type:string require:0  other: desc:用户名
	 * @param .name:status type:int require:0  other: desc:状态1待审核2通过3拒绝
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @return total:总计
	 * @return rows:基础数据@
	 * @rows  id
	 * @rows  num:金额
	 * @rows  type:余额1仅记录2流水支持3
	 * @rows  create_time:时间
	 * @rows  status:1待审核2审核通过3拒绝
	 * @rows  reason:来源
	 * @rows  des:描述
	 * @throws
	 * @author wyh
	 * @time 2020-11-27
	 * @url /withdraw_record
	 * @method GET
	 */
	public function withdrawRecord()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order") ?: "id";
		$order = $order === "des" ? "a.reason" : "a." . $order;
		$sort = input("sort") ?? "desc";
		$where = function (\think\db\Query $query) use($uid) {
			$query->where("a.uid", $uid)->where("a.status", 2);
		};
		$type = [1 => "余额", 2 => "仅记录", 3 => "流水支持"];
		$rows = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->field("a.id,a.num,a.type,a.create_time,a.status,a.reason,a.reason as des")->where($where)->withAttr("type", function ($value) use($type) {
			return $type[$value];
		})->withAttr("reason", function ($value) {
			return "推介计划提现";
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("affiliates_withdraw")->alias("a")->field("a.id,a.num,a.type,a.create_time,a.status")->where($where)->count();
		$data = ["total" => $total, "rows" => $rows, "currency" => getUserCurrency($uid)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

    /** Keep gateway receipts before credit entries, with the legacy join multiplicity and native order. */
    public function hostRecharge(int $hostId, int $uid, int $page, int $limit): array
    {
        $types = ['host' => '产品', 'renew' => '续费', 'upgrade' => '升降级'];
        $accounts = DB::table('accounts as a')->leftJoin('invoice_items as ii', 'a.invoice_id', '=', 'ii.invoice_id')
            ->where('ii.rel_id', $hostId)->where('a.uid', $uid)->where('a.delete_time', 0)->whereIn('ii.type', array_keys($types));
        $invoiceIds = DB::table('invoice_items')->distinct()->select('invoice_id')
            ->where('rel_id', $hostId)->whereIn('type', ['host', 'renew']);
        // Keep the original DISTINCT scan and literal filters for bounded histories; LIMIT can change its first zero.
        $ids = $invoiceIds->cursor()->take(257)->pluck('invoice_id')->all();
        $credits = null;
        if (!empty($ids[0])) {
            $credits = DB::table('credit as f')->leftJoin('invoice_items as ii', 'f.relid', '=', 'ii.invoice_id')
                ->where('f.uid', $uid);
            if (count($ids) <= 256) {
                $credits->whereIn('f.relid', $ids)->whereIn('ii.type', array_keys($types))
                    ->where(static function ($query) use ($ids): void {
                        $query->where('f.description', 'like', '%Credit Applied to Invoice #%');
                        foreach ($ids as $id) {
                            $query->orWhere('f.description', 'Credit Removed from Invoice #'.$id)
                                ->orWhere('f.description', 'Credit Applied to Renew Invoice #'.$id);
                        }
                    });
            } else {
                // A scalar IN prevents semi-join reordering of the original ledger/item join.
                $credits->whereRaw('COALESCE('.DB::connection()->getQueryGrammar()->wrap('f.relid')
                    .' IN ('.$invoiceIds->toSql().'), 0) = 1', $invoiceIds->getBindings())
                    ->whereIn('ii.type', array_keys($types))
                    ->where(static function ($query) use ($invoiceIds): void {
                        $query->where('f.description', 'like', '%Credit Applied to Invoice #%');
                        foreach (['Credit Removed from Invoice #', 'Credit Applied to Renew Invoice #'] as $prefix) {
                            $query->orWhereIn('f.description', (clone $invoiceIds)->select([])->selectRaw('CONCAT(?, invoice_id)', [$prefix]));
                        }
                    });
            }
        }
        $receiptCount = (clone $accounts)->count();
        $count = $receiptCount + ($credits === null ? 0 : (clone $credits)->count());
        $offset = ($page - 1) * $limit;
        $offset = $offset < 0 ? max($count + $offset, 0) : min($offset, $count);
        $end = $limit < 0 ? max($count + $limit, $offset) : min($offset + $limit, $count);
        $length = max($end - $offset, 0);
        $rows = [];
        $gateways = gateway_list();
        if ($length > 0 && $offset < $receiptCount) {
            $take = min($length, $receiptCount - $offset);
            // A non-mergeable derived query keeps LIMIT from changing the original join order.
            $receipts = DB::query()->fromSub($accounts->select('a.trans_id', 'a.pay_time', 'a.gateway', 'a.refund', 'a.amount_out', 'ii.type', 'a.amount_in')
                ->limit(PHP_INT_MAX), 'receipt_rows')->offset($offset)->limit($take)->get();
            foreach ($receipts as $receipt) {
                $row = (array) $receipt;
                $row['type'] = $types[$row['type']] ?? '';
                $row['gateway'] = null;
                foreach ($gateways as $gateway) {
                    if ($gateway['name'] == $receipt->gateway) {
                        $row['gateway'] = $gateway['title'];
                        break;
                    }
                }
                $rows[] = $row;
            }
            $length -= $take;
        }
        if ($length > 0 && $credits !== null) {
            $entries = DB::query()->fromSub($credits->select('f.id as trans_id', 'f.create_time as pay_time', 'f.amount as amount_in', 'f.description as gateway', 'ii.type')
                ->limit(PHP_INT_MAX), 'credit_rows')->offset(max($offset - $receiptCount, 0))->limit($length)->get();
            foreach ($entries as $entry) {
                $row = (array) $entry;
                $row['type'] = $types[$row['type']] ?? '';
                if (preg_match('/Credit Applied to Invoice #/', $row['gateway'])) {
                    $row['gateway'] = '余额支付';
                } elseif (preg_match('/Credit Removed from Invoice #/', $row['gateway'])) {
                    $row['gateway'] = '移除余额';
                } elseif (preg_match('/Credit Applied to Renew Invoice #/', $row['gateway'])) {
                    $row['gateway'] = '余额支付';
                }
                $row['refund'] = 0;
                $row['amount_out'] = 0;
                $rows[] = $row;
            }
        }
        return ['count' => $count, 'invoices' => $rows];
    }

    public static function withAccountRefunds(array $accounts): array
    {
        if ($accounts === []) {
            return [];
        }

        $refunds = [];
        $rows = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_out,refund,invoice_id")
            ->whereIn("refund", array_unique(array_column($accounts, "id")))
            ->whereIn("invoice_id", array_unique(array_column($accounts, "invoice_id")))
            ->where("delete_time", 0)->where("refund", ">", 0)->select()->toArray();
        foreach ($rows as $row) {
            $refunds[$row["refund"]][$row["invoice_id"]][] = ["id" => $row["id"], "amount_out" => $row["amount_out"]];
        }
        foreach ($accounts as &$account) {
            $account["refund"] = $refunds[$account["id"]][$account["invoice_id"]] ?? (object) [];
        }

        return $accounts;
    }

}
