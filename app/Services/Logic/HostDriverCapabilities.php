<?php

namespace App\Services\Logic;

final class HostDriverCapabilities
{
    private const MANUAL_OPERATIONS = [
        'on', 'off', 'reboot', 'vnc', 'status', 'reinstall', 'crackPass',
    ];

    private const WHMCS_OPERATIONS = ['on', 'off', 'reboot', 'vnc', 'crackPass', 'sync'];

    private const BUSINESS_OPERATIONS = ['create', 'suspend', 'unsuspend', 'terminate', 'renew'];

    private const MODULE_OPERATIONS = [
        ...self::BUSINESS_OPERATIONS,
        'sync', 'on', 'off', 'reboot', 'hardOff', 'hardReboot', 'vnc', 'reinstall',
        'status', 'changePackage', 'crackPass', 'rescueSystem',
    ];

    public static function allows(array $host, string $operation): bool
    {
        if (self::isLocalOnly($host, $operation)) {
            return true;
        }

        return match (HostUpstreamBinding::driver($host['api_type'] ?? null)) {
            ProductEditSupplier::NORMAL => self::allowsLocalModule($host, $operation),
            ProductEditSupplier::MANUAL => in_array($operation, self::MANUAL_OPERATIONS, true),
            ProductEditSupplier::WHMCS => in_array($operation, self::WHMCS_OPERATIONS, true)
                || ($operation === 'status' && ($host['type'] ?? '') === 'dcim'),
            ProductEditSupplier::ZJMF_API, ProductEditSupplier::RESOURCE => in_array($operation, self::MODULE_OPERATIONS, true),
            default => false,
        };
    }

    public static function isLocalOnly(array $host, string $operation): bool
    {
        return match (HostUpstreamBinding::driver($host['api_type'] ?? null)) {
            ProductEditSupplier::NORMAL => empty($host['server_group'])
                && (in_array($operation, self::BUSINESS_OPERATIONS, true) || $operation === 'changePackage'),
            ProductEditSupplier::MANUAL => in_array($operation, self::BUSINESS_OPERATIONS, true),
            default => false,
        };
    }

    private static function allowsLocalModule(array $host, string $operation): bool
    {
        if ($operation === 'status') {
            return true;
        }
        if ($operation === 'panel' && ($host['type'] ?? '') === 'dcim') {
            return false;
        }

        return !empty($host['server_group'])
            && ($operation === 'panel' || in_array($operation, self::MODULE_OPERATIONS, true));
    }
}
