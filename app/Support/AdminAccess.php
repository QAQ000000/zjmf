<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminAccess
{
    public static function isSuperAdmin(int $adminId): bool
    {
        return $adminId === 1 || ($adminId > 0 && self::activeRoles($adminId)->where('r.id', 1)->exists());
    }

    public static function grants(int $adminId): Builder
    {
        return self::activeRoles($adminId)
            ->join('auth_access as a', 'a.role_id', '=', 'r.id')
            ->join('auth_rule as ar', 'ar.id', '=', 'a.rule_id')
            ->where('ar.status', 1);
    }

    public static function mayAssignRules(int $adminId, array $ruleIds): bool
    {
        if (self::isSuperAdmin($adminId)) {
            return true;
        }

        $ownedRuleIds = self::grants($adminId)->where('ar.app', 'admin')->where('ar.type', 'admin_url')
            ->distinct()->pluck('ar.id')->all();

        return $adminId > 0 && array_diff(array_map('intval', $ruleIds), $ownedRuleIds) === [];
    }

    public static function allows(int $adminId, string|array|null $name, string $relation = 'or'): bool
    {
        if (self::isSuperAdmin($adminId)) {
            return true;
        }

        $rules = [];
        foreach ((array) $name as $rule) {
            if (!is_string($rule) || trim($rule) === '') {
                return false;
            }
            $rules[] = strtolower(str_replace('\\\\', '\\', trim($rule)));
        }
        $rules = array_values(array_unique($rules));
        if ($adminId <= 0 || $rules === []) {
            return false;
        }

        $query = self::grants($adminId)->where('ar.app', 'admin')->where('ar.type', 'admin_url');
        $column = $query->getGrammar()->wrap('ar.name');
        $expression = "LOWER(REPLACE({$column}, ?, ?))";
        $query->whereRaw($expression.' IN ('.implode(', ', array_fill(0, count($rules), '?')).')', ['\\\\', '\\', ...$rules]);

        if (strtolower($relation) !== 'and') {
            return $query->exists();
        }

        return $query->selectRaw($expression.' AS normalized_name', ['\\\\', '\\'])->distinct()->get()->count() === count($rules);
    }

    private static function activeRoles(int $adminId): Builder
    {
        return DB::table('role_user as ru')->join('role as r', 'r.id', '=', 'ru.role_id')
            ->where('ru.user_id', $adminId)->where('r.status', 1);
    }
}
