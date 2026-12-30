<?php

namespace App\Services\Logic;

use Closure;

final class HostDriverDispatcher
{
    private const REMOTE_ACTIONS = [
        'hardOff' => 'hard_off',
        'hardReboot' => 'hard_reboot',
        'crackPass' => 'crack_pass',
    ];

    /** @var array<string, Closure> */
    private array $drivers;
    /** @var array<string, list<string>> */
    private array $capabilities = [];

    public function __construct()
    {
        $this->drivers = [
            ProductEditSupplier::NORMAL => $this->local(...),
            ProductEditSupplier::MANUAL => $this->manual(...),
            ProductEditSupplier::WHMCS => $this->whmcs(...),
            ProductEditSupplier::ZJMF_API => $this->upstream(...),
            ProductEditSupplier::RESOURCE => $this->upstream(...),
        ];
    }

    public function register(string $driver, array $actions, Closure $execute): void
    {
        $this->capabilities[$driver] = $actions;
        $this->drivers[$driver] = $execute;
    }

    public static function supports(array $host, string $action): bool
    {
        $driver = HostUpstreamBinding::driver($host['api_type'] ?? null);
        return app(self::class)->allows($driver, $host, $action);
    }

    private function allows(string $driver, array $host, string $action): bool
    {
        $actions = $this->capabilities[$driver] ?? null;

        return $actions === null ? HostDriverCapabilities::allows($host, $action) : in_array($action, $actions, true);
    }

    public static function run(string $action, array $host, bool $admin, array $options = [], ?Provision $provision = null): array
    {
        return app(self::class)->dispatch($action, $host, $admin, $options, $provision);
    }

    public function dispatch(string $action, array $host, bool $admin, array $options = [], ?Provision $provision = null): array
    {
        $type = HostUpstreamBinding::driver($host['api_type'] ?? null);
        $driver = $this->drivers[$type] ?? null;
        if ($driver === null || !$this->allows($type, $host, $action)) {
            return self::unsupported();
        }
        if (!isset($this->capabilities[$type]) && HostDriverCapabilities::isLocalOnly($host, $action)) {
            return ['status' => 200, 'msg' => ''];
        }

        if ($provision !== null && $type === ProductEditSupplier::NORMAL && !isset($this->capabilities[$type])) {
            $options['provision'] = $provision;
        }

        return self::result($driver($action, $host, $admin, $options));
    }

    public static function remote(array $host, string $path, array $payload = [], int $timeout = 30, string $method = 'POST'): array
    {
        return match ($host['api_type'] ?? '') {
            ProductEditSupplier::ZJMF_API => (int) ($host['zjmf_api_id'] ?? 0) > 0
                ? self::result(zjmfCurl($host['zjmf_api_id'], $path, $payload, $timeout, $method))
                : ['status' => 400, 'msg' => '实例未配置上游供应商'],
            ProductEditSupplier::RESOURCE => self::result(HostUpstreamBinding::resourceCall($host, $path, $payload, $timeout, $method)),
            default => self::unsupported(),
        };
    }

    public static function succeeded(array $result): bool
    {
        return in_array($result['status'] ?? null, [200, '200', 'success'], true);
    }

    public static function result(mixed $response): array
    {
        if (!is_array($response) || (!is_int($response['status'] ?? null) && !is_string($response['status'] ?? null))) {
            return ['status' => 400, 'msg' => '模块返回无效'];
        }
        $response['msg'] = is_string($response['msg'] ?? null) ? $response['msg'] : '';

        return $response;
    }

    public static function resetWithoutPassword(array $host): bool
    {
        return in_array($host['api_type'] ?? null, [ProductEditSupplier::MANUAL, ProductEditSupplier::WHMCS], true);
    }

