<?php

namespace App\Services\Cart;

use Illuminate\Support\Facades\DB;

/** A fresh, call-local snapshot for displaying an existing cart, never for committing an order. */
final class CartQuoteInput
{
    public array $products = [];
    public array $prices = [];
    public array $options = [];
    public array $subs = [];
    public array $fields = [];
    public array $servers = [];
    public array $groups = [];
    public array $hosts = [];
    private array $shops = [];
    private array $optionPrices = [];
    private array $stages = [];
    private array $discounts = [];
    private array $activities = [];
    private array $operatingSystems = [];
    private array $projectedOptions = [];
    private array $resourceMultipliers = [];
    private bool $activitiesLoaded = false;
    private bool $shopsLoaded = false;

    public function __construct(array $items, int $currencyId, int $uid)
    {
        $ids = $serverIds = $hostIds = $osGroups = [];
        foreach ($items as $item) {
            if (is_array($item) && ($id = self::referenceId($item['pid'] ?? null)) > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return;
        }
        $this->products = DB::table('products')->whereIntegerInRaw('id', $ids)->get()
            ->mapWithKeys(static fn ($row) => [$row->id => (array) $row])->all();
        if (!$this->products) {
            return;
        }
        foreach (DB::table('pricing')->where('type', 'product')->where('currency', $currencyId)
            ->whereIntegerInRaw('relid', array_keys($this->products))->orderBy('id')->get() as $row) {
            $this->prices[$row->relid] ??= (array) $row;
        }
        $options = DB::table('product_config_options as options')->leftJoin('product_config_links as links', 'links.gid', '=', 'options.gid')
            ->whereIntegerInRaw('links.pid', array_keys($this->products))->get(['options.*', 'links.pid']);
        foreach ($options as $row) {
            $row = (array) $row;
            $pid = $row['pid'];
            unset($row['pid']);
            $this->options[$pid][] = $row;
        }
        $optionIds = $options->pluck('id')->filter()->unique()->all();
        if ($optionIds) {
            foreach (DB::table('product_config_options_sub')->whereIntegerInRaw('config_id', $optionIds)
                ->orderBy('sort_order')->orderBy('id')->get() as $row) {
                $this->subs[$row->config_id][$row->id] = (array) $row;
            }
            $subIds = array_merge([], ...array_map('array_keys', $this->subs));
            foreach (DB::table('pricing')->where('type', 'configoptions')->where('currency', $currencyId)
                ->whereIntegerInRaw('relid', $subIds)->orderBy('id')->get() as $row) {
                $this->optionPrices[$row->relid] = (array) $row;
            }
            $stageIds = $options->filter(static fn ($row) => judgeQuantityStage($row->option_type))->pluck('id')->unique()->all();
            if ($stageIds) {
                foreach (DB::table('product_config_options_sub as a')->join('pricing as b', 'a.id', '=', 'b.relid')
                    ->where('b.type', 'configoptions')->where('b.currency', $currencyId)->whereIntegerInRaw('a.config_id', $stageIds)
                    ->get(['b.*', 'a.config_id', 'a.qty_minimum', 'a.qty_maximum']) as $row) {
                    $this->stages[$row->config_id][] = (array) $row;
                }
            }
        }
        foreach (DB::table('customfields')->where('type', 'product')->whereIntegerInRaw('relid', array_keys($this->products))->get() as $row) {
            $this->fields[$row->relid][] = (array) $row;
        }
        if ($uid > 0) {
            foreach (DB::table('user_product_bates as a')->leftJoin('user_products as b', 'a.products', '=', 'b.gid')
                ->leftJoin('clients as c', 'a.user', '=', 'c.groupid')->where('c.id', $uid)
                ->whereIntegerInRaw('b.pid', array_keys($this->products))->get(['a.type', 'a.bates', 'b.pid']) as $row) {
                $this->discounts[$row->pid] ??= ['type' => $row->type, 'bates' => $row->bates];
            }
        }
        foreach ($items as $item) {
            $product = is_array($item) ? $this->product($item['pid'] ?? null) : null;
            if (!$product) {
                continue;
            }
            if (!empty($item['serverid']) && !empty($product['server_group'])) {
                $serverIds[] = (int) $item['serverid'];
            }
            if (!empty($item['hostid']) && !empty($product['p_uid']) && empty($product['hidden'])) {
                $hostIds[] = (int) $item['hostid'];
            }
            if (!empty($item['os']) && $product['type'] === 'dcim') {
                $osGroups[] = (int) $product['server_group'];
            }
        }
        if ($serverIds) {
            $this->servers = DB::table('servers')->whereIntegerInRaw('id', array_unique($serverIds))->get()
                ->mapWithKeys(static fn ($row) => [$row->id => (array) $row])->all();
        }
        $this->groups = DB::table('nav_group')->whereIntegerInRaw('id', array_unique(array_column($this->products, 'groupid')))->get()
            ->mapWithKeys(static fn ($row) => [$row->id => (array) $row])->all();
        if ($hostIds) {
            $this->hosts = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
                ->leftJoin('nav_group as n', 'n.id', '=', 'p.groupid')->where('h.uid', $uid)
                ->whereIntegerInRaw('h.id', array_unique($hostIds))
                ->get(['h.id as hostid', 'p.id as productid', 'p.config_option2', 'n.id', 'n.fa_icon', 'n.groupname'])
                ->mapWithKeys(static fn ($row) => [$row->hostid => (array) $row])->all();
        }
        if ($osGroups) {
            foreach (DB::table('server_groups as a')->leftJoin('servers as b', 'a.id', '=', 'b.gid')
                ->leftJoin('dcim_servers as c', 'b.id', '=', 'c.serverid')->where('a.system_type', 'dcim')
                ->where('b.disabled', 0)->whereIntegerInRaw('a.id', array_unique($osGroups))->get(['a.id', 'c.os']) as $row) {
                if (!array_key_exists($row->id, $this->operatingSystems)) {
                    $this->operatingSystems[$row->id] = $row->os;
                }
            }
        }
    }

    public function visibleSub(int $configId, mixed $id = null): ?array
    {
        foreach ($this->subs[$configId] ?? [] as $sub) {
            if (!$sub['hidden'] && ($id === null || $sub['id'] == $id)) {
                return $sub;
            }
        }
        return null;
    }

    private static function referenceId(mixed $value): int
    {
        $id = is_scalar($value) ? (int) $value : 0;
        return $id > 0 && $id == $value ? $id : 0;
    }

    public function product(mixed $id): ?array
    {
        return $this->products[self::referenceId($id)] ?? null;
    }

    public function server(mixed $id): ?array
    {
        return $this->servers[self::referenceId($id)] ?? null;
    }

    public function shop(int $pid): ?array
    {
        if (!$this->shopsLoaded) {
            $resources = array_keys(array_filter($this->products, static fn ($product) => $product['api_type'] === 'resource'));
            foreach (DB::table('res_products as a')->leftJoin('res_shop as b', 'a.shop_id', '=', 'b.id')
                ->whereIntegerInRaw('a.productid', $resources)->get(['a.productid', 'b.id', 'b.name', 'b.img']) as $row) {
                $this->shops[$row->productid] ??= ['id' => $row->id, 'name' => $row->name, 'img' => $row->img];
            }
            $this->shopsLoaded = true;
        }
        return $this->shops[$pid] ?? null;
    }

    public function validOs(int $pid, mixed $os): bool
    {
        if (($this->products[$pid]['type'] ?? null) !== 'dcim') {
            return false;
        }
        $raw = $this->operatingSystems[$this->products[$pid]['server_group'] ?? 0] ?? null;
        $data = $raw ? json_decode($raw, true) : [];
        foreach ($data['os'] ?? [] as $entry) {
            if (array_keys($os)[0] == $entry['id'] && array_values($os)[0] == $entry['name']) {
                return true;
            }
        }
        return false;
    }

    public function pricing(int $pid, string $cycle, int $uid, int $hostId): array
    {
        $columns = config('price_type')[$cycle] ?? [];
        if (!isset($this->projectedOptions[$pid][$cycle])) {
            $options = [];
            foreach ($this->options[$pid] ?? [] as $option) {
                $options[$option['id']] ??= $option;
            }
            uasort($options, static fn ($a, $b) => $a['order'] <=> $b['order']);
            foreach ($options as &$option) {
                foreach ($this->subs[$option['id']] ?? [] as $sub) {
                    $price = $this->optionPrices[$sub['id']] ?? [];
                    $option['sub'][$sub['id']] = ['option_name' => $sub['option_name'],
                        'price_setup' => $price[$columns[1] ?? ''] ?? null, 'price_cycle' => $price[$columns[0] ?? ''] ?? null,
                        'qty_minimum' => $sub['qty_minimum'], 'qty_maximum' => $sub['qty_maximum'], 'hidden' => $option['hidden']];
                }
            }
            unset($option);
            $this->projectedOptions[$pid][$cycle] = array_values($options);
        }
        $product = $this->products[$pid];
        if (!$this->activitiesLoaded && $hostId > 0 && !empty($product['p_uid']) && empty($product['hidden'])
            && isset($this->hosts[$hostId]['productid'])) {
            foreach (DB::table('app_activity_rel as a')->join('app_activity as b', 'b.id', '=', 'a.activity_id')
                ->where('b.start_time', '<=', time())->where('b.end_time', '>=', time())
                ->whereIntegerInRaw('a.pid', array_keys($this->products))->get(['a.pid', 'b.object', 'b.discount']) as $row) {
                $this->activities[$row->pid] ??= ['object' => $row->object, 'discount' => $row->discount];
            }
            $this->activitiesLoaded = true;
        }
        $multiplier = 100;
        if ($product['api_type'] === 'zjmf_api' && $product['upstream_version'] > 0 && $product['upstream_price_type'] === 'percent') {
            $multiplier = $product['upstream_price_value'];
        } elseif ($product['api_type'] === 'resource' && function_exists('resourceUserGradePercent')) {
            if (!array_key_exists($pid, $this->resourceMultipliers)) {
                $percent = resourceUserGradePercent($uid, $pid);
                $this->resourceMultipliers[$pid] = is_numeric($percent) ? $percent : 100;
            }
            $multiplier = $this->resourceMultipliers[$pid];
        }

        return ['options' => $this->projectedOptions[$pid][$cycle], 'stage_prices' => $this->stages,
            'rule' => $this->discounts[$pid] ?? false, 'multiplier' => $multiplier,
            'developer_host' => isset($this->hosts[$hostId]['productid']) ? $this->hosts[$hostId] : null,
            'developer_activity' => $this->activities[$pid] ?? null];
    }
}
