<?php

namespace App\Http\Controllers\Admin;

use App\Services\Billing\Admin\InvoiceRefundAmount;
use App\Services\Logic\AdminClientService;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * @title 后台交易流水
 */
class AccountController extends GetUserController
{
	/**
	 * @title 搜索页面
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/search_page
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 */
	public function searchPage()
	{
		$list = \App\Support\ThinkDbBridge::name("user")->field("id as value,user_nickname as label")->where("is_sale", 1)->select()->toArray();
		$salelist = $list;
		$other_pay = [["id" => 0, "name" => "creditPay", "title" => "余额支付", "status" => 1], ["id" => -1, "name" => "creditLimitPay", "title" => "信用额支付", "status" => 1]];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "gateway" => array_merge(gateway_list(), $other_pay), "salelist" => $list]);
	}
	/**
	 * @title 交易流水列表
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/accounts
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 * @param .name:pid type:int require:0 default:1 other: desc:可选参数,产品ID
	 * @param .name:sale_id type:int require:0 default:1 other: desc:销售ID
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段,username,create_time,gateway,description,amount_in,fees,amount_out
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:show type:string require:0  other: desc:显示类型(amount_in/amount_out)
	 * @param .name:description type:string require:0  other: desc:描述
	 * @param .name:trans_id type:int require:0  other: desc:付款流水号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:gateway type:int require:0  other: desc:支付方式
	 * @param .name:type type:string require:0  other: desc:类型：all全部\renew续费\host产品\recharge充值
	 * @return
	 */
	public function index()
	{
		$data = $this->request->param();
		$order = isset($data["order"]) ? trim($data["order"]) : "id";
		$sort = isset($data["sort"]) ? trim($data["sort"]) : "DESC";
		if (!in_array($order, ["id", "username", "create_time", "gateway", "description", "amount_in", "fees", "amount_out"])) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$limit = isset($data["limit"]) ? intval($data["limit"]) : config("limit");
		$page = isset($data["page"]) ? intval($data["page"]) : config("page");
		$start_time = isset($data["start_time"]) && !empty($data["start_time"]) ? $data["start_time"] : 0;
		$end_time = isset($data["end_time"]) && !empty($data["end_time"]) ? $data["end_time"] : "2147483647";
		$where = [];
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$where[] = ["a.uid", "in", $this->str];
		}
		$fun = function (\think\db\Query $query) use($data) {
			$query->where("a.delete_time", 0);
			if (isset($data["uid"]) && !empty($data["uid"])) {
				$query->where("a.uid", $data["uid"]);
			}
			$show = $data["show"] ?? "";
			if (in_array($show, ["amount_in", "amount_out", "fees"], true)) {
				$query->where("a.{$show}", ">", 0);
				if (!empty($data["amount"])) {
					$query->where("a.{$show}", $data["amount"]);
				}
			} elseif (!empty($data["amount"])) {
				$query->where(function (\think\db\Query $amounts) use ($data) {
					$amounts->where("a.amount_in", $data["amount"])->whereOr("a.amount_out", $data["amount"]);
				});
			}
			if (isset($data["trans_id"]) && !empty($data["trans_id"])) {
				$query->where("a.trans_id", "like", "%{$data["trans_id"]}%");
			}
			if (isset($data["description"]) && !empty($data["description"])) {
				$query->where("a.description", "like", "%{$data["description"]}%");
			}
			if (isset($data["gateway"]) && !empty($data["gateway"])) {
				$payment = $data["payment"] ?? $data["gateway"];
				if ($payment == "creditLimitPay") {
					$query->where("ii.use_credit_limit", 1);
				} elseif ($payment == "creditPay") {
					$query->where("ii.credit", ">", 0);
				} else {
					$query->where("a.gateway", $data["gateway"]);
				}
			}
			if (isset($data["sale_id"]) && $data["sale_id"]) {
				$type = $data["sale_id"];
				$query->where("c.sale_id", $type);
			}
			if (isset($data["type"]) && !empty($data["type"])) {
				if ($data["type"] != "all") {
					if ($data["type"] == "host") {
						$data["type"] = "product";
					}
					$query->where("ii.type", $data["type"]);
				}
			}
		};
		$hostId = AdminClientService::invoiceHostId($data);
		$transactions = static function () use ($where, $fun, $start_time, $end_time, $hostId) {
			$query = ThinkDbBridge::name("accounts")->alias("a")
				->leftJoin("clients c", "c.id=a.uid")->leftJoin("invoices ii", "a.invoice_id = ii.id")
				->where($where)->where($fun)->whereBetweenTime("a.pay_time", $start_time, $end_time);
			if ($hostId !== false) {
				$fromItems = app(AdminClientService::class)->invoiceIdsForHost($hostId);
				$fromOrder = DB::table("orders as o")->join("host as h", "h.orderid", "=", "o.id")
					->where("h.id", $hostId)->where("o.invoiceid", ">", 0)->select("o.invoiceid");
				$query->getBuilder()->where(static function (Builder $accounts) use ($fromItems, $fromOrder): void {
					$accounts->whereIn(DB::raw("a.invoice_id"), $fromItems)->orWhereIn(DB::raw("a.invoice_id"), $fromOrder);
				});
			}
			return $query;
		};
		$sale = array_column(get_sale(), "user_nickname", "id");
		$gateways = gateway_list1("gateway", 0);
		$rows = $transactions()->leftJoin("currencies cu", "cu.code = a.currency")->field("ii.type,c.companyname,a.id,a.invoice_id,c.id as uid,c.sale_id,c.username,a.currency,cu.prefix,cu.suffix,a.pay_time,a.update_time,a.gateway,a.description,a.amount_in,a.fees,a.amount_out,a.trans_id")->withAttr("fees", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
			return $value;
		})->withAttr("sale_id", function ($value) use($sale) {
			return $sale[$value] ?? null;
		})->withAttr("type", function ($value) {
			if ($value == "product") {
				return "host";
			} else {
				return $value;
			}
		})->order(in_array($order, ["id", "create_time"], true) ? "a." . $order : $order, $sort)
			->order("a.id", $sort)->page($page)->limit($limit)->select()->toArray();
		$pageAmount = "0.00";
		foreach ($rows as &$value) {
			$pageAmount = bcadd($pageAmount, bcsub($value["amount_in"], $value["amount_out"], 2), 2);
			$value["type_zh"] = config("invoice_type")[$value["type"]] ?? null;
		}
		unset($value);
		$counts = $transactions()->field("a.currency")
			->fieldRaw("COUNT(*) AS entries, SUM(a.amount_in) AS amount_in, SUM(a.amount_out) AS amount_out, SUM(a.fees) AS fees")
			->group("a.currency")->select()->toArray();
		$count = array_sum(array_column($counts, "entries"));
		$amounts = array_column($counts, null, "currency");
		$currencies = ThinkDbBridge::name("currencies")->field("code,prefix,suffix,default")->select()->toArray();
		$currency_code = null;
		$amount_in_totals = $pageAmount;
		$total = [];
		foreach ($currencies as $item) {
			$currency = $amounts[$item["code"]] ?? [];
			$amount_in = bcadd((string) ($currency["amount_in"] ?? 0), "0", 2);
			$amount_out = bcadd((string) ($currency["amount_out"] ?? 0), "0", 2);
			$fees = bcadd((string) ($currency["fees"] ?? 0), "0", 2);
			$surplus = bcsub(bcsub($amount_in, $amount_out, 2), $fees, 2);
			$total[$item["code"]] = array_map(static fn ($amount) => $item["prefix"] . $amount . $item["suffix"],
				compact("amount_in", "amount_out", "fees", "surplus"));
			if ($item["default"] == 1 && $currency_code === null) {
				$currency_code = $item["code"];
				$amount_in_totals = $item["prefix"] . $pageAmount . $item["suffix"];
			}
		}
		$pages = ["total" => $count];
		return jsonrule(["data" => $rows, "page" => $pages, "count" => $total, "amount_in_totals" => $amount_in_totals, "currency_id" => $currency_code, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * @title 获取新增必要数据
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/accounts/create
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @method get
	 * @return .users:用户列表
	 * @return .currency:货币
	 * @return .gateways:网关
	 * @throws
	 */
	public function create()
	{
		$params = $this->request->param();
		$currency = (new \app\common\logic\Currencies())->getCurrencies("id,code");
		$gateways = gateway_list();
		if (isset($params["uid"]) && !!intval($params["uid"])) {
			$users = [];
			foreach ($users as $key => $user) {
				$users[$key]["invoices"] = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $user["id"])->column("id");
				array_unshift($users[$key]["invoices"], lang("NULL"));
			}
		} else {
			$users = [];
			foreach ($users as $key => $user) {
				$users[$key]["invoices"] = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $user["id"])->column("id");
				array_unshift($users[$key]["invoices"], lang("NULL"));
			}
		}
		$data = ["users" => $users, "currency" => $currency, "gateways" => $gateways];
		return jsonrule(["data" => $data, "status" => 200]);
	}
	/**
	 * @title 获取用户对应账单
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/accounts/createinvoice
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @method get
	 * @return .invoice:用户列表
	 * @throws
	 */
	public function createInvoice()
	{
		$params = $this->request->param();
		if (intval($params["uid"] ?? 0) <= 0) {
			return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $params["uid"])->column("id");
		$invoices = array_merge(["无"], $invoices);
		return jsonrule(["data" => $invoices, "status" => 200]);
	}
	/**
	 * @title 新增流水
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url admin/accounts
	 * @method post
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @param .name:pay_time type:int require:1  other: desc:时间
	 * @param .name:description type:string require:0  other: desc:描述(描述和账单编号二选一必填)
	 * @param .name:trans_id type:string require:0  other: desc:付款流水号
	 * @param .name:invoice_id type:int require:0  other: desc:账单编号
	 * @param .name:gateway type:string require:0  other: desc:付款方式[name]
	 * @param .name:amount_in type:float require:0  other: desc:收入
	 * @param .name:fees type:string require:0  other: desc:费用
	 * @param .name:amount_out type:float require:0  other: desc:支出
	 * @param .name:currency type:float require:0  other: desc:货币类型[code]
	 * @param .name:refund type:int require:0  other: desc:退款至余额(1or0)
	 * @return
	 * @throws
	 */
	public function save()
	{
		$param = request()->only(["uid", "currency", "pay_time", "description", "trans_id", "invoice_id", "gateway", "amount_in", "fees", "amount_out", "refund"]);
		$validate = new \app\admin\validate\AccountValidate();
		if (!$validate->scene("save")->check($param)) {
			return jsonrule(["status" => 400, "msg" => $validate->getError()]);
		}
		if (empty($param["description"]) && empty($param["trans_id"])) {
			return jsonrule(["status" => 400, "msg" => "描述和付款流水号必填其一"]);
		}
		$param += ["amount_in" => 0, "amount_out" => 0, "fees" => 0, "invoice_id" => 0, "refund" => 0, "trans_id" => "", "description" => "", "currency" => "", "gateway" => ""];
		$res = null;
		$param["pay_time"] = intval($param["pay_time"]);
		if ($param["amount_in"] || $param["amount_out"] || $param["fees"]) {
			if (isset($param["invoice_id"]) && !!intval($param["invoice_id"])) {
				$invoice_id = intval($param["invoice_id"]);
				$res = db("invoices")->where("id", $invoice_id)->find();
				if (!$res) {
					return jsonrule(["status" => 400, "msg" => "不存在的账单"]);
				}
			}
			if (!empty($param["refund"]) && $res) {
				return jsonrule(["status" => 400, "msg" => "退款至余额不能选择账单"]);
			}
			if (!empty($param["refund"])) {
				if ($param["amount_out"] > 0 || $param["fees"] > 0) {
					return jsonrule(["status" => 400, "msg" => "选择退款至余额时，收入或者手续费金额不能大于0"]);
				}
				if ($param["amount_in"] <= 0) {
					return jsonrule(["status" => 400, "msg" => "选择退款至余额时，支出必须大于0"]);
				}
			}
			$currency_exist = \App\Support\ThinkDbBridge::name("currencies")->where("code", $param["currency"])->count();
			if ($currency_exist <= 0) {
				return jsonrule(["status" => 400, "msg" => "错误的货币"]);
			}
			$param["create_time"] = time();
			$trans_id = $param["trans_id"];
			$credit = $param["amount_in"];
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$accont = \App\Support\ThinkDbBridge::name("accounts")->insertGetId($param);
				active_log_final(sprintf($this->lang["Account_admin_add"], $accont, $param["uid"], $param["invoice_id"], $param["trans_id"]), $param["uid"]);
				if (!empty($param["refund"])) {
					\App\Support\ThinkDbBridge::name("clients")->where("id", $param["uid"])->setInc("credit", $credit);
					credit_log(["uid" => $param["uid"], "desc" => $param["description"] . "{交易流水编号： {$trans_id}}", "amount" => $credit]);
				}
				\App\Support\ThinkDbBridge::commit();
				return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ACOUNT_REQUIRE")]);
	}
	/**
	 * @title 流水表详情
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url admin/accounts/:id
	 * @method get
	 * @param .name:id type:int require:1  other: desc:流水id
	 * @return .uid:客户ID
	 * @return .currency:货币
	 * @return .gateway:支付网关
	 * @return .pay_time:时间
	 * @return .descripttion:描述
	 * @return .amount_in:收入
	 * @return .fees:费用
	 * @return .amount_out:支出
	 * @return .invoice_id:账单id
	 * @return .trans_id:付款流水号
	 * @throws
	 */
	public function read($id)
	{
		$res = db("accounts")->where("id", $id)->find();
		if (!$res) {
			return jsonrule(["status" => 400, "msg" => "流水记录不存在"]);
		}
		$gateways = gateway_list();
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $res["uid"])->column("id");
		array_unshift($invoices, lang("NULL"));
		return jsonrule(["stauts" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $res, "gateway" => $gateways, "invoices" => $invoices]);
	}
	/**
	* @title 更新流水表详情
	* @description 接口说明:
	* @author 上官🔪
	* @url admin/accounts/:id
	* @method put
	* @param .name:id type:int require:1  other: desc:流水id
	@param .name:currency type:string require:0  other: desc:货币
	* @param .name:gateway type:string require:0  other: desc:网关
	* @param .name:pay_time type:int require:0  other: desc:时间
	* @param .name:amount_in type:int require:0  other: desc:收入
	* @param .name:fees type:int require:0  other: desc:费用
	* @param .name:amount_out type:int require:0  other: desc:支出
	* @param .name:invoice_id type:int require:0  other: desc:账单id
	* @param .name:trans_id type:int require:0  other: desc:付款流水号
	* @return .data:1or0
	* @throws
	*/
	public function update($id)
	{
		$data = request()->only(["uid", "gateway", "pay_time", "description", "amount_in", "fees", "amount_out", "invoice_id", "trans_id"]);
		$validate = new \app\admin\validate\AccountValidate();
		if (!$validate->check($data)) {
			return jsonrule($validate->getError(), 400);
		}
		$data["update_time"] = time();
		$resaccounts = DB::transaction(function () use ($id, $data) {
			$entry = DB::table('accounts')->where('id', $id)->lockForUpdate()->first();
			if (!$entry || !$this->mayAccessClientIds([$entry->uid, $data['uid'] ?? $entry->uid])
				|| InvoiceRefundAmount::protectsEntry((int) $entry->id, (int) $entry->refund, (int) $entry->invoice_id)) {
				return null;
			}
			DB::table('accounts')->where('id', $entry->id)->update($data);
			return (array) $entry;
		});
		if ($resaccounts !== null) {
			$data += array_intersect_key($resaccounts, array_flip(["uid", "gateway", "pay_time", "description", "amount_in", "fees", "amount_out", "invoice_id", "trans_id"]));
			$dec = "";
			if ($data["invoice_id"] != $resaccounts["invoice_id"]) {
				$dec .= "账单编号由“" . $resaccounts["invoice_id"] . "”修改为“" . $data["invoice_id"] . "”，";
			}
			if ($data["update_time"] != $resaccounts["update_time"]) {
				if (empty($resaccounts["update_time"]) || $resaccounts["update_time"] == 0) {
					$time = "";
				} else {
					$time = date("Y-m-d H:i:s", $resaccounts["update_time"]);
				}
				$dec .= "支付时间由“" . $time . "”修改为“" . date("Y-m-d H:i:s", $data["update_time"]) . "”，";
			}
			if ($data["trans_id"] != $resaccounts["trans_id"]) {
				$dec .= "付款流水号由“" . $resaccounts["trans_id"] . "”修改为“" . $data["trans_id"] . "”，";
			}
			if ($data["gateway"] != $resaccounts["gateway"]) {
				$arr = ["AliPay" => "支付宝支付", "WxPay" => "微信支付", "GlobalAliPay" => "支付宝国际支付"];
				$dec .= "支付方式由“" . ($arr[$resaccounts["gateway"]] ?? $resaccounts["gateway"]) . "”修改为“" . ($arr[$data["gateway"]] ?? $data["gateway"]) . "”，";
			}
			if ($data["amount_in"] != $resaccounts["amount_in"]) {
				$dec .= "收入由“" . $resaccounts["amount_in"] . "”修改为“" . $data["amount_in"] . "”，";
			}
			if ($data["amount_out"] != $resaccounts["amount_out"]) {
				$dec .= "支出由“" . $resaccounts["amount_out"] . "”修改为“" . $data["amount_out"] . "”，";
			}
			if ($data["fees"] != $resaccounts["fees"]) {
				$dec .= "手续费由“" . $resaccounts["fees"] . "”修改为“" . $data["fees"] . "”，";
			}
			if (empty($dec)) {
				$dec .= "什么都没修改";
			}
			active_log_final(sprintf($this->lang["Account_admin_update"], $id, $data["uid"], $data["invoice_id"], $dec), $data["uid"]);
			unset($dec);
			return jsonrule(["status" => 200, "msg" => \lang("UPDATE SUCCESS")], 200);
		} else {
			return jsonrule(["status" => 400, "msg" => \lang("UPDATE FAIL")], 400);
		}
	}
	/**
	 * @title 删除流水
	 * @description 接口说明:
	 * @author 上官🔪
	 * @url /admin/accounts/:id
	 * @method delete
	 * @param .status:id type:int require:0  other: desc:
	 * @throws
	 */
	public function delete($id)
	{
		$ids = request()->input('ids', [$id]);
		if (!is_array($ids) || !$ids) {
			return jsonrule(['status' => 400, 'msg' => lang('ID_ERROR')]);
		}
		foreach ($ids as $entryId) {
			if ((!is_int($entryId) && !is_string($entryId)) || !ctype_digit((string) $entryId) || (int) $entryId <= 0) {
				return jsonrule(['status' => 400, 'msg' => lang('ID_ERROR')]);
			}
		}
		$ids = array_unique(array_map('intval', $ids));
		return DB::transaction(function () use ($ids) {
			$entries = DB::table('accounts')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
			if ($entries->count() !== count($ids) || !$this->mayAccessClientIds($entries->pluck('uid')->all())) {
				return jsonrule(['status' => 400, 'msg' => lang('DELETE FAIL')]);
			}
			foreach ($entries as $entry) {
				if (InvoiceRefundAmount::protectsEntry((int) $entry->id, (int) $entry->refund, (int) $entry->invoice_id)) {
					return jsonrule(['status' => 400, 'msg' => '退款流水及涉及退款或超收返还的收款流水不可删除']);
				}
			}
			DB::table('accounts')->whereIn('id', $ids)->delete();
			foreach ($entries as $entry) {
				active_log_final(sprintf($this->lang['Account_admin_delete'], $entry->id, $entry->uid, $entry->invoice_id, $entry->trans_id), $entry->uid);
			}
			return jsonrule(['status' => 200, 'msg' => lang('DELETE SUCCESS')]);
		});
	}

	/**
	 * @title 流水搜索
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function search()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（流水搜索）"]);
	}

}
