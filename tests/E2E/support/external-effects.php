<?php

// E2E stubs for outbound side effects. PHP resolves an unqualified call to the calling
// file's own namespace first, so each calling namespace needs its own stub.
//
// A ticket or order submission notifies admins and the client through a self-request to
// /admin/async_curl_multi. php -S serves one request at a time, so that call can only end
// in errno 28 and log a warning unrelated to the behaviour under test. Record the attempt
// and answer immediately instead.

namespace App\Http\Controllers\Home {
    function asyncCurlMulti($data, $timeout = 5)
    {
        $root = (string) getenv('ZJMF_E2E_ROOT');
        if ($root !== '') {
            file_put_contents($root.'/external-notifications.jsonl', json_encode(['jobs' => count($data)])."\n", FILE_APPEND | LOCK_EX);
        }
        return ['status' => 200];
    }

    function curlTime($url, $timeout = 5)
    {
        $root = (string) getenv('ZJMF_E2E_ROOT');
        if ($root !== '') {
            file_put_contents($root.'/external-notifications.jsonl', json_encode(['curlTime' => $url])."\n", FILE_APPEND | LOCK_EX);
        }
        return 1;
    }
}

namespace App\Http\Controllers\Admin {
    function asyncCurlMulti($data, $timeout = 5)
    {
        $root = (string) getenv('ZJMF_E2E_ROOT');
        if ($root !== '') {
            file_put_contents($root.'/external-notifications.jsonl', json_encode(['jobs' => count($data)])."\n", FILE_APPEND | LOCK_EX);
        }
        return ['status' => 200];
    }

    function curlTime($url, $timeout = 5)
    {
        $root = (string) getenv('ZJMF_E2E_ROOT');
        if ($root !== '') {
            file_put_contents($root.'/external-notifications.jsonl', json_encode(['curlTime' => $url])."\n", FILE_APPEND | LOCK_EX);
        }
        return 1;
    }
}

namespace App\Services\Security {
    function asyncCurlMulti($data, $timeout = 5)
    {
        return \App\Http\Controllers\Admin\asyncCurlMulti($data, $timeout);
    }
}

namespace App\Services\Orders {
    function asyncCurlMulti($data, $timeout = 5)
    {
        return \App\Http\Controllers\Admin\asyncCurlMulti($data, $timeout);
    }
}

namespace App\Services\Tickets\Home {
    function asyncCurlMulti($data, $timeout = 5)
    {
        if ($data) {
            return \App\Http\Controllers\Home\asyncCurlMulti($data, $timeout);
        }
        return false;
    }
}
