<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;
use Illuminate\Support\Facades\Validator;

final class ProductCreateRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        return AdminRequestInput::all($this);
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:'.getProductTypeString()],
            'gid' => ['required', 'regex:/^\d+$/'],
            'productname' => ['required', 'max:255'],
            'ptype' => ['nullable'],
            'upstream_price_value' => ['nullable'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'type.required' => '{%PRODUCT_TYPE_CANNOT_BE_EMPTY}',
            'type.in' => '{%WRONG_PRODUCT_TYPE}',
            'gid.required' => '{%PRODUCT_GROUP_CANNOT_BE_EMPTY}',
            'gid.regex' => '{%PRODUCT_GROUP_MUST_BE_A_NUMBER}',
            'productname.required' => '{%PRODUCT_NAME_CANNOT_BE_EMPTY}',
            'productname.max' => '{%PRODUCT_NAME_CANNOT_EXCEED_CH}',
        ];
    }

    public function importValidator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($data, $this->rules(), $this->messages())->stopOnFirstFailure();
    }
}
