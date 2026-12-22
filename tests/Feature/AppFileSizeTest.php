<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class AppFileSizeTest extends TestCase
{
    private ?string $fixtureDirectory = null;

    protected function tearDown(): void
    {
        if ($this->fixtureDirectory !== null) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->fixtureDirectory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->fixtureDirectory);
        }

        parent::tearDown();
    }

    public function test_app_files_satisfy_the_size_gate(): void
    {
        $this->runGate(dirname(__DIR__, 2), 0);
    }

    #[DataProvider('physicalLineBoundaries')]
    public function test_new_files_use_physical_lines(int $lines, string $ending, bool $trailing, int $exit): void
    {
        $root = $this->fixture();
        $this->writeFile('New.php', $lines, $ending, $trailing);

        $this->runGate($root, $exit);
        if ($exit !== 0) {
            $before = file_get_contents($root.'/scripts/app-file-size-baseline.json');
            $this->runGate($root, $exit, update: true);
            $this->assertSame($before, file_get_contents($root.'/scripts/app-file-size-baseline.json'));
        }
    }

    public static function physicalLineBoundaries(): iterable
    {
        foreach (["\n" => 'LF', "\r\n" => 'CRLF'] as $ending => $name) {
            foreach ([true, false] as $trailing) {
                $suffix = $trailing ? 'with trailing newline' : 'without trailing newline';
                yield "600 {$name} {$suffix}" => [600, $ending, $trailing, 0];
                yield "601 {$name} {$suffix}" => [601, $ending, $trailing, 1];
            }
        }
    }

    public function test_existing_file_growth_cannot_raise_the_baseline(): void
    {
        $root = $this->fixture(['app/Existing.php' => 700]);
        $this->writeFile('Existing.php', 700);
        $this->runGate($root, 0);
        $before = file_get_contents($root.'/scripts/app-file-size-baseline.json');

        $this->writeFile('Existing.php', 701);
        $this->runGate($root, 1);
        $this->runGate($root, 1, update: true);
        $this->assertSame($before, file_get_contents($root.'/scripts/app-file-size-baseline.json'));
    }

    public function test_gate_checks_admin_and_blade_source_and_ignores_bundled_assets(): void
    {
        $root = $this->fixture();
        foreach (['resources/admin/src/styles/vendors~app~fixture.vue', 'resources/admin/src/third-party/Widget.js',
            'resources/views/vendor/fixture.blade.php', 'public/admin/dist/app.js'] as $file) {
            $this->writeSource($root, $file, 601);
        }
        $this->runGate($root, 0);

        foreach (['resources/admin/src/views/Example.vue', 'resources/views/themes/cart/fixture.blade.php'] as $file) {
            $this->writeSource($root, $file, 600);
            $this->runGate($root, 0);
            $this->writeSource($root, $file, 601);
            $this->runGate($root, 1);
            unlink($root.'/'.$file);
        }
    }

    public function test_reductions_tighten_the_baseline_and_compliant_files_leave_it(): void
    {
        $root = $this->fixture(['app/Existing.php' => 700]);
        $this->writeFile('Existing.php', 650);
        $this->runGate($root, 1);
        $this->runGate($root, 0, update: true);
        $this->assertSame(['app/Existing.php' => 650], $this->baseline()['files']);
        $this->runGate($root, 0);

        $this->writeFile('Existing.php', 651);
        $this->runGate($root, 1, update: true);

        $this->writeFile('Existing.php', 600);
        $this->runGate($root, 1);
        $this->runGate($root, 0, update: true);
        $this->assertSame([], $this->baseline()['files']);
        $this->assertSame(str_repeat('a', 40), $this->baseline()['source_commit']);
        $this->runGate($root, 0);

        $this->writeFile('Existing.php', 601);
        $this->runGate($root, 1, update: true);
        $this->assertSame([], $this->baseline()['files']);
    }

    public function test_update_does_not_partially_apply_reductions_when_another_file_is_oversized(): void
    {
        $root = $this->fixture(['app/Existing.php' => 700]);
        $this->writeFile('Existing.php', 650);
        $this->writeFile('New.php', 601);
        $before = file_get_contents($root.'/scripts/app-file-size-baseline.json');

        $this->runGate($root, 1, update: true);
        $this->assertSame($before, file_get_contents($root.'/scripts/app-file-size-baseline.json'));
    }

    public function test_new_or_growing_long_methods_cannot_raise_the_baseline(): void
    {
        $root = $this->fixture(methods: ['Fixture::overLimit' => 101]);
        $baselinePath = $root.'/scripts/app-file-size-baseline.json';
        $baseline = file_get_contents($baselinePath);
        $source = "<?php\nclass Fixture {\n".self::method('atLimit', 100).self::method('overLimit', 101)."}\n";
        $path = $root.'/app/Fixture.php';
        file_put_contents($path, $source);

        foreach ([[], ['--update-baseline']] as $arguments) {
            $result = $this->runGate($root, 0, arguments: $arguments);
            $this->assertStringContainsString('Fixture::overLimit', $result);
            $this->assertStringContainsString('101 lines', $result);
            $this->assertStringNotContainsString('Fixture::atLimit', $result);
            $this->assertSame($baseline, file_get_contents($baselinePath));
        }

        foreach ([self::method('overLimit', 102), self::method('newLong', 101)] as $body) {
            file_put_contents($path, "<?php\nclass Fixture {\n".$body."}\n");
            $this->runGate($root, 1);
            $this->runGate($root, 1, update: true);
            $this->assertSame($baseline, file_get_contents($baselinePath));
        }

        $padded = $source.str_repeat("// File padding\n", 600 - substr_count($source, "\n"));
        file_put_contents($path, $padded);
        $this->runGate($root, 0);
        file_put_contents($path, $padded."// Line 601\n");
        $result = $this->runGate($root, 1, update: true);
        $this->assertStringContainsString('app/Fixture.php: 601 lines; new files must not exceed 600.', $result);
        $this->assertSame($baseline, file_get_contents($baselinePath));
    }

    public function test_method_baseline_ratchets_and_drops_compliant_methods(): void
    {
        $root = $this->fixture(methods: ['Fixture::old' => 103]);
        foreach ([102, 100] as $lines) {
            file_put_contents($root.'/app/Fixture.php', "<?php\nclass Fixture {\n".self::method('old', $lines)."}\n");
            $this->runGate($root, 1);
            $this->runGate($root, 0, update: true);
            $this->assertSame($lines > 100 ? ['Fixture::old' => $lines] : [], $this->baseline()['methods']);
            $this->runGate($root, 0);
        }
    }

    public function test_method_report_can_expand_the_default_sample(): void
    {
        $methods = [];
        foreach (range(1, 6) as $index) {
            $methods["Fixture{$index}::measured"] = 100 + $index;
        }
        $root = $this->fixture(methods: $methods);
        foreach (range(1, 6) as $index) {
            file_put_contents($root.'/app/Fixture'.$index.'.php', "<?php\nclass Fixture{$index} {\n"
                .self::method('measured', 100 + $index)."}\n");
        }
        $default = $this->runGate($root, 0);
        $expanded = $this->runGate($root, 0, arguments: ['--all-methods']);
        $this->assertStringContainsString('6 over 100 lines (showing 5)', $default);
        $this->assertStringContainsString('6 over 100 lines (showing 6)', $expanded);
        $this->assertSame(5, substr_count($default, '::measured'));
        $this->assertSame(6, substr_count($expanded, '::measured'));
        $this->assertStringNotContainsString('Fixture1::measured', $default);
        $previous = -1;
        foreach (range(6, 1) as $index) {
            $position = strpos($expanded, "Fixture{$index}::measured");
            $this->assertIsInt($position);
            $this->assertGreaterThan($previous, $position);
            $previous = $position;
        }
    }

    public function test_method_report_distinguishes_php_methods_from_other_braced_constructs(): void
    {
        $root = $this->fixture(methods: ['Fixture\\Example::withBraces' => 111]);
        $padding = str_repeat("    // Body padding.\n", 105);
        $source = "<?php\nnamespace Fixture;\nfunction outside(): void {\n".$padding."}\n"
            ."trait Example {\n    /** Method docs. */\n    public function withBraces(): void\n    {\n"
            .'        $closure = function (): void {'."\n".$padding."        };\n"
            .'        $text = "{ literal braces and $variable }";'."\n    }\n}\n"
            ."interface AbstractExample {\n    public function declaration(\n".$padding."    ): void;\n}\n";
        file_put_contents($root.'/app/Constructs.php', $source);
        $blade = $root.'/resources/views/example.blade.php';
        mkdir(dirname($blade), 0700, true);
        file_put_contents($blade, "<?php\nclass BladeExample {\n".self::method('excluded', 101)."}\n");

        $output = $this->runGate($root, 0, arguments: ['--all-methods']);
        $this->assertStringContainsString('app/Constructs.php:', $output);
        $this->assertStringContainsString('Example::withBraces', $output);
        $this->assertStringNotContainsString('outside', $output);
        $this->assertStringNotContainsString('declaration', $output);
        $this->assertStringNotContainsString('BladeExample', $output);
        $this->assertSame(1, substr_count($output, '::'));
    }

    public function test_method_start_includes_split_modifiers_and_excludes_docblocks(): void
    {
        $root = $this->fixture(methods: ['Fixture::split' => 101]);
        $doc = "/**\n".str_repeat(" * Method documentation.\n", 101)." */\n";
        $source = "<?php\nclass Fixture {\n".$doc."    #[\\Deprecated]\n"
            .str_replace('public function', "public\n    function", self::method('split', 100))."}\n";
        $source = str_replace("\n", "\r\n", $source);
        file_put_contents($root.'/app/Fixture.php', rtrim($source, "\r\n"));

        $result = $this->runGate($root, 0, arguments: ['--all-methods', '--update-baseline']);
        $this->assertStringContainsString('app/Fixture.php:107 Fixture::split: 101 lines', $result);
        $this->assertSame([], $this->baseline()['files']);
    }

    private static function method(string $name, int $lines): string
    {
        return "    public function {$name}(): void\n    {\n"
            .str_repeat("        // Method body.\n", $lines - 3)."    }\n";
    }

    private function fixture(array $limits = [], array $methods = []): string
    {
        $root = sys_get_temp_dir().'/zjmf-app-file-size-'.bin2hex(random_bytes(8));
        $this->fixtureDirectory = $root;
        mkdir($root.'/app', 0700, true);
        mkdir($root.'/scripts', 0700);
        copy(dirname(__DIR__, 2).'/scripts/check-app-file-size.php', $root.'/scripts/check-app-file-size.php');
        copy(dirname(__DIR__, 2).'/scripts/app-method-lines.php', $root.'/scripts/app-method-lines.php');
        file_put_contents($root.'/scripts/app-file-size-baseline.json', json_encode([
            'source_commit' => str_repeat('a', 40),
            'limit' => 600,
            'method_limit' => 100,
            'methods' => (object) $methods,
            'files' => (object) $limits,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");

        return $root;
    }

    private function writeFile(string $name, int $lines, string $ending = "\n", bool $trailing = true): void
    {
        $contents = implode($ending, ['<?php', ...array_fill(0, $lines - 1, '// Physical line, including comments.')]);
        file_put_contents($this->fixtureDirectory.'/app/'.$name, $contents.($trailing ? $ending : ''));
    }

    private function writeSource(string $root, string $file, int $lines): void
    {
        $directory = dirname($root.'/'.$file);
        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        file_put_contents($root.'/'.$file, str_repeat("source\n", $lines));
    }

    private function baseline(): array
    {
        return json_decode(file_get_contents($this->fixtureDirectory.'/scripts/app-file-size-baseline.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function runGate(string $root, int $exit, bool $update = false, array $arguments = []): string
    {
        $process = new Process([
            // Keep CLI extensions loaded for builds that provide PhpToken through tokenizer.so.
            PHP_BINARY, '-d', 'opcache.enable_cli=0', $root.'/scripts/check-app-file-size.php', ...($update ? ['--update-baseline'] : []), ...$arguments,
        ], $root);
        $process->run();

        $output = $process->getOutput().$process->getErrorOutput();
        $this->assertSame($exit, $process->getExitCode(), "App file-size gate output:\n".$output);

        return $output;
    }
}
