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
        $code = 'require '.var_export(base_path('vendor/autoload.php'), true).';'
            .'$app = require '.var_export(base_path('bootstrap/app.php'), true).';'
            .'$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();'
            .'$class = new ReflectionClass(sms\\qcloudsms\\QcloudsmsPlugin::class);'
            .'$plugin = $class->newInstanceWithoutConstructor();'
            .'echo json_encode([$plugin->info["name"], class_exists(TencentCloud\\Sms\\V20190711\\SmsClient::class)]);';
        $process = new Process([PHP_BINARY, '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0', '-d', 'memory_limit=512M', '-r', $code], base_path($directory));
        $process->setTimeout(30)->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame(['Qcloudsms', true], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('', $process->getErrorOutput());
    }
}
