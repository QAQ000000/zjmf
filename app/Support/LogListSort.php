<?php

namespace App\Support;

final class LogListSort
{
    /**
     * Numeric keys allow a column unchanged; string keys map a public name to a qualified column.
     *
     * @return array{string, string}
     */
    public static function resolve(array $params, array $allowedFields, string $defaultField = 'id'): array
    {
        $fields = [];
        foreach ($allowedFields as $name => $column) {
            $fields[is_int($name) ? $column : $name] = $column;
        }

        $field = is_string($params['orderby'] ?? null) ? trim($params['orderby']) : '';
        $direction = is_string($params['sorting'] ?? null) ? strtolower(trim($params['sorting'])) : '';

        return [
            $fields[$field] ?? $defaultField,
            in_array($direction, ['asc', 'desc'], true) ? $direction : 'desc',
        ];
    }
}
