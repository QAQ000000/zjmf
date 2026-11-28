<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class OpenApiDocumentSignatureCompatibilityTest extends TestCase
{
    public function test_document_renderers_load_without_deprecations_and_keep_their_argument_contract(): void
    {
        // Load the legacy class in a fresh interpreter so compile-time notices cannot be hidden by autoloading.
        $script = <<<'PHP'
error_reporting(E_ALL);
$deprecations = [];
set_error_handler(static function ($severity, $message) use (&$deprecations) {
    if ($severity === E_DEPRECATED) {
        $deprecations[] = $message;
        return true;
    }
    return false;
});
require $argv[1].'/resources/openapi_documents/src/ApiDoc.php';
require $argv[1].'/resources/openapi_documents/src/BootstrapApiDoc.php';
$class = new ReflectionClass(\itxq\apidoc\BootstrapApiDoc::class);
$renderer = $class->newInstanceWithoutConstructor();
$data = [[
    'name' => 'synthetic_status', 'type' => 'string', 'require' => 'required',
    'max' => '32', 'desc' => 'Synthetic description', 'example' => 'ready', 'child' => [],
]];
$results = [];
foreach (['_getReturnData', '_getParamData', '_getBasiceData', '_getCodeData'] as $name) {
    $method = $class->getMethod($name);
    $results[$name] = [
        'required' => $method->getNumberOfRequiredParameters(),
        'html' => $method->invoke($renderer, $data, 'Synthetic_action'),
        'named' => $method->invokeArgs($renderer, ['data' => $data, 'class_action_Name' => 'Synthetic_action']),
        'empty' => array_map(static fn ($value) => $method->invoke($renderer, $value, 'Synthetic_action'), [[], null, '', false]),
    ];
}
restore_error_handler();
echo json_encode(['deprecations' => $deprecations, 'results' => $results], JSON_THROW_ON_ERROR);
PHP;
        $projectRoot = dirname(__DIR__, 2);
        $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', '-r', $script, $projectRoot], $projectRoot, [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ]);
        $process->mustRun();

        $this->assertSame('', $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $result['deprecations']);
        foreach ([
            '_getReturnData' => ['返回参数', 'return'],
            '_getParamData' => ['请求参数', 'param'],
            '_getBasiceData' => ['参数说明', 'param'],
            '_getCodeData' => ['状态码说明', null],
        ] as $name => [$title, $suffix]) {
            $rendered = $result['results'][$name];
            $this->assertSame(2, $rendered['required'], $name);
            $this->assertSame(['', '', '', ''], $rendered['empty'], $name);
            $this->assertSame($rendered['html'], $rendered['named'], $name);
            $this->assertStringContainsString($title, $rendered['html']);
            $this->assertStringContainsString('synthetic_status', $rendered['html']);
            $this->assertStringContainsString('Synthetic description', $rendered['html']);
            $this->assertStringEndsWith('</table></div>', $rendered['html']);
            if ($suffix !== null) {
                $this->assertStringContainsString('Synthetic_action_'.$suffix.'_type_0_0', $rendered['html']);
                $this->assertStringContainsString('ready', $rendered['html']);
            }
        }
    }
}
