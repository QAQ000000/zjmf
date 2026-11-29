<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class ClientHostListRelations
{
    public static function cancellations(array $hosts): array
    {
        if ($hosts === []) {
            return [];
        }

        $cancellations = [];
        $rows = ThinkDbBridge::name('cancel_requests')->field('relid,type,reason')
            ->whereIn('relid', array_column($hosts, 'id'))->order('id')->select();
        foreach ($rows as $row) {
            $cancellations[$row['relid']] ??= ['type' => $row['type'], 'reason' => $row['reason']];
        }

        return $cancellations;
    }

    public static function certificates(array $hosts): array
    {
        $localCertificates = array_filter($hosts, static fn (array $host): bool =>
            $host['product_type'] === 'ssl' && $host['api_type'] !== 'zjmf_api');
        if ($localCertificates === []) {
            return [];
        }

        $certificates = [];
        $rows = ThinkDbBridge::name('certssl_orderinfo')->field('hostid,domainNames,used_domainNames,due_time')
            ->whereIn('hostid', array_column($localCertificates, 'id'))->order('id')->select();
        foreach ($rows as $row) {
            $row['domainNames_arr'] = array_filter(explode(PHP_EOL, $row['domainNames']));
            $certificates[$row['hostid']] ??= $row;
        }

        return $certificates;
    }

    public static function appendOrderAndOptions(array $hosts): array
    {
        if ($hosts === []) {
            return [];
        }

        $orderInvoices = ThinkDbBridge::name('orders')
            ->whereIn('id', array_unique(array_column($hosts, 'orderid')))->column('invoiceid', 'id');
        $optionsByHost = [];
        $rows = ThinkDbBridge::name('host_config_options')->alias('h')
            ->field('h.relid,pco.option_name,pcos.option_name as option_names')
            ->leftJoin('product_config_options pco', 'pco.id=h.configid')
            ->leftJoin('product_config_options_sub pcos', 'pcos.id=h.optionid')
            ->whereIn('h.relid', array_column($hosts, 'id'))
            ->order('h.relid')->order('h.configid')->order('h.id')->select();
        foreach ($rows as $row) {
            $optionsByHost[$row['relid']][] = $row;
        }

        foreach ($hosts as $key => $host) {
            $options = [];
            $invoiceId = $orderInvoices[$host['orderid']] ?? null;
            foreach ($optionsByHost[$host['id']] ?? [] as $row) {
                $names = explode('|', (string) $row['option_name']);
                $values = explode('|', (string) $row['option_names']);
                $host[$names[0]] = $values[1] ?? $values[0];

                // The summary originally used inner joins, while flat option values included orphaned selections.
                if ($options === null || $row['option_name'] === null || $row['option_names'] === null) {
                    continue;
                }
                $name = str_replace(' ', '', explode('^', $names[1] ?? '')[0]);
                if (($options === [] && $row['option_name'] === '添加配置项') || $name === '' || ($values[1] ?? '') === '') {
                    $options = null;
                    continue;
                }
                $options[$name] = $values[1];
            }

            $host['invoice_id'] = $invoiceId;
            $host['options'] = $options ?: ['os' => '', 'Memory' => '', 'DiskSpace' => '', 'CPU' => ''];
            $hosts[$key] = $host;
        }

        return $hosts;
    }
}
