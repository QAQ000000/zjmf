<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use App\Http\Controllers\Admin\OrderController;

/** Advanced order rows and commission previews sharing the same scoped query. */
final class AdminOrderSearchBeforeBatch
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchOrders_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $gateways = gateway_list();
        $rows = $this->advancedOrderQuery($value, $key, $flag)->fieldRaw("LENGTH(substring_index(" . $key[0] . ",?,1)) as order1,LENGTH(" . $key[0] . ") as order2,c.username,c.companyname,o.id,o.id as url,o.uid,c.sale_id,o.status,o.ordernum,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,o.create_time,o.invoiceid,o.amount,o.amount as am,o.payment,cu.prefix,cu.suffix,u.user_nickname", [is_array($value) ? implode(",", $value) : $value])->withAttr("payment", function ($value, $data) use($gateways) {
            if ($data["i_status"] == "Paid") {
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
        })->withAttr("amount", function ($value, $data) {
            return $data["prefix"] . $value . $data["suffix"];
        })->withAttr("url", function ($value, $data) {
            $url = "#/order-detail?id=" . $value;
            return $url;
        });
        $rows = $rows->order("order1,order2")->order("o.create_time", "desc")->order("o.id", "desc")
            ->page($page)->limit($limit)->select()->toArray();
        $price_total = $this->advancedOrderQuery($value, $key, $flag)->sum("o.amount");
        $billingcycle = config("billing_cycle");
        $order_status = config("order_status");
        $invoice_payment_status = config("invoice_payment_status");
        $price_total_page = 0;
        foreach ($rows as $k => $row) {
            $price_total_page = bcadd($row["am"], $price_total_page, 2);
            $invoices = \App\Support\ThinkDbBridge::name("invoices")->field("status,type,subtotal")->where("id", $row["invoiceid"])->where("delete_time", 0)->find();
            $invoice_status = $invoices["status"] ?? "";
            $invoice_type = $invoices["type"] ?? "";
            $exist_upgrade_order = \App\Support\ThinkDbBridge::name("upgrades")->where("order_id", $row["id"])->find();
            if (!empty($exist_upgrade_order)) {
                $invoice_type = "upgrade";
            }
            $hosts = [];
            if ($invoice_type == "zjmf_flow_packet") {
                $hosts[] = ["hostid" => 0, "name" => "流量包", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
            } elseif ($invoice_type == "zjmf_reinstall_times") {
                $hosts[] = ["hostid" => 0, "name" => "重装次数", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
            } else {
                $hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("upgrades u", "u.relid = a.id")->leftJoin("cancel_requests cr", "cr.relid = a.id")->field("cr.type,cr.reason,a.initiative_renew,a.id as hostid,b.id as invoice_type,b.name,a.domain,a.dedicatedip,a.billingcycle,a.firstpaymentamount,a.productid")->distinct(true)->where(function (\think\db\Query $query) use($row) {
                    $query->where("a.orderid", $row["id"]);
                    $query->whereOr("u.order_id", $row["id"]);
                })->withAttr("billingcycle", function ($value) use($billingcycle) {
                    return $billingcycle[$value];
                })->withAttr("firstpaymentamount", function ($value) use($row) {
                    return $row["prefix"] . $value . $row["suffix"];
                })->withAttr("invoice_type", function ($value, $data) use($invoice_type) {
                    if ($invoice_type == "upgrade") {
                        return "upgrade";
                    } else {
                        return "";
                    }
                })->order("a.id", "desc")->select()->toArray();
                foreach ($hosts as $k1 => $v1) {
                    if (!empty($v1["type"])) {
                        if ($v1["type"] == "Immediate") {
                            $v1["type"] = "立即停用";
                        } else {
                            $v1["type"] = "到期时停用";
                        }
                        $hosts[$k1]["cancel_list"] = ["type" => $v1["type"], "reason" => $v1["reason"]];
                    }
                }
            }
            $rows[$k]["hosts"] = $hosts;
            $rows[$k]["order_status"] = $order_status[$row["status"]];
            if (empty($row["invoiceid"]) || empty($invoice_status)) {
                $rows[$k]["pay_status"] = ["name" => lang("NO_INVOICE"), "color" => "#2F4F4F"];
                $rows[$k]["pay_status_tmp"] = "0";
            } else {
                $rows[$k]["pay_status"] = $invoice_payment_status[$invoice_status];
                $rows[$k]["pay_status_tmp"] = $invoice_status;
            }
        }
        $count = $this->advancedOrderQuery($value, $key, $flag)->count("o.id");
        return ["data" => $rows, "count" => $count, "price_total" => $price_total, "price_total_page" => $price_total_page];
    }

    public function searchOrderspost_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = $page ?? config("page");
        $limit = $limit ?? config("limit");
        $rows = $this->advancedOrderQuery($value, $key, $flag)
            ->fieldRaw("LENGTH(substring_index(" . $key[0] . ",?,1)) as order1,LENGTH(" . $key[0] . ") as order2,
				o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount as am", [is_array($value) ? implode(",", $value) : $value])
            ->order("order1,order2")->order("o.create_time", "desc")->order("o.id", "desc")
            ->page($page)->limit($limit)->select()->toArray();
        $amount = $this->advancedOrderQuery($value, $key, $flag)->fieldRaw("SUM(o.amount) AS amount")->find()["amount"];
        $sums1 = $amount === null ? 0 : bcadd((string) $amount, "0", 2);
        $sums = 0;
        foreach ($rows as $k => &$row) {
            $sums = bcadd($row["am"], $sums, 2);
            $invoices = \App\Support\ThinkDbBridge::name("invoices")->field("status,type")->where("id", $row["invoiceid"])->where("delete_time", 0)->find();
            $invoice_status = $invoices["status"] ?? "";
            $invoice_type = $invoices["type"] ?? "";
            $row["type"] = $invoice_type;
            if ($invoice_type == "upgrade") {
                $hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->leftJoin("upgrades u", "u.relid = a.id")->field("a.id as hostid,b.name,a.billingcycle,u.id as upid,a.firstpaymentamount,a.productid,d.bates,d.renew_bates,d.upgrade_bates,d.is_renew,d.updategrade")->distinct(true)->where(function (\think\db\Query $query) use($row) {
                    $query->where("a.orderid", $row["id"]);
                    $query->whereOr("u.order_id", $row["id"]);
                })->withAttr("billingcycle", function ($value) {
                    return config("billing_cycle")[$value] ?? $value;
                })->withAttr("firstpaymentamount", function ($value) use($row) {
                    return $row["prefix"] . $value . $row["suffix"];
                })->withAttr("name", function ($value, $data) use($invoice_type) {
                    if ($invoice_type == "upgrade") {
                        return "[升降级]" . $value;
                    } else {
                        return $value;
                    }
                })->order("a.id", "desc")->select()->toArray();
            } else {
                $hosts = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftJoin("invoice_items im", "im.invoice_id = i.id")->leftJoin("host a", "a.id = im.rel_id")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->field("a.id as hostid,b.name,a.billingcycle,a.firstpaymentamount")->field("a.productid,d.bates,d.renew_bates,d.upgrade_bates,d.is_renew,d.updategrade")->distinct(true)->where("i.id", $row["invoiceid"])->withAttr("billingcycle", function ($value) {
                    return config("billing_cycle")[$value] ?? $value;
                })->withAttr("firstpaymentamount", function ($value) use($row) {
                    return $row["prefix"] . $value . $row["suffix"];
                })->withAttr("name", function ($value, $data) use($invoice_type) {
                    if ($invoice_type == "upgrade") {
                        return "[升降级]" . $value;
                    } else {
                        return $value;
                    }
                })->where("i.delete_time", 0)->order("a.id", "desc")->select()->toArray();
            }
            $sum = 0;
            $sum1 = 0;
            $refund = 0;
            $refund1 = 0;
            $wheres = [["type", "neq", "renew"]];
            $order = new OrderController();
            $ladder = $order->getLadder($row["sale_id"]);
            $rows[$k]["ladder"] = $ladder;
            if ($invoice_status == "Paid") {
                foreach ($hosts as $val) {
                    if ($val["updategrade"] == 1 && !empty($val["upid"])) {
                        $nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["upid"])->where("type", "upgrade")->where($wheres)->sum("amount");
                        $sum = bcadd(bcmul($val["upgrade_bates"] / 100, $nums, 4), $sum, 4);
                    } else {
                        if (!empty($val["upid"])) {
                            $nums = 0.0;
                        } else {
                            $nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["hostid"])->where("invoice_id", $row["invoiceid"])->where($wheres)->sum("amount");
                        }
                        $sum = bcadd(bcmul($val["bates"] / 100, $nums, 4), $sum, 4);
                    }
                    if (!empty($ladder["turnover"]["turnover"])) {
                        $sum1 = bcadd(bcmul($ladder["turnover"]["bates"] / 100, $nums, 4), $sum1, 4);
                    }
                }
                $amount_out = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_out")->where("invoice_id", $row["invoiceid"])->where("refund", ">", 0)->sum("amount_out");
                $bates = 0;
                foreach ($hosts as $vals) {
                    if ($vals["updategrade"] == 1 && !empty($vals["upid"])) {
                        if ($vals["upgrade_bates"] / 100 != 0) {
                            $bates = $vals["upgrade_bates"] / 100;
                            continue;
                        }
                    } else {
                        if ($vals["bates"] / 100 != 0) {
                            $bates = $vals["bates"] / 100;
                            continue;
                        }
                    }
                }
                $refund = bcmul($bates, $amount_out, 4);
                if (!empty($ladder["turnover"]["turnover"])) {
                    $refund1 = bcmul($ladder["turnover"]["bates"] / 100, $amount_out, 4);
                }
                $sum = round(bcsub($sum, $refund, 4), 2);
                if ($sum < 0) {
                    $sum = 0;
                }
                $sum1 = round(bcsub($sum1, $refund1, 4), 2);
                if ($sum1 < 0) {
                    $sum1 = 0;
                }
                if ($sum1 > 0) {
                    $rows[$k]["sum2"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
                    $sum = bcadd($sum, $sum1, 2);
                    $rows[$k]["flag"] = true;
                    $rows[$k]["sum"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
                    $rows[$k]["sum1"] = $row["prefix"] . number_format($sum1, 2, ".", "") . $row["suffix"];
                } else {
                    $rows[$k]["sum2"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
                    $rows[$k]["flag"] = true;
                    $rows[$k]["sum"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
                }
            } else {
                $rows[$k]["flag"] = false;
                $rows[$k]["sum"] = $row["prefix"] . "0.00" . $row["suffix"];
            }
        }
        return ["data" => $rows, "price" => $sums, "totalprice" => $sums1];
    }

    public function advancedOrderQuery($value, array $key, int $flag): ThinkQueryBuilder
    {
        $where = [];
        $param = [];
        if ($flag == 0) {
            $key = $key[0];
            if ($key == "o.create_time") {
                if ($value == 1) {
                    $where[] = ["o.create_time", "egt", strtotime(date("Y-m-d", time()))];
                    $where[] = ["o.create_time", "elt", strtotime(date("Y-m-d 23:59:59", time()))];
                } elseif ($value == 2) {
                    $where[] = ["o.create_time", "egt", strtotime(date("Y-m-d", time() - 259200))];
                    $where[] = ["o.create_time", "elt", strtotime(date("Y-m-d 23:59:59", time()))];
                } elseif ($value == 3) {
                    $where[] = ["o.create_time", "egt", strtotime(date("Y-m-d", time() - 604800))];
                    $where[] = ["o.create_time", "elt", strtotime(date("Y-m-d 23:59:59", time()))];
                } elseif ($value == 4) {
                    $where[] = ["o.create_time", "egt", strtotime(date("Y-m-d", time() - 2592000))];
                    $where[] = ["o.create_time", "elt", strtotime(date("Y-m-d 23:59:59", time()))];
                }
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
        $orders = ThinkDbBridge::name("orders")->alias("o")->leftJoin("clients c", "o.uid=c.id")
            ->leftJoin("currencies cu", "cu.id=c.currency")->leftJoin("user u", "u.id=c.sale_id")
            ->leftJoin("invoices i", "o.invoiceid=i.id")->where("o.delete_time", 0)->where($where)
            ->where(function (\think\db\Query $query) use ($param, $value) {
                foreach ($param as $column) {
                    $query->where($column, "like", "%{$value}%");
                }
            });
        if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
            $orders->whereIn("c.id", $this->context->scope->str);
        }

        return $orders;
    }
}
