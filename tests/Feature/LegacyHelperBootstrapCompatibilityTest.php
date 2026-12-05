<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

final class LegacyHelperBootstrapCompatibilityTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->directory !== null) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    public static function bootstrapModes(): iterable
    {
        yield 'standalone defaults' => ['default', 317, null];
        yield 'extension calls helpers and provides optional functions' => ['extension', 317, 'extension'];
        yield 'existing optional functions survive loading' => ['existing', 315, 'existing'];
    }

    #[DataProvider('bootstrapModes')]
    public function test_loading_preserves_early_helper_visibility_and_optional_function_overrides(
        string $mode,
        int $registeredFunctions,
        ?string $override,
    ): void {
        $this->directory = sys_get_temp_dir().'/zjmf-helper-bootstrap-'.bin2hex(random_bytes(8));
        $support = $this->directory.'/app/Support';
        mkdir($support, 0700, true);
        $this->copySupportDirectory(dirname(__DIR__, 2).'/app/Support', $support);

        // Keep extension loading real while removing its unrelated business dependencies.
        file_put_contents($support.'/legacy_zjmf.php', <<<'PHP'
        <?php
        $GLOBALS['zjmf_loads'] = ($GLOBALS['zjmf_loads'] ?? 0) + 1;
        $GLOBALS['zjmf_calls'] = [
            configuration('company_name'), adminAddress(), getOsSvg('UBUNTU'),
            function_exists('asyncCurlMulti'), function_exists('password_decrypt'),
        ];
        PHP);
        if ($mode === 'extension') {
            mkdir($this->directory.'/app/res', 0700);
            file_put_contents($this->directory.'/app/res/common.php', <<<'PHP'
            <?php
            $GLOBALS['extension_loads'] = ($GLOBALS['extension_loads'] ?? 0) + 1;
            $GLOBALS['extension_before'] = [function_exists('now'), function_exists('json')];
            $GLOBALS['extension_calls'] = [
                configuration('company_name'), adminAddress(), getOsSvg('UBUNTU'),
                values2keys([' alpha ', ' 0 ']),
            ];
            if (!function_exists('now')) {
                function now() { return 'extension-now'; }
            }
            if (!function_exists('json')) {
                function json($data = [], $code = 200, $header = [], $options = []) { return 'extension-json'; }
            }
            PHP);
        }

        // A fresh PHP process avoids Composer's existing now()/json() helpers.
        // Its tiny app/config/Response fixtures never bootstrap or access a database.
        $script = <<<'PHP'
        function app($class) {
            return new class {
                public function remember($key, $callback) {
                    return ['company_name' => 'Fixture Cloud'];
                }
            };
        }
        function config($key) { return $key === 'database.admin_application' ? 'fixture-admin' : null; }
        class BootstrapResponse {
            public static function create($data, $type, $code, $header, $options) {
                return compact('data', 'type', 'code', 'header', 'options');
            }
        }
        class_alias(BootstrapResponse::class, 'think\Response');
        if ($argv[2] === 'existing') {
            function now() { return 'existing-now'; }
            function json($data = [], $code = 200, $header = [], $options = []) { return 'existing-json'; }
        }
        $before = get_defined_functions()['user'];
        require_once $argv[1];
        require_once $argv[1];
        $registered = array_values(array_diff(get_defined_functions()['user'], $before));
        echo json_encode([
            'registered' => count($registered),
            'retired' => array_values(array_intersect(['hook_add', 'shd_addon_url', 'getSystemHook', 'getneworderarr'], $registered)),
            'zjmf_loads' => $GLOBALS['zjmf_loads'],
            'zjmf_calls' => $GLOBALS['zjmf_calls'],
            'extension_loads' => $GLOBALS['extension_loads'] ?? 0,
            'extension_before' => $GLOBALS['extension_before'] ?? null,
            'extension_calls' => $GLOBALS['extension_calls'] ?? null,
            'constants' => [CMF_ROOT, APP_PATH, WEB_ROOT, UPLOAD_PATH],
            'now' => now(),
            'json' => json(['fixture' => 1], 202, ['X-Fixture' => 'preserved']),
            'values' => values2keys([' alpha ', ' 0 ']),
            'signature' => legacyAsyncPayloadSign(['b' => '2', 'a' => '1']),
        ], JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'error_reporting=-1',
            '-r', $script, $support.'/legacy_common.php', $mode,
        ], $this->directory.'/app', timeout: 10);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($registeredFunctions, $result['registered']);
        $this->assertSame([], $result['retired']);
        $this->assertSame(1, $result['zjmf_loads']);
        $this->assertSame(['Fixture Cloud', 'fixture-admin', 3, true, true], $result['zjmf_calls']);
        $this->assertSame([
            $this->directory.'/', $this->directory.'/app/',
            $this->directory.'/public/', $this->directory.'/uploads/',
        ], $result['constants']);
        $this->assertSame(['alpha' => 1, 0 => 1], $result['values']);
        $this->assertSame(sha1('12'), $result['signature']);

        if ($mode === 'extension') {
            $this->assertSame(1, $result['extension_loads']);
            $this->assertSame([false, false], $result['extension_before']);
            $this->assertSame(['Fixture Cloud', 'fixture-admin', 3, ['alpha' => 1, 0 => 1]], $result['extension_calls']);
        } else {
            $this->assertSame(0, $result['extension_loads']);
        }
        if ($override === null) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $result['now']);
            $this->assertSame([
                'data' => ['fixture' => 1], 'type' => 'json', 'code' => 202,
                'header' => ['X-Fixture' => 'preserved'], 'options' => [],
            ], $result['json']);
        } else {
            $this->assertSame($override.'-now', $result['now']);
            $this->assertSame($override.'-json', $result['json']);
        }
    }

    private function copySupportDirectory(string $source, string $destination): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($files as $file) {
            $target = $destination.substr($file->getPathname(), strlen($source));
            $file->isDir() ? mkdir($target, 0700) : copy($file->getPathname(), $target);
        }
    }
}
