<?php

namespace App\Services\Logic;

use App\Http\HostOperationRequest;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

final class ClientDcimOperations
{
    public static function activeHost(Request $request, int $id): ?array
    {
        $host = ClientHostDetails::operationHost($request, $id);

        return $host && $host['domainstatus'] === 'Active'
            && in_array($host['type'], ['dcim', 'dcimcloud'], true) ? $host : null;
    }

    public static function batchIds(mixed $values): array
    {
        return is_array($values) ? array_unique(array_filter(array_map(HostOperationRequest::id(...), $values))) : [];
    }

    public function checkReinstall(array $host): array
    {
        if ($this->isUpstream($host)) {
            $result = $this->remote($host, '/dcim/check_reinstall', ['id' => $host['dcimid']]);
            if (($result['status'] ?? null) == 400 && is_numeric($result['price'] ?? null) && $result['price'] > 0) {
                $product = ThinkDbBridge::name('products')->where('id', $host['productid'])->field('upstream_price_type,upstream_price_value')->find();
                if (($product['upstream_price_type'] ?? null) === 'percent' && is_numeric($product['upstream_price_value'])) {
                    $result['price'] = round($result['price'] * $product['upstream_price_value'] / 100, 2);
                }
            }

            return $result;
        }
        if (!in_array($host['api_type'], ['normal', 'whmcs'], true)) {
            return $this->unsupported();
        }

        $settings = ThinkDbBridge::name('dcim_servers')->where('serverid', $host['serverid'])->find() ?? [];
        if (!$this->current($host)) {
            return self::invalidHost();
        }
        $auth = json_decode((string) ($settings['auth'] ?? ''), true);
        if ($host['api_type'] === 'normal' && $host['type'] === 'dcim' && ($auth['reinstall'] ?? null) !== 'on') {
            return ['status' => 403, 'msg' => '没有权限'];
        }

        return HostReinstallState::allowance($host, $settings);
    }

    public function power(array $host): array
    {
        if ($this->isUpstream($host)) {
            return $this->remote($host, '/dcim/refresh_power_status', ['id' => $host['dcimid'], 'is_api' => 1]);
        }
        $guard = fn (): bool => $this->current($host);
        if ($host['api_type'] === 'normal' && $host['type'] === 'dcimcloud') {
            $module = app(DcimCloud::class);
            $module->is_admin = false;

            return $module->getCloudStatus($host['id'], $guard);
        }
        if ($host['type'] === 'dcim' && in_array($host['api_type'], ['normal', 'whmcs'], true)) {
            $module = app(Dcim::class);
            $module->is_admin = false;

            return $module->refreshPowerStatus($host['id'], $guard);
        }

        return $this->unsupported();
    }

    public function reinstallStatus(array $host): array
    {
        if ($this->isUpstream($host)) {
            return $this->remote($host, '/dcim/resintall_status', ['id' => $host['dcimid'], 'is_api' => 1], 'GET');
        }
        if ($host['api_type'] === 'whmcs' && $host['type'] === 'dcim') {
            return $this->current($host) ? HostDriverDispatcher::result(whmcsCurlPost($host['id'], 'status', ['type' => 'reinstall'])) : self::invalidHost();
        }
        if ($host['api_type'] !== 'normal') {
            return $this->unsupported();
        }
        if ($host['type'] === 'dcim' && $host['config_option1'] === 'rent') {
            $module = app(Dcim::class);
            $module->is_admin = false;

            return $module->reinstallStatus($host['id'], fn (): bool => $this->current($host));
        }
        if ($host['type'] !== 'dcimcloud' && $host['config_option1'] !== 'bms') {
            return $this->unsupported();
        }

        $power = $this->power($host);
        if (!HostDriverDispatcher::succeeded($power)) {
            return $power;
        }
        $description = $power['data']['des'] ?? '';
        $reinstalling = ($power['data']['status'] ?? null) === 'process' && is_string($description)
            && (str_contains($description, '重装') || stripos($description, 'reinstall') !== false);

        return ['status' => 200, 'data' => $reinstalling ? ['windows_finish' => false, 'reinstall_msg' => $description, 'step' => $description] : []];
    }

    public static function isTaskPending(array $result): bool
    {
        $data = $result['data'] ?? null;

        return HostDriverDispatcher::succeeded($result) && is_array($data)
            && ((array_key_exists('windows_finish', $data) && !$data['windows_finish']) || !empty($data['reinstall']));
    }

    public static function powerRow(int $id, array $result): array
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $power = HostDriverDispatcher::succeeded($result) ? ($data['power'] ?? $data['status'] ?? 'error') : 'error';
        $message = $data['msg'] ?? $data['des'] ?? $result['msg'] ?? '获取失败';

        return ['id' => $id, 'status' => is_string($power) ? $power : 'error', 'msg' => is_string($message) ? $message : '获取失败'];
    }

    public static function invalidHost(): array
    {
        return ['status' => 400, 'msg' => lang('ID_ERROR')];
    }

    private function remote(array $host, string $path, array $payload, string $method = 'POST'): array
    {
        if ((int) $host['dcimid'] <= 0 || !$this->current($host)) {
            return self::invalidHost();
        }

        return HostDriverDispatcher::remote($host, $path, $payload, 30, $method);
    }

    private function current(array $host): bool
    {
        $current = HostUpstreamBinding::forHost((int) $host['id']);

        return $current && (int) $current['uid'] === (int) $host['uid'] && $current['domainstatus'] === 'Active'
            && (int) $current['productid'] === (int) $host['productid']
            && HostUpstreamBinding::identity($current) === HostUpstreamBinding::identity($host);
    }

    private function isUpstream(array $host): bool
    {
        return in_array($host['api_type'], ['zjmf_api', 'resource'], true);
    }

    private function unsupported(): array
    {
        return ['status' => 400, 'msg' => lang('NO_SUPPORT_FUNCTION')];
    }
}
