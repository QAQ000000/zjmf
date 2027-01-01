<?php

namespace App\Services\Catalog;

use App\Services\Products\StockAvailability;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Public visibility is stricter than direct purchase links and never invokes supplier sync. */
final class PublicCatalogue
{
    public const PAGE_SIZE = 20;
    public const SITEMAP_SIZE = 1000;
    private const HOMEPAGE_GROUPS = 8;

    public function __construct(private readonly PublicSite $site, private readonly PublicPrices $prices,
        private readonly PublicContent $content) {}

    public function available(): bool
    {
        return CatalogPublicationSchema::available();
    }

    public function homepageGroups(): array
    {
        if (!$this->available()) {
            return [];
        }

        // One row per group with a public product. Do not calculate prices on the homepage.
        $groups = $this->productQuery()->distinct()->orderBy('g.order')->orderBy('g.id')
            ->select(['g.id', 'g.gid', 'g.order', 'g.name', 'g.headline', 'g.tagline', 'gp.seo_description'])->cursor();

        // Give each top-level category a place before filling remaining slots in catalogue order.
        $first = $remaining = [];
        foreach ($groups as $group) {
            if (!isset($first[$group->gid])) {
                $first[$group->gid] = $group;
                if (count($first) === self::HOMEPAGE_GROUPS) {
                    break;
                }
            } elseif (count($remaining) < self::HOMEPAGE_GROUPS - 1) {
                $remaining[] = $group;
            }
        }
        return collect($first)->values()->concat($remaining)->take(self::HOMEPAGE_GROUPS)
            ->map(function ($group) {
                $row = $this->legacyText((array) $group, ['name', 'headline', 'tagline']);
                $description = $this->groupDescription($row['seo_description'] ?? '', $row['tagline'], $row['headline']);
                return ['url' => '/cart?fid='.(int) $row['gid'].'&gid='.(int) $row['id'], 'name' => $row['name'],
                    'catalog_url' => '/catalog/groups/'.(int) $row['id'],
                    'description' => $description ?: '查看配置与报价'];
            })->all();
    }

