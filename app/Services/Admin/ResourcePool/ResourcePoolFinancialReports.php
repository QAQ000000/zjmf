<?php

namespace App\Services\Admin\ResourcePool;

use App\Support\ThinkDbBridge;

final class ResourcePoolFinancialReports
{
    public function __construct(private readonly ResourcePoolAccount $account)
    {
    }

    public function overview()
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/agentbaseinfo", [], 30, "GET");
        if ($res["status"] == 200) {
            $pids = $res["data"]["pids"] ?? [];
            $total = $this->getTotal($pids);
            $total_cost = $res["data"]["total"];
            $month = $this->getTotal($pids, strtotime(date("Y-m-01"), time()), time());
            $month_cost = $res["data"]["month"];
            $host_total = ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->whereIn("b.upstream_pid", $pids)->where("b.api_type", "zjmf_api")->where("b.zjmf_api_id", $id)->count();
            $host_active = ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->whereIn("b.upstream_pid", $pids)->where("b.api_type", "zjmf_api")->where("b.zjmf_api_id", $id)->where("a.domainstatus", "Active")->count();
            $currency = ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
            $data = ["total" => bcsub($total, $total_cost, 2), "month" => bcsub($month, $month_cost, 2), "host_total" => $host_total, "host_active" => $host_active, "currency" => $currency, "client" => [], "resource_url" => $api["hostname"] . "/credit", "grade" => $res["data"]["grade"], "refunded" => $res["data"]["refunded"]];
            $res = zjmfCurl($id, "resource/agentcredit", [], 30, "GET");
            if ($res["status"] == 200) {
                $data["client"] = $res["data"]["client"] ?: [];
            }
            return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
        }
        return jsonrule($res);
    }

    public function logs(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/agentlogs", $param, 30, "GET");
        return jsonrule($res);
    }

    private function getTotal($pids, $start = "", $end = "")
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $total = 0;
        $ids = ThinkDbBridge::name("invoices")->alias("a")->leftJoin("invoice_items b", "a.id=b.invoice_id")->leftJoin("upgrades c", "b.rel_id=c.id")->leftJoin("host d", "(b.rel_id=d.id AND b.type in ('host','renew')) OR (c.relid=d.id) AND b.type in ('upgrade')")->leftJoin("products e", "d.productid=e.id")->whereIn("e.upstream_pid", $pids)->where("e.api_type", "zjmf_api")->where("e.zjmf_api_id", $id)->column("a.id");
        $session_currency = session("currency");
        if ($session_currency) {
            $currency = $session_currency;
        } else {
            $currency = ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
            session(["currency" => $currency]);
        }
        $where = function (\think\db\Query $query) use($ids, $start, $end, $currency) {
            $query->whereIn("invoice_id", $ids)->where("delete_time", 0)->where("currency", $currency["code"]);
            if ($start && $end) {
                $query->whereBetweenTime("create_time", $start, $end);
            }
        };
        $sum = ThinkDbBridge::name("accounts")->where($where)->fieldRaw("sum(amount_in - amount_out) as total ")->find();
        $total += $sum["total"];
        if (!empty($ids[0])) {
            $apply = ThinkDbBridge::name("credit")->alias("a")->where(function (\think\db\Query $query) use($start, $end) {
                if ($start && $end) {
                    $query->where("a.create_time", ">=", $start)->where("a.create_time", "<=", $end);
                }
                $query->where("a.description", "like", "%Credit Applied to Invoice #%");
            })->whereIn("a.relid", $ids)->sum("a.amount");
            $renew_apply_total = 0;
            foreach ($ids as $v) {
                $renew_apply = ThinkDbBridge::name("credit")->alias("a")->where(function (\think\db\Query $query) use($start, $end, $v) {
                    if ($start && $end) {
                        $query->where("a.create_time", ">=", $start)->where("a.create_time", "<=", $end);
                    }
                    $query->where("a.description", "Credit Applied to Renew Invoice #{$v}");
                })->sum("a.amount") ?? 0;
                $renew_apply_total += $renew_apply;
            }
            $remove = ThinkDbBridge::name("credit")->alias("a")->where(function (\think\db\Query $query) use($start, $end) {
                if ($start && $end) {
                    $query->where("a.create_time", ">=", $start)->where("a.create_time", "<=", $end);
                }
            })->where("a.description", "like", "%Credit Removed from Invoice #%")->whereIn("a.relid", $ids)->sum("a.amount");
        } else {
            $apply = 0;
            $remove = 0;
            $renew_apply_total = 0;
        }
        $total += $apply + $remove + $renew_apply_total;
        return bcsub($total, 0, 2);
    }

    private function getEveryDayTotal($pids, $month_start)
    {
        $days = date("t", $month_start);
        $month_every_day_total = [];
        for ($i = 0; $i <= $days - 1; $i++) {
            ${$i + 1 . "_start"} = strtotime("+" . $i . " days", $month_start);
            ${$i + 1 . "_end"} = strtotime("+" . ($i + 1) . " days -1 seconds", $month_start);
            ${$i + 1 . "_total"} = $this->getTotal($pids, ${$i + 1 . "_start"}, ${$i + 1 . "_end"});
            array_push($month_every_day_total, ${$i + 1 . "_total"});
        }
        return $month_every_day_total;
    }

    private function getEveryMonthTotal($pids, $year_start)
    {
        $year_every_month_total = [];
        for ($i = 0; $i <= 11; $i++) {
            ${$i + 1 . "_start"} = strtotime("+" . $i . " month", $year_start);
            ${$i + 1 . "_end"} = strtotime("+" . ($i + 1) . " month -1 seconds", $year_start);
            ${$i + 1 . "_total"} = $this->getTotal($pids, ${$i + 1 . "_start"}, ${$i + 1 . "_end"});
            array_push($year_every_month_total, ${$i + 1 . "_total"});
        }
        return $year_every_month_total;
    }

    public function consumption(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/agentproductsarray", [], 30, "GET");
        if ($res["status"] == 200) {
            $pids = array_column($res["data"] ?? [], "pid") ?: [];
            $page = !empty($param["page"]) ? intval($param["page"]) : 1;
            $limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
            $order = !empty($param["order"]) ? trim($param["order"]) : "a.id";
            $sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
            $where = function (\think\db\Query $query) use($param, $pids, $id) {
                $query->where("d.api_type", "zjmf_api")->where("d.zjmf_api_id", $id)->whereIn("d.upstream_pid", $pids);
                $start = $param["start"] ?? "";
                $end = $param["end"] ?? "";
                if ($start && $end) {
                    $query->where("a.create_time", ">=", $start)->where("a.create_time", "<=", $end);
                }
                if (!empty($param["type"]) && $param["type"] != "all") {
                    $query->where("b.type", $param["type"]);
                }
                if (!empty($param["gateway"])) {
                    $query->where("a.payment", $param["gateway"]);
                }
            };
            $count = ThinkDbBridge::name("invoices")->alias("a")->leftJoin("invoice_items b", "a.id=b.invoice_id")->leftJoin("host c", "b.rel_id=c.id AND b.type in ('host','renew')")->leftJoin("upgrades e", "b.rel_id=e.id AND b.type in ('upgrade')")->leftJoin("host f", "e.relid=f.id")->leftJoin("products d", "f.productid=d.id OR c.productid=d.id")->where($where)->group("a.id")->count();
            $gateways = gateway_list();
            $rows = ThinkDbBridge::name("invoices")->field("a.id,a.subtotal,a.payment,a.paid_time,b.type,b.type as type_zh,a.notes,a.uid,a.use_credit_limit,a.credit")->alias("a")->leftJoin("invoice_items b", "a.id=b.invoice_id")->leftJoin("host c", "b.rel_id=c.id AND b.type in ('host','renew')")->leftJoin("upgrades e", "b.rel_id=e.id AND b.type in ('upgrade')")->leftJoin("host f", "e.relid=f.id")->leftJoin("products d", "f.productid=d.id OR c.productid=d.id")->where($where)->withAttr("payment", function ($value, $data) use($gateways) {
                $count = ThinkDbBridge::name("accounts")->where("invoice_id", $data["id"])->where("delete_time", 0)->count();
                if ($data["use_credit_limit"] == 1 && $this->getInterfacePay($data["id"], $data["uid"]) == 0 && $data["credit"] == 0) {
                    return "信用额支付";
                }
                $gateway = ThinkDbBridge::name("accounts")->where("invoice_id", $data["id"])->where("refund", 0)->order("id", "desc")->value("gateway");
                if ($data["credit"] > 0 && $count > 0) {
                    if (!empty($gateway)) {
                        foreach ($gateways as $v) {
                            if ($v["name"] == $gateway) {
                                return "部分余额支付+" . $v["title"];
                            }
                        }
                    } else {
                        foreach ($gateways as $v) {
                            if (!empty($gateway)) {
                                if ($v["name"] == $gateway) {
                                    return "部分余额支付+" . $v["title"];
                                }
                            } else {
                                if ($v["name"] == $value) {
                                    return "部分余额支付+" . $v["title"];
                                }
                            }
                        }
                    }
                }
                if ($data["credit"] > 0) {
                    return "余额支付";
                }
                if ($count > 0) {
                    foreach ($gateways as $v) {
                        if (!empty($gateway)) {
                            if ($v["name"] == $gateway) {
                                return $v["title"];
                            }
                        } else {
                            if ($v["name"] == $value) {
                                return $v["title"];
                            }
                        }
                    }
                }
                foreach ($gateways as $v) {
                    if ($v["name"] == $value) {
                        return $v["title"];
                    }
                }
                return $value;
            })->withAttr("type_zh", function ($value) {
                return config("invoice_type")[$value];
            })->limit($limit)->page($page)->order($order, $sort)->group("a.id")->select()->toArray();
            $data = ["count" => $count, "rows" => $rows, "gateways" => $gateways, "type" => ["all" => "全部", "host" => "产品", "renew" => "续费", "upgrade" => "升降级"]];
            return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
        }
        return jsonrule($res);
    }

    private function getInterfacePay($id, $uid)
    {
        $gateways = gateway_list();
        $accounts = ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_out,a.fees")->withAttr("gateway", function ($value) use($gateways) {
            foreach ($gateways as $v) {
                if ($value == $v["name"]) {
                    return $v["title"];
                }
            }
            return $value;
        })->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
        $money = 0;
        foreach ($accounts as $key => $val) {
            if (isset($val["amount_in"])) {
                $money += $val["amount_in"];
                $money -= $val["amount_out"];
            }
        }
        return $money;
    }

    public function income(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/agentproductsarray", [], 30, "GET");
        if ($res["status"] == 200) {
            $pids = array_column($res["data"] ?? [], "pid") ?: [];
            $type = $param["type"] ?? "week";
            $arr = [];
            if ($type == "week") {
                $begin = strtotime(date("Y-m-d", strtotime("-6 days", time())));
                $arr = [];
                for ($i = 1; $i <= 7; $i++) {
                    $week_start = $week_end ?? $begin;
                    $week_end = strtotime("+{$i} days -1 seconds", $begin);
                    $total = $this->getTotal($pids, $week_start, $week_end);
                    $arr[date("Y-m-d", $begin + ($i - 1) * 24 * 3600)] = $total;
                }
            }
            if ($type == "month") {
                $month_start = strtotime(date("Y-m", time()));
                $arr = $this->getEveryDayTotal($pids, $month_start);
            }
            if ($type == "year") {
                $year_start = strtotime(date("Y-01-01", time()));
                $arr = $this->getEveryMonthTotal($pids, $year_start);
            }
            $data = ["arr" => $arr ?: []];
            return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
        }
        return jsonrule($res);
    }
}
