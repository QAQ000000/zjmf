<?php

namespace App\Http\Controllers\Admin;

// Stub only login's external notification transport, retaining real login/token/menu work.
function asyncCurlMulti($data, $timeout = 5)
{
    file_put_contents(getenv('ZJMF_E2E_ROOT').'/external-notifications.jsonl', json_encode(['jobs' => count($data)])."\n", FILE_APPEND | LOCK_EX);
    return ['status' => 200];
}
