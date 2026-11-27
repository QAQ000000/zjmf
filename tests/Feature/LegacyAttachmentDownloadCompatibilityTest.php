<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserManageController;
use App\Http\Controllers\Home\TicketController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use think\Request as ThinkRequest;

class LegacyAttachmentDownloadCompatibilityTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));

        $this->directory = sys_get_temp_dir().'/zjmf-download-compat-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
        config(['ticket_attachments' => $this->directory.'/']);
        foreach (['ticket', 'ticket_reply'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->integer('id')->primary();
                $table->string('attachment')->default('');
            });
        }
        Schema::create('certifi_log', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('pic')->default('');
        });
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            (new Filesystem())->deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    public static function ticketTypes(): array
    {
        return [
            'ticket attachment' => ['t', 'ticket', 'stored^evidence.txt', 'evidence.txt'],
            'reply attachment' => ['r', 'ticket_reply', 'stored^reply.txt', 'reply.txt'],
            'filename without prefix' => ['t', 'ticket', 'plain.txt', 'plain.txt'],
            'legacy last separator behavior' => ['r', 'ticket_reply', 'stored^report^part.txt', 'part.txt'],
        ];
    }

    #[DataProvider('ticketTypes')]
    public function test_ticket_download_returns_the_file_and_legacy_original_name(
        string $type, string $table, string $storedName, string $downloadName
    ): void {
        file_put_contents($this->directory.'/'.$storedName, 'Synthetic attachment');
        DB::table($table)->insert(['id' => 7, 'attachment' => $storedName]);
        $this->setRequest('/ticket/download', ['type' => $type, 'id' => '7', 'filename' => '/upload/'.$storedName]);
        $controller = $this->controller(TicketController::class);

        $response = $controller->download();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame($this->directory.'/'.$storedName, $response->getFile()->getPathname());
        $this->assertStringContainsString('filename='.$downloadName, $response->headers->get('Content-Disposition'));
        $this->assertSame('Synthetic attachment', file_get_contents($response->getFile()->getPathname()));
    }

    public function test_certificate_download_preserves_the_selected_image_and_original_name(): void
    {
        $storedName = 'stored^certificate.txt';
        file_put_contents($this->directory.'/'.$storedName, 'Synthetic certificate');
        DB::table('certifi_log')->insert(['id' => 8, 'pic' => 'unused.txt,'.$storedName]);
        $this->setRequest('/admin/certifi_download', ['id' => 8, 'type' => 1]);
        $controller = $this->controller(UserManageController::class);
        (new \ReflectionProperty(UserManageController::class, 'saveImage'))
            ->setValue($controller, $this->directory.'/');

        $response = $controller->certifiDownload();

        $this->assertInstanceOf(BinaryFileResponse::class, $response);
        $this->assertSame($this->directory.'/'.$storedName, $response->getFile()->getPathname());
        $this->assertStringContainsString('filename=certificate.txt', $response->headers->get('Content-Disposition'));
        $this->assertSame('Synthetic certificate', file_get_contents($response->getFile()->getPathname()));
    }

    public function test_ticket_download_still_rejects_an_unlisted_file(): void
    {
        file_put_contents($this->directory.'/other.txt', 'Unlisted attachment');
        DB::table('ticket')->insert(['id' => 7, 'attachment' => 'allowed.txt']);
        $this->setRequest('/ticket/download', ['type' => 't', 'id' => '7', 'filename' => 'other.txt']);

        $response = $this->controller(TicketController::class)->download();

        $this->assertSame(['status' => 406, 'msg' => '文件不存在'], $response->getData(true));
    }

    private function setRequest(string $path, array $query): void
    {
        $request = Request::create($path, 'GET', $query);
        $route = $this->app['router']->getRoutes()->match($request);
        $expected = $path === '/ticket/download'
            ? TicketController::class.'@download'
            : UserManageController::class.'@certifiDownload';
        $this->assertSame($expected, $route->getActionName());
        $this->app->instance('request', $request);
    }

    private function controller(string $class): object
    {
        // Keep the actual read/download action, omitting unrelated constructor hooks.
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        return $controller;
    }
}
