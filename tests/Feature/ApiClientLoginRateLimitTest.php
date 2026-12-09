<?php

namespace Tests\Feature;

use App\Services\Logic\ClientNotifications;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApiClientLoginRateLimitTest extends TestCase
{
    use ProductEditDatabase;

    private const EMAIL = 'client-login@example.test';
    private const PHONE = '13800000000';
    private const PASSWORD = 'Synthetic-client-password';
    private const IP = '198.51.100.61';
    private object $notices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->createProductEditTables(['configuration', 'clients', 'user', 'activity_log', 'nav_group_user',
            'nav_group', 'certifi_person', 'certifi_company', 'customfields']);
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
        Http::preventStrayRequests();
        config(['zjmf.jwt_key' => 'api-client-login-signing-fixture']);
        $this->withServerVariables(['REMOTE_ADDR' => self::IP]);
        foreach (['allow_login_email' => '1', 'allow_login_phone' => '1', 'allow_id' => '1',
            'captcha_trigger_mode' => 'off', 'cookie_clientarea_nmae' => 'api_client_login_fixture',
            'second_verify_home' => '0', 'second_verify_action_home' => '', 'second_verify_action_home_type' => 'email',
            'client_login_pair_limit' => '2', 'client_login_ip_limit' => '30',
            'client_login_window' => '60', 'client_login_cooldown' => '120'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Client login fixture', 'email' => self::EMAIL,
            'phonenumber' => self::PHONE, 'phone_code' => '86', 'password' => cmf_password(self::PASSWORD),
            'status' => 1, 'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        $this->notices = new class extends ClientNotifications {
            public array $clients = [];
            public function remindLogin($data) { $this->clients[] = $data['id']; }
        };
        $this->app->instance(ClientNotifications::class, $this->notices);
    }

    public static function passwordKinds(): array
    {
        return [['email', self::EMAIL], ['phone', self::PHONE], ['id', '7']];
    }

    #[DataProvider('passwordKinds')]
    public function test_unknown_disabled_and_wrong_password_have_identical_responses_and_no_login_effects(string $kind, string $account): void
    {
        updateConfiguration('client_login_pair_limit', '50');
        $unknown = $kind === 'id' ? '9999' : ($kind === 'phone' ? '13800009999' : 'unknown@example.test');
        $expected = ['status' => 400, 'msg' => 'Incorrect username or password'];
        $this->openApi($kind, $unknown)->assertExactJson($expected);
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        $this->openApi($kind, $account)->assertExactJson($expected);
        DB::table('clients')->where('id', 7)->update(['status' => 1]);
        $this->openApi($kind, $account, 'Invalid fixture password')->assertExactJson($expected);
        $this->assertSame(0, (int) DB::table('clients')->where('id', 7)->value('lastlogin'));
        $this->assertSame([], $this->notices->clients);
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    public function test_openapi_and_direct_authorization_share_the_same_account_failure_budget(): void
    {
        $this->direct('Invalid fixture password')->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);
        $this->openApi('email', self::EMAIL, 'Invalid fixture password')->assertJsonPath('retry_after', 120);
        $this->direct()->assertJsonPath('status', 400)->assertJsonPath('retry_after', 120)->assertJsonMissingPath('data.access_token');
        $this->openApi('email', self::EMAIL)->assertJsonPath('status', 400)->assertJsonPath('retry_after', 120)
            ->assertJsonMissingPath('jwt');
        $this->assertSame(0, (int) DB::table('clients')->where('id', 7)->value('lastlogin'));
    }

    #[DataProvider('passwordKinds')]
    public function test_success_resets_only_the_current_combination_and_preserves_real_login_contracts(string $kind, string $account): void
    {
        $this->openApi($kind, $account, 'Invalid fixture password')->assertJsonMissingPath('retry_after');
        $response = $this->openApi($kind, $account)->assertJsonPath('status', 200);
        $jwt = $response->json('jwt');
        $this->assertSame(7, ClientJwt::decode($jwt)->userinfo->id);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$jwt));
        $this->assertSame([7], $this->notices->clients);
        $this->assertSame(1, DB::table('activity_log')->count());
        $this->assertGreaterThan(0, DB::table('clients')->where('id', 7)->value('lastlogin'));
        $this->openApi($kind, $account, 'Invalid fixture password')->assertJsonMissingPath('retry_after');
        Http::assertNothingSent();
    }

    public function test_source_total_spans_accounts_and_success_does_not_erase_it(): void
    {
        updateConfiguration('client_login_pair_limit', '50');
        updateConfiguration('client_login_ip_limit', '5');
        $this->direct('Invalid fixture password')->assertJsonMissingPath('retry_after');
        $this->direct()->assertJsonPath('status', 200);
        foreach (range(1, 3) as $index) {
            $this->openApi('email', 'unknown'.$index.'@example.test')->assertJsonMissingPath('retry_after');
        }
        $this->openApi('email', 'unknown4@example.test')->assertJsonPath('retry_after', 120);
        $this->openApi('phone', self::PHONE)->assertJsonPath('retry_after', 120);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.62']);
        $this->openApi('email', self::EMAIL)->assertJsonPath('status', 200);
    }

    public function test_a_graphic_challenge_rejection_does_not_consume_the_password_budget(): void
    {
        updateConfiguration('captcha_trigger_mode', 'always');
        updateConfiguration('allow_login_email_captcha', '1');
        foreach (range(1, 3) as $unused) {
            $this->openApi('email', self::EMAIL, 'Invalid fixture password')->assertJsonPath('require_captcha', true);
        }
        updateConfiguration('captcha_trigger_mode', 'off');
        $this->openApi('email', self::EMAIL, 'Invalid fixture password')->assertExactJson([
            'status' => 400, 'msg' => 'Incorrect username or password',
        ]);
    }

    public function test_mfa_challenge_does_not_clear_an_existing_password_failure(): void
    {
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1]);
        updateConfiguration('second_verify_home', '1');
        updateConfiguration('second_verify_action_home', 'login');
        $this->openApi('email', self::EMAIL, 'Invalid fixture password')->assertJsonMissingPath('retry_after');
        $challenge = $this->openApi('email', self::EMAIL)->assertJsonPath('status', 400)->assertJsonMissingPath('jwt');
        $this->assertIsArray($challenge->json('msg.second_verify'));
        $this->assertSame([], $this->notices->clients);
        $this->openApi('email', self::EMAIL, 'Invalid fixture password')->assertJsonPath('retry_after', 120);
    }

    public function test_phone_verification_failures_are_bounded_and_a_valid_code_keeps_its_login_contract(): void
    {
        Cache::put('verification_code_login_phone_code86'.self::PHONE, '246810', 300);
        $this->postJson('/openapi/login', ['phone_code' => ['phone' => self::PHONE, 'code' => '000000']])
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => 'Incorrect username or password']);
        $this->postJson('/openapi/login', ['phone_code' => ['phone' => self::PHONE, 'code' => '246810']])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/openapi/login', ['phone_code' => ['phone' => self::PHONE, 'code' => '000001']])
            ->assertOk()->assertJsonMissingPath('retry_after');
        $this->postJson('/openapi/login', ['phone_code' => ['phone' => self::PHONE, 'code' => '000002']])
            ->assertOk()->assertJsonPath('retry_after', 120);
    }

    public function test_direct_machine_authorization_does_not_require_a_graphic_challenge_and_hides_disabled_status(): void
    {
        updateConfiguration('captcha_trigger_mode', 'always');
        updateConfiguration('allow_login_email_captcha', '1');
        $this->direct()->assertJsonPath('status', 200)->assertJsonMissingPath('require_captcha');
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        $this->direct()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);
        $this->direct()->assertJsonPath('retry_after', 120)->assertJsonMissingPath('data.access_token');
    }

    public function test_legacy_long_locks_are_ignored_and_shared_id_budget_uses_the_canonical_number(): void
    {
        Cache::put('cwxt_home_login_'.self::IP.'__2_block', 1, 2592000);
        $this->openApi('id', '0007', 'Invalid fixture password')->assertJsonMissingPath('retry_after');
        $this->openApi('id', '7', 'Invalid fixture password')->assertJsonPath('retry_after', 120);
        $this->assertSame(1, Cache::get('cwxt_home_login_'.self::IP.'__2_block'));
    }

    private function openApi(string $kind, string $account, string $password = self::PASSWORD)
    {
        return $this->postJson('/openapi/login', [$kind => [$kind => $account, 'password' => $password]])->assertOk();
    }

    private function direct(string $password = self::PASSWORD)
    {
        return $this->postJson('/api/oauth/accountGetAccessTokenDirect', ['account' => self::EMAIL, 'password' => $password])->assertOk();
    }
}
