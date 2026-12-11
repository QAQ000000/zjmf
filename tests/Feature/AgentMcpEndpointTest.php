<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Credentials;
use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\ManagementSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentMcpEndpointTest extends TestCase
{
    use ProductEditDatabase;

    private const URL = 'http://127.0.0.1/api/agent-mcp/v1';
    private const SOURCE = '192.0.2.15';

    protected function setUp(): void
    {
        parent::setUp();
        config(['zjmf.agent_origin' => 'http://127.0.0.1', 'trustedproxy.proxies' => ['192.0.2.2']]);
        $this->withServerVariables(['REMOTE_ADDR' => self::SOURCE]);
        $this->createProductEditTables(['configuration', 'auth_rule', 'auth_access', 'role', 'role_user', 'user', 'user_token',
            'clients', 'ticket', 'ticket_note', 'ticket_reply', 'ticket_status', 'ticket_department', 'ticket_department_admin',
            'ticket_transfer_log', 'customfields', 'customfieldsvalues']);
        Schema::create('options', static function ($table): void {
            $table->id();
            $table->string('option_name');
            $table->text('option_value');
        });
        DB::table('auth_rule')->insert(['id' => 11, 'pid' => 23, 'url' => '/system-message', 'is_display' => 1]);
        app(IntegrationSchema::class)->ensure();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'agent-owner', 'user_type' => 1, 'user_status' => 1,
            'last_login_time' => time()]);
    }

    public function test_every_request_requires_active_credentials_and_trusted_network(): void
    {
        $token = $this->issue(['list_clients']);
        $this->rpc('tools/list', token: $token)->assertNotFound();
        $this->enable();
        $this->rpc('tools/list')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $this->rpc('tools/list', token: $token, headers: ['Origin' => 'https://untrusted.invalid'])
            ->assertForbidden()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->postJson('http://192.0.2.200/api/agent-mcp/v1', [], ['Authorization' => 'Bearer '.$token])->assertForbidden();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99']);
        $this->rpc('tools/list', token: $token, headers: ['X-Forwarded-For' => self::SOURCE])->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        $this->rpc('tools/list', token: $token, headers: ['X-Forwarded-For' => self::SOURCE])
            ->assertOk()->assertJsonPath('result.tools.0.name', 'list_clients');

        $this->withServerVariables(['REMOTE_ADDR' => self::SOURCE]);
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->rpc('tools/list', token: $token)->assertForbidden();
        DB::table('user')->where('id', 1)->update(['user_status' => 1]);
        DB::table('agent_credentials')->update(['expires_at' => time()]);
        $this->rpc('tools/list', token: $token)->assertUnauthorized();
        DB::table('agent_credentials')->update(['expires_at' => time() + 120, 'revoked_at' => time()]);
        $this->rpc('tools/list', token: $token)->assertUnauthorized();
    }

    public function test_discovery_and_legacy_handshake_use_the_same_tool_catalogue(): void
    {
        $this->enable();
        $token = $this->issue(['list_clients']);
        $this->rpc('initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'fixture', 'version' => '1.0.0'],
        ], $token)->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
        $modern = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) []]];
        $this->rpc('server/discover', $modern, $token,
            ['Mcp-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'server/discover'])
            ->assertOk()->assertJsonPath('result.supportedVersions.0', '2026-07-28');
        DB::table('clients')->insert(['id' => 25, 'username' => 'Fixture client', 'email' => 'hidden@example.test']);

        foreach (['2025-06-18', '2026-07-28'] as $version) {
            $meta = $version === '2026-07-28' ? $modern : [];
            $headers = ['Mcp-Protocol-Version' => $version];
            $list = $this->rpc('tools/list', $meta, $token, $headers + ['Mcp-Method' => 'tools/list'])
                ->assertOk()->assertJsonCount(1, 'result.tools');
            $list->assertJsonPath('result.tools.0.name', 'list_clients');
            $extraHeaders = ['Mcp-Method' => 'tools/call', 'Mcp-Name' => 'list_clients'];
            $this->rpc('tools/call', ['name' => 'list_clients', 'arguments' => ['client_id' => 25]] + $meta,
                $token, $headers + $extraHeaders)->assertOk()->assertJsonPath('result.structuredContent.items.0.id', 25)
                ->assertDontSee('hidden@example.test');
        }
        $this->assertSame(2, DB::table('agent_audit')->where('outcome', 'success')->count());
    }

    public function test_read_only_token_cannot_write_and_note_retries_are_audited(): void
    {
        $this->enable();
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture client', 'status' => 1]);
        DB::table('ticket_department')->insert(['id' => 2, 'name' => 'Support', 'hidden' => 0]);
        DB::table('ticket')->insert(['id' => 90, 'tid' => 209000, 'uid' => 7, 'dptid' => 2, 'merged_ticket_id' => 0,
            'content' => 'Public ticket message']);
        $readOnly = $this->issue(['list_tickets']);
        $write = $this->issue(['add_ticket_note']);
        $arguments = ['ticket_id' => 90, 'content' => 'agent note <literal>', 'idempotency_key' => 'note-42'];
        $call = fn (string $token, array $args): TestResponse => $this->rpc('tools/call', [
            'name' => 'add_ticket_note', 'arguments' => $args,
        ], $token);

        $call($readOnly, $arguments)->assertOk()->assertJsonStructure(['error' => ['code']]);
        $this->assertSame(0, DB::table('ticket_note')->count());
        $call($write, $arguments)->assertOk()->assertJsonPath('result.structuredContent.replayed', false);
        $call($write, $arguments)->assertOk()->assertJsonPath('result.structuredContent.replayed', true);
        $call($write, array_replace($arguments, ['content' => 'different']))->assertOk()
            ->assertJsonPath('result.structuredContent.error', 'idempotency_conflict');
        $this->assertSame(1, DB::table('ticket_note')->where('tid', 90)->count());
        $this->assertSame(['forbidden', 'success', 'replayed', 'idempotency_conflict'], DB::table('agent_audit')->orderBy('id')->pluck('outcome')->all());
        $this->assertStringNotContainsString('agent note', DB::table('agent_audit')->get()->toJson());
        $this->assertStringNotContainsString($write, DB::table('agent_credentials')->get()->toJson());

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/list_ticket/90')->assertOk()->assertJsonPath('status', 200)
            ->assertSee('agent note');
        $this->withToken(createJwt(['id' => 7, 'username' => 'Fixture client']))->getJson('/openapi/tickets/209000')
            ->assertOk()->assertJsonPath('status', 200)->assertSee('Public ticket message')->assertDontSee('agent note');
    }

    public function test_management_tools_discover_write_and_replay_with_the_same_audit_target(): void
    {
        $this->enable();
        $this->createProductEditTables(['news_type', 'news_menu', 'news']);
        DB::table('news_type')->insert(['id' => 3, 'parent_id' => 1, 'title' => 'Fixture category', 'hidden' => 0, 'status' => 1]);
        $token = $this->issue(['list_clients', 'list_content_categories', 'create_article', 'update_article']);
        $this->rpc('tools/list', token: $token)->assertOk()->assertJsonCount(2, 'result.tools');
        app(ManagementSchema::class)->ensure();
        $list = $this->rpc('tools/list', token: $token)->assertOk()->json('result.tools');
        $tools = array_column($list, null, 'name');
        $this->assertSame(['list_clients', 'list_content_categories', 'create_article', 'update_article'], array_keys($tools));
        $this->assertFalse($tools['create_article']['annotations']['readOnlyHint']);
        $this->assertTrue($tools['list_content_categories']['annotations']['readOnlyHint']);

        $input = ['section' => 'news', 'category_id' => 3, 'title' => 'Synthetic news', 'content' => 'Draft text',
            'tags' => ['alpha', 'beta'], 'idempotency_key' => 'create-1'];
        $create = fn (array $arguments): TestResponse => $this->rpc('tools/call', [
            'name' => 'create_article', 'arguments' => $arguments,
        ], $token);
        $first = $create($input)->assertOk()->assertJsonPath('result.structuredContent.replayed', false);
        $id = $first->json('result.structuredContent.article_id');
        $this->assertGreaterThan(0, $id);
        $create(array_reverse($input, true))->assertOk()->assertJsonPath('result.structuredContent.article_id', $id)
            ->assertJsonPath('result.structuredContent.replayed', true);
        $create(array_replace($input, ['content' => 'Different text']))->assertOk()
            ->assertJsonPath('result.structuredContent.error', 'idempotency_conflict');
        $this->assertSame(1, DB::table('news_menu')->count());
        $this->assertEquals(1, DB::table('news_menu')->where('id', $id)->value('hidden'));
        $this->assertSame([$id, $id], DB::table('agent_audit')->whereIn('outcome', ['success', 'replayed'])
            ->orderBy('id')->pluck('resource_id')->all());
        $this->assertStringNotContainsString('Draft text', DB::table(ManagementSchema::OPERATIONS)->get()->toJson());

        DB::table('agent_credentials')->update(['tools' => '["list_clients"]']);
        $create($input)->assertOk()->assertJsonStructure(['error' => ['code']]);
        $this->assertSame(1, DB::table('news_menu')->count());
    }

    public function test_management_creation_rolls_back_if_audit_insert_fails(): void
    {
        $this->enable();
        $this->createProductEditTables(['news_type', 'news_menu', 'news']);
        DB::table('news_type')->insert(['id' => 4, 'parent_id' => 2, 'title' => 'Help fixture', 'hidden' => 0, 'status' => 1]);
        app(ManagementSchema::class)->ensure();
        $this->rejectDatabaseWrite('fail_management_success_audit', 'INSERT', 'agent_audit', 'blocked', "NEW.outcome = 'success'");
        $token = $this->issue(['create_article']);
        $this->rpc('tools/call', ['name' => 'create_article', 'arguments' => [
            'section' => 'help', 'category_id' => 4, 'title' => 'Synthetic help', 'content' => 'Help draft',
            'idempotency_key' => 'rollback-1',
        ]], $token)->assertOk()->assertJsonPath('result.structuredContent.error', 'server_error');
        $this->assertSame(0, DB::table('news_menu')->count());
        $this->assertSame(0, DB::table('news')->count());
        $this->assertSame(0, DB::table(ManagementSchema::OPERATIONS)->count());
        $this->assertSame('server_error', DB::table('agent_audit')->value('outcome'));
    }

    private function rpc(string $method, array $params = [], ?string $token = null, array $headers = []): TestResponse
    {
        $headers += ['Accept' => 'application/json, text/event-stream'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->postJson(self::URL, ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], $headers);
    }

    private function issue(array $tools): string
    {
        return app(Credentials::class)->issue(1, ['name' => 'Fixture', 'tools' => $tools,
            'ips' => [self::SOURCE], 'expires_at' => now()->addHour()->toISOString()]);
    }

    private function enable(): void
    {
        DB::table('configuration')->insert(['setting' => Credentials::ENABLED_SETTING, 'value' => '1']);
    }
}
