<?php

namespace App\Http\Controllers\Client;

use App\Services\Client\SslPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

final class SslController
{
    public function show(Request $request, int $id, SslPanel $ssl): Response
    {
        return response()->json(['status' => 200, 'data' => $ssl->read((int) $request->attributes->get('uid'), $id)]);
    }

    public function action(Request $request, int $id, string $action, SslPanel $ssl): Response
    {
        if (! in_array($action, SslPanel::ACTIONS, true)) {
            return response()->json(['status' => 404, 'msg' => 'SSL 操作不存在'], 404);
        }
        $rules = [];
        foreach (['used_domainNames', 'domainNames', 'csr_text', 'lastname', 'firstname', 'position', 'email', 'telephone',
            'orgName', 'company_phone', 'creditCode', 'country', 'province', 'locality', 'address', 'postalCode', 'joiCountry',
            'joiProvince', 'joiLocality', 'registryAddr', 'dateOfIncorporation', 'domainName'] as $key) {
            $rules[$key] = 'sometimes|nullable|string|max:'.(in_array($key, ['domainNames', 'csr_text'], true) ? 30000 : 1000);
        }
        if ($action === 'issue') {
            $rules['used_domainNames'] = 'required|string|max:255';
            $rules['email'] = 'required|email|max:254';
            $rules['lastname'] = $rules['firstname'] = $rules['telephone'] = 'required|string|max:100';
            $rules['is_csr'] = 'required|in:0,1';
            $rules['csr_text'] = 'required_if:is_csr,1|nullable|string|max:30000';
        }
        if ($action === 'replaceDcvMethod') {
            $rules['verifyMethod'] = 'required|in:dns,file,email';
        }
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json(['status' => 406, 'msg' => $validator->errors()->first()]);
        }

        return response()->json($ssl->action((int) $request->attributes->get('uid'), $id, $action, $request, $validator->validated()));
    }

    public function download(Request $request, int $id, SslPanel $ssl): Response
    {
        return $ssl->download((int) $request->attributes->get('uid'), $id);
    }
}
