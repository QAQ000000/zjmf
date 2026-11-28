<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

class ProductEditSupplier
{
    private const RESOURCE_DRIVERS = ['normal', 'zjmf_api'];

    private const ORDINARY_DRIVERS = ['normal', 'manual', 'whmcs', 'zjmf_api'];

    /** @return array{api_type: string, upper_reaches_id: int, check_local_server: bool} */
    public static function resolve(array $input, bool $resource): array
    {
        $type = $input['api_type'] ?? '';
        if ($type === '') {
            throw new ProductEditException(lang('接口类型非空'), 400);
        }
        if (!in_array($type, $resource ? self::RESOURCE_DRIVERS : self::ORDINARY_DRIVERS, true)) {
            throw new ProductEditException(lang('接口类型错误'), 400);
        }
        $checkLocalServer = in_array($type, ['normal', 'manual'], true);

        $supplierId = (int) ($input['server_group'] ?? 0);
        $upperReachesId = (int) ($input['upper_reaches_id'] ?? 0);
        if ($type === 'zjmf_api' && $supplierId > 0) {
            $supplierType = self::supplierType($supplierId);
            if ($supplierType === 'manual') {
                $type = 'manual';
                $upperReachesId = $supplierId;
            } elseif ($supplierType !== 'zjmf_api') {
                throw new ProductEditException(lang('供应商不存在'), 400);
            }
        } elseif ($type === 'whmcs' && self::supplierType($supplierId) !== 'whmcs') {
            throw new ProductEditException(lang('供应商不存在'), 400);
        }

        if ($type === 'manual' && !$resource && $upperReachesId === 0) {
            $upperReachesId = $supplierId;
        }
        $upperReachesTypes = $resource ? ['manual'] : ['manual', 'whmcs'];
        if ($upperReachesId > 0 && !in_array(self::supplierType($upperReachesId), $upperReachesTypes, true)) {
            throw new ProductEditException(lang('供应商不存在'), 400);
        }

        return [
            'api_type' => $type,
            'upper_reaches_id' => $type === 'manual' ? $upperReachesId : 0,
            'check_local_server' => $checkLocalServer,
        ];
    }

    private static function supplierType(int $id): ?string
    {
        return ThinkDbBridge::name('zjmf_finance_api')->where('id', $id)->value('type');
    }
}
