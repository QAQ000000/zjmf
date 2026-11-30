<?php

namespace App\Services\Client;

use App\Models\Product;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\Customfields;
use App\Services\Logic\Product as ProductDirectory;
use Illuminate\Support\Facades\DB;

/** Public catalogue metadata; customer prices are projected for this request only. */
class CommerceCatalog
{
    public function catalogue(int $uid): array
    {
        $directory = app(ProductDirectory::class);
        $products = $directory->getListCache();
        if (! is_array($products)) {
            $directory->updateListCache();
            $products = $directory->getListCache() ?? [];
        }
        $customerGroup = $uid > 0 ? DB::table('clients')->where('id', $uid)->value('groupid') : 0;
        $groups = DB::table('product_groups')->where('hidden', 0)->where('order_frm_tpl', '<>', 'uuid')->orderBy('order')->orderBy('id')->get();
        $firstGroups = DB::table('product_first_groups')->where('hidden', 0)->orderBy('order')->orderBy('id')->get();
        // The cached product list is public; do not publish its customer-group price map.
        $byGroup = [];
        foreach ($products as $product) {
            $price = $product['cgs'][$customerGroup]['sale_price'] ?? $product['product_price'] ?? null;
            $byGroup[$product['gid']][] = [
                'id' => (int) $product['id'], 'name' => $product['name'], 'description' => $product['description'] ?? '',
                'price' => $price === null ? null : (string) $price, 'billingcycle' => $product['billingcycle'] ?? '',
                'billingcycle_label' => $product['billingcycle_zh'] ?? '', 'stock_control' => (bool) ($product['stock_control'] ?? false),
                'stock' => (int) ($product['qty'] ?? 0),
                'original_price' => isset($product['product_price']) ? (string) $product['product_price'] : null,
                'trial' => empty($product['ontrial']) ? null : [
                    'price' => bcadd((string) ($product['ontrial_price'] ?? 0), (string) ($product['ontrial_setup_fee'] ?? 0), 2),
                    'duration' => (int) ($product['ontrial_cycle'] ?? 0),
                    'unit' => ($product['ontrial_cycle_type'] ?? '') === 'hour' ? 'hour' : 'day',
                ],
            ];
        }
        $byFirstGroup = [];
        foreach ($groups as $group) {
            $byFirstGroup[$group->gid][] = [
                'id' => (int) $group->id, 'name' => $group->name, 'headline' => $group->headline, 'tagline' => $group->tagline,
                'products' => $byGroup[$group->id] ?? [],
            ];
        }

        return [
            'categories' => $firstGroups->map(fn ($group) => ['id' => (int) $group->id, 'name' => $group->name, 'groups' => $byFirstGroup[$group->id] ?? []])->all(),
            'currency' => getUserCurrency(0), 'checkout_currency' => getUserCurrency($uid),
        ];
    }

    public function cartConfigurations(array $cart): array
    {
        $ids = [];
        foreach ($cart['products'] ?? [] as $line) {
            $ids = array_merge($ids, array_keys($line['configoptions'] ?? []));
        }
        if (! $ids) {
            return [];
        }
        $options = DB::table('product_config_options')->whereIn('id', array_unique($ids))->where('hidden', 0)
            ->get(['id', 'option_name', 'option_type', 'unit'])->keyBy('id');
        $subIds = [];
        foreach ($cart['products'] ?? [] as $line) {
            foreach ($line['configoptions'] ?? [] as $id => $selection) {
                if (isset($options[$id]) && ! judgeQuantity($options[$id]->option_type) && $selection) {
                    $subIds[] = $selection;
                }
            }
        }
        $subs = $subIds ? DB::table('product_config_options_sub')->whereIn('id', array_unique($subIds))->where('hidden', 0)
            ->get(['id', 'config_id', 'option_name'])->keyBy('id') : collect();
        $result = [];
        foreach ($cart['products'] ?? [] as $position => $line) {
            foreach ($line['configoptions'] ?? [] as $id => $selection) {
                $option = $options[$id] ?? null;
                if (! $option) {
                    continue;
                }
                $label = explode('|', $option->option_name, 2);
                $value = '';
                if (judgeQuantity($option->option_type)) {
                    $value = $selection.($option->unit ?: configoptionsUnit($option->option_type));
                } elseif ((int) $option->option_type === 3 && ! $selection) {
                    $value = '关闭';
                } elseif (isset($subs[$selection]) && (int) $subs[$selection]->config_id === (int) $id) {
                    $subLabel = explode('|', $subs[$selection]->option_name, 2);
                    $value = str_replace('^', ' ', ($subLabel[1] ?? '') ?: $subLabel[0]);
                }
                $result[$position][] = ['label' => ($label[1] ?? '') ?: $label[0], 'value' => $value];
            }
        }

        return $result;
    }

