<?php

namespace App\Http\Controllers\Admin;

function asyncCurlMulti(array $data): bool
{
    // The real admin login sends its notification to the current deployment.
    return true;
}
