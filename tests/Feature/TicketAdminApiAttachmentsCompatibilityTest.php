<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Api\HostController;
use App\Models\Ticket;
use App\Services\Logic\Upload;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class TicketAdminApiAttachmentsCompatibilityTest extends TestCase
{
    private string $attachmentsDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        require_once __DIR__.'/../Fixtures/ticket_admin_api_attachments.php';
        $this->attachmentsDirectory = sys_get_temp_dir().'/zjmf-ticket-admin-api-'.bin2hex(random_bytes(6));
        mkdir($this->attachmentsDirectory, 0700, true);
        foreach (['first^one.txt', 'second^two.txt', 'one&reply.txt'] as $name) {
            file_put_contents($this->attachmentsDirectory.'/'.$name, 'Synthetic attachment '.$name);
        }
        config(['ticket_attachments' => $this->attachmentsDirectory.'/']);
        $this->app->instance(Upload::class, new Upload($this->attachmentsDirectory));
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-ticket-admin']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client', 'email' => 'client@example.invalid']);
        DB::table('ticket')->insert([
            'id' => 41, 'tid' => 123456, 'upstream_tid' => 8123, 'uid' => 7,
            'dptid' => 3, 'title' => 'Synthetic ticket', 'token' => 'synthetic-ticket-token',
        ]);
        DB::table('ticket_department')->insert(['id' => 3, 'name' => 'Synthetic department']);
        DB::table('ticket_status')->insert(['id' => 2, 'title' => 'Replied']);
        DB::table('configuration')->insert(['setting' => 'per_page_limit', 'value' => '50']);
        // Parsing is real; the identity fixture avoids the unrelated getUser() default id=0 lookup.
        $ticket = new class extends Ticket {
            public function getUser($id = 0) { return ['uid' => 7, 'name' => 'Synthetic client', 'email' => 'client@example.invalid']; }
        };
        $this->app->instance(Ticket::class, $ticket);
        $this->app->instance('app\\common\\model\\TicketModel', $ticket);
        $controller = (new \ReflectionClass(TicketController::class))->newInstanceWithoutConstructor();
        $controller->lang = get_system_langs();
        $this->app->instance(TicketController::class, $controller);
        $this->app->instance(HostController::class, new class extends HostController {
            public array $lang = ['Ticket_admin_reply' => 'Synthetic ticket reply %s %s %s'];
        });
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->attachmentsDirectory)) {
            (new Filesystem())->deleteDirectory($this->attachmentsDirectory);
        }
        parent::tearDown();
    }

    public static function endpoints(): array
    {
        return [
            'admin create' => ['/admin/add_ticket', 'ticket'],
            'admin reply' => ['/admin/reply_ticket', 'ticket_reply'],
            'admin note' => ['/admin/add_ticket_note', 'ticket_note'],
            'upstream sync' => ['/api/ticket_reply/sync', 'ticket_reply'],
            'API reply' => ['/api/ticket_reply', 'ticket_reply'],
        ];
    }

    public static function attachmentCases(): array
    {
        $cases = [];
        foreach (self::endpoints() as $label => [$url, $table]) {
            foreach ([
                'omitted' => [[], ''], 'null' => [['attachment' => null], ''],
                'blank' => [['attachment' => ''], ''], 'empty array' => [['attachment' => []], ''],
                'single filename' => [['attachment' => 'first^one.txt'], 'first^one.txt'],
                'two filenames' => [['attachment' => ['first^one.txt', 'second^two.txt']], 'first^one.txt,second^two.txt'],
                'encoded filename' => [['attachment' => ['one&amp;reply.txt']], 'one&reply.txt'],
            ] as $kind => [$values, $expected]) {
                $cases[$label.' '.$kind] = [$url, $table, $values, $expected];
            }
        }
        return $cases;
    }

    #[DataProvider('attachmentCases')]
    public function test_empty_single_and_multiple_attachments_are_saved_without_type_errors(
        string $url, string $table, array $values, string $expected
    ): void {
        $this->withSession(['ADMIN_ID' => 1])->postJson($url, array_replace($this->payload(), $values))
            ->assertOk()->assertJsonPath('status', 200);

        $record = DB::table($table)->orderByDesc('id')->first();
        $this->assertNotNull($record);
        $this->assertSame($expected, $record->attachment);
        $this->assertSame(0, DB::transactionLevel());
        foreach (['first^one.txt', 'second^two.txt'] as $name) {
            $this->assertSame('Synthetic attachment '.$name, file_get_contents($this->attachmentsDirectory.'/'.$name));
        }
    }

    #[DataProvider('endpoints')]
    public function test_missing_attachment_errors_do_not_insert_or_update_ticket_records(string $url, string $table): void
    {
        $before = $this->snapshot();
        $this->withSession(['ADMIN_ID' => 1])->postJson($url, array_replace($this->payload(), [
            'attachment' => ['missing-'.bin2hex(random_bytes(6)).'.txt'],
        ]))->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_admin_attachment_writes_require_a_session_and_department_access(): void
    {
        $before = $this->snapshot();
        foreach (['/admin/add_ticket', '/admin/reply_ticket', '/admin/add_ticket_note'] as $url) {
            $this->postJson($url, $this->payload())->assertOk()->assertJsonPath('status', 405);
        }
        DB::table('user')->insert(['id' => 2, 'user_login' => 'synthetic-restricted-admin']);
        foreach (['/admin/add_ticket', '/admin/reply_ticket', '/admin/add_ticket_note'] as $url) {
            $this->withSession(['ADMIN_ID' => 2])->postJson($url, $this->payload())
                ->assertOk()->assertJsonPath('status', 406);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_api_reply_rejects_wrong_token_before_processing_attachments(): void
    {
        $before = $this->snapshot();
        $this->postJson('/api/ticket_reply', array_replace($this->payload(), [
            'token' => 'wrong-token', 'attachment' => 'first^one.txt',
        ]))->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_api_reply_pushes_the_inserted_reply_id_instead_of_a_boolean(): void
    {
        DB::table('ticket_reply')->insert(['id' => 97, 'tid' => 41, 'content' => 'Existing synthetic reply']);
        $this->postJson('/api/ticket_reply', array_replace($this->payload(), [
            'attachment' => ['one&amp;reply.txt'],
        ]))->assertOk()->assertJsonPath('status', 200);

        $reply = DB::table('ticket_reply')->orderByDesc('id')->first();
        $this->assertSame(98, $reply->id);
        $this->assertSame('one&reply.txt', $reply->attachment);
        $this->assertSame([$reply->id], \Tests\Fixtures\TicketAttachmentEffects::$pushedReplyIds);
    }

    public function test_note_content_limit_is_checked_before_attachment_processing(): void
    {
        $before = $this->snapshot();
        foreach (['', str_repeat('x', 10001)] as $content) {
            $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/add_ticket_note', array_replace(
                $this->payload(), ['content' => $content, 'attachment' => 'first^one.txt']
            ))->assertOk()->assertJsonPath('status', 406);
        }
        $this->assertSame($before, $this->snapshot());
    }

    private function payload(): array
    {
        return [
            'id' => 41, 'tid' => 8123, 'uid' => 7, 'dptid' => 3,
            'title' => 'Synthetic added ticket', 'content' => 'Synthetic content',
            'priority' => 'medium', 'cc' => '', 'token' => 'synthetic-ticket-token',
        ];
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), [
            'ticket', 'ticket_reply', 'ticket_note',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) { $table->string('setting'); $table->text('value'); });
        Schema::create('user', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $name) { $table->integer($name)->default(0); }
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->string('username'); $table->string('email'); $table->integer('status')->default(1);
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->increments('id');
            foreach (['tid', 'upstream_tid', 'uid', 'dptid', 'admin_id', 'merged_ticket_id', 'host_id', 'create_time', 'last_reply_time', 'client_unread', 'status', 'handle', 'handle_time'] as $name) { $table->integer($name)->default(0); }
            foreach (['name', 'email', 'title', 'content', 'attachment', 'admin', 'c', 'cc', 'token'] as $name) { $table->text($name)->default(''); }
            $table->string('priority')->default('medium');
        });
        foreach (['ticket_reply', 'ticket_note'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->increments('id');
                foreach (['tid', 'admin_id', 'create_time', 'is_receive', 'source'] as $name) { $table->integer($name)->default(0); }
                foreach (['content', 'attachment', 'admin'] as $name) { $table->text($name)->default(''); }
            });
        }
        Schema::create('ticket_department', function (Blueprint $table) { $table->integer('id'); $table->string('name'); });
        Schema::create('ticket_department_admin', function (Blueprint $table) { $table->integer('admin_id'); $table->integer('dptid'); });
        Schema::create('ticket_status', function (Blueprint $table) { $table->integer('id'); $table->string('title'); });
        Schema::create('system_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['create_time', 'uid', 'user_type', 'relid'] as $name) { $table->integer($name); }
            foreach (['description', 'user', 'ip', 'log_type'] as $name) { $table->text($name); }
        });
        Schema::create('host', function (Blueprint $table) {
            foreach (['id', 'productid', 'uid', 'dcimid'] as $name) { $table->integer($name); }
            foreach (['domainstatus', 'billingcycle'] as $name) { $table->text($name); }
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id');
            foreach (['server_type', 'type', 'api_type', 'zjmf_api_id', 'server_group'] as $name) { $table->text($name); }
        });
    }
}
