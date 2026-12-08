<?php

namespace App\Http\Controllers\Bots;

use App\Services\Bots\BotTransportException;
use InvalidArgumentException;

trait BotResponses
{
    private function respond(callable $operation)
    {
        try {
            return response()->json(['status' => 200, 'data' => $operation()]);
        } catch (InvalidArgumentException|BotTransportException $error) {
            return response()->json(['status' => 400, 'msg' => $error->getMessage()]);
        }
    }
}
