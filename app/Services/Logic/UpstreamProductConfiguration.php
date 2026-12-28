<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge as Db;

final class UpstreamProductConfiguration
{
    public static function mappedRule(array $rule, array $importedSubs, int $conditionId): array
    {
        $configId = null;
        $subs = [];
        foreach ($rule['sub_id'] as $id => $value) {
            $sub = $importedSubs[$id] ?? null;
            if (!$sub || ($configId !== null && $configId !== $sub['config_id'])) {
                throw new \DomainException('上游联动规则的配置项映射不一致');
            }
            $configId = $sub['config_id'];
            $subs[$sub['id']] = $value;
        }
        if (!$configId) {
            throw new \DomainException('上游联动规则缺少配置项');
        }

        return ['config_id' => $configId, 'sub_id' => json_encode($subs, JSON_THROW_ON_ERROR),
            'relation' => $rule['relation'], 'type' => $rule['type'], 'relation_id' => $conditionId, 'upstream_id' => $rule['id']];
    }

    public static function removeOldGroups(int $productId): void
    {
        $groupIds = Db::name('product_config_links')->where('pid', $productId)->column('gid');
        $privateGroupIds = Db::name('product_config_groups')->whereIn('id', $groupIds)
            ->where('global', 0)->order('id')->lock()->column('id');

        Db::name('product_config_links')->where('pid', $productId)->delete();
        $sharedGroupIds = Db::name('product_config_links')->whereIn('gid', $privateGroupIds)->lock()->column('gid');
        $unusedGroupIds = array_values(array_diff($privateGroupIds, $sharedGroupIds));
        if (!$unusedGroupIds) {
            return;
        }

        $optionIds = Db::name('product_config_options')->whereIn('gid', $unusedGroupIds)->column('id');
        $subIds = Db::name('product_config_options_sub')->whereIn('config_id', $optionIds)->column('id');
        $advancedLinks = Db::name('product_config_options_links')->whereIn('config_id', $optionIds)
            ->where('type', 'condition')->where('upstream_id', '>', 0);
        $conditionIds = $advancedLinks->column('id');

        Db::name('product_config_options_links')->where('type', 'result')
            ->whereIn('relation_id', $conditionIds)->where('upstream_id', '>', 0)->delete();
        $advancedLinks->delete();
        Db::name('pricing')->where('type', 'configoptions')->whereIn('relid', $subIds)->delete();
        Db::name('product_config_options_sub')->whereIn('id', $subIds)->delete();
        Db::name('product_config_options')->whereIn('id', $optionIds)->delete();
        Db::name('product_config_groups')->whereIn('id', $unusedGroupIds)->delete();
    }
}
