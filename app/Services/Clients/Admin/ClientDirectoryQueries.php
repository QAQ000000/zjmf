<?php

namespace App\Services\Clients\Admin;

use App\Support\SiteDataCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ClientDirectoryQueries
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

    private function order(Builder $query, string $column, ?string $direction): void
    {
        // Keep accepting quoted identifiers and directions accepted by the previous builder.
        $identifier = '[A-Za-z_][A-Za-z0-9_]*';
        $identifier = "(?:$identifier|`$identifier`)";
        if (preg_match("/\A($identifier(?:\.$identifier)?)\z/", trim($column), $match)) {
            $query->orderBy(str_replace('`', '', $match[1]), strtolower(trim($direction ?? '')) === 'desc' ? 'desc' : 'asc');
        }
    }

    private static function rows(Builder $query): array
    {
        return $query->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}
