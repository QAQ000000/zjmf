<?php

namespace App\Services\AgentIntegration\Business;

final class ToolDefinition
{
    public static function make(
        string|array $permissionSuffix,
        string $label,
        string $description,
        array $properties,
        array $required = [],
        ?string $resourceKey = null,
        bool $write = false,
        array $permissionBy = [],
    ): array {
        $permissions = array_map(self::rule(...), (array) $permissionSuffix);
        if ($write) {
            $properties['idempotency_key'] = self::idempotencyKey();
            $required[] = 'idempotency_key';
        }
        if ($permissionBy !== []) {
            $permissionBy['cases'] = array_map(self::rule(...), $permissionBy['cases']);
        }

        return [
            'permission' => is_string($permissionSuffix) ? $permissions[0] : $permissions,
            'permission_by' => $permissionBy,
            'label' => $label,
            'description' => $description,
            'schema' => self::object($properties, $required),
            'resource_key' => $resourceKey,
            'write' => $write,
        ];
    }

    public static function object(array $properties, array $required = []): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false];
    }

    public static function pagination(): array
    {
        return [
            'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000000, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
        ];
    }

    public static function id(): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'maximum' => 4294967295];
    }

    public static function rule(string $suffix): string
    {
        return 'app\\admin\\controller\\'.$suffix;
    }

    private static function idempotencyKey(): array
    {
        return [
            'type' => 'string', 'minLength' => 1, 'maxLength' => 64,
            'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$',
            'description' => 'Reuse this key on retries of this exact operation.',
        ];
    }
}
