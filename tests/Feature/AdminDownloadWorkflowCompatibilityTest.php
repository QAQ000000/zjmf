<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DownloadsController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionClass;
use ReflectionProperty;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminDownloadWorkflowCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/zjmf-admin-download-workflow-'.bin2hex(random_bytes(6)).'/';
        define('UPLOAD_PATH_DWN', $this->directory);
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'clients', 'downloadcats', 'downloads',
            'product_downloads', 'userdownloads', 'activity_log', 'admin_log']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'download-workflow-test']);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'Fixture admin']);
        DB::table('clients')->insert(['id' => 9, 'username' => 'Fixture client']);
        session(['ADMIN_ID' => 1]);
        mkdir($this->directory.'support', 0700, true);
        mkdir($this->directory.'clients/9', 0700, true);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_uploads_keep_support_duplicate_checks_and_the_client_extension_policy(): void
    {
        $first = $this->callAction('postUploadFile', [], 'POST', UploadedFile::fake()->createWithContent('notes.txt', 'support fixture'))->getData(true);
        $this->assertSame(200, $first['status']);
        $this->assertStringEndsWith('^notes.txt', $first['data']['savename']);
        $this->assertSame('support fixture', file_get_contents($this->directory.'support/'.$first['data']['savename']));
        $duplicate = $this->callAction('postUploadFile', [], 'POST', UploadedFile::fake()->createWithContent('notes.txt', 'second fixture'))->getData(true);
        $this->assertSame(400, $duplicate['status']);
        $this->assertSame('public/upload/support目录下已经存在此文件,不可重复上传', $duplicate['msg']);

        $rejected = $this->callAction('postUploadFile', [], 'POST', UploadedFile::fake()->createWithContent('report.csv', 'a,b'))->getData(true);
        $this->assertSame(400, $rejected['status']);
        $this->assertSame('上传文件后缀不允许', $rejected['msg']);
        foreach (['first', 'second'] as $content) {
            $client = $this->callAction('postUploadUserFile', ['uid' => 9], 'POST', UploadedFile::fake()->createWithContent('report.csv', $content))->getData(true);
            $this->assertSame(200, $client['status']);
            $this->assertSame($content, file_get_contents($this->directory.'clients/9/'.$client['data']['savename']));
        }
        $this->assertCount(2, glob($this->directory.'clients/9/*'));
        $this->assertCount(1, glob($this->directory.'support/*'));
    }

    public function test_remote_download_increments_before_the_original_redirect_override_runs(): void
    {
        $id = DB::table('downloads')->insertGetId(['filetype' => 'remote', 'locationname' => 'https://example.invalid/file.zip', 'downloads' => 3]);
        $controller = new class extends DownloadsController
        {
            public array $redirectCalls = [];
            public function __construct() {}
            protected function redirect(string $url, array|int $params = [], int $code = 302, array $with = []): never
            {
                $this->redirectCalls[] = [$url, $params, DB::table('downloads')->value('downloads')];
                throw new HttpResponseException(redirect($url, is_int($params) ? $params : $code));
            }
        };
        $request = Request::create('https://fixture.example/admin/downloads/file', 'GET', ['id' => $id]);
        $this->app->instance('request', $request);
        ob_start();
        try {
            $controller->getFile(new ThinkRequest($request));
            $this->fail('The redirect must abort the original action.');
        } catch (HttpResponseException $error) {
            $this->assertSame(302, $error->getResponse()->getStatusCode());
            $this->assertSame('https://example.invalid/file.zip', $error->getResponse()->headers->get('Location'));
        } finally {
            ob_end_clean();
        }
        $this->assertSame([['https://example.invalid/file.zip', 302, 4]], $controller->redirectCalls);
    }

    public function test_category_deletion_removes_descendants_and_links_before_deleting_only_their_files(): void
    {
        DB::table('downloadcats')->insert([
            ['id' => 11, 'name' => 'Root', 'parentid' => 0],
            ['id' => 12, 'name' => 'Child', 'parentid' => 11],
            ['id' => 13, 'name' => 'Unrelated', 'parentid' => 0],
        ]);
        DB::table('downloads')->insert([
            ['id' => 21, 'category' => 11, 'location' => 'root.txt'],
            ['id' => 22, 'category' => 12, 'location' => 'child.txt'],
            ['id' => 23, 'category' => 13, 'location' => 'unrelated.txt'],
        ]);
        DB::table('product_downloads')->insert([
            ['product_id' => 7, 'download_id' => 21], ['product_id' => 7, 'download_id' => 22],
            ['product_id' => 7, 'download_id' => 23],
        ]);
        foreach (['root.txt', 'child.txt', 'unrelated.txt'] as $filename) {
            file_put_contents($this->directory.'support/'.$filename, 'fixture');
        }
        $deleteStages = [];
        DB::listen(function (QueryExecuted $event) use (&$deleteStages): void {
            if (str_starts_with(strtolower($event->sql), 'delete from')) {
                $deleteStages[] = [$event->sql, is_file($this->directory.'support/root.txt'), is_file($this->directory.'support/child.txt')];
            }
        });

        $result = $this->callAction('deleteCat', ['id' => 11], 'DELETE')->getData(true);

        $this->assertSame(200, $result['status']);
        $this->assertSame([13], DB::table('downloadcats')->pluck('id')->all());
        $this->assertSame([23], DB::table('downloads')->pluck('id')->all());
        $this->assertSame([23], DB::table('product_downloads')->pluck('download_id')->all());
        $this->assertCount(3, $deleteStages);
        foreach ($deleteStages as [, $rootExists, $childExists]) {
            $this->assertTrue($rootExists);
            $this->assertTrue($childExists);
        }
        $this->assertFileDoesNotExist($this->directory.'support/root.txt');
        $this->assertFileDoesNotExist($this->directory.'support/child.txt');
        $this->assertFileExists($this->directory.'support/unrelated.txt');
        $this->assertStringContainsString('Deleted category 11 Root', DB::table('activity_log')->value('description'));
    }

    public function test_edit_logs_actual_changes_and_repeated_save_keeps_the_file(): void
    {
        DB::table('downloadcats')->insert([['id' => 1, 'name' => 'Old'], ['id' => 2, 'name' => 'New']]);
        DB::table('downloads')->insert(['id' => 21, 'category' => 1, 'type' => 1, 'filetype' => 'upload',
            'title' => 'Archive', 'description' => 'Details', 'downloads' => 7, 'hidden' => 0, 'location' => 'old.zip']);
        $path = $this->directory.'support/file.txt';
        file_put_contents($path, 'fixture');
        $input = ['id' => 21, 'cateid' => 2, 'type' => 3, 'filetype' => 'upload', 'title' => 'Text',
            'description' => 'Details', 'downloads' => 8, 'hidden' => 1, 'uploadfile' => 'file.txt', 'uploadfilename' => 'file.txt'];
        foreach ([200, 200] as $expected) {
            $this->assertSame($expected, $this->callAction('postSaveFile', $input, 'POST')->getData(true)['status']);
        }
        $log = DB::table('activity_log')->sole()->description;
        foreach (['分类由“Old”改为“New”', '文件类型由“压缩包”改为“文本类”', '文件下载次数由“7”改为“8”', '文件隐藏由“关闭”改为“开启”'] as $change) {
            $this->assertStringContainsString($change, $log);
        }
        $this->assertStringNotContainsString('文件描述', $log);
        foreach ([1 => 400, 9 => 406] as $type => $status) {
            $this->assertSame($status, $this->callAction('postSaveFile', ['type' => $type] + $input, 'POST')->getData(true)['status']);
        }
        $this->assertSame(3, (int) DB::table('downloads')->value('type'));
        $this->assertFileExists($path);
        $url = 'https://example.invalid/download/1';
        $remote = ['filetype' => 'remote', 'uploadfile' => $url, 'uploadfilename' => '1'] + $input;
        $this->assertSame(200, $this->callAction('postSaveFile', $remote, 'POST')->getData(true)['status']);
        $this->assertSame($url, DB::table('downloads')->value('locationname'));
    }

    private function callAction(string $action, array $params, string $method, ?UploadedFile $file = null): mixed
    {
        $request = Request::create('https://fixture.example/admin/downloads', $method, $params,
            files: $file ? ['uploadfile' => $file] : [], server: ['REMOTE_ADDR' => '0.0.0.0']);
        $this->app->instance('request', $request);
        $controller = (new ReflectionClass(DownloadsController::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest($request));
        $controller->lang = ['Download_admin_postsavefile' => 'Saved %s %s', 'Download_admin_delcates' => 'Deleted category %s %s'];
        return $controller->{$action}(new ThinkRequest($request));
    }
}
