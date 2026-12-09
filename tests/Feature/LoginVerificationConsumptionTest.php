<?php

namespace Tests\Feature;

use app\home\model\ClientsModel;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\LoginVerificationEffects;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LoginVerificationConsumptionTest extends TestCase
{
    private const PASSWORD = 'Synthetic-login-password';
    private const EMAIL = 'synthetic-login@example.invalid';
    private const PHONE = '13800000000';
    private const JWT_KEY = 'synthetic-login-verification-key-32';

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/login_verification_effects.php';
        parent::setUp();
        $this->assertSame('mysql', config('database.default'));
        $this->assertIsolatedTestDatabase();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        config([
            'database.authcode' => 'synthetic-login-auth-code',
            'zjmf.aes.key' => 'synthetic-key-12',
            'zjmf.aes.iv' => 'synthetic-iv-123',
            'jwtkey' => self::JWT_KEY,
            'zjmf.jwt_key' => self::JWT_KEY,
        ]);
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        DB::table('configuration')->insert([
            ['setting' => 'second_verify_home', 'value' => '1'],
            ['setting' => 'second_verify_action_home', 'value' => 'login'],
            ['setting' => 'clientarea_default_themes', 'value' => 'QRuser'],
            ['setting' => 'allow_new_login_template', 'value' => 'QRuser'],
        ]);
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username');
            $table->string('email');
            $table->string('phonenumber');
            $table->string('password');
            $table->integer('status')->default(1);
            $table->integer('second_verify')->default(1);
            $table->integer('lastlogin')->default(0);
            $table->string('lastloginip')->default('');
        });
        DB::table('clients')->insert([
            'id' => 17, 'username' => 'Synthetic login client',
            'email' => self::EMAIL, 'phonenumber' => self::PHONE,
            'password' => cmf_password(self::PASSWORD),
        ]);
        $this->app->instance('request', Request::create('/login', 'POST', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.9',
        ]));
        LoginVerificationEffects::$calls = [];
    }

    public static function loginChannels(): array
    {
        return [
            'email login, email verification' => ['email', 'email'],
            'email login, phone verification' => ['email', 'phone'],
            'phone login, email verification' => ['phone', 'email'],
            'phone login, phone verification' => ['phone', 'phone'],
        ];
    }

    #[DataProvider('loginChannels')]
    public function test_success_consumes_codes_and_rejects_replay(string $login, string $channel): void
    {
        $this->seedCodes($channel);
        $before = time();

        $result = $this->login($login, '246810');

        $this->assertSame(200, $result['status']);
        $this->assertSame(17, session('user.id'));
        $client = DB::table('clients')->find(17);
        $this->assertGreaterThanOrEqual($before, $client->lastlogin);
        $this->assertSame('127.0.0.9', $client->lastloginip);
        $decoded = JWT::decode($result['jwt'], new Key(self::JWT_KEY, 'HS256'));
        $this->assertSame(17, $decoded->userinfo->id);
        $this->assertSame(17, Cache::get('client_user_login_token_'.$result['jwt']));
        $this->assertFalse(Cache::has('login_'.self::EMAIL));
        $this->assertFalse(Cache::has('login_'.self::PHONE));
        $this->assertSame([
            'login_sms_remind', 'active_log_final', 'updateUgp',
        ], array_column(LoginVerificationEffects::$calls, 0));

        session()->forget('user');
        LoginVerificationEffects::$calls = [];
        $replay = $this->login($login, '246810');
        $this->assertSame(400, $replay['status']);
        $this->assertSame('验证码错误', $replay['msg']);
        $this->assertNull(session('user'));
        $this->assertSame($client->lastlogin, DB::table('clients')->find(17)->lastlogin);
        $this->assertSame([], LoginVerificationEffects::$calls);
    }

    #[DataProvider('loginChannels')]
    public function test_wrong_code_preserves_challenge_and_does_not_log_in(string $login, string $channel): void
    {
        $this->seedCodes($channel);

        $result = $this->login($login, '111111');

        $this->assertSame(400, $result['status']);
        $this->assertSame('验证码错误', $result['msg']);
        $this->assertUnchangedChallenges($channel);
        $this->assertSame([], LoginVerificationEffects::$calls);
    }

    #[DataProvider('loginChannels')]
    public function test_wrong_password_preserves_challenge_and_does_not_log_in(string $login, string $channel): void
    {
        $this->seedCodes($channel);

        $result = $this->login($login, '246810', 'Synthetic-wrong-password');

        $this->assertSame(400, $result['status']);
        $this->assertSame('账号或密码错误', $result['msg']);
        $this->assertUnchangedChallenges($channel);
        $this->assertSame([], LoginVerificationEffects::$calls);
        $counts = [];
        foreach (array_keys(Cache::getStore()->all()) as $key) {
            if (str_starts_with($key, 'client-login:') && !preg_match('/:(timer|blocked|lock)$/', $key)) {
                $counts[] = Cache::get($key);
            }
        }
        sort($counts);
        $this->assertSame([1, 1], $counts);
    }

    private function seedCodes(string $channel): void
    {
        tp_cache('login_'.self::EMAIL, $channel === 'email' ? '246810' : '135790', 300);
        tp_cache('login_'.self::PHONE, $channel === 'phone' ? '246810' : '135790', 300);
    }

    private function assertUnchangedChallenges(string $channel): void
    {
        $this->assertSame($channel === 'email' ? '246810' : '135790', Cache::get('login_'.self::EMAIL));
        $this->assertSame($channel === 'phone' ? '246810' : '135790', Cache::get('login_'.self::PHONE));
        $this->assertNull(session('user'));
        $this->assertSame(0, DB::table('clients')->find(17)->lastlogin);
        $this->assertSame('', DB::table('clients')->find(17)->lastloginip);
    }

    private function login(string $login, string $code, string $password = self::PASSWORD): array
    {
        $model = new ClientsModel();
        $user = ['password' => password_encrypt($password), 'code' => $code];
        if ($login === 'email') {
            return $model->emailVerify($user + ['email' => self::EMAIL])->getData(true);
        }
        return $model->mobileVerify($user + ['phonenumber' => self::PHONE])->getData(true);
    }
}
