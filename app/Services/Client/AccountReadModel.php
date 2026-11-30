<?php

namespace App\Services\Client;

use App\Services\Logic\Currencies;
use App\Support\ClientRequestRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountReadModel
{
    public function __construct(private ClientBootstrap $bootstrap, private Currencies $currencies) {}

    public function dashboard(Request $request): array
    {
        $uid = (int) $request->attributes->get('uid');
        $permissions = $this->bootstrap->permissions($request);
        $data = ['hosts' => null, 'tickets' => null, 'unpaid' => null, 'balance' => null,
            'currency' => $this->currencies->getUserCurrency($uid), 'unread' => $this->bootstrap->unread($uid)];
        if (in_array('products', $permissions, true)) {
            $data['hosts'] = DB::table('host')->where('uid', $uid)->where('domainstatus', '<>', 'Cancelled')
                ->selectRaw('domainstatus AS status, COUNT(*) AS total')->groupBy('domainstatus')
                ->get()->map(static fn ($row) => ['status' => $row->status, 'total' => (int) $row->total])->all();
        }
        if (in_array('tickets', $permissions, true)) {
            $data['tickets'] = DB::table('ticket')->where('uid', $uid)->whereNotIn('status', [1, 4])->count();
        }
        if (in_array('invoices', $permissions, true)) {
            $unpaid = DB::table('invoices')->where('uid', $uid)->where('delete_time', 0)->where('is_delete', 0)
                ->where('status', 'Unpaid')->where('type', '<>', 'recharge')
                ->selectRaw('COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount')->first();
            $data['unpaid'] = ['total' => (int) $unpaid->total, 'amount' => (string) $unpaid->amount];
            $data['balance'] = (string) (ClientRequestRecord::read($uid)['credit'] ?? '0.00');
        }

        return $data;
    }

    public function invoices(Request $request): array
    {
        [$page, $limit] = $this->pagination($request);
        $query = DB::table('invoices')->where('uid', (int) $request->attributes->get('uid'))
            ->where('delete_time', 0)->where('is_delete', 0);
        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }
        $keyword = $request->query('keywords', '');
        if (is_string($keyword) && $keyword !== '') {
            $query->where(fn ($q) => $q->where('id', 'like', '%'.$keyword.'%')->orWhere('invoice_num', 'like', '%'.$keyword.'%'));
        }
        $order = $request->query('order', 'id');
        $order = in_array($order, ['id', 'subtotal', 'total', 'paid_time', 'due_time', 'status', 'create_time', 'type'], true) ? $order : 'id';
        $sort = $request->query('sort') === 'asc' ? 'asc' : 'desc';
        $total = (clone $query)->count();
        $list = $query->orderBy($order, $sort)->orderByDesc('id')->forPage($page, $limit)
            ->get(['id', 'invoice_num', 'create_time', 'due_time', 'paid_time', 'subtotal', 'total', 'credit', 'status', 'payment', 'type', 'use_credit_limit'])
            ->map(static fn ($row) => (array) $row)->all();

        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit,
            'currency' => $this->currencies->getUserCurrency((int) $request->attributes->get('uid'))];
    }

    public function messages(Request $request): array
    {
        $this->bootstrap->permissions($request);
        [$page, $limit] = $this->pagination($request);
        $uid = (int) $request->attributes->get('uid');
        $query = DB::table('system_message')->where('uid', $uid)->where('delete_time', 0);
        $type = $request->integer('type');
        if (in_array($type, [1, 2, 3, 4], true)) {
            $query->where('type', $type);
        }
        $total = (clone $query)->count();
        $list = $query->orderByDesc('id')->forPage($page, $limit)
            ->get(['id', 'title', 'content', 'type', 'create_time', 'read_time'])
            ->map(static fn ($row) => (array) $row)->all();

        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit, 'unread' => $this->bootstrap->unread($uid)];
    }

    private function pagination(Request $request): array
    {
        return [max(1, min($request->integer('page', 1), 1000000)), max(1, min($request->integer('limit', 20), 100))];
    }
}
