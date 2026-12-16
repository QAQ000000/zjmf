<?php

namespace App\Services\Logic;

use App\Services\System\DriverLifecycle;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;

final class GatewayDirectory
{
    public static function isRetired(mixed $name): bool
    {
        return DriverLifecycle::isRetired('gateways', $name);
    }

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
        $rows = app(SiteDataCache::class)->remember('gateways', static fn () =>
            DB::table('plugin')->where('module', 'gateways')->orderBy('order')->orderBy('id')
                ->get(['id', 'name', 'title', 'status', 'module'])->map(static fn (object $row): array => (array) $row)->all());
        $fieldKeys = array_flip(explode(',', $fields));
        $list = [];
        foreach ($rows as $row) {
            if (self::isRetired($row['name'])) {
                $row['status'] = 0;
            }
            if ($status == 1 && $row['status'] != 1) {
                continue;
            }
            if ($withIcons) {
                $name = $row['name'];
                $relativePath = 'gateways/'.cmf_parse_name($name, 0).'/'.$name.'.png';
                $configuredPath = plugin_root().$relativePath;
                $iconPath = file_exists($configuredPath) ? $configuredPath : CMF_ROOT.'public/plugins/'.$relativePath;
                $row['url'] = 'upload/pay/'.$name.'.png';
                $row['author_url'] = base64EncodeImage($iconPath);
            }
            $list[] = array_intersect_key($row, $fieldKeys);
        }

        return $list;
    }
}
