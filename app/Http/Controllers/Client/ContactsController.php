<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\ContactsController as LegacyContactsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ContactsController
{
    private const FIELDS = ['username', 'sex', 'avatar', 'companyname', 'email', 'country', 'province', 'city', 'region',
        'address1', 'address2', 'postcode', 'phonenumber', 'generalemails', 'invoiceemails', 'productemails', 'supportemails', 'status'];

    public function index(Request $request): mixed
    {
        $uid = (int) $request->attributes->get('uid');
        $list = DB::table('contacts')->where('uid', $uid)->orderBy('id')->get(['id', 'username', 'email', 'status'])
            ->map(static fn ($row) => (array) $row)->all();
        $cid = $request->integer('cid', (int) ($list[0]['id'] ?? 0));
        $row = $cid > 0 ? DB::table('contacts')->where('uid', $uid)->where('id', $cid)->first(['id', 'permissions', ...self::FIELDS]) : null;
        $contact = $row === null ? null : (array) $row;
        if ($contact !== null) {
            $contact['permissions_arr'] = array_values(array_filter(array_map('trim', explode(',', $contact['permissions']))));
        }

        return response()->json(['status' => 200, 'data' => ['contact_list' => $list, 'contact_data' => $contact,
            'cid' => $contact['id'] ?? 0, 'permissions' => config('contact_permissions', [])]]);
    }

    public function save(Request $request): mixed
    {
        $cid = $request->integer('cid');
        $current = $cid > 0 ? DB::table('contacts')->where('uid', (int) $request->attributes->get('uid'))->where('id', $cid)->first(self::FIELDS) : null;
        if ($cid > 0 && $current === null) {
            return response()->json(['status' => 400, 'msg' => '联系人不存在']);
        }
        $defaults = array_fill_keys(self::FIELDS, '');
        foreach (['sex', 'postcode', 'generalemails', 'invoiceemails', 'productemails', 'supportemails', 'status'] as $field) {
            $defaults[$field] = 0;
        }
        $data = array_replace($defaults, $current === null ? [] : (array) $current,
            $request->only(['cid', 'password', 'permissions', 'wechat_id', ...self::FIELDS]));
        $request->replace($data);

        return app()->call([app(LegacyContactsController::class), 'save']);
    }

    public function delete(Request $request): mixed
    {
        $request->replace(['cid' => $request->input('cid', 0)]);

        return app()->call([app(LegacyContactsController::class), 'delete']);
    }
}
