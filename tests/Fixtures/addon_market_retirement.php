<?php

namespace App\Http\Controllers\Admin;

function extension_loaded(string $name): bool
{
    return $name === 'ionCube Loader' || \extension_loaded($name);
}

function curl_download($url, $directory)
{
    \Tests\Feature\AddonRetirementNavigationAndMarketTest::$downloads[] = [$url, $directory];

    return false;
}
