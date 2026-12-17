<?php

namespace App\Services\Admin\Affiliates;

use App\Support\ThinkDbBridge;

final class AffiliateSettings
{
    public function clientSettings($uid)
    {
        $rows1 = ThinkDbBridge::name("affiliates_user_setting")->where("uid", $uid)->find();
        $data = ThinkDbBridge::name("affiliates")->where("uid", $uid)->find();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $rows1, "datauser" => $data]);
    }

    public function saveClientSettings($id, array $param, $messages)
    {
        $uid = intval($param["uid"] ?? 0);
        if (empty($uid)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (empty($id)) {

            $data["uid"] = $uid;
            $data["affiliate_enabled"] = isset($param["affiliate_enabled"]) ? floatval($param["affiliate_enabled"]) : 0;
            $data["affiliate_bates"] = isset($param["affiliate_bates"]) ? floatval($param["affiliate_bates"]) : 0;
            $data["affiliate_type"] = isset($param["affiliate_type"]) ? floatval($param["affiliate_type"]) : 0;
            $data["affiliate_is_reorder"] = isset($param["affiliate_is_reorder"]) ? intval($param["affiliate_is_reorder"]) : 0;
            $data["affiliate_reorder"] = isset($param["affiliate_reorder"]) ? intval($param["affiliate_reorder"]) : 0;
            $data["affiliate_reorder_type"] = isset($param["affiliate_reorder_type"]) ? floatval($param["affiliate_reorder_type"]) : 0;
            $data["affiliate_is_renew"] = isset($param["affiliate_is_renew"]) ? floatval($param["affiliate_is_renew"]) : 0;
            $data["affiliate_renew"] = isset($param["affiliate_renew"]) ? floatval($param["affiliate_renew"]) : 0;
            $data["affiliate_renew_type"] = isset($param["affiliate_renew_type"]) ? floatval($param["affiliate_renew_type"]) : 0;
            $data["create_time"] = time();
            $res = ThinkDbBridge::name("affiliates_user_setting")->insertGetId($data);
            active_log_final(sprintf($messages["Aff_admin_useraffiAdd"], $id), $uid);
        } else {

            $data["affiliate_enabled"] = isset($param["affiliate_enabled"]) ? floatval($param["affiliate_enabled"]) : 0;
            $data["affiliate_bates"] = isset($param["affiliate_bates"]) ? floatval($param["affiliate_bates"]) : 0;
            $data["affiliate_type"] = isset($param["affiliate_type"]) ? floatval($param["affiliate_type"]) : 0;
            $data["affiliate_is_reorder"] = isset($param["affiliate_is_reorder"]) ? floatval($param["affiliate_is_reorder"]) : 0;
            $data["affiliate_reorder"] = isset($param["affiliate_reorder"]) ? floatval($param["affiliate_reorder"]) : 0;
            $data["affiliate_reorder_type"] = isset($param["affiliate_reorder_type"]) ? floatval($param["affiliate_reorder_type"]) : 0;
            $data["affiliate_is_renew"] = isset($param["affiliate_is_renew"]) ? floatval($param["affiliate_is_renew"]) : 0;
            $data["affiliate_renew"] = isset($param["affiliate_renew"]) ? floatval($param["affiliate_renew"]) : 0;
            $data["affiliate_renew_type"] = isset($param["affiliate_renew_type"]) ? floatval($param["affiliate_renew_type"]) : 0;
            $desc = "";
            $bates = $param["affiliate_bates"] ?? 0;
            $type = $param["affiliate_type"] ?? 0;
            $isReorder = $param["affiliate_is_reorder"] ?? 0;
            $reorder = $param["affiliate_reorder"] ?? 0;
            $isRenew = $param["affiliate_is_renew"] ?? 0;
            $renew = $param["affiliate_renew"] ?? 0;
            $enabled = $param["affiliate_enabled"] ?? 0;
            $spg = ThinkDbBridge::name("affiliates_user_setting")->where("uid", $uid)->find();
            if (empty($spg)) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            if ($spg["affiliate_bates"] != $bates) {
                $desc .= "用户推介计划比例由“" . $spg["affiliate_bates"] . "”改为“" . $bates . "”，";
            }
            if ($spg["affiliate_type"] != $type) {
                $str = "";
                if ($spg["affiliate_type"] == 1) {
                    $str = "类型:金额";
                } else {
                    $str = "类型:百分比";
                }
                if ($type == 1) {
                    $desc .= "用户比例类型由“" . $str . "”改为“金额”，";
                } else {
                    $desc .= "用户比例类型由“" . $str . "”改为“百分比”，";
                }
            }
            if ($spg["affiliate_is_reorder"] != $isReorder) {
                if ($spg["affiliate_is_reorder"] == 1) {
                    $desc .= "二次订购由“关闭”改为“开启”，";
                } else {
                    $desc .= "二次订购由“开启”改为“关闭”，";
                }
            }
            if ($spg["affiliate_reorder"] != $reorder) {
                $desc .= " 二次订购比例“" . $spg["affiliate_reorder"] . "”改为“" . $reorder . "”，";
            }
            if ($spg["affiliate_is_renew"] != $isRenew) {
                if ($spg["affiliate_is_renew"] == 1) {
                    $desc .= "续费由“关闭”改为“开启”，";
                } else {
                    $desc .= "续费由“开启”改为“关闭”，";
                }
            }
            if ($spg["affiliate_renew"] != $renew) {
                $desc .= "续费比例由“" . $spg["affiliate_renew"] . "”改为“" . $renew . "”，";
            }
            if ($spg["affiliate_enabled"] != $enabled) {
                if ($spg["affiliate_enabled"] == 1) {
                    $desc .= "用户推介计划由“关闭”改为“开启”";
                } else {
                    $desc .= "用户推介计划由“开启”改为“关闭”";
                }
            }
            ThinkDbBridge::name("affiliates_user_setting")->where("id", intval($param["id"] ?? $id))->update($data);
            if (empty($desc)) {
                $desc .= "未做任何修改";
            }
            active_log_final(sprintf($messages["Aff_admin_useraffiPost"], $spg["id"], $desc), $uid);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function productSettings($pid)
    {
        $rows = ThinkDbBridge::name("affiliates_product_setting")->where("pid", $pid)->find();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $rows]);
    }

    public function saveProductSettings($id, array $param, $messages)
    {
        $pid = intval($param["pid"] ?? 0);
        if (empty($pid)) {
            return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
        }
        if (empty($id)) {

            $data["pid"] = $pid;
            $data["affiliate_enabled"] = isset($param["affiliate_enabled"]) ? floatval($param["affiliate_enabled"]) : 0;
            $data["affiliate_bates"] = isset($param["affiliate_bates"]) ? floatval($param["affiliate_bates"]) : 0;
            $data["affiliate_type"] = isset($param["affiliate_type"]) ? intval($param["affiliate_type"]) : 0;
            $data["affiliate_is_reorder"] = isset($param["affiliate_is_reorder"]) ? intval($param["affiliate_is_reorder"]) : 0;
            $data["affiliate_reorder"] = isset($param["affiliate_reorder"]) ? intval($param["affiliate_reorder"]) : 0;
            $data["affiliate_reorder_type"] = isset($param["affiliate_reorder_type"]) ? intval($param["affiliate_reorder_type"]) : 0;
            $data["affiliate_is_renew"] = isset($param["affiliate_is_renew"]) ? intval($param["affiliate_is_renew"]) : 0;
            $data["affiliate_renew"] = isset($param["affiliate_renew"]) ? intval($param["affiliate_renew"]) : 0;
            $data["affiliate_renew_type"] = isset($param["affiliate_renew_type"]) ? intval($param["affiliate_renew_type"]) : 0;
            $data["create_time"] = time();
            $res = ThinkDbBridge::name("affiliates_product_setting")->insertGetId($data);
            $productName = (string) (ThinkDbBridge::name("products")->where("id", $pid)->value("name") ?: "");
            active_log_final(sprintf($messages["Aff_admin_productaffiAdd"], $productName, $res));
        } else {

            $data["affiliate_enabled"] = isset($param["affiliate_enabled"]) ? floatval($param["affiliate_enabled"]) : 0;
            if ($data["affiliate_enabled"] == 1) {
                $data["affiliate_bates"] = isset($param["affiliate_bates"]) ? floatval($param["affiliate_bates"]) : 0;
                $data["affiliate_type"] = isset($param["affiliate_type"]) ? intval($param["affiliate_type"]) : 0;
            }
            $data["affiliate_is_reorder"] = isset($param["affiliate_is_reorder"]) ? intval($param["affiliate_is_reorder"]) : 0;
            if ($data["affiliate_is_reorder"] == 1) {
                $data["affiliate_reorder"] = isset($param["affiliate_reorder"]) ? intval($param["affiliate_reorder"]) : 0;
                $data["affiliate_reorder_type"] = isset($param["affiliate_reorder_type"]) ? intval($param["affiliate_reorder_type"]) : 0;
            }
            $data["affiliate_is_renew"] = isset($param["affiliate_is_renew"]) ? intval($param["affiliate_is_renew"]) : 0;
            if ($data["affiliate_is_renew"] == 1) {
                $data["affiliate_renew"] = isset($param["affiliate_renew"]) ? intval($param["affiliate_renew"]) : 0;
                $data["affiliate_renew_type"] = isset($param["affiliate_renew_type"]) ? intval($param["affiliate_renew_type"]) : 0;
            }
            $desc = "";
            $bates = $param["affiliate_bates"] ?? 0;
            $type = $param["affiliate_type"] ?? 0;
            $isReorder = $param["affiliate_is_reorder"] ?? 0;
            $reorder = $param["affiliate_reorder"] ?? 0;
            $isRenew = $param["affiliate_is_renew"] ?? 0;
            $renew = $param["affiliate_renew"] ?? 0;
            $enabled = $param["affiliate_enabled"] ?? 0;
            $spg = ThinkDbBridge::name("affiliates_product_setting")->where("pid", $pid)->find();
            if (empty($spg)) {
                return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
            }
            if ($data["affiliate_enabled"] == 1 && $spg["affiliate_bates"] != $bates) {
                $desc .= " 产品推介计划比例" . $spg["affiliate_bates"] . "改为" . $bates;
            }
            if ($data["affiliate_enabled"] == 1 && $spg["affiliate_type"] != $type) {
                $str = "";
                if ($spg["affiliate_type"] == 1) {
                    $str = "金额";
                } else {
                    $str = "百分比";
                }
                if ($type == 1) {
                    $desc .= "产品比例类型由“" . $str . "”改为“金额”，";
                } else {
                    $desc .= "产品比例类型由“" . $str . "”改为“百分比”，";
                }
            }
            if ($data["affiliate_is_reorder"] == 1 && $spg["affiliate_is_reorder"] != $isReorder) {
                if ($spg["affiliate_is_reorder"] == 1) {
                    $desc .= "二次订购由“关闭”改为“开启”，";
                } else {
                    $desc .= "二次订购由“开启”改为“关闭”，";
                }
            }
            if ($data["affiliate_is_reorder"] == 1 && $spg["affiliate_reorder"] != $reorder) {
                $desc .= " 二次订购比例" . $spg["affiliate_reorder"] . "改为" . $reorder;
            }
            if ($data["affiliate_is_renew"] == 1 && $spg["affiliate_is_renew"] != $isRenew) {
                if ($spg["affiliate_is_renew"] == 1) {
                    $desc .= "续费由“关闭”改为“开启”，";
                } else {
                    $desc .= "续费由“开启”改为“关闭”，";
                }
            }
            if ($data["affiliate_is_renew"] == 1 && $spg["affiliate_renew"] != $renew) {
                $desc .= " 续费比例" . $spg["affiliate_renew"] . "改为" . $renew;
            }
            if ($spg["affiliate_enabled"] != $enabled) {
                if ($spg["affiliate_enabled"] == 1) {
                    $desc .= "产品推介计划由“关闭”改为“开启”";
                } else {
                    $desc .= "产品推介计划由“开启”改为“关闭”";
                }
            }
            ThinkDbBridge::name("affiliates_product_setting")->where("id", intval($param["id"] ?? $id))->update($data);
            if (empty($desc)) {
                $desc .= "未做任何修改";
            }
            active_log_final(sprintf($messages["Aff_admin_productaffiPost"], $spg["id"], $desc));
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }
}
