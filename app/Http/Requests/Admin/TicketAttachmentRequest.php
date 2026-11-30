<?php

namespace App\Http\Requests\Admin;

final class TicketAttachmentRequest extends TicketFormRequest
{
    public function validationData(): array
    {
        return $this->isMethod('POST') ? $this->bodyData() : $this->query();
    }

    public function rules(): array
    {
        return [
            'id' => ['required'],
            'type' => ['required', 'in:r,n,t'],
            'index' => ['required', 'regex:/^\d+$/'],
        ];
    }

    protected function messageKeys(): array
    {
        return [
            'id.required' => '{%ID_ERROR}',
            'type.required' => '{%TYPE_ERROR}',
            'type.in' => '{%TYPE_ERROR}',
            'index.required' => $this->isMethod('POST')
                ? '{%TICKET_ATTACHMENT_DELETE_EMPTY}'
                : '{%TICKET_ATTACHMENT_DOWNLOAD_EMPTY}',
            'index.regex' => '{%TICKET_ATTACHMENT_ERROR}',
        ];
    }
}
