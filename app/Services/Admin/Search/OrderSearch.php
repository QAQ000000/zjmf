<?php

namespace App\Services\Admin\Search;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\DB;

/** Advanced order rows and commission previews sharing the same scoped query. */
final class OrderSearch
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
        $relations = $this->orderRelations($rows);
        $price_total_page = 0;
        foreach ($rows as $k => $row) {
            $price_total_page = bcadd($row["am"], $price_total_page, 2);
            $invoices = $relations["invoices"][$row["invoiceid"]] ?? null;
            $invoice_status = $invoices["status"] ?? "";
            $invoice_type = $invoices["type"] ?? "";
            $exist_upgrade_order = $relations["upgrades"][$row["id"]] ?? null;
            if (!empty($exist_upgrade_order)) {
                $invoice_type = "upgrade";
            }
            $hosts = [];
            if ($invoice_type == "zjmf_flow_packet") {
                $hosts[] = ["hostid" => 0, "name" => "流量包", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
            } elseif ($invoice_type == "zjmf_reinstall_times") {
                $hosts[] = ["hostid" => 0, "name" => "重装次数", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
            } else {
                $hosts = array_map(static function (array $host) use ($billingcycle, $row, $invoice_type): array {
                    $host["billingcycle"] = $billingcycle[$host["billingcycle"]];
                    $host["firstpaymentamount"] = $row["prefix"].$host["firstpaymentamount"].$row["suffix"];
                    $host["invoice_type"] = $invoice_type === "upgrade" ? "upgrade" : "";
                    return $host;
                }, $relations["hosts"][$row["id"]] ?? []);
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
        $relations = $this->orderRelations($rows, true);
        $sums = 0;
        foreach ($rows as $k => &$row) {
            $sums = bcadd($row["am"], $sums, 2);
            $invoices = $relations["invoices"][$row["invoiceid"]] ?? null;
            $invoice_status = $invoices["status"] ?? "";
            $invoice_type = $invoices["type"] ?? "";
            $row["type"] = $invoice_type;
            $source = $invoice_type === "upgrade" ? $relations["hosts"][$row["id"]] ?? [] : $relations["regular"][$row["invoiceid"]] ?? [];
            $hosts = array_map(static function (array $host) use ($row, $invoice_type): array {
                $host["billingcycle"] = config("billing_cycle")[$host["billingcycle"]] ?? $host["billingcycle"];
                $host["firstpaymentamount"] = $row["prefix"].$host["firstpaymentamount"].$row["suffix"];
                if ($invoice_type === "upgrade") {
                    $host["name"] = "[升降级]".$host["name"];
                }
                return $host;
            }, $source);
            $sum = 0;
            $sum1 = 0;
            $refund = 0;
            $refund1 = 0;
            $ladder = $relations["ladders"][$row["sale_id"]] ?? null;
            $rows[$k]["ladder"] = $ladder;
            if ($invoice_status == "Paid") {
                foreach ($hosts as $val) {
                    if ($val["updategrade"] == 1 && !empty($val["upid"])) {
                        $nums = $relations["upgrade_amounts"][$val["upid"]] ?? 0;
                        $sum = bcadd(bcmul($val["upgrade_bates"] / 100, $nums, 4), $sum, 4);
                    } else {
                        if (!empty($val["upid"])) {
                            $nums = 0.0;
                        } else {
                            $nums = $relations["amounts"][$row["invoiceid"]][$val["hostid"]] ?? 0;
                        }
                        $sum = bcadd(bcmul($val["bates"] / 100, $nums, 4), $sum, 4);
                    }
                    if (!empty($ladder["turnover"]["turnover"])) {
                        $sum1 = bcadd(bcmul($ladder["turnover"]["bates"] / 100, $nums, 4), $sum1, 4);
                    }
                }
                $amount_out = $relations["refunds"][$row["invoiceid"]] ?? 0;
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

    private function orderRelations(array $rows, bool $commission = false): array
    {
        $invoices = $upgrades = $hosts = $regular = $amounts = $upgradeAmounts = $refunds = $ladders = [];
        foreach (array_chunk($rows, 500) as $chunk) {
            $invoiceIds = array_values(array_unique(array_column($chunk, "invoiceid")));
            foreach (DB::table("invoices")->whereIn("id", $invoiceIds)->where("delete_time", 0)
                ->get(["id", "status", "type", "subtotal"]) as $invoice) {
                $invoices[$invoice->id] = (array) $invoice;
            }
            $orderIds = array_values(array_unique(array_column($chunk, "id")));
            if (!$commission) {
                foreach (DB::table("upgrades")->whereIn("order_id", $orderIds)->pluck("order_id") as $id) {
                    $upgrades[$id] = true;
                }
            }
            $targetRows = array_filter($chunk, static function ($row) use ($commission, $invoices, $upgrades): bool {
                $invoice = $invoices[$row["invoiceid"]] ?? [];
                if ($commission) {
                    return ($invoice["status"] ?? "") === "Paid" && ($invoice["type"] ?? "") === "upgrade";
                }
                return isset($upgrades[$row["id"]]) || !in_array($invoice["type"] ?? "", ["zjmf_flow_packet", "zjmf_reinstall_times"], true);
            });
            $targets = null;
            foreach (array_unique(array_column($targetRows, "id")) as $id) {
                $target = DB::query()->selectRaw("? AS order_id", [$id]);
                $targets = $targets === null ? $target : $targets->unionAll($target);
            }
            if ($targets !== null) {
                $candidateIds = array_values(array_unique(array_column($targetRows, "id")));
                $candidates = DB::table("host")->select("id")->whereIn("orderid", $candidateIds)
                    ->union(DB::table("upgrades")->select("relid as id")->whereIn("order_id", $candidateIds));
                $query = $this->hostQuery($commission)->joinSub($candidates, "candidate", "candidate.id", "=", "a.id")
                    ->joinSub($targets, "target", function ($join): void {
                        $join->on("a.orderid", "=", "target.order_id")->orOn("u.order_id", "=", "target.order_id");
                    });
                if ($commission) {
                    $fields = ["a.id as hostid", "b.name", "a.billingcycle", "u.id as upid", "a.firstpaymentamount", "a.productid",
                        "d.bates", "d.renew_bates", "d.upgrade_bates", "d.is_renew", "d.updategrade"];
                } else {
                    $fields = ["cr.type", "cr.reason", "a.initiative_renew", "a.id as hostid", "b.id as invoice_type", "b.name",
                        "a.domain", "a.dedicatedip", "a.billingcycle", "a.firstpaymentamount", "a.productid"];
                }
                $currentHosts = [];
                foreach ($query->select($fields)->addSelect("target.order_id as batch_order")->distinct()->orderBy("a.id", "desc")->get() as $host) {
                    $id = $host->batch_order;
                    unset($host->batch_order);
                    $currentHosts[$id][] = (array) $host;
                }
                $hosts = array_replace($hosts, $currentHosts);
            }
            if (!$commission) {
                continue;
            }
            $regularIds = array_values(array_filter($invoiceIds, static fn ($id) => ($invoices[$id]["status"] ?? "") === "Paid" && ($invoices[$id]["type"] ?? "") !== "upgrade"));
            $fields = ["a.id as hostid", "b.name", "a.billingcycle", "a.firstpaymentamount", "a.productid",
                "d.bates", "d.renew_bates", "d.upgrade_bates", "d.is_renew", "d.updategrade"];
            $query = DB::table("invoices as i")->leftJoin("invoice_items as im", "im.invoice_id", "=", "i.id")
                ->leftJoin("host as a", "a.id", "=", "im.rel_id")->leftJoin("products as b", "a.productid", "=", "b.id")
                ->leftJoin("sale_products as c", "c.pid", "=", "b.id")->leftJoin("sales_product_groups as d", "d.id", "=", "c.gid")
                ->whereIn("i.id", $regularIds)->where("i.delete_time", 0);
            $currentRegular = [];
            foreach ($regularIds === [] ? [] : $query->select($fields)->addSelect("i.id as batch_invoice")->distinct()->orderBy("a.id", "desc")->get() as $host) {
                $id = $host->batch_invoice;
                unset($host->batch_invoice);
                $currentRegular[$id][] = (array) $host;
            }
            $regular = array_replace($regular, $currentRegular);
            $paidIds = array_values(array_filter($invoiceIds, static fn ($id) => ($invoices[$id]["status"] ?? "") === "Paid"));
            foreach ($paidIds === [] ? [] : DB::table("invoice_items")->whereIn("invoice_id", $paidIds)->where("type", "<>", "renew")
                ->select("invoice_id", "rel_id")->selectRaw("SUM(amount) AS amount")->groupBy("invoice_id", "rel_id")->get() as $amount) {
                $amounts[$amount->invoice_id][$amount->rel_id] = (float) $amount->amount;
            }
            foreach (DB::table("accounts")->whereIn("invoice_id", $invoiceIds)->where("refund", ">", 0)
                ->select("invoice_id")->selectRaw("SUM(amount_out) AS amount")->groupBy("invoice_id")->get() as $refund) {
                $refunds[$refund->invoice_id] = (float) $refund->amount;
            }
        }
        if ($commission && $rows !== []) {
            $upgradeIds = array_values(array_unique(array_filter(array_column(array_merge(...array_values($hosts)), "upid"))));
            foreach (array_chunk($upgradeIds, 500) as $chunk) {
                foreach (DB::table("invoice_items")->whereIn("rel_id", $chunk)->where("type", "upgrade")->where("type", "<>", "renew")
                    ->select("rel_id")->selectRaw("SUM(amount) AS amount")->groupBy("rel_id")->get() as $amount) {
                    $upgradeAmounts[$amount->rel_id] = (float) $amount->amount;
                }
            }
            $ladders = $this->salesLadders(array_values(array_unique(array_column($rows, "sale_id"))));
        }
        return compact("invoices", "upgrades", "hosts", "regular", "amounts", "refunds", "ladders") + ["upgrade_amounts" => $upgradeAmounts];
    }

    private function hostQuery(bool $commission): \Illuminate\Database\Query\Builder
    {
        $query = DB::table("host as a")->leftJoin("products as b", "a.productid", "=", "b.id");
        if ($commission) {
            $query->leftJoin("sale_products as c", "c.pid", "=", "b.id")->leftJoin("sales_product_groups as d", "d.id", "=", "c.gid");
        }
        $query->leftJoin("upgrades as u", "u.relid", "=", "a.id");
        if (!$commission) {
            $query->leftJoin("cancel_requests as cr", "cr.relid", "=", "a.id");
        }
        return $query;
    }

    private function salesLadders(array $sellerIds): array
    {
        $result = [];
        foreach (array_chunk($sellerIds, 500) as $chunk) {
            $eligible = [];
            $wrap = DB::connection()->getQueryGrammar()->wrap(...);
            foreach (DB::table("user as u")->leftJoin("clients as c", "c.sale_id", "=", "u.id")
                ->whereIn("u.id", array_filter($chunk))->where("u.is_sale", 1)->whereColumn("c.sale_id", "u.id")
                ->select("u.id")->selectRaw("MAX(".$wrap("c.id").") AS client_id")->groupBy("u.id")->get() as $client) {
                if ($client->client_id > 0) {
                    $eligible[$client->id] = true;
                }
            }
            if ($eligible === []) {
                continue;
            }
            $paid = DB::table("invoices as i")->join("clients as c", "i.uid", "=", "c.id")
                ->whereIn("c.sale_id", array_keys($eligible))->where("i.status", "Paid")->where("i.paid_time", ">", strtotime(date("Y-m-01")));
            $totals = (clone $paid)->join("invoice_items as item", "item.invoice_id", "=", "i.id")->join("host as h", "h.id", "=", "item.rel_id")
                ->select("c.sale_id")->selectRaw("SUM(".$wrap("item.amount").") AS amount")->groupBy("c.sale_id")->pluck("amount", "c.sale_id");
            $refundInvoices = (clone $paid)->join("currencies as cu", "cu.id", "=", "c.currency")->select("i.id", "c.sale_id");
            $refunds = DB::table("accounts as account")->joinSub($refundInvoices, "invoice", "invoice.id", "=", "account.invoice_id")
                ->where("account.refund", ">", 0)->select("invoice.sale_id")->selectRaw("SUM(".$wrap("account.amount_out").") AS amount")
                ->groupBy("invoice.sale_id")->pluck("amount", "invoice.sale_id");
            $lower = ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->order("turnover", "desc")->select()->toArray();
            $higher = ThinkDbBridge::name("sale_ladder")->field("id,turnover,bates")->order("turnover", "asc")->select()->toArray();
            $empty = ["id" => null, "turnover" => null, "bates" => null];
            foreach ($eligible as $seller => $_) {
                $sum = round($totals[$seller] ?? 0, 2);
                if (isset($refunds[$seller])) {
                    $sum = bcsub($sum, $refunds[$seller], 2);
                }
                $now = array_values(array_filter($lower, static fn ($row) => $row["turnover"] !== null && $row["turnover"] <= $sum))[0] ?? $empty;
                $next = array_values(array_filter($higher, static fn ($row) => $row["turnover"] !== null && $row["turnover"] > $sum))[0] ?? $empty;
                $result[$seller] = ["total" => floatval($sum), "turnover" => $now, "last" => $next];
            }
        }
        return $result;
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
