<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Process\Process;
use Tests\Fixtures\LoginVerificationEffects;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class EncryptedPasswordLoginCompatibilityTest extends TestCase
{
    private const EMAIL = 'encrypted-login@example.invalid';
    private const PHONE = '13800000000';
    private const JWT_KEY = 'synthetic-encrypted-login-jwt-key';
    private array $deliveries = [];

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        Mockery::mock('overload:app\\common\\logic\\Email')
            ->shouldReceive('sendEmailCode')->andReturnUsing(function ($email, $code): bool {
                $this->deliveries[] = compact('email', 'code');
                return true;
            });
        parent::setUp();
        // The existing auth middleware mirrors trusted attributes as properties.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        config([
            'database.authcode' => 'synthetic-encrypted-login-auth',
            'jwtkey' => self::JWT_KEY,
            'zjmf.jwt_key' => self::JWT_KEY,
        ]);
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        foreach ([
            'second_verify_home' => '1', 'second_verify_action_home' => 'login',
            'second_verify_action_home_type' => 'email',
            'allow_login_email' => '1', 'allow_login_phone' => '1',
            'shd_allow_sms_send' => '1', 'shd_allow_sms_send_global' => '1',
            'shd_allow_email_send' => '1', 'allow_login_register' => '0',
            'cookie_clientarea_nmae' => 'synthetic_encrypted_login_cookie',
            'clientarea_default_themes' => 'default',
            'is_captcha' => '1', 'allow_login_email_captcha' => '1', 'allow_login_phone_captcha' => '1',
            'captcha_length' => '4', 'captcha_combination' => '2',
            'captcha_configuration' => json_encode([
                'seKey' => 'synthetic-encrypted-login-captcha', 'expire' => 1800,
                'reset' => true, 'fontttf' => '1.ttf', 'fontSize' => 20,
                'imageW' => 240, 'imageH' => 70, 'useNoise' => false, 'useCurve' => false,
            ], JSON_THROW_ON_ERROR),
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        Schema::create('clients', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->string('email');
            $table->string('phonenumber');
            $table->string('phone_code')->default('86');
            $table->string('password');
            $table->integer('status')->default(1);
            $table->integer('second_verify')->default(1);
            $table->integer('lastlogin')->default(0);
            $table->string('lastloginip')->default('');
        });
        $this->withHeader('User-Agent', 'Mozilla/5.0 Synthetic encrypted login test');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.9']);
        $this->withoutExceptionHandling();
        LoginVerificationEffects::$calls = [];
    }

    public static function passwordInputs(): array
    {
        $cases = [];
        foreach (['email', 'phone'] as $login) {
            foreach ([
                'short' => 'Short-8!',
                '15 ASCII bytes' => 'Password-123456',
                '16 ASCII bytes' => 'Password-1234567',
                '32 ASCII bytes' => 'Synthetic-password-1234567890123',
                'special characters' => 'Synthetic-<&"\'!pass',
                'UTF-8 over one AES block' => '测试密码-123',
            ] as $label => $password) {
                $cases[$login.' '.$label] = [$login, $password];
            }
        }
        return $cases;
    }

    #[DataProvider('passwordInputs')]
    public function test_browser_ciphertext_passes_precheck_second_verification_and_real_login(
        string $login, string $password
    ): void {
        $this->seedClient($password);
        $captcha = $this->prepareLogin($login, $password);
        $ciphertext = $this->browserCiphertext($password);
        if (strlen($password) >= 16) {
            $this->assertGreaterThan(32, strlen($ciphertext));
        }

        $response = $this->postJson('/login_pass_'.$login, $this->input($login, $ciphertext, $captcha))
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '登录成功');

        $this->assertSame($password, password_decrypt($ciphertext));
        $this->assertSame(17, session('user.id'));
        $client = DB::table('clients')->find(17);
        $this->assertGreaterThan(0, $client->lastlogin);
        $this->assertSame('127.0.0.9', $client->lastloginip);
        $jwt = $response->json('jwt');
        $decoded = JWT::decode($jwt, new Key(self::JWT_KEY, 'HS256'));
        $this->assertSame(17, $decoded->userinfo->id);
        $this->assertSame(17, Cache::get('client_user_login_token_'.$jwt));
        $this->assertFalse(Cache::has('login_'.self::EMAIL));
        $this->assertFalse(captcha_check($captcha, 'allow_login_'.$login.'_captcha'));
        $this->assertSame([
            'hook_one', 'login_sms_remind', 'active_log_final', 'updateUgp', 'hook',
        ], array_column(LoginVerificationEffects::$calls, 0));
        $this->assertSame(sprintf(home_system_lang()['User_home_login'],
            $login === 'email' ? '邮件密码' : '手机密码',
            $login === 'email' ? self::EMAIL : self::PHONE, 17),
            LoginVerificationEffects::$calls[2][1][0]);
    }

    public function test_default_loaded_aes_configuration_matches_the_real_browser_scripts(): void
    {
        // Do not inject a test-only app.aes value: that masked the migration bug.
        $password = 'Synthetic-browser-password';
        $ciphertext = $this->browserCiphertext($password);
        $this->assertSame($password, password_decrypt($ciphertext));
        $this->assertSame($ciphertext, password_encrypt($password));
    }

    public static function loginTypes(): array
    {
        return [['email'], ['phone']];
    }

    #[DataProvider('loginTypes')]
    public function test_correct_second_code_does_not_authorize_a_wrong_encrypted_password(string $login): void
    {
        $this->seedClient('Correct-synthetic-password');
        $captcha = $this->prepareLogin($login, 'Correct-synthetic-password');
        $response = $this->postJson('/login_pass_'.$login,
            $this->input($login, $this->browserCiphertext('Wrong-synthetic-password'), $captcha));

        $response->assertOk()->assertJson(['status' => 400, 'msg' => '账号或密码错误']);
        $this->assertNull(session('user'));
        $this->assertTrue(Cache::has('login_'.self::EMAIL));
        $this->assertSame(0, DB::table('clients')->find(17)->lastlogin);
        $this->assertSame(['hook_one'], array_column(LoginVerificationEffects::$calls, 0));
    }

    #[DataProvider('loginTypes')]
    public function test_transport_field_longer_than_the_legacy_limit_is_rejected(string $login): void
    {
        $this->seedClient('Correct-synthetic-password');
        $captcha = $this->prepareLogin($login, 'Correct-synthetic-password');
        $this->postJson('/login_pass_'.$login, $this->input($login, str_repeat('A', 256), $captcha))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertNull(session('user'));
        $this->assertTrue(Cache::has('login_'.self::EMAIL));
        $this->assertSame([], LoginVerificationEffects::$calls);
        $this->assertSame(0, DB::table('clients')->find(17)->lastlogin);
    }

    private function seedClient(string $password): void
    {
        DB::table('clients')->insert([
            'id' => 17, 'username' => 'Synthetic encrypted login client',
            'email' => self::EMAIL, 'phonenumber' => self::PHONE,
            'password' => cmf_password($password),
        ]);
    }

    private function prepareLogin(string $login, string $password): string
    {
        $purpose = 'allow_login_'.$login.'_captcha';
        $this->get('/verify?'.http_build_query(['name' => $purpose]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $captcha = $GLOBALS['code'];
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        $account = $login === 'email' ? self::EMAIL : self::PHONE;
        $this->getJson('/login/second_verify_page?'.http_build_query([
            'username' => $account, 'password' => $password, 'captcha' => $captcha,
        ]))->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/login/second_verify_send', [
            'username' => $account, 'password' => $password, 'type' => 'email', 'action' => 'login',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertCount(1, $this->deliveries);
        $this->assertSame(self::EMAIL, $this->deliveries[0]['email']);
        $this->assertSame($this->deliveries[0]['code'], Cache::get('login_'.self::EMAIL));
        return $captcha;
    }

    private function browserCiphertext(string $password): string
    {
        $process = new Process(['node', base_path('tests/Fixtures/login_browser_ciphertext.cjs'), $password]);
        $process->mustRun();
        return $process->getOutput();
    }

    private function input(string $login, string $ciphertext, string $captcha): array
    {
        return [
            $login => $login === 'email' ? self::EMAIL : self::PHONE,
            'password' => $ciphertext, 'phone_code' => '86', 'captcha' => $captcha,
            'code_type' => 'email', 'code' => $this->deliveries[0]['code'],
        ];
    }
}
