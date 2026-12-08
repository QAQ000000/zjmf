<?php

namespace App\Services\ProductOptions\Admin;

final class GroupCatalogue
{
    public function groupsList($params)
    {
        $order = isset($params["order"][0]) ? trim($params["order"]) : "id";
        $sort = isset($params["sort"][0]) ? trim($params["sort"]) : "desc";
        $keywords = isset($params["keywords"]) ? trim($params["keywords"]) : "";
        $list = \App\Support\ThinkDbBridge::name("product_config_groups")->where("global", 1)->where(function (\think\db\Query $query) use($keywords) {
            if (!empty($keywords)) {
                $query->where("name", "like", "%{$keywords}%");
            }
        })->order($order, $sort)->field("id,name,description")->select()->toArray();
        $listFilter = [];
        foreach ($list as $key => $value) {
            $products = \App\Support\ThinkDbBridge::name("product_config_links")->alias("a")->field("b.id,b.name,b.type")->leftJoin("products b", "a.pid = b.id")->where("a.gid", $value["id"])->where(function (\think\db\Query $query) use($value) {
            })->select()->toArray();
            foreach ($products as $k => $product) {
                $products[$k]["name"] = "<a class=\"el-link el-link--primary is-underline\" href=\"#/edit-product?id=" . $product["id"] . "\"><span class=\"el-link--inner\" style=\"display: block;height: 24px;line-height: 24px;\">" . $product["name"] . "</span></a>";
            }
            $value["products"] = implode(",", array_column($products, "name"));
            $listFilter[] = $value;
        }
        $product_type = config("product_type");
        unset($product_type["dcim"]);
        unset($product_type["dcimcloud"]);
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $listFilter, "type" => $product_type];
    }

    public function searchPage()
    {
        $product_type = config("product_type");
        unset($product_type["dcim"]);
        unset($product_type["dcimcloud"]);
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "type" => $product_type];
    }

    public function createGroups($params)
    {
        $param = $params;
        $where = [];
        if (isset($param["type"]) && $param["type"] > 0 && $param["type"] < 4) {
            $where[] = ["pg.type", "=", \intval($param["type"])];
        }
        $result = \App\Support\ThinkDbBridge::name("products")->alias("p")->fieldRaw("pg.name as pg_name,p.name as p_name,p.id as p_id,CONCAT(pg.name,\"：\",p.name) as link,pg.type")->leftJoin("product_groups pg", "p.gid = pg.id")->where($where)->select();
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "products" => $result];
    }

    public function editGroups($params)
    {
        $where = [];
        if (isset($params["type"]) && $params["type"] > 0 && $params["type"] < 4) {
            $where[] = ["pg.type", "=", \intval($params["type"])];
        }
        $gid = intval($params["gid"]);
        if ($gid) {
            $groups = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->find();
            // find() 查不到时返回 null，PHP 8 下需先兜底
            $groupsfilter = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $groups ?: []);
            $pids = \App\Support\ThinkDbBridge::name("product_config_links")->field("pid")->where("gid", $gid)->select();
            $prolink = \App\Support\ThinkDbBridge::name("products")->alias("p")->fieldRaw("pg.name as pg_name,p.name as p_name,p.id as p_id,CONCAT(pg.name,\"：\",p.name) as link,pg.type")->leftJoin("product_groups pg", "p.gid = pg.id")->where($where)->select();
            $options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("linkage_pid", 0)->where("linkage_top_pid", 0)->select();
            return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "group" => $groupsfilter, "pid" => $pids, "product" => $prolink, "options" => $options, "edition" => getEdition()];
        }
        return ["status" => 400, "msg" => lang("ID_ERROR")];
    }

    public function duplicateGroups()
    {
        $result = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("pcg")->fieldRaw("id,name,description,CONCAT(name,\"--\",description) as links")->where("global", 1)->select();
        if ($result) {
            return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "groups" => $result];
        }
        return ["status" => 400, "msg" => lang("ERROR MESSAGE")];
    }

    public function configOptionsCheckOs()
    {
        $microtime = microtime(true);
        $products = \App\Support\ThinkDbBridge::name("products")->alias("a")->leftJoin("servers s", "s.gid=a.server_group")->leftJoin("product_config_links b", "a.id=b.pid")->leftJoin("shd_product_config_options c", "b.gid=c.gid")->field("a.id as pid,a.name,s.server_type as type")->whereRaw("(s.server_type='dcimcloud' OR s.server_type='dcim') AND s.gid>0 AND a.server_group>0 AND c.option_type=5 AND (a.api_type='normal' OR a.api_type='')")->order("a.id", "desc")->select()->toArray();
        return ["status" => 200, "products" => $products];
    }
}
