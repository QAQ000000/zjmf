<?php

namespace App\Services\Products\Catalogue;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

/** Raw supplier catalogue fields; keep these separate from customer display projections. */
final class ProductConfigurationExport
{
    public const BATCH_SIZE = 500;

    public function attach(array $products): array
    {
        $result = [];
        foreach (array_chunk($products, self::BATCH_SIZE, true) as $batch) {
            foreach ($this->attachBatch($batch) as $key => $product) {
                $result[$key] = $product;
            }
        }

        return $result;
    }

    private function attachBatch(array $products): array
    {
        if ($products === []) {
            return [];
        }

        $productIds = array_column($products, 'id');
        $fields = ThinkDbBridge::name('customfields')
            ->field('relid,id,fieldname,description,fieldtype,fieldoptions,regexpr,required,showorder,showinvoice,sortorder,showdetail')
            ->where('type', 'product')->whereIn('relid', $productIds)->where('adminonly', 0)->where('showorder', 1)
            ->order('sortorder desc')->select()->toArray();
        $fieldsByProduct = [];
        foreach ($fields as $field) {
            $productId = $field['relid'];
            unset($field['relid']);
            $fieldsByProduct[$productId][] = $field;
        }
        $productPrices = $this->defaultCurrencyPrices('product', $productIds);
        $groups = ThinkDbBridge::name('product_config_groups')->alias('a')->leftJoin('product_config_links b', 'a.id = b.gid')
            ->field('a.id,a.name,a.description,b.pid')->whereIn('b.pid', $productIds)->select()->toArray();
        $links = ThinkDbBridge::name('product_config_links')->whereIn('pid', $productIds)->select()->toArray();
        $linksByProduct = [];
        foreach ($links as $link) {
            $linksByProduct[$link['pid']][] = $link['gid'];
        }

        $groupIds = array_unique(array_column($groups, 'id'));
        // These IDs were read from the database; integer IN lists avoid MySQL's 65,535 binding limit.
        $options = $groupIds === [] ? [] : DB::table('product_config_options')
            ->whereIntegerInRaw('gid', $groupIds)->where('hidden', 0)->get()->map(static fn ($row): array => (array) $row)->all();
        $optionIds = array_column($options, 'id');
        $suboptions = $optionIds === [] ? [] : DB::table('product_config_options_sub')
            ->whereIntegerInRaw('config_id', $optionIds)->where('hidden', 0)->get()->map(static fn ($row): array => (array) $row)->all();
        $suboptionPrices = $this->defaultCurrencyPrices('configoptions', array_column($suboptions, 'id'));
        $suboptionsByOption = [];
        foreach ($suboptions as $suboption) {
            $suboption['pricings'] = $suboptionPrices[$suboption['id']] ?? [];
            $suboptionsByOption[$suboption['config_id']][] = $suboption;
        }
        $optionsByGroup = [];
        foreach ($options as $option) {
            $option['sub'] = $suboptionsByOption[$option['id']] ?? [];
            $optionsByGroup[$option['gid']][] = $option;
        }
        $groupsByProduct = $optionIdsByProduct = [];
        foreach ($groups as $group) {
            $productId = $group['pid'];
            unset($group['pid']);
            $group['options'] = $optionsByGroup[$group['id']] ?? [];
            $groupsByProduct[$productId][] = $group;
            foreach ($group['options'] as $option) {
                $optionIdsByProduct[$productId][$option['id']] = true;
            }
        }
        $rules = $optionIds === [] ? [] : DB::table('product_config_options_links')
            ->whereIntegerInRaw('config_id', $optionIds)->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        foreach ($rules as &$rule) {
            $rule['sub_id'] = json_decode($rule['sub_id'], true);
        }
        unset($rule);

        foreach ($products as &$product) {
            $id = $product['id'];
            $product['customfields'] = $fieldsByProduct[$id] ?? [];
            $product['product_pricings'] = $productPrices[$id] ?? [];
            $product['advanced'] = array_values(array_filter($rules,
                static fn (array $rule): bool => isset($optionIdsByProduct[$id][$rule['config_id']])));
            $product['config_groups'] = $groupsByProduct[$id] ?? [];
            $product['config_links'] = $linksByProduct[$id] ?? [];
        }
        unset($product);

        return $products;
    }

    private function defaultCurrencyPrices(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $prices = DB::table('pricing as a')->leftJoin('currencies as b', 'a.currency', '=', 'b.id')
            ->where('a.type', $type)->whereIntegerInRaw('a.relid', $ids)->where('b.default', 1)
            ->get(['a.*', 'b.code'])->map(static fn ($row): array => (array) $row)->all();
        $byId = [];
        foreach ($prices as $price) {
            $byId[$price['relid']][] = $price;
        }

        return $byId;
    }
}
