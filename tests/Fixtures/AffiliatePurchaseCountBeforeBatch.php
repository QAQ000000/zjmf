<?php

namespace Tests\Fixtures;

// Frozen purchase counter before batching; dependent public helpers keep their original semantics.
final class AffiliatePurchaseCountBeforeBatch
{
    public static function count($total, $id)
    {
        $affiliates = \App\Support\ThinkDbBridge::name("affiliates_user_setting")->where("uid", $id)->find();
        $affiliate_enabled = configuration("affiliate_enabled");
        foreach ($total as $k => $value) {
            if ($affiliate_enabled == 1) {
                if ($value["type"] == "renew") {
                    unset($total[$k]);
                    continue;
                } elseif ($value["type"] == "product") {
                    if (!isAffInvoiceProduct($value["invoiceid"])) {
                        unset($total[$k]);
                        continue;
                    }
                    $ordercount = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "o.uid=c.id")->join("invoices i", "i.id=o.invoiceid")->field("o.id")->where("i.status", "in", "Paid,Refunded")->where("o.create_time", "<", $value["create_time"])->where("c.id", $value["uid"])->count();
                    if ($ordercount > 0) {
                        if ($affiliates["affiliate_is_reorder"] != 1) {
                            $commission = getCountByaff($value["id"], $value["type"], $value["uid"], $value["create_time"]);
                            if ($commission === false) {
                                unset($total[$k]);
                                continue;
                            }
                        }
                    }
                } else {
                    unset($total[$k]);
                    continue;
                }
            } else {
                unset($total[$k]);
                continue;
            }
        }
        return count($total);
    }
}
