<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DcimConsoleReferenceCompatibilityTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/zjmf-console-reference-'.bin2hex(random_bytes(8));
        mkdir($this->directory.'/common/default', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->directory);
        parent::tearDown();
    }

    public static function consoleActions(): array
    {
        return ['KVM' => ['kvm', 'ipmiKvm'], 'IKVM' => ['ikvm', 'ipmiIkvm']];
    }

    #[DataProvider('consoleActions')]
    public function test_successful_console_download_returns_the_original_filename_and_content(
        string $method, string $action
    ): void {
        $result = $this->runConsole($method, 'success');
        $this->assertSame(200, $result['status']);
        $this->assertSame('console', $result['name']);
        $this->assertSame('<jnlp>Synthetic console</jnlp>', $result['data']['content']);
        $this->assertSame($result['data']['content'], file_get_contents($this->directory.'/common/default/console.jnlp'));
        $this->assertNotEmpty($result['token']);
        $this->assertSame([
            ['server' => 1], ['action' => $action, 'data' => ['id' => 99, 'hostid' => 77]],
            ['download' => 'https://synthetic.invalid/java/console.jnlp'],
        ], $result['requests']);
        $this->assertSame([[
            'description' => '模块命令:获取'.$method.'成功 - Host ID:77', 'userid' => 17,
            'type' => 2, 'typeDataId' => 77,
        ]], $result['logs']);
    }

    #[DataProvider('consoleActions')]
    public function test_console_rejection_keeps_the_business_error_and_writes_no_console_file(
        string $method, string $action
    ): void {
        $result = $this->runConsole($method, 'error');
        $this->assertSame(400, $result['status']);
        $this->assertSame('下载java失败', $result['msg']);
        $this->assertSame([
            ['server' => 1], ['action' => $action, 'data' => ['id' => 99, 'hostid' => 77]],
        ], $result['requests']);
        $this->assertSame([], glob($this->directory.'/common/default/*'));
    }

    private function runConsole(string $method, string $scenario): array
    {
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/dcim_console_reference.php'),
            $this->directory, $method, $scenario,
        ], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        ]);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
