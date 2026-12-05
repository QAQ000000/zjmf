<?php

namespace App\Console\Commands;

use App\Services\Settings\ConfigurationNormalization;
use Illuminate\Console\Command;

final class NormalizeConfigurationCommand extends Command
{
    protected $signature = 'zjmf:normalize-configuration {--apply : Preserve effective values and archive duplicate rows}';
    protected $description = 'Preview configuration duplicates; apply only during a maintenance window.';

    public function handle(ConfigurationNormalization $normalization): int
    {
        if ($this->option('apply') && !app()->isDownForMaintenance()) {
            $this->error('Enter maintenance mode and pause business writers before applying configuration normalization.');
            return self::FAILURE;
        }
        $result = $this->option('apply') ? $normalization->apply() : $normalization->preview();
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
