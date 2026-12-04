<?php

use App\Support\ThinkDbBridge;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

if (!function_exists('cmf_log')) {
    function cmf_log(mixed $content, string $file = 'log.txt'): void
    {
        \Illuminate\Support\Facades\Log::info(is_string($content) ? $content : json_encode($content, JSON_UNESCAPED_UNICODE));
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

if (!function_exists('hook_one')) {
    function hook_one(string $hook, mixed $params = null): mixed
    {
        $results = function_exists('hook') ? hook($hook, $params) : [];
        return $results[0] ?? null;
    }
}

if (!function_exists('cmf_parse_name')) {
    function cmf_parse_name(string $name, int $type = 0, bool $ucfirst = true): string
    {
        return \think\Loader::parseName($name, $type, $ucfirst);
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
