<?php

namespace App\Http\Requests\Admin;

use App\Support\AdminRequestInput;
use Illuminate\Support\Arr;

final class ClientProfileRequest extends AdminFormRequest
{
    protected bool $deferValidationFailure = true;

    public function validationData(): array
    {
        $fields = array_keys($this->rules());

        return array_filter(Arr::only(AdminRequestInput::all($this), $fields), static fn ($value) => $value !== null);
    }

    public function rules(): array
    {
        $rules = [
            'username' => ['required', 'max:50'],
            'password' => ['nullable', 'min:6', 'max:20'],
            'sex' => ['nullable', 'in:0,1,2', 'max:20'],
            'profession' => ['nullable', 'max:50'],
            'status' => ['required', 'in:0,1,2', 'max:20'],
            'signature' => ['nullable', 'max:200'],
            'companyname' => ['nullable', 'max:50'],
            'email' => ['nullable', 'email'],
            'address1' => ['nullable', 'max:100'],
            // Keep the digit-only rule and the original string-length limit.
            'postcode' => ['nullable', 'regex:/^\d+$/', 'max:20'],
            'country' => ['nullable', 'max:50'],
            'province' => ['nullable', 'max:50'],
            'city' => ['nullable', 'max:50'],
            'phonenumber' => ['nullable', 'max:30'],
            'avatar' => ['nullable'],
            'region' => ['nullable'],
            'phone_code' => ['nullable'],
            'currency' => ['nullable'],
            'defaultgateway' => ['nullable'],
            'notes' => ['nullable'],
            'qq' => ['nullable'],
            'sale_id' => ['nullable'],
            'groupid' => ['nullable'],
            'language' => ['nullable'],
            'know_us' => ['nullable'],
            'marketing_emails_opt_in' => ['nullable'],
            'custom' => ['nullable'],
        ];

        if ($this->route()?->getActionMethod() === 'profilePost') {
            $rules += ['client_id' => ['nullable'], 'aff_id_uid' => ['nullable'], 'send_close' => ['nullable']];
        }

        return $rules;
    }

    protected function messageKeys(): array
    {
        return [
            'username.required' => '{%USERMANGE_USERNAME_REQUIRE}',
            'username.max' => '{%USERMANGE_USERNAME_MAX}',
            'sex.max' => '{%USERMANGE_SEX_MAX}',
            'profession.max' => '{%USERMANGE_PROFESSION_MAX}',
            'signature.max' => '{%USERMANGE_SINGATURE_MAX}',
            'companyname.max' => '{%USERMANGE_COMPANYNAME_MAX}',
            'email.email' => '{%USERMANGE_EMAIL}',
            'address1.max' => '{%USERMANGE_ADDRESS1_MAX}',
            'postcode.regex' => '{%USERMANGE_POSTCODE_NUMBER}',
            'postcode.max' => '{%USERMANGE_POSTCODE_MAX}',
            'country.max' => '{%USERMANGE_COUNTRY_MAX}',
            'province.max' => '{%USERMANGE_PROVINCE_MAX}',
            'city.max' => '{%USERMANGE_CITY_MAX}',
            'phonenumber.max' => '{%USERMANGE_PHONENUMBER_MAX}',
        ];
    }
}
