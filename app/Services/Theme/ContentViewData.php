<?php

namespace App\Services\Theme;

use Illuminate\Support\Facades\DB;

final class ContentViewData
{
    public function cateList($parent_id)
    {
        $list = \App\Support\ThinkDbBridge::name("news_type")->where(["hidden" => 0, "parent_id" => $parent_id])->order("id", "DESC")->select()->toArray();
        $counts = self::categoryCounts(array_column($list, "id"));
        $data = [];
        foreach ($list as $k => $v) {
            $data[$k] = $v;
            $data[$k]["count"] = $counts[$v["id"]] ?? 0;
        }
        return $data;
    }

    public static function categoryCounts(array $ids, bool $visibleOnly = true): array
    {
        if ($ids === []) {
            return [];
        }
        $query = DB::table("news_menu")->whereIn("parent_id", $ids);
        if ($visibleOnly) {
            $query->where("hidden", 0);
        }
        $counts = [];
        foreach ($query->select("parent_id")->selectRaw("COUNT(*) as article_count")->groupBy("parent_id")->get() as $row) {
            $counts[$row->parent_id] = (int) $row->article_count;
        }
        return $counts;
    }

    public function nList($param, $cate_id, $uploadUrl)
    {
        $returndata = [];
        $tagDataVal = $param["tagDataVal"] ?? [];
        $tagDataVal_num = (int) ($tagDataVal["num"] ?? 0);
        $cid = $tagDataVal["cid"] ?? null;
        $pagecount = ($param["limit"] ?? 0) ?: ($tagDataVal_num > 0 ? $tagDataVal_num : 10);
        $order = $tagDataVal["order"] ?? "DESC";
        $order = in_array($order, ["desc", "asc"], true) ? $order : "DESC";
        $view = $param["data"] ?? "";
        $parent_id = $view === "ListCate" ? ($param["html2"] ?? 0) : 0;
        $pageKey = match ($view) {
            "ListCate" => "html3",
            "Search" => "page",
            default => "html2",
        };
        $page = max(1, (int) ($param[$pageKey] ?? 0));
        $where = [["hidden", "=", 0]];
        if (isset($parent_id) && $parent_id > 0) {
            $where[] = ["parent_id", "=", $parent_id];
        } else {
            if (is_array($cid)) {
                $where[] = ["parent_id", "in", $cid];
            } else {
                $tmp_list = \App\Support\ThinkDbBridge::name("news_type")->where(["parent_id" => $cate_id, "hidden" => 0])->select()->toArray();
                $tmp_ids = array_column($tmp_list, "id");
                $where[] = ["parent_id", "in", $tmp_ids];
            }
        }
        if (isset($param["search"])) {
            $where[] = ["content|title", "LIKE", "%" . $param["search"] . "%", "OR"];
        }
        $news_menu = \App\Support\ThinkDbBridge::name("news_menu as m")->field("m.*")->leftJoin("news", "m.id=news.relid")->where($where)->withAttr("news.content", function ($value) {
            return mb_substr((string) ($value ?? ""), 0, 50);
        })->order("push_time", $order)->page($page, $pagecount)->select()->toArray();
        $count = \App\Support\ThinkDbBridge::name("news_menu as m")->leftJoin("news", "m.id=news.relid")->where($where)->count();
        $url = $uploadUrl;
        $returndata["list"] = array_map(function ($v) use($url) {
            $v["head_img"] = isset($v["head_img"][0]) ? $url . $v["head_img"] : "";
            $v["create_date"] = date("Y-m-d", $v["create_time"]);
            $v["update_date"] = date("Y-m-d", $v["update_time"]);
            $v["push_date"] = date("Y-m-d", $v["push_time"]);
            return $v;
        }, $news_menu);
        $returndata["pagecount"] = $pagecount;
        $returndata["page"] = $page;
        $returndata["search"] = $param["search"] ?? null;
        $returndata["total_page"] = ceil($count / $pagecount);
        $returndata["count"] = $count;
        if ($parent_id > 0) {
            $news_type = \App\Support\ThinkDbBridge::name("news_type")->where(["id" => $parent_id, "hidden" => 0])->find();
            if (empty($news_type["id"])) {
                return false;
            }
            $returndata["cateid"] = $parent_id;
            $returndata["catename"] = $news_type["title"];
        }
        if ($returndata["total_page"] > 1) {
            $num = 3;
            $returndata["previous"] = $page == 1 ? 0 : $page - 1;
            $returndata["next"] = $returndata["total_page"] <= $page ? 0 : $page + 1;
            $returndata["start"] = $page;
            $returndata["num"] = $page + $num > $returndata["total_page"] ? $returndata["total_page"] : $page + $num;
            if ($returndata["num"] - $returndata["start"] < $num) {
                $returndata["start"] = $returndata["num"] - $num > 0 ? $returndata["num"] - $num : 1;
            }
            $returndata["num"] = $returndata["num"] + 1;
        }
        return $returndata;
    }

    public function content($id, $cate_id, $uploadUrl)
    {
        $id = intval($id);
        if (empty($id)) {
            return "";
        }
        $new_content = \App\Support\ThinkDbBridge::name("news_menu")->field("m.*,n.content,u.user_nickname as author,nt.title as cate_name")->alias("m")->leftJoin("news n", "n.relid=m.id")->leftJoin("news_type nt", "nt.id=m.parent_id")->leftJoin("shd_user u", "u.id=m.admin_id")->where("m.id", $id)->find();
        if (empty($new_content)) {
            return false;
        }
        unset($new_content["admin_id"]);
        $new_content["head_img"] = isset($new_content["head_img"][0]) ? $uploadUrl . $new_content["head_img"] : "";
        $new_content["content"] = htmlspecialchars_decode(htmlspecialchars_decode($new_content["content"]));
        $returndata = $new_content;
        $where = [["hidden", "=", 0]];
        $parent = \App\Support\ThinkDbBridge::name("news_type")->field("id")->where("parent_id", $cate_id)->select()->toArray();
        $parent = implode(",", array_column($parent, "id"));
        \App\Support\ThinkDbBridge::name("news_menu")->where("id", $id)->update(["read" => $new_content["read"] + 1]);
        $returndata["next"] = \App\Support\ThinkDbBridge::name("news_menu")->alias("m")->field("m.id,m.title")->where(array_merge($where, [["id", "<", $id]]))->whereIn("parent_id", $parent)->order("id", "desc")->find();
        $returndata["prev"] = \App\Support\ThinkDbBridge::name("news_menu")->alias("m")->field("m.id,m.title")->where(array_merge($where, [["id", ">", $id]]))->whereIn("parent_id", $parent)->order("id", "asc")->find();
        return $returndata;
    }
}
