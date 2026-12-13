<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

final class AdminClientScope
{
    public static function restricts(array $admin): bool
    {
        return (int) ($admin['id'] ?? 0) !== 1 && !empty($admin['is_sale']);
    }

    public static function apply(ThinkQueryBuilder|Builder $clients, array $admin, string $saleColumn = 'sale_id'): ThinkQueryBuilder|Builder
    {
        if (self::restricts($admin)) {
            $allowOwnerless = !empty($admin['cat_ownerless']);
            if (!empty($admin['only_mine'])) {
                $adminId = (int) $admin['id'];
                $clients->whereIn($saleColumn, $allowOwnerless ? [$adminId, 0] : [$adminId]);
            } elseif (!$allowOwnerless) {
                $clients->where($saleColumn, '<>', 0);
            }
        }

        return $clients;
    }

    /** The legacy detail screens permit viewing unassigned clients. */
    public static function allowsLegacyDetail(array $admin, mixed $clientId): bool
    {
        if (!self::restricts($admin) || empty($admin['only_mine'])) {
            return true;
        }

        $owner = ThinkDbBridge::name('clients')->where('id', $clientId)->value('sale_id');

        return empty($owner) || (int) $owner === (int) $admin['id'];
    }

    public static function restrictedClientIds(array $admin): ?array
    {
        return self::restricts($admin)
            ? self::apply(ThinkDbBridge::name('clients'), $admin)->column('id')
            : null;
    }

    public static function allows(array $admin, array $client): bool
    {
        if (!self::restricts($admin)) {
            return true;
        }

        $owner = $client['sale_id'] ?? null;
        $allowOwnerless = !empty($admin['cat_ownerless']);
        if (!empty($admin['only_mine'])) {
            return $owner !== null && ((int) $owner === (int) $admin['id'] || ($allowOwnerless && (int) $owner === 0));
        }

        return $allowOwnerless || ($owner !== null && (int) $owner !== 0);
    }

    public static function allowsClientIds(array $admin, array $ids, bool $lock = false): bool
    {
        if (!self::restricts($admin)) {
            return true;
        }

        $ids = array_unique(array_map('intval', $ids));
        $clients = self::apply(ThinkDbBridge::name('clients')->whereIn('id', $ids), $admin);
        if ($lock) {
            $clients->order('id')->lock();
        }

        return count($clients->column('id')) === count($ids);
    }
}
