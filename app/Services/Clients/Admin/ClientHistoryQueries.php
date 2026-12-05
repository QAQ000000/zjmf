<?php

namespace App\Services\Clients\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ClientHistoryQueries
{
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
