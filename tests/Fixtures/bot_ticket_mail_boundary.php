<?php

// Legacy mail uses a loopback HTTP transport; only that external boundary is replaced.
namespace App\Http\Controllers\OpenApi {
    function asyncCurlMulti($payload, $timeout = 5) { return true; }
}

namespace App\Http\Controllers\Api {
    function asyncCurlMulti($payload, $timeout = 5) { return true; }
}

namespace App\Http\Controllers\Home {
    function asyncCurlMulti($payload, $timeout = 5) { return true; }
}
