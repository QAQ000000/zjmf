<?php

namespace App\Console\Commands;

use App\Services\Database\BusinessDatabaseUpgrade;
use App\Services\Database\DatabaseUpgradeFailed;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class UpgradeBusinessDatabaseCommand extends Command
{
    protected $signature = 'zjmf:upgrade-database
        {--check : Preview the upgrade without changing the database}
        {--apply : Upgrade the configured business database in place}
        {--writers-paused : Queue workers, scheduled tasks and other writers have been stopped}
        {--backup-dir= : Private backup directory outside the public web root}
        {--restore= : Restore this upgrade backup manifest into the same database}
        {--mysql= : Path to the mysql executable}
        {--mysqldump= : Path to the mysqldump executable}';

    protected $description = 'Back up, upgrade and verify the existing business database without Laravel migrations';

    public function handle(BusinessDatabaseUpgrade $upgrade): int
    {
        if ((int) $this->option('check') + (int) $this->option('apply') + (int) (bool) $this->option('restore') > 1) {
            $this->error('Choose one of --check, --apply or --restore.');
            return self::FAILURE;
        }
        try {
            $result = match (true) {
                (bool) $this->option('restore') => $upgrade->restore($this->option('restore'), $this->option('writers-paused'), $this->option('mysql')),
                (bool) $this->option('apply') => $upgrade->apply($this->option('backup-dir') ?: storage_path('app/private/database-upgrades'),
                    $this->option('writers-paused'), $this->option('mysql'), $this->option('mysqldump')),
                default => $upgrade->preview(),
            };
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            return self::SUCCESS;
        } catch (Throwable $error) {
            // Only the upgrade's own messages are written; both carry the original cause.
            $known = $error instanceof DatabaseUpgradeFailed || $error::class === RuntimeException::class;
            $this->error($known ? $error->getMessage() : 'Database upgrade failed: '.$error::class);

            return self::FAILURE;
        }
    }
}
