<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;

final class ProductFirstGroupRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        return AdminRequestInput::all($this);
    }

    public function rules(): array
    {
        return [
            'id' => ['nullable', 'regex:/^\d+$/'],
            'name' => ['required', 'max:255'],
            'hidden' => ['nullable'],
            'is_upstream' => ['nullable'],
            'is_resource' => ['nullable'],
            'zjmf_api_id' => ['nullable'],
            'customfields' => ['nullable', 'array'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'name.max' => '{%THE_NAME_CANNOT_EXCEED_CHARAC}',
            'customfields.array' => '自定义字段参数错误',
        ];
    }
}
