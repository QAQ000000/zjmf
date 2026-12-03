<?php

namespace App\Services\Logic;

use App\Models\Customfield;
use App\Support\SiteDataCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AdminClientService
{
    public function listingMetadata(): array
    {
        return [
            app(SiteDataCache::class)->remember('client_groups', static fn (): array =>
                self::rows(DB::table('client_groups')->select('id', 'group_name', 'group_colour'))),
            self::rows(DB::table('customfields')->where('type', 'client')->select('id', 'fieldname')),
            self::rows(DB::table('clients_level_rule')->select('id', 'level_name')),
        ];
    }

    public function clientPage(array $filters, ?array $clientScope, int $page, int $limit, string $order, string $sort): array
    {
        $clients = DB::table('clients as cli')
            ->leftJoin('certifi_company as cc', 'cc.auth_user_id', '=', 'cli.id')
            ->leftJoin('certifi_person as cp', 'cp.auth_user_id', '=', 'cli.id')
            ->leftJoin('wechat_user as wu', 'cli.wechat_id', '=', 'wu.id')
            ->leftJoin('client_groups as cg', 'cg.id', '=', 'cli.groupid')
            ->leftJoin('user as u', 'cli.sale_id', '=', 'u.id')
            ->where('cli.usertype', '<>', 3);

        $this->filterClients($clients, $filters, $clientScope, true);
        foreach (['client_groups' => 'groupid', 'sale' => 'sale_id'] as $filter => $column) {
            if (isset($filters[$filter]) && $filters[$filter] != '') {
                $clients->where("cli.$column", $filters[$filter]);
            }
        }
        if (isset($filters['api_status']) && configuration('allow_resource_api')) {
            $clients->where('cli.api_open', (int) $filters['api_status']);
        }
        if (isset($filters['certifi'])) {
            if ($filters['certifi'] == 1) {
                $clients->where(static fn (Builder $query) => $query->where('cc.status', 1)->orWhere('cp.status', 1));
            } elseif ($filters['certifi'] == 0) {
                foreach (['cc.status', 'cp.status'] as $column) {
                    $clients->where(static fn (Builder $query) => $query->where($column, '<>', 1)->orWhereNull($column));
                }
            }
        }

        foreach ((array) ($filters['custom'] ?? []) as $id => $value) {
            $clients->whereIn('cli.id', DB::table('customfieldsvalues as cfv')
                ->join('customfields as cf', 'cf.id', '=', 'cfv.fieldid')
                ->where('cf.type', 'client')->where('cf.id', $id)
                ->where('cfv.value', 'like', '%' . $value . '%')->select('cfv.relid'));
        }
        $level = (int) ($filters['level'] ?? 0);
        if ($level !== 0 && $level !== 999) {
            $this->filterByLevel($clients, $level);
        }

        $total = (clone $clients)->distinct()->count('cli.id');
        $clients->leftJoin('currencies as cu', 'cli.currency', '=', 'cu.id')
            ->select(
                'cli.id', 'cli.username', 'cli.sale_id', 'cg.group_colour', 'cli.companyname', 'cli.phonenumber',
                'cli.email', 'cli.create_time', 'cli.qq', 'cc.status as company_status', 'cp.status as person_status',
                'wu.id as wechat_id', 'cli.lastlogin', 'cli.status as client_status', 'u.user_nickname', 'cli.credit',
                'cu.prefix', 'cu.id as currency_id', 'cli.track_status', 'cg.group_name', 'cg.group_colour',
                'cli.api_open', 'cli.credit_limit', 'cli.api_create_time',
            )->groupBy('cli.id');
        if (in_array($order, ['amount_in', 'amount_out'], true)) {
            $amount = DB::table('accounts')->whereColumn('accounts.uid', 'cli.id')->where('delete_time', 0)
                ->selectRaw("COALESCE(SUM($order), 0)");
            $clients->orderBy($amount, strtolower(trim($sort)) === 'desc' ? 'desc' : 'asc');
        } else {
            $this->order($clients, $order, $sort);
        }
        $clients->orderByDesc('cli.id')->forPage(max(1, $page), $limit);

        return [$total, self::rows($clients)];
    }

    private function filterByLevel(Builder $clients, int $level): void
    {
        // The legacy userLevel() calculation assigns the first matching rule.
        $rules = DB::table('clients_level_rule')->where('id', '<=', $level)->orderBy('id')->get();
        if ($rules->last()?->id != $level) {
            $clients->whereRaw('1 = 0');

            return;
        }

        foreach ($rules as $rule) {
            $matches = function (Builder $query) use ($rule): void {
                $query->whereNotNull('cli.id');
                foreach (['expense', 'buy_num', 'login_times', 'renew_times', 'last_login_times', 'last_renew_times'] as $field) {
                    $range = json_decode($rule->$field, true) ?? [];
                    $min = $range['min'] ?? 0;
                    $max = $range['max'] ?? 0;
                    if ($min == 0 && $max == 0) {
                        continue;
                    }

                    $metric = $this->levelMetric($field, (int) ($range['day'] ?? 0));
                    $query->where($metric, '>', $min + 0)->where($metric, '<=', $max + 0);
                }
            };

            if ($rule->id == $level) {
                $clients->where($matches);
            } else {
                $clients->whereNot($matches);
            }
        }
    }

    private function levelMetric(string $field, int $days): Builder
    {
        if ($field === 'expense') {
            return DB::table('accounts')->whereColumn('accounts.uid', 'cli.id')->selectRaw('CAST(COALESCE(SUM(amount_in), 0) AS DECIMAL(20,2))');
        }
        if ($field === 'buy_num') {
            return DB::table('host')->whereColumn('host.uid', 'cli.id')->selectRaw('COUNT(*)');
        }
        if ($field === 'login_times' || $field === 'last_login_times') {
            $logins = DB::table('activity_log')->whereColumn('activity_log.uid', 'cli.id')->where('type', 1)->selectRaw('COUNT(*)');
            if ($field === 'last_login_times') {
                $logins->where('create_time', '>=', strtotime("-{$days} day"));
            }

            return $logins;
        }

        $renewals = DB::table('invoice_items as item')->join('invoices as invoice', 'invoice.id', '=', 'item.invoice_id')
            ->whereColumn('item.uid', 'cli.id')->where('item.type', 'renew')->where('invoice.status', 'Paid')->selectRaw('COUNT(*)');
        if ($field === 'last_renew_times') {
            $renewals->where('invoice.paid_time', '>=', strtotime("-{$days} day"));
        }

        return $renewals;
    }

    public function resourceClientPage(array $filters, ?array $clientScope, int $page, int $limit, string $order, string $sort): array
    {
        $clients = DB::table('clients as cli')->where('cli.sale_id', 0);
        $this->filterClients($clients, $filters, $clientScope, false);
        $total = $clients->count();
        $this->order($clients, $order, $sort);
        $list = self::rows($clients->select('cli.id', 'cli.credit', 'cli.username', 'cli.create_time')
            ->forPage(max(1, $page), $limit));

        $ids = array_column($list, 'id');
        $amounts = $ids === [] ? [] : DB::table('accounts')->whereIn('uid', $ids)->where('delete_time', 0)
            ->groupBy('uid')->selectRaw('uid, SUM(amount_in) AS total')->pluck('total', 'uid')->all();
        foreach ($list as &$row) {
            $row['amount_in'] = round($amounts[$row['id']] ?? 0, 2);
        }
        unset($row);

        return [$total, $list];
    }

    private function filterClients(Builder $clients, array $filters, ?array $clientScope, bool $includeCertifiedName): void
    {
        if (!empty($filters['username'])) {
            $name = '%' . trim($filters['username']) . '%';
            if ($includeCertifiedName) {
                $ids = DB::table('certifi_log')->where('certifi_name', 'like', $name)->where('status', 1)->select('uid');
                $clients->where(static fn (Builder $query) => $query->where('cli.username', 'like', $name)->orWhereIn('cli.id', $ids));
            } else {
                $clients->where('cli.username', 'like', $name);
            }
        }
        foreach (['companyname', 'email', 'phonenumber', 'qq'] as $field) {
            if (!empty($filters[$field])) {
                $clients->where("cli.$field", 'like', '%' . trim($filters[$field]) . '%');
            }
        }
        if (isset($filters['status']) && $filters['status'] != '') {
            $clients->where('cli.status', $filters['status']);
        }
        if ($clientScope !== null) {
            $clients->whereIn('cli.id', $clientScope);
        }
    }

    public function listClientTotals(array $clientIds): array
    {
        if ($clientIds === []) {
            return [[], [], [], []];
        }

        $accounts = DB::table('accounts')->whereIn('uid', $clientIds)->where('delete_time', 0)->groupBy('uid')
            ->selectRaw('uid, SUM(amount_in) AS amount_in, SUM(amount_out) AS amount_out');
        $hosts = DB::table('host')->whereIn('uid', $clientIds)->groupBy('uid')
            ->selectRaw('uid, COUNT(*) AS total, COUNT(CASE WHEN domainstatus = ? THEN 1 END) AS active', ['Active']);
        // Count entitlement rows as the legacy count query did.
        $freeProducts = DB::table('api_user_product')->whereIn('uid', $clientIds)
            ->where(static fn (Builder $query) => $query->where('ontrial', '>', 0)->orWhere('qty', '>', 0))
            ->groupBy('uid')->selectRaw('uid, COUNT(*) AS total')->pluck('total', 'uid')->all();
        $balances = DB::table('invoices')->whereIn('uid', $clientIds)->where('is_delete', 0)->groupBy('uid')
            ->selectRaw('uid, SUM(CASE WHEN status = ? AND use_credit_limit = 1 AND invoice_id = 0 THEN total END) AS unsettled', ['Paid'])
            ->selectRaw('SUM(CASE WHEN type = ? AND status = ? THEN total END) AS unpaid', ['credit_limit', 'Unpaid']);

        return [
            array_column(self::rows($accounts), null, 'uid'),
            array_column(self::rows($hosts), null, 'uid'),
            $freeProducts,
            array_column(self::rows($balances), null, 'uid'),
        ];
    }

    public function summary(int $uid): ?array
    {
        $row = self::row(DB::table('clients as c')->leftJoin('client_groups as cg', 'c.groupid', '=', 'cg.id')
            ->where('c.id', $uid)->select(
                'c.username', 'c.companyname', 'c.country', 'c.province', 'c.city', 'c.address1', 'c.know_us', 'c.phone_code',
                'c.phonenumber', 'c.email', 'c.currency', 'c.credit', 'c.status', 'c.create_time', 'c.lastlogin',
                'c.lastloginip', 'c.host', 'cg.group_name', 'c.qq', 'c.sale_id', 'c.notes', 'c.api_open',
            ));
        if ($row === null) {
            return null;
        }
        $row['phonenumber'] = empty($row['phonenumber']) ? '' : '+' . $row['phone_code'] . '.' . $row['phonenumber'];

        $affiliate = $this->affiliateUid($uid);
        $row['promoter'] = $affiliate > 0 ? $this->client($affiliate, ['id', 'username']) ?? [] : [];
        $row['home_url'] = configuration('domain') . '/#/user-center';
        $row['saler'] = DB::table('user')->where('id', $row['sale_id'])->value('user_nickname');

        return $row;
    }

    public function accountSummary(int $uid): array
    {
        return (array) DB::table('accounts')->where('uid', $uid)->where('delete_time', 0)
            ->selectRaw('SUM(amount_in) AS amount_in, SUM(amount_out) AS amount_out, SUM(fees) AS fees')
            ->selectRaw('COUNT(CASE WHEN amount_in > 0 THEN 1 END) AS accounts_count')
            ->selectRaw('COUNT(CASE WHEN amount_out > 0 THEN 1 END) AS accounts_out_count')->first();
    }

    public function ticketSummary(int $uid): array
    {
        return (array) DB::table('ticket')->where('uid', $uid)->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN status <> ? THEN 1 END) AS active', ['Closed'])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS deal', [1])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS reply', [2])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS close', [4])->first();
    }

    public function contacts(int $uid): array
    {
        return self::rows(DB::table('contacts')->where('uid', $uid)->limit(5)->select('username', 'email')
            ->selectRaw('concat(username, ?, email) as contact', ['-']));
    }

    public function hostStatusByType(int $uid): array
    {
        $active = ['Active', 'Verifiy_Active', 'Issue_Active'];
        $query = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->where('h.uid', $uid)->groupBy('p.type')->select('p.type')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN ' . DB::connection()->getQueryGrammar()->wrap('h.domainstatus') . ' IN (?, ?, ?) THEN 1 END) AS active', $active);

        return array_column(self::rows($query), null, 'type');
    }

    public function activeHostId(int $uid): mixed
    {
        return DB::table('host')->where('uid', $uid)->where('domainstatus', 'Active')->orderByDesc('id')->value('id') ?? 0;
    }

    public function clientProfile(mixed $uid): ?array
    {
        return $this->client($uid, [
            'username', 'sex', 'profession', 'signature', 'companyname', 'country', 'province', 'address1', 'postcode',
            'phone_code', 'phonenumber', 'email', 'currency', 'defaultgateway', 'notes', 'groupid', 'status', 'language',
            'know_us', 'qq', 'sale_id', 'marketing_emails_opt_in', 'send_close',
        ]);
    }

    public function client(mixed $uid, array $columns = ['*']): ?array
    {
        return self::row(DB::table('clients')->where('id', $uid)->select($columns));
    }

    public function customFields(): array
    {
        return self::rows(DB::table('customfields')->where('type', 'client')->select(
            'id', 'fieldname', 'fieldtype', 'description', 'fieldoptions', 'regexpr', 'required', 'sortorder',
        ));
    }

    public function customValues(mixed $uid, string $label = 'id'): array
    {
        return self::rows(DB::table('customfields as a')->leftJoin('customfieldsvalues as b', 'a.id', '=', 'b.fieldid')
            ->where('a.type', 'client')->where('b.relid', $uid)->select("a.$label", 'b.value'));
    }

    public function affiliateUid(mixed $uid): mixed
    {
        $affiliateId = DB::table('affiliates_user')->where('uid', $uid)->value('affid');

        return $affiliateId > 0
            ? DB::table('affiliates')->where('id', $affiliateId)->value('uid')
            : DB::table('affiliates_user_temp')->where('uid', $uid)->value('affid_uid');
    }

    public function updateClient(int $uid, int $currency, array $data, ?array $customs, mixed $affiliate, callable $moveAvatar): array
    {
        return DB::transaction(function () use ($uid, $currency, $data, $customs, $affiliate, $moveAvatar): array {
            $client = self::row(DB::table('clients')->where('id', $uid)->lockForUpdate());
            if (!$client) {
                return ['error' => lang('ID_ERROR')];
            }
            if ($client['currency'] != $currency && $client['credit'] > 0) {
                return ['error' => lang('USER_CREDIT_GREATER_ZERO')];
            }
            DB::table('clients')->where('id', $uid)->update($data);
            if ($customs) {
                (new Customfield())->updateCustomValue(0, $uid, $customs, 'client');
            }
            if ($affiliate !== null) {
                admin_update_aff($uid, (int) $affiliate);
            }
            if (isset($data['avatar'])) {
                $moveAvatar($data['avatar']);
            }

            return ['client' => $client];
        });
    }

    public function createClient(array $data, array $customs, bool $hasAvatar, callable $moveAvatar): int
    {
        return DB::transaction(static function () use ($data, $customs, $hasAvatar, $moveAvatar): int {
            $id = DB::table('clients')->insertGetId($data);
            updateUgp($id);
            if ($customs) {
                (new Customfield())->updateCustomValue(0, $id, $customs, 'client');
            }
            if ($hasAvatar) {
                $moveAvatar($data['avatar']);
            }

            return $id;
        });
    }

    public function ticketHostPage(int $uid, bool $searchAll, int $page, int $limit, string $order, ?string $sort): array
    {
        $query = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->leftJoin('clients as c', 'c.id', '=', 'h.uid')->where('h.uid', $uid);
        if (!$searchAll) {
            $query->whereNotIn('h.domainstatus', ['Cancelled', 'Deleted']);
        }
        $total = $query->count();
        $query->orderByDesc('h.id');
        $this->order($query, $order, $sort);
        $rows = self::rows($query->forPage(max(1, $page), $limit)->select(
            'h.id', 'h.initiative_renew', 'h.domain', 'h.uid', 'h.regdate as create_time', 'h.productid',
            'h.billingcycle', 'h.payment', 'h.nextduedate', 'h.firstpaymentamount', 'h.amount',
            'h.domainstatus', 'c.username', 'p.name as productname', 'c.currency', 'p.type', 'h.serverid',
        ));

        return [$total, $rows];
    }

    public function hostPage(int $uid, int $page, int $limit, string $order, ?string $sort): array
    {
        $query = DB::table('host as h')->leftJoin('products as p', 'h.productid', '=', 'p.id')->where('h.uid', $uid);
        $total = $query->count();
        $column = match (trim($order)) {
            'hid', 'id', 'h.hid', 'h.id' => 'h.id',
            'dedicatedip', 'h.dedicatedip' => 'h.dedicatedip',
            'amount', 'h.amount' => 'h.amount',
            'billingcycle', 'h.billingcycle' => 'h.billingcycle',
            'regdate', 'h.regdate' => 'h.regdate',
            'nextduedate', 'h.nextduedate' => 'h.nextduedate',
            'domainstatus', 'h.domainstatus' => 'h.domainstatus',
            'domain', 'h.domain' => 'h.domain',
            'firstpaymentamount', 'h.firstpaymentamount' => 'h.firstpaymentamount',
            default => 'h.id',
        };
        $this->order($query, $column, $sort);
        $rows = self::rows($query->forPage(max(1, $page), $limit)->select(
            'h.id as hid', 'p.name', 'h.domain', 'h.amount', 'h.firstpaymentamount', 'h.dedicatedip',
            'h.billingcycle', 'h.regdate', 'h.nextduedate', 'h.domainstatus', 'p.type as host_type', 'p.type as ptype',
        ));

        return [$total, $rows];
    }

    public function activityPage(int $uid, array $filters, int $page, int $limit, string $order, string $sort): array
    {
        $query = DB::table('activity_log')->where('uid', $uid);
        if (!empty($filters['search_time'])) {
            $start = strtotime(date('Y-m-d', $filters['search_time']));
            $query->whereBetween('create_time', [$start, $start + 86400]);
        }
        foreach (['search_desc' => 'description', 'search_ip' => 'ipaddr'] as $filter => $column) {
            if (!empty($filters[$filter])) {
                $query->where($column, 'like', '%' . $filters[$filter] . '%');
            }
        }
        $total = $query->count();
        $this->order($query, $order, $sort);
        $rows = self::rows($query->orderByDesc('id')->forPage(max(1, $page), $limit)
            ->select('create_time', 'id', 'ipaddr', 'description', 'uid', 'user', 'port'));

        return [$total, $rows];
    }

    public function certificationLogPage(array $filters, int $page, int $limit): array
    {
        $latest = DB::table('certifi_log')->groupBy('uid')->selectRaw('MAX(id)');
        $query = $this->certificationLogs()->whereIn('a.id', $latest);
        $this->filterCertificationKeyword($query, trim($filters['keywords'] ?? ''));
        foreach (['type', 'status'] as $field) {
            if (($filters[$field] ?? 0) > 0) {
                $query->where("a.$field", $filters[$field]);
            }
        }
        $total = $query->count();

        return [$total, self::rows($query->orderByDesc('a.id')->forPage($page, $limit))];
    }

    public function certificationHistory(int $id): array
    {
        $uid = DB::table('certifi_log')->where('id', $id)->value('uid');
        $query = $this->certificationLogs()->where('a.uid', $uid)->where('a.id', '<>', $id);
        $total = $query->count();

        return [$total, self::rows($query->orderByDesc('a.id'))];
    }

    public function certificationLogDetails(array $filters, string $keyword, int $page, int $limit, string $order, string $sort): array
    {
        $query = $this->certificationLogs()->where($filters);
        $this->filterCertificationKeyword($query, $keyword);
        $total = $query->count();
        $this->order($query, $order, $sort);
        $rows = self::rows($query->forPage(max(1, $page), max(1, $limit)));

        return [$total, $rows];
    }

    private function certificationLogs(): Builder
    {
        return DB::table('certifi_log as a')->leftJoin('clients as b', 'a.uid', '=', 'b.id')
            ->select('a.*', 'b.username');
    }

    private function filterCertificationKeyword(Builder $query, string $keyword): void
    {
        if ($keyword !== '') {
            $pattern = '%' . $keyword . '%';
            $query->where(static fn (Builder $where) => $where->where('b.username', 'like', $pattern)
                ->orWhere('a.certifi_name', 'like', $pattern)->orWhere('a.idcard', 'like', $pattern));
        }
    }

    public function certificationRelations(array $uids): array
    {
        $latest = $uids === [] ? [] : DB::table('certifi_log')->whereIn('uid', $uids)
            ->groupBy('uid')->selectRaw('uid, MAX(id) AS id')->pluck('id', 'uid')->all();
        $clients = $uids === [] ? [] : self::rows(DB::table('clients')->whereIn('id', $uids)->select('id', 'username', 'avatar'));
        $plugins = DB::table('plugin')->where('module', 'certification')->pluck('title', 'name')->all();

        return [$latest, array_column($clients, null, 'id'), $plugins];
    }

    public function trackingRecords(int $uid, array $filters): array
    {
        $query = DB::table('clients_track_record')->where('uid', $uid)->select('id', 'des', 'create_time');
        if (isset($filters['start_time'])) {
            $query->where('create_time', '>=', (int) $filters['start_time']);
        }
        if (isset($filters['end_time'])) {
            $query->where('create_time', '<=', (int) $filters['end_time']);
        }
        $rows = self::rows($query);
        if ($rows === []) {
            return [];
        }
        $remarks = self::rows(DB::table('clients_track_remark')->whereIn('track_id', array_column($rows, 'id'))
            ->select('id', 'remark', 'create_time', 'track_id'));
        $byRecord = [];
        foreach ($remarks as $remark) {
            $trackId = $remark['track_id'];
            unset($remark['track_id']);
            $byRecord[$trackId][] = $remark;
        }
        foreach ($rows as &$row) {
            $row['remark'] = $byRecord[$row['id']] ?? [];
        }
        unset($row);

        return $rows;
    }

    public function cancelRequestPage(?array $clientScope, int $page, int $limit, string $order, string $sort): array
    {
        $query = DB::table('cancel_requests as a')
            ->leftJoin('host as b', 'a.relid', '=', 'b.id')
            ->leftJoin('clients as c', 'b.uid', '=', 'c.id')
            ->join('products as d', 'b.productid', '=', 'd.id');
        if ($clientScope !== null) {
            $query->whereIn('c.id', $clientScope);
        }
        $count = $query->count();
        $query->leftJoin('client_groups as cg', 'cg.id', '=', 'c.groupid')
            ->leftJoin('certifi_company as cc', 'cc.auth_user_id', '=', 'c.id')
            ->leftJoin('certifi_person as cp', 'cp.auth_user_id', '=', 'c.id')
            ->select(
                'a.id', 'b.uid', 'b.id as hid', 'c.username', 'c.companyname', 'a.create_time', 'd.name', 'b.domain',
                'b.dedicatedip', 'a.type', 'a.reason', 'b.domainstatus', 'a.delete_time as nextduedate', 'cg.group_colour',
                'cc.status as company_status', 'cp.status as person_status', 'a.status as cancel_status',
            );
        $this->order($query, $order, $sort);
        $rows = self::rows($query->forPage(max(1, $page), $limit));
        if ($rows === []) {
            return [$count, [], []];
        }

        $hosts = self::rows(DB::table('host as a')->whereIn('a.id', array_column($rows, 'hid'))
            ->leftJoin('products as b', 'a.productid', '=', 'b.id')
            ->leftJoin('clients as c', 'a.uid', '=', 'c.id')
            ->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency')
            ->select(
                'a.uid', 'a.initiative_renew', 'a.id as hostid', 'b.id as invoice_type', 'b.name', 'a.domain', 'a.dedicatedip',
                'a.billingcycle', 'a.firstpaymentamount', 'a.productid', 'cu.prefix', 'cu.suffix',
            ));
        $hosts = array_column($hosts, null, 'hostid');

        return [$count, $rows, $hosts];
    }

    public function cancelRequestHostStatus(mixed $id): ?array
    {
        return self::row(DB::table('cancel_requests as a')->leftJoin('host as b', 'a.relid', '=', 'b.id')
            ->where('a.id', $id)->select('b.domainstatus'));
    }

    public function invoicePage(array $filters, int $page, int $limit, string $order, string $sort): array
    {
        $hostId = self::invoiceHostId($filters);
        $query = $this->invoiceRows($this->invoiceFilters(array_diff_key($filters, ['hid' => true])));
        if ($hostId !== false) {
            $query->whereIn('i.id', $this->invoiceIdsForHost($hostId));
        }
        $count = $query->count();

        return [$count, self::rows($query->select($this->invoiceColumns())
            ->orderBy("i.$order", $sort)->forPage($page, $limit))];
    }

    public function productInvoices(array $filters, string $order, string $sort): array
    {
        $where = $this->invoiceFilters($filters);
        $rows = [];
        foreach (['host', 'upgrade'] as $source) {
            $query = $this->invoiceRows($where, $source);
            $columns = ['i.status', ...$this->invoiceColumns()];
            $rows = array_merge($rows, self::rows($query->select($columns)->groupBy('i.id')->orderBy("i.$order", $sort)));
        }

        return $rows;
    }

    public static function invoiceHostId(array $filters): int|false
    {
        return filter_var($filters['hid'] ?? $filters['hostid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public function invoiceIdsForHost(int $hostId): Builder
    {
        $upgrades = DB::table('upgrades')->select('id')->where('relid', $hostId);

        return DB::table('invoice_items')->select('invoice_id')->where('delete_time', 0)
            ->where(static function (Builder $query) use ($hostId, $upgrades): void {
                $query->where(static fn (Builder $items) => $items->where('rel_id', $hostId)
                    ->whereIn('type', ['host', 'renew', 'setup', 'zjmf_flow_packet', 'zjmf_reinstall_times']))
                    ->orWhere(static fn (Builder $items) => $items->where('type', 'upgrade')->whereIn('rel_id', $upgrades));
            });
    }

    private function invoiceColumns(): array
    {
        return [
            'i.id', 'i.create_time', 'i.due_time', 'i.paid_time', 'i.subtotal', 'i.subtotal as sub', 'i.total',
            'i.credit', 'i.payment', 'i.status', 'cu.prefix', 'cu.suffix', 'i.type', 'i.use_credit_limit',
        ];
    }

    private function invoiceRows(array $where, string $source = ''): Builder
    {
        $query = DB::table('invoices as i')
            ->leftJoin('clients as c', 'c.id', '=', 'i.uid')
            ->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency');
        if ($source !== '') {
            $query->leftJoin('invoice_items as item', 'item.invoice_id', '=', 'i.id');
            if ($source === 'upgrade') {
                $query->leftJoin('upgrades as up', 'up.id', '=', 'item.rel_id');
            }
            $query->leftJoin('host as h', 'h.id', '=', $source === 'upgrade' ? 'up.relid' : 'item.rel_id');
        }
        foreach ($where as [$column, $operator, $value]) {
            if ($operator === 'in') {
                $query->whereIn($column, $value);
            } else {
                $query->where($column, $operator, $value);
            }
        }

        return $query;
    }

    public function accountPage(array $filters, ?array $clientScope, int $page, int $limit, string $order, string $sort): array
    {
        $range = [
            $this->timestamp(($filters['start_time'] ?? 0) ?: 0),
            $this->timestamp(($filters['end_time'] ?? '') ?: '2147483647'),
        ];
        $query = DB::table('accounts as a')
            ->leftJoin('orders as o', 'o.invoiceid', '=', 'a.invoice_id')
            ->leftJoin('host as h', 'h.orderid', '=', 'o.id')
            ->leftJoin('clients as c', 'c.id', '=', 'a.uid')
            ->leftJoin('currencies as cu', 'cu.code', '=', 'a.currency');
        $query->where(static function (Builder $query) use ($filters): void {
            $query->where('a.delete_time', 0);
            foreach (['uid' => 'a.uid', 'hid' => 'h.id'] as $filter => $column) {
                if (!empty($filters[$filter])) {
                    $query->where($column, $filters[$filter]);
                }
            }
            $amount = $filters['amount'] ?? null;
            $type = $filters['show'] ?? null;
            if (in_array($type, ['amount_in', 'amount_out', 'fees'], true)) {
                if (!empty($amount)) {
                    $query->where("a.$type", $amount);
                }
                $query->where("a.$type", '>', 0);
            }
            if (!empty($amount)) {
                $query->where('a.amount_in', $amount)->orWhere('a.amount_out', $amount);
            }
            foreach (['trans_id', 'description'] as $field) {
                if (!empty($filters[$field])) {
                    $query->where("a.$field", 'like', '%' . $filters[$field] . '%');
                }
            }
            if (!empty($filters['gateway'])) {
                $query->where('a.gateway', $filters['gateway']);
            }
        });
        if ($clientScope !== null) {
            $query->whereIn('c.id', $clientScope);
        }
        // The list displays payment dates. Its total historically filters creation dates.
        $count = (clone $query)->whereBetween('a.create_time', $range)->count('a.id');
        $this->order($query, $order === 'username' ? 'c.username' : "a.$order", $sort);
        $rows = self::rows($query->whereBetween('a.pay_time', $range)->forPage(max(1, $page), $limit)->select(
            'a.id', 'c.id as uid', 'c.sale_id', 'c.username', 'a.currency', 'cu.prefix', 'cu.suffix', 'a.pay_time',
            'a.update_time', 'a.gateway', 'a.description', 'a.amount_in', 'a.fees', 'a.amount_out', 'a.trans_id',
        ));

        return [$count, $rows];
    }

    public function accountTotalsByCurrency(mixed $uid): array
    {
        $query = DB::table('accounts')->where('delete_time', 0);
        if (!empty($uid)) {
            $query->where('uid', $uid);
        }
        $query->groupBy('currency')->selectRaw('currency, SUM(amount_in) AS amount_in, SUM(amount_out) AS amount_out, SUM(fees) AS fees');

        return array_column(self::rows($query), null, 'currency');
    }

    private function timestamp(int|string $value): int|false
    {
        return is_numeric($value) ? (int) $value : strtotime($value);
    }

    public function invoiceFilters(array $param): array
    {
        $where = [["i.is_delete", "=", 0], ["i.delete_time", "=", 0]];
        if (isset($param["uid"]) && $param["uid"] > 0) {
            $where[] = ["i.uid", "=", $param["uid"]];
        }
        if (isset($param["hid"]) && $param["hid"] > 0) {
            $where[] = ["h.id", "=", $param["hid"]];
        }
        if (!empty($param["payment"])) {
            if ($param["payment"] == "creditLimitPay") {
                $where[] = ["i.use_credit_limit", "=", 1];
            } elseif ($param["payment"] == "creditPay") {
                $where[] = ["i.credit", ">", 0];
            } else {
                $where[] = ["i.payment", "=", $param["payment"]];
            }
        }
        if (!empty($param["status"])) {
            $where[] = ["i.status", "=", $param["status"]];
        }
        if (isset($param["create_time"]) && $param["create_time"] > 0) {
            $where[] = ["i.create_time", ">=", $param["create_time"]];
            $where[] = ["i.create_time", "<", $param["create_time"] + 86400];
        }
        if (isset($param["due_time"])) {
            $due_time = strtotime(date("Y-m-d", $param["due_time"]));
            $where[] = ["i.due_time", ">=", $due_time];
            $where[] = ["i.due_time", "<", $due_time + 86400];
        }
        if (isset($param["paid_time"])) {
            $paid_time = strtotime(date("Y-m-d", $param["paid_time"]));
            $where[] = ["i.paid_time", ">=", $paid_time];
            $where[] = ["i.paid_time", "<", $paid_time + 86400];
        }
        if (!empty($param["lineitem_desc"])) {
            $invoice_id = DB::table("invoice_items")->where("description", "like", "%" . $param["lineitem_desc"] . "%")->pluck("invoice_id")->all();
            if (empty($invoice_id)) {
                $invoice_id = [0];
            }
            $where[] = ["i.id", "in", $invoice_id];
        }
        if (is_numeric($param["subtotal_small"] ?? null)) {
            $where[] = ["i.subtotal", ">=", $param["subtotal_small"]];
        }
        if (is_numeric($param["subtotal_big"] ?? null)) {
            $where[] = ["i.subtotal", "<=", $param["subtotal_big"]];
        }
        return $where;
    }

    public function deleteClient(int $uid): array
    {
        $invoiceIds = DB::table("invoices")->where("uid", $uid)->orderBy("id")->pluck("id")->all();
        return DB::transaction(static function () use ($uid, $invoiceIds): array {
            $invoices = self::rows(DB::table("invoices")->whereIn("id", $invoiceIds)->where("uid", $uid)
                ->select("id", "status", "payment_status")->orderBy("id")->lockForUpdate());
            $hosts = self::rows(DB::table("host")->where("uid", $uid)->select("id", "domainstatus")->orderBy("id")->lockForUpdate());
            $client = self::row(DB::table("clients")->where("id", $uid)->lockForUpdate());
            if (!$client) {
                return ["status" => 400, "msg" => lang("ID_ERROR")];
            }
            if (array_diff(DB::table("invoices")->where("uid", $uid)->pluck("id")->all(), array_column($invoices, "id"))) {
                return ["status" => 400, "msg" => "客户账单已变化，请刷新后重试"];
            }
            foreach ($hosts as $host) {
                if (!in_array($host["domainstatus"], ["Cancelled", "Fraud", "Completed", "Deleted", "Terminated"], true)) {
                    return ["status" => 400, "msg" => "客户仍有关联服务，请先关闭服务"];
                }
            }
            $hasFunds = bccomp((string) $client["credit"], "0", 2) !== 0
                || in_array("Paid", array_column($invoices, "payment_status"), true)
                || array_intersect(["Paid", "Refunded"], array_column($invoices, "status"))
                || DB::table("credit")->where("uid", $uid)->where("amount", "<>", 0)->value("id")
                || DB::table("accounts")->where("uid", $uid)->where(function (Builder $query) {
                    $query->where("amount_in", "<>", 0)->orWhere("amount_out", "<>", 0);
                })->value("id");
            if ($hasFunds) {
                return ["status" => 400, "msg" => "客户存在已付款、退款或余额记录，请保留账户档案"];
            }
            if (DB::table("affiliates")->where("uid", $uid)->value("id")) {
                return ["status" => 400, "msg" => "客户存在推广账户，请保留账户档案"];
            }

            hook("pre_client_delete", ["userid" => $uid]);
            $hostIds = array_column($hosts, "id");
            DB::table("customfieldsvalues")->whereIn("relid", $hostIds)
                ->whereExists(static function (Builder $query): void {
                    $query->from("customfields as f")->join("host as h", "h.productid", "=", "f.relid")
                        ->where("f.type", "product")->whereColumn("h.id", "customfieldsvalues.relid")
                        ->whereColumn("f.id", "customfieldsvalues.fieldid")->selectRaw("1");
                })->delete();
            $fields = DB::table("customfields")->where("type", "client")->pluck("id")->all();
            DB::table("customfieldsvalues")->where("relid", $uid)->whereIn("fieldid", $fields)->delete();
            DB::table("host_config_options")->whereIn("relid", $hostIds)->delete();
            DB::table("cancel_requests")->whereIn("relid", $hostIds)->delete();
            DB::table("upper_reaches_res")->whereIn("hid", $hostIds)->update(["hid" => 0]);
            $invoiceIds = array_column($invoices, "id");
            $renewItems = DB::table("invoice_items")->whereIn("invoice_id", $invoiceIds)->where("type", "renew")->pluck("id")->all();
            DB::table("renew_cycle")->whereIn("relid", $renewItems)->delete();
            DB::table("invoice_items")->whereIn("invoice_id", $invoiceIds)->delete();
            DB::table("invoices")->whereIn("id", $invoiceIds)->delete();
            $ticketIds = DB::table("ticket")->where("uid", $uid)->pluck("id")->all();
            DB::table("ticket_reply")->whereIn("tid", $ticketIds)->delete();
            DB::table("ticket_note")->whereIn("tid", $ticketIds)->delete();
            DB::table("ticket")->whereIn("id", $ticketIds)->delete();
            foreach (["contacts", "orders", "host", "accounts", "credit", "activity_log", "certifi_log",
                "contract_pdf", "clients_oauth", "upgrades", "developer", "nav_group_user"] as $table) {
                DB::table($table)->where("uid", $uid)->delete();
            }
            DB::table("certifi_company")->where("auth_user_id", $uid)->delete();
            DB::table("certifi_person")->where("auth_user_id", $uid)->delete();
            admin_update_aff($uid, 0);
            DB::table("affiliates_user_temp")->where("affid_uid", $uid)->delete();
            DB::table("clients")->where("id", $uid)->delete();

            return ["status" => 200, "client" => $client];
        });
    }

    public function closeClient(int $uid): ?array
    {
        return DB::transaction(function () use ($uid): ?array {
            $client = $this->client($uid, ['status', 'username']);
            DB::table('clients')->where('id', $uid)->update(['status' => 0]);

            return $client;
        });
    }

    public function setCertificationStatus(string $table, mixed $uid, mixed $certificationId, array $params, string $error, callable $notify): void
    {
        DB::transaction(static function () use ($table, $uid, $certificationId, $params, $error, $notify): void {
            DB::table($table)->where('id', $certificationId)->update(['status' => $params['status'], 'auth_fail' => $error]);
            $log = self::row(DB::table('certifi_log')->where('uid', $uid)
                ->where('type', $params['type'])->orderByDesc('id'));
            DB::table('certifi_log')->where('id', $log['id'])->update(['status' => $params['status'], 'error' => $error]);
            if ($params['status'] == 1) {
                if ($table === 'certifi_company') {
                    DB::table('certifi_person')->where('auth_user_id', $uid)->where('status', 1)->delete();
                }
                $notify($log);
                if (configuration('certifi_realname') == 1) {
                    DB::table('clients')->where('id', $log['uid'])->update(['username' => $log['certifi_name']]);
                }
            }
        });
    }

    public function createRechargeInvoice(array $invoice, array $item): int
    {
        return DB::transaction(static function () use ($invoice, $item): int {
            $id = DB::table('invoices')->insertGetId($invoice);
            $item['invoice_id'] = $id;
            DB::table('invoice_items')->insert($item);

            return $id;
        });
    }

    public function countHostsByType(mixed $uid, string $type): array
    {
        $query = DB::table('host as h')->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->where('h.uid', $uid)->where('p.type', $type);

        return [$query->count(), $query->where('h.domainstatus', 'Active')->count()];
    }

    public function invoiceStatusTotals(mixed $uid): array
    {
        return self::rows(DB::table('invoices')->where('uid', $uid)->where('delete_time', 0)
            ->groupBy('status')->select('status')->selectRaw('COUNT(id) AS count, SUM(subtotal) AS subtotal'));
    }

    private function order(Builder $query, string $column, ?string $direction): void
    {
        // Keep accepting quoted identifiers and directions accepted by the previous builder.
        $identifier = '[A-Za-z_][A-Za-z0-9_]*';
        $identifier = "(?:$identifier|`$identifier`)";
        if (preg_match("/\A($identifier(?:\.$identifier)?)\z/", trim($column), $match)) {
            $query->orderBy(str_replace('`', '', $match[1]), strtolower(trim($direction ?? '')) === 'desc' ? 'desc' : 'asc');
        }
    }

    private static function row(Builder $query): ?array
    {
        $row = $query->first();

        return $row === null ? null : (array) $row;
    }

    private static function rows(Builder $query): array
    {
        return $query->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}
