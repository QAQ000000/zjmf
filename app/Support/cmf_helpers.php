<?php

use App\Services\Logic\Product;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

if (!function_exists('think_cookie')) {
    function think_cookie(string $name = '', mixed $value = '', mixed $option = null): mixed
    {
        if ($name === '') {
            return $_COOKIE;
        }
        if ($value === '') {
            return $_COOKIE[$name] ?? request()->cookie($name);
        }
        if ($value === null) {
            unset($_COOKIE[$name]);
            request()->cookies->remove($name);
            if (!headers_sent()) {
                setcookie($name, '', time() - 3600, '/');
            }
            return null;
        }
        $expire = is_int($option) ? time() + $option : (is_array($option) && isset($option['expire']) ? time() + (int) $option['expire'] : 0);
        $_COOKIE[$name] = $value;
        if (!headers_sent()) {
            setcookie($name, (string) $value, $expire, '/');
        }
        return null;
    }
}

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

if (!function_exists('cmf_get_current_admin_id')) {
    function cmf_get_current_admin_id(): int
    {
        return (int) session('ADMIN_ID', 0);
    }
}

if (!function_exists('cmf_is_user_login')) {
    function cmf_is_user_login(): bool
    {
        return !empty(session('user'));
    }
}

if (!function_exists('cmf_get_current_user')) {
    function cmf_get_current_user(): array|int
    {
        $user = session('user');
        return !empty($user) ? (array) $user : 0;
    }
}

if (!function_exists('cmf_update_current_user')) {
    function cmf_update_current_user(array $user): void
    {
        session(['user' => $user]);
    }
}

if (!function_exists('cmf_get_current_user_id')) {
    function cmf_get_current_user_id(): int
    {
        $user = session('user');
        return is_array($user) ? (int) ($user['id'] ?? 0) : 0;
    }
}

if (!function_exists('cmf_get_domain')) {
    function cmf_get_domain(): string
    {
        return app()->bound('request') ? request()->getSchemeAndHttpHost() : (string) config('app.url');
    }
}

if (!function_exists('cmf_get_root')) {
    function cmf_get_root(): string
    {
        return '';
    }
}

if (!function_exists('cmf_random_string')) {
    function cmf_random_string(int $len = 6): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $str = '';
        for ($i = 0; $i < $len; $i++) {
            $str .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $str;
    }
}

if (!function_exists('cmf_log')) {
    function cmf_log(mixed $content, string $file = 'log.txt'): void
    {
        \Illuminate\Support\Facades\Log::info(is_string($content) ? $content : json_encode($content, JSON_UNESCAPED_UNICODE));
    }
}

if (!function_exists('cmf_clear_cache')) {
    function cmf_clear_cache(): void
    {
        // The default store also holds authentication state and locks.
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
                }
            });
        }
        foreach (['init_hook_plugins', 'init_hook_plugins_system_hook_plugins', 'admin_menus'] as $tag) {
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

if (!function_exists('cmf_scan_dir')) {
    function cmf_scan_dir(string $pattern, ?int $flags = null): array
    {
        $files = glob($pattern, $flags ?? 0) ?: [];
        return array_map('basename', $files);
    }
}

if (!function_exists('cmf_sub_dirs')) {
    function cmf_sub_dirs(string $dir): array
    {
        $dirs = [];
        if (is_dir($dir)) {
            foreach (scandir($dir) ?: [] as $item) {
                if ($item !== '.' && $item !== '..' && is_dir($dir . DIRECTORY_SEPARATOR . $item)) {
                    $dirs[] = $item;
                }
            }
        }
        return $dirs;
    }
}

if (!function_exists('cmf_get_plugin_class')) {
    function cmf_get_plugin_class(string $name, string $type = 'addons'): string
    {
        $studly = str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $name)));
        return '\\'.cmf_get_plugin_class_shd($studly, $type);
    }
}

if (!function_exists('cmf_get_plugin_config')) {
    function cmf_get_plugin_config(string $name): array
    {
        $row = ThinkDbBridge::name('plugin')->where('name', $name)->value('config');
        return $row ? (json_decode((string) $row, true) ?: []) : [];
    }
}

if (!function_exists('cmf_auth_check')) {
    function cmf_auth_check(int $userId, string|array|null $name = null, string $relation = 'or'): bool
    {
        return $userId === 1;
    }
}

if (!function_exists('cmf_is_mobile')) {
    function cmf_is_mobile(): bool
    {
        $ua = app()->bound('request') ? (string) request()->userAgent() : '';
        return (bool) preg_match('/Mobile|Android|iPhone|iPad/i', $ua);
    }
}

if (!function_exists('cmf_is_wechat')) {
    function cmf_is_wechat(): bool
    {
        $ua = app()->bound('request') ? (string) request()->userAgent() : '';
        return str_contains($ua, 'MicroMessenger');
    }
}

