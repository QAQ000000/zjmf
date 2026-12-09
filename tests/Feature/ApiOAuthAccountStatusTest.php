<?php

namespace Tests\Feature;

use App\Services\Logic\ClientPasswordChange;
use App\Services\Logic\OAuthAccessTokens;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiOAuthAccountStatusTest extends TestCase
{
    use ProductEditDatabase;

    private const COOKIE = 'oauth_account_status_fixture';
    private const EMAIL = 'oauth-client@example.invalid';
    private const PASSWORD = 'Synthetic-OAuth-8!';
    private const REDIRECT = 'https://client.example.invalid/callback?existing=1';
    private const API = '/api/oauth/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables(['configuration', 'clients', 'certifi_person', 'certifi_company', 'user', 'customfields']);
        config(['database.authcode' => 'oauth-status-test', 'zjmf.jwt_key' => 'oauth-status-signing-fixture']);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => self::COOKIE],
            ['setting' => 'allow_login_email', 'value' => '1'],
            ['setting' => 'allow_login_phone', 'value' => '0'],
            ['setting' => 'captcha_trigger_mode', 'value' => 'off'],
            ['setting' => 'oauth_redirect_allowlist', 'value' => self::REDIRECT],
        ]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'OAuth fixture', 'email' => self::EMAIL, 'phonenumber' => '13800000000',
            'password' => cmf_password(self::PASSWORD), 'status' => 1, 'credit' => '12.30',
        ]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);
        parent::tearDown();
    }

    public function test_disabled_account_cannot_start_direct_or_interactive_authorization(): void
    {
        DB::table('clients')->where('id', 7)->update(['status' => 0]);

        $this->postJson(self::API.'accountGetAccessTokenDirect', ['account' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);

        $this->postJson(self::API.'accountGetAccessToken', [
            'email' => self::EMAIL, 'password' => self::PASSWORD, 'redirect_url' => self::REDIRECT,
        ])->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误', 'data' => []]);
    }

    public function test_direct_access_token_keeps_profile_contract_and_checks_live_account(): void
    {
        $token = $this->directToken('13800000000');
        DB::table('clients')->where('id', 7)->update(['username' => 'Updated OAuth fixture', 'credit' => '15.20']);

        $this->getJson(self::API.'getUserInfo?access_token='.$token)
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.id', 7)
            ->assertJsonPath('data.username', 'Updated OAuth fixture')
            ->assertJsonPath('data.user_certifi', 0)->assertJsonPath('data.real_name', '')
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.status');

        DB::table('clients')->where('id', 7)->update(['status' => 2]);
        $this->assertExpiredAccessToken($token);
    }

    public function test_changing_password_expires_direct_access_token(): void
    {
        $token = $this->directToken(self::EMAIL);
        DB::table('clients')->where('id', 7)->update(['password' => cmf_password('Synthetic replacement')]);
        $this->assertExpiredAccessToken($token);
    }

    public function test_direct_authorization_uses_configured_limits_and_ignores_the_retired_ip_lock(): void
    {
        Cache::put('cwxt_home_login_127.0.0.1__2_block', 1, 2592000);
        updateConfiguration('client_login_pair_limit', '2');
        $this->postJson(self::API.'accountGetAccessTokenDirect', ['account' => self::EMAIL, 'password' => 'Invalid fixture password'])
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);
        $this->postJson(self::API.'accountGetAccessTokenDirect', ['account' => self::EMAIL, 'password' => 'Invalid fixture password'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('retry_after', 300);
        $this->postJson(self::API.'accountGetAccessTokenDirect', ['account' => self::EMAIL, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('retry_after', 300);
    }

    public static function sessionInvalidations(): array
    {
        return [
            'disabled' => ['status', 0],
            'changed password' => ['password', 'new-fixture-password'],
        ];
    }

    #[DataProvider('sessionInvalidations')]
    public function test_session_challenge_and_access_token_stop_working_when_account_changes(string $field, mixed $value): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'OAuth fixture'], clientPassword: DB::table('clients')->where('id', 7)->value('password'));
        $_COOKIE[self::COOKIE] = $jwt;
        $challenge = $this->challenge();
        $this->automaticAuthorization($challenge)->assertJsonPath('status', 200)
            ->assertJsonPath('data.redirect_url', self::REDIRECT.'&access_token='.md5($jwt));
        $this->getJson(self::API.'getUserInfo?access_token='.md5($jwt))->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.email', self::EMAIL)->assertJsonMissingPath('data.id');
        DB::table('clients')->where('id', 7)->update([$field => $value]);

        $this->getJson(self::API.'logined')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.user', '')->assertJsonPath('data.authorize_json_web_token', '');
        $this->automaticAuthorization($challenge)->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '自动授权Authorize Json Web Token 已失效！')->assertJsonPath('data', []);
        $this->assertExpiredAccessToken(md5($jwt));
    }

    public function test_interactive_login_uses_new_password_even_in_same_second_as_change(): void
    {
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        $storedPassword = DB::table('clients')->where('id', 7)->value('password');
        $jwt = createJwt(['id' => 7, 'username' => 'OAuth fixture'], clientPassword: $storedPassword);
        $_COOKIE[self::COOKIE] = $jwt;
        $this->challenge();
        $password = 'Synthetic-new-OAuth!';
        $this->assertTrue(ClientPasswordChange::save(['id' => 7, 'password' => $storedPassword], $password));
        $this->getJson(self::API.'logined')->assertOk()->assertJsonPath('data.user', '');

        $response = $this->postJson(self::API.'accountGetAccessToken', [
            'email' => self::EMAIL, 'password' => $password, 'redirect_url' => self::REDIRECT,
        ])->assertOk()->assertJsonPath('status', 200);
        $callback = $response->json('data.redirect_url');
        $this->assertStringStartsWith(self::REDIRECT.'&access_token=', $callback);
        $this->assertNotSame(self::REDIRECT.'&access_token='.md5($jwt), $callback);
    }

    public function test_browser_grants_require_matching_active_session_and_honor_password_change(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'OAuth fixture']);
        $token = app(OAuthAccessTokens::class)->issueForSession($jwt);
        $this->assertSame(md5($jwt), $token);
        $this->assertExpiredAccessToken($token);
        $_COOKIE[self::COOKIE] = $jwt;
        $this->getJson(self::API.'getUserInfo?access_token='.$token)->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.email', self::EMAIL);

        DB::table('clients')->where('id', 7)->update(['password' => cmf_password('Other fixture password')]);
        $this->assertExpiredAccessToken($token);
    }

    public function test_legacy_cookie_grant_cannot_authorize_after_existing_password_revocation(): void
    {
        $jwt = createJwt(['id' => 7, 'username' => 'OAuth fixture']);
        $token = md5($jwt);
        Cache::put('oauth_access_token_'.$token, $token, 3600);
        $_COOKIE[self::COOKIE] = $jwt;
        $this->getJson(self::API.'getUserInfo?access_token='.$token)->assertOk()->assertJsonPath('status', 200);
        ClientPasswordChange::mark(7);
        $this->assertExpiredAccessToken($token);
    }

    private function directToken(string $account): string
    {
        $token = $this->postJson(self::API.'accountGetAccessTokenDirect', ['account' => $account, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('status', 200)->json('data.access_token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $token);

        return $token;
    }

    private function challenge(): string
    {
        $challenge = $this->getJson(self::API.'logined')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.user.email', self::EMAIL)->assertJsonMissingPath('data.user.status')
            ->assertJsonMissingPath('data.user.password')->json('data.authorize_json_web_token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $challenge);

        return $challenge;
    }

    private function automaticAuthorization(string $challenge): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(self::API.'automaticGetAccessToken', [
            'redirect_url' => self::REDIRECT,
            'authorize_json_web_token' => $challenge,
        ])->assertOk();
    }

    private function assertExpiredAccessToken(string $token): void
    {
        $this->getJson(self::API.'getUserInfo?access_token='.$token)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Access Token 已失效！', 'data' => []]);
    }
}
