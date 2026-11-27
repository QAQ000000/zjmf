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
    public function test_launch_preserves_encoded_host_token_and_existing_console_parameters(string $channel, string $path): void
    {
        $token = 'Synthetic+host/token=with+padding/==';
        $result = $this->launch($channel, ['host_token' => $token]);

        $this->assertSame($path, $result['pathname']);
        $this->assertSame('Synthetic-VNC-password', $result['password']);
        $this->assertSame(base64_encode('wss://console.example.invalid/websockify'), $result['url']);
        $this->assertSame($token, $result['host_token']);
    }

    #[DataProvider('launchers')]
    public function test_launch_accepts_legacy_responses_without_a_host_token(string $channel, string $path): void
    {
        $result = $this->launch($channel);

        $this->assertSame($path, $result['pathname']);
        $this->assertSame('Synthetic-VNC-password', $result['password']);
        $this->assertSame(base64_encode('wss://console.example.invalid/websockify'), $result['url']);
        $this->assertSame('', $result['host_token']);
    }

    private function launch(string $channel, array $parameters = []): array
    {
        $response = ['status' => 200, 'data' => [
            'password' => 'Synthetic-VNC-password',
            'url' => base64_encode('wss://console.example.invalid/websockify'),
        ] + $parameters];
        $process = new Process([
            'node', dirname(__DIR__).'/Fixtures/vnc_launch_script.cjs', $channel,
            json_encode($response, JSON_THROW_ON_ERROR),
        ]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
