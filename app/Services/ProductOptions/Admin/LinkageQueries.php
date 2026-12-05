<?php

namespace App\Services\ProductOptions\Admin;

final class LinkageQueries
{
    public function getNextLinkAgeList($params)
    {
        $param = $params;
        $subPid = $param["id"] ?? 0;
        $id = intval($subPid);
        if ($id <= 0) {
            return ["status" => 400, "msg" => lang("ERROR MESSAGE"), "data" => ["sub_pid" => $id]];
        }
        try {
            $config_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("linkage_pid", $id)->value("config_id");
            if (!$config_id) {
                return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["sub_pid" => $subPid]];
            }
            $option_data = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $config_id)->find();
            if (!$option_data) {
                return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["sub_pid" => $subPid]];
            }
            $option_sub = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $config_id)->order("sort_order", "desc")->select()->toArray();
            $option_sub = array_map(function ($v) {
                $v["disable"] = false;
                return $v;
            }, $option_sub);
            $option_data["sub_son"] = $option_sub;
            $option_data["sub_pid"] = $subPid;
            return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $option_data];
        } catch (\think\Exception $e) {
            return ["status" => 400, "msg" => $e->getMessage(), "data" => ["sub_pid" => $subPid]];
        }
    }

    public function getLinkAgeList($cid, $request)
    {
        $configOptions = new \app\common\logic\ConfigOptions();
        $list = $configOptions->getLinkAgeList($request);
        $arr = ["cid" => $cid];
        if ($request->sub_id) {
            $arr["sub_id"] = $request->sub_id;
        }
        $list = $configOptions->setLinkAgeListDefaultVal($list, $arr);
        if ($request->get_focus) {
            $sub_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $request->sub_id)->value("linkage_level");
            if (!$sub_data) {
                return $list;
            }
            $level_len = count(explode("-", $sub_data));
            if (count($list) < $level_len) {
                $list[] = [];
            }
        }
        return $list;
    }
}
