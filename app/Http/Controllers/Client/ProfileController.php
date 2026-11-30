<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\UserController;
use Illuminate\Http\JsonResponse;

final class ProfileController
{
    public function show(): JsonResponse
    {
        $response = app(UserController::class)->index();
        $data = $response->getData(true);
        // Credentials have a separate, secondary-verification-protected endpoint.
        unset($data['user']['api_password']);

        $status = (int) ($data['status'] ?? 200);
        unset($data['status'], $data['msg']);

        return response()->json(['status' => $status, 'data' => $data], $response->getStatusCode());
    }
}
