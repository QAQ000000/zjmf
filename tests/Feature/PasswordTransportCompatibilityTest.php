<?php

namespace Tests\Feature;

use App\Support\PasswordTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PasswordTransportCompatibilityTest extends TestCase
{
    use BotBusinessFixture;

    private const CURRENT = ['BibrIyAiQ8kd1EsK', 'cd4b8b5f1c4305f1'];
    private const OLD = ['idcsmart.finance', '9311019310287172'];
    private const CUSTOM = ['custom-aes-key-16', 'custom-aes-iv-16'];
    private const PASSWORD = 'Review-password-600';

    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        $this->businessFixture();
        $this->createProductEditTables(['customfields', 'certifi_person', 'certifi_company', 'nav_group', 'nav_group_user']);
        foreach (['clientarea_default_themes' => 'QRuser', 'allow_new_login_template' => 'QRuser',
            'allow_login_email' => '1', 'allow_login_phone' => '1', 'allow_id' => '1',
            'marketing_emails_opt_in' => '0', 'allow_register_email' => '1', 'allow_register_phone' => '1', 'allow_email_register_code' => '1',
            'captcha_trigger_mode' => 'off', 'is_captcha' => '0', 'second_verify_home' => '0',
            'second_verify_action_home' => '', 'allow_login_register' => '0'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        config(['database.authcode' => 'transport-test-auth']);
        DB::table('currencies')->where('id', 1)->update(['default' => 1]);
        DB::table('clients')->where('id', 7)->update(['email' => 'transport@example.test',
            'phonenumber' => '13800000000', 'password' => $this->legacyHash(), 'email_remind' => 0,
            'is_login_sms_reminder' => 0]);
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public static function cachedLogins(): array
    {
        $cases = [];
        foreach (['email', 'phone', 'id'] as $login) {
            foreach (['new-script-old-config', 'old-script-new-config', 'configured-custom'] as $pair) {
                $cases[$login.' '.$pair] = [$login, $pair];
            }
        }
        return $cases;
    }

    #[DataProvider('cachedLogins')]
    public function test_unversioned_cached_forms_match_the_account_hash(string $login, string $scenario): void
    {
        [$configured, $browser] = match ($scenario) {
            'new-script-old-config' => [self::OLD, self::CURRENT],
            'old-script-new-config' => [self::CURRENT, self::OLD],
            'configured-custom' => [self::CUSTOM, self::CUSTOM],
        };
        config(['zjmf.aes.key' => $configured[0], 'zjmf.aes.iv' => $configured[1]]);
        $this->login($login, $this->cipher(self::PASSWORD, $browser))->assertJsonPath('status', 200);
        $stored = DB::table('clients')->where('id', 7)->value('password');
        $this->assertTrue(password_verify(self::PASSWORD, $stored));
        $this->assertSame('bcrypt', password_get_info($stored)['algoName']);
        $this->assertSame(7, session('user.id'));
        $this->assertNull(Cache::get('cwxt_home_login_127.0.0.1__1'));
    }

    public function test_valid_padding_from_the_wrong_key_does_not_stop_login_fallback(): void
    {
        $cipher = $this->cipher(self::PASSWORD, self::CURRENT);
        $garbage = openssl_decrypt(base64_decode($cipher), 'AES-128-CBC', self::OLD[0], OPENSSL_RAW_DATA, self::OLD[1]);
        $this->assertNotFalse($garbage);
        $this->assertNotSame(self::PASSWORD, $garbage);
        config(['zjmf.aes.key' => self::OLD[0], 'zjmf.aes.iv' => self::OLD[1]]);
        $this->assertSame(self::PASSWORD, PasswordTransport::forLogin($cipher, $this->legacyHash()));
    }

    public function test_explicit_plain_transport_is_consistent_for_legacy_helpers_and_login(): void
    {
        request()->merge(['password_transport' => PasswordTransport::PLAIN]);
        $this->assertSame(self::PASSWORD, password_decrypt(self::PASSWORD));
        $this->login('email', self::PASSWORD, PasswordTransport::PLAIN)->assertJsonPath('status', 200);
    }

    public function test_explicit_version_ignores_site_pair_and_unknown_version_fails_once(): void
    {
        config(['zjmf.aes.key' => self::OLD[0], 'zjmf.aes.iv' => self::OLD[1]]);
        $this->login('email', $this->cipher(self::PASSWORD, self::CURRENT), 'unknown')
            ->assertJsonPath('status', 400);
        $this->assertSame([1, 1], $this->clientLoginCounters());
        $this->assertSame($this->legacyHash(), DB::table('clients')->where('id', 7)->value('password'));
        $this->login('email', $this->cipher(self::PASSWORD, self::CURRENT), PasswordTransport::VERSION)
            ->assertJsonPath('status', 200);
    }

    public function test_wrong_cached_password_is_one_failure_and_keeps_the_stored_hash(): void
    {
        $this->login('email', $this->cipher('wrong-password', self::OLD))->assertJsonPath('status', 400);
        $this->assertSame([1, 1], $this->clientLoginCounters());
        $this->assertSame($this->legacyHash(), DB::table('clients')->where('id', 7)->value('password'));
        $this->assertNull(session('user'));
    }

    public function test_fallback_does_not_upgrade_password_before_second_verification(): void
    {
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1]);
        updateConfiguration('second_verify_home', '1');
        updateConfiguration('second_verify_action_home', 'login');
        $cipher = $this->cipher(self::PASSWORD, self::OLD);
        $this->login('email', $cipher)->assertJsonPath('status', 400);
        $this->assertSame($this->legacyHash(), DB::table('clients')->where('id', 7)->value('password'));
        $this->assertNull(session('user'));
        Cache::put('login_transport@example.test', '123456', 300);
        $this->postJson('/login_pass_email', ['email' => 'transport@example.test', 'password' => $cipher,
            'code' => '123456', 'code_type' => 'email'])->assertJsonPath('status', 200);
        $this->assertTrue(password_verify(self::PASSWORD, DB::table('clients')->where('id', 7)->value('password')));
    }

    public function test_unversioned_registration_cannot_create_an_empty_or_guessed_password(): void
    {
        Cache::put('registeremailnew@example.test', '123456', 300);
        $cipher = $this->cipher('Short8!', self::OLD);
        $this->assertSame(24, strlen($cipher));
        foreach (['QRuser', '', 'child-theme-example'] as $mode) {
            updateConfiguration('allow_new_login_template', $mode === 'QRuser' ? 'QRuser' : '');
            updateConfiguration('clientarea_default_themes', $mode === 'child-theme-example' ? $mode : 'QRuser');
            $this->postJson('/register_email', ['email' => 'new@example.test', 'password' => $cipher,
                'checkPassword' => $cipher, 'code' => '123456'])->assertJsonPath('status', 400)
                ->assertJsonPath('msg', '请刷新页面后重新注册');
            $this->assertFalse(DB::table('clients')->where('email', 'new@example.test')->exists());
        }
    }

    public function test_registration_uses_decoded_length_and_rejects_unknown_version(): void
    {
        $password = str_repeat('a', 32);
        $cipher = $this->cipher($password, self::CURRENT);
        $this->assertGreaterThan(32, strlen($cipher));
        $this->assertSame($password, PasswordTransport::forRegistration($cipher, PasswordTransport::VERSION));
        foreach ([['bad', PasswordTransport::VERSION], [$this->cipher(str_repeat('a', 33), self::CURRENT),
            PasswordTransport::VERSION], [$cipher, 'unknown']] as [$input, $version]) {
            try {
                PasswordTransport::forRegistration($input, $version);
                $this->fail('Invalid registration transport was accepted');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('password', $exception->errors());
            }
        }
    }

    public function test_versioned_registration_stores_the_decoded_password(): void
    {
        config(['zjmf.aes.key' => self::OLD[0], 'zjmf.aes.iv' => self::OLD[1]]);
        Cache::put('registeremailnew@example.test', '123456', 300);
        $password = str_repeat('a', 32);
        $cipher = $this->cipher($password, self::CURRENT);
        $this->postJson('/register_email', ['email' => 'new@example.test', 'password' => $cipher,
            'checkPassword' => $cipher, 'code' => '123456', 'password_transport' => PasswordTransport::VERSION])
            ->assertOk()->assertJsonPath('status', 200);
        $stored = DB::table('clients')->where('email', 'new@example.test')->value('password');
        $this->assertTrue(password_verify($password, $stored));
        $this->assertFalse(password_verify($cipher, $stored));
        Cache::put('registeremailplain@example.test', '654321', 300);
        $this->postJson('/register_email', ['email' => 'plain@example.test', 'password' => $password,
            'checkPassword' => $password, 'code' => '654321', 'password_transport' => PasswordTransport::PLAIN])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertTrue(password_verify($password, DB::table('clients')->where('email', 'plain@example.test')->value('password')));
    }

    private function clientLoginCounters(): array
    {
        $counts = [];
        foreach (array_keys(Cache::getStore()->all()) as $key) {
            if (str_starts_with($key, 'client-login:') && !preg_match('/:(timer|blocked|lock)$/', $key)) {
                $counts[] = Cache::get($key);
            }
        }
        sort($counts);
        return $counts;
    }

    private function login(string $type, string $cipher, ?string $version = null)
    {
        $payload = match ($type) {
            'email' => ['email' => 'transport@example.test'],
            'id' => ['email' => '7'],
            'phone' => ['phone' => '13800000000', 'phone_code' => '86'],
        };
        if ($version !== null) {
            $payload['password_transport'] = $version;
        }
        return $this->postJson($type === 'phone' ? '/login_pass_phone' : '/login_pass_email',
            $payload + ['password' => $cipher]);
    }

    private function legacyHash(): string
    {
        return '###'.md5(md5('transport-test-auth'.self::PASSWORD));
    }

    private function cipher(string $password, array $pair): string
    {
        return base64_encode(openssl_encrypt($password, 'AES-128-CBC', $pair[0], OPENSSL_RAW_DATA, $pair[1]));
    }
}
