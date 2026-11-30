<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class AdminFormRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    protected bool $deferValidationFailure = false;

    public function messages(): array
    {
        return array_map(static function (string $message): string {
            return preg_match('/^\{%([A-Za-z0-9_]+)\}$/D', $message, $matches)
                ? lang($matches[1])
                : $message;
        }, $this->messageKeys());
    }

    protected function messageKeys(): array
    {
        return [];
    }

    public function validationError(): ?string
    {
        $error = $this->getValidatorInstance()->errors()->first();

        return $error === '' ? null : $error;
    }

    protected function failedValidation(Validator $validator): void
    {
        // Some actions must check scope or a plugin result before returning a field error.
        if (!$this->deferValidationFailure) {
            $this->validationResponse(406, $validator->errors()->first());
        }
    }

    protected function validationResponse(int $status, string $message): never
    {
        $result = jsonrule(['status' => $status, 'msg' => $message]);

        throw new HttpResponseException(is_array($result) ? response()->json($result) : $result);
    }
}
