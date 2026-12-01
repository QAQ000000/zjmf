<?php

namespace App\Services\Theme;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Presentation-only data for the installed Blade themes; never changes global timezone. */
final class ThemeComposer
{
    public function compose(View $view): void
    {
        $data = $view->getData();
        $depot = $data['CustomDepot'] ?? [];
        $hour = (int) Carbon::now('Asia/Shanghai')->format('G');
        $night = ($depot['OpenNight'] ?? null) == '1'
            && (($depot['QJNight'] ?? null) == '1'
                || $hour >= ($depot['StartNight'] ?? null ?: 20)
                || $hour <= ($depot['EndNight'] ?? null ?: 8));
        $view->with('Night', $night ? ' data-theme="dark"' : '');
        // The old language selector uses the URL path, not user-controlled auth attributes.
        $view->with('path', '/'.ltrim(request()->path(), '/'))->with('query', '');
    }

    public function navigation(View $view): void
    {
        $rows = static fn ($query) => $query->get()->map(static fn ($row) => (array) $row)->all();
        $view->with('popularGroups', $rows(DB::table('product_groups')->where('hidden', 0)->limit(3)))
            ->with('firstGroups', $rows(DB::table('product_first_groups')->where('hidden', 0)->limit(7)))
            ->with('newsTypes', $rows(DB::table('news_type')->where('status', 0)));
    }

    public function ticketHelp(View $view): void
    {
        $types = DB::table('news_type')->where('hidden', 0)->where('parent_id', 2)->pluck('id')->all();
        $articles = DB::table('news_menu')->where('hidden', 0)->whereIn('parent_id', $types)->get()
            ->map(static fn ($row) => (array) $row)->groupBy('parent_id');
        // Preserve original category order followed by the original article order.
        $view->with('helpArticles', collect($types)->flatMap(static fn ($id) => $articles->get($id, []))->all());
    }
}
