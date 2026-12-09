<?php

namespace Tests\Feature;

use App\Services\Security\ClientLoginAttempts;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\LoginVerificationEffects;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeClientLoginRateLimitTest extends TestCase
{
    use ProductEditDatabase;

    private const EMAIL = 'home-client@example.test';
    private const PHONE = '13800000007';
    private const PASSWORD = 'Synthetic-home-password';
    private array $deliveries = [];

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        Mockery::mock('overload:app\\common\\logic\\Email')->shouldReceive('sendEmailCode')
            ->andReturnUsing(function ($email, $code): bool {
                $this->deliveries[] = compact('email', 'code');
                return true;
            });
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'user', 'customfields']);
        config(['zjmf.jwt_key' => 'home-client-login-signing', 'database.authcode' => 'home-client-fixture']);
        foreach (['allow_login_email' => '1', 'allow_login_phone' => '1', 'allow_id' => '1',
            'captcha_trigger_mode' => 'off', 'clientarea_default_themes' => 'QRuser', 'allow_new_login_template' => '',
            'cookie_clientarea_nmae' => 'home_client_login_fixture', 'second_verify_home' => '0',
            'second_verify_action_home' => 'login', 'second_verify_action_home_type' => 'email,phone',
            'shd_allow_email_send' => '1', 'allow_login_register' => '0', 'shd_allow_sms_send_global' => '1'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Home fixture', 'email' => self::EMAIL,
            'phonenumber' => self::PHONE, 'phone_code' => '86', 'password' => cmf_password(self::PASSWORD),
            'status' => 1, 'second_verify' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.17']);
        $this->withHeader('User-Agent', 'Mozilla/5.0 isolated authentication test');
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
        LoginVerificationEffects::$calls = [];
    }

    public static function passwordChannels(): array
    {
        return [['email'], ['phone'], ['id']];
    }

    #[DataProvider('passwordChannels')]
    public function test_unknown_disabled_and_wrong_passwords_share_a_bounded_error_contract(string $kind): void
    {
        updateConfiguration('client_login_pair_limit', '2');
        $this->login($kind, 'unknown')->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        $this->login($kind)->assertJsonPath('msg', '账号或密码错误')->assertJsonMissingPath('jwt');
        DB::table('clients')->where('id', 7)->update(['status' => 1]);
        $this->login($kind, password: 'Synthetic-wrong-password')->assertJsonPath('retry_after', 300);
        $this->login($kind)->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
        $this->assertNull(session('user'));
        $this->assertSame(0, DB::table('clients')->where('id', 7)->value('lastlogin'));
        $this->assertSame([], LoginVerificationEffects::$calls);
    }

    #[DataProvider('passwordChannels')]
    public function test_wrong_credentials_count_once_and_success_clears_only_the_pair(string $kind): void
    {
        updateConfiguration('client_login_pair_limit', '3');
        $this->login($kind, password: 'Synthetic-wrong-password')->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([1, 1], $this->counters());
        $this->login($kind)->assertJsonPath('status', 200);
        $this->assertSame([1], $this->counters());
        $this->assertSame(7, session('user.id'));
        $this->assertSame(['login_sms_remind', 'active_log_final', 'updateUgp'], array_column(LoginVerificationEffects::$calls, 0));
    }

    public function test_source_limit_spans_unknown_accounts_and_old_month_long_locks_are_ignored(): void
    {
        Cache::put('cwxt_home_login_198.51.100.17__2_block', 1, 2592000);
        $this->login('email')->assertJsonPath('status', 200);
        session()->forget('user');
        updateConfiguration('client_login_ip_limit', '5');
        foreach (range(1, 4) as $id) {
            $this->login('email', 'unknown'.$id)->assertJsonPath('msg', '账号或密码错误');
        }
        $this->login('email', 'unknown5')->assertJsonPath('retry_after', 300);
        $this->login('email')->assertJsonMissingPath('jwt')->assertJsonPath('retry_after', 300);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.18']);
        $this->login('email')->assertJsonPath('status', 200);
    }

    public function test_mfa_missing_or_wrong_codes_do_not_clear_failed_password_budget_or_consume_challenges(): void
    {
        updateConfiguration('second_verify_home', '1');
        $this->login('email', password: 'Synthetic-wrong-password')->assertJsonPath('msg', '账号或密码错误');
        Cache::put('login_'.self::EMAIL, '246810', 300);
        $this->login('email')->assertJsonPath('msg', '请输入验证码');
        $this->login('email', extra: ['code' => '000000', 'code_type' => 'email'])->assertJsonPath('msg', '验证码错误');
        $this->assertSame([1, 1], $this->counters());
        $this->assertSame('246810', Cache::get('login_'.self::EMAIL));
        $this->assertNull(session('user'));
        $this->assertSame([], LoginVerificationEffects::$calls);
        $this->login('email', extra: ['code' => '246810', 'code_type' => 'email'])->assertJsonPath('status', 200);
        $this->assertSame([1], $this->counters());
        $this->assertFalse(Cache::has('login_'.self::EMAIL));
    }

    public function test_a_wrong_password_with_code_type_cannot_use_mfa_messages_to_skip_counting(): void
    {
        updateConfiguration('client_login_pair_limit', '2');
        Cache::put('login_'.self::EMAIL, '246810', 300);
        $this->login('email', password: 'Synthetic-wrong-password', extra: ['code' => '000000', 'code_type' => 'email'])
            ->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([1, 1], $this->counters());
        $this->login('email', password: 'Synthetic-wrong-password', extra: ['code' => '246810', 'code_type' => 'email'])
            ->assertJsonPath('retry_after', 300);
        $this->assertSame('246810', Cache::get('login_'.self::EMAIL));
        $this->assertNull(session('user'));
    }

    public function test_mfa_password_preflight_and_send_share_the_final_login_budget(): void
    {
        updateConfiguration('client_login_pair_limit', '2');
        $this->getJson('/login/second_verify_page?'.http_build_query(['username' => self::EMAIL, 'password' => 'Synthetic-wrong-password']))
            ->assertJsonPath('msg', '账号或密码错误');
        $this->postJson('/login/second_verify_send', ['username' => self::EMAIL, 'password' => 'Synthetic-wrong-password',
            'type' => 'email', 'action' => 'login'])->assertJsonPath('retry_after', 300);
        $this->login('email')->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
        $this->assertSame([], $this->deliveries);
    }

    public function test_successful_mfa_preflight_and_delivery_do_not_clear_the_existing_failure_budget(): void
    {
        $this->login('email', password: 'Synthetic-wrong-password')->assertJsonPath('msg', '账号或密码错误');
        $this->getJson('/login/second_verify_page?'.http_build_query(['username' => self::EMAIL, 'password' => self::PASSWORD]))
            ->assertJsonPath('status', 200);
        $this->postJson('/login/second_verify_send', ['username' => self::EMAIL, 'password' => self::PASSWORD,
            'type' => 'email', 'action' => 'login'])->assertJsonPath('status', 200);
        $this->assertSame([1, 1], $this->counters());
        $this->assertCount(1, $this->deliveries);
        $this->assertNull(session('user'));
    }

    public function test_invalid_graphic_captcha_runs_before_password_or_selected_mfa_code_validation(): void
    {
        updateConfiguration('captcha_trigger_mode', 'always');
        updateConfiguration('allow_login_email_captcha', '1');
        $this->login('email', 'unknown', extra: ['code' => '000000', 'code_type' => 'email'])
            ->assertJsonPath('msg', '图形验证码有误')->assertJsonPath('require_captcha', true);
        $this->assertSame([], $this->counters());
    }

    public function test_contact_login_keeps_its_owner_and_contact_identity_without_notifying_a_different_client(): void
    {
        DB::table('contacts')->insert(['id' => 19, 'uid' => 7, 'username' => 'Contact fixture',
            'email' => 'contact@example.test', 'password' => cmf_password(self::PASSWORD), 'status' => 1]);
        $response = $this->postJson('/login_pass_email', ['email' => 'contact@example.test',
            'password' => self::PASSWORD, 'password_transport' => 'plain'])->assertJsonPath('status', 200);
        $identity = ClientJwt::decode($response->json('jwt'))->userinfo;
        $this->assertSame(7, $identity->id);
        $this->assertSame(19, $identity->contactid);
        $this->assertGreaterThan(0, DB::table('contacts')->where('id', 19)->value('lastlogin'));
        $notification = LoginVerificationEffects::$calls[0][1][0];
        $this->assertSame(19, $notification['contactid']);
        $this->assertSame(7, $notification['uid']);
        $this->assertArrayNotHasKey('id', $notification);
        $this->assertSame(7, LoginVerificationEffects::$calls[2][1][0]);
    }

    public function test_otp_errors_are_bounded_and_a_success_consumes_the_code(): void
    {
        updateConfiguration('client_login_pair_limit', '3');
        Cache::put('logintel'.self::PHONE, '246810', 300);
        $this->postJson('/mobile_login', ['phone' => self::PHONE, 'phone_code' => '86', 'code' => '000000'])
            ->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([1, 1], $this->counters());
        $this->postJson('/mobile_login', ['phone' => self::PHONE, 'phone_code' => '86', 'code' => '246810'])
            ->assertJsonPath('status', 200);
        $this->assertSame([1], $this->counters());
        $this->assertFalse(Cache::has('logintel'.self::PHONE));
    }

    public function test_malformed_credentials_are_business_errors_without_password_attempt_side_effects(): void
    {
        foreach ([['email' => [], 'password' => self::PASSWORD], ['email' => self::EMAIL, 'password' => []]] as $data) {
            $this->postJson('/login_pass_email', $data)->assertJsonPath('status', 400);
        }
        $this->postJson('/login_pass_phone', ['phone' => self::PHONE, 'phone_code' => [], 'password' => self::PASSWORD])
            ->assertJsonPath('status', 400);
        $this->postJson('/mobile_login', ['phone' => [], 'code' => '246810'])->assertJsonPath('status', 400);
        $this->assertSame([], $this->counters());
        $this->assertNull(session('user'));
    }

    public function test_phone_password_login_does_not_bypass_requested_area_code_matching(): void
    {
        updateConfiguration('allow_login_register', '1');
        $this->postJson('/login_pass_phone', ['phone' => self::PHONE, 'phone_code' => '44',
            'password' => self::PASSWORD, 'password_transport' => 'plain'])->assertJsonPath('msg', '账号或密码错误');
        $this->assertSame([1, 1], $this->counters());
        $this->assertNull(session('user'));
        $this->login('phone')->assertJsonPath('status', 200);
    }

    private function login(string $kind, string $account = '', string $password = self::PASSWORD, array $extra = [])
    {
        $known = ['email' => self::EMAIL, 'phone' => self::PHONE, 'id' => '7'][$kind];
        if ($account === '') {
            $account = $known;
        } elseif (str_starts_with($account, 'unknown')) {
            $account = match ($kind) { 'email' => $account.'@example.test', 'phone' => '13900000000', default => '999' };
        }
        $field = $kind === 'phone' ? 'phone' : 'email';
        return $this->postJson('/login_pass_'.($kind === 'phone' ? 'phone' : 'email'),
            [$field => $account, 'password' => $password, 'password_transport' => 'plain', 'phone_code' => '86'] + $extra);
    }

    private function counters(): array
    {
        $values = [];
        foreach (array_keys(Cache::getStore()->all()) as $key) {
            if (str_starts_with($key, 'client-login:') && !preg_match('/:(timer|blocked|lock)$/', $key)) {
                $values[] = Cache::get($key);
            }
        }
        sort($values);
        return $values;
    }
}
