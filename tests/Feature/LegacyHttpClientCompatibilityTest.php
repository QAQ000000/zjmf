<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyHttpClientCompatibilityTest extends TestCase
{
    private ?Process $server = null;
    private mixed $originalUserAgent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->originalUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $_SERVER['HTTP_USER_AGENT'] = 'SyntheticLegacyHttpFixture';
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        if ($this->originalUserAgent === null) {
            unset($_SERVER['HTTP_USER_AGENT']);
        } else {
            $_SERVER['HTTP_USER_AGENT'] = $this->originalUserAgent;
        }
        parent::tearDown();
    }

    public function test_get_keeps_zero_false_and_null_parameters_like_the_old_version(): void
    {
        $response = commonCurl($this->startServer().'/echo', [
            'zero' => 0, 'string_zero' => '0', 'disabled' => false, 'missing' => null, 'blank' => '',
        ], 3, 'GET');

        $this->assertSame('GET', $response['method']);
        $this->assertSame('/echo?zero=0&string_zero=0&disabled=0&missing=&blank=', $response['target']);
        $this->assertSame('', $response['body']);
    }

    public static function writeRequests(): array
    {
        return [
            'form POST' => ['POST', ['value' => 'A&+= 中文', 'zero' => 0], [], 'value=A%26%2B%3D+%E4%B8%AD%E6%96%87&zero=0'],
            'raw JSON POST' => ['POST', '{"value":"A&+= 中文","zero":0}', ['Content-Type: application/json'], '{"value":"A&+= 中文","zero":0}'],
            'form PUT' => ['PUT', ['value' => 'A&+'], [], 'value=A%26%2B'],
            'raw DELETE' => ['DELETE', '{"value":0}', ['Content-Type: application/json'], '{"value":0}'],
        ];
    }

    #[DataProvider('writeRequests')]
    public function test_compatibility_shell_preserves_methods_bodies_and_headers(string $method, array|string $data, array $headers, string $body): void
    {
        $response = commonCurl($this->startServer().'/echo', $data, 3, strtolower($method), [...$headers, 'X-Legacy-Marker: contract']);

        $this->assertSame($method, $response['method']);
        $this->assertSame($body, $response['body']);
        $this->assertSame('contract', $response['headers']['x-legacy-marker']);
        $this->assertSame(request()->host(), $response['headers']['referer']);
    }

    public function test_single_request_keeps_legacy_scalar_null_and_http_error_results(): void
    {
        $url = $this->startServer();
        $this->assertSame(0, commonCurl($url.'/scalar', [], 3, 'GET'));
        $this->assertNull(commonCurl($url.'/invalid-json', [], 3, 'GET'));
        $this->assertSame([
            'status' => 400, 'msg' => '请求失败,HTTP状态码:503', 'http_code' => 503,
            'content' => '{"upstream":"unavailable"}',
        ], commonCurl($url.'/http-error', [], 3, 'GET'));
        $this->assertSame('/echo', commonCurl($url.'/redirect', [], 3, 'GET')['target']);
    }

    public function test_single_request_reports_transport_failure_and_timeout_without_throwing(): void
    {
        $url = $this->startServer();
        foreach (['disconnect', 'hang'] as $endpoint) {
            $result = commonCurl($url.'/'.$endpoint, [], 1, 'GET');
            $this->assertSame(400, $result['status']);
            $this->assertStringStartsWith('CURL ERROR:', $result['msg']);
        }
    }

    public function test_both_batch_contracts_keep_request_keys_and_parallel_dispatch(): void
    {
        $url = $this->startServer();
        $input = [17 => ['url' => $url.'/barrier?group=form', 'data' => ['zero' => 0]],
            'server-b' => ['url' => $url.'/barrier?group=form', 'data' => ['zero' => 0]]];
        $responses = batch_curl_post($input, 3);
        $this->assertSame([17, 'server-b'], array_keys($responses));
        foreach ($responses as $response) {
            $this->assertSame(200, $response['http_code']);
            $this->assertTrue($response['data']['concurrent']);
            $this->assertSame('POST', $response['data']['method']);
            $this->assertSame('zero=0', $response['data']['body']);
            $this->assertSame('SyntheticLegacyHttpFixture', $response['data']['headers']['user-agent']);
        }

        $input = [17 => ['url' => $url.'/barrier?group=raw', 'data' => '{"value":0}', 'header' => ['Content-Type: application/json', 'X-Legacy-Marker: batch']],
            'server-b' => ['url' => $url.'/barrier?group=raw', 'data' => '{"value":0}', 'header' => ['Content-Type: application/json', 'X-Legacy-Marker: batch']]];
        $responses = batch_curl($input, 'put', 3);
        $this->assertSame([17, 'server-b'], array_keys($responses));
        foreach ($responses as $response) {
            $this->assertTrue($response['data']['concurrent']);
            $this->assertSame('PUT', $response['data']['method']);
            $this->assertSame('{"value":0}', $response['data']['body']);
            $this->assertSame('batch', $response['data']['headers']['x-legacy-marker']);
        }
    }

    public function test_batch_entry_points_preserve_their_distinct_error_and_json_shapes(): void
    {
        $url = $this->startServer();
        $input = [];
        foreach (['invalid-json', 'scalar', 'http-error', 'disconnect', 'hang'] as $endpoint) {
            $input[$endpoint] = ['url' => $url.'/'.$endpoint, 'data' => []];
        }
        $client = app(LegacyHttpClient::class);
        $post = $client->batchPost($input, 1);
        $batch = $client->batch($input, 'POST', 1);

        $this->assertNull($post['invalid-json']['data']);
        $this->assertSame(0, $post['scalar']['data']);
        $this->assertSame([], $batch['invalid-json']['data']);
        $this->assertSame([], $batch['scalar']['data']);
        foreach ([$post, $batch] as $responses) {
            $this->assertSame(200, $responses['http-error']['status']);
            $this->assertSame(503, $responses['http-error']['http_code']);
            $this->assertSame(['upstream' => 'unavailable'], $responses['http-error']['data']);
            foreach (['disconnect', 'hang'] as $endpoint) {
                // Existing multi-cURL helpers do not read CURLMSG_DONE errors.
                // Keep their current shape here; changing error handling is separate.
                $this->assertSame(200, $responses[$endpoint]['status']);
                $this->assertSame(0, $responses[$endpoint]['http_code']);
            }
        }
        $this->assertNull($post['disconnect']['data']);
        $this->assertNull($post['hang']['data']);
        $this->assertSame([], $batch['disconnect']['data']);
        $this->assertSame([], $batch['hang']['data']);
        $this->assertSame([], $client->batchPost([], 1));
        $this->assertSame([], $client->batch([], 'GET', 1));
    }

    private function startServer(): string
    {
        $this->server = new Process([PHP_BINARY, base_path('tests/Fixtures/legacy_http_server.php')], base_path());
        $this->server->start();
        $ready = $this->server->waitUntil(static fn (string $type, string $output): bool =>
            $type === Process::OUT && str_contains($output, "\n")
        );
        $this->assertTrue($ready, $this->server->getErrorOutput());
        return json_decode(trim($this->server->getOutput()), true, flags: JSON_THROW_ON_ERROR)['url'];
    }
}