if (!function_exists('cmf_get_image_url')) {
    function cmf_get_image_url(?string $file, string $style = ''): string
    {
        if (empty($file)) {
            return '';
        }
        if (str_starts_with($file, 'http://') || str_starts_with($file, 'https://') || str_starts_with($file, '//')) {
            return $file;
        }
        return '/upload/' . ltrim($file, '/');
    }
}

if (!function_exists('cmf_get_asset_url')) {
    function cmf_get_asset_url(?string $file, string $style = ''): string
    {
        return cmf_get_image_url($file, $style);
    }
}

if (!function_exists('cmf_asset_relative_url')) {
    function cmf_asset_relative_url(string $assetUrl): string
    {
        return ltrim(str_replace('/upload/', '', $assetUrl), '/');
    }
}

if (!function_exists('lang')) {
    function lang(string $name, array $vars = [], string $lang = ''): string
    {
        static $dict = null;
        if ($dict === null) {
            $dict = [];
            $files = array_merge(
                [
                    resource_path('lang/zh-cn.php'),
                    base_path('app/Compat/Legacy/common/lang/zh-cn.php'),
                    base_path('app/Compat/Legacy/admin/lang/zh-cn.php'),
                ],
                glob(base_path('app/Compat/Legacy/admin/lang/zh-cn/*.php')) ?: []
            );
            foreach ($files as $file) {
                if (file_exists($file)) {
                    $loaded = include $file;
                    if (is_array($loaded)) {
                        $dict = array_merge($dict, $loaded);
                    }
                }
            }
            $pubLang = base_path('public/language/chinese.php');
            if (file_exists($pubLang)) {
                $_LANG = [];
                include $pubLang;
                if (is_array($_LANG)) {
                    $dict = array_merge($_LANG, $dict);
                }
            }
        }
        $val = $dict[$name] ?? $name;
        if (!empty($vars) && is_string($val)) {
            foreach ($vars as $k => $v) {
                $val = str_replace(['{:' . $k . '}', ':' . $k], (string) $v, $val);
            }
        }
        return (string) $val;
    }
}

if (!function_exists('captcha_check')) {
    function captcha_check(?string $value, string $id = ''): bool
    {
        if (empty($value)) {
            return false;
        }
        $config = [];
        if ($id !== '') {
            // Named login/register challenges use the saved configuration when generated.
            $saved = json_decode((string) configuration('captcha_configuration'), true);
            $config = is_array($saved) ? $saved : [];
        }
        return (new \think\captcha\Captcha($config))->check($value, $id);
    }
}

if (!function_exists('get_client_ip')) {
    function get_client_ip(int $type = 0, bool $adv = false): string
    {
        $ip = app()->bound('request') ? (string) request()->ip() : '127.0.0.1';
        return $type === 1 ? (string) ip2long($ip) : $ip;
    }
}

if (!function_exists('hook_one')) {
    function hook_one(string $hook, mixed $params = null): mixed
    {
        $results = function_exists('hook') ? hook($hook, $params) : [];
        return $results[0] ?? null;
    }
}

if (!function_exists('cmf_generate_user_token')) {
    function cmf_generate_user_token(int $userId, string $deviceType): string
    {
        $findUserToken = ThinkDbBridge::name('user_token')
            ->where('user_id', $userId)
            ->where('device_type', $deviceType)
            ->find();
        $currentTime = time();
        $expireTime = $currentTime + 24 * 3600 * 180;
        $token = md5(uniqid('', true)) . md5(uniqid('', true));
        if (empty($findUserToken)) {
            ThinkDbBridge::name('user_token')->insert([
                'token' => $token,
                'user_id' => $userId,
                'expire_time' => $expireTime,
                'create_time' => $currentTime,
                'device_type' => $deviceType,
            ]);
        } else {
            if (($findUserToken['expire_time'] ?? 0) > $currentTime && !empty($findUserToken['token'])) {
                $token = $findUserToken['token'];
            } else {
                ThinkDbBridge::name('user_token')
                    ->where('user_id', $userId)
                    ->where('device_type', $deviceType)
                    ->update([
                        'token' => $token,
                        'expire_time' => $expireTime,
                        'create_time' => $currentTime,
                    ]);
            }
        }
        return $token;
    }
}

if (!function_exists('cmf_parse_name')) {
    function cmf_parse_name(string $name, int $type = 0, bool $ucfirst = true): string
    {
        return \think\Loader::parseName($name, $type, $ucfirst);
    }
}

if (!function_exists('cmf_get_current_admin_theme')) {
    function cmf_get_current_admin_theme(): string
    {
        return function_exists('adminTheme') ? (string) adminTheme() : 'default';
    }
}

