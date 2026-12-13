<?php

namespace Tests\Feature;

use App\Services\Tickets\Home\TicketMutations;
use App\Services\Tickets\Home\TicketQueries;
use App\Http\Controllers\Home\ViewBaseController;
use App\Http\Controllers\Home\ViewClientsController;
use App\Http\Middleware\UserCheck;
use App\Services\Logic\Upload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class TicketPageUploadCompatibilityTest extends TestCase
{
    private string $directory;
    private array $originalFiles;
    private Upload $upload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        DB::table('configuration')->insert(['setting' => 'language', 'value' => 'chinese']);
        $this->directory = sys_get_temp_dir().'/zjmf-ticket-page-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
        $this->upload = new Upload($this->directory);
        $this->app->instance(Upload::class, $this->upload);
        $this->originalFiles = $_FILES;
        $_FILES = [];
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalFiles)) {
            $_FILES = $this->originalFiles;
        }
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public function test_no_uploads_returns_a_complete_empty_attachment_result(): void
    {
        $this->assertSame(['status' => 200, 'attachment' => []], $this->uploadFiles([]));
    }

    public function test_a_raw_multipart_empty_first_slot_does_not_hide_the_second_file(): void
    {
        $file = $this->png('second123.png');
        $result = $this->uploadFiles([
            ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
            $file,
        ]);

        $this->assertSame(200, $result['status']);
        $this->assertCount(1, $result['attachment']);
        $this->assertStringEndsWith('^second123.png', $result['attachment'][0]);
        $this->assertFileExists($this->directory.'/'.$result['attachment'][0]);
        $this->assertSame([], $_FILES, 'the Laravel files collection is used without PHP globals');
    }

    public function test_no_file_objects_are_ignored_while_a_later_file_is_uploaded(): void
    {
        $empty = new UploadedFile('', '', null, UPLOAD_ERR_NO_FILE, true);
        $result = $this->uploadFiles([$empty, $this->png('later.png')]);

        $this->assertSame(200, $result['status']);
        $this->assertCount(1, $result['attachment']);
        $this->assertStringEndsWith('^later.png', $result['attachment'][0]);
    }

    public function test_an_actual_upload_error_is_not_discarded_as_an_empty_file_slot(): void
    {
        $partial = new UploadedFile('', 'partial.png', 'image/png', UPLOAD_ERR_PARTIAL, true);
        $result = $this->uploadFiles([$partial]);

        $this->assertSame(400, $result['status']);
        $this->assertNotEmpty($result['msg']);
        $this->assertSame([], glob($this->directory.'/*'));
    }

    public function test_multiple_successful_uploads_preserve_their_order_and_original_names(): void
    {
        $result = $this->uploadFiles([$this->png('first1.png'), $this->png('附件2.png')]);

        $this->assertSame(200, $result['status']);
        $this->assertCount(2, $result['attachment']);
        foreach (['first1.png', '附件2.png'] as $index => $name) {
            $this->assertStringEndsWith('^'.$name, $result['attachment'][$index]);
            $this->assertFileExists($this->directory.'/'.$result['attachment'][$index]);
        }
    }

    public function test_a_failed_upload_keeps_its_original_message_and_stops_before_a_later_success(): void
    {
        $expected = ['status' => 400, 'msg' => 'Synthetic first upload failure'];
        $upload = Mockery::mock(Upload::class);
        $upload->shouldReceive('uploadHandle')->once()->with(Mockery::on(
            fn ($file) => $file->getClientOriginalName() === 'first.png'
        ))->andReturn($expected);
        $this->app->instance(Upload::class, $upload);

        $result = $this->uploadFiles([$this->png('first.png'), $this->png('mustnotupload.png')]);

        $this->assertSame(['status' => 400, 'msg' => $expected['msg']], $result);
        $this->assertNotEmpty($result['msg']);
        $this->assertSame([], glob($this->directory.'/*'));
    }

    public function test_an_extensionless_name_reaches_the_uploader_without_an_explode_failure(): void
    {
        $upload = Mockery::mock(Upload::class);
        $upload->shouldReceive('uploadHandle')->once()->with(Mockery::on(
            fn ($file) => $file->getClientOriginalName() === 'README'
        ))->andReturn(['status' => 400, 'msg' => 'Synthetic unsupported attachment']);
        $this->app->instance(Upload::class, $upload);
        $result = $this->uploadFiles([UploadedFile::fake()->createWithContent('README', 'Synthetic attachment')]);

        $this->assertSame(['status' => 400, 'msg' => 'Synthetic unsupported attachment'], $result);
    }

    public static function rejectedNames(): array
    {
        return [['bad name.png'], ['bad@name.png']];
    }

    #[DataProvider('rejectedNames')]
    public function test_the_existing_filename_restrictions_are_preserved(string $name): void
    {
        $this->assertSame([
            'status' => 400, 'msg' => '文件名只允许数字，字母，还有汉字',
        ], $this->uploadFiles([$this->png($name)]));
        $this->assertSame([], glob($this->directory.'/*'));
    }

    public static function pageActions(): array
    {
        return [
            'new ticket' => ['/submitticket', 'createTicket'],
            'reply' => ['/viewticket', 'replyTicket'],
        ];
    }

    #[DataProvider('pageActions')]
    public function test_success_returns_the_same_redirect_and_completes_the_session_and_response_middleware(
        string $uri, string $action
    ): void {
        $this->withoutMiddleware(UserCheck::class);
        $this->app->instance(ViewClientsController::class, $this->pageWithoutLayout());
        $ticket = Mockery::mock(new TicketMutations([]));
        $ticket->shouldReceive($action)->once()->with(Mockery::on(function ($request) {
            $this->assertInstanceOf(ThinkRequest::class, $request);
            $attachments = $request->attachment;
            $this->assertCount(1, $attachments);
            $this->assertStringEndsWith('^page.png', $attachments[0]);
            $this->assertFileExists($this->directory.'/'.$attachments[0]);
            return true;
        }))->andReturnUsing(function () use ($action) {
            request()->session()->put('ticket_page_saved', $action);
            $result = json(['status' => 200, 'msg' => 'Synthetic saved ticket']);
            $this->assertIsArray($result, 'page controllers retain VIEW_TEMPLATE_RETURN_ARRAY semantics');
            return $result;
        });
        $this->app->bind(TicketMutations::class, static fn () => $ticket);

        $this->withHeader('Origin', url('/'))->post($uri, [
            'title' => 'Synthetic ticket', 'content' => 'Synthetic content',
            'attachments' => [new UploadedFile('', '', null, UPLOAD_ERR_NO_FILE, true), $this->png('page.png')],
        ])->assertRedirect('https://billing.example.test/supporttickets')
            ->assertHeader('Access-Control-Allow-Origin', url('/'))
            ->assertSessionHas('ticket_page_saved', $action);

        $session = $this->app['session']->driver();
        $stored = $session->getHandler()->read($session->getId());
        $this->assertNotEmpty($stored, 'StartSession saved the redirect response');
        $persisted = config('session.serialization') === 'json'
            ? json_decode($stored, true, flags: JSON_THROW_ON_ERROR)
            : unserialize($stored, ['allowed_classes' => false]);
        $this->assertSame($action, $persisted['ticket_page_saved']);
    }

    #[DataProvider('pageActions')]
    public function test_upload_failure_renders_the_original_message_without_creating_or_replying(
        string $uri, string $action
    ): void {
        $this->withoutMiddleware(UserCheck::class);
        $this->app->instance(ViewClientsController::class, $this->pageWithoutLayout());
        $expected = ['status' => 400, 'msg' => 'Synthetic file upload failure'];
        $upload = Mockery::mock(Upload::class);
        $upload->shouldReceive('uploadHandle')->once()->andReturn($expected);
        $this->app->instance(Upload::class, $upload);
        $ticket = Mockery::mock(new TicketMutations([]));
        $ticket->shouldNotReceive($action);
        $queries = Mockery::mock(new TicketQueries());
        $this->app->instance(TicketQueries::class, $queries);
        if ($action === 'createTicket') {
            $queries->shouldReceive('getOpenTicketPage')->once()->andReturn(['data' => []]);
            $queries->shouldReceive('getDepartmentList')->once()->andReturn(['data' => []]);
        } else {
            $queries->shouldReceive('ticketDetail')->once()->andReturn(['data' => []]);
        }
        $this->app->bind(TicketMutations::class, static fn () => $ticket);

        $this->post($uri, ['content' => 'Synthetic content', 'attachments' => [$this->png('failed.png')]])
            ->assertOk()->assertJsonPath('data.ErrorMsg', $expected['msg']);
    }

    private function uploadFiles(array $files): array
    {
        $request = Request::create('/submitticket', 'POST', [], [], ['attachments' => $files]);
        $this->app->instance('request', $request);
        $page = (new \ReflectionClass(ViewBaseController::class))->newInstanceWithoutConstructor();

        return $page->ticketUploadImage();
    }

    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWtQAAAAASUVORK5CYII='
        ));
    }

    private function pageWithoutLayout(): ViewClientsController
    {
        return new class extends ViewClientsController {
            public function __construct()
            {
                $this->ViewModel = (object) ['domain' => 'https://billing.example.test'];
            }

            public function view($tplName, $data = [], $config = [])
            {
                return ['template' => $tplName, 'data' => $data];
            }
        };
    }
}
