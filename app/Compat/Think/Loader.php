<?php

namespace think;

use Illuminate\Support\Str;

class Loader
{
    public static function parseName(string $name, int $type = 0, bool $ucfirst = true): string
    {
        if ($type) {
            $result = Str::studly($name);
            return $ucfirst ? $result : lcfirst($result);
        }
        return Str::snake($name);
    }
}
