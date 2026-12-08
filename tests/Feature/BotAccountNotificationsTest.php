<?php

namespace Tests\Feature;

use App\Jobs\SendBotJob;
use App\Services\Bots\BotAccountNotifications;
use App\Services\Logic\Email;
use app\home\model\ClientsModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\BotNotificationFixture;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotAccountNotificationsTest extends TestCase
{
    use BotNotificationFixture;

    private const PASSWORD = 'Fixture-login-password';

    protected function setUp(): void
    {
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        parent::setUp();
        $this->createBotNotificationFixture();
        $this->createProductEditTables(['activity_log', 'nav_group', 'nav_group_user', 'blacklist',
            'admin_log', 'role', 'role_user', 'auth_rule', 'auth_access', 'user_token', 'user_tastes', 'option']);
        config(['database.authcode' => 'fixture-auth-code']);
        foreach (['cookie_clientarea_nmae' => 'bots_login_fixture', 'allow_login_email' => '1',
            'is_captcha' => '0', 'second_verify_home' => '1', 'second_verify_action_home' => 'login'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->where('id', 7)->update(['password' => cmf_password(self::PASSWORD),
            'email' => 'owner@example.invalid', 'phonenumber' => '13800000007', 'second_verify' => 1,
            'email_remind' => 0, 'is_login_sms_reminder' => 0]);
        DB::table('user')->where('id', 1)->update(['user_pass' => cmf_password(self::PASSWORD),
            'user_email' => 'admin@example.invalid', 'language' => 'CN']);
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"security":true}']);
        DB::table('bot_bindings')->insert(['channel_id' => $this->channelId, 'owner_type' => 'admin', 'owner_id' => 1,
            'external_id' => '2001', 'chat_id' => '2001', 'display_name' => 'Admin', 'preferences' => '{"security":true}',
            'created_at' => time(), 'updated_at' => time()]);
        foreach ([['general', '登录提醒', '{USERNAME}|{LOGIN_DATA_TIME}|{ACTION_IP}'],
            ['admin', '【管理员】登录提醒', '{ADMIN_ACCOUNT_NAME}|{ADMIN_LOGIN_DATA_TIME}|{ADMIN_ACTION_IP}'],
            ['admin', '【管理员】登录失败提醒', '{ADMIN_ACCOUNT_NAME}|{ADMIN_ACTION_IP}|{DESCRIPTION}']] as [$type, $name, $message]) {
            DB::table('email_templates')->updateOrInsert(['type' => $type, 'name' => $name, 'language' => ''],
                ['subject' => $name, 'message' => $message, 'disabled' => 1, 'bot_disabled' => 0]);
        }
        Queue::fake();
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();
    }

    public function test_real_home_login_waits_for_second_verification_and_ignores_email_and_sms_preferences(): void
    {
        $model = new ClientsModel();
        $credentials = ['id' => 7, 'password' => self::PASSWORD, 'code' => ''];
        $this->assertSame(400, $model->idVerify($credentials)->getData(true)['status']);
        $this->assertDatabaseCount('bot_deliveries', 0);
        session_write_close();
        tp_cache('login_7', '246810', 300);
        $credentials['code'] = '111111';
        $this->assertSame(400, $model->idVerify($credentials)->getData(true)['status']);
        $this->assertDatabaseCount('bot_deliveries', 0);
        session_write_close();
        $credentials['code'] = '246810';
        $this->assertSame(200, $model->idVerify($credentials)->getData(true)['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame('client', $row->owner_type);
        $this->assertSame(7, $row->owner_id);
        $this->assertSame('security', $row->category);
        $this->assertStringContainsString('测试客户', Crypt::decryptString($row->content));
        $this->assertStringNotContainsString(self::PASSWORD, Crypt::decryptString($row->content));
        Queue::assertPushed(SendBotJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_real_openapi_human_login_notifies_but_bad_password_does_not(): void
    {
        updateConfiguration('second_verify_home', '0');
        $this->postJson('/openapi/login', ['email' => ['email' => 'owner@example.invalid', 'password' => 'Wrong-password']])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->postJson('/openapi/login', ['email' => ['email' => 'owner@example.invalid', 'password' => self::PASSWORD]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame('登录提醒', DB::table('bot_deliveries')->sole()->template_name);
        Http::assertNothingSent();
    }

    public function test_real_oauth_account_login_notifies_its_bound_client_only(): void
    {
        $result = (new ClientsModel())->emailOauth(['id' => 7]);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $this->assertSame('client', DB::table('bot_deliveries')->sole()->owner_type);
        DB::table('bot_deliveries')->delete();
        DB::table('clients')->where('id', 7)->update(['status' => 0]);
        $result = (new ClientsModel())->emailOauth(['id' => 7]);
        $this->assertSame(400, $result->getData(true)['status']);
        $this->assertDatabaseCount('bot_deliveries', 0);
    }

    public function test_real_admin_login_waits_for_second_verification_and_only_notifies_that_administrator(): void
    {
        updateConfiguration('second_verify_admin', '1');
        updateConfiguration('second_verify_action_admin', 'login');
        $input = ['username' => 'admin', 'password' => self::PASSWORD];
        $this->postJson('/admin/login', $input)->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 0);
        Cache::put('login_admin_admin@example.invalid', '246810', 300);
        $this->postJson('/admin/login', $input + ['code' => '111111'])->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->postJson('/admin/login', $input + ['code' => '246810'])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame('admin', $row->owner_type);
        $this->assertSame(1, $row->owner_id);
        $this->assertSame('【管理员】登录提醒', $row->template_name);
        $this->assertStringContainsString('admin', Crypt::decryptString($row->content));
        $this->assertStringNotContainsString(self::PASSWORD, Crypt::decryptString($row->content));
        Http::assertNothingSent();
    }

    public function test_known_admin_password_failure_is_distinct_from_success_and_unknown_account_is_silent(): void
    {
        $this->postJson('/admin/login', ['username' => 'unknown', 'password' => 'Wrong-password'])
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseCount('bot_deliveries', 0);
        $this->postJson('/admin/login', ['username' => 'admin', 'password' => 'Wrong-password'])
            ->assertOk()->assertJsonPath('status', 400);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame('【管理员】登录失败提醒', $row->template_name);
        $this->assertSame('admin', $row->owner_type);
        $this->assertSame(1, $row->owner_id);
        $this->assertStringNotContainsString('Wrong-password', Crypt::decryptString($row->content));
    }

    public function test_event_variables_are_snapshots_and_two_logins_in_one_second_remain_distinct(): void
    {
        $service = app(BotAccountNotifications::class);
        $service->loggedIn('client', 7, '198.51.100.12', 1700000000);
        $service->loggedIn('client', 7, '198.51.100.13', 1700000000);
        $this->assertDatabaseCount('bot_deliveries', 2);
        DB::table('clients')->where('id', 7)->update(['lastloginip' => '203.0.113.4', 'lastlogin' => 1800000000]);
        $text = Crypt::decryptString(DB::table('bot_deliveries')->orderBy('id')->first()->content);
        $this->assertStringContainsString('198.51.100.12', $text);
        $this->assertStringContainsString(date('Y-m-d H:i:s', 1700000000), $text);
        $this->assertStringNotContainsString('203.0.113.4', $text);
    }

    public function test_successful_phone_binding_notifies_without_an_email_and_only_uses_the_trusted_owner(): void
    {
        DB::table('email_templates')->insert(['type' => 'general', 'name' => '邮箱绑定通知',
            'subject' => '绑定{EPW_TYPE}', 'message' => '{USERNAME}|{EPW_TYPE}|{EPW_ACCOUNT}', 'disabled' => 1]);
        request()->merge(['uid' => 7]);
        $this->assertFalse(app(Email::class)->sendEmailBind('', 'bind phone'));
        $this->assertDatabaseCount('bot_deliveries', 0);
        request()->attributes->set('uid', 7);
        $this->assertFalse(app(Email::class)->sendEmailBind('', 'bind phone'));
        $this->assertDatabaseCount('bot_deliveries', 1);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame(7, $row->owner_id);
        $this->assertStringContainsString('13800000007', Crypt::decryptString($row->content));
        $this->assertStringNotContainsString('owner@example.invalid', Crypt::decryptString($row->content));
        Http::assertNothingSent();
    }

    public function test_registration_uses_the_independent_account_preference_and_a_stable_business_occurrence(): void
    {
        DB::table('email_templates')->insert(['type' => 'general', 'name' => '注册成功',
            'subject' => '注册成功', 'message' => '{USERNAME}', 'disabled' => 1]);
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"account":true,"security":false}']);
        app(BotAccountNotifications::class)->registered(7);
        app(BotAccountNotifications::class)->registered(7);
        $this->assertDatabaseCount('bot_deliveries', 1);
        $row = DB::table('bot_deliveries')->sole();
        $this->assertSame('account:registered:7', $row->event_key);
        $this->assertSame('account', $row->category);
        $this->assertSame(7, $row->owner_id);
        Http::assertNothingSent();
    }

    public function test_bound_email_notifies_when_its_mail_template_is_disabled_without_throwing(): void
    {
        DB::table('email_templates')->insert(['type' => 'general', 'name' => '邮箱绑定通知',
            'subject' => '绑定{EPW_TYPE}', 'message' => '{USERNAME}|{EPW_ACCOUNT}', 'disabled' => 1]);
        request()->attributes->set('uid', 7);
        $this->assertFalse(app(Email::class)->sendEmailBind('owner@example.invalid', 'bind email'));
        $this->assertDatabaseCount('bot_deliveries', 1);
        $text = Crypt::decryptString(DB::table('bot_deliveries')->sole()->content);
        $this->assertStringContainsString('owner@example.invalid', $text);
        $this->assertStringContainsString('测试客户', $text);
        Http::assertNothingSent();
    }

    public function test_disabled_security_template_binding_and_resource_accounts_are_silent(): void
    {
        $service = app(BotAccountNotifications::class);
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"security":false}']);
        $service->loggedIn('client', 7, '198.51.100.12');
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['preferences' => '{"security":true}', 'enabled' => 0]);
        $service->loggedIn('client', 7, '198.51.100.12');
        DB::table('bot_bindings')->where('id', $this->bindingId)->update(['enabled' => 1]);
        DB::table('email_templates')->where('name', '登录提醒')->update(['bot_disabled' => 1]);
        $service->loggedIn('client', 7, '198.51.100.12');
        DB::table('email_templates')->where('name', '登录提醒')->update(['bot_disabled' => 0]);
        DB::table('clients')->where('id', 7)->update(['usertype' => 3]);
        $service->loggedIn('client', 7, '198.51.100.12');
        $this->assertDatabaseCount('bot_deliveries', 0);
        Queue::assertNothingPushed();
    }
}
