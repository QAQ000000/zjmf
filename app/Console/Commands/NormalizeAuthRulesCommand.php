<?php

namespace App\Console\Commands;

use App\Services\Permissions\RuleNormalization;
use Illuminate\Console\Command;
use RuntimeException;

final class NormalizeAuthRulesCommand extends Command
{
    protected $signature = 'zjmf:normalize-auth-rules
        {--apply : Apply the reviewed mapping while Laravel is in maintenance mode}
        {--expect= : Require the fingerprint from a previous preview}
        {--json : Print the complete ID mapping as JSON}';

    protected $description = 'Preview or merge duplicate anonymous permission leaves while preserving menus and role grants';

    public function handle(RuleNormalization $rules): int
    {
        try {
            $plan = $this->option('apply') ? $rules->apply($this->option('expect')) : $rules->preview();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        if ($this->option('json')) {
            $this->line(json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info($this->option('apply') ? 'Permission normalization applied.' : 'Preview only; no rows were changed.');
            $this->line('Rules: '.$plan['rules_before'].' → '.$plan['rules_after'].'; merged: '.$plan['merged_rules'].'; roles verified: '.$plan['roles_verified']);
            $this->line('Fingerprint: '.$plan['fingerprint']);
            $this->line('Use --json to inspect the complete old ID to canonical ID mapping.');
        }

        return self::SUCCESS;
    }
}
