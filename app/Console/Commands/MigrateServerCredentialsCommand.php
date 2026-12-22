<?php

namespace App\Console\Commands;

use App\Services\Security\ServerCredentialMigration;
use Illuminate\Console\Command;
use Throwable;

final class MigrateServerCredentialsCommand extends Command
{
    protected $signature = 'zjmf:server-credentials {--apply : Migrate recognized records during maintenance}';

    protected $description = 'Check server credentials and report possible history matches without printing secrets';

    public function handle(ServerCredentialMigration $migration): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && ! app()->isDownForMaintenance()) {
            $this->error('Enter maintenance mode and pause all writers before applying.');

            return self::FAILURE;
        }
        try {
            $report = $migration->run($apply);
        } catch (Throwable $error) {
            $this->error('Credential processing stopped. Check the key, schema and paused writers before retrying. '.$error::class);

            return self::FAILURE;
        }
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return array_sum($report['unreadable']) === 0 ? self::SUCCESS : self::FAILURE;
    }
}
