<?php

namespace App\Services\Billing\Home;

use App\Services\Billing\Core\InvoiceRefundDisplay;
use App\Services\Logic\Menu;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class InvoiceDetails
{
    public function __construct(private readonly mixed $request) {}

	/**
	 * 显示创建资源表单页.
	 * @return \think\Response
	 */
	public function create()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = intval($this->request->uid);
		$size = input("size/d") ?? config("page_size");
		$page = input("page/d") ?? config("page_num");
		$field = input("page", "", "htmlspecialchars");
		$sort = input("page/d", "", "htmlspecialchars");
		$status = input("status", "", "htmlspecialchars");
		$data = ["page" => $page, "size" => $size, "field" => $field, "sort" => $sort, "status" => $status];
		$validate = new \app\home\validate\UserInvoiceValidate();
		if (!$validate->check($data)) {
			return jsons($validate->getError(), 400);
		}
		$where = ["uid" => $uid];
		if (input("?status")) {
			$where["i.status"] = input("status", "", "htmlspecialchars");
		}
		$rows = db("invoice_items")->where($where)->field("id,create_time,due_time,description,amount,type,rel_id")->withAttr("type", function ($value, $data) {
			if ($value == "recharge") {
				return "充值";
			} elseif ($value == "product") {
				return "购买产品";
			} elseif ($value == "renew") {
				return "续费产品";
			}
		})->page($page, $size)->order($field, $sort)->select();
		$count = $rows->count();
		$page = ["page" => $page, "size" => $size, "total" => $count, "total_page" => ceil($count / $size)];
		return jsons(["data" => $rows, "page" => $page, "status" => 200, "msg" => "ok"]);
	}
	/**
	 * @title 用户账单详情
	 * @description 接口说明:
	 * @param .name:id type:int require:1  other: desc:账单id
	 * @return invoices:账单@
	 * @invoices id:账单id  uid:用户id subtotal:总计 status:支付状态 payment:支付方式 .username:用户名
	 * @return host:账单项目@
	 * @host num:产品id@ type:类型 description:描述 amount:金额
	 * @throws
	 * @author 上官磨刀
	 * @url /invoices/:id
	 * @method get
	 */
	public function read($id)
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = intval($this->request->uid);
		$where = ["i.uid" => $uid, "i.id" => $id];
		$row = db("invoices")->alias("i")->join("clients c", "c.id=i.uid")->field("i.id,i.uid,c.username,i.create_time,i.due_time,i.payment,i.credit,i.subtotal,i.status,i.payment,c.username,c.country,c.province,c.city")->where($where)->find();
		if (empty($row)) {
			return jsons(["status" => 400, "msg" => "不存在的订单!"], 400);
		}
		$host = db("invoice_items")->field("id,rel_id,type,description,amount")->where("invoice_id", $row["id"])->select();
		$hosts = [];
		foreach ($host as $k => $v) {
			if (isset($hosts[$v["rel_id"]])) {
				array_push($hosts[$v["rel_id"]], $v);
			} else {
				$hosts[$v["rel_id"]][] = $v;
			}
		}
		$rows = ["invoices" => $row, "host" => $hosts];
		return jsons(["data" => $rows, "status" => 200, "msg" => "ok"]);
	}
	/**
	 * @title 账单详情
	 * @description 接口说明:账单详情
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @return  payee:收款人
	 * @return  detail:账单详情@
	 * @detail  username:用户名
	 * @detail  companyname:公司名
	 * @detail  status:支付状态
	 * @detail  paid_time:支付时间
	 * @detail  payment:支付方式
	 * @detail  subtotal:总计
	 * @detail  total:小计
	 * @detail  credit:余额
	 * @return  invoice_items:账单子项@
	 * @invoice_items  type:类型
	 * @invoice_items  description:描述
	 * @invoice_items  amount:金额
	 * @throws
	 * @author wyh
	 * @time 2020-11-26
	 * @url /get_invoices_detail
	 * @method GET
	 */
	public function getInvoicesDetail()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$items = config("invoice_type");
		$uid = $this->request->uid;
		$params = $this->request->param();
		$id = intval($params["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$tmp = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $id)->where("delete_time", 0)->where("is_delete", 0)->find();
		if (empty($tmp)) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$detail = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("b.username,b.companyname,a.status,a.status as status_zh,a.paid_time,a.payment,a.payment as payment_zh,a.subtotal,a.total,a.credit,a.id,a.url,b.phonenumber,a.create_time,a.use_credit_limit")->leftJoin("clients b", "a.uid = b.id")->where("a.id", $id)->where("a.uid", $uid)->withAttr("status_zh", function ($value, $data) use($invoice_payment_status) {
			return ($invoice_payment_status[$data["status"]] ?? "") ?: "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $data["payment"]) {
					return $v["title"];
				}
				if ($data["subtotal"] == $data["credit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "余额支付";
				}
				if (1 == $data["use_credit_limit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "信用额支付";
				}
			}
			return "";
		})->withAttr("credit", function ($value, $data) {
			return bcsub($data["subtotal"], $data["total"], 2);
		})->find();
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("type,description,description2,amount,type as type_zh,rel_id")->where("invoice_id", $id)->where("uid", $uid)->withAttr("type_zh", function ($value, $data) use($items) {
			return ($items[$data["type"]] ?? "") ?: "";
		})->order("rel_id", "desc")->select()->toArray();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_out,a.fees")->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($value == $v["name"]) {
					return $v["title"];
				}
			}
			return $value;
		})->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
		$credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->field("id,create_time as pay_time,amount as amount_in,description as gateway")->withAttr("gateway", function ($value) use($id) {
			if ($value == "Credit Applied to Invoice #{$id}") {
				return lang("余额支付");
			}
			if ($value == "Credit Removed from Invoice #{$id}") {
				return lang("已移除余额");
			}
			if ($value == "Credit Applied to Renew Invoice #{$id}") {
				return lang("余额支付");
			}
		})->where("description", "like", "%Credit Applied to Invoice #{$id}")->whereOr("description", "like", "%Credit Removed from Invoice #{$id}")->whereOr("description", "like", "%Credit Applied to Renew Invoice #{$id}")->select()->toArray();
		foreach ($credit_log_uses as $k => $v) {
			$v["id"] = "";
			$v["trans_id"] = "";
			$v["fees"] = "";
			array_push($accounts, $v);
		}
		if (1 == $detail["use_credit_limit"] && ($detail["status"] == "Paid" || $detail["status"] == "Refunded")) {
			$credit_limit["id"] = "";
			$credit_limit["trans_id"] = "";
			$credit_limit["fees"] = "";
			$credit_limit["amount_in"] = $detail["subtotal"];
			$credit_limit["gateway"] = "信用额支付";
			$credit_limit["pay_time"] = $detail["paid_time"];
			array_push($accounts, $credit_limit);
		}
		[$detail] = app(InvoiceRefundDisplay::class)->append([$detail]);
		$invoice_items = $this->projectItems($invoice_items);
		$client_currency = getUserCurrency($uid);
		$data = ["payee" => configuration("company_name"), "detail" => $detail, "invoice_items" => $invoice_items, "currency" => $client_currency, "accounts" => $accounts ?? []];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

    public function projectOpenApiItems(array $items): array
    {
        return $this->projectItems($items, false);
    }

    /** Load relations once; preserve each channel's description and navigation projection. */
    private function projectItems(array $items, bool $withNavigation = true): array
    {
        if ($items === []) {
            return [];
        }
        $ids = array_values(array_unique(array_column($items, 'rel_id')));
        $hosts = DB::table('host')->whereIntegerInRaw('id', $ids)
            ->get(['id', 'productid', 'domain', 'dedicatedip'])->keyBy('id')->all();
        $navigation = $withNavigation ? (new Menu())->getOneNavs('client', null) : [];
        $groups = [];
        $productIds = [];
        $hostIds = [];
        foreach ($items as $item) {
            $host = $hosts[$item['rel_id']] ?? null;
            $pid = $host?->productid;
            if ($withNavigation && !array_key_exists((string) $pid, $groups)) {
                $groups[(string) $pid] = 1;
                foreach ($navigation as $entry) {
                    // Keep the same first-match and loose comparison as Menu::proGetNavId().
                    if (($entry['nav_type'] ?? 0) == 2 && in_array($pid, explode(',', $entry['relid'] ?? ''))) {
                        $groups[(string) $pid] = ($entry['id'] ?? null) ?: 1;
                        break;
                    }
                }
            }
            if ($item['type'] === 'host' && $host) {
                $productIds[$pid] = $pid;
                $hostIds[$host->id] = $host->id;
            }
        }
        $fields = [];
        $fieldIds = [];
        if ($productIds !== []) {
            $query = DB::table('customfields')->where('type', 'product')->whereIntegerInRaw('relid', $productIds);
            if ($withNavigation) {
                $query->orderBy('id');
            }
            $rows = $query->get(['id', 'relid', 'fieldname', 'showorder']);
            foreach ($rows as $row) {
                if ($row->showorder) {
                    $fields[$row->relid][] = $row;
                    $fieldIds[] = $row->id;
                }
            }
        }
        $values = [];
        if ($fieldIds !== []) {
            $query = DB::table('customfieldsvalues')->whereIntegerInRaw('fieldid', $fieldIds)->whereIntegerInRaw('relid', $hostIds);
            if ($withNavigation) {
                $query->orderBy('id');
            }
            $rows = $query->get(['fieldid', 'relid', 'value']);
            foreach ($rows as $row) {
                // value() used the first matching legacy value; don't replace it with the last duplicate.
                if (!array_key_exists($row->fieldid, $values[$row->relid] ?? [])) {
                    $values[$row->relid][$row->fieldid] = $row->value;
                }
            }
        }
        foreach ($items as &$item) {
            $host = $hosts[$item['rel_id']] ?? null;
            if ($withNavigation) {
                $item['groupid'] = $groups[(string) $host?->productid] ?? 1;
                $item['hid'] = $host?->id ?: 0;
            } else {
                unset($item['type_zh']);
            }
            if ($item['type'] !== 'host') {
                if (!$withNavigation) {
                    unset($item['description2']);
                }
                continue;
            }
            $details = [];
            foreach ($fields[$host?->productid] ?? [] as $field) {
                $details[] = $field->fieldname.'='.($values[$host->id][$field->id] ?? '');
            }
            $item['description'] = (!empty($item['description2']) ? $item['description2'] : $item['description'])
                ."\n".implode("\n", $details);
            if (!$withNavigation) {
                unset($item['description2']);
            }
            if ($host && $item['rel_id']) {
                $lines = explode("\n", $item['description']);
                $parts = explode('(', $lines[0]);
                $lines[0] = $parts[0].'-'.$host->domain;
                $lines[0] .= $host->dedicatedip ? '('.$host->dedicatedip.')' : '';
                if (!empty($parts[1])) {
                    $lines[0] .= '('.$parts[1];
                }
                $item['description'] = implode("\n", $lines);
            }
        }
        unset($item);
        return $items;
    }
}
