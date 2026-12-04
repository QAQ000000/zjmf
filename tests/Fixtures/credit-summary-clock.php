<?php

namespace App\Http\Controllers\Admin {
    function date(string $format): string
    {
        return \date($format, strtotime('2025-12-31 12:00:00'));
    }
}

namespace App\Http\Controllers\Home {
    function date(string $format): string
    {
        return \App\Http\Controllers\Admin\date($format);
    }
}
