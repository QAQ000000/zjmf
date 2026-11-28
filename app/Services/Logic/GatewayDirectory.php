<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;

final class GatewayDirectory
{
    public function listWithIcons(mixed $status = 1): array
    {
        return $this->list('id,name,title,status,module,url,author_url', $status, withIcons: true);
    }

    public function listWithoutIcons(mixed $status = 1): array
    {
        return $this->list('id,name,title,status,module', $status);
    }

    public function listForOpenApi(mixed $status = 1): array
    {
        return $this->list('id,name,title,url,author_url', $status, withIcons: true);
    }

    private function list(string $fields, mixed $status, bool $withIcons = false): array
    {
        $where = $status == 1 ? ['status' => $status, 'module' => 'gateways'] : ['module' => 'gateways'];
        $query = ThinkDbBridge::name('plugin')->field($fields)->where($where)
            ->order('order', 'asc')->order('id', 'asc');

        if ($withIcons) {
            $query->withAttr('url', static fn ($value, array $row) => 'upload/pay/'.$row['name'].'.png')
                ->withAttr('author_url', static function ($value, array $row): string {
                    $name = $row['name'];
                    $relativePath = 'gateways/'.cmf_parse_name($name, 0).'/'.$name.'.png';
                    $configuredPath = plugin_root().$relativePath;
                    $iconPath = file_exists($configuredPath) ? $configuredPath : CMF_ROOT.'public/plugins/'.$relativePath;

                    return base64EncodeImage($iconPath);
                });
        }

        return $query->select()->toArray();
    }
}
