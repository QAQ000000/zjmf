<?php

namespace App\Http\Middleware;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Verify SPA contact principals before the parent middleware runs hooks or actions. */
trait ValidatesClientContact
{
    protected function attachUserToRequest(Request $request, array $res): void
    {
        parent::attachUserToRequest($request, $res);
        $contactId = (int) $request->attributes->get('contactid', 0);
        if ($contactId === 0) {
            return;
        }
        $permissions = DB::table('contacts')->where('id', $contactId)->where('uid', (int) $request->attributes->get('uid'))
            ->where('status', 1)->value('permissions');
        if (! is_string($permissions)) {
            throw new HttpResponseException(response()->json(['status' => 403, 'msg' => 'Contact is unavailable'], 403));
        }
        $request->attributes->set('client_contact_permissions', array_map('trim', explode(',', $permissions)));
    }
}
