<?php

namespace App\Services\Settings;

use App\Support\ThinkDbBridge;

/** Settings use cases behind the legacy ConfigGeneral HTTP entry points. */
final class NavigationSettings
{
    public function __construct(private readonly SettingsContext $context) {}

    /**
     * @title 产品分类--页面
     * @description 接口说明:产品分类--页面
     * @author lgd
     * @url /admin/config_general/productgroup_page
     * @return groupname:产品组菜单名
     * @return fa_icon:图标
     * @method get
     */
    public function productgroupPage()
    {
        $data = \App\Support\ThinkDbBridge::name("nav_group")->order("order", "asc")->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 产品分类排序
     * @description 接口说明:产品分类排序
     * @author wyh
     * @url /admin/config_general/navgrouporder
     * @param .name:id type:int require:0 default:0 other: desc:拖曳id
     * @param .name:suf_id type:int require:0 default:0 other: desc:拖曳后 后一个分类id
     * @method get
     */
    public function navGroupOrder()
    {
        if (!configuration("nav_group_init")) {
            $ids = \App\Support\ThinkDbBridge::name("nav_group")->column("id");
            $i = 0;
            foreach ($ids as $v) {
                $i++;
                \App\Support\ThinkDbBridge::name("nav_group")->where("id", $v)->update(["order" => $i]);
            }
            updateConfiguration("nav_group_init", 1);
        }
        $param = $this->context->request->param();
        $id = intval($param["id"] ?? 0);
        $suf_id = intval($param["suf_id"] ?? 0);
        if ($suf_id) {
            $suf_order = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $suf_id)->value("order");
            \App\Support\ThinkDbBridge::name("nav_group")->where("order", ">=", $suf_order)->setInc("order");
            \App\Support\ThinkDbBridge::name("nav_group")->where("id", $id)->update(["order" => $suf_order]);
        } else {
            $max_order = \App\Support\ThinkDbBridge::name("nav_group")->max("order");
            \App\Support\ThinkDbBridge::name("nav_group")->where("id", $id)->update(["order" => $max_order + 1]);
        }
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
    }

    /**
     * @title 产品分类--列表
     * @description 接口说明:产品分类--页面
     * @author lgd
     * @url /admin/config_general/productgroup_list
     * @param .name:id type:int require:0 default:0 other: desc:id
     * @return groupname:产品组菜单名
     * @return fa_icon:图标
     * @method get
     */
    public function productgroupList()
    {
        $params = $this->context->request->param();
        $id = isset($params["id"]) && !empty($params["id"]) ? intval($params["id"]) : 0;
        $data = \App\Support\ThinkDbBridge::name("nav_group")->where("id", "neq", $id)->select()->toArray();
        return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    /**
     * @title 产品分类提交
     * @description 产品分类提交
     * @author lgd
     * @url /admin/config_general/productgroup
     * @method POST
     * @param .name:id type:int require:0 default:0 other: desc:id
     * @param .name:toid type:int require:0 default:0 other: desc:toid
     * @param .name:data type:array require:0 default:0 other: desc:数组
     * @param .name:data.id type:int require:0 default:0 other: desc:id
     * @param .name:data.groupname type:string require:0 default:0 other: desc:分组名
     * @param .name:data.fa_icon type:string require:0 default:0 other: desc:图标
     * @param .name:type type:int require:0 default:0 other: desc:1删除0其他
     */
    public function productGroupPost()
    {
        if ($this->context->request->isPost()) {
            $params = $this->context->request->param();
            $id = isset($params["id"]) && !empty($params["id"]) ? intval($params["id"]) : 0;
            $toid = isset($params["toid"]) && !empty($params["toid"]) ? intval($params["toid"]) : 0;
            $type = isset($params["type"]) && !empty($params["type"]) ? intval($params["type"]) : 0;
            $data = $params["data"] ?? [];
            if ($type == 1) {
                if (empty($id)) {
                    return jsonrule(["status" => 400, "msg" => "参数错误"]);
                } else {
                    $data = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $id)->delete();
                    $data = \App\Support\ThinkDbBridge::name("nav_group_user")->where("groupid", $id)->delete();
                    $data = \App\Support\ThinkDbBridge::name("products")->where("groupid", $id)->update(["groupid" => $toid]);
                    active_log_final(sprintf($this->context->language["ConfigGen_admin_delpg"], $id));
                }
            } else {
                if (!is_array($data)) {
                    return jsonrule(["status" => 400, "msg" => "参数错误"]);
                }
                foreach ($data as $key => $val) {
                    if ($val["id"] == 0) {
                        $data1 = ["groupname" => htmlspecialchars_decode($val["groupname"]), "fa_icon" => $val["fa_icon"]];
                        $res = \App\Support\ThinkDbBridge::name("nav_group")->insertGetId($data1);
                        active_log_final(sprintf($this->context->language["ConfigGen_admin_addpg"], $res));
                    } else {
                        $ng = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $val["id"])->find();
                        $desc = "";
                        $data1 = ["groupname" => htmlspecialchars_decode($val["groupname"]), "fa_icon" => $val["fa_icon"]];
                        if ($ng["groupname"] != $data1["groupname"]) {
                            $desc .= " 分组名" . $ng["groupname"] . "改为" . $data1["groupname"];
                        }
                        if ($ng["fa_icon"] != $data1["fa_icon"]) {
                            $desc .= " 图标" . $ng["fa_icon"] . "改为" . $data1["fa_icon"];
                        }
                        $res = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $val["id"])->update($data1);
                        if ($desc != "") {
                            active_log_final(sprintf($this->context->language["ConfigGen_admin_editpg"], $res, $desc));
                        }
                    }
                }
            }
            return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
        }
    }
}
