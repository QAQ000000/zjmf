<?php

namespace think;

use Illuminate\Support\Facades\Artisan;

/**
 * ThinkPHP 5.1 think\Console 兼容层。
 *
 * 旧代码通过 \think\Console::call('cron') 同步执行控制台命令并取回输出。
 * 这里代理到 Laravel Artisan，返回一个带 fetch() 的响应对象，
 * 保持调用方的使用习惯不变。
 */
class Console
{
    /**
     * 同步执行一个 Artisan 命令。
     *
     * @param  string  $command  命令名（自动补 zjmf: 前缀，兼容旧名）
     * @param  array   $params   参数
     */
    public static function call(string $command, array $params = []): ConsoleOutput
    {
        // 旧命令名 cron -> 新签名 zjmf:cron
        $name = $command;
        if (!str_contains($name, ':')) {
            $name = 'zjmf:' . $name;
        }

        $exitCode = 0;
        $output = '';
        try {
            $exitCode = Artisan::call($name, $params);
            $output = Artisan::output();
        } catch (\Throwable $e) {
            $exitCode = 1;
            $output = $e->getMessage();
        }

        return new ConsoleOutput($output, $exitCode);
    }
}
