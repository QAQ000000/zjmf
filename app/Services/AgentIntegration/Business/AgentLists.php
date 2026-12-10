<?php

namespace App\Services\AgentIntegration\Business;

use app\admin\model\TicketDepartmentAdminModel;
use App\Services\Logic\Currencies;
use App\Support\AdminClientScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AgentLists
{
    public function read(string $tool, array $admin, array $filters): array
    {
        [$table, $alias, $clientId, $fields, $filterColumns] = match ($tool) {
            'list_clients' => ['clients', 'c', null, [
                'c.id', 'c.status', 'c.groupid as group_id', 'c.create_time as created_at',
            ], ['client_id' => 'c.id', 'status' => 'c.status', 'created' => 'c.create_time']],
            'list_invoices' => ['invoices', 'i', 'i.uid', [
                'i.id', 'i.uid as client_id', 'i.status', 'i.type', 'i.subtotal', 'i.total', 'cu.code as currency',
                'i.create_time as created_at', 'i.due_time as due_at', 'i.paid_time as paid_at',
            ], ['invoice_id' => 'i.id', 'client_id' => 'i.uid', 'status' => 'i.status', 'created' => 'i.create_time']],
            'list_hosts' => ['host', 'h', 'h.uid', [
                'h.id', 'h.uid as client_id', 'h.productid as product_id', 'h.domainstatus as status',
                'h.billingcycle as billing_cycle', 'h.regdate as activated_at', 'h.nextduedate as due_at',
            ], ['host_id' => 'h.id', 'client_id' => 'h.uid', 'product_id' => 'h.productid', 'status' => 'h.domainstatus', 'due' => 'h.nextduedate']],
            'list_tickets' => ['ticket', 't', 't.uid', [
                't.id', 't.tid as number', 't.uid as client_id', 't.dptid as department_id', 't.status',
                't.priority', 't.create_time as created_at', 't.last_reply_time as last_reply_at',
            ], ['ticket_id' => 't.id', 'client_id' => 't.uid', 'department_id' => 't.dptid', 'status' => 't.status', 'created' => 't.create_time']],
        };

        $query = DB::table($table.' as '.$alias);
        $restrictsClients = AdminClientScope::restricts($admin);
        if ($clientId !== null && ($restrictsClients || $tool === 'list_invoices')) {
            $query->leftJoin('clients as c', 'c.id', '=', $clientId);
            if ($restrictsClients) {
                $query->whereNotNull('c.id');
            }
        }
        AdminClientScope::apply($query, $admin, 'c.sale_id');

        if ($tool === 'list_invoices') {
            $query->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency')->where('i.delete_time', 0);
        }
        if ($tool === 'list_hosts' && (isset($filters['due_from']) || isset($filters['due_to']))) {
            $query->where('h.nextduedate', '>', 0);
        }
        if ($tool === 'list_tickets') {
            $departments = (new TicketDepartmentAdminModel)->getAllow((int) $admin['id']);
            $query->where('t.merged_ticket_id', 0)->whereIn('t.dptid', $departments);
        }
        $this->applyFilters($query, $filters, $filterColumns);

        $page = $filters['page'] ?? 1;
        $perPage = $filters['per_page'] ?? 20;
        $total = $query->count();
        $rows = $query->orderByDesc($alias.'.id')->forPage($page, $perPage)->get($fields);

        if ($tool === 'list_invoices') {
            $default = $rows->contains(static fn (object $row): bool => $row->currency === null)
                ? (app(Currencies::class)->findDefault()['code'] ?? null) : null;
            foreach ($rows as $row) {
                $row->currency ??= $default;
                $row->subtotal = bcadd((string) $row->subtotal, '0', 2);
                $row->total = bcadd((string) $row->total, '0', 2);
            }
        }

        return ['items' => $rows->all(), 'page' => $page, 'per_page' => $perPage, 'total' => $total];
    }

    private function applyFilters(Builder $query, array $filters, array $columns): void
    {
        foreach ($columns as $name => $column) {
            if (isset($filters[$name])) {
                $query->where($column, $filters[$name]);
            }
            if (isset($filters[$name.'_from'])) {
                $query->where($column, '>=', $filters[$name.'_from']);
            }
            if (isset($filters[$name.'_to'])) {
                $query->where($column, '<=', $filters[$name.'_to']);
            }
        }
    }
}
