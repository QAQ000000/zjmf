<?php

namespace App\Http\Requests\Admin;

final class TicketStoreRequest extends TicketFormRequest
{
    public function validationData(): array
    {
        return $this->bodyData();
    }

    public function rules(): array
    {
        return [
            'title' => ['required'],
            'dptid' => ['required'],
            'priority' => ['nullable', 'in:high,medium,low'],
            'content' => ['required', 'min:0', 'max:10000'],
            'email' => ['nullable', 'email'],
            'uid' => ['nullable'],
            'name' => ['nullable'],
            'send' => ['nullable'],
            'cc' => ['nullable'],
            'attachment' => ['nullable'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'title.required' => '{%TICKET_TITLE_EMPTY}',
            'dptid.required' => '{%TICKET_DEPARTMENT_EMPTY}',
            'priority.in' => '{%TICKET_PRIORITY_ERROR}',
            'content.required' => '{%TICKET_CONTENT_EMPTY}',
            'email.email' => '{%EMAIL_FORMAT_ERROR}',
        ];
    }
}
