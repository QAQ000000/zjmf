<?php

namespace App\Services\AgentIntegration\Business;

use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AgentTools
{
    public const NAMES = ['list_clients', 'list_invoices', 'list_hosts', 'list_tickets', 'add_ticket_note'];

    public function __construct(
        private readonly AgentLists $lists,
        private readonly AgentTicketNotes $notes,
    ) {}

    public static function definitions(): array
    {
        $integer = ['type' => 'integer', 'minimum' => 1, 'maximum' => 4294967295];
        $timestamp = ['type' => 'integer', 'minimum' => 0, 'maximum' => 4294967295];
        $status = ['type' => 'string', 'minLength' => 1, 'maxLength' => 32];
        $pagination = [
            'page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000000, 'default' => 1],
            'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
        ];
        $creation = [
            'created_from' => $timestamp + ['description' => 'Inclusive creation time in Unix seconds.'],
            'created_to' => $timestamp + ['description' => 'Inclusive creation time in Unix seconds.'],
        ];
        $client = ['client_id' => $integer];

        return [
            'list_clients' => self::definition('UserManageController::clientList',
                'List clients by ID, status and creation date.', $pagination + $client + $creation + [
                    'status' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2],
                ]),
            'list_invoices' => self::definition('InvoiceController::index',
                'List invoices with status, totals, customer currency and key dates.', $pagination + $client + $creation + [
                    'invoice_id' => $integer, 'status' => $status,
                ]),
            'list_hosts' => self::definition('HostController::getList',
                'List customer hosts with product IDs, billing cycles, statuses and due dates.', $pagination + $client + [
                    'host_id' => $integer, 'product_id' => $integer, 'status' => $status,
                    'due_from' => $timestamp + ['description' => 'Inclusive due time in Unix seconds.'],
                    'due_to' => $timestamp + ['description' => 'Inclusive due time in Unix seconds.'],
                ]),
            'list_tickets' => self::definition('TicketController::getList',
                'List ticket numbers, departments, statuses, priorities and key dates.', $pagination + $client + $creation + [
                    'ticket_id' => $integer, 'department_id' => $integer, 'status' => $integer,
                ]),
            'add_ticket_note' => self::definition('TicketController::addNote',
                'Add one internal plain-text note to a ticket. The customer is not notified.', [
                    'ticket_id' => $integer,
                    'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
                    'idempotency_key' => [
                        'type' => 'string', 'minLength' => 1, 'maxLength' => 64,
                        'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]{0,63}$',
                        'description' => 'Reuse this key on retries of the exact same note.',
                    ],
                ], ['ticket_id', 'content', 'idempotency_key']),
        ];
    }

    public function allowed(object $credential, string $tool): bool
    {
        return $this->authorizedAdmin($credential, $tool) !== null;
    }

    public function execute(object $credential, string $tool, array $inputs, string $ip, string $requestId): array
    {
        $admin = $this->authorizedAdmin($credential, $tool);
        if ($admin === null) {
            throw new ToolFailure('forbidden', '当前凭据无权调用此工具。');
        }

        $inputs = $this->validate($tool, $inputs);

        return $tool === 'add_ticket_note'
            ? $this->notes->add($credential, $admin, $inputs, $ip, $requestId)
            : $this->lists->read($tool, $admin, $inputs);
    }

    private static function definition(string $action, string $description, array $properties, array $required = []): array
    {
        return [
            'permission' => 'app\\admin\\controller\\'.$action,
            'description' => $description,
            'schema' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
        ];
    }

    private function authorizedAdmin(object $credential, string $tool): ?array
    {
        $permission = self::definitions()[$tool]['permission'] ?? null;
        $adminId = (int) $credential->admin_id;
        if ($permission === null || !in_array($tool, $credential->tools, true) || !AdminAccess::allows($adminId, $permission)) {
            return null;
        }

        $admin = DB::table('user')->where('id', $adminId)->where('user_type', 1)->where('user_status', 1)
            ->first(['id', 'user_login', 'is_sale', 'only_mine', 'cat_ownerless']);

        return $admin === null ? null : (array) $admin;
    }

    private function validate(string $tool, array $inputs): array
    {
        $schema = self::definitions()[$tool]['schema'];
        if (array_diff_key($inputs, $schema['properties'])) {
            throw ValidationException::withMessages(['arguments' => '包含不支持的参数。']);
        }

        $rules = [];
        foreach ($schema['properties'] as $name => $definition) {
            $presence = in_array($name, $schema['required'], true) ? ['required'] : ['sometimes', 'required'];
            $rules[$name] = $definition['type'] === 'integer'
                ? [...$presence, 'integer:strict', 'min:'.$definition['minimum'], 'max:'.$definition['maximum']]
                : [...$presence, 'string', 'min:'.$definition['minLength'], 'max:'.$definition['maxLength']];
            if (isset($definition['pattern'])) {
                $rules[$name][] = 'regex:/'.$definition['pattern'].'/D';
            }
        }
        $validated = Validator::make($inputs, $rules)->validate();
        foreach (['created', 'due'] as $date) {
            if (isset($validated[$date.'_from'], $validated[$date.'_to']) && $validated[$date.'_from'] > $validated[$date.'_to']) {
                throw ValidationException::withMessages([$date.'_to' => '结束时间不得早于开始时间。']);
            }
        }

        return $validated;
    }
}
