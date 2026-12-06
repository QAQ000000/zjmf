<?php

namespace Tests\Fixtures;

use App\Server\CustomException;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\Currencies;
use App\Services\Logic\Pricing;
use App\Services\Logic\Upgrade;
use App\Support\ThinkDbBridge;

final class UpgradeConfigCandidatesBeforeBatch
{
    public function __construct(private ConfigOptions $configOptions, private Upgrade $upgrade) {}

    public function forHost(int $hostId, int $uid, int $requestedCurrency, bool $includeLinks): array
    {
        $this->upgrade->judgeUpgradeConfigError($hostId, 'configoptions', $uid);
        $host = ThinkDbBridge::name('host')->alias('h')->join('products p', 'p.id = h.productid')
            ->field('h.productid,h.billingcycle,h.flag,p.api_type,p.upstream_price_type,p.upstream_price_value')
            ->where('h.id', $hostId)->where('h.uid', $uid)->where('h.domainstatus', 'Active')->find();
        if (! $host) {
            throw new CustomException('产品未激活', 400);
        }

        $currencyId = (int) priorityCurrency($uid, $requestedCurrency);
        $currency = (new Currencies)->getCurrencies('id,code,prefix,suffix', $currencyId)[0] ?? [];
        $productId = $host['productid'];
        $cycle = $host['billingcycle'];
        [$fee, $setupFee] = config('price_type')[$cycle] ?? ['', ''];
        $config = $this->configOptions->getConfigInfo($productId);
        $options = array_column($this->configOptions->configShow($config, $currencyId, $cycle, $uid, true), null, 'id');
        $stored = ThinkDbBridge::name('host_config_options')->alias('hco')
            ->join('host h', 'h.id = hco.relid')
            ->join('product_config_options pco', 'pco.id = hco.configid')
            ->join('product_config_options_sub pcos', 'pcos.id = hco.optionid AND pcos.config_id = pco.id')
            ->join('pricing pri', 'pri.relid = pcos.id')
            ->field('pco.id as oid,pco.option_name,pco.option_type,pco.qty_stage,pco.unit,pco.linkage_pid,pco.linkage_top_pid,'
                .'pcos.id as subid,pcos.option_name as suboption_name,pcos.qty_minimum as selected_minimum,hco.qty,pri.*')
            ->where('h.id', $hostId)->where('h.uid', $uid)->where('pco.upgrade', 1)
            ->where('pri.currency', $currencyId)->where('pri.type', 'configoptions')->select()->toArray();

        $candidates = [];
        foreach ($stored as $selection) {
            $type = (int) $selection['option_type'];
            $option = $options[$selection['oid']] ?? null;
            $nameParts = explode('|', $selection['option_name']);
            // Upgrade pages only list eligible choices for an already stored configuration.
            if (! $option || in_array($type, [5, 12], true) || $nameParts[0] === 'system_disk_size') {
                continue;
            }
            $choices = $option['sub'];
            if (count($choices) <= 1 && ! judgeQuantity($type) && ! judgeYesNo($type)) {
                continue;
            }

            $subName = explode('|', $selection['suboption_name']);
            $choices = $this->filterChoices($choices, $selection, $type, $subName[0]);
            if (! $choices) {
                continue;
            }

            $prices = Pricing::projectUpstreamPercent($selection, $host);
            $candidate = [
                'oid' => $selection['oid'],
                'id' => $selection['oid'],
                'flag' => $host['flag'],
                'option_name' => ($nameParts[1] ?? '') ?: $selection['option_name'],
                'option_type' => $selection['option_type'],
                'qty' => $selection['qty'],
                'suboption_name' => str_replace('^', ' ', ($subName[1] ?? '') ?: $selection['suboption_name']),
                'suboption_name_first' => ($subName[1] ?? '') ? $subName[0] : $selection['suboption_name'],
                'subid' => $type === 3 && $selection['qty'] == 0 ? 0 : $selection['subid'],
                'fee' => $prices[$fee] ?? null,
                'setupfee' => $prices[$setupFee] ?? null,
                'qty_minimum' => $option['qty_minimum'],
                'qty_maximum' => $option['qty_maximum'],
                'qty_stage' => $selection['qty_stage'],
                'unit' => $selection['unit'],
                'linkage_pid' => $selection['linkage_pid'],
                'linkage_top_pid' => $selection['linkage_top_pid'],
                'sub' => $choices,
            ];
            $candidates[] = array_map(static fn ($value) => is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value, $candidate);
        }

        $data = ['currency' => $currency];
        if ($includeLinks) {
            $data = array_merge($data, $this->configurationLinks($productId, $hostId, $uid));
            $candidates = $this->linkageTree($candidates);
        }
        // Configuration reads are separately scoped to the owner. Recheck before returning the projection.
        if (! ClientHostDetails::stillOwned($hostId, $uid)) {
            throw new CustomException('产品未激活', 400);
        }

        return $data + ['host' => $candidates, 'pid' => $productId];
    }

