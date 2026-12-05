<?php

namespace App\Services\Cart\OpenApi;

final class Catalogue
{
    public function products($request)
    {
        $param = $request->param();
        $uid = request()->uid;
        $logic = new \app\common\logic\Product();
        $lists = $logic->getListCache();
        if (empty($lists)) {
            $logic->updateListCache();
            $lists = $logic->getListCache();
        }
        $lists = is_array($lists) ? $lists : [];
        $pid = null;
        $group_id = null;
        $fgid = null;
        if (isset($param["product_id"])) {
            $pid = intval($param["product_id"]);
            $group_id = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("gid") ?: 0;
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["group_id"])) {
            $group_id = intval($param["group_id"]);
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["first_group_id"])) {
            $fgid = intval($param["first_group_id"]);
        }
        $gid = 0;
        if ($uid) {
            $gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
        }
        $fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($fgid) {
            if (isset($fgid)) {
                $query->where("id", $fgid);
            }
        })->order("order", "asc")->order("id", "asc")->select()->toArray();
        foreach ($fgs as &$fg) {
            $fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
            $gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($fg, $group_id) {
                $query->where("gid", $fg["id"]);
                if (isset($group_id)) {
                    $query->where("id", $group_id);
                }
            })->order("order", "asc")->select()->toArray();
            foreach ($gs as &$g) {
                $g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
                $tmp = array_filter($lists, function ($v) use($g) {
                    if ($v["gid"] != $g["id"]) {
                        return false;
                    }
                    return true;
                });
                $filter = [];
                foreach ($tmp as $v) {
                    if ($v["ontrial"]) {
                        $v["ontrial"] = ["ontrial" => $v["ontrial"], "ontrial_cycle" => $v["ontrial_cycle"], "ontrial_cycle_type" => $v["ontrial_cycle_type"], "ontrial_price" => $v["ontrial_price"], "ontrial_setup_fee" => $v["ontrial_setup_fee"]];
                    } else {
                        $v["ontrial"] = ["ontrial" => 0];
                    }
                    unset($v["ontrial_cycle"]);
                    unset($v["ontrial_cycle_type"]);
                    unset($v["ontrial_price"]);
                    unset($v["ontrial_setup_fee"]);
                    unset($v["billingcycle_zh"]);
                    if ($v["gid"] = $g["id"]) {
                        if ($gid && isset($v["cgs"][$gid])) {
                            $v["sale_price"] = $v["cgs"][$gid]["sale_price"];
                            $v["bates"] = $v["cgs"][$gid]["bates"];
                        }
                        unset($v["cgs"]);
                        unset($v["gid"]);
                        $filter[] = $v;
                    }
                }
                if (isset($pid)) {
                    $filter = array_filter($filter, function ($v) use($pid) {
                        if ($pid != $v["id"]) {
                            return false;
                        }
                        return true;
                    });
                }
                $g["products"] = array_values($filter);
            }
            $fg["group"] = $gs;
        }
        $data = ["first_group" => $fgs, "currency" => getUserCurrency($uid)];
        return json(["status" => 200, "msg" => "Success message", "data" => $data]);
    }

    public function goods($request)
    {
        $param = $request->param();
        $uid = request()->uid;
        $logic = new \app\common\logic\Product();
        $lists = $logic->getListCache();
        if (empty($lists)) {
            $logic->updateListCache();
            $lists = $logic->getListCache();
        }
        $lists = is_array($lists) ? $lists : [];
        $gid = 0;
        if ($uid) {
            $gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
        }
        $fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($param) {
            if (isset($param["fgid"])) {
                $query->where("id", $param["fgid"]);
            }
        })->order("order", "asc")->order("id", "asc")->select()->toArray();
        foreach ($fgs as &$fg) {
            $fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
            $gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($fg, $param) {
                $query->where("gid", $fg["id"]);
                if (isset($param["gid"])) {
                    $query->where("id", $param["gid"]);
                }
            })->order("order", "asc")->select()->toArray();
            foreach ($gs as &$g) {
                $g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
                $tmp = array_filter($lists, function ($v) use($g) {
                    if ($v["gid"] != $g["id"]) {
                        return false;
                    }
                    return true;
                });
                $filter = [];
                foreach ($tmp as $v) {
                    if ($v["gid"] = $g["id"]) {
                        if ($gid && isset($v["cgs"][$gid])) {
                            $v["sale_price"] = $v["cgs"][$gid]["sale_price"];
                            $v["bates"] = $v["cgs"][$gid]["bates"];
                        }
                        unset($v["cgs"]);
                        $filter[] = $v;
                    }
                }
                if (isset($param["pid"])) {
                    $filter = array_filter($filter, function ($v) use($param) {
                        if ($param["pid"] != $v["id"]) {
                            return false;
                        }
                        return true;
                    });
                }
                $g["products"] = $filter;
            }
            $fg["group"] = $gs;
        }
        $data = ["fgs" => $fgs];
        return json(["status" => 200, "msg" => "请求成功", "data" => $data]);
    }
}
