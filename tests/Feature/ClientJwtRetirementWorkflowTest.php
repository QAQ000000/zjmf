<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClientJwtRetirementWorkflowTest extends TestCase
{
    use BotBusinessFixture;

    private const OLD_PUBLIC_KEY = 'op8FhjzGHRUaPsOXLdu24CmD90EJ3l';
    private const CUSTOM_KEY = 'synthetic-custom-jwt-key';
    private const COOKIE = 'bots_business';
    private const EMAIL = 'jwt-retirement@example.test';
    private const PASSWORD = 'Synthetic-JWT-2026!';
    private const REDIRECT = 'https://oauth.example.test/callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->createProductEditTables(['certifi_person', 'certifi_company', 'customfields', 'nav_group', 'nav_group_user']);
        config(['zjmf.jwt_key' => self::OLD_PUBLIC_KEY, 'database.authcode' => 'jwt-retirement-auth']);
        foreach (['allow_login_email' => '1', 'allow_login_phone' => '0', 'captcha_trigger_mode' => 'off',
            'is_captcha' => '0', 'second_verify_home' => '0', 'second_verify_action_home' => '',
            'oauth_redirect_allowlist' => self::REDIRECT] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->where('id', 7)->update(['email' => self::EMAIL, 'password' => cmf_password(self::PASSWORD),
            'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);
        parent::tearDown();
    }

    public function test_retirement_invalidates_registered_sessions_and_oauth_without_clearing_cache(): void
    {
        [$jwt, $directToken, $browserToken, $challenge] = $this->oldGrantFixtures();
        $this->getJson('/openapi/invoices/999/status', ['Authorization' => 'JWT '.$jwt])
            ->assertOk()->assertJsonPath('status', 1002);
        $this->assertExpiredGrant($directToken);
        $_COOKIE[self::COOKIE] = $jwt;
        $this->assertExpiredGrant($browserToken);
        $this->getJson('/api/oauth/logined')->assertOk()->assertJsonPath('data.user', '')
            ->assertJsonPath('data.authorize_json_web_token', '');
        $this->postJson('/api/oauth/automaticGetAccessToken', [
            'redirect_url' => self::REDIRECT, 'authorize_json_web_token' => $challenge,
        ])->assertOk()->assertExactJson(['status' => 400, 'msg' => '自动授权Authorize Json Web Token 已失效！', 'data' => []]);
        $this->assertTrue(Cache::has('client_user_login_token_'.$jwt));
        $this->assertTrue(Cache::has('oauth_access_token_'.$directToken));
        $this->assertTrue(Cache::has('oauth_access_token_'.$browserToken));
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_real_login_and_new_oauth_grants_work_after_retirement(): void
    {
        $appKey = config('app.key');
        $jwt = $this->login();
        $this->assertSame(7, JWT::decode($jwt, new Key(str_pad($appKey, 32, '0'), 'HS256'))->userinfo->id);
        $this->getJson('/openapi/invoices/999/status', ['Authorization' => 'JWT '.$jwt])
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '账单不存在']);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$jwt));

        $direct = $this->postJson('/api/oauth/accountGetAccessTokenDirect', [
            'account' => self::EMAIL, 'password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('status', 200)->json('data.access_token');
        $this->getJson('/api/oauth/getUserInfo?access_token='.$direct)->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.id', 7)->assertJsonPath('data.email', self::EMAIL);

        $_COOKIE[self::COOKIE] = $jwt;
        $challenge = $this->getJson('/api/oauth/logined')->assertOk()->assertJsonPath('data.user.email', self::EMAIL)
            ->json('data.authorize_json_web_token');
        $this->postJson('/api/oauth/automaticGetAccessToken', [
            'redirect_url' => self::REDIRECT, 'authorize_json_web_token' => $challenge,
        ])->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.redirect_url', self::REDIRECT.'?access_token='.md5($jwt));
        $this->getJson('/api/oauth/getUserInfo?access_token='.md5($jwt))->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.email', self::EMAIL);
        $this->assertSame($appKey, config('app.key'));
        Http::assertNothingSent();
    }

    public function test_custom_key_sessions_and_oauth_keep_their_original_effective_key(): void
    {
        config(['zjmf.jwt_key' => self::CUSTOM_KEY]);
        $storedPassword = DB::table('clients')->where('id', 7)->value('password');
        $jwt = $this->sessionFixture(self::CUSTOM_KEY, $storedPassword);
        $direct = str_repeat('c', 32);
        Cache::put('oauth_access_token_'.$direct, ['uid' => 7, 'session_based' => false,
            'password_fingerprint' => $this->fingerprint(self::CUSTOM_KEY, $storedPassword)], 3600);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32))]);

        $this->assertSame(7, ClientJwt::decode($jwt)->userinfo->id);
        $this->getJson('/openapi/invoices/999/status', ['Authorization' => 'JWT '.$jwt])
            ->assertOk()->assertJsonPath('msg', '账单不存在');
        $this->getJson('/api/oauth/getUserInfo?access_token='.$direct)->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.id', 7);
        $_COOKIE[self::COOKIE] = $jwt;
        $this->getJson('/api/oauth/logined')->assertOk()->assertJsonPath('data.user.email', self::EMAIL);
        $newJwt = $this->login();
        $this->assertSame(7, JWT::decode($newJwt, new Key(str_pad(self::CUSTOM_KEY, 32, '0'), 'HS256'))->userinfo->id);
        Http::assertNothingSent();
    }

    private function login(): string
    {
        return $this->postJson('/openapi/login', ['email' => ['email' => self::EMAIL, 'password' => self::PASSWORD]])
            ->assertOk()->assertJsonPath('status', 200)->json('jwt');
    }

    private function oldGrantFixtures(): array
    {
        $storedPassword = DB::table('clients')->where('id', 7)->value('password');
        $jwt = $this->sessionFixture(self::OLD_PUBLIC_KEY, $storedPassword);
        $fingerprint = $this->fingerprint(self::OLD_PUBLIC_KEY, $storedPassword);
        $direct = str_repeat('a', 32);
        $browser = md5($jwt);
        foreach ([$direct => false, $browser => true] as $token => $sessionBased) {
            Cache::put('oauth_access_token_'.$token, ['uid' => 7, 'session_based' => $sessionBased,
                'password_fingerprint' => $fingerprint], 3600);
        }
        $challenge = str_repeat('b', 32);
        Cache::put('oauth_authorize_token_'.hash('sha256', $jwt), [
            'token' => $challenge, 'password_fingerprint' => $fingerprint,
        ], 3600);

        return [$jwt, $direct, $browser, $challenge];
    }

    private function sessionFixture(string $key, string $storedPassword): string
    {
        // Synthetic registered credentials model sessions issued before deploying this fix.
        $jwt = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic owner', 'credential_type' => 'session'],
            'iat' => time(), 'nbf' => time(), 'exp' => time() + 3600, 'ip' => '127.0.0.1',
            'oauth_password_fingerprint' => $this->fingerprint($key, $storedPassword)], str_pad($key, 32, '0'), 'HS256');
        Cache::put('client_user_login_token_'.$jwt, 7, 3600);

        return $jwt;
    }

    private function fingerprint(string $key, string $storedPassword): string
    {
        return hash_hmac('sha256', "oauth-password\0".$storedPassword, str_pad($key, 32, '0'));
    }

    private function assertExpiredGrant(string $token): void
    {
        $this->getJson('/api/oauth/getUserInfo?access_token='.$token)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Access Token 已失效！', 'data' => []]);
    }
}
