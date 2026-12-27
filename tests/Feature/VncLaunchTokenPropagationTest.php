<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class VncLaunchTokenPropagationTest extends TestCase
{
    public static function launchers(): array
    {
        return [
            'client console' => ['client', '/dcim/novnc'],
            'admin console' => ['admin', '/admin/dcim/novnc'],
        ];
    }

    #[DataProvider('launchers')]
    public function test_launcher_preserves_only_the_supplied_ticket_url(string $channel, string $path): void
    {
        $url = 'https://fixture.invalid'.$path.'?tmp_token='.str_repeat('a', 64);
        $result = $this->launch($channel, ['url' => $url]);
        $this->assertSame($path, $result['pathname']);
        $this->assertSame($url, $result['href']);
    }

    #[DataProvider('launchers')]
    public function test_launcher_does_not_wrap_a_supplier_page_again(string $channel, string $path): void
    {
        $url = 'https://supplier.invalid/dcim/novnc?id=9&tmp_token=fixture';
        $this->assertSame($url, $this->launch($channel, ['url' => $url])['href']);
    }

    private function launch(string $channel, array $parameters = []): array
    {
        $response = ['status' => 200, 'data' => $parameters];
        $process = new Process([
            'node', dirname(__DIR__).'/Fixtures/vnc_launch_script.cjs', $channel,
            json_encode($response, JSON_THROW_ON_ERROR),
        ]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
