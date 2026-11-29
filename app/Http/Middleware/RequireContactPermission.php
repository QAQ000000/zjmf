<?php

namespace App\Http\Middleware;

use App\Support\ThinkDbBridge;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireContactPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $contactId = (int) $request->attributes->get('contactid', 0);
        if ($contactId === 0) {
            return $next($request);
        }

        $uid = (int) $request->attributes->get('uid', 0);
        $permissions = $uid > 0 && $contactId > 0
            ? ThinkDbBridge::name('contacts')->where('id', $contactId)->where('uid', $uid)
                ->where('status', 1)->value('permissions')
            : null;
        if (!is_string($permissions) || !in_array($permission, array_map('trim', explode(',', $permissions)), true)) {
            return response()->json(['status' => 403, 'msg' => 'This contact does not have permission for this action']);
        }

        return $next($request);
    }
}
