<?php

namespace App\Services\Theme;

use App\Services\Content\ArticleWriter;
use App\Services\Content\PublicArticles;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ContentViewData
{
    public function cateList($parent_id)
    {
        $list = PublicArticles::categories((int) $parent_id)->orderByDesc('id')->get()->map(static fn ($row) => (array) $row)->all();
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
            $query->where('hidden', '0');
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
        $categories = PublicArticles::categories((int) $cate_id, includeRoots: $parent_id > 0 || is_array($cid));
        $query = DB::table('news_menu as m')->leftJoin('news as n', 'm.id', '=', 'n.relid')->where('m.hidden', '0');
        if ($parent_id > 0) {
            $category = $categories->where('id', $parent_id)->first(['title']);
            if (!$category) {
                return false;
            }
            $query->where('m.parent_id', $parent_id);
        } else {
            if (is_array($cid)) {
                $query->whereIn('m.parent_id', $categories->whereIn('id', $cid)->select('id'));
            } else {
                $query->whereIn('m.parent_id', $categories->pluck('id')->all());
            }
        }
        if (is_string($param['search'] ?? null)) {
            $search = '%'.$param['search'].'%';
            $query->where(static fn ($match) => $match->where('n.content', 'like', $search)->orWhere('m.title', 'like', $search));
        }
        $count = $query->count();
        $news_menu = $query->orderBy('m.push_time', $order)->forPage($page, $pagecount)->get(['m.*']);
        $url = $uploadUrl;
        $returndata["list"] = $news_menu->map(function ($row) use ($url) {
            $v = (array) $row + ['news.content' => ''];
            $v["head_img"] = isset($v["head_img"][0]) ? $url . $v["head_img"] : "";
            $v["create_date"] = date("Y-m-d", $v["create_time"]);
            $v["update_date"] = date("Y-m-d", $v["update_time"]);
            $v["push_date"] = date("Y-m-d", $v["push_time"]);
            return $v;
        })->all();
        $returndata["pagecount"] = $pagecount;
        $returndata["page"] = $page;
        $returndata["search"] = $param["search"] ?? null;
        $returndata["total_page"] = ceil($count / $pagecount);
        $returndata["count"] = $count;
        if ($parent_id > 0) {
            $returndata["cateid"] = $parent_id;
            $returndata["catename"] = $category->title;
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
        $visible = PublicArticles::query((int) $cate_id);
        $new_content = (array) (clone $visible)->leftJoin('news as n', 'n.relid', '=', 'm.id')
            ->leftJoin('news_type as nt', 'nt.id', '=', 'm.parent_id')->leftJoin('user as u', 'u.id', '=', 'm.admin_id')
            ->where('m.id', $id)->first(['m.*', 'n.content', 'u.user_nickname as author', 'nt.title as cate_name']);
        if (empty($new_content)) {
            return false;
        }
        unset($new_content["admin_id"]);
        $new_content["head_img"] = isset($new_content["head_img"][0]) ? $uploadUrl . $new_content["head_img"] : "";
        $new_content['content'] = ArticleWriter::decodeBody($new_content['content']);
        DB::table('news_menu')->where('id', $id)->where('hidden', '0')->increment('read');
        $new_content['next'] = $this->neighbor(clone $visible, '<', $id, 'desc');
        $new_content['prev'] = $this->neighbor($visible, '>', $id, 'asc');

        return $new_content;
    }

    private function neighbor(Builder $query, string $operator, int $id, string $order): ?array
    {
        $row = $query->where('m.id', $operator, $id)->orderBy('m.id', $order)->first(['m.id', 'm.title']);

        return $row ? (array) $row : null;
    }
}
