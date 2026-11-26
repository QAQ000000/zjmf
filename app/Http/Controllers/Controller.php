<?php

namespace App\Http\Controllers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

abstract class Controller
{
    protected function success(mixed $data = [], string $msg = 'success', int $status = 200): JsonResponse
    {
        return response()->json([
            'status' => $status,
            'msg' => $msg,
            'data' => $data,
        ]);
    }

    protected function error(string $msg = 'error', int $status = 400, mixed $data = []): never
    {
        throw new HttpResponseException(response()->json([
            'status' => $status,
            'msg' => $msg,
            'data' => $data,
        ], $status >= 400 && $status < 600 ? $status : 400));
    }
}
