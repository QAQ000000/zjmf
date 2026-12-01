<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FrontendTemplatePathCompatibilityTest extends TestCase
{
    private string $fixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixtures = sys_get_temp_dir().'/zjmf-template-path-'.bin2hex(random_bytes(8));
        mkdir($this->fixtures.'/nested', 0775, true);
        foreach (['contract', 'contracthost', 'apimanage', 'admin_index', 'nested/summary'] as $name) {
            file_put_contents($this->fixtures.'/'.$name.'.blade.php', 'template:'.$name.'|@include(\'fixture::nested.child\')');
        }
        file_put_contents($this->fixtures.'/nested/child.blade.php', '{{ $message }}');
        file_put_contents($this->fixtures.'/absolute.blade.php', '<main>{{ $message }}</main>');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtures);
        parent::tearDown();
    }

    public static function logicalNames(): array
    {
        $cases = [];
        foreach (['contract', 'contracthost', 'apimanage', 'admin_index', 'nested/summary'] as $name) {
            $cases[$name] = [$name, $name];
            $cases['/'.$name] = ['/'.$name, $name];
        }
        return $cases;
    }

    #[DataProvider('logicalNames')]
    public function test_logical_names_and_nested_includes_resolve_inside_the_theme_under_open_basedir(string $name, string $expected): void
    {
        $html = $this->renderRestricted($name, ['message' => 'included value'], $this->fixtures);
        $this->assertSame('template:'.$expected.'|included value', $html);
    }

    public function test_explicit_absolute_template_files_remain_supported_under_open_basedir(): void
    {
        $this->assertSame('<main>explicit template</main>', $this->renderRestricted(
            $this->fixtures.'/absolute.blade.php', ['message' => 'explicit template'], $this->fixtures
        ));
    }

    public function test_missing_logical_templates_return_empty_without_probing_the_filesystem_root(): void
    {
        $this->assertSame('', $this->renderRestricted('/missing-template', [], $this->fixtures));
    }

    public static function realPages(): array
    {
        return [
            'contract list' => ['/contract', 'Synthetic contract 71'],
            'apply for contract' => ['/contracthost', 'Synthetic product 71'],
            'API management' => ['/apimanage', 'Synthetic API opening'],
        ];
    }

    #[DataProvider('realPages')]
    public function test_real_frontend_pages_render_with_the_sites_open_basedir_boundary(string $name, string $expected): void
    {
        $html = $this->renderRestricted($name, [
            'title' => 'Contracts', 'Ver' => 'test', 'Action' => '',
            'Lang' => ['api_no_open_title_total' => 'Synthetic API opening'],
            'data' => [
                'bases' => [], 'domainstatus' => [], 'status' => [],
                'lists' => [[
                    'id' => 71, 'status' => 2, 'pdf_num' => 'Synthetic contract 71',
                    'host_id' => 71, 'name' => 'Synthetic product 71', 'domain' => '',
                    'dedicatedip' => '', 'amount' => '10.00', 'create_time' => '2026-11-27',
                    'nextduedate' => '2026-12-27', 'domainstatus_zh' => ['name' => 'Active'],
                    'status_zh' => 'Pending signature', 'force' => 0,
                ]],
            ],
            'page_data' => ['Count' => 1, 'Limit' => 10, 'Pages' => ''],
            'pageInfo' => [
                'hosts' => [[
                    'id' => 71, 'name' => 'Synthetic product 71', 'domain' => '', 'dedicatedip' => '',
                    'amount' => '10.00', 'create_time' => 1, 'nextduedate' => 1,
                    'pdf_num' => '', 'pdf_status' => 0, 'status_zh' => ['name' => 'Paid', 'color' => '#000'],
                ]],
                'count' => 1, 'limit' => 10, 'pages' => '',
            ],
            'api_open' => 0, 'api_open_total' => 0, 'need_bind_phone' => 0, 'need_certify' => 0,
        ]);

        $this->assertStringContainsString($expected, $html);
        if ($name === '/contract') {
            $this->assertStringContainsString('id="myModal"', $html);
            $this->assertStringContainsString('id="signContract"', $html);
            $this->assertStringContainsString('data-target="#signContract" onclick="nowSign(71)"', $html);
            $this->assertStringNotContainsString('{include', $html);
            $this->assertStringNotContainsString('@include', $html);
        }
    }

    private function renderRestricted(string $template, array $vars, string $viewPath = ''): string
    {
        // Each child starts with fresh constants and the exact FPM open_basedir boundary.
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ($severity === E_WARNING || $severity === E_NOTICE) {
                throw new ErrorException($message, 0, $severity, $file, $line);
            }
            return false;
        });
        $vars = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
        if ($argv[3] !== '') {
            view()->addNamespace('fixture', $argv[3]);
            if ($argv[1] === $argv[3].'/absolute.blade.php') {
                $html = view()->file($argv[1], $vars)->render();
            } else {
                $name = 'fixture::'.str_replace('/', '.', ltrim($argv[1], '/'));
                $html = view()->exists($name) ? view($name, $vars)->render() : '';
            }
        } else {
            $html = app(App\Services\Theme\BladeRenderer::class)->renderBlade(
                'themes.clientarea.QRuser.'.ltrim($argv[1], '/'), $vars, config: ['autoinclude' => false],
            );
        }
        echo json_encode($html, JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINARY, '-d', 'open_basedir='.base_path().PATH_SEPARATOR.'/tmp',
            '-r', $script, $template, json_encode($vars, JSON_THROW_ON_ERROR), $viewPath,
        ], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 15);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