if (!function_exists('cmf_get_current_theme')) {
    function cmf_get_current_theme(): string
    {
        return function_exists('configuration') ? (string) (configuration('home_default_theme') ?: 'default') : 'default';
    }
}

if (!function_exists('controller')) {
    function controller(string $name, string $layer = 'controller', bool $appendSuffix = false): object
    {
        // 兼容旧式完整类名：app\home\controller\CartController
        if (str_contains($name, '\\')) {
            $segs = explode('\\', trim($name, '\\'));
            $segs = array_values(array_filter($segs, static fn ($s) => $s !== '' && $s !== 'controller'));
            $name = count($segs) >= 2
                ? $segs[0] . '/' . preg_replace('/Controller$/i', '', end($segs))
                : preg_replace('/Controller$/i', '', (string) end($segs));
        }

        $parts = explode('/', trim($name, '/'));
        if (count($parts) === 2) {
            [$module, $ctrl] = $parts;
        } else {
            // 未指定模块时，优先沿用调用方所在模块（Admin 控制器里 controller("invoice")
            // 应解析到 Admin\InvoiceController，而不是按当前 URL 猜模块——CLI/队列
            // 等无 HTTP 上下文的场景按 URL 推断会落到 Home，导致类不存在）。
            $module = '';
            $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);
            foreach ($backtrace as $frame) {
                $file = str_replace('\\', '/', $frame['file'] ?? '');
                if (str_contains($file, '/Controllers/Admin/')) { $module = 'admin'; break; }
                if (str_contains($file, '/Controllers/OpenApi/')) { $module = 'openapi'; break; }
                if (str_contains($file, '/Controllers/Api/')) { $module = 'api'; break; }
                if (str_contains($file, '/Controllers/Home/')) { $module = 'home'; break; }
            }
            if ($module === '') {
                $module = (new \think\Request())->module();
            }
            $ctrl = $parts[0];
        }
        $nsMap = [
            'admin' => 'App\\Http\\Controllers\\Admin',
            'home' => 'App\\Http\\Controllers\\Home',
            'api' => 'App\\Http\\Controllers\\Api',
            'openapi' => 'App\\Http\\Controllers\\OpenApi',
        ];
        $ns = $nsMap[strtolower($module)] ?? 'App\\Http\\Controllers\\Home';
        $studly = \Illuminate\Support\Str::studly($ctrl);
        $class = "{$ns}\\{$studly}Controller";
        return app($class);
    }
}

if (!function_exists('model')) {
    function model(string $name, string $layer = 'model', bool $appendSuffix = false): object
    {
        if (str_contains($name, '/')) {
            [$module, $short] = explode('/', trim($name, '/'), 2);
        } else {
            $module = (new \think\Request())->module();
            $short = $name;
        }
        $studly = \Illuminate\Support\Str::studly($short);
        $candidates = [
            "app\\{$module}\\model\\{$studly}Model",
            "app\\{$module}\\model\\{$studly}",
            "app\\common\\model\\{$studly}Model",
            "App\\Models\\{$studly}",
            "app\\admin\\model\\{$studly}Model",
            "app\\home\\model\\{$studly}Model",
        ];
        foreach ($candidates as $cls) {
            if (class_exists($cls)) {
                return app($cls);
            }
        }
        return ThinkDbBridge::name($short);
    }
}

if (!function_exists('validate')) {
    function validate(string $name, string $layer = 'validate', bool $appendSuffix = false): object
    {
        if (str_contains($name, '/')) {
            [$module, $short] = explode('/', trim($name, '/'), 2);
        } else {
            $module = (new \think\Request())->module();
            $short = $name;
        }
        $studly = \Illuminate\Support\Str::studly($short);
        $candidates = [
            "app\\{$module}\\validate\\{$studly}Validate",
            "app\\{$module}\\validate\\{$studly}",
            "app\\common\\validate\\{$studly}Validate",
            "app\\admin\\validate\\{$studly}Validate",
            "app\\home\\validate\\{$studly}Validate",
        ];
        foreach ($candidates as $cls) {
            if (class_exists($cls)) {
                return app($cls);
            }
        }
        return new \think\Validate();
    }
}

if (!function_exists('cmf_get_conf')) {
    function cmf_get_conf(string $key, mixed $default = ''): mixed
    {
        $config = ThinkDbBridge::name('configuration')->where('setting', $key)->find();
        return !empty($config) ? ($config['value'] ?? $default) : $default;
    }
}

if (!function_exists('cmf_captcha_check')) {
    function cmf_captcha_check(?string $value, string $id = ''): bool
    {
        return captcha_check($value, $id);
    }
}

