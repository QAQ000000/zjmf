<?php

namespace Tests\Feature;

use App\Services\System\RuntimeProcessStatus;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class RuntimeProcessStatusTest extends TestCase
{
    public function test_reports_only_long_running_processes_for_the_current_application(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-runtime-'.bin2hex(random_bytes(8));
        $storage = storage_path();
        $proc = $directory.'/proc';
        File::ensureDirectoryExists($directory.'/framework');
        $this->app->useStoragePath($directory);

        try {
            $status = app(RuntimeProcessStatus::class);
            $this->assertSame('unavailable', $status->read()['status']);
            $this->process($proc, 'self', ['php']);
            $this->process($proc, '10', ['python3', '/usr/bin/supervisord']);
            $this->process($proc, '11', ['php', '-d', 'memory_limit=256M', 'artisan', 'queue:work'], 10);
            File::link(base_path(), $proc.'/11/cwd');
            $this->process($proc, '12', ['php8.4', base_path('artisan'), 'queue:work', '--queue', 'bots'], 10);
            $this->process($proc, '13', ['php', base_path('artisan'), 'zjmf:bots:poll', 'telegram'], 10);
            $this->process($proc, '14', ['php', base_path('artisan'), 'queue:listen', '--queue=default,bots']);
            $this->process($proc, '15', ['php', base_path('artisan'), 'queue:work', '--once'], 10);
            $this->process($proc, '16', ['php', base_path('artisan'), 'zjmf:bots:poll', '--once'], 10);
            File::ensureDirectoryExists($directory.'/other-site');
            File::put($directory.'/other-site/artisan', '');
            $this->process($proc, '17', ['php', $directory.'/other-site/artisan', 'queue:work'], 10);

            $status->capture($proc);
            $snapshot = $status->read();
            $this->assertSame('available', $snapshot['status']);
            $this->assertSame([
                ['kind' => 'queue', 'supervised' => 1, 'other' => 1],
                ['kind' => 'bot_queue', 'supervised' => 1, 'other' => 1],
                ['kind' => 'bot_poll', 'supervised' => 1, 'other' => 0],
            ], $snapshot['items']);
            $this->travel(31)->minutes();
            $this->assertSame([
                'status' => 'stale', 'checked_at' => $snapshot['checked_at'], 'items' => [],
            ], $status->read());
            $status->capture($directory.'/unavailable');
            $this->assertSame('unavailable', $status->read()['status']);
        } finally {
            $this->travelBack();
            $this->app->useStoragePath($storage);
            File::deleteDirectory($directory);
        }
    }

    private function process(string $proc, string $pid, array $arguments, int $parent = 1): void
    {
        $path = $proc.'/'.$pid;
        File::ensureDirectoryExists($path);
        File::put($path.'/cmdline', implode("\0", $arguments)."\0");
        File::put($path.'/status', "PPid:\t".$parent."\n");
    }
}
