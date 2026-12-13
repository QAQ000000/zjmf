<?php

namespace Tests\Feature;

use App\Services\Security\AdminLoginCompletion;
use App\Services\Security\AdminOAuth;
use App\Services\Security\AdminOAuthSchema;
use App\Services\Security\LoginCodeDelivery;
use App\Services\Security\LoginPlugins;
use App\Support\PasswordHashes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminOAuthTest extends TestCase
{
    use ProductEditDatabase;

    private const PASSWORD = 'Synthetic-admin-oauth-2026';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'role', 'role_user', 'plugin', 'option']);
        AdminOAuthSchema::ensure();
        AdminOAuthSchema::verify();
        updateConfiguration('domain', 'https://site.example.invalid');
        updateConfiguration('second_verify_admin', '0');
        DB::table('user')->insert(['id' => 1, 'user_login' => 'admin', 'user_email' => 'admin@example.invalid',
            'user_type' => 1, 'user_status' => 1, 'user_pass' => PasswordHashes::make(self::PASSWORD)]);
        DB::table('plugin')->insert(['module' => 'oauth', 'name' => 'qq', 'title' => 'QQ', 'status' => 1,
            'config' => $this->configuration()]);
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.qq.com/oauth2.0/token*' => Http::response(['access_token' => 'synthetic-access-token']),
            'https://graph.qq.com/oauth2.0/me*' => Http::response(['client_id' => 'app-one', 'openid' => 'synthetic-openid',
                'email' => 'admin@example.invalid']),
        ]);
    }

    public function test_binding_requires_password_and_is_scoped_to_the_authenticated_admin(): void
    {
        $this->postJson('/admin/me/oauth/qq', ['admin_id' => 1, 'password' => self::PASSWORD])->assertJsonPath('status', 405);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/me/oauth/qq', ['password' => 'wrong'])
            ->assertJsonPath('status', 400);
        $state = $this->startBinding(['admin_id' => 900]);
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_status=bound#/edit-person');
        $this->assertDatabaseHas('admin_oauth_bindings', ['admin_id' => 1, 'provider' => 'qq',
            'subject_hash' => hash('sha256', 'synthetic-openid')]);
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_status=error#/edit-person');
        Http::assertSentCount(2);
        $this->getJson('/admin/me/oauth')->assertJsonPath('data.0.bound', true);
        $this->deleteJson('/admin/me/oauth/qq', ['password' => self::PASSWORD])->assertJsonPath('status', 200);
        $this->assertDatabaseCount('admin_oauth_bindings', 0);
    }

    public function test_login_requires_a_binding_and_consumes_its_result_once(): void
    {
        $this->getJson('/admin/auth/methods')->assertJsonPath('data.oauth.0.provider', 'qq');
        $this->providerCallback($this->startLogin())->assertRedirect('/admin/?oauth_error=1#/login');
        $this->assertFalse(session()->has('ADMIN_ID'));
        $this->seedBinding();
        $this->expectSuccessfulCompletion();
        $state = $this->startLogin();
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_result=1#/login');
        $this->resumeBrowser();
        $this->getJson('/admin/auth/oauth-result')->assertJsonPath('data.user.id', 1);
        $this->getJson('/admin/auth/oauth-result')->assertJsonPath('status', 400);
    }

    public function test_legacy_callback_and_wrong_provider_cannot_consume_admin_credentials(): void
    {
        $state = $this->startLogin();
        $this->providerCallback('unrelated-client-state')->assertRedirect('https://site.example.invalid');
        $this->providerCallback($state, 'weixin')->assertRedirect('/admin/?oauth_error=1#/login');
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_error=1#/login');
        Http::assertNothingSent();
    }

    public function test_session_rotation_and_application_changes_invalidate_started_flows(): void
    {
        $state = $this->startLogin();
        session()->regenerate();
        $this->resumeBrowser();
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_error=1#/login');
        $this->seedBinding();
        $state = $this->startLogin();
        DB::table('plugin')->where('name', 'qq')->update(['config' => $this->configuration('replacement-app')]);
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_error=1#/login');
        Http::assertNothingSent();
        Http::fake(['https://graph.qq.com/oauth2.0/me*' => Http::response([
            'client_id' => 'replacement-app', 'openid' => 'synthetic-openid',
        ])]);
        $this->providerCallback($this->startLogin())->assertRedirect('/admin/?oauth_error=1#/login');
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public function test_second_verification_is_required_and_unbinding_revokes_pending_login(): void
    {
        $this->seedBinding();
        updateConfiguration('second_verify_admin', '1');
        updateConfiguration('second_verify_action_admin', 'login');
        $completion = \Mockery::mock(new AdminLoginCompletion());
        $completion->shouldNotReceive('complete');
        $this->app->instance(AdminLoginCompletion::class, $completion);
        $this->providerCallback($this->startLogin())->assertRedirect('/admin/?oauth_result=1#/login');
        $this->resumeBrowser();
        $pending = $this->getJson('/admin/auth/oauth-result')->assertJsonPath('data.second_required', true)
            ->assertJsonPath('data.channels', ['email'])->json('data.pending');
        $this->assertFalse(session()->has('ADMIN_ID'));
        DB::table('admin_oauth_bindings')->delete();
        $this->postJson('/admin/auth/second-send', ['pending' => $pending, 'channel' => 'email'])->assertJsonPath('status', 400);
    }

    public function test_valid_second_verification_completes_the_oauth_login(): void
    {
        $this->seedBinding();
        updateConfiguration('second_verify_admin', '1');
        updateConfiguration('second_verify_action_admin', 'login');
        $this->providerCallback($this->startLogin())->assertRedirect('/admin/?oauth_result=1#/login');
        $this->resumeBrowser();
        $pending = $this->getJson('/admin/auth/oauth-result')->assertJsonPath('data.second_required', true)->json('data.pending');
        $code = '';
        $this->mock(LoginCodeDelivery::class)->shouldReceive('send')->once()->andReturnUsing(
            function ($scope, $account, $channel, $sent) use (&$code): bool {
                $code = $sent;

                return true;
            },
        );
        $challenge = $this->postJson('/admin/auth/second-send', ['pending' => $pending, 'channel' => 'email'])
            ->assertJsonPath('status', 200)->json('data.challenge');
        $this->expectSuccessfulCompletion();
        $this->postJson('/admin/auth/second-verify', ['pending' => $pending, 'challenge' => $challenge, 'code' => $code])
            ->assertJsonPath('data.user.id', 1);
    }

    public function test_an_existing_binding_cannot_move_to_a_different_admin(): void
    {
        $this->seedBinding();
        DB::table('user')->insert(['id' => 2, 'user_login' => 'other', 'user_type' => 1, 'user_status' => 1,
            'user_pass' => PasswordHashes::make(self::PASSWORD)]);
        DB::table('role')->insert(['id' => 2, 'status' => 1]);
        DB::table('role_user')->insert(['role_id' => 2, 'user_id' => 2]);
        $url = $this->withSession(['ADMIN_ID' => 2])->postJson('/admin/me/oauth/qq', ['password' => self::PASSWORD])
            ->assertJsonPath('status', 200)->json('data.url');
        $state = $this->readState($url);
        session()->put('ADMIN_ID', 1);
        session()->save();
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_status=error#/edit-person');
        Http::assertNothingSent();
        session()->put('ADMIN_ID', 2);
        session()->save();
        $url = $this->postJson('/admin/me/oauth/qq', ['password' => self::PASSWORD])
            ->assertJsonPath('status', 200)->json('data.url');
        $this->providerCallback($this->readState($url))->assertRedirect('/admin/?oauth_status=error#/edit-person');
        $this->assertDatabaseCount('admin_oauth_bindings', 1);
        $this->assertDatabaseHas('admin_oauth_bindings', ['admin_id' => 1]);
    }

    public function test_disabled_provider_and_disabled_admin_cannot_sign_in(): void
    {
        $this->seedBinding();
        $state = $this->startLogin();
        DB::table('plugin')->where('name', 'qq')->update(['status' => 0]);
        $this->getJson('/admin/auth/methods')->assertJsonPath('data.oauth', []);
        $this->providerCallback($state)->assertRedirect('/admin/?oauth_error=1#/login');
        Http::assertNothingSent();
        DB::table('plugin')->where('name', 'qq')->update(['status' => 1]);
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->providerCallback($this->startLogin())->assertRedirect('/admin/?oauth_error=1#/login');
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    private function expectSuccessfulCompletion(): void
    {
        $completion = \Mockery::mock(new AdminLoginCompletion());
        $completion->shouldReceive('complete')->once()->withArgs(fn (array $account) => (int) $account['id'] === 1)
            ->andReturn(['status' => 200, 'data' => ['user' => ['id' => 1]]]);
        $this->app->instance(AdminLoginCompletion::class, $completion);
    }

    private function startBinding(array $extra = []): string
    {
        $url = $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/me/oauth/qq', $extra + ['password' => self::PASSWORD])
            ->assertJsonPath('status', 200)->json('data.url');

        return $this->readState($url);
    }

    private function startLogin(): string
    {
        return $this->readState($this->get('/admin/auth/oauth/qq')->assertRedirect()->headers->get('Location'));
    }

    private function readState(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('https://site.example.invalid/oauth/callback/qq', $query['redirect_uri']);
        $this->assertStringStartsWith(AdminOAuth::STATE_PREFIX, $query['state']);
        $this->resumeBrowser();

        return $query['state'];
    }

    private function resumeBrowser(): void
    {
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    }

    private function providerCallback(string $state, string $provider = 'qq')
    {
        return $this->get('/oauth/callback/'.$provider.'?'.http_build_query(['state' => $state, 'code' => 'synthetic-code']));
    }

    private function seedBinding(): void
    {
        DB::table('admin_oauth_bindings')->insert(['admin_id' => 1, 'provider' => 'qq', 'application_hash' => hash('sha256', 'app-one'),
            'subject_hash' => hash('sha256', 'synthetic-openid')]);
    }

    private function configuration(string $application = 'app-one'): string
    {
        return json_encode(['client_id' => $application, 'client_secret' => 'synthetic-secret', LoginPlugins::ADMIN_ENABLED => 1], JSON_THROW_ON_ERROR);
    }
}
