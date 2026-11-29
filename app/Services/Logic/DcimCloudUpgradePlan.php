<?php

namespace App\Services\Logic;

final class DcimCloudUpgradePlan
{
    /**
     * The step names, payload field order and tuple shape also identify in-flight E2 operations.
     * A zero store on create_disk asks the caller to fetch the default store before saving the plan.
     *
     * @return array{steps: array<string, array{?string, array, string}>, power: ?string}
     */
    public static function build(string $path, array $config, array $enabled, array $old, array $detail, array $options): array
    {
        [$configuration, $bandwidth, $requiresOff] = self::configuration($config, $enabled, $old, $detail, $options['memory'] ?? []);
        $steps = [];
        if ($configuration) {
            $steps['configuration'] = [$path, $configuration, 'PUT'];
        }
        if ($bandwidth) {
            $steps['bandwidth'] = [$path.'/bw', $configuration, 'PUT'];
        }

        if (self::hasAddressChange('ip_num', $enabled, $old, $detail)) {
            if (!is_string($detail['network_type'] ?? null) || $detail['network_type'] === '') {
                throw DcimUpgradeException::rejected('无法确认云主机网络类型');
            }
            $requiresOff = $requiresOff || $detail['network_type'] === 'normal';
            $steps['ipv4'] = [$path.'/ip', ['num' => $config['ip_num'], 'ip_group' => $config['ip_group'] ?? null], 'PUT'];
        }

        [$diskSteps, $ioSteps, $diskRequiresOff] = self::diskChanges($path, $config, $enabled, $old, $detail, $options['data_disk_size'] ?? []);
        $steps += $diskSteps;
        $requiresOff = $requiresOff || $diskRequiresOff;

        if (self::hasAddressChange('ipv6_num', $enabled, $old, $detail)) {
            $requiresOff = true;
            $steps['ipv6'] = [$path.'/ipv6', ['num' => $config['ipv6_num']], 'PUT'];
        }
        $steps += $ioSteps;

        $power = $requiresOff ? ($detail['status'] ?? '') : null;
        if ($requiresOff && !in_array($power, ['off', 'on', 'wait_reboot', 'paused'], true)
            && !($power === 'task' && ($detail['task'] ?? null) === 'off')) {
            throw DcimUpgradeException::rejected('无法确认云主机当前电源状态');
        }

        return ['steps' => $steps, 'power' => $power];
    }

    private static function configuration(array $config, array $enabled, array $old, array $detail, array $memoryOption): array
    {
        $configuration = [];
        $requiresOff = false;
        if (isset($enabled['cpu']) && $enabled['cpu'] != ($detail['cpu'] ?? null)) {
            $requiresOff = true;
            $configuration['cpu'] = $config['cpu'];
        }
        if (isset($enabled['memory'])) {
            $memory = DcimCloudConfiguration::memory($memoryOption, $config['memory']);
            if ($memory / 1024 != ($detail['memory'] ?? null) || $enabled['memory'] != ($old['memory'] ?? null)) {
                $requiresOff = true;
                $configuration['memory'] = $memory;
            }
        }

        $bandwidth = [];
        if (isset($enabled['bw'])) {
            $bandwidth = ['in_bw' => (int) ($config['in_bw'] ?? $config['bw']), 'out_bw' => (int) $config['bw']];
        }
        if (isset($enabled['in_bw'])) {
            $bandwidth['in_bw'] = (int) $config['in_bw'];
        }
        $configuration += $bandwidth;
        foreach (['flow_limit' => 'traffic_quota', 'backup_num' => 'backup_num', 'snap_num' => 'snap_num'] as $option => $field) {
            if (isset($enabled[$option])) {
                $configuration[$field] = $config[$option];
            }
        }

        return [$configuration, $bandwidth !== [], $requiresOff];
    }

    private static function hasAddressChange(string $key, array $enabled, array $old, array $detail): bool
    {
        return isset($enabled[$key]) && ($enabled[$key] != ($old[$key] ?? null) || $enabled[$key] != ($detail[$key] ?? null));
    }

    /** @return array{array, array, bool} Ordered disk allocation steps, I/O steps and whether shutdown is required. */
    private static function diskChanges(string $path, array $config, array $enabled, array $old, array $detail, array $sizeOption): array
    {
        $sizeChanged = isset($enabled['data_disk_size']) && $enabled['data_disk_size'] != ($old['data_disk_size'] ?? null);
        $ioChanges = [];
        foreach (['system', 'data'] as $type) {
            $field = $type.'_disk_io_limit';
            if (isset($enabled[$field]) && $enabled[$field] != ($old[$field] ?? null) && !empty($config[$field])) {
                $ioChanges[$type] = DcimCloudConfiguration::diskIo($config[$field]);
            }
        }

        $disks = $sizeChanged || $ioChanges ? self::disks($detail) : [];
        $dataDisks = array_filter($disks, static fn (array $disk): bool => $disk['type'] === 'data');
        $diskSteps = [];
        if ($sizeChanged) {
            $size = (int) explode(',', (string) $enabled['data_disk_size'], 2)[0];
            if ($size <= 0) {
                throw DcimUpgradeException::rejected('数据盘容量无效');
            }
            if ($dataDisks) {
                $disk = reset($dataDisks);
                $diskSteps['resize_disk'] = ['/disks/'.$disk['id'], ['size' => $size], 'PUT'];
            } else {
                $store = DcimCloudConfiguration::diskOption($sizeOption)['store'] ?? 0;
                foreach ($disks as $disk) {
                    if ($store <= 0 && $disk['type'] === 'system') {
                        $store = (int) ($disk['store_id'] ?? 0);
                    }
                }
                $diskSteps['create_disk'] = [$path.'/disks', ['size' => $size, 'store' => max(0, $store), 'driver' => 'virtio'], 'POST'];
            }
        }

        return [$diskSteps, self::diskIoSteps($disks, $ioChanges, isset($diskSteps['create_disk'])), $ioChanges !== [] || isset($diskSteps['resize_disk'])];
    }

    private static function diskIoSteps(array $disks, array $ioChanges, bool $addingDisk): array
    {
        $steps = [];
        foreach ($ioChanges as $type => $limits) {
            $matching = array_filter($disks, static fn (array $disk): bool => $disk['type'] === $type);
            foreach ($matching as $disk) {
                $steps['disk_io_'.$disk['id']] = ['/disks/'.$disk['id'], $limits, 'PUT'];
                if ($type === 'system') {
                    break;
                }
            }
            if ($type === 'data' && $addingDisk) {
                $steps['new_disk_io'] = [null, $limits, 'PUT'];
            } elseif (!$matching) {
                throw DcimUpgradeException::rejected('未找到可设置 I/O 的云主机磁盘');
            }
        }

        return $steps;
    }

    public static function disks(array $detail): array
    {
        if (!is_array($detail['disk'] ?? null)) {
            throw DcimUpgradeException::pendingSync('云主机磁盘详情无效，等待同步');
        }
        foreach ($detail['disk'] as $disk) {
            if (!is_array($disk) || !is_string($disk['type'] ?? null) || DcimCreationAllocation::remoteId($disk['id'] ?? null) === 0) {
                throw DcimUpgradeException::pendingSync('云主机磁盘详情无效，等待同步');
            }
        }

        return $detail['disk'];
    }
}
