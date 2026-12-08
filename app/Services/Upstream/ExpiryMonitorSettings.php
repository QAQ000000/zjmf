<?php

namespace App\Services\Upstream;

use Illuminate\Support\Facades\DB;

final class ExpiryMonitorSettings
{
    public const DEFAULTS = [
        'enabled' => 0, 'frequency' => 'daily', 'diff_days' => 1, 'direction' => 'both',
        'max_alerts' => 3, 'host_statuses' => ['Active', 'Suspended'], 'admin_ids' => [],
        'channels' => [], 'sms_template_id' => 0,
    ];

    public const DIRECTIONS = ['upstream_earlier', 'local_earlier'];
    public const CHANNELS = ['email', 'sms'];

    public function rules(): array
    {
        $rules = array_replace(self::DEFAULTS, array_intersect_key($this->read('rules'), self::DEFAULTS));
        $rules['host_statuses'] = array_values(array_diff($rules['host_statuses'], ['Deleted']));
        $rules['channels'] = array_values(array_intersect($rules['channels'], self::CHANNELS));

        return $rules;
    }

    public function lastRun(): array
    {
        return $this->read('last_run');
    }

    public function save(array $rules): array
    {
        return DB::transaction(function () use ($rules): array {
            $stored = $this->read('rules', lock: true);
            $rules = array_replace(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS), $rules);
            $rules['host_statuses'] = array_values(array_diff($rules['host_statuses'], ['Deleted']));
            $rules['channels'] = array_values(array_intersect($rules['channels'], self::CHANNELS));
            $this->write('rules', $rules);

            return $rules;
        });
    }

    public function recordRun(array $summary): void
    {
        $this->write('last_run', $summary);
    }

    private function read(string $key, bool $lock = false): array
    {
        $query = DB::table('configuration')->where('setting', 'upstream_expiry_monitor_'.$key);
        $value = ($lock ? $query->lockForUpdate() : $query)->value('value');

        return (array) json_decode((string) $value, true);
    }

    private function write(string $key, array $value): void
    {
        updateConfiguration('upstream_expiry_monitor_'.$key, json_encode($value, JSON_THROW_ON_ERROR));
    }
}
