<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\LoginController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class LoginSecondVerificationCompatibilityTest extends TestCase
{
    private const EMAIL = 'second-verify@example.invalid';
    private const PHONE = '13800138000';
    private const PASSWORD = 'Synthetic-password-72';
    private array $deliveries = [];
    private array $verifiedAccounts = [];
    private bool $deliverySucceeds = true;

    protected function setUp(): void
    {
        // Install notification replacements before the provider aliases the
        // legacy classes. Every delivery stays inside this isolated process.
        Mockery::mock('overload:app\\common\\logic\\Email')
            ->shouldReceive('sendEmailCode')->andReturnUsing(function ($email, $code): bool {
                $this->deliveries[] = ['type' => 'email', 'account' => $email, 'code' => $code];
                return $this->deliverySucceeds;
            });
        Mockery::mock('overload:app\\common\\logic\\Sms')
            ->shouldReceive('sendSms')->andReturnUsing(function ($template, $phone, $params, $sync, $uid): array {
                $this->deliveries[] = ['type' => 'phone', 'account' => $phone, 'code' => $params['code'], 'uid' => $uid];
                return ['status' => $this->deliverySucceeds ? 200 : 400];
            });
        $clients = Mockery::mock('overload:app\\home\\model\\ClientsModel');
        $clients->shouldReceive('login_get')->andReturn(['status' => 200]);
        foreach (['emailVerify' => 'email', 'mobileVerify' => 'phonenumber'] as $method => $field) {
            // Keep password checking at the model boundary while excluding
            // real login notifications, hooks, and unrelated bookkeeping.
            $clients->shouldReceive($method)->andReturnUsing(function ($input) use ($field): mixed {
                $client = DB::table('clients')->where($field, $input[$field])->first();
                if (!$client || !cmf_compare_password($input['password'], $client->password)) {
                    return jsons(['status' => 400, 'msg' => '账号或密码错误']);
                }
                $this->verifiedAccounts[] = $client->id;
                return jsons(['status' => 200, 'jwt' => 'synthetic-second-verify-token']);
            });
        }
        parent::setUp();
        // Existing auth middleware mirrors attributes as dynamic properties.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        foreach ([
            'second_verify_action_home_type' => 'email,phone',
            'allow_login_email' => '1', 'allow_login_phone' => '1',
            'shd_allow_sms_send' => '1', 'shd_allow_sms_send_global' => '1',
            'allow_login_register' => '0', 'is_captcha' => '0',
            'allow_login_email_captcha' => '0', 'allow_login_phone_captcha' => '0',
            'shd_allow_email_send' => '1', 'cookie_clientarea_nmae' => 'synthetic_second_verify_cookie',
            'second_verify_home' => '1', 'second_verify_action_home' => 'login',
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id');
            $table->string('email');
            $table->string('phonenumber');
            $table->string('phone_code');
            $table->string('password');
            $table->integer('status')->default(1);
            $table->integer('second_verify')->default(1);
        });
        DB::table('clients')->insert([
            'id' => 7, 'email' => self::EMAIL, 'phonenumber' => self::PHONE,
            'phone_code' => '86', 'password' => password_hash(self::PASSWORD, PASSWORD_BCRYPT),
        ]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 Synthetic second verification test');
        $this->withoutExceptionHandling();
    }

    public static function accountAndDeliveryTypes(): array
    {
        return [
            'email login, email code' => ['email', 'email'],
            'email login, phone code' => ['email', 'phone'],
            'phone login, email code' => ['phone', 'email'],
            'phone login, phone code' => ['phone', 'phone'],
        ];
    }

    #[DataProvider('accountAndDeliveryTypes')]
    public function test_real_send_route_persists_the_code_for_the_original_account(string $loginType, string $deliveryType): void
    {
        $this->sendCode($loginType, $deliveryType)->assertOk()->assertJson(['status' => 200]);
        $this->assertCount(1, $this->deliveries);
        $this->assertSame($deliveryType, $this->deliveries[0]['type']);
        $this->assertSame($this->account($deliveryType), $this->deliveries[0]['account']);
        if ($deliveryType === 'phone') {
            $this->assertSame(7, $this->deliveries[0]['uid']);
        }
        $code = $this->deliveries[0]['code'];
        $this->assertSame($code, Cache::get('login_'.$this->account($deliveryType)));
        $this->assertSame(200, $this->checkCode($loginType, $deliveryType, $code)['status']);
    }

    #[DataProvider('accountAndDeliveryTypes')]
    public function test_password_login_route_keeps_the_login_account_separate_from_delivery_channel(string $loginType, string $deliveryType): void
    {
        $this->sendCode($loginType, $deliveryType)->assertJson(['status' => 200]);
        $code = $this->deliveries[0]['code'];
        $this->postJson('/login_pass_'.$loginType, $this->loginInput($loginType, $deliveryType, $code))
            ->assertOk()->assertJson(['status' => 200, 'jwt' => 'synthetic-second-verify-token']);
        $this->assertSame([7], $this->verifiedAccounts);
    }

    #[DataProvider('accountAndDeliveryTypes')]
    public function test_graphic_captcha_survives_second_verification_and_is_consumed_only_by_login(
        string $loginType, string $deliveryType
    ): void {
        $this->enableGraphicCaptcha();
        $purpose = 'allow_login_'.$loginType.'_captcha';
        $graphicCode = $this->generateGraphicCaptcha($purpose);

        $this->getJson('/login/second_verify_page?'.http_build_query([
            'username' => $this->account($loginType), 'password' => self::PASSWORD, 'captcha' => $graphicCode,
        ]))->assertOk()->assertJsonPath('status', 200);
        $this->assertGraphicCaptchaAvailable($graphicCode, $purpose);

        $this->sendCode($loginType, $deliveryType)->assertJsonPath('status', 200);
        $this->assertGraphicCaptchaAvailable($graphicCode, $purpose);
        $input = $this->loginInput($loginType, $deliveryType, $this->deliveries[0]['code']);
        $input['captcha'] = $graphicCode;
        $this->postJson('/login_pass_'.$loginType, $input)
            ->assertOk()->assertJson(['status' => 200, 'jwt' => 'synthetic-second-verify-token']);

        $this->assertSame([7], $this->verifiedAccounts);
        $this->assertFalse(captcha_check($graphicCode, $purpose));
    }

    public function test_wrong_graphic_captcha_does_not_consume_the_correct_challenge(): void
    {
        $this->enableGraphicCaptcha();
        $purpose = 'allow_login_email_captcha';
        $graphicCode = $this->generateGraphicCaptcha($purpose);
        $this->sendCode('email', 'email')->assertJsonPath('status', 200);
        $input = $this->loginInput('email', 'email', $this->deliveries[0]['code']);
        $input['captcha'] = 'WRONG-CODE';

        $this->postJson('/login_pass_email', $input)
            ->assertJson(['status' => 400, 'msg' => '图形验证码有误']);
        $this->assertSame([], $this->verifiedAccounts);
        $this->assertGraphicCaptchaAvailable($graphicCode, $purpose);

        $input['captcha'] = $graphicCode;
        $this->postJson('/login_pass_email', $input)->assertJsonPath('status', 200);
        $this->assertFalse(captcha_check($graphicCode, $purpose));
    }

    public function test_expired_graphic_captcha_rejects_an_unexpired_second_verification_code(): void
    {
        $this->enableGraphicCaptcha(1);
        $graphicCode = $this->generateGraphicCaptcha('allow_login_email_captcha');
        $this->sendCode('email', 'email')->assertJsonPath('status', 200);
        $input = $this->loginInput('email', 'email', $this->deliveries[0]['code']);
        $input['captcha'] = $graphicCode;
        $this->travel(3)->seconds();

        $this->postJson('/login_pass_email', $input)
            ->assertJson(['status' => 400, 'msg' => '图形验证码有误']);

        $this->assertSame([], $this->verifiedAccounts);
        $this->assertTrue(Cache::has('login_'.self::EMAIL));
    }

    public function test_a_graphic_code_for_another_login_purpose_cannot_authorize_email_login(): void
    {
        $this->enableGraphicCaptcha();
        $graphicCode = $this->generateGraphicCaptcha('allow_login_phone_captcha');
        $this->sendCode('email', 'email')->assertJsonPath('status', 200);
        $input = $this->loginInput('email', 'email', $this->deliveries[0]['code']);
        $input['captcha'] = $graphicCode;

        $this->postJson('/login_pass_email', $input)
            ->assertJson(['status' => 400, 'msg' => '图形验证码有误']);

        $this->assertSame([], $this->verifiedAccounts);
        $this->assertGraphicCaptchaAvailable($graphicCode, 'allow_login_phone_captcha');
    }

    public function test_a_graphic_code_from_another_visitor_cannot_authorize_login(): void
    {
        $this->enableGraphicCaptcha();
        $purpose = 'allow_login_email_captcha';
        $graphicCode = $this->generateGraphicCaptcha($purpose);
        $firstVisitor = session()->getId();
        session()->flush();
        $this->withCookie(config('session.cookie'), str_repeat('b', 40));
        $this->sendCode('email', 'email')->assertJsonPath('status', 200);
        $input = $this->loginInput('email', 'email', $this->deliveries[0]['code']);
        $input['captcha'] = $graphicCode;

        $this->postJson('/login_pass_email', $input)
            ->assertJson(['status' => 400, 'msg' => '图形验证码有误']);

        $this->assertSame([], $this->verifiedAccounts);
        session()->setId($firstVisitor);
        $this->assertGraphicCaptchaAvailable($graphicCode, $purpose);
    }

    public static function deliveryTypes(): array
    {
        return [['email'], ['phone']];
    }

    #[DataProvider('deliveryTypes')]
    public function test_code_lasts_five_minutes_and_wrong_input_does_not_remove_it(string $type): void
    {
        $this->sendCode('email', $type)->assertJson(['status' => 200]);
        $code = $this->deliveries[0]['code'];
        $this->assertSame('验证码错误', $this->checkCode('email', $type, 'wrong')['msg']);
        $this->assertSame($code, Cache::get('login_'.$this->account($type)));
        $this->travel(299)->seconds();
        $this->assertSame(200, $this->checkCode('email', $type, $code)['status']);
        $this->travel(2)->seconds();
        $this->assertSame('验证码已过期', $this->checkCode('email', $type, $code)['msg']);
        $this->assertNull(Cache::get('login_'.$this->account($type)));
    }

    #[DataProvider('deliveryTypes')]
    public function test_second_delivery_is_throttled_for_sixty_seconds(string $type): void
    {
        $this->sendCode('email', $type)->assertJson(['status' => 200]);
        $this->sendCode('email', $type)->assertJson(['status' => 400]);
        $this->assertCount(1, $this->deliveries);
        $this->travel(61)->seconds();
        $this->sendCode('email', $type)->assertJson(['status' => 200]);
        $this->assertCount(2, $this->deliveries);
        $this->assertSame($this->deliveries[1]['code'], Cache::get('login_'.$this->account($type)));
    }

    #[DataProvider('deliveryTypes')]
    public function test_failed_delivery_neither_stores_a_code_nor_starts_the_throttle(string $type): void
    {
        $this->deliverySucceeds = false;
        $this->sendCode('email', $type)->assertJson(['status' => 400]);
        $this->assertCount(1, $this->deliveries);
        $this->assertFalse(Cache::has('login_'.$this->account($type)));
        $this->assertFalse(Cache::has('login_'.$this->account($type).'_time'));
        $this->deliverySucceeds = true;
        $this->sendCode('email', $type)->assertJson(['status' => 200]);
    }

    #[DataProvider('deliveryTypes')]
    public function test_wrong_password_does_not_send_or_cache_any_code(string $type): void
    {
        $this->sendCode('email', $type, ['password' => 'wrong-password'])->assertJson(['status' => 400]);
        $this->assertSame([], $this->deliveries);
        $this->assertFalse(Cache::has('login_'.$this->account($type)));
        $this->assertFalse(Cache::has('login_'.$this->account($type).'_time'));
    }

    public function test_a_code_for_the_other_channel_cannot_satisfy_the_selected_channel(): void
    {
        $this->sendCode('email', 'email')->assertJson(['status' => 200]);
        $code = $this->deliveries[0]['code'];
        $this->assertSame('验证码已过期', $this->checkCode('email', 'phone', $code)['msg']);
        $this->assertSame(200, $this->checkCode('email', 'email', $code)['status']);
    }

    public function test_wrong_code_cannot_reach_password_login_success(): void
    {
        $this->sendCode('email', 'email')->assertJson(['status' => 200]);
        $this->postJson('/login_pass_email', $this->loginInput('email', 'email', 'wrong'))
            ->assertJson(['status' => 400, 'msg' => '验证码错误']);
        $this->assertSame([], $this->verifiedAccounts);
    }

    public function test_correct_code_does_not_make_a_wrong_password_valid(): void
    {
        $this->sendCode('email', 'email')->assertJson(['status' => 200]);
        $this->postJson('/login_pass_email', array_replace(
            $this->loginInput('email', 'email', $this->deliveries[0]['code']),
            ['password' => 'wrong-password'],
        ))->assertJson(['status' => 400, 'msg' => '账号或密码错误']);
        $this->assertSame([], $this->verifiedAccounts);
    }

    public static function relatedEmailRoutes(): array
    {
        return [
            'registration email' => ['/register_email_send', 'new-second-verify@example.invalid', 'registeremail'],
            'password reset email' => ['/reset_email_send', self::EMAIL, 'resetemail'],
        ];
    }

    #[DataProvider('relatedEmailRoutes')]
    public function test_related_email_routes_store_their_verification_codes(string $route, string $email, string $prefix): void
    {
        $this->postJson($route, ['email' => $email, 'captcha' => ''])
            ->assertOk()->assertJson(['status' => 200]);
        $this->assertCount(1, $this->deliveries);
        $code = $this->deliveries[0]['code'];
        $this->assertSame($code, Cache::get($prefix.$email));
        $this->travel(599)->seconds();
        $this->assertSame($code, Cache::get($prefix.$email));
        $this->travel(2)->seconds();
        $this->assertFalse(Cache::has($prefix.$email));
    }

    public function test_successful_home_verification_consumes_both_codes_and_rejects_replay(): void
    {
        Cache::put('login_'.self::EMAIL, 123456, 300);
        Cache::put('login_'.self::PHONE, 654321, 300);
        $this->bindAuthenticatedCodeRequest('123456');
        $this->assertSame(['status' => 200], secondVerifyResultHome('login'));
        $this->assertFalse(Cache::has('login_'.self::EMAIL));
        $this->assertFalse(Cache::has('login_'.self::PHONE));
        $this->assertSame(['status' => 400, 'msg' => '验证码错误'], secondVerifyResultHome('login'));
    }

    public function test_wrong_home_verification_code_preserves_the_active_codes(): void
    {
        Cache::put('login_'.self::EMAIL, 123456, 300);
        Cache::put('login_'.self::PHONE, 654321, 300);
        $this->bindAuthenticatedCodeRequest('wrong');
        $this->assertSame(['status' => 400, 'msg' => '验证码错误'], secondVerifyResultHome('login'));
        $this->assertSame(123456, Cache::get('login_'.self::EMAIL));
        $this->assertSame(654321, Cache::get('login_'.self::PHONE));
    }

    private function bindAuthenticatedCodeRequest(string $code): void
    {
        $request = Request::create('/synthetic-verification', 'POST', ['code' => $code]);
        $request->attributes->set('uid', 7);
        $request->uid = 7;
        $this->app->instance('request', $request);
    }

    private function enableGraphicCaptcha(int $expire = 1800): void
    {
        DB::table('configuration')->whereIn('setting', [
            'is_captcha', 'allow_login_email_captcha', 'allow_login_phone_captcha',
        ])->update(['value' => '1']);
        foreach ([
            'captcha_length' => '4', 'captcha_combination' => '2',
            'captcha_configuration' => json_encode([
                'seKey' => 'synthetic-combined-login-captcha', 'expire' => $expire,
                'reset' => true, 'fontttf' => '1.ttf', 'fontSize' => 20,
                'imageW' => 240, 'imageH' => 70, 'useNoise' => false, 'useCurve' => false,
            ], JSON_THROW_ON_ERROR),
        ] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
    }

    private function generateGraphicCaptcha(string $purpose): string
    {
        $response = $this->get('/verify?'.http_build_query(['name' => $purpose]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $response->getContent());
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        return $GLOBALS['code'];
    }

    private function assertGraphicCaptchaAvailable(string $code, string $purpose): void
    {
        $config = json_decode(configuration('captcha_configuration'), true);
        $captcha = new \think\captcha\Captcha(array_replace($config, ['reset' => false]));
        $this->assertTrue($captcha->check($code, $purpose));
    }

    private function account(string $type): string
    {
        return $type === 'email' ? self::EMAIL : self::PHONE;
    }

    private function sendCode(string $loginType, string $deliveryType, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/login/second_verify_send', array_replace([
            'username' => $this->account($loginType), 'password' => self::PASSWORD,
            'type' => $deliveryType, 'action' => 'login',
        ], $overrides));
    }

    private function loginInput(string $loginType, string $deliveryType, mixed $code): array
    {
        return [
            $loginType => $this->account($loginType), 'password' => self::PASSWORD,
            'code_type' => $deliveryType, 'code' => $code, 'phone_code' => '86', 'captcha' => '',
        ];
    }

    private function checkCode(string $loginType, string $deliveryType, mixed $code): array
    {
        return (new LoginController())->checkCode($this->loginInput($loginType, $deliveryType, $code));
    }
}
