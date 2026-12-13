<?php

namespace App\Services\Cron;

final class DailyCronStepState
{
    private const SETTING = 'cron_daily_step_state';

    public function failedSteps(): array
    {
        $steps = $this->read(now(config('app.timezone'))->toDateString());

        return array_keys(array_filter($steps, static fn ($status) => $status === 'failed'));
    }

    public function read(string $date): array
    {
        $state = json_decode((string) configuration(self::SETTING), true);

        return ($state['date'] ?? null) === $date && is_array($state['steps'] ?? null) ? $state['steps'] : [];
    }

    public function write(string $date, array $steps): void
    {
        updateConfiguration(self::SETTING, json_encode(['date' => $date, 'steps' => $steps], JSON_THROW_ON_ERROR));
    }
}
