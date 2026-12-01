<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ThemeTplToBladeConverterTest extends TestCase
{
    private string $workspace;

    private string $source;

    private string $destination;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = sys_get_temp_dir().'/zjmf-tpl-converter-'.bin2hex(random_bytes(8));
        $this->source = $this->workspace.'/theme';
        $this->destination = $this->workspace.'/views/themes/clientarea/QRuser';
        File::ensureDirectoryExists($this->source);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workspace);

        parent::tearDown();
    }

    public function test_recursive_conversion_preserves_structure_and_uses_blade_syntax(): void
    {
        $this->writeTemplate('index.tpl', <<<'TPL'
            {include file="includes/head"}
            <main>{$title}{$trustedHtml|raw}
            {if condition="$enabled eq 1"}
            {volist name="$rows" id="row"}
                <span>{$row.name}</span>
            {/volist}
            {/if}
            </main>
            <script src="/themes/clientarea/QRuser/assets/js/app.js"></script>
            <script src="../themes/clientarea/QRuser/assets/js/public.js"></script>
            <link rel="stylesheet" href='/themes/clientarea/QRuser/assets_custom/css/global.css'>
            <script>window.title = '{$title}';</script>
            <a href="{$nextUrl}">Continue</a>
            <a href="/clientarea">Account</a>
            <style>@media (max-width: 900px) { .panel { display: none; } }</style>
            TPL);
        $this->writeTemplate('includes/head.tpl', '<header>{$title}</header>');
        File::put($this->source.'/theme.config', 'name:Fixture');

        $this->assertConversionSucceeds();

        $this->assertGeneratedFiles(['index.blade.php', 'includes/head.blade.php']);
        $source = File::get($this->destination.'/index.blade.php');
        $this->assertMatchesRegularExpression('/\{\{[^{}]*\$title\b[^{}]*\}\}/', $source);
        $this->assertMatchesRegularExpression('/\{!!\s*\(*\$trustedHtml\b/', $source);
        $this->assertMatchesRegularExpression('/@if\s*\([^\n]*==\s*1/', $source);
        $this->assertStringContainsString('@endif', $source);
        $this->assertMatchesRegularExpression('/@foreach\s*\([^\n]*\$rows[^\n]*as\s+(?:\$key\s*=>\s*)?\$row/', $source);
        $this->assertStringContainsString('@endforeach', $source);
        $this->assertMatchesRegularExpression('/@include(?:If)?\s*\(\s*[\'"]theme::includes\.head[\'"]/', $source);
        $this->assertStringContainsString("@themeAsset('assets/js/app.js')", $source);
        $this->assertMatchesRegularExpression('/@themeAsset\([^\n]*assets\/js\/public\.js/', $source);
        $this->assertStringContainsString("@themeAsset('assets_custom/css/global.css')", $source);
        $this->assertStringNotContainsString('/themes/clientarea/QRuser/', $source);
        $this->assertStringContainsString('jsFragment(', $source);
        $this->assertStringContainsString('::url(', $source);
        $this->assertStringContainsString('<a href="/clientarea">Account</a>', $source);
        $this->assertStringContainsString('@media (max-width: 900px) { .panel { display: none; } }', $source);
        $this->assertBladeCompiles('index.blade.php');
        $this->assertBladeCompiles('includes/head.blade.php');
    }

    public function test_selected_templates_and_existing_pilot_views_are_respected(): void
    {
        $this->writeTemplate('clientarea.tpl', '<main>{$welcome}</main>');
        $this->writeTemplate('orders/list.tpl', '<main>{$orders}</main>');
        $this->writeTemplate('unselected.tpl', '<main>{$other}</main>');
        File::ensureDirectoryExists($this->destination);
        $pilot = $this->destination.'/clientarea.blade.php';
        File::put($pilot, 'Handwritten Blade pilot');

        $this->assertConversionSucceeds(['clientarea.tpl', 'orders/list.tpl']);

        $this->assertGeneratedFiles(['clientarea.blade.php', 'orders/list.blade.php']);
        $this->assertSame('Handwritten Blade pilot', File::get($pilot));
        $this->assertSame('<main>{$welcome}</main>', File::get($this->source.'/clientarea.tpl'));
        $this->assertBladeCompiles('orders/list.blade.php');

        $this->assertConversionSucceeds(['clientarea.tpl'], force: true);

        $this->assertMatchesRegularExpression('/\{\{[^{}]*\$welcome\b[^{}]*\}\}/', File::get($pilot));
        $this->assertBladeCompiles('clientarea.blade.php');
    }

    public function test_invalid_selection_cannot_leave_a_partial_conversion(): void
    {
        $this->writeTemplate('valid.tpl', '<main>{$title}</main>');

        $process = $this->runConverter(['valid.tpl', '../outside.tpl']);

        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('outside.tpl', $process->getErrorOutput().$process->getOutput());
        $this->assertDirectoryDoesNotExist($this->destination);
    }

    public function test_unsupported_tag_aborts_the_batch_before_writing_earlier_templates(): void
    {
        $this->writeTemplate('a-valid.tpl', '<main>{$title}</main>');
        $this->writeTemplate('z-unsupported.tpl', '{switch name="$status"}fallback{/switch}');

        $process = $this->runConverter();

        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('z-unsupported.tpl', $process->getErrorOutput());
        $this->assertStringContainsString('{switch', $process->getErrorOutput());
        $this->assertDirectoryDoesNotExist($this->destination);
    }

    public function test_qruser_header_dashboard_login_and_registration_compile_in_isolation(): void
    {
        $theme = base_path('tests/Fixtures/legacy-themes/clientarea/QRuser');
        $templates = ['header.tpl', 'clientarea.tpl', 'login.tpl', 'register.tpl'];
        if (!is_file($theme.'/header.tpl')) {
            $this->markTestSkipped('QRuser source theme is required for the integration samples.');
        }

        $before = array_map(static fn (string $name): string => hash_file('sha256', $theme.'/'.$name), $templates);
        $this->assertConversionSucceeds($templates, source: $theme);

        $generated = ['header.blade.php', 'clientarea.blade.php', 'login.blade.php', 'register.blade.php'];
        $this->assertGeneratedFiles($generated);
        foreach ($generated as $name) {
            $source = File::get($this->destination.'/'.$name);
            $this->assertStringNotContainsString('/themes/clientarea/QRuser/assets', $source, $name);
            $this->assertDoesNotMatchRegularExpression('/\{(?:\$[A-Za-z_]|\/?(?:if|volist|foreach|include)\b)/', $source, $name);
            $this->assertBladeCompiles($name);
        }
        $this->assertStringContainsString('@themeAsset(', File::get($this->destination.'/header.blade.php'));
        $this->assertStringContainsString("id=\"sourceListBox\"", File::get($this->destination.'/clientarea.blade.php'));
        $this->assertSame($before, array_map(static fn (string $name): string => hash_file('sha256', $theme.'/'.$name), $templates));
    }

    private function writeTemplate(string $name, string $content): void
    {
        $path = $this->source.'/'.$name;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $content);
    }

    private function runConverter(array $selection = [], bool $force = false, ?string $source = null): Process
    {
        $process = new Process([
            PHP_BINARY, base_path('scripts/tpl-to-blade.php'),
            ...($force ? ['--force'] : []),
            $source ?? $this->source, $this->destination, ...$selection,
        ], base_path(), timeout: 30);
        $process->run();

        return $process;
    }

    private function assertConversionSucceeds(array $selection = [], bool $force = false, ?string $source = null): void
    {
        $process = $this->runConverter($selection, $force, $source);
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
    }

    private function assertGeneratedFiles(array $expected): void
    {
        $paths = array_map(static fn ($file): string => $file->getRelativePathname(), File::allFiles($this->destination));
        $this->assertEqualsCanonicalizing($expected, $paths);
    }

    private function assertBladeCompiles(string $name): void
    {
        $compiled = app('blade.compiler')->compileString(File::get($this->destination.'/'.$name));
        $path = $this->workspace.'/lint.php';
        File::put($path, $compiled);
        $lint = new Process([PHP_BINARY, '-n', '-l', $path]);
        $lint->run();
        $this->assertTrue($lint->isSuccessful(), $name."\n".$lint->getErrorOutput().$lint->getOutput());
    }
}