    public function visibleProduct(int $id): ?array
    {
        $product = DB::table('products as p')->join('product_groups as g', 'g.id', '=', 'p.gid')
            ->join('product_first_groups as f', 'f.id', '=', 'g.gid')
            ->where('p.id', $id)->where('p.hidden', 0)->where('p.retired', 0)->where('g.hidden', 0)->where('f.hidden', 0)
            ->first(['p.*']);

        return $product ? (array) $product : null;
    }

    public function configuration(array $product, int $uid, string $requestedCycle = ''): array
    {
        $currency = getUserCurrency($uid);
        $currencyId = (int) ($currency['id'] ?? 0);
        $cycles = app(Product::class)->getProductCycle($product['id'], $currencyId);
        $cycle = in_array($requestedCycle, array_column($cycles, 'billingcycle'), true) ? $requestedCycle : ($cycles[0]['billingcycle'] ?? '');
        $logic = app(ConfigOptions::class);
        $rawOptions = $logic->getConfigInfo($product['id']);
        $filtered = hook_one('pre_cart_product_config', ['uid' => $uid, 'pid' => $product['id'], 'options' => $rawOptions]);
        if (is_array($filtered)) {
            $rawOptions = $filtered;
        }
        $options = $logic->configShow($rawOptions, $currencyId, $cycle, $uid);
        $rawById = array_column($rawOptions, null, 'id');
        foreach ($options as &$option) {
            $option['sub_parents'] = array_column($rawById[$option['id']]['sub'] ?? [], 'linkage_pid', 'id');
        }
        unset($option);
        $rules = $options ? DB::table('product_config_options_links')->whereIn('config_id', array_column($options, 'id'))->orderBy('id')->get()->map(function ($row): array {
            $rule = (array) $row;
            $rule['sub_id'] = json_decode((string) $rule['sub_id'], true) ?? [];

            return $rule;
        })->all() : [];
        $host = json_decode((string) ($product['host'] ?? ''), true) ?? [];
        $password = json_decode((string) ($product['password'] ?? ''), true) ?? [];

        return [
            'product' => [
                'id' => (int) $product['id'], 'name' => $product['name'], 'description' => $product['description'] ?? '',
                'type' => $product['type'], 'allow_quantity' => (bool) $product['allow_qty'],
                'stock_control' => (bool) $product['stock_control'], 'stock' => (int) $product['qty'],
                'hostname' => ['show' => (bool) ($host['show'] ?? false), 'value' => generateHostName($host['prefix'] ?? '', $host['rule'] ?? '', $host['show'] ?? 0)],
                'password' => [
                    'show' => (bool) ($password['show'] ?? false), 'value' => generateHostPassword($password, $product['type']),
                    // Expose only the generation/validation policy; never project the full product configuration.
                    'rules' => [
                        'length' => max(6, min(20, (int) (($password['rule']['len_num'] ?? 0) ?: 12))),
                        'upper' => (bool) ($password['rule']['upper'] ?? 1),
                        'lower' => (bool) ($password['rule']['lower'] ?? 1),
                        'number' => (bool) ($password['rule']['num'] ?? 1),
                        'special' => $product['type'] !== 'dcimcloud' && (bool) ($password['rule']['special'] ?? 0),
                    ],
                ],
            ],
            'currency' => $currency, 'cycles' => $cycles, 'billingcycle' => $cycle,
            'options' => array_values($options), 'rules' => $rules,
            'custom_fields' => app(Customfields::class)->getCartCustomField($product['id']),
            'capabilities' => [
                'configuration' => $cycle !== '', 'v10_module' => false,
                'module_notice' => '云/DCIM 的本地配置使用统一配置项；未安装的 V10 专属套餐、线路与 VPC 服务不提供虚假入口。',
            ],
        ];
    }
}
