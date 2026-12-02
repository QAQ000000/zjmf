<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ContactPermissions
{
    public static function allows(Request $request, string $permission): bool
    {
        $contactId = (int) $request->attributes->get('contactid', 0);
        if ($contactId === 0) {
            return true;
        }

        $uid = (int) $request->attributes->get('uid', 0);
        $permissions = $uid > 0 && $contactId > 0
            ? ThinkDbBridge::name('contacts')->where('id', $contactId)->where('uid', $uid)
                ->where('status', 1)->value('permissions')
            : null;

        return is_string($permissions) && in_array($permission, array_map('trim', explode(',', $permissions)), true);
    }

    public static function require(Request $request, string $permission): void
    {
        if (!self::allows($request, $permission)) {
            throw new HttpResponseException(self::denied());
        }
    }

    public static function denied(): JsonResponse
    {
        return response()->json(['status' => 403, 'msg' => 'This contact does not have permission for this action']);
    }
}
