<?php

namespace App\Services\System;

use Illuminate\Support\Facades\File;

final class RuntimeProcessStatus
{
    private const MAX_AGE = 1800;

    public function capture(string $proc = '/proc'): void
    {
        File::replace($this->path(), json_encode([
            'checked_at' => now()->timestamp,
            'items' => $this->scan($proc),
        ], JSON_THROW_ON_ERROR), 0640);
    }

    public function read(): array
    {
        $snapshot = json_decode(@file_get_contents($this->path()) ?: '', true);
        $time = $snapshot['checked_at'] ?? null;
        if (!is_int($time) || $time <= 0 || $time > now()->timestamp) {
            return ['status' => 'unavailable', 'checked_at' => null, 'items' => []];
        }

        $items = $snapshot['items'] ?? null;
        $checkedAt = date(DATE_ATOM, $time);
        if (now()->timestamp - $time > self::MAX_AGE) {
            return ['status' => 'stale', 'checked_at' => $checkedAt, 'items' => []];
        }

        return [
            'status' => is_array($items) ? 'available' : 'unavailable',
            'checked_at' => $checkedAt,
            'items' => is_array($items) ? $items : [],
        ];
    }

    private function scan(string $proc): ?array
    {
        $artisan = realpath(base_path('artisan'));
        $paths = glob($proc.'/[1-9]*/cmdline', GLOB_NOSORT);
        if (!$artisan || !is_readable($proc.'/self/cmdline') || $paths === false || $paths === []) {
            return null;
        }

        $items = [];
        foreach (['queue', 'bot_queue', 'bot_poll'] as $kind) {
            $items[$kind] = ['kind' => $kind, 'supervised' => 0, 'other' => 0];
        }

        foreach ($paths as $path) {
            $directory = dirname($path);
            $arguments = $this->arguments($path);
            if (!preg_match('/^php(?:[0-9.]+)?(?:-cli)?$/', basename($arguments[0]))) {
                continue;
            }

            foreach ($arguments as $index => $argument) {
                $command = $arguments[$index + 1] ?? '';
                if (basename($argument) !== 'artisan' || !in_array($command, ['queue:work', 'queue:listen', 'zjmf:bots:poll'], true)) {
                    continue;
                }

                $script = str_starts_with($argument, '/') ? $argument : $directory.'/cwd/'.$argument;
                if (realpath($script) !== $artisan) {
                    break;
                }

                $options = array_slice($arguments, $index + 2);
                if (!in_array('--once', $options, true) && !in_array('--stop-when-empty', $options, true)) {
                    $column = $this->underSupervisor($proc, $directory) ? 'supervised' : 'other';
                    $kinds = $command === 'zjmf:bots:poll' ? ['bot_poll'] : $this->queueKinds($options);
                    foreach ($kinds as $kind) {
                        $items[$kind][$column]++;
                    }
                }
                break;
            }
        }

        return array_values($items);
    }

    private function queueKinds(array $options): array
    {
        foreach ($options as $index => $option) {
            if ($option === '--queue' || str_starts_with($option, '--queue=')) {
                $value = $option === '--queue' ? ($options[$index + 1] ?? '') : substr($option, 8);
                $queues = array_map('trim', explode(',', $value));

                return match (true) {
                    !in_array('bots', $queues, true) => ['queue'],
                    array_diff($queues, ['bots', '']) === [] => ['bot_queue'],
                    default => ['queue', 'bot_queue'],
                };
            }
        }

        return ['queue'];
    }

    private function underSupervisor(string $proc, string $directory): bool
    {
        $status = @file_get_contents($directory.'/status') ?: '';
        if (!preg_match('/^PPid:[ \t]+([1-9][0-9]*)$/m', $status, $parent)) {
            return false;
        }

        $arguments = $this->arguments($proc.'/'.$parent[1].'/cmdline');
        $executable = basename($arguments[0]);

        return $executable === 'supervisord'
            || (str_starts_with($executable, 'python') && basename($arguments[1] ?? '') === 'supervisord');
    }

    private function arguments(string $path): array
    {
        return explode("\0", rtrim(@file_get_contents($path, length: 8192) ?: '', "\0"));
    }

    private function path(): string
    {
        return storage_path('framework/runtime-processes-'.hash('sha256', (string) gethostname()).'.json');
    }
}
