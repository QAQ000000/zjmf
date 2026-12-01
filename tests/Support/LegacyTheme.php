<?php

namespace Tests\Support;

final class LegacyTheme
{
    public static function render(string $template, array $data, array $config = []): string
    {
        return \think\View::init('Think', $config)->fetch($template, $data, $config);
    }
}
