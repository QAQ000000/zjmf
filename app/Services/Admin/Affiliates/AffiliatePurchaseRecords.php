<?php

namespace App\Services\Admin\Affiliates;

use App\Support\ThinkDbBridge;

final class AffiliatePurchaseRecords
{
    public function list(int $id, $page, $limit, $order, $sort)
    {
        if (!ThinkDbBridge::name("affiliates")->where("uid", $id)->value("id")) {
            return jsons(["status" => 200, "data" => [], "msg" => lang("SUCCESS MESSAGE"), "total" => 0]);
        }
        $uids = getids($id);
        $ladder = getLadder($id, $uids);
        $total = ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.status,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,i.create_time,i.id as invoiceid,cu.prefix,cu.suffix,i.is_aff,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type")->where("i.delete_time", 0)->where("i.status", "=", "Paid")->where("c.id", "in", $uids)->select()->toArray();
        $rows = ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("o.invoiceid,i.status,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,i.create_time,i.id as invoiceid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff,c.companyname")->where("i.delete_time", 0)->where("i.status", "=", "Paid")->where("c.id", "in", $uids)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
        $calculated = dealCommissionaffs(array_merge($total, $rows), $ladder, $id);
        $rows = $this->formatRecords(array_splice($calculated, count($total)));
        $total = $this->formatRecords($calculated);
        foreach ($rows as $k => $value) {
            $rows[$k]["commission"] = sprintf("%.2f", $rows[$k]["commission"]);
            if ($rows[$k]["commission_bates"] == "0.00" || $rows[$k]["commission_bates"] == 0 || $rows[$k]["commission_bates"] == "") {
                unset($rows[$k]);
            }
        }
        $rows = array_values($rows);
        return jsons(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => count($total)]);
    }

    public function formatRecords($rows)
    {
        foreach ($rows as $k => $value) {
            if ($rows[$k]["is_aff"] == 1 && $value["paid_time"] + configuration("affiliate_delay_commission") * 24 * 60 * 60 <= time()) {
                $rows[$k]["paid_status"] = "已确认";
            } else {
                $rows[$k]["paid_status"] = "延迟期内";
            }
            if ($rows[$k]["is_aff"] == 1) {
                $rows[$k]["commission"] = $rows[$k]["aff_commission"];
                $rows[$k]["commission_bates"] = $rows[$k]["aff_commmission_bates"];
                $rows[$k]["commission_bates_type"] = $rows[$k]["aff_commmission_bates_type"];
            }
            foreach ((array) ($value["child"] ?: []) as $key => $val) {
                if ($val["is_aff"] == 1) {
                    $rows[$k]["child"][$key]["commission"] = $rows[$k]["child"][$key]["aff_commission"];
                    $rows[$k]["child"][$key]["commission_bates"] = $rows[$k]["child"][$key]["aff_commmission_bates"];
                    $rows[$k]["child"][$key]["commission_bates_type"] = $rows[$k]["child"][$key]["aff_commmission_bates_type"];
                }
            }
            $rows[$k]["child_name"] = $rows[$k]["child"][0]["name"] ?? "";
            if ($value["type"] == "renew") {
                $rows[$k]["type"] = "续费";
            } elseif ($value["type"] == "product") {
                $rows[$k]["type"] = "新订购";
            } elseif ($value["type"] == "product2") {
                $rows[$k]["type"] = "二次订购";
            } elseif ($value["type"] == "upgrade") {
                $rows[$k]["type"] = "升降级";
            } elseif ($value["type"] == "zjmf_flow_packet") {
                $rows[$k]["type"] = "流量包订购";
            } elseif ($value["type"] == "zjmf_reinstall_times") {
                $rows[$k]["type"] = "重装次数";
            }
        }
        foreach ($rows as $k => $value) {
            if ($rows[$k]["commission_bates"] == "0.00" || $rows[$k]["commission_bates"] == "") {
                unset($rows[$k]);
            }
        }
        return $rows;
    }
}
