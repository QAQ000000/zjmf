<?php

namespace App\Services\Logic;

use InvalidArgumentException;

final class PhysicalDcimPayload
{
    private const NO_CHANGE = 'NO_CHANGE';

    public static function rentalCreation(int|string $hostId, array $params, string $userPrefix, mixed $token, ?int $customIpId): array
    {
        $config = $params['configoptions'] ?? [];
        $payload = [
            'hostid' => $hostId,
            'server_group' => $config['server_group'] ?? 0,
            'os' => ($config['os'] ?? '') ?: ($params['dcim_os'] ?? ''),
            'user_id' => $userPrefix.$params['uid'],
            'remote_user_id' => $params['uid'],
            'token' => $token,
        ];
        if ($customIpId !== null) {
            $payload['ip_customid'] = $customIpId;
        }

        $payload['ip_num'] = self::rentalIpQuantity($config);
        if ($payload['ip_num'] === false) {
            throw new InvalidArgumentException('IP数量格式有误');
        }

        // The create endpoint expects the first component as inbound bandwidth.
        $bandwidth = $config['bw'] ?? '';
        [$payload['in_bw'], $payload['out_bw']] = match (true) {
            $bandwidth === self::NO_CHANGE, is_numeric($bandwidth) && $bandwidth >= 0 => [$bandwidth, $bandwidth],
            is_string($bandwidth) && str_contains($bandwidth, ',') => explode(',', $bandwidth),
            default => ['', ''],
        };
        $payload['limit_traffic'] = $config['bwt'] ?? '';

        foreach ([
            'server_group' => '请选择服务器分组！',
            'ip_num' => '请选择IP数量',
            'in_bw' => '请选择带宽',
            'out_bw' => '请选择带宽',
            'os' => '请选择操作系统',
        ] as $key => $error) {
            if (empty($payload[$key])) {
                throw new InvalidArgumentException($error);
            }
        }

        $port = ($params['customfields']['port'] ?? '') ?: ($params['customfields']['端口'] ?? '');
        if (is_numeric($port)) {
            $payload['port'] = $port;
        }

        return $payload;
    }

    public static function bmsCreation(array $params, string $password): array
    {
        $config = $params['configoptions'] ?? [];
        $payload = [
            'name' => $params['domain'],
            'type' => 2,
            'size' => ($config['system_disk_size'] ?? 0) ?: 50,
            'name3' => ($params['user_info']['email'] ?? '') ?: ($params['user_info']['phonenumber'] ?? ''),
            'group_id' => (int) ($config['group_id'] ?? 0),
        ];
        if (isset($config['node'])) {
            $payload['lc_id'] = (int) $config['node'];
        }
        $payload['os_id'] = (int) ($config['os'] ?? 0);
        $payload['password'] = $password;
        $payload['ip_num'] = (int) ($config['ip_num'] ?? 0);
        $payload['ip_group_id'] = $config['ip_group'] ?? null;
        if (($config['data_disk_size'] ?? 0) > 0) {
            $payload['data_size'] = (int) $config['data_disk_size'];
        }
        if (($config['ceph_id'] ?? 0) > 0) {
            $payload['ceph_id'] = (int) $config['ceph_id'];
        }
        $payload['backup_num'] = $config['backup_num'] ?? 2;
        $payload['snap_num'] = $config['snap_num'] ?? 2;

        return $payload;
    }

    public static function rentalUpgradeBandwidth(mixed $bandwidth, int $remoteId): array
    {
        if ($bandwidth === self::NO_CHANGE) {
            return [];
        }

        // The update endpoints interpret the same components in the opposite order.
        [$outbound, $inbound] = is_string($bandwidth) && str_contains($bandwidth, ',')
            ? explode(',', $bandwidth) : [$bandwidth, $bandwidth];
        if (!is_numeric($inbound) || !is_numeric($outbound) || $inbound < 0 || $outbound < 0) {
            throw DcimUpgradeException::rejected('带宽配置无效');
        }

        return [
            'inBwSetting' => ['num' => $inbound, 'server_id' => $remoteId],
            'outBwSetting' => ['num' => $outbound, 'server_id' => $remoteId],
        ];
    }

