<?php

namespace App\Console\Commands;

use App\Services\Database\DatabaseUpgradeFailed;
use App\Services\Deployment\OverlayUpdateBlocked;
use App\Services\Deployment\OverlayUpdateRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class OverlayUpdateCommand extends Command
{
    protected $signature = 'zjmf:overlay-update
        {--writers-paused : Apply or resume after pausing all database writers}';

    protected $description = 'Inspect or resume the same source overlay update as /update';

    public function handle(OverlayUpdateRunner $updates): int
    {
        $trace = (string) Str::uuid();
        try {
            if (!$updates->available()) {
                $this->info('No pending source overlay update.');

                return self::SUCCESS;
            }
            $result = $this->option('writers-paused') ? $updates->apply(true, trace: $trace) : $updates->inspect();
            unset($result['database_id']);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        } catch (Throwable $error) {
            Log::error('Source overlay command failed.', ['trace_id' => $trace, 'exception' => $error]);
            // Blocked conditions carry a message written for the operator; anything else is summarised by its root cause.
            $reason = $error instanceof OverlayUpdateBlocked ? $error->getMessage() : 'Failed: '.DatabaseUpgradeFailed::describe($error);
            $this->error($reason.' Trace: '.$trace);

            return self::FAILURE;
        }
    }
}