if (!function_exists('cmf_check_mobile')) {
    function cmf_check_mobile(string $mobile): bool
    {
        return (bool) preg_match('/^1[3-9]\d{9}$/', $mobile);
    }
}

if (!function_exists('cmf_random_str')) {
    function cmf_random_str(int $len = 6): string
    {
        return cmf_random_string($len);
    }
}

if (!function_exists('cmf_get_order_sn')) {
    function cmf_get_order_sn(): string
    {
        return date('YmdHis') . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('cmf_version')) {
    function cmf_version(): string
    {
        return (string) config('zjmf.version', '3.5.8');
    }
}

if (!function_exists('cmf_plugin_url')) {
    function cmf_plugin_url(string $url, array $vars = [], bool $domain = false): string
    {
        $query = !empty($vars) ? '?' . http_build_query($vars) : '';
        $path = '/plugin/' . ltrim($url, '/') . $query;
        return $domain ? cmf_get_domain() . $path : $path;
    }
}

if (!function_exists('cmf_encrypt')) {
    function cmf_encrypt(string $data, string $key = ''): string
    {
        $k = $key !== '' ? $key : (string) config('zjmf.aes.key', 'idcsmart.finance');
        $iv = substr(hash('sha256', $k), 0, 16);
        return base64_encode((string) openssl_encrypt($data, 'AES-256-CBC', $k, 0, $iv));
    }
}

if (!function_exists('cmf_decrypt')) {
    function cmf_decrypt(string $data, string $key = ''): string
    {
        $k = $key !== '' ? $key : (string) config('zjmf.aes.key', 'idcsmart.finance');
        $iv = substr(hash('sha256', $k), 0, 16);
        return (string) openssl_decrypt((string) base64_decode($data), 'AES-256-CBC', $k, 0, $iv);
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

if (!function_exists('db')) {
    function db(string $name = ''): \App\Support\ThinkQueryBuilder
    {
        return ThinkDbBridge::name($name);
    }
}

if (!function_exists('download')) {
    function download(string $filename, string $name = '', bool $content = false, int $expire = 180): \Symfony\Component\HttpFoundation\Response
    {
        $name = basename(str_replace('\\', '/', $name ?: ($content ? 'download' : $filename)));
        $name = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $name));
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'download';
        }
        $fallback = trim(str_replace(['%', '/', '\\'], '', Str::ascii($name))) ?: 'download';
        if ($content) {
            return response($filename, 200, [
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, $fallback),
            ]);
        }
        if (is_file($filename)) {
            return response()->download($filename, null, [], null)->setContentDisposition('attachment', $name, $fallback);
        }
        return response()->json(['status' => 404, 'msg' => 'File not found'], 404);
    }
}

if (!function_exists('trace')) {
    function trace(mixed $log = '[think]', string $level = 'log'): void
    {
        \Illuminate\Support\Facades\Log::debug(is_string($log) ? $log : json_encode($log, JSON_UNESCAPED_UNICODE));
    }
}

if (!function_exists('halt')) {
    function halt(mixed ...$vars): never
    {
        dd(...$vars);
    }
}

if (!function_exists('plugin_root')) {
    /**
     * 插件根目录（迁移后位于 public/plugins，旧代码写作 CMF_ROOT . "modules/"）。
     *
     * 返回带结尾分隔符的绝对路径，便于直接拼接子路径：
     *   plugin_root() . "oauth/alipay/alipay.svg"
     */
    function plugin_root(): string
    {
        $root = (string) config('zjmf.paths.plugins', public_path('plugins'));
        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR;
    }
}

if (!function_exists('legacy_module_path')) {
    /**
     * 把旧版 CMF_ROOT . "modules/..." 形式的路径映射到新插件目录。
     *
     * 仅当传入的路径确实以 modules/ 开头时才做替换，其余路径原样返回，
     * 方便在存量代码里直接替换 CMF_ROOT . "modules/xxx" 表达式。
     */
    function legacy_module_path(string $legacyRelative): string
    {
        $relative = ltrim(str_replace('\\', '/', $legacyRelative), '/');
        if (str_starts_with($relative, 'modules/')) {
            $relative = substr($relative, strlen('modules/'));
        }
        return plugin_root() . $relative;
    }
}

if (!function_exists('file_exists_case')) {
    /**
     * 区分大小写的文件存在判断（ThinkCMF 兼容）。
     *
     * 在大小写敏感的文件系统（Linux）上，basename(realpath()) 与 basename()
     * 不一致即说明实际文件名大小写与请求不符，视为不存在。
     */
    function file_exists_case(string $filename): bool
    {
        if (!is_file($filename)) {
            return false;
        }
        if (config('app.debug')) {
            $real = @realpath($filename);
            if ($real !== false && basename($real) !== basename($filename)) {
                return false;
            }
        }
        return true;
    }
}
