<?php

namespace App\Services\Client;

use App\Services\Logic\Currencies;
use App\Services\Logic\Menu;
use App\Support\ClientRequestRecord;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AccountReadModel
{
    public function __construct(private ClientBootstrap $bootstrap, private Currencies $currencies, private Menu $menu) {}

    public function dashboard(Request $request): array
    {
        $uid = (int) $request->attributes->get('uid');
        $permissions = $this->bootstrap->permissions($request);
        $client = ClientRequestRecord::read($uid) ?? [];
        $profile = in_array('profile', $permissions, true);
        $now = CarbonImmutable::now(config('app.timezone'));
        $timestamp = $now->getTimestamp();
        $monthStart = $now->startOfMonth()->getTimestamp();
        $monthEnd = $now->startOfMonth()->addMonth()->subSecond()->getTimestamp();
        $data = ['hosts' => null, 'tickets' => null, 'unpaid' => null, 'balance' => null,
            'currency' => $this->currencies->getUserCurrency($uid), 'unread' => $this->bootstrap->unread($uid),
            'account' => ['id' => $uid, 'username' => (string) ($client['username'] ?? ''),
                'created_at' => $profile ? (int) ($client['create_time'] ?? 0) : null,
                'masked_account' => $profile ? $this->maskedAccount($client) : '',
                'group_name' => $profile && (int) ($client['groupid'] ?? 0) > 0
                    ? (string) (DB::table('client_groups')->where('id', $client['groupid'])->value('group_name') ?? '') : '',
                'avatar' => $profile ? $this->avatar((string) ($client['avatar'] ?? '')) : ''],
            'security' => null, 'groups' => null, 'resources' => null, 'activity' => null, 'finance' => null];
        if ($profile) {
            $verified = DB::table('certifi_person')->where('auth_user_id', $uid)->where('status', 1)->select('id')
                ->unionAll(DB::table('certifi_company')->where('auth_user_id', $uid)->where('status', 1)->select('id'))->exists();
            $data['security'] = ['verified' => $verified, 'email_bound' => (string) ($client['email'] ?? '') !== '',
                'phone_bound' => (string) ($client['phonenumber'] ?? '') !== '', 'password_set' => (string) ($client['password'] ?? '') !== ''];
        }
        if (in_array('products', $permissions, true)) {
            // A single grouped read supplies status totals, active navigation counts and both creation windows.
            $groups = DB::table('host')->where('uid', $uid)->where('domainstatus', '<>', 'Cancelled')
                ->select(['domainstatus', 'productid'])->selectRaw('COUNT(*) AS total,
                    SUM(CASE WHEN domainstatus = ? AND create_time BETWEEN ? AND ? THEN 1 ELSE 0 END) AS created7,
                    SUM(CASE WHEN domainstatus = ? AND create_time BETWEEN ? AND ? THEN 1 ELSE 0 END) AS created30',
                    ['Active', $timestamp - 604800, $timestamp, 'Active', $timestamp - 2592000, $timestamp])
                ->groupBy('domainstatus', 'productid')->orderBy('domainstatus')->orderBy('productid')->get();
            $statuses = $activeProducts = [];
            $activity = ['created7' => 0, 'created30' => 0, 'payments30' => null];
            foreach ($groups as $group) {
                $statuses[$group->domainstatus] = ($statuses[$group->domainstatus] ?? 0) + (int) $group->total;
                if (in_array($group->domainstatus, ['Active', 'Verifiy_Active', 'Issue_Active'], true)) {
                    $activeProducts[$group->productid] = ($activeProducts[$group->productid] ?? 0) + (int) $group->total;
                }
                $activity['created7'] += (int) $group->created7;
                $activity['created30'] += (int) $group->created30;
            }
            $data['hosts'] = array_map(static fn ($status, $total) => ['status' => $status, 'total' => $total], array_keys($statuses), array_values($statuses));
            $data['groups'] = $this->productNavigation($request, $activeProducts);
            $data['activity'] = $activity;
            $limit = $request->integer('resource_limit', 10) === 6 ? 6 : 10;
            $data['resources'] = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
                ->where('h.uid', $uid)->where('h.domainstatus', '<>', 'Cancelled')
                ->orderBy('h.nextduedate')->orderBy('h.id')->limit($limit)
                ->get(['h.id', 'p.name as product_name', 'h.domain', 'h.domainstatus', 'h.dedicatedip', 'h.nextduedate', 'h.amount', 'h.billingcycle'])
                ->map(static fn ($row) => ['id' => (int) $row->id, 'product_name' => (string) ($row->product_name ?? ''),
                    'domain' => (string) $row->domain, 'domainstatus' => (string) $row->domainstatus,
                    'dedicatedip' => (string) $row->dedicatedip, 'nextduedate' => (int) $row->nextduedate,
                    'amount' => (string) $row->amount, 'billingcycle' => (string) $row->billingcycle])->all();
        }
        if (in_array('tickets', $permissions, true)) {
            $data['tickets'] = DB::table('ticket')->where('uid', $uid)->whereNotIn('status', [1, 4])->count();
        }
        if (in_array('invoices', $permissions, true)) {
            $unpaid = DB::table('invoices')->where('uid', $uid)->where('delete_time', 0)->where('is_delete', 0)
                ->where('status', 'Unpaid')->where('type', '<>', 'recharge')
                ->selectRaw('COUNT(*) AS total, COALESCE(SUM(total), 0) AS amount,
                    COALESCE(SUM(CASE WHEN create_time BETWEEN ? AND ? THEN total ELSE 0 END), 0) AS month_amount', [$monthStart, $monthEnd])->first();
            // Preserve the existing all-time amount while exposing the original gauge's current-month amount separately.
            $data['unpaid'] = ['total' => (int) $unpaid->total, 'amount' => (string) $unpaid->amount, 'month_amount' => (string) $unpaid->month_amount];
            $data['balance'] = (string) ($client['credit'] ?? '0.00');
            // payments30 is a new, correctly named 30-day projection; legacy SSR accounts30 remains unchanged.
            $totals = DB::table('accounts')->where('uid', $uid)->selectRaw(
                'COALESCE(SUM(CASE WHEN create_time BETWEEN ? AND ? THEN amount_in ELSE 0 END), 0) AS payments30,
                COALESCE(SUM(CASE WHEN create_time BETWEEN ? AND ? THEN amount_in ELSE 0 END), 0) AS monthly_total',
                [$timestamp - 2592000, $timestamp, $monthStart, $monthEnd])->first();
            if ($data['activity'] !== null) {
                $data['activity']['payments30'] = bcadd((string) $totals->payments30, '0', 2);
            }
            $data['finance'] = ['monthly_total' => bcadd((string) $totals->monthly_total, '0', 2)];
        }

        return $data;
    }

    private function productNavigation(Request $request, array $activeProducts): array
    {
        $result = [];
        $language = $request->query('language', configuration('language') ?: 'chinese');
        foreach ($this->menu->getOneNavs('client', null) as $nav) {
            if (! is_array($nav) || (int) ($nav['nav_type'] ?? 0) !== 2 || ! is_string($nav['relid'] ?? null)) {
                continue;
            }
            $ids = array_unique(array_filter(array_map('trim', explode(',', $nav['relid'])), static fn ($id) => ctype_digit($id) && (int) $id > 0));
            $count = array_sum(array_map(static fn ($id) => $activeProducts[(int) $id] ?? 0, $ids));
            if ($count === 0) {
                continue;
            }
            $translations = json_decode((string) ($nav['lang'] ?? ''), true);
            $name = is_array($translations) && is_string($language) ? ($translations[$language] ?? null) : null;
            $result[] = ['id' => (int) $nav['id'], 'name' => is_string($name) && $name !== '' ? $name : (string) ($nav['name'] ?? ''), 'count' => $count];
        }

        return $result;
    }

    private function maskedAccount(array $client): string
    {
        $phone = (string) ($client['phonenumber'] ?? '');
        if ($phone !== '') {
            return strlen($phone) >= 7 ? substr($phone, 0, 3).'****'.substr($phone, -4) : '****';
        }
        $email = (string) ($client['email'] ?? '');
        if ($email === '') {
            return '';
        }
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return substr($local, 0, min(3, strlen($local))).'****'.($domain !== '' ? '@'.$domain : '');
    }

    private function avatar(string $value): string
    {
        if ($value !== '' && ! str_contains($value, '\\') && ! preg_match('/[\x00-\x20]/', $value)
            && ((str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                || in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true))) {
            return $value;
        }

        return '/themes/clientarea/QRuser/assets/images/avatar.svg';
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
