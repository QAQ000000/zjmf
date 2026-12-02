<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Api\HostController;
use App\Models\Ticket;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Upload;
use App\Support\TicketReplySyncSignature;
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
    private const LOCAL_HOST_ID = 51;
    private const SYNC_TOKEN = 'synthetic-current-host-key';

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
        (require database_path('migrations/2026_11_28_000013_add_upstream_event_key_to_ticket_replies.php'))->up();
        (require database_path('migrations/2026_12_02_000006_create_ticket_reply_sync_nonces_table.php'))->up();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-ticket-admin']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client', 'email' => 'client@example.invalid']);
        DB::table('ticket')->insert([
            'id' => 41, 'tid' => 123456, 'upstream_tid' => 8123, 'uid' => 7, 'host_id' => self::LOCAL_HOST_ID,
            'dptid' => 3, 'title' => 'Synthetic ticket', 'token' => 'synthetic-ticket-token',
        ]);
        DB::table('host')->insert(['id' => self::LOCAL_HOST_ID, 'uid' => 7, 'stream_info' => json_encode(['token' => self::SYNC_TOKEN])]);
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
        $this->withSession(['ADMIN_ID' => 1])->postJson($url, $this->payloadFor($url, $values))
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
        $this->withSession(['ADMIN_ID' => 1])->postJson($url, $this->payloadFor($url, [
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

    public function test_admin_attachment_validation_keeps_the_first_localized_error_and_response_metadata(): void
    {
        $before = $this->snapshot();
        $this->withSession(['ADMIN_ID' => 1]);
        foreach ([
            ['/admin/delete_ticket_attachment', 'deleteAttachment', 'TICKET_ATTACHMENT_DELETE_EMPTY'],
            ['/admin/download_ticket_attachment', 'downloadAttachment', 'TICKET_ATTACHMENT_DOWNLOAD_EMPTY'],
        ] as [$path, $action, $missingIndexMessage]) {
            foreach ([
                [['type' => 'bad'], 'ID_ERROR'],
                [['id' => 41, 'type' => 'bad'], 'TYPE_ERROR'],
                [['id' => 41, 'type' => 't'], $missingIndexMessage],
                [['id' => 41, 'type' => 't', 'index' => '-1'], 'TICKET_ATTACHMENT_ERROR'],
                [['id' => 41, 'type' => 't', 'index' => '0.5'], 'TICKET_ATTACHMENT_ERROR'],
            ] as [$data, $message]) {
                $response = $action === 'deleteAttachment'
                    ? $this->postJson($path, $data)
                    : $this->getJson($path.'?'.http_build_query($data));
                $response->assertOk()->assertExactJson([
                    'status' => 406,
                    'msg' => lang($message),
                    'identify' => sub_strs(url($path)),
                    'action' => $action,
                    'is_sale' => 0,
                    'per_page_limit' => '50',
                ]);
            }
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_attachment_inputs_keep_the_query_and_request_body_separate(): void
    {
        DB::table('ticket')->where('id', 41)->update(['attachment' => 'first^one.txt']);
        DB::table('configuration')->insert(['setting' => 'domain', 'value' => 'https://ticket.example.invalid']);
        $query = '?id=41&type=t&index=0';
        $this->withSession(['ADMIN_ID' => 1])
            ->getJson('/admin/download_ticket_attachment'.$query)
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.filename', 'https://ticket.example.invalid'.config('ticket_url').'first^one.txt');
        $this->postJson('/admin/delete_ticket_attachment'.$query, [])->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('msg', lang('ID_ERROR'));
        $this->assertSame('first^one.txt', DB::table('ticket')->find(41)->attachment);

        $this->post('/admin/delete_ticket_attachment', ['id' => 41, 'type' => 't', 'index' => '0'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('', DB::table('ticket')->find(41)->attachment);
    }

    public static function ticketStoreValidationErrors(): array
    {
        return [
            'first error and body-only title' => [
                '?title=Query+title', ['title' => '', 'dptid' => '', 'content' => ''], '主题不能为空',
            ],
            'department' => ['', ['dptid' => ''], '请选择部门'],
            'priority before content' => ['', ['priority' => 'urgent', 'content' => ''], '优先级格式错误'],
            'content' => ['', ['content' => ''], '工单内容不能为空'],
            'content length' => ['', ['content' => str_repeat('测', 10001)], 'The content field must not be greater than 10000 characters.'],
            'email' => ['', ['email' => 'missing-at-sign'], '邮箱格式错误'],
        ];
    }

    #[DataProvider('ticketStoreValidationErrors')]
    public function test_admin_ticket_validation_keeps_the_legacy_response(
        string $query, array $invalid, string $message
    ): void {
        $this->withExceptionHandling();
        $before = $this->snapshot();
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/add_ticket'.$query, array_replace($this->payload(), $invalid))
            ->assertOk()
            ->assertContent(json_encode([
                'status' => 406,
                'msg' => $message,
                'identify' => 'http:',
                'action' => 'add',
                'is_sale' => 0,
                'per_page_limit' => '50',
            ], JSON_THROW_ON_ERROR));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_ticket_attachment_error_keeps_the_business_400_response(): void
    {
        $before = $this->snapshot();
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/add_ticket', $this->payload() + ['attachment' => [true]])
            ->assertOk()
            ->assertContent(json_encode([
                'status' => 400,
                'msg' => '移动失败',
                'identify' => 'http:',
                'action' => 'add',
                'is_sale' => 0,
                'per_page_limit' => '50',
            ], JSON_THROW_ON_ERROR));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_admin_ticket_uses_body_customer_and_session_admin_with_form_encoded_input(): void
    {
        $response = $this->withSession(['ADMIN_ID' => 1])->post('/admin/add_ticket?uid=8&admin_id=8', [
            'uid' => '7',
            'dptid' => '3',
            'title' => 'Form ticket',
            'content' => str_repeat('测', 10000),
            'priority' => '',
            'email' => '',
            'cc' => '',
            'admin_id' => '8',
            'admin' => 'Spoofed admin',
            'status' => '4',
        ])->assertOk()->assertJsonPath('status', 200);

        $ticket = DB::table('ticket')->find($response->json('data'));
        $this->assertSame(7, $ticket->uid);
        $this->assertSame(1, $ticket->admin_id);
        $this->assertSame('synthetic-ticket-admin', $ticket->admin);
        $this->assertSame(1, $ticket->status);
        $this->assertSame('medium', $ticket->priority);
        $this->assertSame(str_repeat('测', 10000), $ticket->content);
    }

    public function test_admin_ticket_ignores_query_fields_missing_from_the_body(): void
    {
        $this->withExceptionHandling();
        $before = $this->snapshot();
        $payload = $this->payload();
        unset($payload['title']);
        $this->withSession(['ADMIN_ID' => 1])
            ->postJson('/admin/add_ticket?title=Query+title', $payload)
            ->assertOk()
            ->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '主题不能为空');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_invalid_admin_ticket_payload_cannot_supply_its_own_admin_identity(): void
    {
        $before = $this->snapshot();
        $this->postJson('/admin/add_ticket?admin_id=1', ['admin_id' => 1])
            ->assertOk()
            ->assertExactJson(['status' => 405, 'msg' => '您还没有登录']);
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

    public function test_upstream_sync_requires_proof_bound_to_the_local_host_before_processing(): void
    {
        $url = '/api/ticket_reply/sync';
        $before = $this->snapshot();
        $this->postJson($url, $this->payload() + ['attachment' => 'missing-synthetic.txt'])
            ->assertOk()->assertJsonPath('status', 406);
        $data = ['id' => self::LOCAL_HOST_ID] + $this->payload();
        $this->postJson($url, TicketReplySyncSignature::sign($data, 'an-unrecognized-synthetic-key'))
            ->assertOk()->assertJsonPath('status', 406);
        $this->postJson($url, $data + createSign(['id' => self::LOCAL_HOST_ID], self::SYNC_TOKEN))
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_signed_upstream_sync_matches_the_host_when_ticket_numbers_are_reused(): void
    {
        DB::table('host')->insert(['id' => 52, 'uid' => 8, 'stream_info' => json_encode(['token' => 'another-synthetic-key'])]);
        DB::table('ticket')->insert(['id' => 40, 'tid' => 987654, 'upstream_tid' => 8123, 'uid' => 8, 'host_id' => 52]);
        $ticketModel = new Ticket();
        $this->app->instance(Ticket::class, $ticketModel);
        $this->app->instance('app\\common\\model\\TicketModel', $ticketModel);
        $url = '/api/ticket_reply/sync';

        $form = $this->payloadFor($url, ['content' => " Reply for [name] \n", 'rid' => 53]);
        $form = array_map('strval', $form);
        $this->post($url, $form)->assertOk()->assertJsonPath('status', 200);

        $reply = DB::table('ticket_reply')->sole();
        $this->assertSame(41, $reply->tid);
        $this->assertSame(0, $reply->admin_id);
        $this->assertSame('Reply for Synthetic client', trim($reply->content));
        $this->assertSame(0, DB::table('ticket')->find(40)->client_unread);
        $this->assertSame(1, DB::table('ticket')->find(41)->client_unread);
    }

    public function test_upstream_sync_accepts_retries_of_one_remote_reply_without_inserting_or_notifying_twice(): void
    {
        $url = '/api/ticket_reply/sync';
        $first = $this->payloadFor($url, ['rid' => 701, 'attachment' => 'first^one.txt']);
        $this->postJson($url, $first)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('ticket_reply', 1);
        $this->assertCount(1, \Tests\Fixtures\TicketAttachmentEffects::$notificationBatches);
        $pushed = \Tests\Fixtures\TicketAttachmentEffects::$pushedReplyIds;

        $this->postJson($url, $first)->assertOk()->assertJsonPath('status', 200);
        $this->postJson($url, $this->payloadFor($url, ['rid' => 701, 'attachment' => 'first^one.txt']))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('ticket_reply', 1);
        $this->assertCount(1, \Tests\Fixtures\TicketAttachmentEffects::$notificationBatches);
        $this->assertSame($pushed, \Tests\Fixtures\TicketAttachmentEffects::$pushedReplyIds);

        $this->postJson($url, $this->payloadFor($url, ['rid' => 702, 'attachment' => 'first^one.txt']))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('ticket_reply', 2);
    }

    public function test_upstream_sync_nonce_retry_and_attachment_failure_leave_only_accepted_events(): void
    {
        $url = '/api/ticket_reply/sync';
        $payload = $this->payloadFor($url);
        $this->postJson($url, $this->payloadFor($url, ['attachment' => 'missing-synthetic.txt']))->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('ticket_reply');
        $this->assertDatabaseEmpty('ticket_reply_sync_nonces');

        $this->postJson($url, $payload)->assertOk()->assertJsonPath('status', 200);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('ticket_reply', 1);
        $this->assertCount(1, \Tests\Fixtures\TicketAttachmentEffects::$notificationBatches);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_upstream_sync_validates_the_complete_event_before_consuming_a_nonce(): void
    {
        $url = '/api/ticket_reply/sync';
        DB::table('ticket')->insert(['id' => 42, 'tid' => 123457, 'upstream_tid' => 8124, 'uid' => 7, 'host_id' => self::LOCAL_HOST_ID]);
        $signed = $this->payloadFor($url, ['rid' => 701, 'attachment' => ['first^one.txt']]);

        foreach ([
            ['tid' => 8124], ['rid' => 702], ['content' => 'Different fixture text'],
            ['attachment' => ['second^two.txt']], ['sync_nonce' => str_repeat('1', 32)], ['rand_str' => 'changed'],
        ] as $modified) {
            $this->postJson($url, array_replace($signed, $modified))->assertOk()->assertJsonPath('status', 406);
        }
        $this->assertDatabaseEmpty('ticket_reply');
        $this->assertDatabaseEmpty('ticket_reply_sync_nonces');

        $this->postJson($url, $signed)->assertOk()->assertJsonPath('status', 200);
        $this->travel(301)->seconds();
        $this->postJson($url, $signed)->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseCount('ticket_reply', 1);
        $this->assertDatabaseCount('ticket_reply_sync_nonces', 1);
    }

    public function test_upstream_ticket_sender_uses_the_existing_host_proof_and_marks_only_accepted_replies(): void
    {
        DB::table('host')->where('id', self::LOCAL_HOST_ID)->update(['stream_info' => json_encode([
            'downstream_id' => 73,
            'downstream_token' => self::SYNC_TOKEN,
            'downstream_url' => 'https://downstream.example.invalid',
        ])]);
        DB::table('ticket_reply')->insert(['id' => 98, 'tid' => 41, 'content' => 'Synthetic reply']);
        $transport = new class extends LegacyHttpClient {
            public array $calls = [];
            public int $status = 406;

            public function downstreamRequest(string $url, array $data, int $timeout = 30): mixed
            {
                $this->calls[] = [$url, $data, $timeout];

                return ['status' => $this->status];
            }
        };
        $this->app->instance(LegacyHttpClient::class, $transport);

        pushTicketReply(98);
        $this->assertSame(0, DB::table('ticket_reply')->find(98)->is_deliver);
        $transport->status = 200;
        pushTicketReply(98);
        $this->assertSame(1, DB::table('ticket_reply')->find(98)->is_deliver);

        foreach ($transport->calls as [$url, $data, $timeout]) {
            $this->assertSame('https://downstream.example.invalid/api/ticket_reply/sync', $url);
            $this->assertSame(5, $timeout);
            $this->assertSame('73', $data['id']);
            $this->assertSame(123456, $data['tid']);
            $this->assertArrayNotHasKey('password', $data);
            $this->assertTrue(validateSign($data + ['token' => self::SYNC_TOKEN], $data['signature']));
            $this->assertSame('Synthetic reply', TicketReplySyncSignature::verify($data, self::SYNC_TOKEN)['content'] ?? null);
        }
        $this->assertCount(2, $transport->calls);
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

    private function payloadFor(string $url, array $overrides = []): array
    {
        $payload = array_replace($this->payload(), $overrides);
        if ($url !== '/api/ticket_reply/sync') {
            return $payload;
        }

        return TicketReplySyncSignature::sign(['id' => self::LOCAL_HOST_ID] + $payload, self::SYNC_TOKEN);
    }

    private function snapshot(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->toJson(), [
            'ticket', 'ticket_reply', 'ticket_note',
        ]);
    }

    private function createTables(): void
    {
        Schema::create('options', static fn (Blueprint $table) => $table->id());
        Schema::create('configuration', function (Blueprint $table) { $table->string('setting'); $table->text('value'); });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary(); $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $name) { $table->integer($name)->default(0); }
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->string('username'); $table->string('email'); $table->integer('status')->default(1);
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->increments('id');
            foreach (['tid', 'upstream_tid', 'uid', 'dptid', 'admin_id', 'merged_ticket_id', 'host_id', 'create_time', 'last_reply_time', 'client_unread', 'admin_unread', 'status', 'handle', 'handle_time', 'star', 'is_auto_reply'] as $name) { $table->integer($name)->default(0); }
            foreach (['name', 'email', 'title', 'content', 'attachment', 'admin', 'c', 'cc', 'token'] as $name) { $table->text($name)->default(''); }
            $table->string('priority')->default('medium');
        });
        foreach (['ticket_reply', 'ticket_note'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->increments('id');
                foreach (['tid', 'admin_id', 'create_time', 'is_receive', 'source', 'is_deliver'] as $name) { $table->integer($name)->default(0); }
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
            foreach (['id', 'productid', 'uid', 'dcimid'] as $name) { $table->integer($name)->default(0); }
            foreach (['domainstatus', 'billingcycle', 'stream_info'] as $name) { $table->text($name)->default(''); }
        });
        Schema::create('products', function (Blueprint $table) {
            $table->integer('id');
            foreach (['server_type', 'type', 'api_type', 'zjmf_api_id', 'server_group'] as $name) { $table->text($name); }
        });
    }
}
