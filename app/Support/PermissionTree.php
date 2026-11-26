<?php

namespace App\Support;

/** Display containers keep legacy clients from mounting every unnamed root. */
class PermissionTree
{
    public static function forDisplay(array $tree): array
    {
        $roots = [];
        $unnamed = [];
        foreach ($tree as $node) {
            if (trim((string) ($node['title'] ?? '')) === '' && empty($node['sublevel'])) {
                $unnamed[] = self::withLabels($node);
            } else {
                $roots[] = self::withLabels($node);
            }
        }
        if ($unnamed === []) {
            return $roots;
        }

        $batches = [];
        $count = count($unnamed);
        for ($offset = 0; $offset < $count; $offset += 100) {
            $batches[] = [
                'id' => 'zjmf-permission-group:'.$offset,
                'title' => '接口权限（'.($offset + 1).'–'.min($offset + 100, $count).'）',
                'sublevel' => array_slice($unnamed, $offset, 100),
            ];
        }
        $roots[] = [
            'id' => 'zjmf-permission-group:root',
            'title' => '其他接口权限',
            'sublevel' => $batches,
        ];

        return $roots;
    }

    private static function withLabels(array $node): array
    {
        if (trim((string) ($node['title'] ?? '')) === '') {
            $name = trim((string) ($node['name'] ?? ''));
            $prefix = 'app\\admin\\controller\\';
            if (str_starts_with(strtolower($name), $prefix)) {
                $name = substr($name, strlen($prefix));
            }
            $node['title'] = $name !== '' ? $name : '权限 '.$node['id'];
        }
        if (isset($node['sublevel'])) {
            $node['sublevel'] = array_map(self::withLabels(...), $node['sublevel']);
        }

        return $node;
    }
}
