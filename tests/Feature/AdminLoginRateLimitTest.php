<?php

namespace Tests\Feature;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\AdminLoginLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\AdminLoginMenuFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AdminLoginRateLimitTest extends TestCase
{
    use AdminLoginMenuFixture;

    private const PASSWORD = 'Synthetic-admin-password-2026';

    private array $settings = [
        'update_last_version' => '3.5.8', 'certification_compatible_old' => '1', 'updatebates' => '1',
        'updatepromobates' => '1', 'change_product_cycle_to_recurring' => '1',
        'second_verify_action_admin' => 'login', 'domain' => 'https://admin.example.test',
        'captcha_trigger_mode' => 'off',
    ];

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutExceptionHandling();
        config(['database.authcode' => 'synthetic-admin-authcode']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9', 'HTTP_HOST' => 'synthetic.idcsmart.com']);
        foreach ([233, 241, 261, 266, 278, 288, 296, 306, 320, 323, 324, 330, 334] as $version) {
            $this->settings['update_version_'.$version] = '1';
        }
        $this->createSchema('option');
        Schema::create('activity_log', static function (Blueprint $table): void {
            $table->integer('create_time');
            foreach (['description', 'user', 'usertype', 'uid', 'ipaddr', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->string($column);
            }
        });
        $this->seedMenuRules();
        $this->seedOldAdmins();
    }

    public function test_failures_only_limit_the_source_and_do_not_retire_an_existing_session(): void
    {
        updateConfiguration('admin_login_pair_limit', '2');
        $login = $this->login('old-admin');
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue());
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => 'wrong'])
            ->assertJsonPath('msg', '账号或密码错误');
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => 'wrong'])
            ->assertJsonPath('retry_after', 300);
        $this->getJson('/admin/system/systemauthrulelanguage?languagesys=EN')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(1, session('ADMIN_ID'));

        $this->app['session.store']->flush();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10']);
        $this->login('old-admin');
        $this->assertDatabaseCount('blacklist', 0);
        $this->assertNull(Cache::get('admin_user_disable_login_key_old-admin'));
    }

    public function test_unknown_wrong_and_manually_disabled_accounts_share_the_same_response(): void
    {
        $wrong = $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => 'wrong'])->assertOk()->json();
        $unknown = $this->postJson('/admin/login', ['username' => 'unknown-admin', 'password' => 'wrong'])->assertOk()->json();
        DB::table('user')->where('id', 7)->update(['user_status' => 0]);
        $disabled = $this->postJson('/admin/login', ['username' => 'old-support', 'password' => self::PASSWORD])->assertOk()->json();

        $this->assertSame(['data' => [], 'status' => 400, 'msg' => '账号或密码错误'], $wrong);
        $this->assertSame($wrong, $unknown);
        $this->assertSame($wrong, $disabled);
        $this->assertFalse(session()->has('ADMIN_ID'));
        $this->assertDatabaseMissing('user_token', ['user_id' => 7]);
    }

    public function test_success_clears_only_the_pair_budget_and_keeps_the_ip_budget(): void
    {
        updateConfiguration('admin_login_pair_limit', '3');
        updateConfiguration('admin_login_ip_limit', '5');
        $limiter = app(AdminLoginLimiter::class);
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->login('old-admin');
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->assertSame(0, $limiter->recordFailure('another-admin', '198.51.100.9'));
        $this->assertSame(300, $limiter->recordFailure('another-admin', '198.51.100.9'));
        $this->assertSame(300, $limiter->retryAfter('third-admin', '198.51.100.9'));
        $this->assertSame(0, $limiter->retryAfter('old-admin', '198.51.100.10'));
    }

    public function test_window_and_cooldown_are_independent_and_cooldown_does_not_rearm_itself(): void
    {
        $this->freezeTime();
        updateConfiguration('admin_login_pair_limit', '2');
        updateConfiguration('admin_login_window', '60');
        updateConfiguration('admin_login_cooldown', '30');
        $limiter = app(AdminLoginLimiter::class);
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->travel(61)->seconds();
        $this->assertSame(0, $limiter->recordFailure('OLD-ADMIN', '198.51.100.9'));
        $this->assertSame(30, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->travel(10)->seconds();
        $this->assertSame(20, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $this->travel(21)->seconds();
        $this->assertSame(0, $limiter->retryAfter('old-admin', '198.51.100.9'));
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
    }

    public function test_legacy_automatic_account_locks_no_longer_block_a_valid_login(): void
    {
        Cache::put('admin_user_login_error_num_old-admin', 4, 1800);
        Cache::put('admin_user_disable_login_key_old-admin', 1, 1800);
        DB::table('blacklist')->insert([
            'username' => 'old-admin', 'ip' => 1, 'create_time' => time(),
        ]);
        $this->login('old-admin');
        $this->assertDatabaseCount('blacklist', 1);
    }

    public function test_invalid_captcha_does_not_spend_the_password_budget(): void
    {
        updateConfiguration('admin_login_pair_limit', '1');
        updateConfiguration('captcha_trigger_mode', 'always');
        updateConfiguration(CaptchaManager::ADMIN, '1');
        foreach (['/admin/login', '/admin/second_verify_send'] as $route) {
            $this->postJson($route, ['action' => 'login', 'username' => 'old-admin', 'password' => 'wrong'])
                ->assertJsonPath('require_captcha', true)->assertJsonPath('msg', '图形验证码有误');
        }
        $this->assertSame(0, app(AdminLoginLimiter::class)->retryAfter('old-admin', '198.51.100.9'));
        $this->assertDatabaseCount('blacklist', 0);
    }

    public function test_forwarded_ip_headers_do_not_switch_the_source_budget(): void
    {
        updateConfiguration('admin_login_pair_limit', '1');
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => 'wrong'])
            ->assertJsonPath('retry_after', 300);
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.20', 'X-Real-IP' => '198.51.100.21'])
            ->postJson('/admin/login', ['username' => 'old-admin', 'password' => self::PASSWORD])
            ->assertJsonPath('retry_after', 300);
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public function test_lock_contention_rejects_failed_attempts_but_does_not_fail_a_valid_login(): void
    {
        $limiter = app(AdminLoginLimiter::class);
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
        $ipKey = array_values(array_filter(array_keys(Cache::getStore()->all()),
            static fn (string $key): bool => str_starts_with($key, 'admin-login:') && substr_count($key, ':') === 1));
        $this->assertCount(1, $ipKey);
        $lock = Cache::lock($ipKey[0].':lock', 20);
        $this->assertTrue($lock->get());
        try {
            $this->assertSame(0, $limiter->retryAfter('old-admin', '198.51.100.9'));
            $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => 'wrong'])
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('retry_after', 1);
            $this->login('old-admin');
        } finally {
            $lock->release();
        }
        $this->assertSame(0, $limiter->recordFailure('old-admin', '198.51.100.9'));
    }
}
