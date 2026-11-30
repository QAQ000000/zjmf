<?php

namespace Tests\Feature;

use App\Services\Logic\Upload;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Validate;

class UploadValidationBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    private string $uploadDirectory;
    // Retain the temporary file handles while exercising file-content detection.
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));

        $this->uploadDirectory = sys_get_temp_dir().'/zjmf-upload-validation-'.bin2hex(random_bytes(8)).'/';
        mkdir($this->uploadDirectory, 0700, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->uploadDirectory)) {
            (new Filesystem())->deleteDirectory($this->uploadDirectory);
        }
        parent::tearDown();
    }

    public static function rejectedFileRules(): iterable
    {
        yield 'fileExt' => ['fileExt:png', 'notes.txt', 'text/plain', 'sample', 'fileExt'];
        yield 'fileMime' => ['fileMime:image/png', 'notes.png', 'image/png', 'sample', 'fileMime'];
        yield 'fileSize' => ['fileSize:5', 'notes.txt', 'text/plain', 'sample', 'fileSize'];
        yield 'image' => ['image', 'notes.png', 'image/png', 'sample', 'image'];
    }

    #[DataProvider('rejectedFileRules')]
    public function test_legacy_validation_enforces_each_upload_rule(
        string $rule,
        string $name,
        string $clientMime,
        string $contents,
        string $ruleName,
    ): void {
        $validator = new Validate(['file' => $rule], ['file.'.$ruleName => 'Invalid '.$ruleName]);

        $this->assertFalse($validator->check(['file' => $this->upload($name, $clientMime, $contents)]));
        $this->assertSame('Invalid '.$ruleName, $validator->getError());
    }

    public function test_valid_image_and_exact_byte_limit_pass_legacy_validation(): void
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWtQAAAAASUVORK5CYII=');
        $validator = new Validate(['file' => 'image|fileExt:png|fileMime:image/png|fileSize:'.strlen($contents)]);

        $this->assertTrue($validator->check(['file' => $this->upload('image.PNG', 'image/png', $contents)]));
    }

    public function test_upload_wrapper_applies_flat_mime_and_extension_arrays(): void
    {
        $rules = ['ext' => [' TXT '], 'type' => ['text/plain'], 'size' => 8];
        $file = $this->upload('notes.txt', 'image/png', 'example')->validate($rules);

        $this->assertNotFalse($file->move($this->uploadDirectory, 'allowed.txt'));

        $file = $this->upload('notes.txt', 'text/plain', 'example')->validate(['type' => ['image/png']]);
        $this->assertFalse($file->move($this->uploadDirectory, 'rejected.txt'));
        $this->assertFileDoesNotExist($this->uploadDirectory.'rejected.txt');
    }

    public function test_upload_service_accepts_legacy_wrappers_and_returns_a_structured_rejection(): void
    {
        $service = new Upload($this->uploadDirectory);
        $rules = ['fileExt' => ['txt'], 'fileMime' => 'text/plain', 'fileSize' => 6];
        $validFile = $this->upload('valid.txt', 'text/plain', 'sample')->validate($rules);
        $largeFile = $this->upload('large.txt', 'text/plain', 'samples')->validate($rules);

        $this->assertSame(200, $service->uploadHandle($validFile, true)['status']);
        $this->assertSame(400, $service->uploadHandle($largeFile, true)['status']);
        foreach ([null, 'fixture', ['file' => $largeFile]] as $invalid) {
            $result = $service->uploadHandle($invalid, true);
            $this->assertSame(400, $result['status']);
            $this->assertNotEmpty($result['msg']);
        }
        $this->assertCount(1, glob($this->uploadDirectory.'*'));
    }

    public function test_native_downloads_preserve_filtering_limits_and_filename_shape(): void
    {
        $service = new Upload($this->uploadDirectory);
        $this->assertSame(
            ['status' => 400, 'msg' => '上传文件后缀不允许'],
            $service->uploadHandles($this->upload('notes.csv', 'text/plain', 'sample'), true)
        );
        $this->assertSame(
            ['status' => 400, 'msg' => '上传文件大小不符'],
            $service->uploadHandles1(UploadedFile::fake()->create('notes.txt', 51201), true)
        );

        $result = $service->uploadHandles1($this->upload('notes.CSV', 'text/plain', 'sample'), true, false);
        $this->assertSame(200, $result['status']);
        $this->assertSame('notes.CSV', $result['origin_name']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}\d+\.csv$/', $result['savename']);
        $this->assertSame('sample', file_get_contents($this->uploadDirectory.$result['savename']));
    }

    public function test_native_multi_upload_rolls_back_saved_files_after_validation_failure(): void
    {
        $service = new Upload(rtrim($this->uploadDirectory, '/'));
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWtQAAAAASUVORK5CYII=');
        $result = $service->uploadMultiHandle([
            $this->upload('first.png', 'image/png', $contents),
            $this->upload('wrong.png', 'image/png', 'not an image'),
        ]);

        $this->assertSame(['status' => 400, 'msg' => lang('FILE_MIME_ERROR')], $result);
        $this->assertSame([], glob($this->uploadDirectory.'*'));
    }

    public function test_upload_wrapper_uses_cmf_file_type_extensions_and_kilobyte_limit(): void
    {
        Cache::put('cmf_options_upload_setting', [
            'max_files' => 2,
            'file_types' => [
                'image' => ['upload_max_filesize' => 2, 'extensions' => 'png'],
                'file' => ['upload_max_filesize' => 1, 'extensions' => ['txt', 'pdf']],
            ],
        ]);
        $rules = cmf_upload_config();
        $allowed = $this->upload('notes.txt', 'text/plain', str_repeat('a', 1024))->validate($rules);
        $tooLarge = $this->upload('notes.txt', 'text/plain', str_repeat('a', 1025))->validate($rules);
        $unknown = $this->upload('notes.csv', 'text/plain', 'fixture')->validate($rules);

        $this->assertNotFalse($allowed->move($this->uploadDirectory, 'allowed.txt'));
        $this->assertFalse($tooLarge->move($this->uploadDirectory, 'large.txt'));
        $this->assertFalse($unknown->move($this->uploadDirectory, 'unknown.csv'));
        $this->assertSame([$this->uploadDirectory.'allowed.txt'], glob($this->uploadDirectory.'*'));
    }

    public static function uploadRoutes(): iterable
    {
        yield 'client image' => ['/upload_image', 'image'];
        yield 'client file' => ['/home/upload_file', 'file'];
        yield 'admin image' => ['/admin/upload_image', 'file'];
        yield 'admin file' => ['/admin/upload_file', 'file'];
        yield 'admin author' => ['/admin/upload_author', 'file'];
        yield 'admin certificate' => ['/admin/uploadCertificate', 'file'];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[DataProvider('uploadRoutes')]
    public function test_upload_routes_reject_executable_extensions_before_saving(string $route, string $field): void
    {
        // Isolate the real legacy destinations even when the rejection assertion fails.
        define('App\Services\Logic\UPLOAD_DEFAULT', $this->uploadDirectory);
        define('App\Http\Controllers\Home\UPLOAD_DEFAULT', $this->uploadDirectory);
        define('App\Http\Controllers\Admin\UPLOAD_DEFAULT', $this->uploadDirectory);
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('u', 32)),
            'author_attachments' => $this->uploadDirectory,
            'certificate' => $this->uploadDirectory,
            'attachment' => $this->uploadDirectory,
        ]);
        $this->createProductEditTables(['option', 'configuration', 'user', 'user_token', 'role_user']);
        if (str_starts_with($route, '/admin/')) {
            DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
            DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
            $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        }

        $this->withoutExceptionHandling()->post($route, [
            'type' => 'attachment',
            $field => $this->upload('sample.php', 'text/plain', 'Inert upload test fixture.'),
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '不支持的附件格式');
        $this->assertSame([], glob($this->uploadDirectory.'*'), $route);
        $this->assertDatabaseMissing('configuration', ['setting' => 'certifi_business_author_path']);
    }

    private function upload(string $name, string $clientMime, string $contents): UploadedFile
    {
        $file = UploadedFile::fake()->createWithContent($name, $contents);
        $this->temporaryFiles[] = $file;

        return new UploadedFile($file->getPathname(), $name, $clientMime, UPLOAD_ERR_OK, true);
    }
}
