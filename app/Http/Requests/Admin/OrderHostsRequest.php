<?php

namespace App\Http\Requests\Admin;

final class OrderHostsRequest extends AdminFormRequest
{
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'between:1,200'],
            'zjmf_api_id' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function orderId(): int
    {
        return (int) $this->validated('id');
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', 20);
    }
}
