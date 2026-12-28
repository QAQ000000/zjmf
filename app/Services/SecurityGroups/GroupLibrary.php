<?php

namespace App\Services\SecurityGroups;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class GroupLibrary
{
    public const GROUPS = 'client_security_groups';

    public const DEPLOYMENTS = 'client_security_deployments';

    public static function panel(array $binding): array
    {
        $groups = DB::table(self::GROUPS)->where('uid', $binding['uid'])->orderBy('id')
            ->get(['id', 'name', 'description', 'rules', 'revision']);
        foreach ($groups as $group) {
            $group->rules = json_decode($group->rules, true, flags: JSON_THROW_ON_ERROR);
        }
        $deployments = DB::table(self::DEPLOYMENTS)->where($binding);
        $current = (clone $deployments)->where('linked', true)->first(['id', 'group_id', 'revision', 'rules']);
        $context = self::context($binding, $current);
        if ($current) {
            unset($current->id);
            $current->rules = json_decode($current->rules, true, flags: JSON_THROW_ON_ERROR);
        }
        $blocked = $deployments->whereIn('state', ['sending', 'unknown'])->exists();

        return compact('groups', 'current', 'context', 'blocked');
    }

    public static function context(array $binding, ?object $current): string
    {
        return hash('sha256', implode(':', $binding).':'.($current->id ?? 0));
    }

    public static function owned(int $uid, int $id, int $revision): object
    {
        $group = DB::table(self::GROUPS)->where(['uid' => $uid, 'id' => $id])->lockForUpdate()->first();
        if (! $group || $group->revision != $revision) {
            throw new DomainException('安全组不存在或已更新，请刷新后重试');
        }

        return $group;
    }

    public static function save(array $binding, int $id, int $revision, array $input): int
    {
        $values = self::values($input);

        return DB::transaction(static function () use ($binding, $id, $revision, $values) {
            $uid = $binding['uid'];
            if (! $id) {
                DB::table('clients')->where('id', $uid)->lockForUpdate()->first(['id']);
                if (DB::table(self::GROUPS)->where('uid', $uid)->count() >= 50) {
                    throw new DomainException('最多可创建 50 个安全组');
                }

                return DB::table(self::GROUPS)->insertGetId($values + ['uid' => $uid, 'created_at' => now()]);
            }
            $group = self::owned($uid, $id, $revision);
            if ($group->name !== $values['name'] || $group->description !== $values['description']
                || json_decode($group->rules, true) != json_decode($values['rules'], true)) {
                DB::table(self::GROUPS)->where('id', $id)->update($values + ['revision' => $revision + 1]);
            }

            return $id;
        });
    }

    /** Called under the host lock only after the supplier confirms termination. */
    public static function archiveReleasedHost(int $hostId, array $binding): void
    {
        if ($binding['remote'] <= 0 || $binding['supplier'] <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable(self::DEPLOYMENTS)) {
            return;
        }

        DB::table(self::DEPLOYMENTS)->where([
            'host_id' => $hostId, 'uid' => $binding['uid'], 'supplier_id' => $binding['supplier'],
            'remote_host_id' => $binding['remote'], 'linked' => true,
        ])->whereNotIn('state', ['sending', 'unknown'])->update(['linked' => false, 'updated_at' => now()]);
    }

    public static function delete(array $binding, int $id, int $revision): void
    {
        DB::transaction(static function () use ($binding, $id, $revision) {
            self::owned($binding['uid'], $id, $revision);
            if (DB::table(self::DEPLOYMENTS)->where('group_id', $id)->where(static fn ($q) => $q
                ->where('linked', true)->orWhereIn('state', ['sending', 'unknown']))->exists()) {
                throw new DomainException('安全组已关联主机或同步尚未确认，无法删除');
            }
            DB::table(self::GROUPS)->where('uid', $binding['uid'])->where('id', $id)->delete();
        });
    }

    private static function values(array $input): array
    {
        if (! is_array($input['rules'] ?? null) || count($input['rules']) > 50) {
            throw new DomainException('请提供规则列表，每组最多 50 条规则');
        }
        $validator = Validator::make($input, [
            'name' => 'required|string|max:60', 'description' => 'sometimes|string|max:250',
            'rules' => 'list',
            'rules.*' => 'array:direction,protocol,port,ip,description',
            'rules.*.direction' => 'required|string|in:in,out',
            'rules.*.protocol' => 'required|string|in:tcp,udp,icmp,all',
            'rules.*.port' => 'required|string|max:11', 'rules.*.ip' => 'required|string|max:18',
            'rules.*.description' => 'sometimes|string|max:250',
        ]);
        if ($validator->fails()) {
            throw new DomainException('请检查名称和规则参数，每组最多 50 条规则');
        }
        $rules = [];
        $seen = [];
        foreach ($input['rules'] as $rule) {
            if (! preg_match('/^([1-9]\d{0,4})(?:-([1-9]\d{0,4}))?$/D', $rule['port'], $match)
                || ($match[2] ?? $match[1]) > 65535 || ($match[2] ?? $match[1]) < $match[1]
                || (in_array($rule['protocol'], ['icmp', 'all'], true) && $rule['port'] !== '1-65535')) {
                throw new DomainException('端口须为 1 至 65535 之间的单个端口或连续范围');
            }
            if (! self::validAddress($rule['ip'])) {
                throw new DomainException('请填写 IPv4 地址、/16 至 /32 网段或 0.0.0.0/0');
            }
            $key = implode(':', [$rule['direction'], $rule['protocol'], $rule['port'], $rule['ip']]);
            if (isset($seen[$key])) {
                throw new DomainException('存在重复规则');
            }
            $seen[$key] = true;
            $rules[] = $rule + ['description' => ''];
        }

        return ['name' => trim($input['name']), 'description' => trim($input['description'] ?? ''),
            'rules' => json_encode($rules, JSON_THROW_ON_ERROR), 'updated_at' => now()];
    }

    private static function validAddress(string $value): bool
    {
        if ($value === '0.0.0.0/0') {
            return true;
        }
        $parts = explode('/', $value, 2);
        if (! filter_var($parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $parts[0] === '0.0.0.0') {
            return false;
        }

        return ! isset($parts[1]) || (preg_match('/^(1[6-9]|2\d|3[0-2])$/D', $parts[1])
            && ip2long($parts[0]) % (2 ** (32 - (int) $parts[1])) === 0);
    }
}
