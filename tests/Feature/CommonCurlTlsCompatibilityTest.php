<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class CommonCurlTlsCompatibilityTest extends TestCase
{
    private ?Process $server = null;
    private ?string $directory = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        if ($this->directory !== null) {
            foreach (glob($this->directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    public static function requests(): array
    {
        return [
            'GET query' => ['GET', ['item' => 'loopback', 'limit' => 2], []],
            'form POST' => ['POST', ['note' => 'A&+= 测试', 'count' => 2], []],
            'JSON POST' => ['POST', '{"note":"A&+= 测试","count":2}', ['Content-Type: application/json']],
        ];
    }

    #[DataProvider('requests')]
    public function test_tls12_retry_preserves_the_request_and_executes_http_only_once(
        string $method, array|string $data, array $headers
    ): void {
        $url = $this->startServer('tls12_only');
        $result = commonCurl($url.'/echo', $data, 5, $method, [...$headers, 'X-Fixture-Marker: retry-test']);

        $this->assertSame(200, $result['status']);
        $this->assertSame($method, $result['fixture']['method']);
        $this->assertSame('retry-test', $result['fixture']['marker']);
        $this->assertSame($method === 'GET' ? '/echo?item=loopback&limit=2' : '/echo', $result['fixture']['target']);
        $body = $method === 'GET' ? '' : (is_array($data) ? http_build_query($data) : $data);
        $this->assertSame(hash('sha256', $body), $result['fixture']['body_sha256']);
        if ($method === 'POST') {
            $this->assertSame(is_array($data) ? 'application/x-www-form-urlencoded' : 'application/json', $result['fixture']['content_type']);
        }
        $events = $this->events();
        $connections = $this->ofType($events, 'connection');
        $requests = $this->ofType($events, 'request');
        $this->assertCount(2, $connections);
        $this->assertSame([true, false], array_column($connections, 'tls13_offered'));
        $this->assertSame([true, false], array_column($connections, 'rejected'));
        $this->assertCount(1, $requests);
        $this->assertSame('TLSv1.2', $requests[0]['protocol']);
    }

    public static function establishedResponses(): array
    {
        return [
            'normal TLS response' => ['normal', 200],
            'HTTP failure after successful TLS' => ['http_error', 400],
        ];
    }

    #[DataProvider('establishedResponses')]
    public function test_established_tls_and_http_errors_do_not_trigger_a_retry(string $mode, int $status): void
    {
        $result = commonCurl($this->startServer($mode).'/once', ['count' => 1], 5);

        $this->assertSame($status, $result['status']);
        if ($mode === 'http_error') {
            $this->assertSame(503, $result['http_code']);
            $this->assertSame('请求失败,HTTP状态码:503', $result['msg']);
        }
        $events = $this->events();
        $this->assertCount(1, $this->ofType($events, 'connection'));
        $this->assertCount(1, $this->ofType($events, 'request'));
    }

    public function test_tls_failure_after_a_redirect_does_not_replay_the_original_post(): void
    {
        $result = commonCurl($this->startServer('redirect_failure').'/redirect', ['count' => 1], 5);

        $this->assertSame(400, $result['status']);
        $this->assertStringStartsWith('CURL ERROR:', $result['msg']);
        $events = $this->events();
        $this->assertCount(2, $this->ofType($events, 'connection'));
        $requests = $this->ofType($events, 'request');
        $this->assertCount(1, $requests);
        $this->assertSame('POST', $requests[0]['method']);
        $this->assertSame('/redirect', $requests[0]['path']);
    }

    private function startServer(string $mode): string
    {
        // This loopback fixture uses an ephemeral self-signed certificate.
        config(['zjmf.outbound_tls_verify' => false]);
        $this->directory = sys_get_temp_dir().'/zjmf-common-curl-tls-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        $this->server = new Process([
            PHP_BINARY, base_path('tests/Fixtures/common_curl_tls.php'), $mode, $this->directory,
        ], base_path(), null, null, 10);
        $this->server->start();
        $ready = $this->server->waitUntil(static fn (string $type, string $output): bool =>
            $type === Process::OUT && str_contains($output, "\n")
        );
        $this->assertTrue($ready, $this->server->getErrorOutput());
        return json_decode(trim($this->server->getOutput()), true, 512, JSON_THROW_ON_ERROR)['url'];
    }

    private function events(): array
    {
        $this->assertSame('', $this->server->getErrorOutput());
        $events = array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            file($this->directory.'/events.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
        );
        $this->assertSame([], $this->ofType($events, 'fixture_error'));
        return $events;
    }

    private function ofType(array $events, string $type): array
    {
        return array_values(array_filter($events, static fn (array $event): bool => $event['event'] === $type));
    }
}
