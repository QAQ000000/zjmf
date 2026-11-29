<?php

namespace App\Services\Logic;

final class DcimCloudCreationPayload
{
    public static function build(array $params, array $selectedOptions, mixed $clientId, bool $agent, string $today): array
    {
        $options = $params['configoptions'];
        $payload = [
            'area' => $options['area'] ?? null,
            'node' => $options['node'] ?? null,
            'os' => $options['os'] ?? null,
            'cpu' => $options['cpu'] ?? null,
            'memory' => DcimCloudConfiguration::memory($selectedOptions['memory'] ?? [], $options['memory'] ?? 0),
            'node_group' => $options['node_group'] ?? null,
            'ip_group' => $options['ip_group'] ?? null,
            'node_priority' => $options['node_priority'] ?? null,
            'nat_acl_limit' => $options['nat_acl_limit'] ?? -1,
            'nat_web_limit' => $options['nat_web_limit'] ?? -1,
            'network_type' => $options['network_type'] ?? null,
            'traffic_type' => ['in' => 1, 'out' => 2, 'all' => 3][$options['flow_way'] ?? 'all'] ?? 3,
            'in_bw' => (int) ($options['in_bw'] ?? $options['bw'] ?? 0),
            'out_bw' => (int) ($options['bw'] ?? 0),
            'ip_num' => $options['ip_num'] ?? null,
            'traffic_quota' => $options['flow_limit'] ?? null,
            'backup_num' => $options['backup_num'] ?? -1,
            'snap_num' => $options['snap_num'] ?? -1,
            'client' => $clientId,
            'hostname' => $params['domain'],
            'rootpass' => $params['password'],
            'ipv6_num' => (int) ($options['ipv6_num'] ?? 0),
            'type' => $options['type'] ?? null,
        ];
        foreach ([
            'advanced_cpu' => 'advanced_cpu', 'advanced_bw' => 'advanced_bw', 'link_clone' => 'link_clone',
            'cpu_model' => 'cpu_model', 'IP_MACBond' => 'bind_mac',
        ] as $option => $field) {
            if (isset($options[$option])) {
                $payload[$field] = (int) $options[$option];
            }
        }
        $systemSize = $options['system_disk_size'] ?? 0;
        if ($systemSize > 0) {
            $payload['system_disk_size'] = $systemSize;
        }
        $payload = array_replace($payload, self::systemDisk($selectedOptions['system_disk_size'] ?? [], $params['os'] ?? ''));
        $dataDisk = self::dataDisk($selectedOptions['data_disk_size'] ?? [], $options['data_disk_size'] ?? 0);
        if ($dataDisk !== []) {
            $payload['other_data_disk'] = [$dataDisk];
        }
        foreach (['system', 'data'] as $disk) {
            $limits = $options[$disk.'_disk_io_limit'] ?? null;
            if (!empty($limits)) {
                foreach (DcimCloudConfiguration::diskIo($limits) as $name => $limit) {
                    $payload[$disk.'_'.$name] = $limit;
                }
            }
        }
        if (($options['traffic_bill_type'] ?? null) === 'last_30days') {
            $payload['reset_flow_day'] = $today;
        }
        $cpuLimit = $options['cpu_limit'] ?? null;
        if (is_numeric($cpuLimit) && $cpuLimit >= 0 && $cpuLimit <= 100) {
            $payload['cpu_limit'] = (int) $cpuLimit;
        }
        $port = self::requestedPort($params);
        if ($port !== null) {
            $payload['port'] = $port;
        }
        if ($agent && !empty($options['resource_package'])) {
            $payload['rid'] = (int) $options['resource_package'];
        }
        if (isset($options['niccard']) && in_array($options['niccard'], [1, 2, 3])) {
            $payload['niccard'] = $options['niccard'];
        }

        return $payload;
    }

    public static function requestedPort(array $params): mixed
    {
        foreach ([$params['configoptions']['port'] ?? null, $params['customfields']['port'] ?? null, $params['customfields']['端口'] ?? null] as $port) {
            if (is_numeric($port) || $port === 'auto') {
                return $port;
            }
        }

        return null;
    }

    private static function systemDisk(array $option, string $os): array
    {
        $disk = DcimCloudConfiguration::diskOption($option);
        if ($disk['type'] === 14) {
            return ['store' => $disk['store']];
        }
        if (!in_array($disk['type'], [1, 13], true) || count($disk['parts']) < 2) {
            return [];
        }
        $selection = implode(',', $disk['parts']);
        if (!str_contains($selection, 'lin:') || !str_contains($selection, 'win:')) {
            return ['system_disk_size' => (int) $disk['parts'][0], 'store' => $disk['store']];
        }
        $sizes = [];
        $payload = [];
        foreach ($disk['parts'] as $part) {
            if (str_contains($part, 'lin:')) {
                $sizes['lin'] = (int) str_replace('lin:', '', $part);
            } elseif (str_contains($part, 'win:')) {
                $sizes['win'] = (int) str_replace('win:', '', $part);
            } else {
                $payload['store'] = (int) $part;
            }
        }
        $payload['system_disk_size'] = $sizes[stripos($os, 'win') !== false ? 'win' : 'lin'] ?? 0;

        return $payload;
    }

    private static function dataDisk(array $option, mixed $quantity): array
    {
        $disk = DcimCloudConfiguration::diskOption($option);
        if (in_array($disk['type'], [1, 13], true)) {
            $payload = ['size' => (int) $disk['parts'][0]];
            $store = $disk['store'];
        } else {
            $payload = $quantity > 0 ? ['size' => $quantity] : [];
            $store = $disk['type'] === 14 && $disk['has_label'] ? $disk['store'] : null;
        }
        if ($payload !== [] && !empty($store)) {
            $payload['store'] = $store;
        }

        return $payload;
    }
}
