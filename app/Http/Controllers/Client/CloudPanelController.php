<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\CloudPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CloudPanelController
{
    public function show(Request $request, int $id, string $section, CloudPanel $panel): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $panel->show($request, $id, $section)]);
    }

    public function rules(Request $request, int $id, int $group, CloudPanel $panel): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => $panel->rules($request, $id, $group)]);
    }

    public function action(Request $request, int $id, string $action, CloudPanel $panel): JsonResponse
    {
        return response()->json($panel->action($request, $id, $action));
    }
}
