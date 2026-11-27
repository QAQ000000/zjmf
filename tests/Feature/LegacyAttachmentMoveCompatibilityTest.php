<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class LegacyAttachmentMoveCompatibilityTest extends TestCase
{
    private string $directory;
    private string $destination;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/zjmf-attachment-move-'.bin2hex(random_bytes(6));
        parent::setUp();
        mkdir($this->directory.'/staging/', 0700, true);
        $this->destination = $this->directory.'/attachments/';
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public static function emptyAttachments(): array
    {
        return [
            'omitted or null' => [null],
            'empty string' => [''],
            'empty array' => [[]],
            'empty array members' => [['', '']],
        ];
    }

    #[DataProvider('emptyAttachments')]
    public function test_empty_attachments_return_an_empty_list_without_moving_anything(mixed $files): void
    {
        $this->assertSame([], $this->move('moveToList', $files, $this->destination));
        $this->assertDirectoryDoesNotExist($this->destination);
        $this->assertSame([], array_values(array_diff(scandir($this->directory.'/staging/'), ['.', '..'])));
    }

    public function test_a_single_filename_moves_and_returns_a_list_of_decoded_names(): void
    {
        file_put_contents($this->directory.'/staging/stored^report&notes.txt', 'Synthetic attachment');

        $result = $this->move('moveToList', 'stored^report&amp;notes.txt', $this->destination);

        $this->assertSame(['stored^report&notes.txt'], $result);
        $this->assertSame('Synthetic attachment', file_get_contents($this->destination.$result[0]));
        $this->assertFileDoesNotExist($this->directory.'/staging/stored^report&notes.txt');
    }

    public function test_multiple_attachments_preserve_every_filename_and_its_order(): void
    {
        file_put_contents($this->directory.'/staging/first.txt', 'First synthetic attachment');
        file_put_contents($this->directory.'/staging/second.txt', 'Second synthetic attachment');

        $result = $this->move('moveToList', ['', 'first.txt', '', 'second.txt'], $this->destination);

        $this->assertSame(['first.txt', 'second.txt'], $result);
        $this->assertSame('First synthetic attachment', file_get_contents($this->destination.'first.txt'));
        $this->assertSame('Second synthetic attachment', file_get_contents($this->destination.'second.txt'));
        $this->assertFileDoesNotExist($this->directory.'/staging/first.txt');
        $this->assertFileDoesNotExist($this->directory.'/staging/second.txt');
    }

    public function test_already_moved_attachments_keep_their_existing_content(): void
    {
        mkdir($this->destination, 0700, true);
        file_put_contents($this->destination.'existing.txt', 'Existing synthetic attachment');

        $this->assertSame(['existing.txt'], $this->move('moveToList', 'existing.txt', $this->destination));
        $this->assertSame('Existing synthetic attachment', file_get_contents($this->destination.'existing.txt'));
        $this->assertFileDoesNotExist($this->directory.'/staging/existing.txt');
    }

    public function test_missing_files_return_the_legacy_error_instead_of_a_successful_list(): void
    {
        $this->assertSame(['error' => '文件不存在'], $this->move('moveToList', 'missing.txt', $this->destination));
        $this->assertDirectoryDoesNotExist($this->destination);
    }

    public static function invalidAttachments(): array
    {
        return [
            'integer' => [7],
            'boolean' => [false],
            'object' => [(object) ['name' => 'invalid.txt']],
            'integer array member' => [[7]],
            'null array member' => [[null]],
            'nested array' => [[['invalid.txt']]],
        ];
    }

    #[DataProvider('invalidAttachments')]
    public function test_invalid_attachment_shapes_fail_before_any_file_is_moved(mixed $invalid): void
    {
        file_put_contents($this->directory.'/staging/pending.txt', 'Must remain staged');

        $this->assertSame(['error' => '移动失败'], $this->move('moveToList', $invalid, $this->destination));
        $this->assertSame(['error' => '移动失败'], $this->move('moveToList', ['pending.txt', $invalid], $this->destination));
        $this->assertSame('Must remain staged', file_get_contents($this->directory.'/staging/pending.txt'));
        $this->assertDirectoryDoesNotExist($this->destination);
    }

    public function test_move_to_keeps_the_scalar_and_array_contracts_used_by_other_uploads(): void
    {
        file_put_contents($this->directory.'/staging/avatar.txt', 'Synthetic avatar');
        file_put_contents($this->directory.'/staging/certificate.txt', 'Synthetic certificate');

        $this->assertSame('avatar.txt', $this->move('moveTo', 'avatar.txt', $this->destination));
        $this->assertSame(['certificate.txt'], $this->move('moveTo', ['certificate.txt'], $this->destination));
        $this->assertSame([], $this->move('moveTo', [], $this->destination));
        $this->assertSame('Synthetic avatar', file_get_contents($this->destination.'avatar.txt'));
        $this->assertSame('Synthetic certificate', file_get_contents($this->destination.'certificate.txt'));
    }

    public static function forbiddenFilenames(): array
    {
        return [
            'PHP extension' => ['blocked.php'],
            'case insensitive PHP substring' => ['blocked.PHP8.txt'],
            'directory path' => ['nested/file.txt'],
            'parent path' => ['../outside.txt'],
            'backslash path' => ['nested\\file.txt'],
            'URL' => ['https://example.invalid/file.txt'],
        ];
    }

    #[DataProvider('forbiddenFilenames')]
    public function test_move_to_restores_legacy_filename_rejections(string $filename): void
    {
        $this->assertSame(['error' => '移动失败'], $this->move('moveTo', $filename, $this->destination));
        $this->assertSame(['error' => '移动失败'], $this->move('moveTo', [$filename], $this->destination));
        $this->assertDirectoryDoesNotExist($this->destination);
    }

    public function test_forbidden_existing_destination_files_still_return_the_legacy_error(): void
    {
        mkdir($this->destination, 0700, true);
        file_put_contents($this->destination.'blocked.php', 'Synthetic text');

        $this->assertSame(['error' => '移动失败'], $this->move('moveTo', 'blocked.php', $this->destination));
        $this->assertSame(['error' => '移动失败'], $this->move('moveToList', 'blocked.php', $this->destination));
        $this->assertSame('Synthetic text', file_get_contents($this->destination.'blocked.php'));
    }

    private function move(string $method, mixed $files, string $destination): mixed
    {
        $script = <<<'PHP'
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        define('UPLOAD_DEFAULT', $argv[1]);
        require $argv[2];
        $request = json_decode(stream_get_contents(STDIN), flags: JSON_THROW_ON_ERROR);
        $upload = new App\Services\Logic\Upload();
        echo json_encode($upload->{$request->method}($request->files, $request->destination), JSON_THROW_ON_ERROR);
        PHP;
        $process = new Process([
            PHP_BINARY, '-r', $script, $this->directory.'/staging/',
            dirname(__DIR__, 2).'/app/Services/Logic/Upload.php',
        ]);
        $process->setInput(json_encode(compact('method', 'files', 'destination'), JSON_THROW_ON_ERROR));
        $process->setTimeout(10);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
