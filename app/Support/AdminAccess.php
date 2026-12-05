<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminAccess
{
    public static function isSuperAdmin(int $adminId): bool
    {
        return $adminId === 1 || ($adminId > 0 && self::activeRoles($adminId)->where('r.id', 1)->exists());
    }

    public static function canonicalRuleIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $existing = DB::table('auth_rule')->whereIn('id', $ids)->pluck('id')->all();
        $missing = array_diff($ids, $existing);
        if ($missing === [] || !Schema::hasTable('auth_rule_aliases')) {
            return $ids;
        }
        $aliases = DB::table('auth_rule_aliases as a')->join('auth_rule as r', 'r.id', '=', 'a.canonical_rule_id')
            ->whereIn('a.old_rule_id', $missing)->pluck('a.canonical_rule_id', 'a.old_rule_id')->all();

        return array_values(array_unique(array_map(static fn (int $id): int => (int) ($aliases[$id] ?? $id), $ids)));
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

    public static function mayAssignRole(int $adminId, int $roleId): bool
    {
        if (self::isSuperAdmin($adminId)) {
            return true;
        }

        $role = DB::table('role')->where('id', $roleId)->first(['id', 'auth_role']);
        if (!$role || $roleId === 1) {
            return false;
        }

        $ruleIds = array_merge(
            explode(',', $role->auth_role ?? ''),
            DB::table('auth_access')->where('role_id', $roleId)->pluck('rule_id')->all()
        );

        return self::mayAssignRules($adminId, array_filter($ruleIds, static fn ($id) => (int) $id > 0));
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
