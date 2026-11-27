<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class LegacyImageEncodingCompatibilityTest extends TestCase
{
    private string $fixtureDirectory;
    private string $webDirectory;
    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><title>系统图标</title></svg>';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->webDirectory = '/upload/common/system/compat-'.bin2hex(random_bytes(6));
        $this->fixtureDirectory = public_path(ltrim($this->webDirectory, '/'));
        mkdir($this->fixtureDirectory, 0775, true);
        file_put_contents($this->fixtureDirectory.'/fixture.svg', self::SVG);
        file_put_contents($this->fixtureDirectory.'/fixture.png', base64_decode(self::PNG));
        file_put_contents($this->fixtureDirectory.'/empty.svg', '');
        file_put_contents($this->fixtureDirectory.'/broken.svg', 'not an image');
        file_put_contents($this->fixtureDirectory.'/broken.png', 'not an image');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->fixtureDirectory.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->fixtureDirectory);
        parent::tearDown();
    }

    public function test_web_upload_paths_and_absolute_disk_paths_encode_the_same_svg(): void
    {
        $expected = 'data:image/svg+xml;base64,'.base64_encode(self::SVG);
        foreach ([$this->webDirectory, $this->fixtureDirectory] as $directory) {
            $this->assertSame($expected, base64EncodeImage($directory.'/fixture.svg'));
            $this->assertSame($expected, svgBase64EncodeImage($directory.'/fixture.svg'));
        }
    }

    public function test_raster_images_keep_their_mime_and_original_bytes(): void
    {
        foreach ([$this->webDirectory, $this->fixtureDirectory] as $directory) {
            $encoded = base64EncodeImage($directory.'/fixture.png');
            $this->assertStringStartsWith('data:image/png;base64,', $encoded);
            $this->assertSame(base64_decode(self::PNG), base64_decode(explode(',', $encoded, 2)[1], true));
        }
    }

    public function test_unavailable_or_invalid_images_return_empty_without_breaking_configuration_loading(): void
    {
        foreach ([null, '', $this->webDirectory.'/missing.svg', $this->webDirectory.'/empty.svg',
            $this->webDirectory.'/broken.svg',
            $this->fixtureDirectory.'/broken.png'] as $image) {
            $this->assertSame('', base64EncodeImage($image));
        }
        $this->assertSame('', svgBase64EncodeImage($this->webDirectory.'/missing.svg'));
        $this->assertSame('', svgBase64EncodeImage($this->webDirectory.'/empty.svg'));
        $this->assertSame('', svgBase64EncodeImage($this->webDirectory.'/broken.svg'));
    }

    public function test_web_upload_paths_load_with_the_sites_actual_open_basedir_boundary(): void
    {
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo json_encode([
            'svg' => base64EncodeImage($argv[1].'/fixture.svg'),
            'png' => base64EncodeImage($argv[1].'/fixture.png'),
            'missing' => base64EncodeImage($argv[1].'/missing.svg'),
            'svg_helper' => svgBase64EncodeImage($argv[1].'/fixture.svg'),
        ], JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINDIR.'/php', '-d', 'open_basedir='.base_path().PATH_SEPARATOR.'/tmp',
            '-r', $script, $this->webDirectory,
        ], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ]);
        $process->setTimeout(15);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        $data = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('data:image/svg+xml;base64,'.base64_encode(self::SVG), $data['svg']);
        $this->assertSame($data['svg'], $data['svg_helper']);
        $this->assertStringStartsWith('data:image/png;base64,', $data['png']);
        $this->assertSame('', $data['missing']);
    }
}
