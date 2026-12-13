<?php

namespace App\Services\Admin\Sales;

use App\Support\ThinkDbBridge;

final class SalesCommissionLadders
{
    public function list(array $params)
    {
        $data = $params;
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "turnover";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "ASC";
        $total = ThinkDbBridge::name("sale_ladder")->count();
        $list = ThinkDbBridge::name("sale_ladder")->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $list]);
    }

    public function create(array $param, $messages)
    {
        $data["turnover"] = isset($param["turnover"]) ? intval($param["turnover"]) : 0;
        $data["bates"] = isset($param["bates"]) ? intval($param["bates"]) : 0;
        $data["is_flag"] = isset($param["is_flag"]) ? intval($param["is_flag"]) : 0;
        $cid = ThinkDbBridge::name("sale_ladder")->insertGetId($data);
        if (!$cid) {
            return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
        active_log(sprintf($messages["Sale_admin_addSaleladder"], $cid));
        return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS")]);
    }

    public function editOptions(array $params)
    {
        $id = intval($params["id"] ?? 0);
        if (empty($id)) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        $spg = ThinkDbBridge::name("sale_ladder")->where("id", $id)->find();
        $data = ["ladder" => $spg];
        return jsonrule(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function update(array $param, $messages)
    {
        $data["turnover"] = isset($param["turnover"]) ? floatval($param["turnover"]) : 0;
        $data["bates"] = isset($param["bates"]) ? floatval($param["bates"]) : 0;
        $data["is_flag"] = isset($param["is_flag"]) ? intval($param["is_flag"]) : 0;
        $desc = "";
        $spg = ThinkDbBridge::name("sale_ladder")->where("id", $param["id"])->find();
        if ($spg["turnover"] != $param["turnover"]) {
            $desc .= "营业额由“" . $spg["turnover"] . "”改为“" . $param["turnover"] . "”，";
        }
        if ($spg["bates"] != $param["bates"]) {
            $desc .= " 提成比例" . $spg["bates"] . "”改为“" . $param["bates"] . "”，";
        }
        if ($spg["is_flag"] != $param["is_flag"]) {
            if ($spg["is_flag"] == 1) {
                $desc .= "阶梯提成由“关闭”改为“开启”，";
            } else {
                $desc .= "阶梯提成由“开启”改为“关闭”，";
            }
        }
        ThinkDbBridge::name("sale_ladder")->where("id", $param["id"])->update($data);
        if (empty($desc)) {
            $desc .= "没有任何修改";
        }
        active_log(sprintf($messages["Sale_admin_editSaleladder"], $param["id"], $desc));
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function delete(array $params, $messages)
    {
        $id = intval($params["id"] ?? 0);
        $res = ThinkDbBridge::name("sale_ladder")->where("id", $id)->find();
        if (!empty($res)) {
            ThinkDbBridge::name("sale_ladder")->where("id", $id)->delete();
            active_log(sprintf($messages["Sale_admin_delSaleladder"], $id));
            return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
        }
    }
}
