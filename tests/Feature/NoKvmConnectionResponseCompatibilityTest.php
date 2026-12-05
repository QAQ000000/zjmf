<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NoKvmConnectionResponseCompatibilityTest extends TestCase
{
    public static function responses(): iterable
    {
        yield 'successful response' => [['code' => 0], 1, null];
        yield 'successful string code' => [['code' => '0'], 1, null];
        yield 'supplier error' => [['code' => 1, 'message' => 'Authentication refused'], 0, 'Authentication refused'];
        yield 'null response' => [null, 0, '连接失败，上游返回无效响应'];
        yield 'non JSON response' => ['<html>Bad gateway</html>', 0, '连接失败，上游返回无效响应'];
        yield 'false response' => [false, 0, '连接失败，上游返回无效响应'];
        yield 'empty response' => [[], 0, '连接失败，上游返回无效响应'];
        yield 'error without message' => [['code' => 500], 0, '连接失败，上游返回无效响应'];
    }

    #[DataProvider('responses')]
    public function test_connection_test_preserves_success_and_reports_invalid_supplier_responses($reply, int $expectedStatus, ?string $message): void
    {
        // Exercise the module's actual function with an isolated transport stub.
        if (!function_exists('Tests\\Fixtures\\NoKvmConnection\\nokvm_TestLink')) {
            $source = file_get_contents(public_path('plugins/servers/nokvm/nokvm.php'));
            $start = strpos($source, 'function nokvm_TestLink(');
            $end = strpos($source, '// 图表', $start);
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);
            eval('namespace Tests\\Fixtures\\NoKvmConnection; '
                .'function nokvm_CreateSign($value) { return []; } '
                .'function nokvm_GetUrl(...$arguments) { return "fixture://nokvm"; } '
                .'function nokvm_Curl(...$arguments) { return $GLOBALS["nokvm_connection_fixture_reply"]; } '
                .substr($source, $start, $end - $start));
        }
        $GLOBALS['nokvm_connection_fixture_reply'] = $reply;
        try {
            $expected = ['status' => 200, 'data' => ['server_status' => $expectedStatus]];
            if ($message !== null) {
                $expected['data']['msg'] = $message;
            }
            $this->assertSame($expected, \Tests\Fixtures\NoKvmConnection\nokvm_TestLink(['server_password' => 'synthetic']));
        } finally {
            unset($GLOBALS['nokvm_connection_fixture_reply']);
        }
    }
}
