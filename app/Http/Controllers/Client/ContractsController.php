<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Home\ContractController;
use Illuminate\Http\Exceptions\HttpResponseException;

/** Keep legacy PDF/signature workflows behind explicit, feature-gated JSON actions. */
final class ContractsController
{
    public function index(): mixed
    {
        return $this->controller()->contractList();
    }

    public function hosts(): mixed
    {
        return $this->controller()->host();
    }

    public function store(): mixed
    {
        return $this->controller()->contractCreate();
    }

    public function show(): mixed
    {
        return $this->controller()->contract();
    }

    public function signature(): mixed
    {
        return $this->controller()->contractSign();
    }

    public function download(): mixed
    {
        return $this->controller()->download();
    }

    public function sign(): mixed
    {
        return $this->controller()->contractPost();
    }

    public function cancel(): mixed
    {
        return $this->controller()->cancel();
    }

    public function destroy(): mixed
    {
        return $this->controller()->delete();
    }

    private function controller(): ContractController
    {
        if (! configuration('contract_open') || ! getEdition()) {
            throw new HttpResponseException(response()->json(['status' => 400, 'msg' => '合同功能未开启']));
        }
        $request = request();
        $request->merge(array_replace(['start_time' => 0, 'end_time' => 0, 'hid' => 0, 'tplid' => 0], $request->all()));
        if ($request->route('id') !== null) {
            $request->merge(['id' => $request->route('id')]);
        }
        $_SERVER['HTTP_USER_AGENT'] ??= $request->userAgent() ?: 'ZJMF client';

        return app(ContractController::class);
    }
}
