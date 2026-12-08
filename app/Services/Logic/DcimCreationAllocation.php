<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DcimCreationAllocation
{
    private readonly string $binding;

    public function __construct(private readonly int $hostId, private readonly array $host)
    {
        $this->binding = self::binding($host);
    }

    public static function tracks(array $host): bool
    {
        return ($host['api_type'] ?? null) === ProductEditSupplier::NORMAL
            && in_array($host['type'] ?? null, ['dcim', 'dcimcloud'], true)
            && !HostDriverCapabilities::isLocalOnly($host, 'create');
    }

    public static function hasPending(int $hostId): bool
    {
        return Schema::hasTable('dcim_creation_allocations')
            && DB::table('dcim_creation_allocations')->where('host_id', $hostId)->exists();
    }

    public function pending(): ?object
    {
        return DB::table('dcim_creation_allocations')->where('host_id', $this->hostId)->first();
    }

    public function resume(object $record): bool
    {
        $remoteId = (int) $record->remote_id;
        if ($remoteId <= 0 || (int) $record->server_id !== (int) $this->host['serverid'] || $record->binding !== $this->binding) {
            return false;
        }
        if ((int) $this->host['dcimid'] === $remoteId && $this->host['domainstatus'] === 'Pending') {
            return true;
        }
        if ((int) $this->host['dcimid'] !== 0 || $this->host['domainstatus'] !== $record->source_status) {
            return false;
        }

        return $this->attach($remoteId, $record->source_status);
    }

    public function reserve(): bool
    {
        try {
            return DB::transaction(function (): bool {
                if ($this->lockedHost((int) $this->host['dcimid'], $this->host['domainstatus']) === null || $this->pending() !== null) {
                    return false;
                }

                DB::table('dcim_creation_allocations')->insert([
                    'host_id' => $this->hostId,
                    'server_id' => (int) $this->host['serverid'],
                    'remote_id' => (int) $this->host['dcimid'],
                    'source_status' => $this->host['domainstatus'],
                    'binding' => $this->binding,
                    'created_at' => time(),
                ]);

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function accept(int $remoteId): bool
    {
        // Keep the upstream receipt even if the active row now belongs to a different binding.
        $saved = DB::table('dcim_creation_allocations')->where('host_id', $this->hostId)
            ->where('binding', $this->binding)->where('remote_id', 0)->update(['remote_id' => $remoteId]);
        if ($saved !== 1) {
            return false;
        }

        return $this->attach($remoteId, $this->host['domainstatus']);
    }

    private function attach(int $remoteId, string $sourceStatus): bool
    {
        try {
            return DB::transaction(function () use ($remoteId, $sourceStatus): bool {
                $host = $this->lockedHost(0, $sourceStatus);
                if ($host === null) {
                    return false;
                }

                return DB::table('host')->where('id', $this->hostId)->update([
                    'dcimid' => $remoteId, 'domainstatus' => 'Pending',
                ] + HostUpstreamBinding::snapshot($host)) === 1;
            });
        } catch (\Throwable $error) {
            report($error);

            return false;
        }
    }

    public function reject(): void
    {
        DB::table('dcim_creation_allocations')->where('host_id', $this->hostId)
            ->where('binding', $this->binding)->where('remote_id', 0)->delete();
    }

    public function activate(int $remoteId, array $data, ?\Closure $savePanelPassword = null): bool
    {
        return DB::transaction(function () use ($remoteId, $data, $savePanelPassword): bool {
            $host = $this->lockedHost($remoteId, 'Pending');
            $pending = $this->pending();
            if ($host === null || $pending === null || $pending->binding !== $this->binding
                || (int) $pending->remote_id !== $remoteId) {
                return false;
            }

            DB::table('host')->where('id', $this->hostId)->update(['domainstatus' => 'Active'] + $data + HostUpstreamBinding::snapshot($host));
            $savePanelPassword?->__invoke();
            DB::table('dcim_creation_allocations')->where('host_id', $this->hostId)->delete();
            app(\App\Services\Bots\BotNotifications::class)->hostChanged($this->hostId, 'created', 'host:allocation:'.$this->hostId, $host);

            return true;
        });
    }

    public static function saveServerChange(int $hostId, array $data): void
    {
        DB::transaction(function () use ($hostId, $data): void {
            $query = DB::table('host')->where('id', $hostId);
            $host = (clone $query)->lockForUpdate()->first();
            if ($host === null) {
                return;
            }
            if (Schema::hasTable('dcim_creation_allocations') && (int) $data['serverid'] !== (int) $host->serverid
                && (int) ($data['dcimid'] ?? 0) > 0
                && DB::table('dcim_creation_allocations')->where('host_id', $hostId)
                    ->where('server_id', $host->serverid)->where('remote_id', $data['dcimid'])->exists()) {
                $data = array_replace($data, [
                    'dcimid' => 0, 'dedicatedip' => '', 'assignedips' => '', 'username' => '', 'password' => '',
                ]);
            }
            $query->update($data);
        });
    }

    public static function explicitRejection(array $response): bool
    {
        $message = $response['msg'] ?? $response['error'] ?? '';
        $http = (int) ($response['http_code'] ?? 0);

        return empty($response['uncertain'])
            && !(is_string($message) && str_contains($message, 'CURL ERROR:'))
            && ($http === 0 || ($http >= 400 && $http < 500 && !in_array($http, [408, 409], true)));
    }

    public static function remoteId(mixed $value): int
    {
        return is_int($value) || is_string($value)
            ? (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
    }

    public static function conflict(): array
    {
        return ['status' => 409, 'msg' => '开通结果或实例绑定已变化，请核对原接口及分配记录'];
    }

    public static function waitingForDetails(): array
    {
        return ['status' => 406, 'msg' => '已分配实例，等待上游详情', 'retryable' => true];
    }

    private static function binding(array $host): string
    {
        $identity = HostUpstreamBinding::identity($host);
        unset($identity['dcimid']);

        return json_encode(['uid' => (int) $host['uid'], 'productid' => (int) $host['productid']] + $identity, JSON_THROW_ON_ERROR);
    }

    private function lockedHost(int $remoteId, string $state): ?array
    {
        $row = ThinkDbBridge::name('host')->where('id', $this->hostId)->lock()->find();
        if ($row === null || (int) $row['dcimid'] !== $remoteId || $row['domainstatus'] !== $state) {
            return null;
        }

        $product = ThinkDbBridge::name('products')->where('id', $row['productid'])->lock()->find();
        $row = HostUpstreamBinding::apply($row, $product);

        return self::binding($row) === $this->binding ? $row : null;
    }
}
