<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;

final class ProductDownloadFileRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        return AdminRequestInput::all($this);
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'regex:/^\d+$/'],
            'catid' => ['required', 'regex:/^\d+$/'],
            'title' => ['required', 'max:255'],
            'description' => ['nullable', 'max:255'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'id.required' => '{%PRODUCT_ID_CANNOT_BE_EMPTY}',
            'id.regex' => '{%PRODUCT_ID_MUST_BE_A_NUMBER}',
            'catid.required' => '{%GROUP_NAME_CANNOT_BE_EMPTY}',
            'catid.regex' => '{%GROUP_ID_MUST_BE_A_NUMBER}',
            'title.required' => '{%THE_TITLE_NOT_EMPTY}',
            'title.max' => '{%THE_TITLE_CANNOT_EXCEED_CHARA}',
            'title.description' => '{%DESCRIPTION_CANNOT_EXCEED__CHA}',
        ];
    }
}
