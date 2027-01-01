<?php

namespace App\Services\Clients\Home;

use App\Support\ContactPermissions;

final class AccountActivity
{
    public function user_action_log(\think\Request $request)
    {
        ContactPermissions::require($request->laravelRequest(), 'profile');
        $page = $request->param("page", 1);
        $limit = $request->param("limit", 10);
        $orderby = $request->param("orderby", "id");
        $sort = $request->param("sort", "desc");
        $where[] = ["uid", "=", $request->uid];
        $param = $request->param();
        $where[] = ["type", "=", 1];
        $res = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["keywords"])) {
                $search_desc = $param["keywords"];
                $query->whereOr("description", "like", "%{$search_desc}%");
                $query->whereOr("ipaddr", "like", "%{$search_desc}%");
            }
        })->withAttr("ipaddr", function ($value, $data) {
            if (empty($data["port"])) {
                return $value;
            } else {
                return $value .= ":" . $data["port"];
            }
        })->page($page, $limit)->order($orderby, $sort)->select()->toArray();
        foreach ($res as $key => $value) {
            $res[$key]["username"] = $value["user"];
            $res[$key]["url"] = $value["description"];
            $res[$key]["ip"] = $value["ipaddr"];
        }
        $count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where(function (\think\db\Query $query) use($param) {
            if (!empty($param["keywords"])) {
                $search_desc = $param["keywords"];
                $query->whereOr("description", "like", "%{$search_desc}%");
                $query->whereOr("ipaddr", "like", "%{$search_desc}%");
            }
        })->count();
        $data = ["sum" => $count, "list" => $res, "page" => $page, "limit" => $limit];
        return json(["data" => $data, "status" => "200", "msg" => "ok"]);
    }
}
