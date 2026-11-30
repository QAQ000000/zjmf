<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;

final class ProductManageDownloadsRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        return AdminRequestInput::all($this);
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'regex:/^\d+$/'],
            'remdl' => ['nullable', 'regex:/^\d+$/'],
            'adddl' => ['nullable', 'regex:/^\d+$/'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'id.required' => '{%PRODUCT_ID_CANNOT_BE_EMPTY}',
            'id.regex' => '{%PRODUCT_ID_MUST_BE_A_NUMBER}',
            'remdl.regex' => '{%DISASSOCIATION_ID_MUST_BE_A_NU}',
            'adddl.regex' => '{%ASSOCIATION_ID_MUST_BE_A_NUMBE}',
        ];
    }
}
