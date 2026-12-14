<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class SmsPluginWorkingDirectoryTest extends TestCase
{
    public static function workingDirectories(): array
    {
        return ['web entry' => ['public'], 'application root' => ['']];
    }

    #[DataProvider('workingDirectories')]
    public function test_qcloud_plugin_and_its_sdk_load_without_relying_on_the_process_working_directory(string $directory): void
    {
        $this->assertProbe('plugin', $directory, 'Qcloudsms', 'vendor');
    }

    public function test_bundled_qcloud_sdk_also_works_independently_of_the_application_loader(): void
    {
        $this->assertProbe('standalone', 'public', null, 'public/plugins/sms/qcloudsms/vendor');
    }

    private function assertProbe(string $mode, string $directory, ?string $name, string $vendor): void
    {
        $process = new Process([
            PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', '-d', 'memory_limit=512M',
            '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', base_path('tests/Fixtures/qcloud_sms_sdk_probe.php'), $mode,
        ], base_path($directory));
        $process->setTimeout(30)->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $this->assertSame([
            'plugin' => $name,
            'guzzle' => $vendor.'/guzzlehttp/guzzle/src/Client.php',
            'legacy_sdk' => true,
            'action' => 'SendSms',
            'template' => ['42'],
            'request_id' => 'fixture',
        ], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
    }
}
