<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\TicketController as HomeTicketController;
use App\Http\Controllers\OpenApi\TicketController as OpenApiTicketController;
use App\Services\Logic\Upload;
use Firebase\JWT\JWT;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class TicketAttachmentWorkflowTest extends TestCase
{
    public static array $effects = [];
    private string $directory;

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/home-openapi-ticket-effects.php';
        Mockery::mock('overload:app\\common\\logic\\Host')
            ->shouldReceive('createTicket', 'replyTicket')->andReturn(['status' => 200]);
        parent::setUp();
        // The legacy auth middleware still mirrors attributes as dynamic
        // properties. Keep its known PHP deprecations out of isolated-process
        // output; warnings and type errors remain enabled.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        DB::connection()->setTablePrefix('shd_');
        $this->createTables();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic_ticket_cookie'],
            ['setting' => 'nologin_send_ticket', 'value' => '0'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Synthetic client', 'email' => 'client@example.invalid', 'status' => 1],
            ['id' => 8, 'username' => 'Another client', 'email' => 'other@example.invalid', 'status' => 1],
        ]);
        DB::table('ticket_department')->insert(['id' => 2, 'name' => 'Synthetic support']);
        DB::table('ticket_status')->insert(['id' => 3, 'title' => 'Customer replied']);
        DB::table('ticket')->insert([
            'id' => 41, 'tid' => 'TKT001', 'uid' => 7, 'dptid' => 2,
            'title' => 'Synthetic ticket', 'content' => 'Original content', 'attachment' => '', 'cc' => '',
            'status' => 2, 'admin_unread' => 0, 'last_reply_time' => 10,
        ]);
        $this->directory = sys_get_temp_dir().'/zjmf-ticket-workflow-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700, true);
        foreach (['one^reply.txt', 'two^reply.txt', 'one&reply.txt'] as $file) {
            file_put_contents($this->directory.'/'.$file, 'Synthetic attachment '.$file);
        }
        config(['ticket_attachments' => $this->directory.'/']);
        $this->app->instance(Upload::class, new Upload($this->directory));
        foreach ([HomeTicketController::class, OpenApiTicketController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
            (new \ReflectionProperty(\cmf\controller\HomeBaseController::class, 'lang'))->setValue($controller, [
                'Ticket_home_replyTicket_success' => 'Reply %s %s',
                'Ticket_home_createTicket' => 'Create %s %s',
            ]);
            $this->app->instance($class, $controller);
        }
        config(['zjmf.jwt_key' => str_repeat('synthetic-ticket-key', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'Synthetic client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) (new Filesystem())->deleteDirectory($this->directory);
        parent::tearDown();
    }

    public static function endpoints(): array
    {
        return ['client API' => ['home'], 'OpenAPI' => ['openapi']];
    }

    #[DataProvider('endpoints')]
    public function test_ticket_host_references_are_owned_before_any_side_effect(string $mode): void
    {
        DB::table('host')->insert([['id' => 51, 'uid' => 7], ['id' => 52, 'uid' => 8]]);
        $url = $mode === 'home' ? '/ticket/create' : '/openapi/tickets';
        $data = ['uid' => 8, 'dptid' => 2, 'department_id' => 2, 'title' => 'Reference', 'content' => 'Question'];
        foreach ([['hostid' => 52], ['host_id' => 52], ['service' => 52], ['hostid' => 999],
            ['hostid' => 51, 'host_id' => 52], ['hostid' => 52, 'service' => 51], ['hostid' => [51]],
            ['hostid' => -1], ['host_id' => '51x'], ['hostid' => true]] as $input) {
            $this->postJson($url, $data + $input)->assertOk()->assertJsonPath('status', $mode === 'home' ? 406 : 400);
        }
        $this->assertDatabaseCount('ticket', 1);
        $this->assertSame([], self::$effects);
        foreach ([['hostid' => '51'], ['host_id' => 51], ['host_id' => '51', 'hostid' => 51, 'service' => 51], ['service' => 51], ['hostid' => '0']] as $input) {
            $this->postJson($url, $data + $input)->assertOk()->assertJsonPath('status', 200);
            $row = DB::table('ticket')->orderByDesc('id')->first();
            $this->assertSame(7, $row->uid);
            $this->assertSame((int) ($input['hostid'] ?? $input['host_id'] ?? 0), $row->host_id);
            $this->assertSame($input['service'] ?? 0, $row->service);
        }
    }

    #[DataProvider('endpoints')]
    public function test_replies_accept_omitted_empty_single_and_multiple_attachments(string $mode): void
    {
        foreach ($this->attachmentPayloads() as [$input, $expected]) {
            $this->postJson($this->replyUrl($mode), ['tid' => 'TKT001', 'content' => 'Synthetic reply', 'uid' => 8] + $input)
                ->assertOk()->assertJsonPath('status', 200);
            $reply = DB::table('ticket_reply')->orderByDesc('id')->first();
            $this->assertSame(7, $reply->uid);
            $this->assertSame(41, $reply->tid);
            $this->assertSame($expected, $reply->attachment);
            $this->assertSame('Synthetic reply', $reply->content);
            $ticket = DB::table('ticket')->find(41);
            $this->assertSame(3, $ticket->status);
            $this->assertSame(1, $ticket->admin_unread);
            $this->assertGreaterThan(10, $ticket->last_reply_time);
            $this->assertSame(0, DB::transactionLevel());
        }
        $this->assertSame(count($this->attachmentPayloads()), DB::table('ticket_reply')->count());
    }

    #[DataProvider('endpoints')]
    public function test_two_replies_in_the_same_second_are_both_saved_and_delivered(string $mode): void
    {
        $timestamp = $this->freezeSecond()->getTimestamp();
        $messages = ['First reply', 'Second reply'];
        foreach ($messages as $message) {
            $this->postJson($this->replyUrl($mode), ['tid' => 'TKT001', 'content' => $message])
                ->assertOk()->assertJsonPath('status', 200);
            $this->assertDatabaseHas('ticket', [
                'id' => 41, 'uid' => 7, 'status' => 3, 'admin_unread' => 1, 'last_reply_time' => $timestamp,
            ]);
        }

        $replies = DB::table('ticket_reply')->orderBy('id')->get();
        $this->assertSame($messages, $replies->pluck('content')->all());
        $this->assertSame([41, 41], $replies->pluck('tid')->all());
        $this->assertSame([7, 7], $replies->pluck('uid')->all());
        $this->assertSame([$timestamp, $timestamp], $replies->pluck('create_time')->all());
        $deliveries = array_values(array_filter(self::$effects, static fn (array $effect): bool => $effect[0] === 'reply'));
        $this->assertSame($replies->pluck('id')->map(static fn (int $id): array => ['reply', $id])->all(), $deliveries);
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function failedReplyWrites(): iterable
    {
        foreach (self::endpoints() as $name => [$mode]) {
            yield "$name reply insert" => [$mode, 'INSERT', 'shd_ticket_reply'];
            yield "$name ticket update" => [$mode, 'UPDATE', 'shd_ticket'];
        }
    }

    #[DataProvider('failedReplyWrites')]
    public function test_reply_write_failures_roll_back_without_delivery(string $mode, string $event, string $table): void
    {
        Exceptions::fake();
        $this->rejectDatabaseWrite('reject_ticket_reply_write', $event, $table, 'Fixture reply write rejected');

        $this->postJson($this->replyUrl($mode), ['tid' => 'TKT001', 'content' => 'Rejected reply'])
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '回复失败']);
        Exceptions::assertReported(static fn (QueryException $e): bool =>
            str_contains($e->getMessage(), 'Fixture reply write rejected'));
        Exceptions::assertReportedCount(1);

        $this->assertDatabaseEmpty('ticket_reply');
        $this->assertDatabaseHas('ticket', [
            'id' => 41, 'uid' => 7, 'status' => 2, 'admin_unread' => 0, 'last_reply_time' => 10,
        ]);
        $this->assertSame([], self::$effects);
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('endpoints')]
    public function test_ticket_creation_accepts_the_same_attachment_contract(string $mode): void
    {
        foreach ($this->attachmentPayloads() as [$input, $expected]) {
            $this->postJson($mode === 'home' ? '/ticket/create' : '/openapi/tickets', [
                'dptid' => 2, 'department_id' => 2, 'title' => 'Created ticket', 'content' => 'Synthetic content',
                'service' => 0, 'select' => '中', 'priority' => 'medium', 'uid' => 8,
            ] + $input)->assertOk()->assertJsonPath('status', 200);
            $ticket = DB::table('ticket')->orderByDesc('id')->first();
            $this->assertSame(7, $ticket->uid);
            $this->assertSame($expected, $ticket->attachment);
            $this->assertSame(1, $ticket->status);
        }
        $this->assertSame(count($this->attachmentPayloads()) + 1, DB::table('ticket')->count());
    }

    #[DataProvider('endpoints')]
    public function test_missing_and_malformed_attachments_fail_before_persistence_or_delivery(string $mode): void
    {
        foreach (['missing.txt', ['one^reply.txt', ['two^reply.txt']], 123, ['one^reply.txt', false]] as $attachment) {
            foreach (['reply', 'create'] as $action) {
                $url = $action === 'reply' ? $this->replyUrl($mode) : ($mode === 'home' ? '/ticket/create' : '/openapi/tickets');
                $response = $this->postJson($url, [
                    'tid' => 'TKT001', 'content' => 'Synthetic reply', 'attachment' => $attachment,
                    'dptid' => 2, 'department_id' => 2, 'title' => 'Invalid ticket', 'service' => 0,
                ])->assertOk();
                $this->assertSame($mode === 'home' ? 406 : 400, $response->json('status'));
                $this->assertSame(0, DB::table('ticket_reply')->count());
                $this->assertSame(1, DB::table('ticket')->count());
                $this->assertSame(2, DB::table('ticket')->value('status'));
                $this->assertSame([], self::$effects);
                $this->assertSame(0, DB::transactionLevel());
            }
        }
    }

    #[DataProvider('endpoints')]
    public function test_forged_input_identity_cannot_reply_to_another_clients_ticket(string $mode): void
    {
        DB::table('ticket')->where('id', 41)->update(['uid' => 8]);
        $this->postJson($this->replyUrl($mode), ['tid' => 'TKT001', 'content' => 'Forbidden reply', 'uid' => 8])
            ->assertOk()->assertJsonPath('status', $mode === 'home' ? 406 : 400);
        $this->assertSame(0, DB::table('ticket_reply')->count());
        $this->assertSame([], self::$effects);
    }

    #[DataProvider('endpoints')]
    public function test_anonymous_requests_cannot_forge_a_client_identity(string $mode): void
    {
        $this->withoutHeader('Authorization')->postJson($this->replyUrl($mode), [
            'tid' => 'TKT001', 'content' => 'Forbidden reply', 'uid' => 7, 'admin_id' => 1,
        ])->assertOk()->assertJsonPath('status', 405);
        $this->assertSame(0, DB::table('ticket_reply')->count());
        $this->assertSame([], self::$effects);
    }

    #[DataProvider('endpoints')]
    public function test_form_replies_use_the_same_attachment_list_contract(string $mode): void
    {
        $this->post($this->replyUrl($mode), [
            'tid' => 'TKT001', 'content' => 'Form reply', 'attachment' => ['one^reply.txt', 'two^reply.txt'],
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('one^reply.txt,two^reply.txt', DB::table('ticket_reply')->value('attachment'));
    }

    public function test_reply_download_rejects_missing_or_malformed_ticket_numbers(): void
    {
        foreach ([
            [], ['tid' => ''], ['tid' => ['TKT001']], ['tid' => 'TKT001'],
            ['tid' => 'TKT001', 'rid' => [1]], ['tid' => 'TKT001', 'rid' => 1, 'index' => [0]],
        ] as $input) {
            $this->postJson('/ticket/download', $input)->assertOk()->assertJsonPath('status', 406);
        }
    }

    public function test_guest_reply_download_requires_a_nonempty_access_code(): void
    {
        DB::table('configuration')->where('setting', 'nologin_send_ticket')->update(['value' => '1']);
        $this->withoutHeader('Authorization')->postJson('/ticket/download', ['tid' => 'TKT001'])
            ->assertOk()->assertJsonPath('status', 405);
        // The authenticated route rejects guests before the legacy controller fallback.
        foreach ([[], ['c' => ''], ['c' => ['guest']]] as $input) {
            $request = \Illuminate\Http\Request::create('/ticket/download', 'POST', $input + ['tid' => 'TKT001']);
            $response = app(HomeTicketController::class)->downloadAttachment(new ThinkRequest($request));
            $this->assertSame(['status' => 406, 'msg' => '没有权限'], $response->getData(true));
        }
    }

    public function test_the_reported_viewticket_post_persists_a_real_reply_and_returns_a_redirect(): void
    {
        // Omit only unrelated layout initialization. Both real page upload
        // handling and TicketController::replyTicket execute through the route.
        $page = (new \ReflectionClass(\App\Http\Controllers\Home\ViewClientsController::class))->newInstanceWithoutConstructor();
        $page->ViewModel = (object) ['domain' => 'http://localhost'];
        $this->app->instance(\App\Http\Controllers\Home\ViewClientsController::class, $page);

        $this->post('/viewticket', ['tid' => 'TKT001', 'content' => 'Page reply'])
            ->assertRedirect('http://localhost/supporttickets');

        $this->assertSame(1, DB::table('ticket_reply')->count());
        $this->assertDatabaseHas('ticket_reply', ['tid' => 41, 'uid' => 7, 'content' => 'Page reply', 'attachment' => '']);
        $this->assertSame(3, DB::table('ticket')->value('status'));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function attachmentPayloads(): array
    {
        return [
            [[], ''], [['attachment' => null], ''], [['attachment' => ''], ''], [['attachment' => []], ''],
            [['attachment' => 'one^reply.txt'], 'one^reply.txt'],
            [['attachment' => ['one^reply.txt', 'two^reply.txt']], 'one^reply.txt,two^reply.txt'],
            [['attachment' => [4 => 'two^reply.txt']], 'two^reply.txt'],
            [['attachment' => 'one&amp;reply.txt'], 'one&reply.txt'],
        ];
    }

    private function replyUrl(string $mode): string
    {
        return $mode === 'home' ? '/ticket/reply' : '/openapi/tickets/TKT001/reply';
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting'); $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->integer('status');
            $table->string('username'); $table->string('email'); $table->integer('sale_id')->default(0);
        });
        Schema::create('ticket_department', function (Blueprint $table) {
            $table->integer('id')->primary(); $table->string('name');
            foreach (['hidden', 'only_reg_client', 'no_auto_reply', 'is_product_order', 'is_certifi', 'is_open_auto_reply'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('ticket', function (Blueprint $table) {
            $table->increments('id');
            foreach (['tid', 'c', 'name', 'email', 'title', 'priority', 'admin', 'token'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['content', 'attachment', 'cc'] as $field) {
                $table->text($field);
            }
            foreach (['uid', 'dptid', 'create_time', 'status', 'admin_unread', 'last_reply_time', 'service', 'host_id', 'is_receive', 'merged_ticket_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('ticket_reply', function (Blueprint $table) {
            $table->increments('id');
            foreach (['tid', 'uid', 'create_time', 'is_receive'] as $field) $table->integer($field)->default(0);
            $table->text('content'); $table->text('attachment');
        });
        foreach ([
            'ticket_status' => ['id', 'title'], 'user' => ['id', 'only_oneself_notice'],
            'ticket_department_admin' => ['admin_id', 'dptid'], 'customfields' => ['id', 'relid', 'type'],
            'ticket_deliver' => ['id', 'is_open_auto_reply', 'bz'], 'ticket_deliver_products' => ['tdid', 'pid'],
            'ticket_deliver_department' => ['tdid', 'dptid'], 'host' => ['id', 'productid', 'uid'],
            'products' => ['id', 'zjmf_api_id'], 'ticket_department_upstream' => ['dptid', 'api_id'],
        ] as $name => $fields) {
            Schema::create($name, function (Blueprint $table) use ($fields) {
                foreach ($fields as $field) $table->string($field)->default('');
            });
        }
    }
}