    private function upstream(string $action, array $host, bool $admin, array $options): array
    {
        if ($action === 'create') {
            if ($host['api_type'] === ProductEditSupplier::ZJMF_API) {
                return app(ZjmfHostProvisioning::class)->create($host, $options['downstream'], $options['remember'], $options['finance_retry'] ?? false);
            }
            if (!function_exists('resourceHostCreate') || !HostUpstreamBinding::resourceMatchesProduct($host)) {
                return ['status' => 400, 'msg' => '资源池接口不可用'];
            }
            $result = self::result(resourceHostCreate($host['id']));
            if (!self::succeeded($result)) {
                $result['msg'] = '资源池：'.($result['msg'] ?: '开通失败');
            }

            return $result;
        }
        if ((int) ($host['dcimid'] ?? 0) <= 0) {
            return ['status' => 400, 'msg' => '实例未绑定上游主机'];
        }
        if ($action === 'changePackage') {
            return app(HostPackageChange::class)->dispatch($host, $options['is_config'], $options['payload'], $options['resource_percent'], $options['finance_progress'] ?? null);
        }
        if ($action === 'renew') {
            $result = self::remote($host, '/host/renew', [
                'hostid' => $host['dcimid'], 'billingcycles' => $host['billingcycle'],
            ] + $options);
            if (!self::succeeded($result)) {
                return $result;
            }
            $invoice = filter_var($result['data']['invoiceid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($invoice === false) {
                return ['status' => 400, 'msg' => '上游未返回续费账单'];
            }
            $result = self::remote($host, '/apply_credit', ['invoiceid' => $invoice, 'use_credit' => 1]);
            if (in_array($result['status'], [1001, '1001'], true)) {
                $result['status'] = 200;
                $result['supplier_invoiceid'] = $invoice;
            } elseif (self::succeeded($result)) {
                $result['status'] = 400;
            }

            return $result;
        }
        if ($action === 'sync') {
            return self::remote($host, '/host/header', ['host_id' => $host['dcimid']], 30, 'GET');
        }
        if ($action === 'terminate') {
            return self::remote($host, '/host/cancel', [
                'id' => $host['dcimid'], 'type' => 'Immediate', 'reason' => '立即删除',
            ]);
        }
        if ($action === 'reinstall') {
            if ($options['upstream_os'] <= 0) {
                return ['status' => 400, 'msg' => '上游操作系统未映射'];
            }
            $port = $options['port'];
            $options = [
                'os' => $options['upstream_os'], 'format_data_disk' => $options['format_data_disk'],
                'confirm' => $options['confirm'],
            ];
            if ($port > 0 && $port <= 65535) {
                $options['port'] = $port;
            }
        } elseif ($action === 'vnc') {
            $options = ['more' => 1];
        } elseif ($action === 'suspend') {
            $options = ['reason' => $options['reason']];
        } elseif ($action === 'rescueSystem') {
            $options = ['system' => $options['system']];
        }

        return self::remote($host, '/provision/default', [
            'id' => $host['dcimid'], 'func' => self::REMOTE_ACTIONS[$action] ?? $action, 'is_api' => 1,
        ] + $options);
    }

    private function manual(string $action, array $host, bool $admin, array $options): array
    {
        $module = new UpperReaches();
        $module->is_admin = $admin;
        $id = $host['id'];

        return match ($action) {
            'on', 'off', 'reboot', 'vnc' => $module->{$action}($id),
            'status' => $module->getStatus($id),
            'crackPass' => $module->CrackPassword($id, [
                'password' => $options['password'] ?? '', 'other_user' => 0, 'user' => '',
            ]),
            'reinstall' => $module->reinstall($id, [
                'os' => $options['os'], 'port' => $options['port'],
                'password' => $options['password'] ?? '', 'part_type' => $options['part_type'] ?? '',
            ]),
            default => self::unsupported(),
        };
    }

    private function whmcs(string $action, array $host, bool $admin, array $options): mixed
    {
        $id = $host['id'];

        return match ($action) {
            'on', 'off', 'reboot' => whmcsCurlPost($id, $action),
            'vnc' => ($host['type'] ?? '') === 'dcim' ? $this->physical($action, $host, $admin, $options) : whmcsCurlPost($id, $action),
            'crackPass' => whmcsCurlPost($id, 'repassword', $options),
            'status' => $this->physical($action, $host, $admin, $options),
            'sync' => whmcsCurlPost($id, ''),
            default => self::unsupported(),
        };
    }

    private function local(string $action, array $host, bool $admin, array $options): mixed
    {
        if ($action === 'status' && empty($host['server_group'])) {
            return ['status' => 200, 'data' => ['status' => 'unknown', 'des' => '未知']];
        }

        return match ($host['type'] ?? '') {
            'dcim' => $this->physical($action, $host, $admin, $options),
            'dcimcloud' => $this->cloud($action, $host, $admin, $options),
            default => $this->module($action, $host, $admin, $options),
        };
    }

    private function physical(string $action, array $host, bool $admin, array $options): mixed
    {
        $module = app(Dcim::class);
        $module->is_admin = $admin || $action === 'sync';
        $id = $host['id'];

        return match ($action) {
            'on', 'off', 'reboot' => $module->{$action}($id, false),
            'suspend', 'unsuspend', 'terminate', 'sync' => $module->{$action}($id),
            'create' => $module->createAccount($id),
            'hardOff' => $module->bmsHardOff($id),
            'hardReboot' => $module->bmsHardReboot($id),
            'vnc' => $module->novnc($id, false, true, $options['expected_uid'] ?? null),
            'status' => $module->refreshPowerStatus($id),
            'reinstall' => $module->bmsReinstall($id, $options['os'], $options['name']),
            'crackPass' => $module->bmsCrackPassword($id, $options['password']),
            'rescueSystem' => $module->rescue($id, $options['system']),
            'changePackage' => $module->upgrade($id, $options['dcim_progress'] ?? null),
            'renew' => ['status' => 200],
            default => self::unsupported(),
        };
    }

    private function cloud(string $action, array $host, bool $admin, array $options): mixed
    {
        $module = app(DcimCloud::class);
        $module->is_admin = $admin || in_array($action, ['create', 'sync'], true);
        $id = $host['id'];

        return match ($action) {
            'on', 'off', 'reboot', 'hardOff', 'hardReboot', 'unsuspend', 'terminate', 'sync' => $module->{$action}($id),
            'vnc' => $module->vnc($id, $options['expected_uid'] ?? null),
            'create' => $module->createAccount($id),
            'status' => $module->getCloudStatus($id),
            'reinstall' => $module->reinstall($id, $options['os'], $options['port'], $options['format_data_disk'] ?? 0),
            'crackPass' => $module->CrackPassword($id, $options['password']),
            'suspend' => $module->suspend($id, $options['reason_type']),
            'rescueSystem' => $module->rescue($id, $options['system'], $options['temp_pass']),
            'panel' => $module->managePanel($id),
            'changePackage' => $module->upgrade($id, $options['previous'], $options['dcim_progress'] ?? null),
            'renew' => ['status' => 200],
            default => self::unsupported(),
        };
    }

    private function module(string $action, array $host, bool $admin, array $options): mixed
    {
        $module = $options['provision'] ?? new Provision();
        $module->is_admin = $admin;
        $id = $host['id'];

        return match ($action) {
            'on', 'off', 'reboot', 'hardOff', 'hardReboot', 'vnc', 'status', 'sync', 'renew', 'rescueSystem' => $module->{$action}($id),
            'create' => $module->createAccount($id),
            'suspend' => $module->suspendAccount($id),
            'unsuspend' => $module->unsuspendAccount($id),
            'terminate' => $module->terminateAccount($id),
            'reinstall' => $module->reinstall($id, $options['os'], $options['name']),
            'crackPass' => $module->CrackPassword($id, $options['password']),
            'panel' => $module->managePanel($id),
            'changePackage' => $module->changePackage($id, $options['previous']),
            default => self::unsupported(),
        };
    }

    private static function unsupported(): array
    {
        return ['status' => 400, 'msg' => lang('NO_SUPPORT_FUNCTION')];
    }
}
