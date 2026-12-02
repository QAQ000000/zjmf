<?php

namespace App\Services\Upstream;

use App\Services\Logic\HostUpstreamBinding;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ExpiryMonitor
{
    public function __construct(
        private readonly ExpiryMonitorSettings $settings,
        private readonly ExpiryUpstream $upstream,
        private readonly ExpiryAlerts $alerts,
    ) {}

    public function run(bool $manual = false): array
    {
        if (!$manual && !$this->settings->rules()['enabled']) {
            return ['state' => 'disabled'];
        }

        return $this->locked(function () use ($manual): array {
            $rules = $this->settings->rules();
            $started = now()->timestamp;
            $interval = $rules['frequency'] === 'hourly' ? 3600 : 86400;
            if (!$manual && (!$rules['enabled'] || $started - ($this->settings->lastRun()['last_run_at'] ?? 0) < $interval)) {
                return ['state' => 'not_due'];
            }

            $summary = ['state' => 'complete', 'last_run_at' => $started, 'checked' => 0,
                'normal' => 0, 'mismatch' => 0, 'error' => 0, 'skipped' => 0, 'pending_alerts' => 0];
            $summary['out_of_scope'] = $this->markOutOfScope($rules['host_statuses'], $started);
            $pending = [];
            $failures = new UpstreamProbeFailures('expiry-monitor');
            $this->hosts($rules['host_statuses'])->chunkById(200, function ($rows) use ($rules, $started, $failures, &$summary, &$pending): void {
                $suppliers = DB::table('zjmf_finance_api')->whereIn('id', $rows->pluck('zjmf_api_id'))->pluck('name', 'id');
                $known = DB::table('upstream_expiry_monitors')->whereIn('host_id', $rows->pluck('id'))
                    ->get()->keyBy('host_id');
                $batch = $this->batchDates($rows, $suppliers->all(), $failures);
                foreach ($rows as $row) {
                    $host = (array) $row;
                    $supplier = (int) $host['zjmf_api_id'];
                    $error = '';
                    $due = 0;
                    if (!$suppliers->has($supplier)) {
                        $error = '上游供应商不存在';
                    } elseif ($host['api_type'] === 'zjmf_api' && isset($batch[$supplier][(int) $host['dcimid']])) {
                        $due = $batch[$supplier][(int) $host['dcimid']];
                    } elseif ($failures->isOpen($supplier)) {
                        $summary['skipped']++;
                        continue;
                    } else {
                        try {
                            $due = $this->upstream->date($host);
                            $failures->record($supplier, true);
                        } catch (Throwable) {
                            $error = '上游请求异常';
                            $failures->record($supplier, false);
                        }
                    }
                    $previous = (array) $known->get($row->id);
                    $state = $this->compare($host, $due, $previous, $rules, $started, $error);
                    $id = (int) $host['id'];
                    DB::table('upstream_expiry_monitors')->updateOrInsert(['host_id' => $id], $state);
                    $summary['checked']++;
                    $summary[$state['status']]++;

                    if ($state['status'] === 'mismatch' && ($rules['max_alerts'] === 0 || $state['alert_count'] < $rules['max_alerts'])) {
                        $pending[$id] = ['host_id' => $id, 'supplier_name' => $suppliers[$supplier]]
                            + array_intersect_key($host, array_flip(['product_name', 'dedicatedip', 'domain']))
                            + array_intersect_key($state, array_flip(['local_nextduedate', 'upstream_nextduedate', 'diff_days', 'direction']));
                    }
                }
            }, 'h.id', 'id');

            $summary['pending_alerts'] = count($pending);
            $summary['delivery'] = $this->alerts->send(array_values($pending), $rules, now()->timestamp);
            if ($summary['delivery']['sent'] > 0) {
                foreach (array_chunk(array_keys($pending), 500) as $ids) {
                    DB::table('upstream_expiry_monitors')->whereIn('host_id', $ids)->increment(
                        'alert_count', 1, ['last_alert_at' => now()->timestamp, 'updated_at' => now()->timestamp],
                    );
                }
            }
            $this->settings->recordRun($summary);

            return $summary;
        });
    }

    private function markOutOfScope(array $statuses, int $now): int
    {
        return DB::table('upstream_expiry_monitors')->where('status', '<>', 'out_of_scope')
            ->whereNotIn('host_id', $this->hosts($statuses)->select('h.id'))
            ->update([
                'status' => 'out_of_scope', 'direction' => 'normal', 'diff_seconds' => 0, 'diff_days' => 0,
                'mismatch_signature' => '', 'alert_count' => 0, 'last_alert_at' => 0, 'last_error' => '',
                'updated_at' => $now,
            ]);
    }

    private function hosts(array $statuses): Builder
    {
        $query = DB::table('host as h')->join('products as p', 'p.id', '=', 'h.productid')
            ->select('h.id', 'h.productid', 'h.uid', 'h.dcimid', 'h.nextduedate', 'h.domain', 'h.dedicatedip', 'p.name as product_name')
            ->where('h.nextduedate', '>', 0)->where('h.billingcycle', '<>', 'onetime')
            ->where('h.domainstatus', '<>', 'Deleted')->whereIn('h.domainstatus', $statuses);
        HostUpstreamBinding::project($query, 'h', 'p', ['api_type', 'zjmf_api_id']);
        HostUpstreamBinding::where($query, 'h', 'p', 'api_type', ExpiryUpstream::DRIVERS);
        HostUpstreamBinding::where($query, 'h', 'p', 'zjmf_api_id', [0], exclude: true);

        return $query->where(function (Builder $query): void {
            $query->where(function (Builder $withUpstreamId): void {
                HostUpstreamBinding::where($withUpstreamId, 'h', 'p', 'api_type', ['zjmf_api', 'resource']);
                $withUpstreamId->where('h.dcimid', '>', 0);
            })->orWhere(function (Builder $whmcs): void {
                HostUpstreamBinding::where($whmcs, 'h', 'p', 'api_type', 'whmcs');
                $whmcs->whereExists(function (Builder $field): void {
                    $field->selectRaw('1')->from('customfieldsvalues as v')
                        ->join('customfields as f', 'f.id', '=', 'v.fieldid')
                        ->whereColumn('v.relid', 'h.id')->whereColumn('f.relid', 'h.productid')
                        ->where('f.type', 'product')->where('f.fieldname', 'hostid')
                        ->whereNotIn('v.value', ['', '0']);
                });
            });
        });
    }

    private function batchDates(iterable $hosts, array $suppliers, UpstreamProbeFailures $failures): array
    {
        $groups = [];
        foreach ($hosts as $host) {
            if ($host->api_type === 'zjmf_api' && isset($suppliers[$host->zjmf_api_id])
                && !$failures->isOpen((int) $host->zjmf_api_id)) {
                $groups[(int) $host->zjmf_api_id][(int) $host->dcimid] = (int) $host->dcimid;
            }
        }
        $dates = [];
        foreach ($groups as $supplier => $ids) {
            foreach (array_chunk($ids, 50) as $chunk) {
                try {
                    $received = array_intersect_key($this->upstream->batch($supplier, $chunk), array_flip($chunk));
                } catch (Throwable) {
                    $received = [];
                }
                $failures->record($supplier, $received !== []);
                if ($received === []) {
                    // Older suppliers may only support the single-host API.
                    break;
                }
                $dates[$supplier] = ($dates[$supplier] ?? []) + $received;
            }
        }

        return $dates;
    }

    private function compare(array $host, int $upstream, array $previous, array $rules, int $now, string $error): array
    {
        $local = (int) $host['nextduedate'];
        $diff = $upstream > 0 ? abs($local - $upstream) : 0;
        $direction = $diff === 0 ? 'normal' : ($upstream < $local ? 'upstream_earlier' : 'local_earlier');
        $status = 'normal';
        $signature = (string) ($previous['mismatch_signature'] ?? '');
        $count = (int) ($previous['alert_count'] ?? 0);
        $lastAlert = (int) ($previous['last_alert_at'] ?? 0);
        $recovered = (int) ($previous['recovered_at'] ?? 0);
        if ($upstream <= 0) {
            $status = $direction = 'error';
            $error = $error ?: '上游未返回有效到期时间';
        } elseif ($diff / 86400 > $rules['diff_days'] && in_array($rules['direction'], ['both', $direction], true)) {
            $status = 'mismatch';
            $new = hash('sha256', implode(':', [$host['api_type'], $host['zjmf_api_id'], $local, $upstream, $direction]));
            if ($signature !== $new) {
                $signature = $new;
                $count = $lastAlert = $recovered = 0;
            }
        } else {
            if ($signature !== '') {
                $recovered = $now;
            }
            $signature = '';
            $count = 0;
            $direction = 'normal';
        }

        return [
            'product_id' => $host['productid'], 'uid' => $host['uid'], 'supplier_id' => $host['zjmf_api_id'],
            'api_type' => $host['api_type'], 'local_nextduedate' => $local, 'upstream_nextduedate' => max(0, $upstream),
            'diff_seconds' => $diff, 'diff_days' => round($diff / 86400, 4), 'direction' => $direction, 'status' => $status,
            'mismatch_signature' => $signature, 'alert_count' => $count, 'last_alert_at' => $lastAlert,
            'recovered_at' => $recovered, 'last_checked_at' => $now, 'last_error' => $error,
            'created_at' => $previous['created_at'] ?? $now, 'updated_at' => $now,
        ];
    }

    private function locked(Closure $callback): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            $lock = Cache::lock('upstream-expiry-monitor', 3600);

            return $lock->get($callback) ?: ['state' => 'busy'];
        }

        // Production runs can outlast a cache lease when many upstream hosts are slow.
        $key = 'upstream-expiry:'.sha1($connection->getDatabaseName().':'.$connection->getTablePrefix());
        $pdo = $connection->getPdo();
        $acquire = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $acquire->execute([$key]);
        if ((int) $acquire->fetchColumn() !== 1) {
            return ['state' => 'busy'];
        }

        try {
            return $callback();
        } finally {
            $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$key]);
        }
    }
}