    private function filterChoices(array $choices, array $selection, int $type, string $firstName): array
    {
        if ($type === 13) {
            return array_values(array_filter($choices, static fn ($choice) => (float) $choice['option_name_first'] >= (float) $firstName));
        }
        if (! in_array($type, [14, 19], true)) {
            return $choices;
        }

        $filtered = [];
        foreach ($choices as $choice) {
            if ($choice['qty_minimum'] < $selection['selected_minimum']) {
                continue;
            }
            if ($choice['id'] == $selection['subid']) {
                $choice['qty_minimum'] = $selection['qty'];
            }
            $filtered[] = $choice;
        }

        return $filtered;
    }

    private function linkageTree(array $candidates): array
    {
        $candidates = array_column($candidates, null, 'id');
        foreach ($candidates as $candidate) {
            if ($candidate['option_type'] != 20 || $candidate['linkage_pid'] != 0) {
                continue;
            }

            $groupId = $candidate['id'];
            $selection = $this->configOptions->projectWebLinkageSelection($groupId, $candidate['subid']);
            foreach ($selection as $item) {
                if (isset($candidates[$item['id']])) {
                    $candidates[$item['id']]['checkSubId'] = $item['checkSubId'];
                }
            }
            $selectedIds = array_column($selection, 'id');
            $candidates = array_filter($candidates, static fn ($item) => $item['option_type'] != 20
                || $item['linkage_top_pid'] != $groupId || in_array($item['id'], $selectedIds));
        }

        $tree = $this->configOptions->getTree($candidates);
        foreach ($tree as $index => $node) {
            if (! empty($node['son'])) {
                $tree[$index]['son'] = changeTwoArr($node['son']);
            }
        }

        return $tree;
    }

    private function configurationLinks(int $productId, int $hostId, int $uid): array
    {
        $optionIds = ThinkDbBridge::name('product_config_options')->alias('a')
            ->join('product_config_links b', 'b.gid = a.gid')->where('b.pid', $productId)
            ->order('a.order', 'asc')->order('a.id', 'asc')->column('a.id');
        $decodeSubIds = static fn ($value) => json_decode((string) $value, true);
        $links = ThinkDbBridge::name('product_config_options_links')->whereIn('config_id', $optionIds)
            ->where('type', 'condition')->where('relation_id', 0)->withAttr('sub_id', $decodeSubIds)->select()->toArray();
        if (! $links) {
            return ['links' => []];
        }

        foreach ($links as $index => $link) {
            $links[$index]['result'] = ThinkDbBridge::name('product_config_options_links')->where('relation_id', $link['id'])
                ->withAttr('sub_id', $decodeSubIds)->select()->toArray();
        }
        $conditions = array_column($links, 'config_id');
        $stored = ThinkDbBridge::name('host_config_options')->alias('hco')->join('host h', 'h.id = hco.relid')
            ->join('product_config_options pco', 'pco.id = hco.configid')
            ->field('hco.qty,hco.configid,hco.optionid,pco.hidden,pco.upgrade')->where('h.id', $hostId)->where('h.uid', $uid)
            ->select()->toArray();
        $fixed = [];
        foreach ($stored as $index => $selection) {
            if (in_array($selection['configid'], $conditions) && ($selection['hidden'] == 1 || $selection['upgrade'] == 0)) {
                $fixed[$index] = [
                    'configid' => $selection['configid'],
                    'optionid' => $selection['optionid'],
                    'qty' => $selection['qty'],
                ];
            }
        }

        return ['host_config_options' => $fixed, 'links' => $links];
    }
}
