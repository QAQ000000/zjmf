<?php

namespace think;

/**
 * think\Console::call() 的返回载体。
 *
 * 旧代码通常写作 $output = \think\Console::call('cron'); return $output->fetch();
 * 因此这里提供与 TP5 一致的 fetch()/getContent()/getExitCode() 接口。
 */
class ConsoleOutput
{
    public function __construct(
        private string $content = '',
        private int $exitCode = 0
    ) {
    }

    /** 取回命令输出内容（TP5 同名方法） */
    public function fetch(): string
    {
        return $this->content;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getExitCode(): int
    {
        return $this->exitCode;
    }
}
