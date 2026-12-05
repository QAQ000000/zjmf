<?php

namespace App\Services\Admin\Logs;

/** Legacy date-picker normalization shared by log lists and cleanup previews. */
final class LogTimeInput
{
    public static function timestamp(mixed $value, bool $acceptMilliseconds = false): ?int
    {
        if (in_array($value, [null, "", 0, "0"], true)) {
            return 0;
        }
        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        $time = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => $acceptMilliseconds ? 253402300799999 : 253402300799]]);
        if ($time === false) {
            return null;
        }

        // Element UI sends modern date picker values in milliseconds.
        if ($acceptMilliseconds && $time >= 1000000000000) {
            $time = intdiv($time, 1000);
        }
        return $time <= 253402300799 ? $time : null;
    }

    public static function invalidResponse()
    {
        return jsonrule(["status" => 400, "msg" => "日志时间格式错误"]);
    }
}
