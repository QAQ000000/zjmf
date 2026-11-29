<?php

namespace App\Services\Logic;

final class DcimCloudCharts
{
    private const STATISTICS = [
        'cpu' => [
            'title' => 'CPU使用量', 'remote_type' => 'kvm_info', 'style' => 'area',
            'labels' => ['CPU使用率'], 'units' => ['%'], 'columns' => [1], 'scale_columns' => [],
        ],
        'disk' => [
            'title' => '硬盘IO', 'remote_type' => 'disk_io', 'style' => 'line',
            'labels' => ['读取速度', '写入速度'], 'units' => ['B/s', 'KB/s', 'MB/s', 'GB/s', 'TB/s'], 'columns' => [1, 2], 'scale_columns' => [1, 2],
        ],
        'memory' => [
            'title' => '内存用量', 'remote_type' => 'kvm_info', 'style' => 'bar',
            'labels' => ['总量', '已用'], 'units' => ['B', 'KB', 'MB', 'GB', 'TB'], 'columns' => [2, 3], 'scale_columns' => [2],
        ],
        'flow' => [
            'title' => '网卡', 'remote_type' => 'net_adapter', 'style' => 'line',
            'labels' => ['进', '出'], 'units' => ['bps', 'Kbps', 'Mbps', 'Gbps', 'Tbps'], 'columns' => [1, 2], 'scale_columns' => [1, 2],
        ],
    ];

    public static function charts(): array
    {
        $charts = [];
        foreach (self::STATISTICS as $type => $chart) {
            $charts[] = ['title' => $chart['title'], 'type' => $type];
        }

        return $charts;
    }

    public static function supports(mixed $type): bool
    {
        return is_string($type) && isset(self::STATISTICS[$type]);
    }

    public static function query(array $request, array $cloud): array
    {
        $type = $request['type'];
        $query = [
            'node_id' => $cloud['node_id'], 'kvm' => $cloud['kvmid'], 'type' => self::STATISTICS[$type]['remote_type'],
            'st' => $request['start'] ?? null, 'et' => $request['end'] ?? null,
        ];
        if ($type === 'disk') {
            $query['dev_name'] = ($request['select'] ?? '') ?: 'vda';
        } elseif ($type === 'flow') {
            $query['kvm_ifname'] = $cloud['kvmid'].'.0';
        }

        return $query;
    }

    public static function project(string $type, array $rows): array
    {
        $chart = self::STATISTICS[$type];
        $columns = $chart['columns'];
        $units = $chart['units'];
        $samples = [];
        $max = 0;
        foreach ($rows as $row) {
            $timestamp = is_array($row) && is_string($row[0] ?? null) ? strtotime($row[0]) : false;
            if ($timestamp === false) {
                continue;
            }
            foreach ($columns as $column) {
                if (!is_numeric($row[$column] ?? null) || !is_finite((float) $row[$column])) {
                    continue 2;
                }
            }
            foreach ($chart['scale_columns'] as $column) {
                $max = max($max, (float) $row[$column]);
            }
            $samples[] = ['date' => date('Y-m-d H:i:s', $timestamp), 'row' => $row];
        }

        $scale = 0;
        while ($scale < count($units) - 1 && $max >= 1024) {
            $scale++;
            $max /= 1024;
        }
        $unit = $units[$scale];
        $divisor = 1024 ** $scale;
        $series = array_fill(0, count($columns), []);
        foreach ($samples as $sample) {
            foreach ($columns as $index => $column) {
                $series[$index][] = ['time' => $sample['date'], 'value' => round($sample['row'][$column] / $divisor, 2)];
            }
        }

        return [
            'unit' => $unit,
            'chart_type' => $chart['style'],
            'label' => array_map(static fn (string $label): string => $label.'('.$unit.')', $chart['labels']),
            'list' => $series,
        ];
    }
}
