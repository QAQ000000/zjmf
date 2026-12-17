<?php

namespace App\Services\Admin\Sales;

use App\Support\ThinkDbBridge;

final class SalesProductGroups
{
    public function list(array $params)
    {
        $data = $params;
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "ASC";
        $data["group_name"] = !empty($params["group_name"]) ? trim($params["group_name"]) : "";
        $data["bates"] = !empty($params["bates"]) ? trim($params["bates"]) : "";
        $total = ThinkDbBridge::name("sales_product_groups")->where(function (\think\db\Query $query) use($data) {
            if (!empty($data["group_name"])) {
                $query->where("group_name", "like", "%" . trim($data["group_name"]) . "%");
            }
            if (!empty($data["bates"])) {
                $query->where("bates", "like", "%" . trim($data["bates"]) . "%");
            }
        })->count();
        $list = ThinkDbBridge::name("sales_product_groups")->where(function (\think\db\Query $query) use($data) {
            if (!empty($data["group_name"])) {
                $query->where("group_name", "like", "%" . trim($data["group_name"]) . "%");
            }
            if (!empty($data["bates"])) {
                $query->where("bates", "like", "%" . trim($data["bates"]) . "%");
            }
        })->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $list]);
    }

    public function createOptions()
    {
        $groups = getProductLists();
        $data = ["group" => $groups];
        return jsonrule(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function create(array $param, \app\admin\validate\SaleValidate $validate, $messages)
    {
        unset($param["request_time"]);
        unset($param["languagesys"]);
        $sale = array_map(function ($v) {
            return is_array($v) ? $v : trim((string) $v);
        }, $param);
        if (!$validate->scene("add_salegroup")->check($sale)) {
            return json(["status" => 400, "msg" => $validate->getError()]);
        }
        $pids = $param["pids"];
        $param["pids"] = implode(",", $param["pids"]);
        $cid = ThinkDbBridge::name("sales_product_groups")->insertGetId($param);
        foreach ($pids as $item) {
            $data = ["pid" => $item, "gid" => $cid];
            ThinkDbBridge::name("sale_products")->insertGetId($data);
        }
        if (!$cid) {
            return json(["status" => 400, "msg" => lang("ADD FAIL")]);
        }
        active_log(sprintf($messages["Sale_admin_addSalegroup"], $cid));
        return json(["status" => 200, "msg" => lang("ADD SUCCESS")]);
    }

    public function editOptions(array $params)
    {
        $id = intval($params["id"] ?? 0);
        $spg = ThinkDbBridge::name("sales_product_groups")->where("id", $id)->find();
        if (!$spg) {
            return jsonrule(["status" => 400, "msg" => "产品组不存在"]);
        }
        $groups = getProductListss($id);
        $spg["pids"] = ($spg["pids"] ?? "") === "" ? [] : explode(",", $spg["pids"]);
        foreach ($spg["pids"] as $key => $val) {
            $spg["pids"][$key] = \intval($val);
        }
        $data = ["group" => $groups, "spg" => $spg];
        return jsonrule(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function update(array $param, \app\admin\validate\SaleValidate $validate, $messages)
    {
        $sale = array_map(function ($v) {
            return is_array($v) ? $v : trim((string) $v);
        }, $param);
        if (empty($param["id"])) {
            return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
        }
        if (!$validate->scene("add_salegroup")->check($sale)) {
            return jsonrule(["status" => 400, "msg" => $validate->getError()]);
        }
        $desc = "";
        $spg = ThinkDbBridge::name("sales_product_groups")->where("id", $param["id"])->find();
        $data["group_name"] = $param["group_name"];
        if ($spg["group_name"] != $param["group_name"]) {
            $desc .= "分组名由“" . $spg["group_name"] . "”改为“" . $param["group_name"] . "”，";
        }
        $data["bates"] = $param["bates"];
        if ($spg["bates"] != $param["bates"]) {
            $desc .= "提成比例由“" . $spg["bates"] . "”改为“" . $param["bates"] . "”，";
        }
        $data["renew_bates"] = $param["renew_bates"];
        if ($spg["renew_bates"] != $param["renew_bates"]) {
            $desc .= "续费提成比例由“" . $spg["bates"] . "”改为“" . $param["bates"] . "”，";
        }
        $data["upgrade_bates"] = $param["upgrade_bates"];
        if ($spg["upgrade_bates"] != $param["upgrade_bates"]) {
            $desc .= "升降级提成比例由“" . $spg["bates"] . "”改为“" . $param["bates"] . "”，";
        }
        $data["is_renew"] = $param["is_renew"];
        if ($spg["is_renew"] != $param["is_renew"]) {
            if ($spg["is_renew"] == 1) {
                $desc .= "续费计算由“关闭”改为“开启”，";
            } else {
                $desc .= "续费计算由“开启”改为“关闭”，";
            }
        }
        $data["updategrade"] = $param["updategrade"];
        if ($spg["updategrade"] != $param["updategrade"]) {
            if ($spg["updategrade"] == 1) {
                $desc .= "计算升降级由“关闭”改为“开启”，";
            } else {
                $desc .= "计算升降级由“开启”改为“关闭”，";
            }
        }
        $data["pids"] = implode(",", $param["pids"]);
        ThinkDbBridge::startTrans();
        try {
            ThinkDbBridge::name("sale_products")->where("gid", $param["id"])->delete();
            ThinkDbBridge::name("sales_product_groups")->where("id", $param["id"])->update($data);
            foreach ($param["pids"] as $item) {
                $datas = ["pid" => $item, "gid" => $param["id"]];
                ThinkDbBridge::name("sale_products")->insertGetId($datas);
            }
            ThinkDbBridge::commit();
        } catch (\Exception $e) {
            ThinkDbBridge::rollback();
            return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
        }
        if (empty($desc)) {
            $desc .= "没有任何修改";
        }
        active_log(sprintf($messages["Sale_admin_editSalegroup"], $param["id"], $desc));
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    public function delete(array $params, $messages)
    {
        $id = intval($params["id"] ?? 0);
        $res = ThinkDbBridge::name("sales_product_groups")->where("id", $id)->find();
        if (!empty($res)) {
            ThinkDbBridge::name("sale_products")->where("gid", $id)->delete();
            ThinkDbBridge::name("sales_product_groups")->where("id", $id)->delete();
            active_log(sprintf($messages["Sale_admin_delSalegroup"], $id));
            return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
        } else {
            return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
        }
    }
}
