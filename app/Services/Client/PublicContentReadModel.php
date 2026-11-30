<?php

namespace App\Services\Client;

use App\Services\Logic\Download;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Public JSON projections; private article visibility is evaluated for this request only. */
final class PublicContentReadModel
{
    public function news(Request $request, ?int $id = null): ?array
    {
        $query = DB::table('news_menu as m')->join('news_type as c', 'c.id', '=', 'm.parent_id')
            ->leftJoin('news as n', 'n.relid', '=', 'm.id')->where('m.hidden', 0)->where('c.hidden', 0);
        if ($id !== null) {
            $row = $query->where('m.id', $id)->first(['m.id', 'm.title', 'm.push_time', 'm.description', 'n.content']);

            return $row ? $this->article((array) $row) : null;
        }
        $categories = DB::table('news_type')->where('hidden', 0)->where('parent_id', 1)->orderBy('sort')->get(['id', 'title as name'])->all();
        $category = $request->integer('category');
        $ids = array_merge([1], array_map(static fn ($row) => (int) $row->id, $categories));
        $query->whereIn('m.parent_id', $category > 0 ? (in_array($category, $ids, true) ? [$category] : []) : $ids);
        $keyword = $this->keyword($request);
        if ($keyword !== '') {
            $query->where('m.title', 'like', '%'.$keyword.'%');
        }

        return $this->page($query, $request, ['m.id', 'm.title', 'm.push_time', 'm.description'], 'm.push_time')
            + ['categories' => array_map(static fn ($row) => (array) $row, $categories)];
    }

    public function knowledgebase(Request $request, ?int $id = null): ?array
    {
        $uid = (int) $request->attributes->get('uid', 0);
        $hasHost = $uid > 0 && DB::table('host')->where('uid', $uid)->where('domainstatus', 'Active')->exists();
        $query = DB::table('knowledge_base as a')->where('a.hidden', 0)
            ->when($uid === 0, static fn ($q) => $q->where('a.login_view', 0))
            ->when(! $hasHost, static fn ($q) => $q->where('a.host_view', 0))
            ->whereExists(static fn ($q) => $q->selectRaw('1')->from('knowledge_base_links as l')
                ->join('knowledge_base_cats as c', 'c.id', '=', 'l.category_id')
                ->whereColumn('l.article_id', 'a.id')->where('c.hidden', 0));
        if ($id !== null) {
            $row = $query->where('a.id', $id)->first(['a.id', 'a.title', 'a.article as content', 'a.views', 'a.public_time', 'a.public_by']);

            return $row ? $this->article((array) $row) : null;
        }
        $categories = DB::table('knowledge_base_cats')->where('hidden', 0)->orderBy('id')->get(['id', 'name', 'description'])->all();
        if ($category = $request->integer('category')) {
            $query->whereExists(static fn ($q) => $q->selectRaw('1')->from('knowledge_base_links as filter')
                ->join('knowledge_base_cats as selected_category', 'selected_category.id', '=', 'filter.category_id')
                ->whereColumn('filter.article_id', 'a.id')->where('filter.category_id', $category)->where('selected_category.hidden', 0));
        }
        if (($keyword = $this->keyword($request)) !== '') {
            $query->where('a.title', 'like', '%'.$keyword.'%');
        }

        return $this->page($query, $request, ['a.id', 'a.title', 'a.public_time', 'a.public_by', 'a.views'], 'a.order', 'asc')
            + ['categories' => array_map(static fn ($row) => (array) $row, $categories)];
    }

    public function downloads(Request $request): array
    {
        $categories = app(Download::class)->getClientCategorySummaries();
        $query = DB::table('downloads as d')->where('d.hidden', 0)
            ->whereIn('d.category', array_column($categories, 'id'));
        if ($category = $request->integer('category')) {
            $query->where('d.category', $category);
        }
        if (($keyword = $this->keyword($request)) !== '') {
            $query->where('d.title', 'like', '%'.$keyword.'%');
        }

        return $this->page($query, $request, ['d.id', 'd.title', 'd.description', 'd.downloads', 'd.clientsonly', 'd.productdownload'], 'd.id')
            + ['categories' => $categories];
    }

    private function keyword(Request $request): string
    {
        $value = $request->query('search', '');

        return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
    }

    private function article(array $row): array
    {
        // Back-office editors store escaped markup in some legacy rows. The Vue RichText
        // component sanitizes this decoded HTML instead of executing editor output.
        $row['content'] = htmlspecialchars_decode((string) ($row['content'] ?? ''), ENT_QUOTES);

        return $row;
    }

    private function page(Builder $query, Request $request, array $fields, string $order, string $direction = 'desc'): array
    {
        $page = max(1, min($request->integer('page', 1), 1000000));
        $limit = max(1, min($request->integer('limit', 20), 100));
        $total = (clone $query)->count();
        $list = $query->orderBy($order, $direction)->orderByDesc($fields[0])->forPage($page, $limit)->get($fields)
            ->map(static fn ($row) => (array) $row)->all();

        return compact('list', 'total', 'page', 'limit');
    }
}
