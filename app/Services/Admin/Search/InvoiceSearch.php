<?php

namespace App\Services\Admin\Search;

use App\Support\ThinkDbBridge;

/** Invoice search, page subtotals, and overall totals. */
final class InvoiceSearch
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchInvoice_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $where = [];
        $param = [];
        if ($flag == 0) {
            $key = $key[0];
            if ($key == "i.paid_time") {
                $where[] = ["i.paid_time", "egt", strtotime(date("Y-m-d", $value))];
                $where[] = ["i.paid_time", "elt", strtotime(date("Y-m-d 23:59:59", $value))];
            } else {
                $where[] = [$key, "=", $value];
            }
        } elseif ($flag == 1) {
            $param = $key;
            $key = $key[0];
        } else {
            $key = $key[0];
            $where[] = [$key, "in", implode(",", $value)];
        }
        $type_arr = config("invoice_type_all");
        $gateways = gateway_list();
        $invoice_payment_status = config("invoice_payment_status");
        $sale = array_column(get_sale(), "user_nickname", "id");
        $rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->fieldRaw("LENGTH(substring_index(" . $key . ",?,1)) as order1,LENGTH(" . $key . ") as order2,c.username,i.id,i.id as url,i.uid,i.invoice_num,i.create_time,i.due_time,i.subtotal,i.subtotal as sub,i.total,cu.prefix,cu.suffix,i.status,i.payment,i.credit,i.type,i.use_credit_limit,c.sale_id,i.paid_time", [is_array($value) ? implode(",", $value) : $value])->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->withAttr("subtotal", function ($value, $data) {
            return $data["prefix"] . $value . $data["suffix"];
        })->withAttr("payment", function ($value, $data) use($gateways) {
            if ($data["status"] == "Paid") {
                if ($data["use_credit_limit"] == 1) {
                    return "信用额";
                } else {
                    if ($data["sub"] == $data["credit"]) {
                        return "余额支付";
                    } else {
                        if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
                            foreach ($gateways as $v) {
                                if ($v["name"] == $value) {
                                    return "部分余额支付+" . $v["title"];
                                }
                            }
                        } else {
                            foreach ($gateways as $v) {
                                if ($v["name"] == $value) {
                                    return $v["title"];
                                }
                            }
                        }
                    }
                }
            } else {
                foreach ($gateways as $v) {
                    if ($v["name"] == $value) {
                        return $v["title"];
                    }
                }
            }
        })->withAttr("status", function ($value) use($invoice_payment_status) {
            return $invoice_payment_status[$value] ?? $value;
        })->withAttr("type", function ($value) use($type_arr) {
            return $type_arr[$value] ?? $value;
        })->withAttr("sale_id", function ($value) use($sale) {
            return $sale[$value] ?? "";
        })->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        })->withAttr("url", function ($value, $data) {
            $url = "#/bill-detail?id=" . $value;
            return $url;
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $rows->whereIn("c.id", $this->context->scope->str);
        }
        $rows = $rows->where("i.delete_time", 0)->where($where)->order("order1,order2")->order("i.create_time", "desc")->page($page)->limit($limit)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $count->whereIn("c.id", $this->context->scope->str);
        }
        $totalsQuery = $count->where("i.delete_time", 0)->where($where)->getBuilder();
        $scale = 2;
        $totals = (clone $totalsQuery)->selectRaw("COUNT(*) AS matched_count, COUNT(i.subtotal) AS amount_count,
            SUM(TRUNCATE(i.subtotal, ?)) AS subtotal, MIN(i.subtotal) AS minimum, MAX(i.subtotal) AS maximum,
            MAX(i.subtotal <> TRUNCATE(i.subtotal, ?)) AS loses_precision", [$scale, $scale])->first();
        $count = (int) $totals->matched_count;
        $sums1 = 0;
        foreach ($rows as $row) {
            $sums1 = bcadd($row["sub"], $sums1, $scale);
        }
        $sums2 = 0;
        // Opposite signs with discarded decimals make repeated BC truncation order-sensitive.
        if ($totals->amount_count != $count || ($totals->minimum < 0 && $totals->maximum > 0 && $totals->loses_precision)) {
            foreach ((clone $totalsQuery)->selectRaw("c.username,i.id,i.uid,i.invoice_num,i.create_time,i.due_time,i.subtotal,cu.prefix,cu.suffix,i.status,i.payment,i.credit,i.type,i.paid_time")->cursor() as $row) {
                $sums2 = bcadd($row->subtotal, $sums2, $scale);
            }
        } elseif ($count > 0) {
            $sums2 = bcadd($totals->subtotal, "0", $scale);
        }
        return ["data" => $rows, "price" => $sums1, "totalprice" => $sums2, "count" => $count];
    }
}
