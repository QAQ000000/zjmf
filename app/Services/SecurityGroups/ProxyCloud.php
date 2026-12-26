<?php

namespace App\Services\SecurityGroups;

use App\Services\Logic\HostUpstreamBinding;
use DomainException;
use Illuminate\Support\Facades\DB;

final class ProxyCloud
{
    public static function supports(array $host): bool
    {
        return ($host['api_type'] ?? '') === 'zjmf_api' && ($host['type'] ?? '') === 'dcimcloud'
            && (int) ($host['zjmf_api_id'] ?? 0) > 0 && (int) ($host['dcimid'] ?? 0) > 0
            && ($host['domainstatus'] ?? '') === 'Active';
    }

    public static function filter(array $items, string $field): array
    {
        return array_values(array_filter($items, static fn (mixed $item): bool => is_array($item) && ! self::securityAction($item[$field] ?? '')));
    }

    private static function securityAction(mixed $action): bool
    {
        return ! is_string($action) || preg_match('/security[\s_-]*(group|rule)/i', $action) === 1;
    }

    public static function blocks(array $host, mixed $action): bool
    {
        return $host['api_type'] === 'zjmf_api' && $host['type'] === 'dcimcloud' && self::securityAction($action);
    }

    public static function binding(int $uid, int $hostId, bool $lock = false): array
    {
        $query = DB::table('host')->where('id', $hostId)->where('uid', $uid);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        $host = $row ? HostUpstreamBinding::apply((array) $row) : [];
        if ($uid <= 0 || $hostId <= 0 || ! self::supports($host)) {
            throw new DomainException('主机不存在或当前不可用');
        }

        if ($lock) {
            $others = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
                ->where('h.dcimid', $host['dcimid'])->where('h.id', '<>', $hostId)
                ->whereNotIn('h.domainstatus', ['Terminated', 'Cancelled']);
            HostUpstreamBinding::where($others, 'h', 'p', 'api_type', 'zjmf_api');
            HostUpstreamBinding::where($others, 'h', 'p', 'zjmf_api_id', [(int) $host['zjmf_api_id']]);
            if ($others->exists()) {
                throw new DomainException('上游主机绑定不唯一，请联系管理员核对');
            }
        }

        return ['uid' => $uid, 'host_id' => $hostId, 'supplier_id' => (int) $host['zjmf_api_id'], 'remote_host_id' => (int) $host['dcimid']];
    }
}
