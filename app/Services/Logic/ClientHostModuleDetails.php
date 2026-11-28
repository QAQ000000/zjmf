<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class ClientHostModuleDetails
{
    private ?Provision $provision = null;

    public function basic(int $hostId): array
    {
        $provision = $this->provision ??= new Provision();
        return [
            'module_button' => $provision->clientButtonOutput($hostId),
            'module_client_area' => $provision->clientArea($hostId),
        ];
    }

    public function showsUsage(int $hostId): bool
    {
        return ($this->provision ??= new Provision())->checkDefineUsage($hostId);
    }

    public function activeLocal(int $hostId, array $host, bool $includeNat): array
    {
        if ($host['domainstatus'] !== 'Active') {
            return [];
        }

        if ($host['type'] === 'dcimcloud') {
            $cloud = new DcimCloud();
            $fields = [
                'module_button' => $cloud->moduleClientButton($host['dcimid']),
                'module_client_area' => $cloud->moduleClientArea($hostId),
                'module_chart' => $cloud->chart($host['dcimid'], $hostId),
                'module_power_status' => true,
            ];
            if ($includeNat) {
                $nat = $cloud->getNatInfo($hostId);
                $fields['dcimcloud'] = ['nat_acl' => $nat['nat_acl'] ?? '', 'nat_web' => $nat['nat_web'] ?? ''];
            }
            return $fields;
        }

        if ($host['type'] === 'dcim') {
            if ($host['config_option1'] !== 'bms') {
                return ['module_power_status' => true];
            }
            $dcim = new Dcim();
            return [
                'module_button' => $dcim->moduleClientButton($host['dcimid']),
                'module_client_area' => $dcim->moduleClientArea($hostId),
                'module_power_status' => true,
            ];
        }

        $fields = $this->basic($hostId);
        return $fields + [
            'module_chart' => $this->provision->chart($hostId),
            'module_power_status' => $this->provision->checkDefineFunc($hostId, 'Status'),
            'module_client_main_area' => $this->provision->clientAreaMainOutput($hostId),
        ];
    }

    public function manual(array $data, int $hostId, array $host): array
    {
        $module = new UpperReaches();
        $supplierId = $host['upper_reaches_id'];
        $resource = ThinkDbBridge::name('upper_reaches_res')->where('hid', $hostId)->find();
        $data['module_power_status'] = $module->modulePowerStatus($hostId);
        $data['module_button'] = $module->moduleClientButton($hostId);
        $data['manual'] = [
            'id' => $supplierId,
            'name' => ThinkDbBridge::name('zjmf_finance_api')->where('id', $supplierId)->value('name'),
        ];
        $data['host_data']['upper_reaches_res'] = $resource['id'] ?? '';
        $data['host_data']['upper_reaches_control_mode'] = $resource['control_mode'] ?? '';

        return $data;
    }
}
