<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

/** Invoice search, page subtotals, and overall totals. */
final class AdminInvoiceSearchBeforeAggregate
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
            return $invoice_payment_status[$value];
        })->withAttr("type", function ($value) use($type_arr) {
            return $type_arr[$value];
        })->withAttr("sale_id", function ($value) use($sale) {
            return $sale[$value];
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
        $count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->field("c.username,i.id,i.id as url,i.uid,i.invoice_num,i.create_time,i.due_time,i.subtotal,i.subtotal as sub,i.total,cu.prefix,cu.suffix,i.status,i.payment,i.credit,i.type,c.sale_id")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $count->whereIn("c.id", $this->context->scope->str);
        }
        $count = $count->where("i.delete_time", 0)->where($where)->count();
        $sums1 = 0;
        foreach ($rows as $key => $value) {
            $sums1 = bcadd($value["sub"], $sums1);
        }
        $rows1 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->field("c.username,i.id,i.uid,i.invoice_num,i.create_time,i.due_time,i.subtotal,cu.prefix,cu.suffix,i.status,i.payment,i.credit,i.type,i.paid_time")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->where(function (\think\db\Query $query) use($param, $value) {
            foreach ($param as $v) {
                $query->where($v, "like", "%{$value}%");
            }
        });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $rows1->whereIn("c.id", $this->context->scope->str);
        }
        $rows1 = $rows1->where("i.delete_time", 0)->where($where)->select();
        $sums2 = 0;
        foreach ($rows1 as $key => $value) {
            $sums2 = bcadd($value["subtotal"], $sums2);
        }
        return ["data" => $rows, "price" => $sums1, "totalprice" => $sums2, "count" => $count];
    }
}
