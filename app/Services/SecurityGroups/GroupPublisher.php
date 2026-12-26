<?php

namespace App\Services\SecurityGroups;

use App\Http\HostOperationRequest;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class GroupPublisher
{
    private const TABLE = GroupLibrary::DEPLOYMENTS;

    private const PATH = 'console/v1/security_group';

    private const UNKNOWN = '同步结果未确认，请联系管理员核对，勿重复提交';

    // Each request performs at most one upstream write. No lock spans an HTTP call.
    public static function step(array $binding, int $groupId, int $revision, string $context, bool $unlink): bool
    {
        $job = DB::transaction(static function () use ($binding, $groupId, $revision, $context, $unlink) {
            self::lockHost($binding);
            $group = GroupLibrary::owned($binding['uid'], $groupId, $revision);
            $deployments = DB::table(self::TABLE)->where($binding);
            if ((clone $deployments)->whereIn('state', ['sending', 'unknown'])->exists()) {
                throw new DomainException(self::UNKNOWN);
            }
            $current = (clone $deployments)->where('linked', true)->first();
            if ($context !== GroupLibrary::context($binding, $current)) {
                throw new DomainException('主机或关联已更新，请刷新后重试');
            }
            if ($unlink) {
                if (! $current || $current->group_id != $groupId) {
                    throw new DomainException('该主机未关联此安全组');
                }
                $job = $current;
                $job->operation = 'unlink';
            } else {
                $job = self::prepare($binding, $group);
                if ($job->linked) {
                    return null;
                }
            }
            DB::table(self::TABLE)->where('id', $job->id)->update([
                'state' => 'sending', 'operation' => $job->operation, 'updated_at' => now(),
            ]);

            return $job;
        });
        if (! $job) {
            return true;
        }
        try {
            $result = self::send($job);
            $changes = self::changes($job, $result);
            DB::transaction(static function () use ($binding, $job, $changes) {
                self::lockHost($binding);
                if ($changes['linked'] ?? false) {
                    DB::table(self::TABLE)->where($binding)->where('linked', true)->update(['linked' => false, 'updated_at' => now()]);
                }
                if (DB::table(self::TABLE)->where('id', $job->id)->where('state', 'sending')
                    ->update($changes + ['updated_at' => now()]) !== 1) {
                    throw new DomainException(self::UNKNOWN);
                }
            });
        } catch (Throwable $failure) {
            // A failed local write leaves the previous association intact. Never replay an unconfirmed mutation.
            Log::warning('Security group sync requires review', ['deployment' => $job->id, 'operation' => $job->operation, 'error' => $failure::class]);
            DB::table(self::TABLE)->where('id', $job->id)->where('state', 'sending')->update(['state' => 'unknown', 'updated_at' => now()]);
            throw new DomainException(self::UNKNOWN);
        }
        if ($changes['state'] === 'unknown') {
            throw new DomainException(self::UNKNOWN);
        }
        if ($changes['state'] === 'failed') {
            throw new DomainException('上游未接受本次操作，请检查规则或联系管理员确认接口支持情况');
        }

        return isset($changes['linked']);
    }

    private static function lockHost(array $binding): void
    {
        if (ProxyCloud::binding($binding['uid'], $binding['host_id'], true) !== $binding) {
            throw new DomainException('主机绑定已更新，请刷新后重试');
        }
    }

    private static function prepare(array $binding, object $group): object
    {
        $rules = json_decode($group->rules, true, flags: JSON_THROW_ON_ERROR);
        if (! $rules) {
            throw new DomainException('请先添加规则，不能应用空安全组');
        }
        $scope = $binding + ['group_id' => $group->id, 'revision' => $group->revision];
        $job = DB::table(self::TABLE)->where($scope)->first();
        if (! $job) {
            $id = DB::table(self::TABLE)->insertGetId($scope + [
                'remote_name' => 'sg-'.Str::lower(Str::random(20)), 'rules' => $group->rules,
                'remote_rule_ids' => '[]', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $job = DB::table(self::TABLE)->where('id', $id)->first();
        }
        $job->ids = json_decode($job->remote_rule_ids, true, flags: JSON_THROW_ON_ERROR);
        $job->nextRule = $rules[count($job->ids)] ?? null;
        $job->operation = ! $job->remote_id ? 'create' : ($job->nextRule ? 'rule' : 'link');

        return $job;
    }

    private static function send(object $job): mixed
    {
        $path = self::PATH;
        $data = ['host_id' => $job->remote_host_id];
        if ($job->operation === 'create') {
            $data += ['name' => $job->remote_name, 'description' => '', 'source_security_group_id' => $job->id, 'auto_create_rule' => 0];
        } elseif ($job->operation === 'rule') {
            $path .= '/'.$job->remote_id.'/rule';
            $data += $job->nextRule;
        } else {
            $path .= '/'.$job->remote_id.'/host/'.$job->remote_host_id;
            $data = [];
        }

        return zjmfCurl($job->supplier_id, $path, $data, 15, $job->operation === 'unlink' ? 'DELETE' : 'POST');
    }

    private static function changes(object $job, mixed $result): array
    {
        $unknown = ['state' => 'unknown'];
        if (! is_array($result) || isset($result['http_code']) || ! empty($result['uncertain'])
            || ! empty($result['manual_reconcile']) || ! empty($result['transport_error'])
            || ($result['retryable'] ?? true) === false
            || ! is_string($result['msg'] ?? '') || preg_match('/CURL ERROR|timeout|timed out|unknown|uncertain|reconcile|超时|未确认/i', $result['msg'] ?? '')) {
            return $unknown;
        }
        $status = $result['status'] ?? null;
        if (! in_array($status, [200, '200'], true)) {
            return in_array($status, [400, '400', 401, '401', 403, '403', 404, '404', 409, '409', 422, '422'], true)
                && ! empty($result['msg']) ? ['state' => 'failed'] : $unknown;
        }
        if (in_array($job->operation, ['link', 'unlink'], true)) {
            return ['state' => 'ready', 'linked' => $job->operation === 'link'];
        }
        $id = HostOperationRequest::id($result['data']['id'] ?? null);
        if (! $id || in_array($id, $job->ids, true)) {
            return $unknown;
        }
        if ($job->operation === 'create') {
            return ['state' => 'ready', 'remote_id' => $id];
        }

        return ['state' => 'ready', 'remote_rule_ids' => json_encode([...$job->ids, $id], JSON_THROW_ON_ERROR)];
    }
}
