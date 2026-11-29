<?php

namespace App\Services\Logic;

use App\Support\SiteDataCache;
use App\Support\ThinkDbBridge;
use App\Support\ThinkQueryBuilder;
use Illuminate\Support\Facades\Schema;

final class HostUpstreamBinding
{
    public const FIELDS = [
        'api_type' => 'binding_api_type',
        'zjmf_api_id' => 'binding_zjmf_api_id',
        'upstream_pid' => 'binding_upstream_pid',
        'upper_reaches_id' => 'binding_upper_reaches_id',
        'server_group' => 'binding_server_group',
        'resource_pid' => 'binding_resource_pid',
        'upstream_version' => 'binding_upstream_version',
        'type' => 'binding_product_type',
        'server_type' => 'binding_server_type',
        'config_option1' => 'binding_config_option1',
    ];

    public static function driver(mixed $type): string
    {
        return self::hasSnapshot($type) ? (string) $type : ProductEditSupplier::NORMAL;
    }

    public static function snapshot(array $product): array
    {
        $columns = self::columns('host');
        if (!isset($columns['binding_api_type'])) {
            return [];
        }

        return array_intersect_key(self::storageValues($product), $columns);
    }

    private static function storageValues(array $product): array
    {
        $binding = self::productValues($product);
        $storage = [];
        foreach (self::FIELDS as $field => $column) {
            $storage[$column] = $binding[$field];
        }

        return $storage;
    }

    public static function forHost(int $id): ?array
    {
        $host = ThinkDbBridge::name('host')->where('id', $id)->find();

        return $host === null ? null : self::apply($host);
    }

    public static function identity(array $binding): array
    {
        return ['serverid' => (int) ($binding['serverid'] ?? 0), 'dcimid' => (int) ($binding['dcimid'] ?? 0)]
            + self::productValues($binding);
    }

    public static function apply(array $host, ?array $product = null): array
    {
        if (!array_key_exists('binding_api_type', $host)) {
            $id = (int) ($host['id'] ?? $host['hostid'] ?? $host['host_id'] ?? 0);
            $row = $id > 0 ? ThinkDbBridge::name('host')->where('id', $id)->find() : null;
            $host += $row === null ? [] : array_intersect_key($row, array_flip(self::FIELDS));
            if ($row !== null) {
                $host['productid'] ??= $row['productid'];
            }
        }

        if (self::hasSnapshot($host['binding_api_type'] ?? null)) {
            $fields = [];
            foreach (self::FIELDS as $field => $column) {
                $fields[$field] = $host[$column] ?? $host[$field] ?? $product[$field] ?? null;
            }
        } else {
            $productId = (int) ($host['productid'] ?? 0);
            $product ??= $productId > 0 ? ThinkDbBridge::name('products')->where('id', $productId)->find() : null;
            $fields = ($product ?? []) + $host;
        }

        return array_replace(array_diff_key($host, array_flip(self::FIELDS)), self::productValues($fields));
    }

    public static function project(ThinkQueryBuilder $query, string $hostAlias, string $productAlias, array $fields): ThinkQueryBuilder
    {
        $hostColumns = self::columns('host');
        $productColumns = self::columns('products');
        foreach ($fields as $alias => $field) {
            $alias = is_int($alias) ? $field : $alias;
            $query->fieldRaw(self::expression($hostAlias, $productAlias, $field, $hostColumns, $productColumns)." AS `{$alias}`");
        }

        return $query;
    }

    public static function where(ThinkQueryBuilder $query, string $hostAlias, string $productAlias, string $field, string|array $values): ThinkQueryBuilder
    {
        $values = (array) $values;
        if ($values === []) {
            return $query->whereRaw('1 = 0');
        }
        $hostColumns = self::columns('host');
        $productColumns = self::columns('products');
        $expression = self::expression($hostAlias, $productAlias, $field, $hostColumns, $productColumns);
        $parameters = implode(', ', array_fill(0, count($values), '?'));

        return $query->whereRaw("{$expression} IN ({$parameters})", $values);
    }

    public static function localServerId(array $product): int
    {
        $group = (int) ($product['server_group'] ?? 0);

        return self::driver($product['api_type'] ?? null) === ProductEditSupplier::NORMAL && $group > 0
            ? (int) (getServesId($group)['id'] ?? 0)
            : 0;
    }

    public static function resourceCall(array $host, string $path, array $data = [], int $timeout = 30, string $method = 'POST'): array
    {
        if (!function_exists('resourceCurl') || !self::resourceMatchesProduct($host)) {
            return ['status' => 400, 'msg' => '实例的资源池绑定不可用'];
        }

        $result = resourceCurl($host['productid'], $path, $data, $timeout, $method);

        return is_array($result) && isset($result['status'])
            ? $result + ['msg' => '']
            : ['status' => 400, 'msg' => '资源池响应无效'];
    }

    public static function resourceMatchesProduct(array $host): bool
    {
        $product = ThinkDbBridge::name('products')->where('id', (int) ($host['productid'] ?? 0))->find();
        if ($product === null) {
            return false;
        }

        // The optional legacy adapter accepts only a local product ID and resolves its current binding internally.
        $routingFields = array_flip(['api_type', 'zjmf_api_id', 'resource_pid', 'upstream_pid', 'server_group']);

        return array_intersect_key(self::productValues($host), $routingFields)
            === array_intersect_key(self::productValues($product), $routingFields);
    }

    private static function hasSnapshot(mixed $type): bool
    {
        return !in_array($type, [null, '', 0, '0'], true);
    }

    private static function columns(string $table): array
    {
        return app(SiteDataCache::class)->remember(
            'host_binding_columns:'.$table,
            static fn (): array => array_flip(Schema::getColumnListing($table)),
        );
    }

    private static function expression(string $hostAlias, string $productAlias, string $field, array $hostColumns, array $productColumns): string
    {
        $column = self::FIELDS[$field];
        $fallback = isset($productColumns[$field]) ? "`{$productAlias}`.`{$field}`" : 'NULL';
        if ($field === 'api_type') {
            $fallback = "CASE WHEN {$fallback} IS NULL OR {$fallback} IN ('', '0') THEN 'normal' ELSE {$fallback} END";
        }
        if (!isset($hostColumns['binding_api_type'], $hostColumns[$column])) {
            return $fallback;
        }
        $driver = "`{$hostAlias}`.`binding_api_type`";

        return "CASE WHEN {$driver} IS NOT NULL AND {$driver} NOT IN ('', '0')"
            ." THEN `{$hostAlias}`.`{$column}` ELSE {$fallback} END";
    }

    private static function productValues(array $product): array
    {
        return [
            'api_type' => self::driver($product['api_type'] ?? null),
            'zjmf_api_id' => (int) ($product['zjmf_api_id'] ?? 0),
            'upstream_pid' => (int) ($product['upstream_pid'] ?? 0),
            'upper_reaches_id' => (int) ($product['upper_reaches_id'] ?? 0),
            'server_group' => (int) ($product['server_group'] ?? 0),
            'resource_pid' => (int) ($product['resource_pid'] ?? 0),
            'upstream_version' => (int) ($product['upstream_version'] ?? 0),
            'type' => (string) ($product['type'] ?? ''),
            'server_type' => (string) ($product['server_type'] ?? ''),
            'config_option1' => (string) ($product['config_option1'] ?? ''),
        ];
    }
}
