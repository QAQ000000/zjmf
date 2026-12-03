<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DcimController;
use App\Http\Controllers\Admin\InvoiceItemsController;
use App\Http\Controllers\Admin\KnowledgeBaseController;
use App\Http\LegacyRequest;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminLateOptionalInputsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'user', 'configuration', 'invoice_items', 'servers', 'server_groups',
            'dcim_servers', 'api', 'activity_log', 'admin_log', 'host',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_knowledge_upload_without_a_file_returns_validation_error(): void
    {
        $this->controller(KnowledgeBaseController::class);

        $this->postJson('/admin/knowledge_base/upload')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_knowledge_upload_accepts_a_single_image_and_keeps_saved_url_fields(): void
    {
        $controller = $this->controller(KnowledgeBaseController::class);
        $directory = sys_get_temp_dir().'/zjmf-knowledge-null-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        (new \ReflectionProperty(KnowledgeBaseController::class, 'imagesave'))->setValue($controller, $directory.'/');
        (new \ReflectionProperty(KnowledgeBaseController::class, 'getimage'))->setValue($controller, '/fixture-images/');
        (new \ReflectionProperty(KnowledgeBaseController::class, 'validate'))->setValue($controller, new \app\admin\validate\KnowledgeBaseValidate());
        try {
            $response = $this->post('/admin/knowledge_base/upload', ['file' => UploadedFile::fake()->image('fixture.png')])
                ->assertOk()->assertJsonPath('status', 200)->assertJsonCount(1, 'savename_array');
            $this->assertStringStartsWith('/fixture-images/', $response->json('savename_array.0'));
            $this->assertCount(1, glob($directory.'/*'));
        } finally {
            (new Filesystem())->deleteDirectory($directory);
        }
    }

    public static function invalidInvoiceUpdates(): iterable
    {
        yield 'missing data' => [[]];
        yield 'null data' => [['data' => null]];
        yield 'scalar data' => [['data' => 'invalid']];
        yield 'scalar row' => [['data' => ['invalid']]];
        yield 'row without id' => [['data' => [['amount' => '10.25']]]];
        yield 'unknown item' => [['data' => [['id' => 999, 'amount' => '10.25', 'description' => 'Unknown']]]];
    }

    #[DataProvider('invalidInvoiceUpdates')]
    public function test_invoice_item_update_rejects_missing_or_unknown_input_without_warnings(array $payload): void
    {
        $request = LegacyRequest::create('/admin/invoice_items/71', 'PUT', $payload);
        $this->app->instance('request', $request);
        $result = $this->controller(InvoiceItemsController::class)->update(new Request($request), 71);

        $this->assertSame(400, $result->getData(true)['status']);
        $this->assertSame(0, DB::table('invoice_items')->count());
    }

    public function test_invoice_item_updates_preserve_the_returned_fields_and_explicit_zero_and_empty_description(): void
    {
        DB::table('invoice_items')->insert(['id' => 91, 'invoice_id' => 71, 'amount' => '13.55', 'description' => 'Original']);
        $request = LegacyRequest::create('/admin/invoice_items/71', 'PUT', [
            'data' => [['id' => 91, 'amount' => 0, 'description' => '']],
        ]);
        $this->app->instance('request', $request);
        $result = $this->controller(InvoiceItemsController::class)->update(new Request($request), 71)->getData(true);

        $this->assertSame(200, $result['status']);
        $this->assertSame(['id' => 91, 'invoice_id' => 71, 'description' => '', 'amount' => 0], $result['data'][0]);
        $this->assertDatabaseHas('invoice_items', ['id' => 91, 'amount' => 0, 'description' => '']);
    }

    public function test_invoice_item_update_keeps_omitted_values_and_rejects_a_different_invoice(): void
    {
        DB::table('invoice_items')->insert(['id' => 91, 'invoice_id' => 71, 'amount' => '13.55', 'description' => 'Original']);
        $request = LegacyRequest::create('/admin/invoice_items/71', 'PUT', ['data' => [['id' => 91]]]);
        $this->app->instance('request', $request);
        $controller = $this->controller(InvoiceItemsController::class);
        $this->assertSame(200, $controller->update(new Request($request), 71)->getData(true)['status']);
        $this->assertSame(400, $controller->update(new Request($request), 72)->getData(true)['status']);
        $this->assertDatabaseHas('invoice_items', ['id' => 91, 'amount' => '13.55', 'description' => 'Original']);
    }

    public static function legacyDcimAuth(): iterable
    {
        yield 'empty auth' => ['', []];
        yield 'malformed auth' => ['{', []];
        yield 'scalar auth' => ['"not an object"', []];
        yield 'existing auth' => ['{"enable_ip_custom":"on","reinstall":"off"}', ['enable_ip_custom' => 'on', 'reinstall' => 'off']];
    }

    #[DataProvider('legacyDcimAuth')]
    public function test_dcim_server_edit_tolerates_empty_auth_and_missing_optional_fields(string $auth, array $expected): void
    {
        $this->controller(DcimController::class)->lang = ['Dcim_admin_editServer' => 'Changed server %s: %s'];
        $password = aesPasswordEncode('preserved-password');
        DB::table('server_groups')->insert(['id' => 8, 'name' => 'DCIM']);
        DB::table('servers')->insert([
            'id' => 81, 'gid' => 8, 'name' => 'DCIM', 'server_type' => 'dcim', 'hostname' => '127.0.0.1',
            'username' => 'preserved-user', 'password' => $password, 'port' => 443,
        ]);
        DB::table('dcim_servers')->insert(['serverid' => 81, 'auth' => $auth, 'is_certifi' => '{"on":1}']);
        // The existing API causes createApi() to return locally without a remote request.
        DB::table('api')->insert(['ip' => '127.0.0.1', 'is_auto' => 1]);

        $this->putJson('/admin/dcim/server', ['id' => 81, 'name' => 'DCIM', 'hostname' => '127.0.0.1'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($expected, json_decode(DB::table('dcim_servers')->where('serverid', 81)->value('auth'), true));
        $this->assertDatabaseHas('servers', ['id' => 81, 'username' => 'preserved-user', 'password' => $password, 'port' => 443]);
        $this->assertDatabaseHas('dcim_servers', ['serverid' => 81, 'is_certifi' => '{"on":1}']);
    }

    public static function ticketHelpers(): iterable
    {
        yield 'admin' => [\App\Http\Controllers\Admin\TicketController::class, 'uploadAttachments'];
        yield 'home' => [\App\Http\Controllers\Home\TicketController::class, 'uploadAttachment'];
    }

    #[DataProvider('ticketHelpers')]
    public function test_optional_ticket_attachments_without_files_return_an_empty_success(string $class, string $method): void
    {
        $request = LegacyRequest::create('/fixture-ticket', 'POST');
        $this->app->instance('request', $request);

        $result = (new \ReflectionMethod($class, $method))->invoke((new \ReflectionClass($class))->newInstanceWithoutConstructor());
        $this->assertSame(['status' => 200, 'data' => []], $result);
    }

    #[DataProvider('ticketHelpers')]
    public function test_failed_ticket_attachment_cleans_already_saved_files(string $class, string $method): void
    {
        $createdDirectory = !is_dir(TICKET_DOWN_PATH);
        if ($createdDirectory) {
            mkdir(TICKET_DOWN_PATH, 0755, true);
        }
        $filename = 'null-fixture-'.bin2hex(random_bytes(8)).'.txt';
        $request = new class extends LegacyRequest {
            public array $fixtureFiles = [];

            public function file($key = null, $default = null)
            {
                return $key === 'attachment' ? $this->fixtureFiles : parent::file($key, $default);
            }
        };
        $request->fixtureFiles = [new NullTicketUploadFixture($filename, true), new NullTicketUploadFixture($filename, false)];
        $this->app->instance('request', $request);
        try {
            $result = (new \ReflectionMethod($class, $method))->invoke((new \ReflectionClass($class))->newInstanceWithoutConstructor());
            $this->assertSame(['status' => 406, 'msg' => 'Synthetic upload failure'], $result);
            $this->assertFileDoesNotExist(TICKET_DOWN_PATH.$filename);
        } finally {
            if (is_file(TICKET_DOWN_PATH.$filename)) {
                unlink(TICKET_DOWN_PATH.$filename);
            }
            if ($createdDirectory) {
                rmdir(TICKET_DOWN_PATH);
            }
        }
    }

    private function controller(string $class): object
    {
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $this->app->instance($class, $controller);

        return $controller;
    }
}

final class NullTicketUploadFixture
{
    public function __construct(private string $filename, private bool $succeeds) {}

    public function validate(array $rules): self
    {
        return $this;
    }

    public function rule(callable $rule): self
    {
        return $this;
    }

    public function move(string $path): self|false
    {
        if (!$this->succeeds) {
            return false;
        }
        file_put_contents($path.$this->filename, 'Synthetic attachment');

        return $this;
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function getError(): string
    {
        return 'Synthetic upload failure';
    }
}
