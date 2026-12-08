<?php

namespace App\Console\Commands;

use App\Services\Bots\BotPublisher;
use Illuminate\Console\Command;

final class BotDispatchCommand extends Command
{
    protected $signature = 'zjmf:bots:dispatch';
    protected $description = 'Queue pending robot notifications';

    public function handle(BotPublisher $publisher): int
    {
        $publisher->recover();

        return self::SUCCESS;
    }
}
