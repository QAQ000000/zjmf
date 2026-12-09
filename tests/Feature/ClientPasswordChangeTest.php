<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class ClientPasswordChangeTest extends TestCase
{
    use ProductEditDatabase;

    private const OLD_PASSWORD = 'Original-Fixture-Password';
    private const NEW_PASSWORD = 'Replacement-Fixture-Password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['activity_log', 'clients', 'configuration']);
        Schema::create('option', static fn (Blueprint $table) => $table->id());
        DB::table('configuration')->insert([
            ['setting' => 'second_verify_home', 'value' => 1],
            ['setting' => 'second_verify_action_home', 'value' => 'modify_password'],
            ['setting' => 'allow_resource_api', 'value' => 1],
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'password-test-cookie'],
        ]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'owner', 'status' => 1, 'email' => 'owner@example.test',
            'password' => cmf_password(self::OLD_PASSWORD), 'second_verify' => 1,
            'api_open' => 1, 'api_password' => aesPasswordEncode('fixture-api-secret'),
        ]);
    }

    public static function routes(): array
    {
        return ['Home' => ['/modify_password', 'POST'], 'OpenAPI' => ['/openapi/password', 'PUT']];
    }

    #[DataProvider('routes')]
    public function test_existing_password_is_required_regardless_of_the_ui_flag(string $path, string $method): void
    {
        $hash = DB::table('clients')->where('id', 7)->value('password');
        $this->authorize();
        tp_cache('modify_password_owner@example.test', '241672');

        $this->json($method, $path, $this->payload(['flag' => 2, 'code' => '241672']))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($hash, DB::table('clients')->where('id', 7)->value('password'));
        $this->assertFalse(Cache::has('client_user_update_pass_7'));
        $this->assertEquals('241672', tp_cache('modify_password_owner@example.test'));
    }

    #[DataProvider('routes')]
    public function test_contact_and_api_credentials_cannot_change_the_primary_password(string $path, string $method): void
    {
        $hash = DB::table('clients')->where('id', 7)->value('password');
        foreach ([['contactid' => 11], ['is_api' => 1]] as $identity) {
            $this->authorize($identity);
            tp_cache('modify_password_owner@example.test', '241672');

            $this->json($method, $path, $this->payload(['old_password' => self::OLD_PASSWORD, 'code' => '241672']))
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($hash, DB::table('clients')->where('id', 7)->value('password'));
            $this->assertEquals('241672', tp_cache('modify_password_owner@example.test'));
        }
        $this->assertFalse(Cache::has('client_user_update_pass_7'));
        $this->assertSame(0, DB::table('activity_log')->count());
    }

    #[DataProvider('routes')]
    public function test_first_set_and_existing_password_share_the_configured_second_verification(string $path, string $method): void
    {
        $this->authorize();
        $hash = DB::table('clients')->where('id', 7)->value('password');
        $this->json($method, $path, $this->payload(['old_password' => self::OLD_PASSWORD]))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($hash, DB::table('clients')->where('id', 7)->value('password'));

        DB::table('clients')->where('id', 7)->update(['password' => '']);
        $this->json($method, $path, $this->payload())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame('', DB::table('clients')->where('id', 7)->value('password'));

        tp_cache('modify_password_owner@example.test', '241672');
        $this->json($method, $path, $this->payload(['code' => '241672']))
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertTrue(cmf_compare_password(self::NEW_PASSWORD, DB::table('clients')->where('id', 7)->value('password')));
        $this->assertNull(tp_cache('modify_password_owner@example.test'));
        $this->assertTrue(Cache::has('client_user_update_pass_7'));
    }

    public function test_openapi_login_api_token_cannot_set_a_password(): void
    {
        DB::table('clients')->where('id', 7)->update(['password' => '', 'second_verify' => 0]);
        $token = $this->postJson('/openapi/login_api', [
            'account' => 'owner@example.test',
            'password' => 'fixture-api-secret',
        ])->assertOk()->assertJsonPath('status', 200)->json('jwt');

        $this->withHeader('Authorization', 'JWT '.$token)->putJson('/openapi/password', $this->payload())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame('', DB::table('clients')->where('id', 7)->value('password'));
        $this->assertFalse(Cache::has('client_user_update_pass_7'));
    }

    public function test_openapi_password_change_consumes_the_bound_graphic_challenge(): void
    {
        updateConfiguration('is_captcha', '1');
        updateConfiguration('allow_resetpwd_captcha', '1');
        $this->authorize();
        $token = $this->getJson('/openapi/captcha?name=allow_resetpwd_captcha')
            ->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
        $this->assertSame('client:7', Cache::get('code_'.$token)['account']);
        tp_cache('modify_password_owner@example.test', '241672');

        $payload = $this->payload(['old_password' => self::OLD_PASSWORD, 'code' => '241672',
            'idtoken' => $token, 'captcha' => $GLOBALS['code']]);
        $this->putJson('/openapi/password', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertFalse(Cache::has('code_'.$token));
        $this->assertTrue(cmf_compare_password(self::NEW_PASSWORD, DB::table('clients')->where('id', 7)->value('password')));
    }

    public function test_openapi_password_login_can_complete_second_verification_with_its_bound_challenge(): void
    {
        Queue::fake();
        $this->createProductEditTables(['nav_group_user', 'nav_group']);
        foreach ([
            'is_captcha' => '1', 'allow_login_email' => '1', 'allow_login_email_captcha' => '1',
            'second_verify_action_home' => 'login', 'second_verify_action_home_type' => 'email',
        ] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        $token = $this->getJson('/openapi/captcha?name=allow_login_email_captcha')
            ->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
        $payload = ['email' => ['email' => 'owner@example.test', 'password' => self::OLD_PASSWORD,
            'idtoken' => $token, 'captcha' => $GLOBALS['code']]];

        $this->postJson('/openapi/login', $payload)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonStructure(['msg' => ['second_verify']]);
        $this->assertSame('second_verify', Cache::get('code_'.$token)['stage']);
        Cache::put('verification_code_second_emailowner@example.test', '613524', 300);
        $this->postJson('/openapi/second_verify', ['account' => 'owner@example.test', 'code' => '613524'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/openapi/login', $payload)->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/openapi/login', $payload)->assertOk()->assertJsonPath('require_captcha', true);
    }

    public function test_openapi_phone_password_challenge_matches_the_stored_dialing_code(): void
    {
        Queue::fake();
        $this->createProductEditTables(['nav_group_user', 'nav_group']);
        updateConfiguration('is_captcha', '1');
        updateConfiguration('allow_login_phone', '1');
        updateConfiguration('allow_login_phone_captcha', '1');
        DB::table('clients')->where('id', 7)->update(['phonenumber' => '7012345678', 'phone_code' => '44']);
        $url = '/openapi/captcha?' . http_build_query([
            'name' => 'allow_login_phone_captcha', 'account' => '7012345678', 'phone_code' => '+44',
        ]);
        foreach (['86' => 'Incorrect username or password', '' => 'login successful'] as $dialCode => $expected) {
            $token = $this->getJson($url)->assertOk()->assertJsonPath('status', 200)->json('data.idtoken');
            $phone = ['phone' => '7012345678', 'password' => self::OLD_PASSWORD,
                'idtoken' => $token, 'captcha' => $GLOBALS['code']];
            if ($dialCode !== '') {
                $phone['phone_code'] = (string) $dialCode;
            }
            $this->postJson('/openapi/login', ['phone' => $phone])->assertOk()->assertJsonPath('msg', $expected);
        }
    }

    public function test_legacy_token_can_read_but_must_sign_in_again_to_change_a_password(): void
    {
        $jwt = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'owner'],
            'nbf' => time() - 1,
            'exp' => time() + 300,
        ], str_pad((string) (config('zjmf.jwt_key') ?: config('jwtkey')), 32, '0'), 'HS256');
        Cache::put('client_user_login_token_'.$jwt, 7, 300);
        $this->withHeader('Authorization', 'JWT '.$jwt);
        $this->getJson('/openapi/user')->assertOk()->assertJsonPath('data.client.username', 'owner');
        $this->putJson('/openapi/password', $this->payload(['old_password' => self::OLD_PASSWORD]))
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertTrue(cmf_compare_password(self::OLD_PASSWORD, DB::table('clients')->where('id', 7)->value('password')));
        $this->assertFalse(Cache::has('client_user_update_pass_7'));
    }

    private function authorize(array $identity = []): void
    {
        $jwt = createJwt($identity + ['id' => 7, 'username' => 'owner']);
        $this->withHeader('Authorization', 'JWT '.$jwt);
    }

    private function payload(array $values = []): array
    {
        return $values + ['flag' => 1, 'password' => self::NEW_PASSWORD,
            'new_password' => self::NEW_PASSWORD, 're_password' => self::NEW_PASSWORD];
    }
}
