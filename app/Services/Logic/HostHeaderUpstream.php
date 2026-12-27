<?php

namespace App\Services\Logic;

use App\Services\SecurityGroups\ProxyCloud;
use App\Support\ThinkDbBridge;
use Throwable;

final class HostHeaderUpstream
{
    public static function zjmf(array $host, bool $nat = false, int $timeout = 30): array
    {
        $supplierId = (int) ($host['zjmf_api_id'] ?? 0);
        $upstreamHostId = (int) ($host['dcimid'] ?? 0);
        if ($supplierId <= 0 || $upstreamHostId <= 0) {
            return [];
        }
        $parameters = ['host_id' => $upstreamHostId];
        if ($nat) {
            $parameters['nat'] = true;
        }

        $data = self::read(static fn () => zjmfCurl($supplierId, '/host/header', $parameters, $timeout, 'GET'));
        if ($data && ($host['type'] ?? '') === 'dcimcloud') {
            $data['module_client_area'] = ProxyCloud::filter($data['module_client_area'], 'key');
            foreach (['console', 'control'] as $section) {
                if (is_array($data['module_button'][$section] ?? null)) {
                    $data['module_button'][$section] = ProxyCloud::filter($data['module_button'][$section], 'func');
                }
            }
        }

        return $data;
    }

    public static function resource(array $host, int $timeout = 30): array
    {
        $upstreamHostId = (int) ($host['dcimid'] ?? 0);
        if ($upstreamHostId <= 0) {
            return [];
        }

        return self::read(static fn () => HostUpstreamBinding::resourceCall(
            HostUpstreamBinding::apply($host), '/host/header', ['host_id' => $upstreamHostId], $timeout, 'GET'
        ));
    }

    public static function whmcsOs(int $hostId): array
    {
        try {
            $response = whmcsCurlPost($hostId, 'os');
        } catch (Throwable $error) {
            report($error);

            return [];
        }

        return array_filter(self::arraySection($response['os'] ?? null), static fn (mixed $item): bool =>
            is_array($item) && (is_int($item['id'] ?? null) || is_string($item['id'] ?? null))
            && is_string($item['name'] ?? null) && is_string($item['group_name'] ?? ''));
    }

    public static function read(callable $fetch): array
    {
        try {
            $response = $fetch();
        } catch (Throwable $error) {
            report($error);

            return [];
        }

        if (!is_array($response) || !in_array($response['status'] ?? null, [200, '200'], true)
            || !is_array($response['data'] ?? null)) {
            return [];
        }

        $data = $response['data'];
        foreach (['host_data', 'dcim', 'dcimcloud', 'module_button', 'module_client_area', 'module_chart'] as $section) {
            $data[$section] = self::arraySection($data[$section] ?? null);
        }
        $mainArea = $data['module_client_main_area'] ?? [];
        $data['module_client_main_area'] = is_string($mainArea) ? ($mainArea ?: []) : self::arraySection($mainArea);

        return $data;
    }

    public static function moduleSections(array $data, bool $hideSecurityGroups = false, array $host = []): array
    {
        $buttons = $data['module_button'] ?? [];
        $clientArea = $data['module_client_area'] ?? [];
        if ($hideSecurityGroups) {
            $clientArea = array_values(array_filter($clientArea, static fn (mixed $item): bool =>
                is_array($item) && ($item['key'] ?? null) !== 'security_groups'));
        }
        $nat = $data['dcimcloud'] ?? [];

        return (ProxyCloud::supports($host) ? ['local_security_groups' => true] : []) + [
            'module_button' => [
                'control' => self::arraySection($buttons['control'] ?? null),
                'console' => self::arraySection($buttons['console'] ?? null),
            ],
            'module_client_area' => $clientArea,
            'module_chart' => $data['module_chart'] ?? [],
            'module_client_main_area' => $data['module_client_main_area'] ?? [],
            'dcimcloud' => [
                'nat_acl' => is_string($nat['nat_acl'] ?? null) ? $nat['nat_acl'] : '',
                'nat_web' => is_string($nat['nat_web'] ?? null) ? $nat['nat_web'] : '',
            ],
            'module_power_status' => (bool) ($data['module_power_status'] ?? false),
            'reinstall_random_port' => (bool) ($data['reinstall_random_port'] ?? false),
            'reinstall_format_data_disk' => (bool) ($data['reinstall_format_data_disk'] ?? false),
        ];
    }

    public static function usage(array $host): array
    {
        $usage = [];
        if (is_numeric($host['bwlimit'] ?? null)) {
            $usage['bwlimit'] = (int) $host['bwlimit'];
        }
        if (is_numeric($host['bwusage'] ?? null)) {
            $usage['bwusage'] = (float) $host['bwusage'];
        }

        return $usage;
    }

    public static function flowPackets(mixed $rows, array $host): array
    {
        $packets = array_filter(self::arraySection($rows), 'is_array');
        if ($host['upstream_price_type'] === 'percent') {
            foreach ($packets as &$packet) {
                if (is_numeric($packet['price'] ?? null)) {
                    $packet['price'] = round($packet['price'] * $host['upstream_price_value'] / 100, 2);
                }
            }
        }

        return $packets;
    }

    public static function backfill(int $hostId, int $uid, int $upstreamHostId, array $details): array
    {
        if (!is_string($details['dedicatedip'] ?? null) || trim($details['dedicatedip']) === ''
            || !is_string($details['password'] ?? null)) {
            return [];
        }

        $assignedIps = self::arraySection($details['assignedips'] ?? null);
        $update = [
            'dedicatedip' => $details['dedicatedip'],
            'assignedips' => implode(',', array_filter($assignedIps, 'is_string')),
            'password' => cmf_encrypt($details['password']),
        ];
        foreach (['domain', 'username', 'os'] as $field) {
            if (is_string($details[$field] ?? null)) {
                $update[$field] = $details[$field];
            }
        }
        if (is_numeric($details['port'] ?? null)) {
            $update['port'] = (int) $details['port'];
        }

        $updated = ThinkDbBridge::name('host')->where('id', $hostId)->where('uid', $uid)
            ->where('dcimid', $upstreamHostId)
            ->where(static fn ($query) => $query->where('dedicatedip', '')->whereOr('dedicatedip', null))
            ->update($update);
        if ($updated !== 1) {
            $update = ThinkDbBridge::name('host')->where('id', $hostId)->where('uid', $uid)
                ->field('dedicatedip,assignedips,domain,username,password,port,os')->find();
            if ($update === null) {
                return [];
            }
        }

        $assignedIps = (string) ($update['assignedips'] ?? '');
        $update['assignedips'] = $assignedIps !== '' ? explode(',', $assignedIps) : [];
        $update['password'] = cmf_decrypt((string) $update['password']);
        $update['ip_num'] = count($update['assignedips']);

        return $update;
    }

    public static function arraySection(mixed $section): array
    {
        return is_array($section) ? $section : [];
    }
}
