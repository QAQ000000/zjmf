<?php

namespace Tests\Feature;

use App\Services\Captcha\CaptchaManager;
use App\Services\PluginManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AdminLoginMenuCompatibilityTest extends TestCase
{
    private const PASSWORD = 'Synthetic-admin-password-2026';

    private array $settings = [
        'update_last_version' => '3.5.8',
        'certification_compatible_old' => '1',
        'updatebates' => '1',
        'updatepromobates' => '1',
        'change_product_cycle_to_recurring' => '1',
        'second_verify_action_admin' => 'login',
        'domain' => 'https://admin.example.test',
    ];

    private array $verificationDeliveries = [];

    private bool $verificationDeliverySucceeds = true;

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        Mockery::mock('overload:app\\common\\logic\\Email')->shouldReceive('sendEmailCode')
            ->andReturnUsing(function (string $email, int $code, bool $admin, int $adminId): array {
                $this->verificationDeliveries[] = compact('email', 'code', 'admin', 'adminId');

                return ['status' => $this->verificationDeliverySucceeds ? 'success' : 'error'];
            });
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        DB::connection()->setTablePrefix('shd_');
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();
        config(['database.authcode' => 'synthetic-admin-authcode']);
        $_SERVER['HTTP_HOST'] = 'synthetic.idcsmart.com';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.9';
        $_SERVER['SERVER_ADDR'] = '127.0.0.1';

        foreach ([233, 241, 261, 266, 278, 288, 296, 306, 320, 323, 324, 330, 334] as $version) {
            $this->settings['update_version_'.$version] = '1';
        }
    }

    public function test_admin_created_by_cli_receives_seeded_menus_from_a_fresh_schema(): void
    {
        $this->createSchema('options', withMenuMetadata: false);
        $this->seedMenuRules(withMenuMetadata: false);
        DB::table('auth_rule')->insert([
            ['id' => 2110, 'pid' => 0, 'name' => 'upstream', 'title' => '上游资源', 'is_display' => 1],
            ['id' => 2112, 'pid' => 2110, 'name' => 'upstream-products', 'title' => '产品管理', 'is_display' => 1],
        ]);
        $this->assertFalse(Schema::hasColumn('auth_rule', 'order'));
        $this->assertFalse(Schema::hasColumn('auth_rule', 'language_map'));
        DB::table('configuration')->insert(['setting' => 'system_install_last', 'value' => '1']);
        DB::table('menus')->insert(['id' => 53, 'name' => '默认导航', 'type' => 1]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 53]);

        $this->installFreshAdmin();
        $this->assertTrue(Schema::hasColumn('auth_rule', 'order'));
        $this->assertTrue(Schema::hasColumn('auth_rule', 'language_map'));
        $this->assertDatabaseMissing('configuration', ['setting' => 'system_install_last']);
        $this->assertDatabaseHas('menus', ['id' => 53, 'name' => '默认导航', 'type' => 1]);
        $this->assertDatabaseHas('menu_active', ['type' => 'client', 'menuid' => 53]);
        $this->assertDatabaseHas('role_user', ['role_id' => 1, 'user_id' => 1]);
        $newRules = DB::table('auth_rule')->where('name', 'like', '%UpstreamExpiryMonitorController%')->orderBy('id')->pluck('id')->all();
        $this->assertCount(6, $newRules);
        $this->assertDatabaseHas('role', ['id' => 1, 'auth_role' => implode(',', [10, 11, 12, 13, 20, 21, 2110, 2112, ...$newRules])]);

        $login = $this->login('fresh-admin');
        $this->assertSame([10, 11, 20, 21, 2110, 2112, $newRules[0]], $this->ruleIds($login->json('data.rule')));
        $login->assertJsonPath('data.rule.0.url', '/customer-list')
            ->assertJsonPath('data.rule.0.list.0.title', '客户列表');

        $navigation = $this->getJson('/admin/system/systemauthrulelanguage?languagesys=EN');
        $navigation->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.list.0.title', '客户列表');
        $this->assertSame([10, 11, 20, 21, 2110, 2112, $newRules[0]], $this->ruleIds($navigation->json('data')));
    }

    public function test_migrated_database_keeps_assigned_menus_and_button_permissions(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        DB::table('auth_rule')->where('id', 10)->update(['order' => 5]);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->assertDatabaseHas('auth_rule', ['id' => 10, 'order' => 5]);
        $this->assertDatabaseHas('auth_rule', ['id' => 11, 'language_map' => '{"EN":"Customers"}']);

        $restricted = $this->login('old-support');
        $this->assertSame([10, 11], $this->ruleIds($restricted->json('data.rule')));
        $restricted->assertJsonPath('data.rule.0.list.0.title', 'Customers');

        $this->app['session.store']->flush();
        $super = $this->login('old-admin');
        $this->assertSame([20, 21, 10, 11], $this->ruleIds($super->json('data.rule')));
        $this->getJson('/admin/system/systemauthrulelanguage?languagesys=CN')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.1.list.0.title', '客户列表');

        $permissions = $this->getJson('/admin/rbac/3')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('user.0.user_login', 'old-support');

        $this->assertEqualsCanonicalizing([10, 11, 12], $permissions->json('auth_select'));
        $this->assertEqualsCanonicalizing([10, 11, 12, 13, 20, 21], $this->ruleIds($permissions->json('auths'), 'sublevel'));
        $this->assertDatabaseHas('role', ['id' => 3, 'auth_role' => '10,11,12']);
        $this->assertSame([10, 11, 12], DB::table('auth_access')->where('role_id', 3)
            ->orderBy('rule_id')->pluck('rule_id')->all());
    }

    public function test_login_and_login_page_work_with_pending_historical_updates(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->seedPluginRules();
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->increments('id');
            $table->text('message');
        });
        $pending = ['update_version_320', 'update_version_323', 'update_version_330'];
        DB::table('configuration')->whereIn('setting', $pending)->delete();

        $login = $this->withHeader('Host', 'request-host.example.test')->login('old-support');
        $this->assertSame([10, 11], $this->ruleIds($login->json('data.rule')));
        $this->getJson('/admin/login_page')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.second_verify_action_admin', ['login']);
        $this->assertFalse(DB::table('configuration')->whereIn('setting', $pending)->exists());
        $this->assertDatabaseHas('role', ['id' => 3, 'auth_role' => '10,11,12']);
        $this->assertSame(['https://previous.example.test/plugins', 'https://previous.example.test/plugins'],
            DB::table('auth_rule')->whereIn('id', [2041, 2042])->orderBy('id')->pluck('url')->all());
    }

    public function test_logout_retires_only_the_admin_session_and_records_the_logout(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $plugin = Mockery::mock(PluginManager::class);
        $plugin->shouldReceive('hook')->andReturn([])->byDefault();
        $plugin->shouldReceive('hook')->with('admin_logout', ['adminid' => 1])->once()->andReturnUsing(function (): array {
            $this->assertSame(1, session('ADMIN_ID'));

            return [];
        });
        $this->app->instance(PluginManager::class, $plugin);
        $login = $this->login('old-admin');
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue());
        $sessionId = session()->getId();
        $this->assertDatabaseHas('admin_log', ['sessionid' => $sessionId, 'logouttime' => 0]);
        $this->withExceptionHandling()->getJson('/admin/logout')->assertStatus(405);
        $this->assertSame(1, session('ADMIN_ID'));
        $this->assertDatabaseHas('admin_log', ['sessionid' => $sessionId, 'logouttime' => 0]);
        $logout = $this->withSession([
            'AUTH_IDS_1' => 'synthetic permissions',
            'AUTH_ROLE_IDS_1' => '10,11',
            'user' => ['id' => 83],
            '__LOGIN_BY_CMF_ADMIN_PW__' => true,
            '__SP_ADMIN_LOGIN_PAGE_SHOWED_SUCCESS__' => true,
        ])->postJson('/admin/logout')->assertOk()->assertJsonPath('status', 200);

        foreach (['ADMIN_ID', 'name', 'admin_login_info', 'token', 'AUTH_IDS_1', 'AUTH_ROLE_IDS_1',
            '__LOGIN_BY_CMF_ADMIN_PW__', '__SP_ADMIN_LOGIN_PAGE_SHOWED_SUCCESS__'] as $key) {
            $this->assertFalse(session()->has($key), $key);
        }
        $this->assertSame(['id' => 83], session('user'));
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertSame('', session()->getHandler()->read($sessionId));
        $log = DB::table('admin_log')->sole();
        $this->assertStringStartsWith($sessionId.'-', $log->sessionid);
        $this->assertGreaterThanOrEqual($log->logintime, $log->logouttime);
        $this->withCookie($cookie, $logout->getCookie($cookie)->getValue())
            ->getJson('/admin/system/systemauthrulelanguage')->assertOk()->assertJsonPath('status', 405);
        $this->withCookie($cookie, $login->getCookie($cookie)->getValue())
            ->postJson('/admin/logout')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_expired_admin_cannot_enter_a_settings_write(): void
    {
        $this->withExceptionHandling();
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $login = $this->login('old-admin');
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue());
        DB::table('configuration')->insert(['setting' => 'cancellation_time', 'value' => '1']);
        DB::table('user')->where('id', 1)->update(['last_login_time' => time() - 86410, 'last_act_time' => 123]);

        $this->postJson('/admin/config_general/newGeneral', ['unrelated_option' => 'unchanged'])
            ->assertOk()->assertJsonPath('status', 405);
        $this->assertFalse(session()->has('ADMIN_ID'));
        $this->assertDatabaseMissing('configuration', ['setting' => 'unrelated_option']);
        $this->assertDatabaseHas('user', ['id' => 1, 'last_act_time' => 123]);
        $this->assertGreaterThan(0, DB::table('admin_log')->sole()->logouttime);
    }

    public function test_disabling_an_admin_retires_an_existing_session_on_an_admin_route(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $login = $this->login('old-support');
        $cookie = config('session.cookie');
        $this->withCredentials()->withCookie($cookie, $login->getCookie($cookie)->getValue());
        $this->get('/admin/ad_login')->assertRedirect();
        $sessionId = session()->getId();
        DB::table('user')->where('id', 7)->update(['user_status' => 0, 'last_act_time' => 123]);

        $this->getJson('/admin/getClient')->assertOk()->assertJsonPath('status', 405);
        $this->assertFalse(session()->has('ADMIN_ID'));
        $this->assertFalse(session()->has('AUTH_ROLE_IDS_7'));
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertSame('', session()->getHandler()->read($sessionId));
        $this->assertDatabaseHas('user', ['id' => 7, 'last_act_time' => 123]);
    }

    public function test_the_legacy_beta_account_must_pass_the_same_action_check_as_its_role(): void
    {
        $this->withExceptionHandling();
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        DB::table('user')->insert([
            'id' => 54, 'user_login' => 'beta', 'user_email' => 'beta@example.test',
            'user_pass' => cmf_password(self::PASSWORD), 'last_login_time' => time(),
        ]);
        DB::table('role_user')->insert(['user_id' => 54, 'role_id' => 3]);

        $this->withSession(['ADMIN_ID' => 54])
            ->postJson('/admin/config_general/newGeneral', ['beta_test_setting' => 'changed'])
            ->assertOk()->assertJsonPath('status', 401);
        $this->assertDatabaseMissing('configuration', ['setting' => 'beta_test_setting']);
    }

    public function test_enabling_a_disabled_admin_does_not_restore_the_previous_session(): void
    {
        $this->createSchema('option');
        Schema::create('activity_log', static function (Blueprint $table): void {
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field);
            }
        });
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->login('old-support');
        $oldToken = session('token');
        $this->assertIsString($oldToken);
        $this->login('old-admin');
        $this->postJson('/admin/ban/7')->assertJsonPath('status', 200);
        $this->postJson('/admin/cancelBan/7')->assertJsonPath('status', 200);
        $this->withSession(['ADMIN_ID' => 7, 'token' => $oldToken])
            ->getJson('/admin/getClient')->assertJsonPath('status', 405);
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public function test_second_verify_configuration_remains_available_but_reuses_the_dedicated_verification_flow(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->postJson('/admin/second_verify_send', ['action' => 'second_verify_set'])
            ->assertOk()->assertJsonPath('status', 405);
        $this->postJson('/admin/second_verify_send', [
            'action' => 'login', 'username' => 'old-admin', 'password' => self::PASSWORD,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->login('old-admin');
        $this->postJson('/admin/config_general/newGeneral', [
            'second_verify_admin' => '1', 'second_verify_action_admin' => ['login', 'second_verify_set'],
        ])->assertOk()->assertJsonPath('status', 200);

        $change = ['second_verify_admin' => '0', 'title' => 'changed'];
        $this->postJson('/admin/config_general/newgeneral', $change)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码不能为空');
        $this->postJson('/admin/config_general/secondverify', ['second_verify_admin' => '0'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码不能为空');
        $this->assertDatabaseMissing('configuration', ['setting' => 'title']);

        $this->verificationDeliverySucceeds = false;
        $this->postJson('/admin/second_verify_send', ['action' => 'second_verify_set'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertNull(tp_cache('second_verify_set_admin_old-admin@example.test'));
        $this->verificationDeliverySucceeds = true;
        $this->postJson('/admin/second_verify_send', ['action' => 'second_verify_set'])
            ->assertOk()->assertJsonPath('status', 200);
        $delivery = $this->verificationDeliveries[array_key_last($this->verificationDeliveries)];
        $this->assertSame('old-admin@example.test', $delivery['email']);
        $this->assertTrue($delivery['admin']);
        $this->assertSame(1, $delivery['adminId']);
        $code = $delivery['code'];
        $this->postJson('/admin/config_general/newGeneral', $change + ['code' => '000000'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码错误');

        $this->postJson('/admin/config_general/newGeneral', [
            'second_verify_home' => '1', 'second_verify_action_home_type' => ['email'],
            'second_verify_action_home' => ['login'], 'code' => $code,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('configuration', ['setting' => 'second_verify_action_home_type', 'value' => 'email']);
        $this->assertDatabaseHas('configuration', ['setting' => 'second_verify_action_home', 'value' => 'login']);
        $this->postJson('/admin/config_general/newGeneral', $change + ['code' => $code])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码错误');
        $this->assertDatabaseHas('configuration', ['setting' => 'second_verify_admin', 'value' => '1']);
        $this->assertDatabaseMissing('configuration', ['setting' => 'code']);

        tp_cache('second_verify_set_admin_old-admin@example.test', '123456');
        DB::table('configuration')->where('setting', 'second_verify_action_admin')->update(['value' => 'login']);
        $this->postJson('/admin/config_general/newGeneral', $change)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码不能为空');
        $this->postJson('/admin/config_general/newGeneral', $change + ['code' => '123456'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('configuration', ['setting' => 'second_verify_admin', 'value' => '0']);
        $this->assertDatabaseHas('configuration', ['setting' => 'title', 'value' => 'changed']);
        $this->assertDatabaseMissing('configuration', ['setting' => 'code']);
    }

    public function test_login_verification_rejects_invalid_types_and_consumes_a_valid_code_once(): void
    {
        $this->settings['second_verify_admin'] = '1';
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();

        $credentials = ['username' => 'old-admin', 'password' => self::PASSWORD];
        $this->postJson('/admin/second_verify_send', ['action' => 'login'] + $credentials)
            ->assertOk()->assertJsonPath('status', 200);
        $code = $this->verificationDeliveries[0]['code'];
        $key = 'login_admin_old-admin@example.test';

        $this->postJson('/admin/login', $credentials)
            ->assertOk()->assertJsonPath('msg', '验证码不能为空');
        foreach ([0, true, [$code], $code, '000000'] as $invalid) {
            $this->postJson('/admin/login', $credentials + ['code' => $invalid])
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码错误');
            $this->assertSame($code, Cache::get($key));
            $this->assertFalse(session()->has('ADMIN_ID'));
        }

        $submission = $credentials + ['code' => (string) $code];
        $lock = Cache::lock($key.':lock', 10);
        $this->assertTrue($lock->get());
        try {
            $this->postJson('/admin/login', $submission)
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码错误');
            $this->assertSame($code, Cache::get($key));
            $this->assertFalse(session()->has('ADMIN_ID'));
        } finally {
            $lock->release();
        }

        $this->postJson('/admin/login', $submission)->assertOk()->assertJsonPath('status', 200);
        $this->assertNull(Cache::get($key));
        $this->postJson('/admin/logout')->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/admin/login', $submission)
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '验证码错误');
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public static function invalidVerificationCredentials(): array
    {
        return [
            'unknown account' => [['username' => 'unknown', 'password' => self::PASSWORD]],
            'wrong password' => [['username' => 'old-admin', 'password' => 'wrong-password']],
            'missing mailbox' => [['username' => 'no-mail', 'password' => self::PASSWORD]],
            'missing credentials' => [[]],
            'non-scalar username' => [['username' => ['old-admin'], 'password' => self::PASSWORD]],
            'non-scalar password' => [['username' => 'old-admin', 'password' => [self::PASSWORD]]],
        ];
    }

    #[DataProvider('invalidVerificationCredentials')]
    public function test_login_verification_send_uses_one_credential_failure_response(array $input): void
    {
        $this->createSchema('option');
        $this->seedOldAdmins();
        DB::table('user')->insert([
            'id' => 9, 'user_login' => 'no-mail', 'user_email' => '', 'user_pass' => cmf_password(self::PASSWORD),
        ]);

        $this->postJson('/admin/second_verify_send', ['action' => 'login'] + $input)
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误，验证码发送失败']);

        $this->assertSame([], $this->verificationDeliveries);
        $this->assertNull(Cache::get('login_admin_old-admin@example.test'));
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public function test_login_verification_send_requires_and_consumes_the_admin_captcha(): void
    {
        $this->createSchema('option');
        $this->seedOldAdmins();
        foreach (['captcha_trigger_mode' => 'always', CaptchaManager::ADMIN => '1'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        $input = ['action' => 'login', 'username' => 'old-admin', 'password' => self::PASSWORD];
        $this->postJson('/admin/second_verify_send', $input)->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('require_captcha', true);
        $this->assertSame([], $this->verificationDeliveries);

        $challenge = $this->withCredentials()->getJson('/admin/verify?format=json')->assertOk()->assertJsonPath('data.required', true);
        $cookie = $challenge->getCookie(config('session.cookie'), decrypt: false);
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
        $code = $GLOBALS['code'];
        $this->postJson('/admin/second_verify_send', $input + ['captcha' => $code])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertCount(1, $this->verificationDeliveries);
        $this->assertFalse(captcha_check($code, CaptchaManager::ADMIN));
        $this->assertFalse(session()->has('ADMIN_ID'));
    }

    public function test_login_verification_send_shares_threshold_failures_with_login(): void
    {
        $this->createSchema('option');
        $this->seedOldAdmins();
        foreach (['captcha_trigger_mode' => 'threshold', 'captcha_threshold' => '2', CaptchaManager::ADMIN => '1'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        $input = ['action' => 'login', 'username' => 'old-admin', 'password' => 'wrong-password'];

        $this->postJson('/admin/second_verify_send', $input)->assertJsonPath('status', 400)->assertJsonMissingPath('require_captcha');
        $this->postJson('/admin/second_verify_send', $input)->assertJsonPath('require_captcha', true);
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => self::PASSWORD])
            ->assertJsonPath('status', 400)->assertJsonPath('require_captcha', true)->assertJsonPath('msg', '图形验证码有误');

        $this->assertSame(2, Cache::get('admin_user_login_error_num_old-admin'));
        $this->assertSame([], $this->verificationDeliveries);
    }

    public function test_login_verification_send_honors_the_shared_login_attempt_limit(): void
    {
        $this->createSchema('option');
        $this->seedOldAdmins();
        $input = ['action' => 'login', 'username' => 'old-admin', 'password' => 'wrong-password'];
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/admin/second_verify_send', $input)->assertJsonPath('status', 400);
        }

        $this->postJson('/admin/second_verify_send', array_replace($input, ['password' => self::PASSWORD]))
            ->assertExactJson(['status' => 400, 'msg' => '账号或密码错误，验证码发送失败']);
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => self::PASSWORD])
            ->assertJsonPath('status', 400)->assertJsonPath('msg', lang('ADMIN_USER_DISABLE'));
        $this->assertDatabaseHas('blacklist', ['username' => 'old-admin']);
        $this->assertSame([], $this->verificationDeliveries);
    }

    public static function historicalDiscountStates(): array
    {
        return [
            'conversion pending' => [false, 20, 15],
            'old combined conversion already ran' => [true, 80, 85],
        ];
    }

    #[DataProvider('historicalDiscountStates')]
    public function test_explicit_maintenance_keeps_old_grants_and_applies_pending_pricing_conversion_once(
        bool $discountConverted,
        int $discount,
        int $promotion
    ): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->seedOldAdmins();
        $this->seedPluginRules();
        DB::table('configuration')->where('setting', 'updatebates')->update(['value' => $discountConverted ? '1' : '0']);
        DB::table('configuration')->where('setting', 'updatepromobates')->delete();
        Schema::create('user_product_bates', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('type');
            $table->integer('bates');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('value');
        });
        DB::table('user_product_bates')->insert([
            ['id' => 1, 'type' => 1, 'bates' => $discount],
            ['id' => 2, 'type' => 2, 'bates' => 25],
        ]);
        DB::table('promo_code')->insert([
            ['id' => 1, 'type' => 'percent', 'value' => $promotion],
            ['id' => 2, 'type' => 'fixed', 'value' => 30],
        ]);
        DB::table('menus')->insert([
            ['id' => 17, 'name' => '自定义导航', 'type' => 1],
            ['id' => 53, 'name' => '默认导航', 'type' => 1],
        ]);
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 17]);
        $originalGrants = DB::table('auth_access')->orderBy('rule_id')->get()->all();

        for ($run = 0; $run < 2; $run++) {
            $exitCode = Artisan::call('zjmf:apply-legacy-login-updates');
            $this->assertSame(0, $exitCode, Artisan::output());
            $this->assertSame([80, 25], DB::table('user_product_bates')->orderBy('id')->pluck('bates')->all());
            $this->assertSame([85, 30], DB::table('promo_code')->orderBy('id')->pluck('value')->all());
            $this->assertDatabaseHas('configuration', ['setting' => 'updatebates', 'value' => '1']);
            $this->assertDatabaseHas('configuration', ['setting' => 'updatepromobates', 'value' => '1']);
            $this->assertSame(['https://admin.example.test/admin/plugins', 'https://admin.example.test/admin/plugins'],
                DB::table('auth_rule')->whereIn('id', [2041, 2042])->orderBy('id')->pluck('url')->all());
            $this->assertSame([17, 53], DB::table('menus')->orderBy('id')->pluck('id')->all());
            $this->assertDatabaseHas('menu_active', ['type' => 'client', 'menuid' => 17]);
            $this->assertEquals($originalGrants, DB::table('auth_access')->orderBy('rule_id')->get()->all());
        }

        $this->assertSame([10, 11], $this->ruleIds($this->login('old-support')->json('data.rule')));
    }

    private function login(string $username): TestResponse
    {
        $response = $this->postJson('/admin/login', [
            'username' => $username, 'password' => self::PASSWORD, 'captcha' => '',
        ]);
        $response->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.user.user_login', $username);
        $id = DB::table('user')->where('user_login', $username)->value('id');
        $this->assertSame($id, session('ADMIN_ID'));
        $this->assertDatabaseHas('user_token', ['user_id' => $id, 'token' => session('token')]);

        return $response;
    }

    private function installFreshAdmin(): void
    {
        $base = $this->app->basePath();
        $databasePath = database_path();
        $isolatedBase = sys_get_temp_dir().'/zjmf-admin-login-'.bin2hex(random_bytes(8));
        File::makeDirectory($isolatedBase);
        $this->app->setBasePath($isolatedBase);
        $this->app->useDatabasePath($databasePath);
        try {
            $this->assertSame(0, Artisan::call('zjmf:install', [
                '--admin' => 'fresh-admin',
                '--password' => self::PASSWORD,
                '--email' => 'fresh-admin@example.test',
                '--no-interaction' => true,
            ]), Artisan::output());
            $this->assertFileExists($isolatedBase.'/data/install.lock');
        } finally {
            $this->app->setBasePath($base);
            $this->app->useDatabasePath($databasePath);
            File::deleteDirectory($isolatedBase);
        }
    }

    private function seedMenuRules(bool $withMenuMetadata = true): void
    {
        foreach ([
            [10, 0, 'clients', '客户', '', 1, ''],
            [11, 10, 'app\\admin\\controller\\UserManageController::clientList', '客户列表', '/customer-list', 1, '{"EN":"Customers"}'],
            [12, 11, 'app\\admin\\controller\\UserManageController::edit', '编辑客户', '', 0, ''],
            [13, 11, 'app\\admin\\controller\\UserManageController::delete', '删除客户', '', 0, ''],
            [20, 0, 'finance', '财务', '', 1, ''],
            [21, 20, 'app\\admin\\controller\\InvoiceController::invoiceList', '账单列表', '/bill-management', 1, ''],
        ] as [$id, $pid, $name, $title, $url, $display, $languageMap]) {
            $rule = [
                'id' => $id, 'pid' => $pid, 'name' => $name, 'title' => $title, 'url' => $url,
                'is_display' => $display,
            ];
            if ($withMenuMetadata) {
                $rule['language_map'] = $languageMap;
            }
            DB::table('auth_rule')->insert($rule);
        }
    }

    private function seedOldAdmins(): void
    {
        DB::table('role')->insert([
            ['id' => 1, 'name' => 'Old administrator', 'auth_role' => '10,11,12,13,20,21'],
            ['id' => 3, 'name' => 'Support', 'auth_role' => '10,11,12'],
        ]);
        foreach ([1 => ['old-admin', 1], 7 => ['old-support', 3]] as $id => [$login, $role]) {
            DB::table('user')->insert([
                'id' => $id, 'user_login' => $login, 'user_nickname' => $login, 'user_email' => $login.'@example.test',
                'user_pass' => cmf_password(self::PASSWORD), 'language' => 'EN',
            ]);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $role]);
        }
        foreach (DB::table('auth_rule')->whereIn('id', [10, 11, 12])->get() as $rule) {
            DB::table('auth_access')->insert([
                'role_id' => 3, 'rule_id' => $rule->id, 'rule_name' => $rule->name,
            ]);
        }
    }

    private function seedPluginRules(): void
    {
        foreach ([2041 => 'index', 2042 => 'details'] as $id => $action) {
            DB::table('auth_rule')->insert([
                'id' => $id, 'pid' => 0, 'name' => 'app\\admin\\controller\\ViewPluginsController::'.$action,
                'title' => '插件中心', 'url' => 'https://previous.example.test/plugins',
                'is_display' => 0, 'language_map' => '',
            ]);
        }
    }

    private function ruleIds(array $rules, string $children = 'list'): array
    {
        $ids = [];
        foreach ($rules as $rule) {
            $ids[] = $rule['id'];
            array_push($ids, ...$this->ruleIds($rule[$children] ?? [], $children));
        }

        return $ids;
    }

    private function createSchema(string $optionsTable, bool $withMenuMetadata = true): void
    {
        Schema::create($optionsTable, function (Blueprint $table): void {
            $table->increments('id');
            $table->string('option_name');
            $table->text('option_value');
            $table->integer('autoload')->default(1);
        });
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting')->primary();
            $table->text('value');
            $table->integer('create_time')->default(0);
            $table->integer('update_time')->default(0);
        });
        Schema::create('certifi_log', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
        });
        Schema::create('credit', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('aff_refund');
        });
        foreach ($this->settings as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }

        Schema::create('user', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['user_login', 'user_email', 'user_pass', 'user_nickname', 'language', 'last_login_ip'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['user_type', 'user_status'] as $column) {
                $table->integer($column)->default(1);
            }
            foreach (['create_time', 'last_login_time', 'last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('user_token', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->string('device_type');
            $table->string('token');
            $table->integer('expire_time');
            $table->integer('create_time');
        });
        Schema::create('admin_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['admin_username', 'ipaddress', 'sessionid', 'port'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['logintime', 'lastvisit', 'logouttime'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('user_tastes', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->text('preferences');
        });
        Schema::create('role', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->string('remark')->default('');
            $table->string('auth_role')->default('');
            $table->integer('status')->default(1);
            foreach (['parent_id', 'create_time', 'update_time', 'list_order'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('auth_rule', function (Blueprint $table) use ($withMenuMetadata): void {
            $table->increments('id');
            $table->integer('pid');
            $table->integer('status')->default(1);
            $table->integer('is_display');
            foreach (['name', 'title', 'app', 'type'] as $column) {
                $table->string($column)->default('');
            }
            $table->string('url')->nullable();
            if ($withMenuMetadata) {
                $table->integer('order')->default(0);
                $table->text('language_map')->nullable();
            }
        });
        Schema::create('auth_access', function (Blueprint $table): void {
            $table->integer('role_id');
            $table->integer('rule_id');
            $table->string('rule_name');
        });
        Schema::create('blacklist', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->integer('create_time');
            $table->integer('ip');
            $table->integer('type')->default(1);
        });
        Schema::create('message_template', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('sms_operator');
        });
        DB::table('message_template')->insert(['sms_operator' => 'smsbao']);
        Schema::create('product_first_groups', fn (Blueprint $table) => $table->increments('id'));
        DB::table('product_first_groups')->insert(['id' => 1]);
        Schema::create('menus', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('name');
            $table->integer('type');
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type')->primary();
            $table->integer('menuid');
        });
    }
}
