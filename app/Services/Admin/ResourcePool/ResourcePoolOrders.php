<?php

namespace App\Services\Admin\ResourcePool;

use App\Services\Logic\ProductDisplayCycle;
use App\Support\ThinkDbBridge;

final class ResourcePoolOrders
{
    public function __construct(private readonly ResourcePoolAccount $account)
    {
    }

    public function products()
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/agentproductsarray", [], 30, "GET");
        if ($res["status"] == 200) {
            $resource_currency = $res["currency"] ?? [];
            $pids = array_column($res["data"] ?? [], "pid") ?: [];
            $username = array_column($res["data"] ?? [], "username", "pid") ?: [];
            $percent = array_column($res["data"] ?? [], "percent", "pid") ?: [];
            $current_rate = array_column($res["data"] ?? [], "current_rate", "pid") ?: [];
            $param["id"] = $id;
            $where = function (\think\db\Query $query) use($param, $pids, $id) {
                if (!empty($param["keyword"])) {
                    $query->where("b.name|c.name", "like", "%{$param["keyword"]}%");
                }
                if (!empty($param["id"])) {
                    $query->where("a.zjmf_api_id|b.zjfm_api_id|c.zjmf_api_id|c.upper_reaches_id", $param["id"]);
                } else {
                    $query->where("a.is_upstream", 1)->whereOr("b.is_upstream", 1)->whereOr("c.zjmf_api_id|c.upper_reaches_id", ">", 0);
                }
            };
            $products = ThinkDbBridge::name("product_first_groups")->field("c.zjmf_api_id,c.id,c.name,b.name as gname,b.id as gid,a.id as fgid,a.name as fgname,c.qty,
                c.upstream_qty,c.product_shopping_url,c.upstream_product_shopping_url,c.type,c.pay_type,c.api_type,
                c.upstream_version,c.upstream_price_type,c.upstream_price_value,c.upstream_pid")->alias("a")->leftJoin("product_groups b", "a.id=b.gid")->leftJoin("products c", "b.id=c.gid")->where($where)->select()->toArray();
            $currencyid = getDefaultCurrencyId();
            $prefix = ThinkDbBridge::name("currencies")->where("id", $currencyid)->value("prefix");
            $product_count = count($products);
            $local_qty = $upstream_qty = $host_total = $host_active = 0;
            foreach ($products as &$v) {
                array_map(function ($value) {
                    return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
                }, $v);
                $v["type_zh"] = config("product_type")[$v["type"]];
                $paytype = (array) json_decode($v["pay_type"]);
                $pricing = ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $v["id"])->where("currency", $currencyid)->find();
                if (!empty($paytype["pay_ontrial_status"])) {
                    if ($pricing["ontrial"] >= 0) {
                        $v["product_price"] = $pricing["ontrial"];
                        $v["setup_fee"] = $pricing["ontrialfee"];
                        $v["billingcycle"] = "ontrial";
                        $v["billingcycle_zh"] = lang("ONTRIAL");
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                }
                if ($paytype["pay_type"] == "free") {
                    $v["product_price"] = 0;
                    $v["setup_fee"] = 0;
                    $v["billingcycle"] = "free";
                    $v["billingcycle_zh"] = lang("FREE");
                } elseif ($paytype["pay_type"] == "onetime") {
                    if ($pricing["onetime"] >= 0) {
                        $v["product_price"] = $pricing["onetime"];
                        $v["setup_fee"] = $pricing["osetupfee"];
                        $v["billingcycle"] = "onetime";
                        $v["billingcycle_zh"] = lang("ONETIME");
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                } else {
                    if (!empty($pricing) && $paytype["pay_type"] == "recurring") {
                        $displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
                        if ($displayPrice !== null) {
                            $v = array_replace($v, $displayPrice);
                        } else {
                            $v["product_price"] = 0;
                            $v["setup_fee"] = 0;
                            $v["billingcycle"] = "";
                            $v["billingcycle_zh"] = lang("PRICE_CONFIG_ERROR");
                        }
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                }
                if ($paytype["pay_type"] == "recurring" && in_array($v["type"], array_keys(config("developer_app_product_type")))) {
                    if ($pricing["annually"] > 0) {
                        $v["product_price"] = $pricing["annually"];
                        $v["setup_fee"] = $pricing["asetupfee"];
                        $v["billingcycle"] = "annually";
                        $v["billingcycle_zh"] = lang("ANNUALLY");
                    }
                }
                $v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
                $cart_logic = new \app\common\logic\Cart();
                $rebate_total = 0;
                $config_total = $cart_logic->getProductDefaultConfigPrice($v["id"], $currencyid, $v["billingcycle"], $rebate_total);
                $v["product_price"] = $v["product_count"] = $v["product_price_show"] = bcadd($v["product_price"], $config_total, 2);
                $v["product_count"] = bcmul($v["product_count"], $percent[$v["upstream_pid"]], 2);
                if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
                    $v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
                }
                $v["product_price"] = bcsub($v["product_price"], 0, 2);
                $v["profit"] = bcsub($v["product_price"], $v["product_count"], 2);
                $v["host_count"] = ThinkDbBridge::name("host")->where("productid", $v["id"])->count() ?: 0;
                $v["host_active"] = ThinkDbBridge::name("host")->where("productid", $v["id"])->where("domainstatus", "Active")->count() ?: 0;
                $v["upstream_product_shopping_url"] = $v["upstream_product_shopping_url"] ?? "";
                $v["server_name"] = strSubstrOmit($username[$v["upstream_pid"]]);
                $v["current_rate"] = $current_rate[$v["upstream_pid"]];
                $v["resource_price"] = $resource_currency["prefix"] . bcdiv($v["product_price_show"], $v["current_rate"], 2) . $resource_currency["suffix"];
                $local_qty += $v["qty"];
                $upstream_qty += $v["upstream_qty"];
                $host_total += $v["host_count"];
                $host_active += $v["host_active"];
            }
            $products_filter = [];
            foreach ($products as $vv) {
                if (!isset($products_filter[$vv["fgname"]])) {
                    $products_filter[$vv["fgname"]] = [];
                }
                $products_filter[$vv["fgname"]][] = $vv;
            }
            $filter = [];
            foreach ($products_filter as $k3 => $vvv) {
                foreach ($vvv as $v4) {
                    if (!isset($filter[$k3][$v4["gname"]])) {
                        $filter[$k3][$v4["gname"]] = [];
                    }
                    $v4 = array_map(function ($v) {
                        return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
                    }, $v4);
                    if (empty($v4["gid"])) {
                        $filter[$k3] = [];
                    }
                    if (!empty($v4["id"]) && in_array($v4["upstream_pid"], $pids)) {
                        $filter[$k3][$v4["gname"]][] = $v4;
                    }
                }
            }
            $data = ["products" => $filter, "product_count" => $product_count, "local_qty" => $local_qty, "upstream_qty" => $upstream_qty, "host_count" => $host_total, "host_active" => $host_active, "prefix" => $prefix];
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
        }
        return jsonrule($res);
    }

    public function orderFilters(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/agentorderssearch", $param, 30, "GET");
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $res["data"]]);
    }

    public function orders(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/agentorders", $param, 30, "GET");
        if ($res["status"] == 200) {
            $gateways = gateway_list1("gateways", 0);
            $currency = ThinkDbBridge::name("currencies")->where("default", 1)->find();
            $rows = [];
            foreach (($res["data"]["rows"] ?? []) as $row) {
                $hids = array_column($row["hosts"], "hostid");
                $where = function (\think\db\Query $query) use($row) {
                    if ($row["invoice_type"] == "upgrade") {
                        $query->where("e.type", "upgrade");
                    }
                };
                $local_order = ThinkDbBridge::name("orders")->field("a.amount,a.id,b.uid,b.domain,c.name,d.username,a.payment,e.payment as i_payment,
                    e.status as i_status,e.use_credit_limit,e.subtotal as sub,e.credit,a.notes,b.id as hostid,e.id as invoiceid,
                    c.upstream_price_value,b.percent_value")->alias("a")->leftJoin("upgrades i", "i.order_id=a.id")->leftJoin("host b", "a.id=b.orderid OR i.relid=b.id")->leftJoin("products c", "b.productid=c.id")->leftJoin("clients d", "a.uid=d.id")->leftJoin("invoices e", "a.invoiceid=e.id")->where($where)->whereIn("b.dcimid", $hids)->where("c.zjmf_api_id", $id)->withAttr("payment", function ($value, $data) use($gateways) {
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
                })->group("a.id")->find();
                if ($row["invoice_type"] == "product") {
                    $amount = ThinkDbBridge::name("invoice_items")->where("invoice_id", $local_order["invoiceid"])->whereIn("rel_id", $local_order["hostid"])->where("type", "<>", "upgrade")->sum("amount");
                } elseif ($row["invoice_type"] == "upgrade") {
                    $amount = bcmul(bcdiv(bcmul($row["amount"], $row["current_rate"], 20), $row["agent_grade"] / 100, 2), $local_order["percent_value"] / 100, 2);
                }
                $row["local_invoiceid"] = $local_order["invoiceid"];
                $row["local_id"] = $local_order["id"] ?: "";
                $row["local_uid"] = $local_order["uid"] ?: "";
                $row["local_hostid"] = $local_order["hostid"] ?: "";
                $row["local_name"] = $local_order["name"] ?: "";
                $row["local_domain"] = $local_order["domain"] ?: "";
                $row["local_username"] = $local_order["username"] ?: "";
                $row["local_username"] = strSubstrOmit($row["local_username"]);
                $row["local_payment"] = $local_order["payment"] ?: "";
                $row["local_order_notes"] = $local_order["notes"] ?: "";
                $resource_amount = $row["amount"];
                $local_amount = bcmul($resource_amount, $row["current_rate"], 2);
                $row["local_amount"] = $currency["prefix"] . $local_amount . $currency["suffix"];
                $row["local_profit"] = $currency["prefix"] . bcsub($amount, $local_amount, 2) . $currency["suffix"];
                $row["resource_amount"] = $row["prefix"] . $resource_amount . $row["suffix"];
                $row["sub"] = $row["amount"];
                $row["local_sub"] = $local_order["sub"] ?: "";
                $rows[] = $row;
            }
            $res["data"]["rows"] = array_values($rows);
            $res["data"]["count"] ??= count($res["data"]["rows"]);
        }
        return jsonrule($res);
    }

    public function renewalFilters()
    {
    }

    public function renewals(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/agentrenew", $param, 30, "GET");
        if ($res["status"] == 200) {
            $gateways = gateway_list1("gateways", 0);
            $currency = ThinkDbBridge::name("currencies")->where("default", 1)->find();
            if (!is_array($res["data"]["rows"] ?? null)) {
                $res["data"]["rows"] = [];
            }
            foreach ($res["data"]["rows"] as &$row) {
                $local_invoices = ThinkDbBridge::name("invoices")->field("b.amount,i.id,b.uid,b.domain,c.name,d.username,i.payment,i.use_credit_limit,i.subtotal as sub,i.credit,b.id as hostid,i.status")->alias("i")->leftJoin("invoice_items ii", "ii.invoice_id = i.id")->leftJoin("host b", "ii.rel_id = b.id")->leftJoin("products c", "b.productid=c.id")->leftJoin("clients d", "i.uid=d.id")->where("b.dcimid", $row["hostid"])->where("c.zjmf_api_id", $id)->withAttr("payment", function ($value, $data) use($gateways) {
                    $i_value = $data["payment"] ?: $value;
                    if ($data["status"] == "Paid") {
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
                })->group("i.id")->find();
                $row["local_id"] = ($local_invoices["id"] ?? "") ?: "";
                $row["local_uid"] = ($local_invoices["uid"] ?? "") ?: "";
                $row["local_hostid"] = ($local_invoices["hostid"] ?? "") ?: "";
                $row["local_name"] = ($local_invoices["name"] ?? "") ?: "";
                $row["local_domain"] = ($local_invoices["domain"] ?? "") ?: "";
                $row["local_username"] = ($local_invoices["username"] ?? "") ?: "";
                $row["local_username"] = strSubstrOmit($row["local_username"]);
                $row["local_payment"] = ($local_invoices["payment"] ?? "") ?: "";
                $resource_amount = $row["amount"];
                $prefix = $currency["prefix"] ?? "";
                $suffix = $currency["suffix"] ?? "";
                $local_amount = bcmul($resource_amount, $row["current_rate"], 2);
                $row["local_amount"] = $prefix . $local_amount . $suffix;
                $row["local_profit"] = $prefix . bcsub($local_invoices["amount"] ?? 0, $local_amount, 2) . $suffix;
                $row["resource_amount"] = $row["prefix"] . $resource_amount . $row["suffix"];
                $row["amount"] = $row["local_amount"];
            }
        }
        return jsonrule($res);
    }

    public function host(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];

        $res = zjmfCurl($id, "resource/agenthosts", $param, 30, "GET");
        if ($res["status"] == 200) {
            $currency = ThinkDbBridge::name("currencies")->where("default", 1)->find();
            if (!is_array($res["data"]["rows"] ?? null)) {
                $res["data"]["rows"] = [];
            }
            foreach ($res["data"]["rows"] as &$row) {
                $dcimid = $row["id"];
                $local_host = ThinkDbBridge::name("host")->field("a.id,a.uid,a.amount,a.firstpaymentamount")->alias("a")->leftJoin("products b", "a.productid=b.id")->where("b.zjmf_api_id", $id)->where("a.dcimid", $dcimid)->find();
                $row["local_hostid"] = $local_host["id"] ?? 0;
                $row["local_uid"] = $local_host["uid"] ?? 0;
                $row["amount"] = ($currency["prefix"] ?? "") . (($local_host["amount"] ?? 0) ?: "0.00") . ($currency["suffix"] ?? "");
                $row["firstpaymentamount"] = ($currency["prefix"] ?? "") . (($local_host["firstpaymentamount"] ?? 0) ?: "0.00") . ($currency["suffix"] ?? "");
            }
        }
        return jsonrule($res);
    }

    public function hosts(array $param)
    {
        $api = $this->account->requireResourceAccount();
        $id = $api["id"];
        $res = zjmfCurl($id, "resource/agentproductsarray", [], 30, "GET");
        if ($res["status"] == 200) {
            $pids = array_column($res["data"] ?? [], "pid") ?: [];
            $percent = array_column($res["data"] ?? [], "percent", "pid");
            $page = !empty($param["page"]) ? intval($param["page"]) : 1;
            $limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
            $order = !empty($param["order"]) ? trim($param["order"]) : "a.id";
            $sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
            $hostQuery = static fn () => ThinkDbBridge::name("host")->alias("a")
                ->join("products b", "a.productid=b.id")->join("invoice_items d", "a.id=d.rel_id")
                ->where("d.type", "host")->where("b.api_type", "zjmf_api")
                ->where("b.zjmf_api_id", $id)->whereIn("b.upstream_pid", $pids);
            $count = $hostQuery()->distinct(true)->count("a.id");
            $rows = $hostQuery()->leftJoin("invoices e", "d.invoice_id=e.id")
                ->fieldRaw("a.id,b.name,a.dedicatedip,MAX(e.paid_time) as paid_time,a.nextduedate,a.billingcycle,a.billingcycle as billingcycle_zh,b.upstream_pid,
            a.amount,a.amount as cost,a.amount as profit,a.notes,b.upstream_price_value,b.upstream_price_type")->withAttr("billingcycle_zh", function ($value) {
                return config("billing_cycle")[$value];
            })->withAttr("cost", function ($value, $data) use($percent) {
                if ($data["upstream_price_type"] == "percent") {
                    return bcmul(bcdiv($value, $data["upstream_price_value"] / 100, 2), $percent[$data["upstream_pid"]], 2);
                }
                return $value;
            })->limit($limit)->page($page)->order($order === "id" ? "a.id" : $order, $sort)->order("a.id", $sort)
                ->group("a.id")->select()->toArray();
            $data = ["count" => $count, "rows" => $rows];
            return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
        }
        return jsonrule($res);
    }

    public function supplierTasks(array $param)
    {
        $api = $this->account->requireResourceAccount();

        $page = !empty($param["page"]) ? intval($param["page"]) : 1;
        $limit = !empty($param["limit"]) ? intval($param["limit"]) : 10;
        $order = !empty($param["order"]) ? trim($param["order"]) : "r.id";
        $sort = !empty($param["sort"]) ? trim($param["sort"]) : "desc";
        $where = function (\think\db\Query $query) use($param, $api) {
            $query->where("z.id", intval($api["id"]));
            $keywords = $param["keywords"] ?? "";
            $from_type = $param["from_type"] ?? "";
            $status = $param["status"] ?? null;
            $user = $param["user"] ?? "";
            $active_type = $param["active_type"] ?? "";
            if (!empty($keywords)) {
                $query->where("r.description", "like", "%{$keywords}%");
            }
            if (!empty($user)) {
                $query->where("r.user", "like", "%{$user}%");
            }
            if (!empty($from_type)) {
                $query->where("r.from_type", $from_type);
            }
            if (!empty($active_type)) {
                $query->where("r.active_type", $active_type);
            }
            if (isset($status)) {
                $query->where("r.status", $status);
            }
        };
        $list = ThinkDbBridge::name("run_maping")->alias("r")->leftJoin("host h", "r.host_id = h.id")->leftJoin("products p", "h.productid = p.id")->leftJoin("zjmf_finance_api z", "p.zjmf_api_id = z.id")->field("r.*,h.domain")->where($where)->withAttr("last_execute_time", function ($value) {
            return date("Y-m-d H:i", $value);
        })->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        $count = ThinkDbBridge::name("run_maping")->alias("r")->leftJoin("host h", "r.host_id = h.id")->leftJoin("products p", "h.productid = p.id")->leftJoin("zjmf_finance_api z", "p.zjmf_api_id = z.id")->field("r.*,h.domain")->where($where)->count();
        $data = ["count" => $count, "list" => $list];
        return jsonrule(["status" => 200, "msg" => "请求成功", "data" => $data]);
    }
}
