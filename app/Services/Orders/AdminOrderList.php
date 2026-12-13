<?php

namespace App\Services\Orders;

use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\DB;

class AdminOrderList
{
    public function __construct(
        private readonly AdminOrderHosts $hosts,
        private readonly AdminOrderCommissionCalculator $commissions,
    ) {
    }

    public function listing(array $params, int|string $page, int|string $limit, ?string $order, string $sort, ?array $clientIds): array
    {
        $totals = $this->orderListQuery($params, $clientIds)->fieldRaw("COUNT(*) AS row_count, SUM(o.amount) AS total_amount")->find();
        $price_total = $totals["total_amount"] === null ? 0 : (float) $totals["total_amount"];
        $gateways = gateway_list1("gateways", 0);
        $query = $this->orderListQuery($params, $clientIds)
            ->leftJoin("currencies cu", "cu.id=c.currency")->leftJoin("user u", "u.id=c.sale_id")
            ->field("o.notes as order_notes,i.type,i.subtotal,c.username,c.companyname,c.notes,o.id,o.uid,c.sale_id,o.status,o.ordernum,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,o.create_time,o.invoiceid,o.amount,o.amount as am,o.payment,cu.prefix,cu.suffix,u.user_nickname,i.delete_time,i.payment as i_payment");
        $upgradeId = DB::table("upgrades")->selectRaw("MIN(id)")->whereColumn("order_id", DB::raw("o.id"));
        $query->getBuilder()->selectSub($upgradeId, "upid");
        $rows = $this->orderListPage($query, $page, $limit, $order, $sort)->withAttr("payment", function ($value, $data) use($gateways) {
            $i_value = $data["i_payment"] ?: $value;
            if ($data["i_status"] == "Paid") {
                if ($data["use_credit_limit"] == 1) {
                    return "信用额支付";
                } else {
                    if ($data["sub"] == $data["credit"]) {
                        return "余额支付";
                    } else {
                        if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
                            foreach ($gateways as $v) {
                                if ($v["name"] == $i_value) {
                                    return "部分余额支付+" . $v["title"];
                                }
                            }
                        } else {
                            foreach ($gateways as $v) {
                                if ($v["name"] == $i_value) {
                                    return $v["title"];
                                }
                            }
                        }
                    }
                }
            } else {
                foreach ($gateways as $v) {
                    if ($v["name"] == $i_value) {
                        return $v["title"];
                    }
                }
            }
        })->withAttr("amount", function ($value, $data) {
            return $data["prefix"] . $value . $data["suffix"];
        })->select()->toArray();
        $previewLimit = $this->hosts->previewLimit($params);
        $order_status = config("order_status");
        $invoice_payment_status = config("invoice_payment_status");
        $price_total_page = 0;
        $rows_filter = [];
        $hostsByOrder = $this->hosts->listing($rows, $previewLimit, hostOwners: $clientIds);
        foreach ($rows as $row) {
            $row["order_notes"] = $row["order_notes"] ?: "";
            if (!isset($rows_filter[$row["id"]])) {
                $price_total_page = bcadd($row["am"], $price_total_page, 2);
                $invoice_status = $row["i_status"];
                $hosts = $hostsByOrder[$row["id"]];
                $row["hosts"] = $hosts["list"];
                if ($previewLimit !== null) {
                    $row["hosts_count"] = $hosts["count"];
                    $row["hosts_has_more"] = $hosts["count"] > count($hosts["list"]);
                }
                $row["order_status"] = $order_status[$row["status"]];
                if (empty($row["invoiceid"]) || empty($invoice_status)) {
                    $row["pay_status"] = ["name" => lang("NO_INVOICE"), "color" => "#808080"];
                    $row["pay_status_tmp"] = "0";
                } else {
                    if ($row["delete_time"] > 0) {
                        $row["pay_status"] = ["name" => lang("账单已删除"), "color" => "#808080"];
                        $row["pay_status_tmp"] = "0";
                    } else {
                        $row["pay_status"] = $invoice_payment_status[$invoice_status];
                        $row["pay_status_tmp"] = $invoice_status;
                    }
                }
                $rows_filter[$row["id"]] = $row;
            }
        }
        $rows = array_values($rows_filter);
        $count = (int) $totals["row_count"];
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows, "count" => $count, "price_total" => $price_total, "price_total_page" => $price_total_page];
    }

    public function commission(array $params, int|string $page, int|string $limit, ?string $order, string $sort, ?array $clientIds, callable $getLadder): array
    {
        $gateways = gateway_list("gateways", 0);
        $query = $this->orderListQuery($params, $clientIds)->leftJoin("currencies cu", "cu.id=c.currency")
            ->field("i.status,i.type,o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount as am,i.use_credit_limit,i.invoice_id");
        $rows = $this->orderListPage($query, $page, $limit, $order, $sort)->withAttr("payment", function ($value) use($gateways) {
            foreach ($gateways as $v) {
                if ($v["name"] == $value) {
                    return $v["title"];
                }
            }
        })->withAttr("amount", function ($value, $data) {
            return $data["prefix"] . $value . $data["suffix"];
        })->select()->toArray();
        $total = $this->orderListQuery($params, $clientIds)->fieldRaw("SUM(o.amount) AS total_amount")->find()["total_amount"];
        $sums1 = $total === null ? 0 : bcadd((string) $total, "0", 2);
        $commissions = $this->commissions->calculate($rows, $getLadder);
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")] + $commissions + ["totalprice" => $sums1];
    }

    public function forHostPage(int $orderId, ?array $clientIds): ?array
    {
        $query = $this->orderListQuery([], $clientIds)->where("o.id", $orderId)
            ->leftJoin("currencies cu", "cu.id=c.currency")
            ->field("o.id,o.uid,i.type,i.subtotal,cu.prefix,cu.suffix");
        $query->getBuilder()->selectSub(DB::table("upgrades")->selectRaw("MIN(id)")
            ->whereColumn("order_id", DB::raw("o.id")), "upid");
        return $query->find();
    }

    private function orderListQuery(array $params, ?array $clientIds): ThinkQueryBuilder
    {
        $query = ThinkDbBridge::name("orders")->alias("o")
            ->leftJoin("clients c", "o.uid=c.id")->leftJoin("invoices i", "o.invoiceid=i.id")
            ->where("o.delete_time", 0)
            ->where("o.create_time", ">=", $params["start_time"] ?? 0)
            ->where("o.create_time", "<=", $params["end_time"] ?? time());

        foreach (["id" => "o.id", "amount" => "o.amount", "username" => "c.username", "ordernum" => "o.ordernum", "status" => "o.status"] as $parameter => $column) {
            if (isset($params[$parameter])) {
                $query->where($column, "like", "%{$params[$parameter]}%");
            }
        }
        if (isset($params["uid"])) {
            $query->where("c.id", $params["uid"]);
        }
        if (!empty($params["product_name"])) {
            $matchingOrders = DB::table("host as product_host")
                ->join("products as matched_product", "matched_product.id", "=", "product_host.productid")
                ->where("matched_product.name", $params["product_name"])->select("product_host.orderid");
            $query->getBuilder()->whereIn(DB::raw("o.id"), $matchingOrders);
        }
        if (!empty($params["payment"])) {
            match ($params["payment"]) {
                "creditLimitPay" => $query->where("i.use_credit_limit", 1),
                "creditPay" => $query->where("i.credit", ">", 0),
                default => $query->where("o.payment", $params["payment"]),
            };
        }
        if (!empty($params["sale_id"])) {
            $query->where("c.sale_id", $params["sale_id"]);
        }
        if ($clientIds !== null) {
            $query->whereIn("c.id", $clientIds);
        }
        $payStatus = $params["pay_status"] ?? "";
        if ($payStatus === 0 || $payStatus === "0") {
            $query->where("o.invoiceid", 0);
        } elseif ($payStatus !== "") {
            $query->where("i.status", $payStatus);
        }

        return $query;
    }

    private function orderListPage(ThinkQueryBuilder $query, int|string $page, int|string $limit, ?string $order, string $sort): ThinkQueryBuilder
    {
        $column = match ($order) {
            null, "", "id" => "o.id",
            "client_id" => "o.uid",
            default => "o." . $order,
        };
        $query->page($page)->limit($limit)->order($column, $sort);
        if ($column !== "o.id") {
            $query->order("o.id", $sort);
        }
        return $query;
    }
}
