<?php

namespace Tests\Fixtures {
    final class PendingResourceRetryInput
    {
        public static string $body = '';
    }
}

namespace App\Http\Controllers\Admin {
    function file_get_contents($filename, ...$arguments)
    {
        return $filename === 'php://input'
            ? \Tests\Fixtures\PendingResourceRetryInput::$body
            : \file_get_contents($filename, ...$arguments);
    }

    function sleep($seconds)
    {
        return 0;
    }
}
