<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ContactPermissions
{
    public const DASHBOARD = ['profile', 'products', 'manageproducts', 'orders', 'invoices', 'tickets', 'affiliates', 'contacts', 'emails'];

    /** A single check accepts any listed permission. Require separate checks when all are needed. */
    public static function allows(Request $request, string $permission, string ...$alternatives): bool
    {
        $contactId = (int) $request->attributes->get('contactid', 0);
        if ($contactId === 0) {
            return true;
        }

        $uid = (int) $request->attributes->get('uid', 0);
        if ($uid <= 0 || $contactId <= 0) {
            return false;
        }

        $granted = app(SiteDataCache::class)->remember("contact_permissions:$uid:$contactId", static function () use ($uid, $contactId): array {
            $permissions = ThinkDbBridge::name('contacts')->where('id', $contactId)->where('uid', $uid)
                ->where('status', 1)->value('permissions');

            return is_string($permissions) ? array_filter(array_map('trim', explode(',', $permissions))) : [];
        });

        return (bool) array_intersect([$permission, ...$alternatives], $granted);
    }

    public static function require(Request $request, string $permission, string ...$alternatives): void
    {
        if (!self::allows($request, $permission, ...$alternatives)) {
            throw new HttpResponseException(self::denied());
        }
    }

    public static function denied(): JsonResponse
    {
        return response()->json(['status' => 403, 'msg' => 'This contact does not have permission for this action']);
    }
}
