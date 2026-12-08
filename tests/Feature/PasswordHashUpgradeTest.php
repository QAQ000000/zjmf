<?php

namespace Tests\Feature;

use App\Support\ClientJwt;
use App\Support\PasswordHashes;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotBusinessFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PasswordHashUpgradeTest extends TestCase
{
    use BotBusinessFixture;

    private const PASSWORD = 'Synthetic-Hash-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->businessFixture();
        $this->createProductEditTables(['blacklist', 'user_token', 'user_tastes', 'nav_group', 'nav_group_user',
            'certifi_person', 'certifi_company', 'customfields']);
        config(['database.authcode' => 'synthetic-hash-salt']);
        foreach (['captcha_trigger_mode' => 'off', 'is_captcha' => '0', 'allow_login_admin_captcha' => '0',
            'second_verify_admin' => '0', 'second_verify_action_admin' => '', 'second_verify_home' => '0',
            'second_verify_action_home_type' => 'email',
            'allow_login_email' => '1', 'allow_login_phone' => '1', 'allow_id' => '1'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('user')->where('id', 1)->update(['user_login' => 'hashadmin', 'user_pass' => $this->legacy(),
            'user_email' => 'admin@example.test', 'language' => 'CN', 'last_login_time' => time()]);
        DB::table('clients')->where('id', 7)->update(['password' => $this->legacy(),
            'email' => 'owner@example.test', 'phonenumber' => '13800000000', 'phone_code' => '86']);
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
    }

    public function test_helpers_generate_salted_bcrypt_and_verify_both_formats(): void
    {
        $first = cmf_password(self::PASSWORD);
        $this->assertSame('bcrypt', password_get_info($first)['algoName']);
        $this->assertNotSame($first, cmf_password(self::PASSWORD));
        foreach ([$first, $this->legacy()] as $stored) {
            $this->assertTrue(cmf_compare_password(self::PASSWORD, $stored));
            $this->assertFalse(cmf_compare_password('incorrect', $stored));
        }
        $this->assertFalse(cmf_compare_password(self::PASSWORD, md5(self::PASSWORD)));
        $this->assertFalse(PasswordHashes::verify('240610708', '0e830400451993494058024219903391', api: true));
    }

    public function test_admin_upgrades_only_after_second_verification_and_stays_stable(): void
    {
        updateConfiguration('second_verify_admin', '1');
        updateConfiguration('second_verify_action_admin', 'login');
        $payload = ['username' => 'hashadmin', 'password' => self::PASSWORD];
        $this->postJson('/admin/login', $payload)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($this->legacy(), DB::table('user')->where('id', 1)->value('user_pass'));
        Cache::put('login_admin_admin@example.test', '123456', 300);
        $this->postJson('/admin/login', $payload + ['code' => '123456'])->assertOk()->assertJsonPath('status', 200);
        $stored = DB::table('user')->where('id', 1)->value('user_pass');
        $this->assertSame('bcrypt', password_get_info($stored)['algoName']);
        $this->assertTrue(password_verify(self::PASSWORD, $stored));
        Cache::put('login_admin_admin@example.test', '654321', 300);
        $this->postJson('/admin/login', $payload + ['code' => '654321'])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($stored, DB::table('user')->where('id', 1)->value('user_pass'));
        Http::assertNothingSent();
    }

    public function test_disabled_admin_and_wrong_password_do_not_upgrade(): void
    {
        $this->postJson('/admin/login', ['username' => 'hashadmin', 'password' => 'incorrect'])
            ->assertOk()->assertJsonPath('status', 400);
        DB::table('user')->where('id', 1)->update(['user_status' => 0]);
        $this->postJson('/admin/login', ['username' => 'hashadmin', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($this->legacy(), DB::table('user')->where('id', 1)->value('user_pass'));
    }

    public function test_admin_created_api_credentials_use_bcrypt_and_authenticate(): void
    {
        $this->createProductEditTables(['api']);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/api', [
            'username' => 'manual-api', 'password' => self::PASSWORD, 'ip' => '127.0.0.1',
        ])->assertOk()->assertJsonPath('status', 200);
        $stored = DB::table('api')->where('username', 'manual-api')->value('password');
        $this->assertSame('bcrypt', password_get_info($stored)['algoName']);
        $this->postJson('/api/host_server', ['id' => 0], [
            'Authorization' => 'Basic '.base64_encode('manual-api:'.self::PASSWORD),
        ])->assertOk()->assertJsonPath('msg', lang('ID_ERROR'));
        $this->assertSame($stored, DB::table('api')->where('username', 'manual-api')->value('password'));
    }

    public static function clientLogins(): array
    {
        return [
            'home email' => ['/login_pass_email', ['email' => 'owner@example.test']],
            'home ID' => ['/login_pass_email', ['email' => '7']],
            'home phone' => ['/login_pass_phone', ['phone' => '13800000000', 'phone_code' => '86']],
            'openapi email' => ['/openapi/login', ['email' => ['email' => 'owner@example.test']]],
            'openapi ID' => ['/openapi/login', ['id' => ['id' => 7]]],
            'openapi phone' => ['/openapi/login', ['phone' => ['phone' => '13800000000', 'phone_code' => '86']]],
            'oauth direct' => ['/api/oauth/accountGetAccessTokenDirect', ['account' => 'owner@example.test']],
        ];
    }

    #[DataProvider('clientLogins')]
    public function test_clients_keep_working_credentials_after_transparent_upgrade(string $path, array $payload): void
    {
        if ($path === '/openapi/login') {
            $key = array_key_first($payload);
            $payload[$key]['password'] = self::PASSWORD;
        } else {
            $payload['password'] = self::PASSWORD;
        }
        $response = $this->postJson($path, $payload)->assertOk()->assertJsonPath('status', 200);
        $stored = DB::table('clients')->where('id', 7)->value('password');
        $this->assertSame('bcrypt', password_get_info($stored)['algoName']);
        $this->assertTrue(password_verify(self::PASSWORD, $stored));
        if ($path === '/api/oauth/accountGetAccessTokenDirect') {
            $this->getJson('/api/oauth/getUserInfo?access_token='.$response->json('data.access_token'))
                ->assertOk()->assertJsonPath('status', 200);
        } else {
            $jwt = ClientJwt::decode($response->json('jwt'));
            $this->assertSame(ClientJwt::oauthPasswordFingerprint($stored), $jwt->oauth_password_fingerprint);
        }
        $this->postJson($path, $payload)->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($stored, DB::table('clients')->where('id', 7)->value('password'));
        Http::assertNothingSent();
    }

    public function test_client_password_is_not_upgraded_while_waiting_for_second_verification(): void
    {
        updateConfiguration('second_verify_home', '1');
        updateConfiguration('second_verify_action_home', 'login');
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1]);
        $this->postJson('/openapi/login', ['email' => ['email' => 'owner@example.test', 'password' => self::PASSWORD]])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($this->legacy(), DB::table('clients')->where('id', 7)->value('password'));
    }

    public function test_concurrent_reset_is_not_overwritten_and_stale_login_is_rejected(): void
    {
        $reset = cmf_password('Concurrent-new-password');
        DB::table('clients')->where('id', 7)->update(['password' => $reset]);
        try {
            PasswordHashes::upgrade('clients', 7, self::PASSWORD, $this->legacy());
            $this->fail('Stale credentials must not succeed after a reset.');
        } catch (AuthenticationException) {
            $this->assertSame($reset, DB::table('clients')->where('id', 7)->value('password'));
        }
    }

    public function test_bcrypt_cost_upgrade_and_concurrent_successful_rehash_are_supported(): void
    {
        $old = cmf_password(self::PASSWORD);
        DB::table('clients')->where('id', 7)->update(['password' => $old]);
        Hash::driver('bcrypt')->setRounds(5);
        $upgraded = PasswordHashes::upgrade('clients', 7, self::PASSWORD, $old);
        $this->assertSame(5, password_get_info($upgraded)['options']['cost']);
        $this->assertSame($upgraded, PasswordHashes::upgrade('clients', 7, self::PASSWORD, $this->legacy()));
        Queue::assertNothingPushed();
    }

    private function legacy(): string
    {
        return '###'.md5(md5('synthetic-hash-salt'.self::PASSWORD));
    }
}
