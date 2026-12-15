<?php

namespace App\Providers;

use App\Jobs\AutoCreateJob;
use App\Jobs\InvoicePaidJob;
use App\Jobs\SendActivationMarketingJob;
use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Services\Logic\HostDriverDispatcher;
use App\Support\SiteDataCache;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class ZjmfServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HostDriverDispatcher::class);
        $this->app->singleton(SiteDataCache::class);
        $this->app->scoped(\App\Services\Captcha\CaptchaDriverRegistry::class);

        $this->registerLegacyAliases();
        $this->registerPluginAutoloader();
    }

    protected function registerPluginAutoloader(): void
    {
        $supported = ['gateways', 'certification', 'sms', 'mail', 'oauth', 'servers'];
        $pluginTypes = array_intersect(config('zjmf.plugin_types', $supported), $supported);
        $pluginsRoot = rtrim((string) config('zjmf.paths.plugins', public_path('plugins')), '/\\');

        spl_autoload_register(static function (string $class) use ($pluginTypes, $pluginsRoot): void {
            $firstSep = strpos($class, '\\');
            if ($firstSep === false) {
                return;
            }
            $prefix = substr($class, 0, $firstSep);
            if (!in_array($prefix, $pluginTypes, true)) {
                return;
            }
            if ($prefix === 'gateways' && str_starts_with(strtolower($class), 'gateways\\paypal\\')) {
                return;
            }
            $file = $pluginsRoot . '/' . str_replace('\\', '/', $class) . '.php';
            if (is_file($file)) {
                $head = @file_get_contents($file, false, null, 0, 256);
                if (is_string($head) && (str_contains($head, 'ionCube') || str_contains($head, 'HR+'))) {
                    return;
                }
                require_once $file;
            }
        });
    }

    protected function registerLegacyAliases(): void
    {
        // Gateway plugins instantiate the legacy payment handler directly.
        if (!class_exists('app\\home\\controller\\OrderController', false)) {
            class_alias(\App\Http\Controllers\Home\OrderController::class, 'app\\home\\controller\\OrderController');
        }

        // Map app\common\logic\* -> App\Services\Logic\*
        $logicDir = app_path('Services/Logic');
        if (is_dir($logicDir)) {
            foreach (glob($logicDir . '/*.php') ?: [] as $file) {
                $name = basename($file, '.php');
                $legacy = "app\\common\\logic\\{$name}";
                $target = "App\\Services\\Logic\\{$name}";
                if (!class_exists($legacy, false) && class_exists($target)) {
                    class_alias($target, $legacy);
                }
            }
        }

        // Map app\common\model\*Model -> App\Models\*
        $modelMap = [
            // 单复数两种写法在旧代码里都出现过（ClientsModel / ClientModel）
            'ClientsModel' => \App\Models\Client::class,
            'ClientModel' => \App\Models\Client::class,
            'CustomfieldsModel' => \App\Models\Customfield::class,
            'CustomfieldModel' => \App\Models\Customfield::class,
            'DownloadsModel' => \App\Models\Download::class,
            'DownloadcatModel' => \App\Models\Downloadcat::class,
            'DownloadcatsModel' => \App\Models\Downloadcat::class,
            'HostModel' => \App\Models\Host::class,
            'ProductModel' => \App\Models\Product::class,
            'PromoCodeModel' => \App\Models\PromoCode::class,
            'SeniorConfModel' => \App\Models\SeniorConf::class,
            'ServerModel' => \App\Models\Server::class,
            'ServersModel' => \App\Models\Server::class,
            'SystemLogModel' => \App\Models\SystemLog::class,
            'TicketModel' => \App\Models\Ticket::class,
        ];
        foreach ($modelMap as $legacyShort => $target) {
            $legacy = "app\\common\\model\\{$legacyShort}";
            if (!class_exists($legacy, false) && class_exists($target)) {
                class_alias($target, $legacy);
            }
            // 部分迁移后的代码引用了 App\Models\XxxModel 形式（多了 Model 后缀）
            if (str_ends_with($legacyShort, 'Model')) {
                $suffixed = 'App\\Models\\' . $legacyShort;
                if (!class_exists($suffixed, false) && class_exists($target)) {
                    class_alias($target, $suffixed);
                }
            }
        }
    }

    public function boot(): void
    {
        $this->installLegacyPhp8WarningGuard();
        $this->registerRequestMacros();
        $this->loadLegacyTopLevelConfigs();
        Event::listen(QueryExecuted::class, [SiteDataCache::class, 'onQuery']);
        Event::listen([TransactionBeginning::class, TransactionRolledBack::class], [SiteDataCache::class, 'forgetTransactionReads']);

        // Laravel 13 Queue::route() centralizes per-job queue routing
        if (method_exists(Queue::getFacadeRoot(), 'route')) {
            Queue::route(AutoCreateJob::class, connection: config('queue.default'), queue: 'provision');
            Queue::route(InvoicePaidJob::class, connection: config('queue.default'), queue: 'billing');
            Queue::route(SendMailJob::class, queue: 'mail');
            Queue::route(SendSmsJob::class, queue: 'sms');
            Queue::route(SendActivationMarketingJob::class, connection: config('queue.default'), queue: 'SendActivationMarketing');
        }
    }

    protected function installLegacyPhp8WarningGuard(): void
    {
        // Preserve the older upstream login failure response for incomplete legacy supplier rows.
        $optionalFields = [
            app_path('Support/legacy_zjmf.php') => ['Undefined array key "username"', 'Undefined array key "password"'],
        ];
        $reported = [];
        $prev = set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$prev, &$reported, $optionalFields): bool {
            if ($errno === E_WARNING && (error_reporting() & $errno)
                && in_array($errstr, $optionalFields[$errfile] ?? [], true)) {
                $site = $errfile . ':' . $errline . ':' . $errstr;
                if (!isset($reported[$site])) {
                    $reported[$site] = true;
                    logger()->warning('Legacy PHP compatibility warning', [
                        'message' => $errstr, 'file' => $errfile, 'line' => $errline,
                    ]);
                }
                return true;
            }
            if (is_callable($prev)) {
                return (bool) $prev($errno, $errstr, $errfile, $errline);
            }
            return false;
        });
    }

    protected function registerRequestMacros(): void
    {
        \Illuminate\Http\Request::macro('param', fn (string|array $name = '', mixed $default = null, string|array|null $filter = null) => (new \think\Request($this))->param($name, $default, $filter));
        \Illuminate\Http\Request::macro('module', fn () => (new \think\Request($this))->module());
        \Illuminate\Http\Request::macro('controller', fn () => (new \think\Request($this))->controller());
        \Illuminate\Http\Request::macro('action', fn () => (new \think\Request($this))->action());
        \Illuminate\Http\Request::macro('domain', fn (bool $port = false) => (new \think\Request($this))->domain($port));
        \Illuminate\Http\Request::macro('isPost', fn () => $this->isMethod('POST'));
        \Illuminate\Http\Request::macro('isGet', fn () => $this->isMethod('GET'));
        \Illuminate\Http\Request::macro('isAjax', fn () => $this->ajax());
        \Illuminate\Http\Request::macro('setAction', fn (string $action) => $this);
        \Illuminate\Http\Request::macro('setController', fn (string $controller) => $this);
        \Illuminate\Http\Request::macro('setModule', fn (string $module) => $this);
        \Illuminate\Http\Request::macro('rootUrl', fn () => '');

        \Illuminate\Http\UploadedFile::macro('validate', fn (array $rules = []) => (new \think\ThinkUploadedFile($this))->validate($rules));
        \Illuminate\Http\UploadedFile::macro('rule', fn (string|callable $rule) => (new \think\ThinkUploadedFile($this))->rule($rule));
        \Illuminate\Http\UploadedFile::macro('getInfo', fn (?string $name = null) => (new \think\ThinkUploadedFile($this))->getInfo($name));

        \Illuminate\Http\Response::macro('getData', fn () => $this->getContent());
        \Illuminate\Http\Response::macro('code', fn (int $code) => $this->setStatusCode($code));
    }

    protected function loadLegacyTopLevelConfigs(): void
    {
        $files = [
            config_path('public.php'),
            config_path('state.php'),
            config_path('country.php'),
            config_path('crypt.php'),
            config_path('actionLog.php'),
        ];
        foreach (glob(resource_path('legacy_config/*.php')) ?: [] as $f) {
            if (!in_array(basename($f), ['app.php', 'database.php', 'session.php', 'cache.php', 'queue.php', 'template.php'], true)) {
                $files[] = $f;
            }
        }
        $merged = [];
        foreach ($files as $file) {
            if (is_file($file)) {
                $arr = include $file;
                if (is_array($arr)) {
                    // Admin audit-log helpers use TP5's named lang.php config.
                    if (basename($file) === 'lang.php' && !config()->has('lang')) {
                        $merged['lang'] = $arr;
                    }
                    foreach ($arr as $k => $v) {
                        if (is_string($k) && !config()->has($k)) {
                            $merged[$k] = $v;
                        }
                    }
                }
            }
        }
        // Export Laravel CLI commands instead of the removed ThinkPHP entrypoint.
        // PHP_BINDIR also selects the CLI binary when this is booted by PHP-FPM.
        $console = escapeshellarg(PHP_BINDIR . '/php') . ' ' . escapeshellarg(base_path('artisan'));
        $merged['cron_command'] = $console . ' zjmf:cron';
        $merged['marking_cron_command'] = $console . ' queue:work --queue=SendActivationMarketing --memory=128 --tries=0';

        config($merged);
    }
}
