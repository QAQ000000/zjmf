<?php

namespace App\Support;

final class LogListSort
{
    /**
     * Numeric keys allow a column unchanged; string keys map a public name to a qualified column.
     *
     * @return array{?string, ?string}
     */
    public static function resolve(
        array $params, array $allowedFields, ?string $defaultField = 'id', ?string $defaultDirection = 'desc'
    ): array {
        $fields = [];
        foreach ($allowedFields as $name => $column) {
            $fields[is_int($name) ? $column : $name] = $column;
        }

        $field = is_string($params['orderby'] ?? null) ? trim($params['orderby']) : '';
        $direction = is_string($params['sorting'] ?? null) ? strtolower(trim($params['sorting'])) : '';

        return [
            $fields[$field] ?? $defaultField,
            in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection,
        ];
    }

    /** @return array{string, string} */
    public static function resolveOpenApi(array $params, array $columns, array $aliases = []): array
    {
        foreach ($columns as $column) {
            $aliases[$column] = $column;
            $aliases[substr($column, strpos($column, '.') + 1)] = $column;
        }

        return self::resolve([
            'orderby' => $params['order'] ?? null,
            'sorting' => $params['sort'] ?? null,
        ], $aliases, 'a.id');
    }

    /** @return array{string, string}|null */
    public static function resolveAdminList(array $params, array $allowedFields, string $defaultField, string $defaultDirection): ?array
    {
        $field = $params['order'] ?? $defaultField;
        $direction = $params['order_method'] ?? $defaultDirection;
        [$field, $direction] = self::resolve([
            'orderby' => $field === '' ? $defaultField : (is_string($field) ? strtolower($field) : $field),
            'sorting' => $direction === '' ? $defaultDirection : $direction,
        ], $allowedFields, null, null);

        return $field === null || $direction === null ? null : [$field, $direction];
    }
}
