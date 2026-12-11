<?php

namespace App\Services\AgentIntegration\Business;

use App\Services\AgentIntegration\ManagementSchema;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use stdClass;

final class AgentTools
{
    public function __construct(
        private readonly AgentLists $lists,
        private readonly AgentTicketNotes $notes,
        private readonly AgentToolOperations $operations,
        private readonly SchemaValidator $validator,
    ) {}

    public static function definitions(): array
    {
        static $definitions;

        return $definitions ??= self::initialTools() + CatalogTools::definitions() + ContentTools::definitions();
    }

    private static function initialTools(): array
    {
        $integer = ToolDefinition::id();
        $timestamp = ['type' => 'integer', 'minimum' => 0, 'maximum' => 4294967295];
        $status = ['type' => 'string', 'minLength' => 1, 'maxLength' => 32];
        $pagination = ToolDefinition::pagination();
        $creation = [
            'created_from' => $timestamp + ['description' => 'Inclusive creation time in Unix seconds.'],
            'created_to' => $timestamp + ['description' => 'Inclusive creation time in Unix seconds.'],
        ];
        $client = ['client_id' => $integer];

        return [
            'list_clients' => ToolDefinition::make('UserManageController::clientList', '客户查询',
                'List clients by ID, status and creation date.', $pagination + $client + $creation + [
                    'status' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 2],
                ], resourceKey: 'client_id'),
            'list_invoices' => ToolDefinition::make('InvoiceController::index', '账单查询',
                'List invoices with status, totals, customer currency and key dates.', $pagination + $client + $creation + [
                    'invoice_id' => $integer, 'status' => $status,
                ], resourceKey: 'invoice_id'),
            'list_hosts' => ToolDefinition::make('HostController::getList', '主机查询',
                'List customer hosts with product IDs, billing cycles, statuses and due dates.', $pagination + $client + [
                    'host_id' => $integer, 'product_id' => $integer, 'status' => $status,
                    'due_from' => $timestamp + ['description' => 'Inclusive due time in Unix seconds.'],
                    'due_to' => $timestamp + ['description' => 'Inclusive due time in Unix seconds.'],
                ], resourceKey: 'host_id'),
            'list_tickets' => ToolDefinition::make('TicketController::getList', '工单查询',
                'List ticket numbers, departments, statuses, priorities and key dates.', $pagination + $client + $creation + [
                    'ticket_id' => $integer, 'department_id' => $integer, 'status' => $integer,
                ], resourceKey: 'ticket_id'),
            'add_ticket_note' => ToolDefinition::make('TicketController::addNote', '添加工单内部备注',
                'Add one internal plain-text note to a ticket. The customer is not notified.', [
                    'ticket_id' => $integer,
                    'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
                ], ['ticket_id', 'content'], 'ticket_id', write: true),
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
        $definition = self::definitions()[$tool];
        $permissionBy = $definition['permission_by'];
        if ($permissionBy !== []) {
            $rule = $permissionBy['cases'][$inputs[$permissionBy['selector']] ?? ''] ?? null;
            if ($rule === null || !AdminAccess::allows((int) $admin['id'], $rule)) {
                throw new ToolFailure('forbidden', '当前凭据无权编辑或读取此类型。');
            }
        }

        if ($tool === 'add_ticket_note') {
            return $this->notes->add($credential, $admin, $inputs, $ip, $requestId);
        }
        if (in_array($tool, ['create_article', 'update_article'], true) && !ManagementSchema::articlesWritable()) {
            throw new ToolFailure('upgrade_required', '请先应用文章管理迁移。');
        }

        $service = match (true) {
            isset(CatalogTools::definitions()[$tool]) => CatalogTools::class,
            isset(ContentTools::definitions()[$tool]) => ContentTools::class,
            default => null,
        };
        if ($service === null) {
            return $this->lists->read($tool, $admin, $inputs);
        }
        $apply = fn (array $arguments): array => app($service)->execute($tool, $arguments, $admin);

        return $definition['write']
            ? $this->operations->run($credential, $tool, $inputs, $ip, $requestId, $apply)
            : $apply($inputs);
    }

    private function authorizedAdmin(object $credential, string $tool): ?array
    {
        $definition = self::definitions()[$tool] ?? [];
        $permission = $definition['permission'] ?? null;
        $adminId = (int) $credential->admin_id;
        if ($permission === null || !in_array($tool, $credential->tools, true) || !AdminAccess::allows($adminId, $permission)
            || ($definition['write'] && $tool !== 'add_ticket_note' && !ManagementSchema::operationsAvailable())) {
            return null;
        }

        $admin = DB::table('user')->where('id', $adminId)->where('user_type', 1)->where('user_status', 1)
            ->first(['id', 'user_login', 'is_sale', 'only_mine', 'cat_ownerless']);

        return $admin === null ? null : (array) $admin;
    }

    private function validate(string $tool, array $inputs): array
    {
        if ($this->validator->validateAgainstJsonSchema((object) $inputs, self::definitions()[$tool]['schema']) !== []) {
            throw ValidationException::withMessages(['arguments' => '参数与工具定义不符。']);
        }
        $validated = self::normalize($inputs);
        if (isset($validated['idempotency_key']) && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,63}\z/', $validated['idempotency_key'])) {
            throw ValidationException::withMessages(['idempotency_key' => '幂等键格式不正确。']);
        }
        if ($tool === 'add_ticket_note' && trim($validated['content']) === '') {
            throw ValidationException::withMessages(['content' => '备注内容不能为空。']);
        }
        foreach (['created', 'due'] as $date) {
            if (isset($validated[$date.'_from'], $validated[$date.'_to']) && $validated[$date.'_from'] > $validated[$date.'_to']) {
                throw ValidationException::withMessages([$date.'_to' => '结束时间不得早于开始时间。']);
            }
        }

        return $validated;
    }

    private static function normalize(array $input): array
    {
        return array_map(static function (mixed $value): mixed {
            if (is_float($value)) {
                throw ValidationException::withMessages(['arguments' => '整数参数必须以整数传递。']);
            }

            return is_array($value) || $value instanceof stdClass ? self::normalize((array) $value) : $value;
        }, $input);
    }
}
