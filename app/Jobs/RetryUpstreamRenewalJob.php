<?php

namespace App\Jobs;

use App\Services\Logic\RunMapRetry;
use App\Services\Renewals\UpstreamRenewalRetry;
use App\Support\QueueRequestContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RetryUpstreamRenewalJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 13;
    public int $timeout = 90;
    public bool $failOnTimeout = true;
    public int $maxExceptions = 1;

    public function __construct(
        private int $id,
        private string $token,
        private string $fingerprint,
        private array $context,
    ) {}

    public function handle(UpstreamRenewalRetry $queue, RunMapRetry $retry): void
    {
        if (!$queue->transition($this->id, $this->token, 'running')) {
            return;
        }
        $task = $this->currentTask($queue);
        if ($task) {
            $params = json_decode($task['active_type_param'], true, flags: JSON_THROW_ON_ERROR);
            $result = QueueRequestContext::run($this->context, fn () => $retry->retry($task, $params));
            // Only a lock conflict before fulfillment can be retried automatically.
            if (!empty($result['invoice_busy']) && $this->attempts() < $this->tries) {
                if ($queue->transition($this->id, $this->token, 'queued')) {
                    $this->release(10);
                }
                return;
            }
            $this->recordResult($task, $result);
        }
        $queue->transition($this->id, $this->token, null);
    }

    private function currentTask(UpstreamRenewalRetry $queue): ?array
    {
        $task = (array) DB::table('run_maping')->find($this->id);
        return $task && UpstreamRenewalRetry::supports($task) && $this->fingerprint === $queue->fingerprint($task)
            ? $task : null;
    }

    private function recordResult(array $task, array $result): void
    {
        // Fulfillment normally writes the detailed result itself. Cover legacy tasks and early returns only.
        $success = (int) $result['status'] === 200;
        DB::table('run_maping')->where('id', $this->id)->where('status', 0)
            ->where('active_type', 5)->where('from_type', 400)->where('host_id', $task['host_id'])
            ->where('user_id', $task['user_id'])->where('active_type_param', $task['active_type_param'])
            ->where('create_time', $task['create_time'])->where('description', $task['description'])
            ->update(['status' => (int) $success, 'last_execute_time' => time(),
                'description' => mb_substr('续费重试 '.($result['msg'] ?? '').' Host ID:'.$task['host_id'], 0, 320)]);
    }

    public function failed(?Throwable $error): void
    {
        $queue = app(UpstreamRenewalRetry::class);
        if ($queue->transition($this->id, $this->token, null) && ($task = $this->currentTask($queue))) {
            $this->recordResult($task, ['status' => 400, 'msg' => '任务中断，请核对上游原单']);
        }
    }
}
