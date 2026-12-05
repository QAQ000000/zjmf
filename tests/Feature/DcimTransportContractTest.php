<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class DcimTransportContractTest extends TestCase
{
    private ?Process $server = null;
    private mixed $userAgent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $_SERVER['HTTP_USER_AGENT'] = 'SyntheticDcimTransport';
    }

    protected function tearDown(): void
    {
        $this->server?->stop();
        if ($this->userAgent === null) {
            unset($_SERVER['HTTP_USER_AGENT']);
        } else {
            $_SERVER['HTTP_USER_AGENT'] = $this->userAgent;
        }
        parent::tearDown();
    }

    public function test_physical_post_keeps_form_credentials_and_raw_console_download(): void
    {
        $url = $this->server();
        $dcim = new class extends Dcim {
            public function __construct() {}
        };
        $dcim->url = $url;
        $dcim->username = 'fixture-user';
        $dcim->password = 'fixture&secret';
        $dcim->error = false;

        $result = $dcim->post('fixture', ['zero' => 0, 'blank' => '', 'value' => '中文&+'], 3);

        $this->assertSame('POST', $result['method']);
        $this->assertSame('/index.php?m=api&a=fixture', $result['target']);
        $this->assertSame('zero=0&blank=&value=%E4%B8%AD%E6%96%87%26%2B&username=fixture-user&password=fixture%26secret', $result['body']);
        $this->assertSame('SyntheticDcimTransport', $result['headers']['user-agent']);
        $this->assertSame('0', $dcim->curl_get($url.'/scalar', 3));
        $this->assertSame('not-json', $dcim->curl_get($url.'/invalid-json', 3));
    }

    public function test_bms_keeps_access_headers_http_error_and_scalar_fallback(): void
    {
        $dcim = new class extends Dcim {
            public function __construct() {}
        };
        $dcim->url = $this->server();
        $dcim->username = 'fixture-user';
        $dcim->password = 'fixture-token';

        $echo = $dcim->bmsCurl('/echo', ['zero' => 0], 'PUT', 3);

        $this->assertSame('PUT', $echo['method']);
        $this->assertSame('zero=0', $echo['body']);
        $this->assertSame('fixture-user', $echo['headers']['access-user']);
        $this->assertSame('fixture-token', $echo['headers']['access-token']);
        $this->assertSame(0, $echo['code']);
        $this->assertSame(['code' => 0], $dcim->bmsCurl('/scalar', [], 'GET', 3));
        $this->assertSame([
            'status' => 400, 'msg' => '请求失败,HTTP状态码:503', 'http_code' => 503,
            'content' => '{"upstream":"unavailable"}', 'code' => 400,
        ], $dcim->bmsCurl('/http-error', [], 'GET', 3));
    }

    public static function cloudRequests(): array
    {
        return [
            'form post' => ['POST', ['zero' => 0, 'value' => '中文&+'], '/v1/echo', 'zero=0&value=%E4%B8%AD%E6%96%87%26%2B'],
            'raw put' => ['PUT', '{"zero":0}', '/v1/echo', '{"zero":0}'],
            'delete' => ['DELETE', ['zero' => 0], '/v1/echo', 'zero=0'],
            'upper get' => ['GET', ['zero' => 0, 'value' => 'A&+'], '/v1/echo?zero=0&value=A%26%2B', ''],
            'lower get' => ['get', ['zero' => 0], '/v1/echo', ''],
        ];
    }

    #[DataProvider('cloudRequests')]
    public function test_cloud_preserves_method_case_query_body_headers_and_raw_origin(string $method, array|string $data, string $target, string $body): void
    {
        $cloud = new class extends DcimCloud {
            public function __construct($serverid = 0) {}
        };
        $cloud->url = $this->server();
        $cloud->account_type = 'default';

        $result = $cloud->basecurl('/echo', $data, 3, $method, ['access-token: fixture-token']);

        $this->assertSame('success', $result['status']);
        $this->assertSame(strtoupper($method), $result['data']['method']);
        $this->assertSame($target, $result['data']['target']);
        $this->assertSame($body, $result['data']['body']);
        $this->assertSame('fixture-token', $result['data']['headers']['access-token']);
        $this->assertSame('WHMCS', $result['data']['headers']['user-agent']);
        $this->assertSame($result['data'], json_decode($result['origin'], true, flags: JSON_THROW_ON_ERROR));
    }

    private function server(): string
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
