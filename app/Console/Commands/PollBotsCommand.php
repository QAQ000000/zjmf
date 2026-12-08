<?php

namespace App\Console\Commands;

use App\Services\Bots\BotChannels;
use App\Services\Bots\BotDriverRegistry;
use App\Services\Bots\BotPoller;
use App\Services\Bots\BotTransportException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PollBotsCommand extends Command
{
    protected $signature = 'zjmf:bots:poll {platform=telegram} {--once}';
    protected $description = 'Receive messages for a configured bot using long polling';
    private bool $stop = false;

    public function handle(BotChannels $channels, BotDriverRegistry $drivers, BotPoller $poller): int
    {
        $platform = (string) $this->argument('platform');
        $drivers->get($platform);
        $channels->requireSchema();
        $this->trap([SIGTERM, SIGINT], function (): void { $this->stop = true; });
        $pdo = DB::connection()->getPdo();
        $key = 'zjmf:bot:'.sha1(DB::connection()->getDatabaseName().'|'.DB::connection()->getTablePrefix().'|'.$platform);
        $lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$key]);
        if ((int) $lock->fetchColumn() !== 1) {
            $this->warn('Another bot polling process is running.');
            return self::SUCCESS;
        }
        $failures = 0;
        try {
            do {
                $check = $pdo->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                $check->execute([$key]);
                if ((int) $check->fetchColumn() !== 1) return self::FAILURE;
                try {
                    $channel = $channels->get($platform);
                    if (!$channel || !$channel->enabled || $channel->mode !== 'polling') {
                        if (!$this->option('once')) $this->pause(5);
                        continue;
                    }
                    $poller->once($platform);
                    $failures = 0;
                } catch (BotTransportException $error) {
                    $failures++;
                    $this->warn('Bot polling request failed (status '.$error->status.').');
                    if ($this->option('once')) return self::FAILURE;
                    $this->pause($error->retryAfter ?: min(30, 2 ** min($failures - 1, 5)));
                }
            } while (!$this->stop && !$this->option('once'));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Bot polling stopped; inspect database and channel configuration.');
            return self::FAILURE;
        } finally {
            try {
                $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                $release->execute([$key]);
            } catch (Throwable) {}
        }
    }

    private function pause(int $seconds): void
    {
        $until = microtime(true) + $seconds;
        while (!$this->stop && microtime(true) < $until) usleep(200000);
    }
}
