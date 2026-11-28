<?php

namespace App\Console\Commands;

use App\Services\Logic\LegacyLoginUpdates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ApplyLegacyLoginUpdatesCommand extends Command
{
    protected $signature = 'zjmf:apply-legacy-login-updates';

    protected $description = 'Apply database updates formerly performed by the legacy administrator login';

    public function handle(LegacyLoginUpdates $updates): int
    {
        if (!Schema::hasTable('configuration')) {
            $this->error('The ZJMF configuration table is missing. Initialize or migrate the target database first.');

            return self::FAILURE;
        }

        $updates->apply();
        $this->info('Legacy login database updates are complete.');

        return self::SUCCESS;
    }
}
