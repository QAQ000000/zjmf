<?php

namespace App\Services\Permissions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Retain menu nodes; merge only anonymous scanner-created action leaves. */
final class RuleNormalization
{
    private const CSV_FIELDS = ['add_role_menu', 'cat_role_menu', 'del_role_menu', 'edit_role_menu'];

    public function preview(): array
    {
        return $this->plan($this->snapshot());
    }

    public function apply(?string $expected = null): array
    {
        if (!app()->isDownForMaintenance()) {
            throw new RuntimeException('Enable Laravel maintenance mode before applying permission normalization.');
        }
        if (!Schema::hasTable('auth_rule_aliases')) {
            throw new RuntimeException('Run the auth_rule_aliases schema migration first.');
        }
        if (DB::connection()->getDriverName() !== 'mysql') {
            throw new RuntimeException('Permission normalization requires the configured MySQL database.');
        }

        return DB::transaction(function () use ($expected): array {
            $before = $this->snapshot(true);
            $prefix = DB::connection()->getTablePrefix();
            $tables = array_map(static fn (string $table): string => $prefix.$table, array_keys($before));
            $engines = DB::table(DB::raw('information_schema.TABLES'))->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TABLE_NAME', $tables)->pluck('ENGINE');
            if ($engines->contains(static fn ($engine): bool => strcasecmp((string) $engine, 'InnoDB') !== 0)) {
                throw new RuntimeException('All permission tables must use InnoDB for transactional normalization.');
            }
            $plan = $this->plan($before);
            if ($expected !== null && !hash_equals($expected, $plan['fingerprint'])) {
                throw new RuntimeException('Permission data changed since the preview; generate a new preview.');
            }
            $mapping = $plan['mapping'];
            if ($mapping === []) {
                return $plan;
            }
            $rules = array_column($before['auth_rule'], null, 'id');
            $archives = [];
            foreach ($mapping as $old => $canonical) {
                $archives[] = [
                    'old_rule_id' => $old, 'canonical_rule_id' => $canonical,
                    'original_rule' => json_encode($rules[$old], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => time(),
                ];
            }
            foreach (array_chunk($archives, 500) as $chunk) {
                DB::table('auth_rule_aliases')->insert($chunk);
            }
            foreach ($before['auth_rule_aliases'] ?? [] as $alias) {
                if (isset($mapping[$alias['canonical_rule_id']])) {
                    DB::table('auth_rule_aliases')->where('old_rule_id', $alias['old_rule_id'])
                        ->update(['canonical_rule_id' => $mapping[$alias['canonical_rule_id']]]);
                }
            }
            DB::table('auth_access as a')
                ->join('auth_rule_aliases as m', 'm.old_rule_id', '=', 'a.rule_id')
                ->join('auth_rule as r', 'r.id', '=', 'm.canonical_rule_id')
                ->update([
                    'a.rule_id' => DB::raw(DB::connection()->getQueryGrammar()->wrap('m.canonical_rule_id')),
                    'a.rule_name' => DB::raw(DB::connection()->getQueryGrammar()->wrap('r.name')),
                ]);
            foreach ($before['role'] as $role) {
                $this->rewriteCsv('role', $role, ['auth_role'], $mapping);
            }
            foreach ($before['auth_role_middle'] ?? [] as $row) {
                $this->rewriteCsv('auth_role_middle', $row, self::CSV_FIELDS, $mapping);
            }
            foreach (array_chunk(array_keys($mapping), 500) as $ids) {
                DB::table('auth_rule')->whereIn('id', $ids)->delete();
            }
            $after = $this->snapshot();
            if ($this->effectiveGrants($before) !== $this->effectiveGrants($after)) {
                throw new RuntimeException('Effective role permissions changed; normalization rolled back.');
            }
            $retained = array_values(array_filter($before['auth_rule'], static fn (array $row): bool => !isset($mapping[$row['id']])));
            if ($retained !== $after['auth_rule'] || ($before['admin_menu'] ?? []) !== ($after['admin_menu'] ?? [])
                || ($before['authpage_access'] ?? []) !== ($after['authpage_access'] ?? [])) {
                throw new RuntimeException('Menu or page permission metadata changed; normalization rolled back.');
            }

            return $plan;
        });
    }

    private function snapshot(bool $lock = false): array
    {
        $tables = ['auth_rule', 'auth_access', 'role'];
        foreach (['auth_rule_aliases', 'auth_role_middle', 'admin_menu', 'authpage_access'] as $table) {
            if (Schema::hasTable($table)) {
                $tables[] = $table;
            }
        }
        $data = [];
        foreach ($tables as $table) {
            $query = DB::table($table)->orderBy($table === 'auth_rule_aliases' ? 'old_rule_id' : 'id');
            $data[$table] = ($lock ? $query->lockForUpdate() : $query)->get()
                ->map(static fn ($row): array => (array) $row)->all();
        }

        return $data;
    }

    private function plan(array $snapshot): array
    {
        $parents = array_fill_keys(array_column($snapshot['auth_rule'], 'pid'), true);
        $aliases = array_column($snapshot['auth_rule_aliases'] ?? [], 'canonical_rule_id', 'old_rule_id');
        $canonical = [];
        $mapping = [];
        foreach ($snapshot['auth_rule'] as $rule) {
            if (isset($aliases[$rule['id']])) {
                throw new RuntimeException('An archived permission ID has been reused; review its alias before normalization.');
            }
            if (isset($parents[$rule['id']]) || (int) $rule['pid'] !== 0 || (int) $rule['is_display'] !== 0
                || !preg_match('~^app\\\\[a-z0-9_]+\\\\controller\\\\[a-z0-9_]+controller::[a-z0-9_]+$~iD', $rule['name'])) {
                continue;
            }
            foreach (['title', 'param', 'condition', 'url', 'language_map'] as $field) {
                if (!in_array($rule[$field] ?? null, [null, ''], true)) {
                    continue 2;
                }
            }
            // Other columns (including order/status/app/type) must match exactly.
            $identity = $rule;
            unset($identity['id']);
            $identity['name'] = strtolower($identity['name']);
            $key = hash('sha256', serialize($identity));
            if (isset($canonical[$key])) {
                $mapping[(int) $rule['id']] = $canonical[$key];
            } else {
                $canonical[$key] = (int) $rule['id'];
            }
        }
        $projected = $snapshot;
        $projected['auth_rule'] = array_values(array_filter($snapshot['auth_rule'], static fn (array $row): bool => !isset($mapping[$row['id']])));
        foreach ($projected['auth_access'] as &$access) {
            $access['rule_id'] = $mapping[$access['rule_id']] ?? $access['rule_id'];
        }
        if ($this->effectiveGrants($snapshot) !== $this->effectiveGrants($projected)) {
            throw new RuntimeException('The proposed mapping changes effective permissions; no rows were changed.');
        }

        return [
            'fingerprint' => hash('sha256', serialize($snapshot)),
            'rules_before' => count($snapshot['auth_rule']),
            'rules_after' => count($snapshot['auth_rule']) - count($mapping),
            'merged_rules' => count($mapping),
            'roles_verified' => count($snapshot['role']),
            'mapping' => $mapping,
        ];
    }

    private function rewriteCsv(string $table, array $row, array $fields, array $mapping): void
    {
        $updates = [];
        foreach ($fields as $field) {
            if (!isset($row[$field])) {
                continue;
            }
            $values = explode(',', $row[$field]);
            $mapped = array_map(static fn (string $id): string =>
                ctype_digit(trim($id)) && isset($mapping[(int) $id]) ? (string) $mapping[(int) $id] : $id, $values);
            if ($values !== $mapped) {
                $updates[$field] = implode(',', array_values(array_unique($mapped)));
            }
        }
        if ($updates !== []) {
            DB::table($table)->where('id', $row['id'])->update($updates);
        }
    }

    private function effectiveGrants(array $snapshot): array
    {
        $rules = array_column($snapshot['auth_rule'], null, 'id');
        $grants = [];
        foreach ($snapshot['role'] as $role) {
            $grants[(int) $role['id']] = [];
        }
        foreach ($snapshot['auth_access'] as $access) {
            $rule = $rules[$access['rule_id']] ?? null;
            if ($rule !== null && (int) $rule['status'] === 1) {
                $key = serialize([$rule['app'], $rule['type'], strtolower(str_replace('\\\\', '\\', $rule['name']))]);
                $grants[(int) $access['role_id']][$key] = true;
            }
        }
        foreach ($grants as &$allowed) {
            $allowed = array_keys($allowed);
            sort($allowed);
        }
        ksort($grants);

        return $grants;
    }
}
