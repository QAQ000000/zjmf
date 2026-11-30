<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class TicketFormRequest extends FormRequest
{
    protected $stopOnFirstFailure = true;

    abstract protected function messageKeys(): array;

    public function messages(): array
    {
        return array_map(static function (string $message): string {
            return preg_match('/^\{%([A-Za-z0-9_]+)\}$/D', $message, $matches)
                ? lang($matches[1])
                : $message;
        }, $this->messageKeys());
    }

    protected function bodyData(): array
    {
        $body = $this->request->all();

        return $body === [] && $this->isJson() ? $this->json()->all() : $body;
    }

    protected function failedValidation(Validator $validator): void
    {
        $result = jsonrule(['status' => 406, 'msg' => $validator->errors()->first()]);

        throw new HttpResponseException(is_array($result) ? response()->json($result) : $result);
    }
}
