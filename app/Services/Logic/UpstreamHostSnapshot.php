<?php

namespace App\Services\Logic;

use App\Services\Upstream\ExpiryUpstream;
use Closure;
use Throwable;

/** Reads a small, safe projection of the currently bound upstream host. */
final class UpstreamHostSnapshot
{
    private const STATUS_VALUES = ['Pending', 'Active', 'Suspended', 'Cancelled', 'Deleted', 'Fraud'];

    public function __construct(
        private readonly ?Closure $zjmfReader = null,
        private readonly ?Closure $resourceReader = null,
    ) {}

    public function read(array $host, int $uid): array
    {
        $hostId = (int) ($host['id'] ?? 0);
        $upstreamHostId = (int) ($host['dcimid'] ?? 0);
        $driver = HostUpstreamBinding::driver($host['api_type'] ?? null);
        $supplierId = (int) ($host['zjmf_api_id'] ?? 0);
        if ($hostId <= 0 || $uid <= 0 || (int) ($host['uid'] ?? 0) !== $uid
            || $upstreamHostId <= 0 || !in_array($driver, ['zjmf_api', 'resource'], true)
            || ($driver === 'zjmf_api' && $supplierId <= 0)) {
            return ['status' => 400, 'msg' => '该产品没有可用的上游绑定'];
        }

        $binding = HostUpstreamBinding::identity($host);
        try {
            $data = $driver === 'zjmf_api'
                ? ($this->zjmfReader !== null ? ($this->zjmfReader)($host) : HostHeaderUpstream::zjmf($host, false, 15))
                : ($this->resourceReader !== null ? ($this->resourceReader)($host) : HostHeaderUpstream::resource($host, 15));
        } catch (Throwable $error) {
            report($error);

            return ['status' => 502, 'msg' => '上游暂时无法返回产品信息，请稍后重试'];
        }
        $remote = is_array($data) ? ($data['host_data'] ?? null) : null;
        if (!is_array($remote)) {
            return ['status' => 502, 'msg' => '上游暂时无法返回产品信息，请稍后重试'];
        }
        $remoteId = $remote['id'] ?? null;
        if ((!is_int($remoteId) && !is_string($remoteId)) || (string) $remoteId !== (string) $upstreamHostId) {
            return ['status' => 502, 'msg' => '上游返回的产品标识不匹配'];
        }

        $current = HostUpstreamBinding::forHost($hostId);
        if (!$current || (int) ($current['uid'] ?? 0) !== $uid
            || HostUpstreamBinding::identity($current) !== $binding) {
            return ['status' => 409, 'msg' => '产品绑定已变化，请刷新页面后重试'];
        }

        $status = $remote['domainstatus'] ?? null;
        if (!is_string($status) || !in_array($status, self::STATUS_VALUES, true)) {
            $status = '未知';
            $statusLabel = '未知';
        } else {
            $statusConfig = config('domainstatus.'.$status, $status);
            $statusLabel = is_array($statusConfig) ? ($statusConfig['name'] ?? $status) : $statusConfig;
            $statusLabel = is_scalar($statusLabel) ? (string) $statusLabel : $status;
        }
        $ips = $remote['assignedips'] ?? [];
        if (is_string($ips)) {
            $ips = array_filter(array_map('trim', explode(',', $ips)), static fn (string $ip): bool => $ip !== '');
        }
        if (!is_array($ips)) {
            $ips = [];
        }
        $ips = array_values(array_filter($ips, 'is_string'));
        $due = ExpiryUpstream::timestamp($remote['nextduedate'] ?? null);

        return ['status' => 200, 'msg' => '已读取上游产品信息', 'data' => [
            'domain' => self::text($remote['domain'] ?? null),
            'domainstatus' => $status,
            'domainstatus_desc' => self::text($statusLabel),
            'nextduedate' => $due > 0 ? date('Y-m-d H:i:s', $due) : '',
            'dedicatedip' => self::text($remote['dedicatedip'] ?? null),
            'assignedips' => $ips,
            'username' => self::text($remote['username'] ?? null),
            'os' => self::text($remote['os'] ?? null),
            'port' => self::number($remote['port'] ?? null),
            'bwusage' => self::number($remote['bwusage'] ?? null),
            'bwlimit' => self::number($remote['bwlimit'] ?? null),
            'pulled_at' => date('Y-m-d H:i:s'),
        ]];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function number(mixed $value): int|float|null
    {
        return is_numeric($value) && is_finite((float) $value) ? 0 + $value : null;
    }
}
