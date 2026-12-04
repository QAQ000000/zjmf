<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DownloadsController;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ManualDownloadFilenameCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/zjmf-manual-download-'.bin2hex(random_bytes(6)).'/';
        define('UPLOAD_PATH_DWN', $this->directory);
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'user', 'downloads', 'userdownloads', 'activity_log', 'admin_log', 'hook_plugin', 'plugin']);
        mkdir($this->directory.'support', 0700, true);
        mkdir($this->directory.'clients/9', 0700, true);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Client']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Admin']);
        session(['ADMIN_ID' => 1]);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_support_and_client_downloads_use_encoded_names_or_the_file_basename(): void
    {
        foreach (['plain.txt' => 'plain.txt', 'stored^chosen.txt^ignored' => 'chosen.txt'] as $filename => $expected) {
            file_put_contents($this->directory.'support/'.$filename, 'support fixture');
            file_put_contents($this->directory.'clients/9/'.$filename, 'client fixture');
            $fileId = DB::table('downloads')->insertGetId(['location' => $filename]);
            $attachmentId = DB::table('userdownloads')->insertGetId(['uid' => 9, 'url' => $filename]);
            foreach ([['getFile', ['id' => $fileId]], ['getUserFile', ['id' => $attachmentId, 'uid' => 9]]] as [$action, $params]) {
                $response = $this->callDownload($action, $params);
                $this->assertInstanceOf(BinaryFileResponse::class, $response);
                $this->assertStringContainsString('filename='.$expected, $response->headers->get('Content-Disposition'));
            }
        }
        $this->assertSame(406, $this->callDownload('getUserFile', ['id' => 999, 'uid' => 9])->getData(true)['status']);
        $this->assertSame(406, $this->callDownload('getUserFile', [])->getData(true)['status']);
    }

    public function test_manual_names_can_be_added_and_deleted_with_the_legacy_log_labels(): void
    {
        $plainFile = $this->directory.'clients/9/plain.txt';
        file_put_contents($plainFile, 'client fixture');
        file_put_contents($this->directory.'clients/9/stored^named.txt', 'client fixture');
        $params = ['uid' => 9, 'name' => 'Attachment'];
        $this->assertSame(400, $this->callDownload('postAddUserFile', $params + ['filename' => 'missing.txt'], 'POST')->getData(true)['status']);
        mkdir($this->directory.'clients/9/folder', 0700);
        $this->assertSame(400, $this->callDownload('postAddUserFile', $params + ['filename' => 'folder'], 'POST')->getData(true)['status']);
        $withoutFilename = $this->callDownload('postAddUserFile', $params, 'POST')->getData(true);
        $this->assertSame(400, $withoutFilename['status']);
        $this->assertSame('文件未上传成功，请等待', $withoutFilename['data']);
        foreach (['plain.txt' => '', 'stored^named.txt' => 'named.txt'] as $filename => $displayName) {
            $response = $this->callDownload('postAddUserFile', $params + ['filename' => $filename], 'POST')->getData(true);
            $this->assertSame(200, $response['status']);
            $this->assertDatabaseHas('userdownloads', ['uid' => 9, 'url' => $filename, 'downame' => $displayName, 'remarks' => '']);
        }
        $plainId = DB::table('userdownloads')->where('url', 'plain.txt')->value('id');
        $deleted = $this->callDownload('deleteUserFile', ['id' => $plainId], 'DELETE')->getData(true);
        $this->assertSame(200, $deleted['status']);
        $this->assertDatabaseMissing('userdownloads', ['id' => $plainId]);
        $this->assertFileDoesNotExist($plainFile);
        $this->assertStringContainsString('Attachment文件名:备注:', DB::table('activity_log')->latest('id')->value('description'));
    }

    public function test_duplicate_scan_checks_original_encoded_names_alongside_ftp_files(): void
    {
        $support = $this->directory.'support';
        file_put_contents($support.'/plain.txt', 'FTP fixture');
        file_put_contents($support.'/stored^named.txt^ignored', 'encoded fixture');

        $this->assertTrue(get_file_list($support, 'new.txt'));
        $this->assertTrue(get_file_list($support, 'plain.txt'));
        $this->assertFalse(get_file_list($support, 'named.txt'));
    }

    private function callDownload(string $action, array $params, string $method = 'GET'): mixed
    {
        $request = Request::create('https://fixture.example/admin/downloads', $method, $params, server: ['REMOTE_ADDR' => '0.0.0.0']);
        $this->app->instance('request', $request);
        $controller = (new \ReflectionClass(DownloadsController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        (new \ReflectionProperty(DownloadsController::class, 'lang'))->setValue($controller, [
            'Download_admin_postadduserfile' => 'Added %s %s',
            'Download_admin_deleteuserfile' => 'Deleted %s %s',
        ]);
        $level = ob_get_level();
        ob_start();
        try {
            return $controller->{$action}(new ThinkRequest());
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
