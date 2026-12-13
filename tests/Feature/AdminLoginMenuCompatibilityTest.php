<?php

namespace Tests\Feature;

use App\Services\Captcha\CaptchaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\AdminLoginMenuFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class AdminLoginMenuCompatibilityTest extends TestCase
{
    use AdminLoginMenuFixture;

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

        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertIsolatedTestDatabase();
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
        $this->prepareMigrationDependencies();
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
        $allRules = DB::table('auth_rule')->orderBy('id')->pluck('id')->all();
        $this->assertDatabaseHas('role', ['id' => 1, 'auth_role' => implode(',', $allRules)]);

        $newSystemRules = DB::table('auth_rule')->whereIn('url', ['/runtime-status', '/agent-integration'])->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $newSystemRules);
        $login = $this->login('fresh-admin');
        $this->assertSame([10, 11, 20, 21, 30, 31, ...$newSystemRules, 2110, 2112, $newRules[0]], $this->ruleIds($login->json('data.rule')));
        $login->assertJsonPath('data.rule.0.url', '/customer-list')
            ->assertJsonPath('data.rule.0.list.0.title', '客户列表');

        $navigation = $this->getJson('/admin/system/systemauthrulelanguage?languagesys=EN');
        $navigation->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.list.0.title', '客户列表');
        $this->assertSame([10, 11, 20, 21, 30, 31, ...$newSystemRules, 2110, 2112, $newRules[0]], $this->ruleIds($navigation->json('data')));
    }

    public function test_migrated_database_keeps_assigned_menus_and_button_permissions(): void
    {
        $this->createSchema('option');
        $this->seedMenuRules();
        $this->prepareMigrationDependencies();
        $this->seedOldAdmins();
        DB::table('auth_rule')->where('id', 10)->update(['order' => 5]);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->assertDatabaseHas('auth_rule', ['id' => 10, 'order' => 5]);
        $this->assertDatabaseHas('auth_rule', ['id' => 11, 'language_map' => '{"EN":"Customers"}']);

        $restricted = $this->login('old-support');
        $this->assertSame([10, 11], $this->ruleIds($restricted->json('data.rule')));
        $restricted->assertJsonPath('data.rule.0.list.0.title', 'Customers');

        $this->app['session.store']->flush();
        $newSystemRules = DB::table('auth_rule')->whereIn('url', ['/runtime-status', '/agent-integration'])->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $newSystemRules);
        $runtimeRefresh = DB::table('auth_rule')->where('pid', $newSystemRules[0])->value('id');
        $super = $this->login('old-admin');
        $this->assertSame([20, 21, 30, 31, ...$newSystemRules, 10, 11], $this->ruleIds($super->json('data.rule')));
        $this->getJson('/admin/system/systemauthrulelanguage?languagesys=CN')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.2.list.0.title', '客户列表');

        $permissions = $this->getJson('/admin/rbac/3')
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('user.0.user_login', 'old-support');

        $this->assertEqualsCanonicalizing([10, 11, 12], $permissions->json('auth_select'));
        $this->assertEqualsCanonicalizing([10, 11, 12, 13, 20, 21, 30, 31, ...$newSystemRules, $runtimeRefresh], $this->ruleIds($permissions->json('auths'), 'sublevel'));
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
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => '账号或密码错误']);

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

        $this->assertNull(Cache::get('admin_user_login_error_num_old-admin'));
        $this->assertDatabaseCount('blacklist', 0);
        $this->assertSame([], $this->verificationDeliveries);
    }

    public function test_login_verification_send_honors_the_shared_login_attempt_limit(): void
    {
        $this->createSchema('option');
        $this->seedOldAdmins();
        updateConfiguration('admin_login_pair_limit', '4');
        $input = ['action' => 'login', 'username' => 'old-admin', 'password' => 'wrong-password'];
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/admin/second_verify_send', $input)->assertJsonPath('status', 400);
        }

        $this->postJson('/admin/second_verify_send', array_replace($input, ['password' => self::PASSWORD]))
            ->assertJsonPath('status', 400)->assertJsonPath('retry_after', 300);
        $this->postJson('/admin/login', ['username' => 'old-admin', 'password' => self::PASSWORD])
            ->assertJsonPath('status', 400)->assertJsonPath('retry_after', 300);
        $this->assertDatabaseCount('blacklist', 0);
        $this->assertNull(Cache::get('admin_user_disable_login_key_old-admin'));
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

}
