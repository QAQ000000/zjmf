<?php

use App\Services\Logic\Product;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!function_exists('cmf_option_table')) {
    function cmf_option_table(): ?string
    {
        try {
            if (Schema::hasTable('options')) {
                return 'options';
            }
            if (Schema::hasTable('option')) {
                return 'option';
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }
}

if (!function_exists('cmf_is_installed')) {
    function cmf_is_installed(): bool
    {
        $lockFile = base_path('data/install.lock');
        if (file_exists($lockFile)) {
            return true;
        }
        return cmf_option_table() !== null;
    }
}

if (!function_exists('cmf_clear_cache')) {
    function cmf_clear_cache(): void
    {
        // The default store also holds authentication state and locks.
        app(\App\Support\SiteDataCache::class)->clear();
        $options = ['site_info', 'cmf_settings', 'admin_settings', 'cdn_settings', 'upload_setting'];
        if ($table = cmf_option_table()) {
            $options = array_merge($options, ThinkDbBridge::name($table)->column('option_name'));
        }
        foreach (array_unique($options) as $option) {
            Cache::forget('cmf_options_' . $option);
        }

        $product = new Product();
        $product->deleteInfoCache();
        $product->deleteListCache();
        if (Schema::hasTable('products')) {
            DB::table('products')->select('id')->chunkById(500, function ($products) use ($product): void {
                $product->deleteDetailCache($products->pluck('id')->all());
            });
        }

        if (Schema::hasTable('user')) {
            DB::table('user')->select('id')->chunkById(500, function ($admins): void {
                foreach ($admins as $admin) {
                    Cache::forget('admin_menus_' . $admin->id);
                    Cache::forget('admin_menus_without_store_' . $admin->id);
                }
            });
        }
        foreach (['admin_menus'] as $tag) {
            \think\facade\Cache::clear($tag);
            Cache::forget($tag);
        }
    }
}

if (!function_exists('cmf_get_option')) {
    function cmf_get_option(string $key): array
    {
        if ($key === '') {
            return [];
        }
        $cacheKey = 'cmf_options_' . $key;
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        $table = cmf_option_table() ?? 'options';
        try {
            $row = ThinkDbBridge::name($table)->where('option_name', $key)->find();
        } catch (\Throwable) {
            return [];
        }
        $value = [];
        if (!empty($row['option_value'])) {
            $decoded = json_decode($row['option_value'], true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        Cache::put($cacheKey, $value, 3600);
        return $value;
    }
}

if (!function_exists('cmf_set_option')) {
    function cmf_set_option(string $key, mixed $data, bool $replace = false): bool
    {
        if ($key === '' || empty($data)) {
            return false;
        }
        $table = cmf_option_table() ?? 'options';
        $existing = ThinkDbBridge::name($table)->where('option_name', $key)->find();
        $optionValue = $data;
        if (!$replace && !empty($existing['option_value'])) {
            $old = json_decode($existing['option_value'], true);
            if (is_array($old) && is_array($data)) {
                $optionValue = array_merge($old, $data);
            }
        }
        $json = json_encode($optionValue, JSON_UNESCAPED_UNICODE);
        if ($existing) {
            ThinkDbBridge::name($table)->where('option_name', $key)->update(['option_value' => $json]);
        } else {
            ThinkDbBridge::name($table)->insert(['option_name' => $key, 'option_value' => $json, 'autoload' => 1]);
        }
        Cache::forget('cmf_options_' . $key);
        return true;
    }
}

if (!function_exists('cmf_get_site_info')) {
    function cmf_get_site_info(): array
    {
        return cmf_get_option('site_info');
    }
}

if (!function_exists('cmf_get_cmf_setting')) {
    function cmf_get_cmf_setting(): array
    {
        return cmf_get_option('cmf_settings');
    }
}

if (!function_exists('cmf_get_upload_setting')) {
    function cmf_get_upload_setting(): array
    {
        $setting = cmf_get_option('upload_setting');
        return !empty($setting) ? $setting : [
            'max_files' => 20,
            'chunk_size' => 512,
            'file_types' => [
                'image' => ['upload_max_filesize' => 10240, 'extensions' => 'jpg,jpeg,png,gif,bmp4'],
                'video' => ['upload_max_filesize' => 10240, 'extensions' => 'mp4,avi,wmv,rm,rmvb,mkv'],
                'audio' => ['upload_max_filesize' => 10240, 'extensions' => 'mp3,wma,wav'],
                'file' => ['upload_max_filesize' => 10240, 'extensions' => 'txt,pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar'],
            ],
        ];
    }
}

if (!function_exists('cmf_get_conf')) {
    function cmf_get_conf(string $key, mixed $default = ''): mixed
    {
        return getConfig($key) ?? $default;
    }
}

if (!function_exists('cmf_upload_config')) {
    function cmf_upload_config(): array
    {
        return cmf_get_upload_setting();
    }
}

if (!function_exists('cmf_set_dynamic_config')) {
    function cmf_set_dynamic_config(array $data): bool
    {
        config($data);
        return true;
    }
}

if (!function_exists('cmf_split_sql')) {
    function cmf_split_sql(string $sql, string $tablepre = '', string $defaultTablepre = 'cmf_'): array
    {
        if ($tablepre !== '') {
            $sql = str_replace($defaultTablepre, $tablepre, $sql);
        }
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        $lines = explode("\n", str_replace("\r", "\n", $sql));
        $queries = [];
        $buf = '';
        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                continue;
            }
            $buf .= $line . "\n";
            if (str_ends_with($trim, ';')) {
                $queries[] = trim($buf);
                $buf = '';
            }
        }
        if (trim($buf) !== '') {
            $queries[] = trim($buf);
        }
        return $queries;
    }
}
