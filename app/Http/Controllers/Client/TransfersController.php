<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\HostTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class TransfersController
{
    public function index(Request $request, HostTransferService $service): JsonResponse
    {
        $direction = $request->query('direction', 'all');
        if (! is_string($direction) || ! in_array($direction, ['all', 'outgoing', 'incoming'], true)) {
            return response()->json(['status' => 406, 'msg' => '转移筛选参数错误']);
        }

        return response()->json(['status' => 200, 'data' => $service->listing((int) $request->attributes->get('uid'),
            $direction, max(1, $request->integer('page', 1)), max(1, min(100, $request->integer('limit', 20))))]);
    }

    public function options(Request $request, HostTransferService $service): JsonResponse
    {
        return response()->json(['status' => 200, 'data' => ['hosts' => $service->options((int) $request->attributes->get('uid'))]]);
    }

    public function recipient(Request $request, HostTransferService $service): JsonResponse
    {
        if (! is_string($request->input('account'))) {
            return response()->json(['status' => 406, 'msg' => '接收账号参数错误']);
        }

        return response()->json($service->recipient((int) $request->attributes->get('uid'), trim($request->input('account'))));
    }

    public function store(Request $request, HostTransferService $service): JsonResponse
    {
        $validator = Validator::make($request->all(), ['host_id' => 'required|integer|min:1', 'transfer_uid' => 'required|integer|min:1',
            'remarks' => 'required|string|max:255']);
        if ($validator->fails()) {
            return response()->json(['status' => 406, 'msg' => $validator->errors()->first()]);
        }
        $input = $validator->validated();

        return response()->json($service->create((int) $request->attributes->get('uid'), (int) $input['host_id'],
            (int) $input['transfer_uid'], $input['remarks']));
    }

    public function accept(Request $request, int $id, HostTransferService $service): JsonResponse
    {
        return response()->json($service->action((int) $request->attributes->get('uid'), $id, 'accept'));
    }

    public function refuse(Request $request, int $id, HostTransferService $service): JsonResponse
    {
        return response()->json($service->action((int) $request->attributes->get('uid'), $id, 'refuse'));
    }

    public function cancel(Request $request, int $id, HostTransferService $service): JsonResponse
    {
        return response()->json($service->action((int) $request->attributes->get('uid'), $id, 'cancel'));
    }
}
