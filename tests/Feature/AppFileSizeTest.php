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

    private function fixture(array $limits = []): string
    {
        $root = sys_get_temp_dir().'/zjmf-app-file-size-'.bin2hex(random_bytes(8));
        $this->fixtureDirectory = $root;
        mkdir($root.'/app', 0700, true);
        mkdir($root.'/scripts', 0700);
        copy(dirname(__DIR__, 2).'/scripts/check-app-file-size.php', $root.'/scripts/check-app-file-size.php');
        file_put_contents($root.'/scripts/app-file-size-baseline.json', json_encode([
            'source_commit' => str_repeat('a', 40),
            'limit' => 600,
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

    private function runGate(string $root, int $exit, bool $update = false): void
    {
        $process = new Process([
            PHP_BINARY, '-n', $root.'/scripts/check-app-file-size.php', ...($update ? ['--update-baseline'] : []),
        ], $root);
        $process->run();

        $this->assertSame($exit, $process->getExitCode(), "App file-size gate output:\n"
            .$process->getOutput().$process->getErrorOutput());
    }
}
