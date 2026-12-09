<?php

namespace App\Services\Security;

function asyncCurlMulti(array $data): bool
{
    // The real admin login sends its notification to the current deployment.
    return true;
}
