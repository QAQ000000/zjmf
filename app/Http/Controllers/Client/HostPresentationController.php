<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\OpenApi\HostController;
use App\Services\Client\HostPresentation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HostPresentationController
{
    public function show(Request $request, int $id, HostPresentation $presentation): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $presentation->show($request, $id)]);
    }

    public function panel(Request $request, int $id): mixed
    {
        // The route selects the host; submitted id/nat parameters cannot select another representation.
        $request->query->remove('id');
        $request->query->remove('nat');

        return app(HostController::class)->modulePresentation();
    }
}
