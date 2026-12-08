<?php

namespace Tests\Feature;

use App\Services\Logic\Provision;
use App\Services\Logic\Upload;
use App\Support\HostSyncSignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InternalCallbackAuthenticationTest extends TestCase
{
    use BotBusinessFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->createProductEditTables(['customfields', 'customfieldsvalues', 'ticket_status', 'ticket_deliver',
            'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream', 'system_log']);
        DB::table('ticket')->where('id', 9)->update(['host_id' => 0, 'token' => '123456']);
        require __DIR__.'/../Fixtures/bot_ticket_mail_boundary.php';
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public static function invalidTicketCredentials(): array
    {
        return [
            'boolean bypass' => ['123456', ['token' => true]],
            'numeric token' => ['123456', ['token' => 123456]],
            'magic hash' => ['0e123456789', ['token' => '0e987654321']],
            'zero' => ['0e123456789', ['token' => 0]],
            'array token' => ['123456', ['token' => ['123456']]],
            'null token' => ['123456', ['token' => null]],
            'empty token' => ['123456', ['token' => '']],
            'wrong ticket' => ['123456', ['id' => 999]],
            'boolean id' => ['123456', ['id' => true]],
            'array id' => ['123456', ['id' => [9]]],
            'array content' => ['123456', ['content' => ['malformed']]],
        ];
    }

    #[DataProvider('invalidTicketCredentials')]
    public function test_invalid_ticket_credentials_cannot_write_or_notify(string $stored, array $overrides): void
    {
        DB::table('ticket')->where('id', 9)->update(['token' => $stored]);
        $before = (array) DB::table('ticket')->find(9);
        $this->mock(Upload::class)->shouldNotReceive('moveToList');
        $this->postJson('/api/ticket_reply', array_replace([
            'id' => 9, 'token' => '123456', 'content' => 'Must not be saved', 'admin_id' => 1, 'uid' => 7,
        ], $overrides))->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, (array) DB::table('ticket')->find(9));
        $this->assertDatabaseCount('ticket_reply', 1);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->assertDatabaseCount('system_log', 0);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_exact_magic_hash_token_remains_valid_and_merged_tickets_are_rejected(): void
    {
        DB::table('ticket')->where('id', 9)->update(['token' => '0e123456789', 'merged_ticket_id' => 99]);
        $payload = ['id' => '9', 'token' => '0e123456789', 'content' => 'Authenticated reply'];
        $this->postJson('/api/ticket_reply', $payload)->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseCount('ticket_reply', 1);
        DB::table('ticket')->where('id', 9)->update(['merged_ticket_id' => 0]);
        $this->postJson('/api/ticket_reply', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('ticket_reply', ['tid' => 9, 'content' => 'Authenticated reply']);
        $this->assertDatabaseCount('ticket_reply', 2);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame(0, DB::transactionLevel());
        Http::assertNothingSent();
    }

    public static function rejectedModuleRequests(): array
    {
        return [
            'absent module' => ['absent_module', 'Callback', true, false],
            'missing auth' => ['no_auth_module', 'Callback', true, false],
            'anonymous' => ['security_probe', 'Callback', true, false],
            'failed auth' => ['security_probe', 'Callback', false, true],
            'truthy error array' => ['security_probe', 'Callback', ['status' => 400], true],
            'truthy error string' => ['security_probe', 'Callback', 'error', true],
            'numeric auth result' => ['security_probe', 'Callback', 1, true],
            'forbidden function' => ['security_probe', 'CreateAccount', true, true],
            'array module' => [['security_probe'], 'Callback', true, true],
            'array function' => ['security_probe', ['Callback'], true, true],
            'invalid function' => ['security_probe', '../Callback', true, true],
        ];
    }

    #[DataProvider('rejectedModuleRequests')]
    public function test_module_rejections_do_not_disclose_existence_or_execute(mixed $module, mixed $func, mixed $auth, bool $key): void
    {
        $this->moduleFixture($auth);
        $url = '/api/exec_module_func?'.http_build_query(['module_name' => $module, 'module_func' => $func]);
        foreach (['GET', 'POST'] as $method) {
            $this->json($method, $url, ['admin_id' => 1, 'uid' => 7], $key ? ['X-Module-Key' => 'synthetic-module-key'] : [])
                ->assertUnauthorized()->assertExactJson(['status' => 401, 'msg' => '鉴权错误']);
        }
        $this->assertSame(0, app('module_api_calls'));
        Http::assertNothingSent();
    }

    public function test_module_callback_requires_explicit_success_on_every_request(): void
    {
        $this->moduleFixture(true);
        $url = '/api/exec_module_func?module_name=security_probe&module_func=Callback';
        foreach (['GET', 'POST'] as $method) {
            $this->json($method, $url, [], ['X-Module-Key' => 'synthetic-module-key'])
                ->assertOk()->assertJsonPath('status', 200);
        }
        $this->assertSame(2, app('module_api_calls'));
        $this->getJson($url)->assertUnauthorized();
        $this->assertSame(3, app('module_api_auth_calls'));
        $this->assertSame(2, app('module_api_calls'));
    }

    public function test_host_callback_still_rejects_unsigned_tampered_and_expired_updates(): void
    {
        $stream = json_encode(['token' => 'synthetic-host-key']);
        DB::table('host')->where('id', 5)->update(['stream_info' => $stream, 'domain' => 'original.test']);
        $signed = HostSyncSignature::sign(['id' => 5, 'domain' => 'accepted.test'], 'synthetic-host-key');
        $this->travel(-10)->minutes();
        $old = HostSyncSignature::sign(['id' => 5, 'domain' => 'expired.test'], 'synthetic-host-key');
        $this->travelBack();
        foreach ([['id' => 5, 'domain' => 'unsigned.test'], array_replace($signed, ['domain' => 'tampered.test']), $old] as $payload) {
            $this->postJson('/api/host/sync', $payload)->assertOk()->assertJsonPath('status', 400);
            $this->assertDatabaseHas('host', ['id' => 5, 'domain' => 'original.test']);
        }
        $this->postJson('/api/host/sync', $signed)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['id' => 5, 'domain' => 'accepted.test']);
        Http::assertNothingSent();
    }

    private function moduleFixture(mixed $auth): void
    {
        $this->app->instance('module_api_auth_result', $auth);
        $this->app->instance('module_api_calls', 0);
        $this->app->instance('module_api_auth_calls', 0);
        $this->app->instance(Provision::class, new class extends Provision {
            public function __construct()
            {
                $this->modules = ['security_probe' => 'Probe', 'no_auth_module' => 'Missing authentication'];
                (new \ReflectionProperty(Provision::class, 'dir'))->setValue($this, __DIR__.'/../Fixtures/servers/');
            }
        });
    }
}
