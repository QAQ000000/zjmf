<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Credentials;
use App\Services\AgentIntegration\InstallationProfiles;
use App\Services\AgentIntegration\IntegrationMenu;
use App\Services\AgentIntegration\IntegrationSchema;
use App\Services\AgentIntegration\IpAllowlist;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AgentIntegrationControlPlaneTest extends TestCase
{
    use ProductEditDatabase;

    private const ROUTE = '/admin/system/agent-integration';

    protected function setUp(): void
    {
        parent::setUp();
        config(['zjmf.agent_origin' => 'https://agent.example.test/', 'session.driver' => 'array']);
        $this->createProductEditTables(['configuration', 'option', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access']);
        $now = time();
        foreach ([1 => 'root-admin', 2 => 'support-admin', 3 => 'disabled-admin'] as $id => $name) {
            DB::table('user')->insert([
                'id' => $id, 'user_type' => 1, 'user_status' => $id === 3 ? 0 : 1,
                'user_login' => $name, 'last_login_time' => $now,
            ]);
        }
        DB::table('role')->insert(['id' => 2, 'name' => 'Support', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 2]);
        DB::table('auth_rule')->insert([
            ['id' => 10, 'name' => 'system', 'title' => '系统相关', 'is_display' => 1, 'pid' => 0, 'url' => null],
            ['id' => 11, 'name' => 'system-message', 'title' => '系统信息', 'is_display' => 1, 'pid' => 10, 'url' => '/system-message'],
        ]);
        app(IntegrationSchema::class)->ensure();
    }

    public function test_menu_and_management_require_super_admin_even_if_a_role_is_granted_the_menu_rule(): void
    {
        app(IntegrationSchema::class)->ensure();
        app(IntegrationSchema::class)->verify();
        $menu = DB::table('auth_rule')->where('url', IntegrationMenu::PAGE)->sole();
        $this->assertSame(10, (int) $menu->pid);
        DB::table('auth_access')->insert([
            'role_id' => 2, 'rule_id' => $menu->id, 'rule_name' => $menu->name,
        ]);

        $this->getJson(self::ROUTE)->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 2])->getJson(self::ROUTE)->assertJsonPath('status', 401);
        $this->postJson(self::ROUTE.'/tokens', $this->tokenInput())->assertJsonPath('status', 401);
        $this->assertStringNotContainsString(IntegrationMenu::PAGE, json_encode(app(\app\admin\model\AdminUserModel::class)->get_rule(2), JSON_UNESCAPED_SLASHES));
        $this->assertDatabaseCount('agent_credentials', 0);
        $this->withSession(['ADMIN_ID' => 1])->getJson(self::ROUTE)
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.enabled', false)
            ->assertJsonCount(18, 'data.tools')
            ->assertJsonCount(2, 'data.admins')
            ->assertJsonPath('data.site_origin', 'https://agent.example.test');
    }

    public function test_credentials_are_hashed_rotate_and_revoke_without_revealing_the_token_again(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $credentials = app(Credentials::class);
        $this->assertFalse($credentials->enabled());
        $this->putJson(self::ROUTE.'/enabled', ['enabled' => true])->assertJsonPath('data.enabled', true);
        $this->assertTrue($credentials->enabled());
        $values = $this->tokenInput();
        $token = $this->postJson(self::ROUTE.'/tokens', $values)
            ->assertJsonPath('status', 200)->assertHeader('Cache-Control', 'no-store, private')->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('agent_credentials', ['token_hash' => hash('sha256', $token), 'admin_id' => 2]);
        $credential = $credentials->authenticate($token);
        $id = $credential->id;
        $this->assertSame(['127.0.0.1', '2001:db8::/32'], $credential->ips);
        $this->assertTrue(IpAllowlist::matches('2001:db8::f', $credential->ips));
        $this->assertFalse(IpAllowlist::matches('2001:db9::f', $credential->ips));
        $this->getJson(self::ROUTE)->assertJsonPath('data.tokens.0.admin_name', 'support-admin')
            ->assertDontSee($token)->assertDontSee(hash('sha256', $token));

        $this->putJson(self::ROUTE.'/tokens/'.$id, ['admin_id' => 1] + $values)->assertUnprocessable();
        $this->putJson(self::ROUTE.'/tokens/'.$id, ['tools' => ['list_hosts']] + $values)->assertJsonPath('status', 200);
        $this->assertSame(['list_hosts'], $credentials->authenticate($token)->tools);
        $rotated = $this->postJson(self::ROUTE.'/tokens/'.$id.'/rotate')->assertJsonPath('status', 200)->json('data.token');
        $this->assertNull($credentials->authenticate($token));
        $this->assertSame($id, $credentials->authenticate($rotated)->id);

        $this->putJson(self::ROUTE.'/enabled', ['enabled' => false])->assertJsonPath('data.enabled', false);
        $this->assertFalse($credentials->enabled());
        $this->putJson(self::ROUTE.'/enabled', ['enabled' => true])->assertJsonPath('data.enabled', true);
        $this->assertSame($id, $credentials->authenticate($rotated)->id);
        $this->deleteJson(self::ROUTE.'/tokens/'.$id)->assertJsonPath('status', 200);
        $this->assertNull($credentials->authenticate($rotated));
        $this->getJson(self::ROUTE)->assertJsonPath('data.tokens.0.id', $id)->assertDontSee($rotated);
    }

    public function test_invalid_credentials_are_rejected_and_installation_profiles_only_use_the_configured_origin(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $values = $this->tokenInput();
        foreach ([
            ['ips' => []], ['ips' => ['0.0.0.0/0']], ['tools' => ['issue_refund']], ['admin_id' => 3],
            ['expires_at' => now()->subDay()->toISOString()],
        ] as $invalid) {
            $this->postJson(self::ROUTE.'/tokens', $invalid + $values)->assertUnprocessable();
        }
        $this->assertDatabaseCount('agent_credentials', 0);

        $response = $this->withHeader('Host', 'unconfigured.example.test')->getJson(self::ROUTE)->assertJsonPath('status', 200);
        foreach (['codex', 'claude_code', 'dsh'] as $platform) {
            $prompt = $response->json('data.installation.'.$platform);
            $this->assertStringContainsString('https://agent.example.test'.InstallationProfiles::PATH, $prompt);
            $this->assertStringContainsString('ZJMF_AGENT_TOKEN', $prompt);
            $this->assertStringNotContainsString('unconfigured.example.test', $prompt);
        }
        config(['zjmf.agent_origin' => 'http://[::1]:18080/']);
        $this->assertSame('http://[::1]:18080', app(InstallationProfiles::class)->origin());
        config(['zjmf.agent_origin' => 'http://agent.example.test']);
        $this->putJson(self::ROUTE.'/enabled', ['enabled' => true])->assertUnprocessable();
    }

    private function tokenInput(): array
    {
        return ['name' => 'Support assistant', 'admin_id' => 2,
            'ips' => ['127.0.0.1', '127.0.0.1/32', '2001:DB8::/32'],
            'tools' => ['list_tickets'], 'expires_at' => now()->addDay()->toISOString()];
    }
}
