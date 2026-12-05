<?php

namespace App\Services\Theme;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;

final class WebProductNavigation
{
    public function groups(array $entry, bool $top = false): array
    {
        $catalogue = app(SiteDataCache::class)->remember('web_catalogue', static fn (): array => [
            'first' => DB::table('product_first_groups')->orderBy('id')->get(['id', 'name'])->all(),
            'groups' => DB::table('product_groups')->orderBy('id')->get(['id', 'gid', 'name'])->all(),
            'products' => DB::table('products')->orderBy('id')->get(['id', 'gid', 'name', 'type'])->groupBy('gid')->all(),
        ]);
        $ids = $entry['relid'] ?? '';
        $ids = is_array($ids) ? $ids : explode(',', $ids);
        $all = ($entry['custom'] ?? 'all') === 'all';
        $first = $top ? array_filter($catalogue['first'], static fn ($row) => $all || in_array($row->id, $ids)) : [];
        $parentIds = array_column($first, 'id');
        $result = [];
        foreach ($catalogue['groups'] as $group) {
            if ($top ? !in_array($group->gid, $parentIds) : (!$all && !in_array($group->id, $ids))) {
                continue;
            }
            $products = collect($catalogue['products'][$group->id] ?? []);
            $node = ['id' => $group->id, 'gid' => $group->gid, 'name' => $group->name, 'nav_type_name' => '商品分组', 'is_display' => 1];
            if ($top) {
                $node['url'] = $this->url($products->first()->type ?? '');
            } else {
                $node['son'] = $products->map(fn ($product): array => [
                    'id' => $product->id, 'gid' => $product->gid, 'name' => $product->name,
                    'nav_type_name' => '商品', 'is_display' => 1, 'son' => [], 'url' => $this->url($product->type),
                ])->all();
            }
            $result[] = $node;
        }
        if (!$top) {
            return $result;
        }
        $children = collect($result)->groupBy('gid');
        return array_values(array_map(static fn ($row): array => [
            'id' => $row->id, 'name' => $row->name, 'nav_type_name' => '一级分组',
            'is_display' => 1, 'son' => $children->get($row->id)?->all() ?? [],
        ], $first));
    }

    private function url(string $type): string
    {
        $template = config('product_type_web_tpl')[$type] ?? '';
        return '/'.$template.($template ? '.html' : '');
    }
}
