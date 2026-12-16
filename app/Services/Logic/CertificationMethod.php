<?php

namespace App\Services\Logic;

use App\Services\System\DriverLifecycle;
use App\Support\ThinkDbBridge;

final class CertificationMethod
{
    public static function failure(mixed $name, string $action, string $invalidMessage): ?array
    {
        if ($name === 'artificial') {
            return null;
        }

        if (!is_string($name) || $name === '' || DriverLifecycle::isRetired('certification', $name)) {
            return ['status' => 400, 'msg' => $invalidMessage];
        }

        $class = cmf_get_plugin_class_shd($name, 'certification');
        if (!class_exists($class) || !in_array($action, get_class_methods($class), true)
            || !ThinkDbBridge::name('plugin')->where('module', 'certification')->where('status', 1)->where('name', $name)->value('id')) {
            return ['status' => 400, 'msg' => $invalidMessage];
        }

        if (method_exists($class, $name.'idcsmartauthorize')) {
            $result = pluginIdcsmartauthorize($name);
            if ($result['status'] != 200) {
                return $result;
            }
        }

        return null;
    }
}
