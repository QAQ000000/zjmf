<?php

namespace Tests\Feature;

use App\Services\Logic\OAuthAccessTokens;
use App\Services\Security\PasswordResetChallenges;
use App\Services\Security\RegistrationEmailAllowlist;
use App\Support\PasswordHashes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PasswordResetChallengeTest extends TestCase
{
    use ProductEditDatabase;

    private const EMAIL = 'reset-budget@example.invalid';
    private const PHONE = '13800000000';
    private const OLD = 'Synthetic-old-reset!';
    private const NEW = 'Synthetic-new-reset!';
    private array $deliveries = [];
    private bool $deliverySucceeds = true;

    protected function setUp(): void
    {
        Mockery::mock('overload:app\\common\\logic\\Email')->shouldReceive('sendEmailCode')
            ->andReturnUsing(function ($email, $code): array {
                $this->deliveries[] = ['account' => $email, 'code' => $code];
                return ['status' => $this->deliverySucceeds ? 'success' : 'error'];
            });
        Mockery::mock('overload:app\\common\\logic\\Sms')->shouldReceive('sendSms')
            ->andReturnUsing(function ($template, $phone, $parameters): array {
                $this->deliveries[] = ['account' => $phone, 'code' => $parameters['code']];
                return ['status' => $this->deliverySucceeds ? 200 : 400];
            });
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'user', 'activity_log', 'admin_log', 'sendmsglimit', 'option']);
        config(['zjmf.jwt_key' => 'synthetic-reset-key', 'database.authcode' => 'synthetic-reset-salt']);
        foreach (['allow_login_email' => '1', 'allow_login_phone' => '1', 'captcha_trigger_mode' => 'off',
            'is_captcha' => '0', 'second_verify_home' => '0', 'shd_allow_sms_send' => '1',
            'shd_allow_sms_send_global' => '1', 'allow_login_register' => '1',
            'cookie_clientarea_nmae' => 'synthetic-reset-cookie', 'password_reset_max_attempts' => '2',
            'password_reset_code_ttl' => '60'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Reset fixture', 'email' => self::EMAIL,
            'phonenumber' => self::PHONE, 'phone_code' => '86', 'status' => 1, 'password' => cmf_password(self::OLD)]);
        $this->withHeader('User-Agent', 'Mozilla/5.0 synthetic reset test');
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
        Http::preventStrayRequests();
    }

    public static function flows(): array
    {
        return [['home-email'], ['home-phone'], ['api-email'], ['api-phone']];
    }

    public function test_registration_email_allowlist_does_not_restrict_password_reset_codes(): void
    {
        updateConfiguration('shd_allow_email_send', '1');
        updateConfiguration(RegistrationEmailAllowlist::ENABLED, '1');
        updateConfiguration(RegistrationEmailAllowlist::DOMAINS, 'example.com');
        $rejected = 'new@other.test';
        $this->postJson('/register_email_send', ['email' => $rejected])->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', '该邮箱域名不允许注册');
        $this->postJson('/openapi/code', ['action' => 'register_email', 'type' => 'email', 'account' => $rejected])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', 'This email domain is not allowed for registration');
        $this->assertSame([], $this->deliveries);
        $this->assertFalse(Cache::has('registeremail'.$rejected));
        $this->assertFalse(Cache::has('verification_code_register_email'.$rejected));

        $allowedHome = 'home@MAIL.Example.COM';
        $allowedApi = 'openapi@example.com';
        $this->postJson('/register_email_send', ['email' => $allowedHome])->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/openapi/code', ['action' => 'register_email', 'type' => 'email', 'account' => $allowedApi])
            ->assertOk()->assertJsonPath('status', 200);
        $this->send('api-email')->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([$allowedHome, $allowedApi, self::EMAIL], array_column($this->deliveries, 'account'));
    }

    #[DataProvider('flows')]
    public function test_failed_budget_is_shared_across_requests_and_only_expires_this_challenge(string $flow): void
    {
        $this->send($flow)->assertOk()->assertJsonPath('status', 200);
        $code = $this->deliveries[0]['code'];
        $this->assertIsInt($code);
        $this->assertSame($code, Cache::get($this->key($flow)));
        foreach ([1, 2] as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.'.$attempt]);
            $this->reset($flow, 'wrong')->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($attempt < 2, Cache::has($this->key($flow)));
        }
        $this->reset($flow, $code)->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
        $this->assertSame(1, (int) DB::table('clients')->where('id', 7)->value('status'));
        $this->travel(61)->seconds();
        $this->send($flow)->assertJsonPath('status', 200);
        $this->reset($flow, $this->deliveries[1]['code'])->assertJsonPath('status', 200);
        $this->assertPassword(self::NEW);
        $this->assertFalse(Cache::has($this->key($flow)));
        $this->assertTrue(Cache::has('client_user_update_pass_7'));
        $this->reset($flow, $this->deliveries[1]['code'], 'Another-reset-pass!')->assertJsonPath('status', 400);
        $this->assertPassword(self::NEW);
        Http::assertNothingSent();
    }

    #[DataProvider('flows')]
    public function test_configured_lifetime_applies_without_refresh_on_failed_validation(string $flow): void
    {
        $this->send($flow)->assertJsonPath('status', 200);
        $code = $this->deliveries[0]['code'];
        $this->travel(59)->seconds();
        $this->reset($flow, 'wrong')->assertJsonPath('status', 400);
        $this->assertTrue(Cache::has($this->key($flow)));
        $this->travel(2)->seconds();
        $this->reset($flow, $code)->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
    }

    public function test_existing_scalar_codes_receive_a_budget_without_extending_their_cache_lifetime(): void
    {
        Cache::put('resetemail'.self::EMAIL, 123456, 2);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->travel(3)->seconds();
        $this->reset('home-email', '123456')->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
        Cache::put('resetemail'.self::EMAIL, 654321, 300);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->assertFalse(Cache::has('resetemail'.self::EMAIL));
    }

    public function test_reissuing_the_same_code_resets_the_attempt_budget(): void
    {
        $service = app(PasswordResetChallenges::class);
        $service->issue('resetemail'.self::EMAIL, 123456, 7);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $service->issue('resetemail'.self::EMAIL, 123456, 7);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->reset('home-email', 123456)->assertJsonPath('status', 200);
        $this->assertPassword(self::NEW);
    }

    public function test_legacy_failure_budget_and_consumption_outlive_a_shorter_current_policy(): void
    {
        $key = 'resetemail'.self::EMAIL;
        $service = app(PasswordResetChallenges::class);
        Cache::put($key, 123456, 300);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->travel(61)->seconds();
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->assertFalse(Cache::has($key), 'The legacy attempt budget cannot restart after the new shorter lifetime.');

        Cache::put($key, 654321, 300);
        $writes = 0;
        try {
            $service->consume($key, 654321, 7, function () use (&$writes): never {
                $writes++;
                throw new RuntimeException('Synthetic post-write failure');
            });
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic post-write failure', $error->getMessage());
        }
        $this->travel(61)->seconds();
        $this->assertSame('expired', $service->consume($key, 654321, 7, function () use (&$writes): array {
            $writes++;
            return ['status' => 200];
        })['state']);
        $this->assertSame(1, $writes);

        Cache::put($key, 112233, 300);
        $this->reset('home-email', 'wrong')->assertJsonPath('status', 400);
        $this->travel(301)->seconds();
        $this->assertFalse(Cache::has($key), 'Metadata must not extend the scalar challenge lifetime.');
        $this->reset('home-email', 112233)->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
    }

    public function test_challenges_are_bound_to_their_account_and_purpose(): void
    {
        $service = app(PasswordResetChallenges::class);
        $service->issue('resetemail'.self::EMAIL, 123456, 99);
        $this->reset('home-email', 123456)->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
        $service->issue('registeremail'.self::EMAIL, 654321, 7);
        $this->reset('home-email', 654321)->assertJsonPath('status', 400);
        $this->assertTrue(Cache::has('registeremail'.self::EMAIL));
    }

    public function test_matching_code_cannot_be_replayed_after_the_password_is_written_but_a_followup_throws(): void
    {
        $service = app(PasswordResetChallenges::class);
        $key = 'resetemail'.self::EMAIL;
        $service->issue($key, 123456, 7);
        $writes = 0;
        try {
            $service->consume($key, 123456, 7, function () use (&$writes): never {
                $writes++;
                DB::table('clients')->where('id', 7)->update(['password' => cmf_password(self::NEW)]);
                throw new RuntimeException('Synthetic audit failure');
            });
            $this->fail('The synthetic failure was swallowed.');
        } catch (RuntimeException $error) {
            $this->assertSame('Synthetic audit failure', $error->getMessage());
        }
        $this->assertSame('expired', $service->consume($key, 123456, 7, function () use (&$writes): array {
            $writes++;
            return ['status' => 200];
        })['state']);
        $this->assertSame(1, $writes);
        $this->assertPassword(self::NEW);
    }

    public function test_business_rejection_preserves_the_code_and_success_revokes_prior_oauth_grants(): void
    {
        $client = (array) DB::table('clients')->where('id', 7)->first();
        app(OAuthAccessTokens::class)->storeAccessToken('synthetic-reset-grant', $client, false);
        $service = app(PasswordResetChallenges::class);
        $service->issue('resetemail'.self::EMAIL, 123456, 7);
        $this->reset('home-email', 123456, self::OLD)->assertJsonPath('status', 400);
        $this->assertTrue(Cache::has('resetemail'.self::EMAIL));
        $this->reset('home-email', 123456)->assertJsonPath('status', 200);
        $this->assertNull(app(OAuthAccessTokens::class)->accessTokenClient('synthetic-reset-grant'));
    }

    public function test_failed_mail_delivery_does_not_issue_a_valid_reset_challenge(): void
    {
        $this->deliverySucceeds = false;
        $this->send('home-email')->assertJsonPath('status', 400);
        $this->assertFalse(Cache::has($this->key('home-email')));
        $this->assertPassword(self::OLD);
    }

    public function test_existing_captcha_gates_remain_before_sending_and_openapi_consumption(): void
    {
        updateConfiguration('captcha_trigger_mode', 'always');
        updateConfiguration('allow_email_forgetpwd_captcha', '1');
        $this->send('home-email')->assertJsonPath('status', 400)->assertJsonPath('require_captcha', true);
        $this->assertSame([], $this->deliveries);
        $key = $this->key('api-email');
        app(PasswordResetChallenges::class)->issue($key, 123456, 7);
        $this->reset('api-email', 123456)->assertJsonPath('status', 400)->assertJsonPath('require_captcha', true);
        $this->assertTrue(Cache::has($key));
        $this->assertPassword(self::OLD);
        updateConfiguration('captcha_trigger_mode', 'off');
        $this->reset('api-email', 123456)->assertJsonPath('status', 200);
    }

    public function test_lock_contention_returns_a_business_retry_without_replacing_the_challenge(): void
    {
        $lock = Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->twice()->andThrow(new \Illuminate\Contracts\Cache\LockTimeoutException());
        Cache::shouldReceive('lock')->twice()->andReturn($lock);
        $service = app(PasswordResetChallenges::class);
        $this->assertFalse($service->issue('resetemail'.self::EMAIL, 123456, 7));
        $this->assertSame(['state' => 'busy'], $service->consume('resetemail'.self::EMAIL, 123456, 7,
            static fn (): never => throw new RuntimeException('A busy challenge cannot invoke its password writer.')));
    }

    public function test_concurrent_consumers_write_once_and_share_the_failed_attempt_budget(): void
    {
        $directory = sys_get_temp_dir().'/zjmf-reset-test-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($directory);
        config(['cache.default' => 'file', 'cache.stores.file.path' => $directory, 'cache.stores.file.lock_path' => $directory]);
        Cache::purge('file');
        $workers = [];
        try {
            $key = 'resetemail'.self::EMAIL;
            $service = app(PasswordResetChallenges::class);
            $service->issue($key, 123456, 7);
            [$first, $release] = $this->worker($directory, $key, 123456, true);
            $workers[] = $first;
            try {
                $entered = $first->waitUntil(static fn ($type, $output): bool => str_contains($output, 'entered'));
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $error) {
                $this->fail('Worker handshake: '.$first->getOutput().' / '.$first->getErrorOutput());
            }
            $this->assertTrue($entered);
            [$second] = $this->worker($directory, $key, 123456);
            $workers[] = $second;
            $this->assertTrue($second->waitUntil(static fn ($type, $output): bool => str_contains($output, 'ready')));
            $release->write("continue\n");
            $release->close();
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            }
            $this->assertStringContainsString('"state":"matched"', $first->getOutput());
            $this->assertStringContainsString('"state":"expired"', $second->getOutput());
            $this->assertSame(1, DB::table('activity_log')->where('description', 'Synthetic concurrent reset')->count());
            $this->assertPassword(self::NEW);

            $service->issue($key, 654321, 7);
            [$third] = $this->worker($directory, $key, 'wrong');
            [$fourth] = $this->worker($directory, $key, 'wrong');
            $workers[] = $third;
            $workers[] = $fourth;
            foreach ([$third, $fourth] as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertStringContainsString('"state":"invalid"', $worker->getOutput());
            }
            $this->assertFalse(Cache::has($key));
            $this->assertSame(1, DB::table('activity_log')->where('description', 'Synthetic concurrent reset')->count());
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0.2);
            }
            Cache::purge('file');
            File::deleteDirectory($directory);
        }
    }

    public function test_phone_country_and_disabled_account_are_checked_before_password_changes(): void
    {
        app(PasswordResetChallenges::class)->issue('resettel'.self::PHONE, 123456, 7);
        $this->postJson('/reset_phone', ['phone' => self::PHONE, 'phone_code' => '+44',
            'password' => self::NEW, 'code' => 123456])->assertJsonPath('status', 400);
        $this->assertPassword(self::OLD);
        DB::table('clients')->where('id', 7)->update(['status' => 2]);
        foreach (['home-phone', 'api-phone'] as $flow) {
            $this->reset($flow, 123456)->assertJsonPath('status', 400);
        }
        $this->assertPassword(self::OLD);
    }

    public static function homeResetAccounts(): array
    {
        return [
            'email' => ['home-email', 'email', self::EMAIL, [], '邮箱不能为空', '请输入正确的邮箱'],
            'phone' => ['home-phone', 'phone', (int) self::PHONE, ['phone_code' => 86], '手机号不能为空', '请输入正确的手机号'],
        ];
    }

    #[DataProvider('homeResetAccounts')]
    public function test_home_reset_validates_required_fields_and_shapes_before_consuming_the_challenge(
        string $flow, string $field, int|string $account, array $extras, string $requiredMessage, string $formatMessage,
    ): void {
        $path = '/reset_'.$field;
        $code = 123456;
        $valid = [$field => $account, 'code' => $code, 'password' => self::NEW] + $extras;
        $key = $this->key($flow);
        $this->assertTrue(app(PasswordResetChallenges::class)->issue($key, $code, 7));

        $cases = [
            [array_diff_key($valid, [$field => null]), $requiredMessage],
            [array_diff_key($valid, ['code' => null]), '验证码必填'],
            [array_diff_key($valid, ['password' => null]), '密码必填'],
            [array_replace($valid, [$field => ['invalid']]), $formatMessage],
            [array_replace($valid, ['code' => [$code]]), '验证码格式错误'],
            [array_replace($valid, ['password' => [self::NEW]]), '密码格式错误'],
            [$valid + ['checkPassword' => [self::NEW]], '两次密码不一致'],
            [array_replace($valid, ['password' => '0123456', 'checkPassword' => '123456']), '两次密码不一致'],
        ];
        if ($field === 'phone') {
            $cases[] = [array_replace($valid, ['phone_code' => ['86']]), '区号格式错误'];
        }
        foreach ($cases as [$payload, $message]) {
            $this->postJson($path, $payload)->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', $message);
        }
        $this->assertSame($code, Cache::get($key));
        $this->assertPassword(self::OLD);

        $this->postJson($path, $valid + ['checkPassword' => null])->assertOk()->assertJsonPath('status', 200);
        $this->assertPassword(self::NEW);
        $this->assertFalse(Cache::has($key));
    }

    private function worker(string $directory, string $key, mixed $provided, bool $hold = false): array
    {
        $input = new InputStream();
        $connection = array_replace(DB::connection()->getConfig(), ['prefix' => DB::connection()->getTablePrefix()]);
        $input->write(json_encode(['connection' => $connection, 'cache' => $directory,
            'key' => $key, 'provided' => $provided, 'password' => self::NEW, 'hold' => $hold], JSON_THROW_ON_ERROR)."\n");
        if (!$hold) {
            $input->close();
        }
        $worker = new Process([getenv('APP_PHP'), '-d', 'disable_functions=', '-d', 'opcache.enable_cli=0',
            '-d', 'opcache.jit=0', base_path('tests/Fixtures/password_reset_consumer.php')], base_path());
        $worker->setInput($input)->setTimeout(15)->start();
        return [$worker, $input];
    }

    private function send(string $flow)
    {
        return match ($flow) {
            'home-email' => $this->postJson('/reset_email_send', ['email' => self::EMAIL]),
            'home-phone' => $this->postJson('/reset_phone_send', ['phone' => self::PHONE, 'phone_code' => '+86']),
            'api-email' => $this->postJson('/openapi/code', ['action' => 'pwreset_email', 'type' => 'email', 'account' => self::EMAIL]),
            'api-phone' => $this->postJson('/openapi/code', ['action' => 'pwreset_phone', 'type' => 'phone', 'account' => self::PHONE, 'phone_code' => '+86']),
        };
    }

    private function reset(string $flow, mixed $code, string $password = self::NEW)
    {
        return match ($flow) {
            'home-email' => $this->postJson('/reset_email', ['email' => self::EMAIL, 'password' => $password, 'code' => $code]),
            'home-phone' => $this->postJson('/reset_phone', ['phone' => self::PHONE, 'phone_code' => '+86', 'password' => $password, 'code' => $code]),
            'api-email' => $this->postJson('/openapi/pwreset', ['email' => ['email' => self::EMAIL, 'password' => $password, 'code' => $code]]),
            'api-phone' => $this->postJson('/openapi/pwreset', ['phone' => ['phone' => self::PHONE, 'phone_code' => '+86', 'password' => $password, 'code' => $code]]),
        };
    }

    private function key(string $flow): string
    {
        return match ($flow) {
            'home-email' => 'resetemail'.self::EMAIL,
            'home-phone' => 'resettel'.self::PHONE,
            'api-email' => 'verification_code_pwreset_email'.self::EMAIL,
            'api-phone' => 'verification_code_pwreset_phone86'.self::PHONE,
        };
    }

    private function assertPassword(string $password): void
    {
        $this->assertTrue(PasswordHashes::verify($password, DB::table('clients')->where('id', 7)->value('password')));
    }
}
