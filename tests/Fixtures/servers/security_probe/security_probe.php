<?php

function security_probe_ApiAuth(array $params)
{
    app()->instance('module_api_auth_calls', app('module_api_auth_calls') + 1);

    return request()->header('X-Module-Key') === 'synthetic-module-key'
        ? app('module_api_auth_result') : false;
}

function security_probe_Callback()
{
    app()->instance('module_api_calls', app('module_api_calls') + 1);

    return response()->json(['status' => 200, 'msg' => 'Callback accepted']);
}
