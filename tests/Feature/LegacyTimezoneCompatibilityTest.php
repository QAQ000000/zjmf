<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyTimezoneCompatibilityTest extends TestCase
{
    public static function deploymentTimezones(): array
    {
        return [
            'legacy default' => [false, 'Asia/Shanghai', '2026-11-27 02:53:24'],
            'explicit deployment override' => ['UTC', 'UTC', '2026-11-26 18:53:24'],
        ];
    }

    #[DataProvider('deploymentTimezones')]
    public function test_bootstrap_keeps_legacy_day_boundaries_and_allows_explicit_overrides(
        string|false $configuredTimezone, string $expectedTimezone, string $expectedTime
    ): void {
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo json_encode([
            'configured' => config('app.timezone'),
            'effective' => date_default_timezone_get(),
            'cron_time' => date('Y-m-d H:i:s', 1795719204),
            'cipher' => config('app.cipher'),
        ], JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([PHP_BINDIR.'/php', '-r', $script], base_path(), [
            'APP_ENV' => 'testing',
            'APP_TIMEZONE' => $configuredTimezone,
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/zjmf-timezone-config-'.getmypid().'.php',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ]);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $actual = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($expectedTimezone, $actual['configured']);
        $this->assertSame($expectedTimezone, $actual['effective']);
        $this->assertSame($expectedTime, $actual['cron_time']);
        // A partial app.php must retain Laravel's other application defaults.
        $this->assertSame('AES-256-CBC', $actual['cipher']);
    }
}