    public static function rentalUpgradeIp(array $config, int $remoteId): array
    {
        $quantity = self::rentalIpQuantity($config);
        if ($quantity === false) {
            throw DcimUpgradeException::rejected('IP 数量配置无效');
        }

        return ['ip_num' => $quantity, 'id' => $remoteId];
    }

    public static function bmsUpgrade(array $config, array $enabled): array
    {
        $payload = ['limits' => array_intersect_key($config, $enabled, array_flip(['snap_num', 'backup_num']))];
        if (isset($enabled['ip_num'])) {
            $payload['ip'] = ['num' => $config['ip_num']];
        }
        if (isset($enabled['data_disk_size'])) {
            $payload['data_disk_size'] = $config['data_disk_size'];
        }

        return $payload;
    }

    public static function bmsUpgradeDisk(string $path, mixed $disks, mixed $size): array
    {
        if (!is_array($disks)) {
            throw DcimUpgradeException::pendingSync('等待同步上游磁盘详情');
        }
        $store = 0;
        foreach ($disks as $disk) {
            if (!is_array($disk)) {
                throw DcimUpgradeException::pendingSync('上游磁盘详情无效');
            }
            if (in_array($disk['type'] ?? null, [0, '0'], true)) {
                $store = filter_var($disk['ceph_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                continue;
            }
            if (in_array($disk['type'] ?? null, [1, '1'], true)) {
                $diskId = filter_var($disk['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($diskId === false) {
                    throw DcimUpgradeException::pendingSync('上游数据盘标识无效');
                }

                return ['path' => '/bms/disk/'.$diskId, 'data' => ['size' => $size], 'method' => 'PUT'];
            }
        }
        if ($store <= 0) {
            throw DcimUpgradeException::pendingSync('上游未返回可用磁盘存储');
        }

        return ['path' => $path.'/disk', 'data' => ['size' => $size, 'ceph_id' => $store], 'method' => 'POST'];
    }

    public static function rentalCreationDetails(array $data, bool $customIps, mixed $configuredTrafficLimit): ?array
    {
        $address = $data['zhuip'] ?? '';
        $remoteIps = $data['ips'] ?? '';
        $username = $data['username'] ?? $data['osusername'] ?? null;
        $password = $data['password'] ?? $data['ospassword'] ?? null;
        if (!is_string($address) || !is_string($remoteIps) || !is_string($username) || !is_string($password)) {
            return null;
        }

        $ips = explode("\r\n", str_replace(',', '，', $remoteIps));
        if (!$customIps) {
            $ips = array_filter($ips, static fn (string $ip): bool => $ip !== '' && $ip !== $address);
        }
        $limit = (int) ($data['limit_traffic'] ?? $configuredTrafficLimit);
        if (is_numeric($data['decimal'] ?? null) && $data['decimal'] > 0) {
            $limit = (int) ($limit / $data['decimal']);
        }

        return [
            'dedicatedip' => $address, 'assignedips' => implode(',', $ips), 'username' => $username,
            'password' => $password, 'port' => (int) ($data['port'] ?? 0), 'dcim_area' => (int) ($data['house'] ?? 0),
            'bwlimit' => $limit, 'bwusage' => 0,
        ];
    }

    public static function bmsCreationDetails(array $detail): ?array
    {
        $credentials = self::bmsCredentials($detail);
        $address = $detail['ip'] ?? '';
        $floating = $detail['float_ip'] ?? [];
        if ($credentials === null || !is_string($address) || !is_array($floating)) {
            return null;
        }

        return $credentials + [
            'dedicatedip' => $address,
            'assignedips' => implode(',', array_filter(array_column($floating, 'ipaddress'), 'is_string')),
        ];
    }

    public static function bmsUpgradeDetails(array $detail): array
    {
        $update = self::bmsCredentials($detail);
        if ($update === null) {
            throw DcimUpgradeException::pendingSync('等待同步上游实例详情');
        }
        if (isset($detail['ip'])) {
            if (!is_string($detail['ip'])) {
                throw DcimUpgradeException::pendingSync('上游主 IP 数据无效');
            }
            $update['dedicatedip'] = $detail['ip'];
        }
        if (isset($detail['float_ip'])) {
            if (!is_array($detail['float_ip'])) {
                throw DcimUpgradeException::pendingSync('上游浮动 IP 数据无效');
            }
            $assigned = [];
            foreach ($detail['float_ip'] as $row) {
                if (!is_array($row) || !is_string($row['ipaddress'] ?? null)) {
                    throw DcimUpgradeException::pendingSync('上游浮动 IP 数据无效');
                }
                $assigned[] = $row['ipaddress'];
            }
            $update['assignedips'] = implode(',', $assigned);
        }

        return $update;
    }

    public static function rentalUpgradeTrafficDetails(array $response, string $period): array
    {
        $metric = $response['type'] ?? null;
        $periods = $response['data'] ?? null;
        $data = is_array($periods) && is_array($periods[$period] ?? null) ? $periods[$period] : [];
        $limit = $response['limit'] ?? null;
        $temporary = $response['temp_traffic'] ?? 0;
        $used = is_string($metric) ? ($data[$metric] ?? null) : null;
        $percent = $data['used_percent'] ?? null;
        $used = is_scalar($used) ? str_replace('GB', '', (string) $used) : null;
        $percent = is_scalar($percent) ? str_replace('%', '', (string) $percent) : null;
        if (($response['status'] ?? null) !== 'success' || !is_numeric($limit) || !is_numeric($temporary)
            || !is_numeric($used) || !is_numeric($percent)) {
            throw DcimUpgradeException::pendingSync('等待同步上游流量用量');
        }

        return [
            'fields' => ['bwlimit' => $limit == 0 ? 0 : (int) ($limit + $temporary), 'bwusage' => round((float) $used, 2)],
            'used_percent' => (float) $percent,
        ];
    }

    public static function rentalUpgradeIpDetails(array $response, bool $custom): array
    {
        $rows = $response['data'] ?? null;
        if (($response['status'] ?? null) !== 'success' || !is_array($rows)) {
            throw DcimUpgradeException::pendingSync('等待同步上游 IP');
        }

        $assigned = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['ipaddress'] ?? null)) {
                throw DcimUpgradeException::pendingSync('上游 IP 数据无效');
            }
            $remark = $row['custom_field_value'] ?? '';
            $assigned[] = $row['ipaddress'].($custom && is_scalar($remark) && !empty($remark)
                ? '('.str_replace(',', '，', (string) $remark).')' : '');
        }
        $main = $rows === [] ? '' : reset($rows)['ipaddress'];

        return ['dedicatedip' => $main, 'assignedips' => implode(',', $custom ? $assigned : array_slice($assigned, 1))];
    }

    private static function rentalIpQuantity(array $config): array|int|float|string|false
    {
        $quantity = $config['ip_num'] ?? '';
        if (is_numeric($quantity)) {
            return empty($config['ip_group']) ? $quantity : [$config['ip_group'] => $quantity];
        }
        if ($quantity === self::NO_CHANGE) {
            return $quantity;
        }

        return is_string($quantity) ? format_dcim_ipnum($quantity) : false;
    }

    private static function bmsCredentials(array $detail): ?array
    {
        foreach (['name', 'username', 'password'] as $key) {
            if (!is_string($detail[$key] ?? null)) {
                return null;
            }
        }

        return ['domain' => $detail['name'], 'username' => $detail['username'], 'password' => $detail['password']];
    }
}
