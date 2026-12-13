<?php

namespace App\Services\Admin\Affiliates;

use App\Support\ThinkDbBridge;

final class AffiliateWithdrawals
{
    public function adjustCommissionBalance(int $id, array $param, $messages)
    {
        $data = [];
        if (isset($param["withdrawn"]) && $param["withdrawn"] !== "") {
            $data["withdrawn"] = floatval($param["withdrawn"]);
        }
        if (isset($param["balance"]) && $param["balance"] !== "") {
            $data["balance"] = intval($param["balance"]);
        }
        $desc = "";
        $spg = ThinkDbBridge::name("affiliates")->where("uid", $id)->find();
        if (empty($spg)) {
            return jsonrule(["status" => 400, "msg" => lang("USER_NOT")]);
        }
        if (array_key_exists("withdrawn", $data) && $spg["withdrawn"] != $data["withdrawn"]) {
            $desc .= " 已提现佣金" . $spg["withdrawn"] . "改为" . $data["withdrawn"];
        }
        if (array_key_exists("balance", $data) && $spg["balance"] != $data["balance"]) {
            $desc .= " 可提现佣金" . $spg["balance"] . "改为" . $data["balance"];
        }
        if (!empty($data)) {
            ThinkDbBridge::startTrans();
            try {
                ThinkDbBridge::name("affiliates")->where("uid", $id)->update($data);
                active_log_final(sprintf($messages["Aff_admin_useraffibalance"], $spg["id"], $desc), $id);
                ThinkDbBridge::commit();
            } catch (\Throwable $e) {
                ThinkDbBridge::rollback();
                return jsons(["status" => 400, "msg" => $e->getMessage()]);
            }
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function reviewWithdrawal($sessionAdminId, array $param, $messages)
    {
        $type = isset($param["type"]) ? floatval($param["type"]) : 1;
        $status = isset($param["status"]) ? floatval($param["status"]) : 2;
        $payment = $param["payment"] ?? "AliPay";
        $trans_id = $param["trans_id"] ?? "";
        if ($status != 2 && $status != 3) {
            return jsonrule(["status" => 400, "msg" => lang("STATUS_PARAM_ERROR")]);
        }
        try {
            $reviewed = ThinkDbBridge::transaction(function () use ($param, $status, $type, $payment, $trans_id, $sessionAdminId, $messages): bool {
                $aw = ThinkDbBridge::name("affiliates_withdraw")->where("id", $param["id"])->lock()->find();
                if (($aw["status"] ?? null) != 1) {
                    return false;
                }
                $affi = ThinkDbBridge::name("affiliates")->where("uid", $aw["uid"])->lock()->find();
                if (!$affi) {
                    throw new \RuntimeException(lang("USER_NOT"));
                }

                $time = time();
                $updates = ["status" => $status, "admin_id" => $sessionAdminId, "update_time" => $time];
                if ($status == 2) {
                    $updates["type"] = $type;
                } else {
                    $updates["reason"] = $param["reason"];
                }
                $updated = ThinkDbBridge::name("affiliates_withdraw")->where("id", $aw["id"])
                    ->where("status", 1)->update($updates);
                if ($updated !== 1) {
                    return false;
                }

                $commission = ["withdraw_ing" => bcsub($affi["withdraw_ing"], $aw["num"], 2), "updated_time" => $time];
                $desc = "";
                if ($status == 2) {
                    if ($type == 1) {
                        db("clients")->where("id", $aw["uid"])->setInc("credit", $aw["num"]);
                        credit_log(["uid" => $aw["uid"], "amount" => $aw["num"], "desc" => lang("AFFIWITHDRAW")]);
                        $desc .= " " . lang("AFF_CREATE_TYPE");
                    } elseif ($type == 3) {
                        $cli = db("clients")->alias("c")->leftJoin("currencies cu", "cu.id = c.currency")->field("cu.code")->where("c.id", $aw["uid"])->find();
                        $currency = $cli["code"] ?? "CNY";
                        $accountsData = ["uid" => $aw["uid"], "currency" => $currency, "gateway" => $payment, "create_time" => $time, "pay_time" => time(), "amount_out" => $aw["num"], "fees" => 0, "amount_in" => 0, "rate" => 1, "trans_id" => $trans_id, "invoice_id" => 0, "refund" => 0, "description" => lang("AFFIWITHDRAW")];
                        ThinkDbBridge::name("accounts")->insert($accountsData);
                        $desc .= " " . lang("AFF_ACCOUNT_TYPE");
                    }
                    $commission["withdrawn"] = bcadd($affi["withdrawn"], $aw["num"], 2);
                    $desc .= " 正在提现余额变化" . $affi["withdraw_ing"] . "改为" . $commission["withdraw_ing"];
                    $desc .= " 已提现变化" . $affi["withdrawn"] . "改为" . $commission["withdrawn"];
                } else {
                    $commission["balance"] = bcadd($affi["balance"], $aw["num"], 2);
                    $desc = $param["reason"];
                }

                ThinkDbBridge::name("affiliates")->where("id", $affi["id"])->update($commission);
                active_log_final(sprintf($messages["Aff_admin_withdrawsh"], $aw["id"], $aw["uid"], $desc), $aw["uid"]);
                return true;
            });
        } catch (\Throwable $e) {
            return jsons(["status" => 400, "msg" => $e->getMessage()]);
        }
        if (!$reviewed) {
            return jsonrule(["status" => 400, "msg" => lang("STATUS_ERROR_EX")]);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
