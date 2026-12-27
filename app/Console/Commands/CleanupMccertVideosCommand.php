<?php

namespace App\Console\Commands;

use App\Services\Clients\Home\MccertVerification;
use Illuminate\Console\Command;

final class CleanupMccertVideosCommand extends Command
{
    protected $signature = 'zjmf:mccert-cleanup';

    protected $description = 'Remove expired private Mccert face-verification videos';

    public function handle(MccertVerification $verification): int
    {
        $verification->cleanupExpiredVideos();

        return self::SUCCESS;
    }
}
