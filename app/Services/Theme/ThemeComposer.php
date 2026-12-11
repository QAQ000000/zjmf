<?php

namespace App\Services\Theme;

use App\Services\Content\PublicArticles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Presentation-only data for the installed Blade themes; never changes global timezone. */
final class ThemeComposer
{
    public const MODE_COOKIE = 'zjmf_theme_mode';

    public function compose(View $view): void
    {
        $data = $view->getData();
        $usesManualThemeMode = $data['usesManualThemeMode'] ?? (
            str_starts_with($view->name(), 'themes.clientarea.QRuser.') || str_starts_with($view->name(), 'themes.cart.qrccart.')
        );
        $night = $usesManualThemeMode
            ? request()->cookie(self::MODE_COOKIE) === 'dark'
            : $this->legacyNight($data['CustomDepot'] ?? []);
        $view->with([
            'usesManualThemeMode' => $usesManualThemeMode,
            'themeMode' => $night ? 'dark' : 'light',
            'isDark' => $night,
            'Night' => $night ? ' data-theme="dark"' : '',
        ]);
        // The old language selector uses the URL path, not user-controlled auth attributes.
        $view->with('path', '/'.ltrim(request()->path(), '/'))->with('query', '');
        // Templates have always read $Get['action'] to pick the login/register tab, but the
        // variable was never assigned, so "?action=email" silently did nothing. It is plain
        // request display data; authentication never reads it.
        $view->with('Get', request()->query());
    }

    private function legacyNight(array $depot): bool
    {
        $hour = (int) Carbon::now('Asia/Shanghai')->format('G');

        return ($depot['OpenNight'] ?? null) == '1'
            && (($depot['QJNight'] ?? null) == '1'
                || $hour >= ($depot['StartNight'] ?? null ?: 20)
                || $hour <= ($depot['EndNight'] ?? null ?: 8));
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
        $types = PublicArticles::categories(2)->pluck('id')->all();
        $articles = DB::table('news_menu')->where('hidden', '0')->whereIn('parent_id', $types)->get()
            ->map(static fn ($row) => (array) $row)->groupBy('parent_id');
        // Preserve original category order followed by the original article order.
        $view->with('helpArticles', collect($types)->flatMap(static fn ($id) => $articles->get($id, []))->all());
    }

    public function cartNavigation(View $view): void
    {
        $data = $view->getData();
        $fid = $data['themeQuery']['fid'] ?? null;
        $selected = [];
        foreach ($data['Cart']['product_groups'] ?? [] as $index => $group) {
            if (($group['id'] ?? null) == $fid || (!$fid && $index == 0)) {
                $selected = $group;
            }
        }
        $view->with('cart_first_id', $selected['id'] ?? null)->with('cart_second', $selected['second'] ?? null);
    }

    public function cartConfiguration(View $view): void
    {
        $data = $view->getData();
        $configuration = $data['CartConfig'] ?? [];
        $selected = [];
        $lastChildId = null;
        foreach ($configuration['option'] ?? [] as $option) {
            if (($option['option_type'] ?? null) != 5 || !empty($option['sub']['os'])) {
                continue;
            }
            foreach ($option['sub'] ?? [] as $key => $group) {
                $matched = '';
                foreach ($group['child'] ?? [] as $child) {
                    $lastChildId = $child['id'] ?? null;
                    if ($lastChildId == ($configuration['config_options'][$option['id']] ?? null)) {
                        $matched = $key;
                    }
                }
                // Retain the previous configurator's last-child URL fallback and empty-string semantics.
                $selected[$option['id']][$key] = (bool) $matched
                    || (($data['getUrlConfig']['config_options'][$option['id']] ?? null) == $lastChildId
                        && empty($configuration['config_options']));
            }
        }
        $view->with('selectedOsGroups', $selected);
    }
}
