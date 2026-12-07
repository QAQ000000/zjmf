<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;

final class ProductGroupRequest extends AdminFormRequest
{
    public function validationData(): array
    {
        return \App\Services\Catalog\PublicationSettings::requestData(AdminRequestInput::all($this));
    }

    public function rules(): array
    {
        return [
            'id' => ['nullable', 'regex:/^\d+$/'],
            'name' => ['required', 'max:255'],
            'headline' => ['nullable', 'max:255'],
            'tagline' => ['nullable', 'max:255'],
            'type' => ['required', 'regex:/^\d+$/'],
            'order_frm_tpl' => ['required'],
            'gid' => ['required', 'regex:/^\d+$/'],
            'tpl_type' => ['required', 'in:default,custom'],
            'gateways' => ['nullable'],
            'hidden' => ['nullable'],
            'alias' => ['nullable'],
            'is_upstream' => ['nullable'],
            'is_resource' => ['nullable'],
            'zjfm_api_id' => ['nullable'],
            'customfields' => ['nullable', 'array'],
        ] + \App\Services\Catalog\PublicationSettings::rules('group');
    }

    protected function messageKeys(): array
    {
        return [
            'name.max' => '{%THE_NAME_CANNOT_EXCEED_CHARAC}',
            'headline.max' => '{%PRODUCT_GROUP_TITLE_CANNOT_EXC}',
            'tagline.max' => '{%PRODUCT_GROUP_SLOGAN_CANNOT_EX}',
            'order_frm_tpl.required' => '{%ORDER_FORM_TEMPLATE_CANNOT_BE}',
            'gid.required' => '一级分组不能为空',
            'customfields.array' => '自定义字段参数错误',
        ];
    }
}
