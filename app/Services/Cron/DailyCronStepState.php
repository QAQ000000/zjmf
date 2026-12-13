<?php

namespace App\Services\Cron;

use App\Services\Settings\ConfigurationStore;
use Illuminate\Support\Facades\DB;

final class DailyCronStepState
{
    private const SETTING = 'cron_daily_step_state';

    public function failedSteps(): array
    {
        $steps = $this->read(now(config('app.timezone'))->toDateString());

        return array_keys(array_filter($steps ?? [], static fn ($status) => $status === 'failed'));
    }

    public function read(string $date): ?array
    {
        $value = DB::table('configuration')->useWritePdo()->where('setting', self::SETTING)->value('value');
        $state = json_decode((string) $value, true);

        return ($state['date'] ?? null) === $date && is_array($state['steps'] ?? null) ? $state['steps'] : null;
    }

    public function start(string $date, int $timestamp): void
    {
        app(ConfigurationStore::class)->save([
            'last_dailycron_invocation_time' => $timestamp,
            self::SETTING => $this->encode($date, []),
        ]);
    }

    public function write(string $date, array $steps): void
    {
        updateConfiguration(self::SETTING, $this->encode($date, $steps));
    }

    private function encode(string $date, array $steps): string
    {
        return json_encode(['date' => $date, 'steps' => $steps], JSON_THROW_ON_ERROR);
    }
}
