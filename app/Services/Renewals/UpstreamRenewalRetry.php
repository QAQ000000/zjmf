<?php

namespace App\Services\Renewals;

use App\Jobs\RetryUpstreamRenewalJob;
use App\Support\QueueRequestContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Throwable;

final class UpstreamRenewalRetry
{
    public static function supports(array $task): bool
    {
        return (int) $task['status'] === 0 && (int) $task['active_type'] === 5
            && (int) $task['from_type'] === 400 && config('queue.default') !== 'sync';
    }

    private function key(int $id): string
    {
        return 'zjmf:renewal-retry:'.$id;
    }

    public function withStates(array $tasks): array
    {
        $keys = [];
        foreach ($tasks as $index => $task) {
            if (self::supports($task)) {
                $keys[$index] = $this->key($task['id']);
            }
        }
        if ($keys) {
            $states = Cache::many(array_values($keys));
            foreach ($keys as $index => $key) {
                $tasks[$index]['retry_state'] = $states[$key]['state'] ?? null;
            }
        }
        return $tasks;
    }

    public function enqueue(array $task): array
    {
        $id = (int) $task['id'];
        $key = $this->key($id);
        try {
            return Cache::lock($key.':lock', 10)->block(2, function () use ($task, $key, $id) {
                $current = Cache::get($key);
                if ($current) {
                    return $this->accepted($current['state']);
                }
                $token = bin2hex(random_bytes(16));
                $job = new RetryUpstreamRenewalJob($id, $token, $this->fingerprint($task), QueueRequestContext::capture([]),
                    $this->taskVersion($task));
                $this->mark($key, $token, 'queued');
                try {
                    Queue::pushOn('billing', $job);
                } catch (Throwable $error) {
                    Cache::forget($key);
                    throw $error;
                }
                return $this->accepted('queued');
            });
        } catch (Throwable $error) {
            report($error);
            return ['status' => 400, 'msg' => '续费重试未能入队，请刷新后重试', 'data' => []];
        }
    }

    private function accepted(string $state): array
    {
        return ['status' => 202, 'msg' => $state === 'running' ? '续费重试执行中' : '续费重试已加入队列',
            'data' => ['retry_state' => $state]];
    }

    // Keep a separate snapshot so stale jobs cannot overwrite a newer task's failure reason.
    public function taskVersion(array $task): string
    {
        return hash('sha256', json_encode([(int) $task['host_id'], (int) $task['user_id'], (int) $task['create_time'],
            $task['active_type_param'], $task['description'], (int) $task['last_execute_time']], JSON_THROW_ON_ERROR));
    }

    // A delayed click must not authorize a replacement task or a different payment.
    public function fingerprint(array $task): string
    {
        $state = json_decode($task['active_type_param'], true);
        $items = DB::table('invoice_items as item')->join('invoices as i', 'i.id', 'item.invoice_id')
            ->join('renew_cycle as c', 'c.relid', 'item.id')
            ->leftJoin('paid_upstream_renewals as p', 'p.invoice_item_id', 'item.id')
            ->where('item.rel_id', $task['host_id'])->where('item.uid', $task['user_id'])->where('item.type', 'renew');
        if (isset($state['paid_operation_id'])) {
            $items->where('item.id', (int) $state['paid_operation_id']);
        } else {
            $items->where('c.status', 'Pending')->where('c.paid', 'Y')->where('c.delete_time', 0)->where('i.status', 'Paid');
        }
        $payment = $items->orderBy('item.id')->limit(2)->get(['item.id', 'item.invoice_id', 'i.paid_time', 'i.status',
            'c.new_cycle', 'p.supplier_invoice_id', 'p.binding']);
        return hash('sha256', json_encode([(int) $task['host_id'], (int) $task['user_id'], (int) $task['create_time'],
            $task['active_type_param'], $payment], JSON_THROW_ON_ERROR));
    }

    private function mark(string $key, string $token, string $state): void
    {
        if (!Cache::put($key, compact('token', 'state'), $state === 'queued' ? 86400 : 180)) {
            throw new RuntimeException('Unable to record upstream renewal retry');
        }
    }

    // Only the owner may consume or clear a marker. Never hold this lock during supplier requests.
    public function transition(int $id, string $token, ?string $next, ?callable $onMissing = null): bool
    {
        $key = $this->key($id);
        return Cache::lock($key.':lock', 10)->block(2, function () use ($key, $token, $next, $onMissing) {
            $current = Cache::get($key);
            if ($current === null && $onMissing) {
                $onMissing();
                return false;
            }
            if (($current['token'] ?? null) !== $token || $current['state'] === $next) {
                return false;
            }
            if ($next === null) {
                Cache::forget($key);
            } else {
                $this->mark($key, $token, $next);
            }
            return true;
        });
    }
}
