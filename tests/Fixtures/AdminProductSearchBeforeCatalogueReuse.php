<?php

namespace Tests\Fixtures;

use App\Services\Admin\Search\SearchContext;

use App\Services\Logic\AdminHostListing;
use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;

/** Product search through the shared administrator host listing. */
final class AdminProductSearchBeforeCatalogueReuse
{
    public function __construct(private readonly SearchContext $context) {}

    public function searchProducts_left($value, $key, $flag = 0, $page = null, $limit = 10)
    {
        $page = max(1, (int) ($page ?? config("page")));
        $limit = max(1, (int) (($limit ?: config("limit")) ?: configuration("NumRecordstoDisplay")));
        $where = [];
        $param = [];
        if ($flag == 0) {
            $key = $key[0];
            if ($key == "h.nextduedate") {
                $where[] = ["h.nextduedate", "egt", strtotime(date("Y-m-d", $value))];
                $where[] = ["h.nextduedate", "elt", strtotime(date("Y-m-d 23:59:59", $value))];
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
        $filteredHosts = function () use ($where, $param, $value): ThinkQueryBuilder {
            $hosts = ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")
                ->leftJoin("clients c", "c.id=h.uid")->where($where)
                ->where(function (\think\db\Query $query) use ($param, $value) {
                    foreach ($param as $v) {
                        $query->where($v, "like", "%{$value}%");
                    }
                });
            if ($this->context->scope->user["id"] != 1 && $this->context->scope->user["is_sale"]) {
                $hosts->whereIn("c.id", $this->context->scope->str);
            }

            return $hosts;
        };
        $hosts = $filteredHosts()->leftJoin("user u", "c.sale_id=u.id");
        AdminHostListing::joinLatestCancellation($hosts);
        $host_list = $hosts->fieldRaw("LENGTH(substring_index(" . $key . ",?,1)) as order1,LENGTH(" . $key . ") as order2,
			cr.type as crtype,cr.reason,h.id,h.initiative_renew,h.id as url,h.domain,h.uid,h.dedicatedip,h.productid,
			h.billingcycle,h.payment,h.nextduedate,h.assignedips,h.regdate,h.amount,h.firstpaymentamount,h.domainstatus,
			c.username,p.name as productname,c.currency,p.type,h.serverid,u.user_nickname", [is_array($value) ? implode(",", $value) : $value])
            ->withAttr("url", static fn ($id, $host) => "#/customer-view/product-innerpage?hid=" . $id . "&id=" . $host["uid"])
            ->order("order1,order2")->order("h.create_time", "desc")->order("h.id", "desc")
            ->page($page)->limit($limit)->select()->toArray();
        $count = $filteredHosts()->count("h.id");
        $tmp = \App\Support\ThinkDbBridge::name("currencies")->select()->toArray();
        $currency = array_column($tmp, null, "id");
        $page_total = 0;
        foreach ($host_list as &$v) {
            if ($v["billingcycle"] == "onetime") {
                $v["amount"] = $v["firstpaymentamount"];
            }
            $page_total = bcadd($page_total, $v["amount"], 2);
            $status = config("public.domainstatus")[$v["domainstatus"]] ?? ["name" => "未知状态", "color" => "#FF5722"];
            $v["status_color"] = $status["color"];
            $assignedIps = explode(",", (string) $v["assignedips"]);
            $v["assignedips"] = !empty($assignedIps[0]) ? $assignedIps : [];
            $v["domainstatus"] = $status;
            $rowCurrency = $currency[$v["currency"]] ?? [];
            $v["amount"] = ($rowCurrency["prefix"] ?? "") . $v["amount"] . ($rowCurrency["suffix"] ?? "");
            if (!empty($v["crtype"])) {
                if ($v["crtype"] == "Immediate") {
                    $v["crtype"] = "立即停用";
                } else {
                    $v["crtype"] = "到期时停用";
                }
                $v["cancel_list"] = ["crtype" => $v["crtype"], "reason" => $v["reason"]];
            }
        }
        $total = AdminHostListing::total($filteredHosts());
        $default_currency = ThinkDbBridge::name("currencies")->where("default", 1)->find() ?? [];
        $prefix = $default_currency["prefix"] ?? "";
        $suffix = $default_currency["suffix"] ?? "";
        $total = $prefix . $total . $suffix;
        $page_total = $prefix . $page_total . $suffix;
        $returndata = [];
        $returndata["list"] = $host_list;
        $returndata["pagination"]["pagecount"] = $limit;
        $returndata["pagination"]["page"] = $page;
        $returndata["pagination"]["total_page"] = ceil($count / $limit);
        $returndata["pagination"]["count"] = $count;
        $returndata["base"]["product_type"] = config("product_type");
        $returndata["base"]["billingcycle"] = config("billing_cycle");
        $returndata["base"]["server_list"] = \App\Support\ThinkDbBridge::name("servers")->field("id,name")->select()->toArray();
        $product_groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name as groupname")->select();
        $product_list = [];
        $i = 0;
        foreach ($product_groups as $key => $val) {
            $groupid = $val["id"];
            $product_list[$i] = $val;
            $product_list[$i]["clild"] = \App\Support\ThinkDbBridge::name("products")->field("id,name as productname")->select()->toArray();
            $i++;
        }
        $returndata["base"]["product_list"] = $product_list;
        $returndata["base"]["gateway_list"] = gateway_list("gateways");
        $returndata["base"]["domainstatus"] = config("domainstatus");
        $returndata["list"] = $host_list;
        $returndata["total"] = $total;
        $returndata["page_total"] = $page_total;
        return ["data" => $returndata, "count" => $count];
    }
}
