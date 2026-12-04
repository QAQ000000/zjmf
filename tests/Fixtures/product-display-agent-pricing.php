<?php

namespace App\Http\Controllers\Admin;

function zjmfCurl($id, $path, $data, $timeout, $method): array
{
    if ([$id, $path, $data, $timeout, $method] !== [3, 'resource/agentproductsarray', [], 30, 'GET']) {
        throw new \LogicException('Unexpected agent pricing request');
    }

    return [
        'status' => 200,
        'currency' => ['prefix' => '¥', 'suffix' => '元'],
        'data' => [['pid' => 41, 'username' => 'Fixture', 'percent' => 1, 'current_rate' => 1]],
    ];
}
