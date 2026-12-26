<?php

namespace App\Http\Controllers\Home;

use App\Http\HostOperationRequest;
use App\Services\SecurityGroups\GroupLibrary;
use App\Services\SecurityGroups\GroupPublisher;
use App\Services\SecurityGroups\ProxyCloud;
use App\Support\ContactPermissions;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SecurityGroupController
{
    public function handle(Request $request): JsonResponse
    {
        ContactPermissions::require($request, 'products');
        $read = $request->isMethod('GET') || $request->isMethod('HEAD');
        if (! $read) {
            ContactPermissions::require($request, 'manageproducts');
        }
        try {
            $binding = ProxyCloud::binding((int) $request->attributes->get('uid'), HostOperationRequest::routeId($request));
            if ($read) {
                $data = GroupLibrary::panel($binding) + ['can_manage' => ContactPermissions::allows($request, 'manageproducts')];

                return response()->json(['status' => 200, 'data' => $data])->header('Cache-Control', 'private, no-store');
            }
            $action = $request->route('action');
            $id = HostOperationRequest::id($request->input('group_id'));
            $revision = HostOperationRequest::id($request->input('revision'));
            if ($action !== 'create' && (! $id || ! $revision)) {
                throw new DomainException('安全组参数错误');
            }
            if ($action === 'delete') {
                GroupLibrary::delete($binding, $id, $revision);
            } elseif ($action === 'create' || $action === 'save') {
                $id = GroupLibrary::save($binding, $action === 'create' ? 0 : $id, $revision, $request->only('name', 'description', 'rules'));
            } elseif (in_array($action, ['apply', 'unlink'], true)) {
                $context = $request->input('context');
                if (! is_string($context) || $context === '') {
                    throw new DomainException('请刷新主机状态');
                }
                if (! GroupPublisher::step($binding, $id, $revision, $context, $action === 'unlink')) {
                    return response()->json(['status' => 202]);
                }
            } else {
                throw new DomainException('不支持的操作');
            }

            return response()->json(['status' => 200, 'data' => ['id' => $id]]);
        } catch (DomainException $error) {
            return response()->json(['status' => 400, 'msg' => $error->getMessage()]);
        }
    }
}
