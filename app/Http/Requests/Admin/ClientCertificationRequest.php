<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;

final class ClientCertificationRequest extends AdminFormRequest
{
    protected bool $deferValidationFailure = true;

    public function validationData(): array
    {
        $input = AdminRequestInput::all($this);
        $data = ['client_id' => $input['client_id'] ?? null];

        foreach (['idcard', 'real_name', 'card_type', 'company_name', 'company_organ_code'] as $field) {
            $value = $input[$field] ?? '';
            $data[$field] = is_scalar($value) ? htmlspecialchars(trim((string) $value)) : $value;
        }

        return $data;
    }

    public function rules(): array
    {
        $rules = [
            'idcard' => ['required', 'string'],
            'real_name' => ['required', 'string', 'max:24'],
            'client_id' => ['nullable'],
            'card_type' => ['nullable', 'string'],
        ];

        if ($this->route()?->getActionMethod() === 'certifiCompanyModify') {
            $rules += [
                'company_name' => ['required', 'string', 'max:50'],
                'company_organ_code' => ['required', 'regex:/^\d+$/', 'max:100'],
            ];
        }

        return $rules;
    }

    protected function messageKeys(): array
    {
        return [
            'idcard.required' => '身份证必填',
            'real_name.required' => '姓名必填',
            'real_name.max' => '姓名不能超过24个字符',
            'company_name.required' => '公司名称必填',
            'company_name.max' => '公司名称不超过50个字符',
            'company_organ_code.required' => '营业执照号码不能为空',
            'company_organ_code.regex' => '营业执照号码为数字',
            'company_organ_code.max' => '营业执照号码不超过100个字符',
        ];
    }
}