    public function groups(int $page = 1): array
    {
        if (!$this->available()) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'pages' => 1];
        }
        $query = $this->groupQuery();
        $total = (clone $query)->count();
        $rows = $query->select('g.id', 'g.name', 'g.headline', 'g.tagline', 'g.update_time', 'f.name as first_name', 'gp.*')
            ->addSelect('g.id as group_id')->orderBy('g.order')->orderBy('g.id')->forPage($page, self::PAGE_SIZE)->get();
        return ['items' => $rows->map(fn ($row) => $this->groupData((array) $row))->all(),
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PAGE_SIZE))];
    }

    public function group(int $id, int $page = 1): ?array
    {
        if (!$this->available()) {
            return null;
        }
        $group = $this->groupQuery()->where('g.id', $id)
            ->select('g.id as group_id', 'g.gid as first_id', 'g.name', 'g.headline', 'g.tagline', 'g.update_time', 'f.name as first_name', 'gp.*')->first();
        if (!$group) {
            return null;
        }
        $query = $this->productQuery()->where('p.gid', $id);
        $total = (clone $query)->count();
        $rows = $this->productRows($query->orderBy('p.order')->orderBy('p.id')->forPage($page, self::PAGE_SIZE));
        $quotes = $this->prices->forProducts($rows);
        $products = array_map(fn ($row) => $this->listing($row, $quotes), $rows);
        $data = $this->groupData((array) $group, $products);
        $data['page_url'] = $data['url'].($page > 1 ? '?page='.$page : '');
        if ($page > 1) {
            $data['title'] .= '（第 '.$page.' 页）';
        }
        return $data + ['products' => $products, 'related' => $this->relatedGroups((int) $group->first_id, $id),
            'total' => $total, 'page' => $page,
            'pages' => max(1, (int) ceil($total / self::PAGE_SIZE))];
    }

    private function relatedGroups(int $firstId, int $currentId): array
    {
        return $this->productQuery()->where('g.gid', $firstId)->where('g.id', '<>', $currentId)
            ->select('g.id', 'g.name', 'g.order')->distinct()->orderBy('g.order')->orderBy('g.id')->limit(4)
            ->get()->map(fn ($group) => [
                'name' => html_entity_decode($group->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => $this->site->url('/catalog/groups/'.(int) $group->id),
            ])->all();
    }

    public function product(int $id): ?array
    {
        if (!$this->available()) {
            return null;
        }
        $rows = $this->productRows($this->productQuery()->where('p.id', $id));
        return $rows ? $this->productData($rows[0], $this->prices->forProducts($rows)) : null;
    }

    public function sitemapCounts(): array
    {
        return $this->available() ? ['groups' => $this->groupQuery()->count(), 'products' => $this->productQuery()->count()]
            : ['groups' => 0, 'products' => 0];
    }

    public function sitemap(string $type, int $page): array
    {
        if (!$this->available()) {
            return [];
        }
        $query = $type === 'groups' ? $this->groupQuery() : $this->productQuery();
        $alias = $type === 'groups' ? 'g' : 'p';
        return $query->select("$alias.id", "$alias.update_time", 'gp.updated_at as group_updated_at')
            ->when($type === 'products', fn ($query) => $query->addSelect('pp.updated_at as product_updated_at', 'g.update_time as group_business_updated_at'))
            ->orderBy("$alias.id")->forPage($page, self::SITEMAP_SIZE)->get()->map(fn ($row) => [
                'url' => $this->site->url('/catalog/'.$type.'/'.$row->id),
                'updated_at' => max((int) $row->update_time, (int) $row->group_updated_at, (int) ($row->product_updated_at ?? 0),
                    (int) ($row->group_business_updated_at ?? 0)),
            ])->all();
    }

    private function groupQuery(): Builder
    {
        return DB::table('product_groups as g')->join('product_first_groups as f', 'f.id', '=', 'g.gid')
            ->join('catalog_publications as gp', fn ($join) => $join->on('gp.subject_id', '=', 'g.id')->where('gp.subject_type', 'group'))
            ->where('gp.publish_mode', 'on')->where('g.hidden', 0)->where('f.hidden', 0)->where('g.order_frm_tpl', '<>', 'uuid');
    }

    private function productQuery(): Builder
    {
        return $this->groupQuery()->join('products as p', 'p.gid', '=', 'g.id')
            ->leftJoin('catalog_publications as pp', fn ($join) => $join->on('pp.subject_id', '=', 'p.id')->where('pp.subject_type', 'product'))
            ->where(fn ($query) => $query->whereNull('pp.publish_mode')->orWhere('pp.publish_mode', 'inherit'))
            ->where('p.hidden', 0)->where('p.retired', 0)->where('p.p_uid', 0)
            ->whereNotIn('p.type', array_keys((array) config('developer_app_product_type', [])));
    }

    private function productRows(Builder $query): array
    {
        $fields = ['id', 'gid', 'name', 'description', 'type', 'pay_type', 'pay_method', 'tax', 'api_type',
            'upstream_version', 'upstream_price_type', 'upstream_price_value', 'stock_control', 'qty', 'upstream_stock_control', 'upstream_qty', 'update_time'];
        $query->select(array_map(static fn ($field) => 'p.'.$field, $fields))
            ->addSelect('g.name as group_name', 'g.headline as group_headline', 'g.tagline as group_tagline',
                'g.update_time as group_business_updated_at', 'f.name as first_name');
        foreach (['seo_title', 'seo_description', 'seo_keywords', 'content_markdown', 'updated_at'] as $field) {
            $query->addSelect("pp.$field as publication_$field", "gp.$field as group_$field");
        }
        $query->addSelect('gp.product_title_template', 'gp.product_description_template');
        return $query->get()->map(static fn ($row) => (array) $row)->all();
    }

    private function groupData(array $row, array $products = []): array
    {
        $row = $this->legacyText($row, ['name', 'first_name', 'headline', 'tagline']);
        $id = (int) $row['group_id'];
        $description = $this->groupDescription($row['seo_description'] ?? '', $row['tagline'], $row['headline']);
        if ($description === '' && $products) {
            $names = array_slice(array_unique(array_filter(array_column($products, 'name'))), 0, 3);
            if ($names) {
                $description = mb_strimwidth($row['name'].'分组提供'.implode('、', $names).'的配置与报价。', 0, 320, '…', 'UTF-8');
            }
        }
        return ['id' => $id, 'name' => $row['name'], 'first_name' => $row['first_name'],
            'title' => $this->meaningful($row['seo_title'] ?? '') ?: $row['name'].' - 配置与报价 | '.$this->site->name(),
            'description' => $description ?: $row['name'].'商品、配置与公开报价。',
            'keywords' => $this->keywords($row['seo_keywords'] ?? ''), 'headline' => $row['headline'], 'tagline' => $row['tagline'],
            'content_markdown' => $row['content_markdown'] ?? '', 'url' => $this->site->url('/catalog/groups/'.$id),
            'purchase_url' => $this->site->url('/cart?gid='.$id),
            'updated_at' => max((int) ($row['update_time'] ?? 0), (int) ($row['updated_at'] ?? 0))];
    }

    private function meaningful(string $text): string
    {
        return preg_match('/[^\s\x{FEFF}.。．…:：]/u', $text) ? trim($text) : '';
    }

    private function groupDescription(string $seo, string $tagline, string $headline): string
    {
        return $this->meaningful($seo) ?: $this->meaningful(PublicContent::plain($tagline))
            ?: $this->meaningful(PublicContent::plain($headline));
    }

    private function listing(array $row, array $quotes): array
    {
        return ['id' => (int) $row['id'], 'name' => html_entity_decode($row['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'currency' => $quotes['currency'] ?? [], 'quote' => $quotes['products'][$row['id']]
                ?? ['offers' => [], 'trial' => null, 'default_offer' => null, 'configuration' => []],
            'in_stock' => StockAvailability::quantity($row) !== 0,
            'url' => $this->site->url('/catalog/products/'.$row['id'])];
    }

    private function productData(array $row, array $quotes): array
    {
        $listing = $this->listing($row, $quotes);
        $row = $this->legacyText($row, ['group_name', 'first_name', 'group_headline', 'group_tagline']);
        $row['name'] = $listing['name'];
        $specification = $this->content->specification((string) ($row['description'] ?? ''));
        $groupDescription = $this->groupDescription($row['group_seo_description'] ?? '', $row['group_tagline'], $row['group_headline']);
        $values = ['{product_name}' => $row['name'], '{group_name}' => $row['group_name'],
            '{site_name}' => $this->site->name(), '{group_description}' => $groupDescription];
        $titleTemplate = $row['product_title_template'];
        $descriptionTemplate = $this->meaningful($row['product_description_template'] ?? '');
        if (PublicationSettings::isTemplateHelpText($titleTemplate)) {
            $titleTemplate = '';
        }
        if (PublicationSettings::isTemplateHelpText($descriptionTemplate)) {
            $descriptionTemplate = '';
        }
        $title = trim((string) ($row['publication_seo_title'] ?? ''))
            ?: strtr($titleTemplate ?: '{product_name} - {group_name} | {site_name}', $values);
        $defaultTemplate = '{product_name}：{group_description}';
        $introduction = $this->meaningful($row['publication_seo_description'] ?? '');
        $template = $descriptionTemplate ?: $defaultTemplate;
        if ($introduction === '' && ($groupDescription !== '' || $template !== $defaultTemplate)) {
            $introduction = strtr($template, $values);
        }
        $introduction = preg_replace('/^[\s\x{FEFF}：:]+|[\s\x{FEFF}：:]+$/u', '', $introduction) ?? '';
        $fallback = $this->meaningful($specification['summary']) ?: $row['group_name'].'商品配置与公开报价。';
        return $listing + ['group_id' => (int) $row['gid'], 'title' => $title,
            'description' => $introduction ?: $row['name'].'：'.$fallback, 'introduction' => $introduction,
            'keywords' => $this->keywords($row['group_seo_keywords'] ?? '', $row['publication_seo_keywords'] ?? ''),
            'group_name' => $row['group_name'], 'first_name' => $row['first_name'], 'specification' => $specification['markdown'],
            'group_content_markdown' => $row['group_content_markdown'] ?? '', 'content_markdown' => $row['publication_content_markdown'] ?? '',
            'group_url' => $this->site->url('/catalog/groups/'.$row['gid']),
            'purchase_url' => $this->site->url('/cart?action=configureproduct&pid='.$row['id']),
            'updated_at' => max((int) $row['update_time'], (int) ($row['publication_updated_at'] ?? 0),
                (int) $row['group_business_updated_at'], (int) ($row['group_updated_at'] ?? 0))];
    }

    private function keywords(string ...$parts): string
    {
        $words = [];
        foreach ($parts as $part) {
            foreach (preg_split('/[,，\r\n]+/u', $part) ?: [] as $word) {
                $word = trim($word);
                if ($word !== '' && !in_array($word, $words, true)) {
                    $words[] = $word;
                }
            }
        }
        return implode(', ', $words);
    }

    private function legacyText(array $row, array $fields): array
    {
        foreach ($fields as $field) {
            $row[$field] = html_entity_decode((string) $row[$field], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $row;
    }
}
