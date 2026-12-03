<?php

namespace App\Support;

use App\Server\CustomException;
use Illuminate\Http\JsonResponse;
use Throwable;

final class ApiErrorResponse
{
    public static function fromException(Throwable $exception): JsonResponse
    {
        if ($exception instanceof CustomException) {
            return response()->json(['status' => 400, 'msg' => $exception->getMessage()]);
        }

        report($exception);

        return response()->json(['status' => 400, 'msg' => '操作失败，请稍后重试']);
    }
}
