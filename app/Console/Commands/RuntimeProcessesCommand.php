<?php

namespace App\Console\Commands;

use App\Services\System\RuntimeProcessStatus;
use Illuminate\Console\Command;

final class RuntimeProcessesCommand extends Command
{
    protected $signature = 'zjmf:runtime-processes';

    protected $description = 'Collect the local ZJMF process status';

    public function handle(RuntimeProcessStatus $processes): int
    {
        $processes->capture();

        return $processes->read()['status'] === 'available' ? self::SUCCESS : self::FAILURE;
    }
}
