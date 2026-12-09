<?php

namespace Tests\Feature;

use App\Services\Security\AdminLoginLimiter;
use App\Services\Security\ResourceApiLoginLimiter;
use App\Support\ClientJwt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ResourceApiLoginRateLimitTest extends TestCase
{
    use ProductEditDatabase;

    private const ACCOUNT = 'api@example.test';
    private const SECRET = 'Synthetic-api-key';
    private const IP = '198.51.100.9';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->createProductEditTables(['configuration', 'clients', 'user', 'activity_log']);
        $this->withoutExceptionHandling();
        $this->withoutDeprecationHandling();
        Http::preventStrayRequests();
        config(['zjmf.jwt_key' => 'resource-api-fixture-signing-key']);
        $this->withServerVariables(['REMOTE_ADDR' => self::IP]);
        foreach (['allow_resource_api' => '1', 'cookie_clientarea_nmae' => 'resource_api_fixture',
            'affiliate_enabled' => '0', 'captcha_trigger_mode' => 'always', 'allow_login_email_captcha' => '1'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Resource fixture', 'email' => self::ACCOUNT,
            'phonenumber' => '13800000000', 'status' => 1, 'api_open' => 1,
            'api_password' => aesPasswordEncode(self::SECRET)]);
    }

    public function test_real_api_login_preserves_machine_token_logs_and_last_login_without_captcha(): void
    {
        $response = $this->login()->assertJsonPath('status', 200)->assertJsonPath('msg', '鉴权成功')
            ->assertJsonPath('is_aff', '0')->assertJsonMissingPath('require_captcha');
        $token = $response->json('jwt');
        $decoded = ClientJwt::decode($token);
        $this->assertSame(7, $decoded->userinfo->id);
        $this->assertSame(1, $decoded->userinfo->is_api);
        $this->assertSame('api', $decoded->userinfo->credential_type);
        $this->assertSame(7, Cache::get('client_user_login_token_'.$token));
        $this->assertDatabaseHas('clients', ['id' => 7, 'lastloginip' => self::IP]);
        $this->assertGreaterThan(0, DB::table('clients')->where('id', 7)->value('lastlogin'));
        $this->assertDatabaseCount('activity_log', 1);
        Http::assertNothingSent();
    }

    public function test_wrong_passwords_are_counted_without_locking_the_account_at_other_sources(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '2');
        $this->login(password: 'wrong')->assertJsonPath('msg', lang('鉴权失败'));
        $this->login(password: 'wrong')->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
        $this->login()->assertJsonPath('status', 400)->assertJsonPath('retry_after', 300);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10']);
        $this->login()->assertJsonPath('status', 200);
        $this->assertNull(Cache::get('admin_user_disable_login_key_'.self::ACCOUNT));
    }

    public function test_nonexistent_accounts_and_closed_api_credentials_consume_their_pair_budgets(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '2');
        $this->login(account: 'missing@example.test')->assertJsonPath('msg', lang('鉴权失败'));
        $this->login(account: 'missing@example.test')->assertJsonPath('retry_after', 300);
        DB::table('clients')->where('id', 7)->update(['api_open' => 0]);
        $this->login()->assertJsonPath('msg', lang('供应商api功能已关闭'));
        $this->login()->assertJsonPath('retry_after', 300);
        DB::table('clients')->where('id', 7)->update(['api_open' => 1]);
        $this->login()->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
    }

    public function test_source_budget_spans_different_accounts(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '50');
        updateConfiguration('resource_api_login_ip_limit', '5');
        foreach (range(1, 4) as $index) {
            $this->login(account: 'missing'.$index.'@test.io')->assertJsonMissingPath('retry_after');
        }
        $this->login(account: 'missing5@test.io')->assertJsonPath('retry_after', 300);
        $this->login()->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
    }

    public function test_success_clears_only_the_pair_and_keeps_the_source_failure_total(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '3');
        updateConfiguration('resource_api_login_ip_limit', '5');
        $this->login(password: 'wrong')->assertJsonMissingPath('retry_after');
        $this->login(password: 'wrong')->assertJsonMissingPath('retry_after');
        $this->login()->assertJsonPath('status', 200);
        $this->login(password: 'wrong')->assertJsonMissingPath('retry_after');
        $this->login(account: 'missing@test.io')->assertJsonMissingPath('retry_after');
        $this->login(account: 'missing@test.io')->assertJsonPath('retry_after', 300);
        $this->login()->assertJsonPath('retry_after', 300);
    }

    public function test_window_and_cooldown_expire_independently_without_rearming(): void
    {
        $this->freezeTime();
        updateConfiguration('resource_api_login_pair_limit', '2');
        updateConfiguration('resource_api_login_window', '60');
        updateConfiguration('resource_api_login_cooldown', '30');
        $limiter = app(ResourceApiLoginLimiter::class);
        $this->assertSame(0, $limiter->recordFailure(self::ACCOUNT, self::IP));
        $this->travel(61)->seconds();
        $this->assertSame(0, $limiter->recordFailure(strtoupper(self::ACCOUNT), self::IP));
        $this->assertSame(30, $limiter->recordFailure(self::ACCOUNT, self::IP));
        $this->travel(10)->seconds();
        $this->assertSame(20, $limiter->recordFailure(self::ACCOUNT, self::IP));
        $this->travel(21)->seconds();
        $this->assertSame(0, $limiter->retryAfter(self::ACCOUNT, self::IP));
        $this->assertSame(0, $limiter->recordFailure(self::ACCOUNT, self::IP));
    }

    public function test_api_budget_is_independent_of_admin_and_legacy_client_limits(): void
    {
        Cache::put('cwxt_home_login_'.self::IP.'__2_block', 1, 2592000);
        updateConfiguration('admin_login_pair_limit', '1');
        $this->assertSame(300, app(AdminLoginLimiter::class)->recordFailure(self::ACCOUNT, self::IP));
        updateConfiguration('resource_api_login_pair_limit', '1');
        $this->login()->assertJsonPath('status', 200);
        $this->login(password: 'wrong')->assertJsonPath('retry_after', 300);
        $this->assertSame(1, Cache::get('cwxt_home_login_'.self::IP.'__2_block'));
        $this->assertNull(Cache::get('cwxt_home_login_'.self::IP.'__1'));
    }

    public function test_forwarded_headers_do_not_reset_the_source_budget(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '1');
        $this->login(password: 'wrong')->assertJsonPath('retry_after', 300);
        $this->withHeaders(['X-Forwarded-For' => '198.51.100.20', 'X-Real-IP' => '198.51.100.21']);
        $this->login()->assertJsonPath('retry_after', 300)->assertJsonMissingPath('jwt');
    }

    public function test_lock_contention_returns_retry_but_valid_credentials_still_work(): void
    {
        $limiter = app(ResourceApiLoginLimiter::class);
        $this->assertSame(0, $limiter->recordFailure(self::ACCOUNT, self::IP));
        $keys = array_values(array_filter(array_keys(Cache::getStore()->all()), static fn (string $key): bool =>
            str_starts_with($key, 'resource-api-login:') && substr_count($key, ':') === 1));
        $this->assertCount(1, $keys);
        $lock = Cache::lock($keys[0].':lock', 20);
        $this->assertTrue($lock->get());
        try {
            $this->login(password: 'wrong')->assertJsonPath('retry_after', 1)->assertJsonMissingPath('jwt');
            $this->login()->assertJsonPath('status', 200);
        } finally {
            $lock->release();
        }
    }

    public function test_the_cache_namespace_includes_database_and_table_prefix(): void
    {
        updateConfiguration('resource_api_login_pair_limit', '1');
        $limiter = app(ResourceApiLoginLimiter::class);
        $this->assertSame(300, $limiter->recordFailure(self::ACCOUNT, self::IP));
        $connection = DB::connection();
        $oldPrefix = $connection->getTablePrefix();
        $oldDatabase = $connection->getDatabaseName();
        try {
            $connection->setTablePrefix('alternate_');
            $this->assertSame(0, $limiter->retryAfter(self::ACCOUNT, self::IP));
            $connection->setTablePrefix($oldPrefix);
            $connection->setDatabaseName($oldDatabase.'_alternate');
            $this->assertSame(0, $limiter->retryAfter(self::ACCOUNT, self::IP));
        } finally {
            $connection->setTablePrefix($oldPrefix);
            $connection->setDatabaseName($oldDatabase);
        }
        $this->assertSame(300, $limiter->retryAfter(self::ACCOUNT, self::IP));
    }

    public function test_disabled_resource_pool_does_not_authenticate_or_spend_login_budget(): void
    {
        updateConfiguration('allow_resource_api', '0');
        updateConfiguration('resource_api_login_pair_limit', '1');
        $this->login()->assertJsonPath('msg', '无法访问')->assertJsonMissingPath('jwt');
        $this->assertSame(0, app(ResourceApiLoginLimiter::class)->retryAfter(self::ACCOUNT, self::IP));
        updateConfiguration('allow_resource_api', '1');
        $this->login()->assertJsonPath('status', 200);
    }

    public function test_phone_login_and_malformed_parameters_keep_the_existing_contract(): void
    {
        $this->login(account: '13800000000')->assertJsonPath('status', 200);
        DB::table('clients')->where('id', 7)->update(['api_password' => aesPasswordEncode('123456')]);
        $this->postJson('/zjmf_api_login', ['username' => 13800000000, 'password' => 123456])
            ->assertOk()->assertJsonPath('status', 200);
        foreach ([['username' => ['not-a-string'], 'password' => self::SECRET],
            ['username' => self::ACCOUNT, 'password' => ['not-a-string']]] as $payload) {
            $this->postJson('/zjmf_api_login', $payload)->assertOk()->assertJsonPath('status', 400)
                ->assertJsonPath('msg', '鉴权失败')->assertJsonMissingPath('jwt');
        }
    }

    private function login(string $account = self::ACCOUNT, string $password = self::SECRET)
    {
        return $this->postJson('/zjmf_api_login', ['username' => $account, 'password' => $password])->assertOk();
    }
}
