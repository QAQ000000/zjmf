<?php

namespace Tests\Feature;

use App\Services\Http\DownstreamBinding;
use App\Services\Http\LegacyHttpClient;
use App\Services\Http\PublicHttpEndpoint;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyHttpClientCompatibilityTest extends TestCase
{
    private ?Process $server = null;
    private ?string $certificate = null;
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
        if ($this->certificate !== null) {
            unlink($this->certificate);
        }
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

    public function test_loopback_tls_requires_trust_unless_the_fixture_explicitly_disables_verification(): void
    {
        $this->certificate = tempnam(sys_get_temp_dir(), 'zjmf-test-tls-');
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($request, null, $key, 1, ['digest_alg' => 'sha256']);
        $this->assertTrue(openssl_x509_export($cert, $certificatePem));
        $this->assertTrue(openssl_pkey_export($key, $keyPem));
        file_put_contents($this->certificate, $certificatePem.$keyPem);

        $url = $this->startServer($this->certificate);
        $client = app(LegacyHttpClient::class);
        $batch = [['url' => $url.'/echo', 'data' => []]];
        $this->assertSame(400, $client->request($url.'/echo', [], 3, 'GET')['status']);
        foreach ([$client->batchPost($batch), $client->batch($batch)] as $result) {
            $this->assertSame(0, $result[0]['http_code'] ?? 0);
        }
        foreach ($this->xunhuClients($url.'/xunhu-signed') as $gateway) {
            try {
                $gateway->query_payment([]);
                $this->fail('The gateway accepted a certificate absent from the trust store.');
            } catch (\Exception $e) {
                $this->assertSame('返回数据解析失败', $e->getMessage());
            }
        }

        config(['zjmf.outbound_tls_verify' => false]);
        $this->assertSame('GET', $client->request($url.'/echo', [], 3, 'GET')['method']);
        $this->assertSame(200, $client->batchPost($batch)[0]['http_code']);
        $this->assertSame(200, $client->batch($batch)[0]['http_code']);
        foreach ($this->xunhuClients($url.'/xunhu-signed') as $gateway) {
            $this->assertSame('isolated-fixture', $gateway->query_payment([])['marker']);
        }
    }

    public function test_xunhu_clients_distinguish_a_trusted_response_from_a_nonmatching_signature(): void
    {
        $url = $this->startServer();
        foreach ($this->xunhuClients($url.'/xunhu-signed') as $gateway) {
            $this->assertSame('isolated-fixture', $gateway->query_payment([])['marker']);
        }
        foreach ($this->xunhuClients($url.'/xunhu-invalid') as $gateway) {
            try {
                $gateway->query_payment([]);
                $this->fail('The gateway accepted a response with a nonmatching signature.');
            } catch (\Exception $e) {
                $this->assertSame('返回数据签名校验失败', $e->getMessage());
            }
        }
    }

    public static function rejectedDownstreamAddresses(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/callback'];
        yield 'private' => ['https://192.168.1.2/callback'];
        yield 'reserved' => ['https://192.0.2.1/callback'];
        yield 'IPv6 local' => ['http://[::1]/callback'];
        yield 'non HTTP scheme' => ['file:///synthetic/callback'];
        yield 'mixed DNS answers' => ['https://mixed.example.invalid/callback'];
    }

    #[DataProvider('rejectedDownstreamAddresses')]
    public function test_downstream_bindings_and_both_transports_reject_non_public_targets(string $url): void
    {
        $this->partialMock(PublicHttpEndpoint::class)
            ->shouldReceive('resolve')->with('mixed.example.invalid')->andReturn(['8.8.8.8', '192.168.1.2']);
        $client = app(LegacyHttpClient::class);
        $this->assertSame(400, $client->downstreamRequest($url, [])['status']);
        $this->assertFalse($client->downstreamUpload($url, __FILE__, 'fixture.txt'));

        $this->expectException(\InvalidArgumentException::class);
        app(DownstreamBinding::class)->fromInput([
            'downstream_url' => $url, 'downstream_token' => str_repeat('b', 32), 'downstream_id' => 71,
        ]);
    }

    public function test_downstream_transport_pins_the_validated_address_and_refuses_redirects(): void
    {
        $port = parse_url($this->startServer(), PHP_URL_PORT);
        $name = 'downstream.example.invalid';
        $base = "http://{$name}:{$port}";
        // Use a synthetic validated DNS response to route traffic exclusively to the test server.
        $this->mock(PublicHttpEndpoint::class)->shouldReceive('inspect')->andReturn([$name, $port, '127.0.0.1']);

        $client = app(LegacyHttpClient::class);
        $echo = $client->downstreamRequest($base.'/echo', ['fixture' => 'ping'], 3);
        $this->assertSame($name.':'.$port, $echo['headers']['host']);
        $this->assertSame('fixture=ping', $echo['body']);
        $this->assertSame(302, $client->downstreamRequest($base.'/redirect', [], 3)['http_code']);
        $this->assertFalse($client->downstreamUpload($base.'/redirect', __FILE__, 'fixture.txt'));
    }

    private function xunhuClients(string $url): array
    {
        $config = ['api_key' => 'local-fixture-app', 'secret_key' => 'local-fixture-secret', 'gateway' => $url];

        return [new \gateways\hpj_alipay_pay\lib\XunhupayClient($config), new \gateways\hpj_wechat_pay\lib\XunhupayClient($config)];
    }

    private function startServer(?string $certificate = null): string
    {
        $command = [PHP_BINARY, base_path('tests/Fixtures/legacy_http_server.php')];
        if ($certificate !== null) {
            $command[] = $certificate;
        }
        $this->server = new Process($command, base_path());
        $this->server->start();
        $ready = $this->server->waitUntil(static fn (string $type, string $output): bool =>
            $type === Process::OUT && str_contains($output, "\n")
        );
        $this->assertTrue($ready, $this->server->getErrorOutput());
        return json_decode(trim($this->server->getOutput()), true, flags: JSON_THROW_ON_ERROR)['url'];
    }
}
