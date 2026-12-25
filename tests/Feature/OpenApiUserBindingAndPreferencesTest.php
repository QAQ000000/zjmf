<?php

namespace Tests\Feature;

use App\Services\Clients\PhoneBindingVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiUserBindingAndPreferencesTest extends TestCase
{
    use ProductEditDatabase;

    private const PHONE = '13900000007';
    private const OTHER_PHONE = '13900000008';
    private const EMAIL = 'bind@example.invalid';
    private const CODE = '482036';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('array', config('cache.default'));
        $this->createProductEditTables([
            'activity_log', 'clients', 'configuration', 'email_templates', 'hook_plugin', 'plugin', 'wechat_user',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi_binding_fixture'],
            ['setting' => 'email_operator', 'value' => ''],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Binding fixture', 'email' => '', 'phonenumber' => '', 'status' => 1, 'marketing_emails_opt_in' => 1],
            ['id' => 8, 'username' => 'Other fixture', 'email' => 'other@example.invalid', 'phonenumber' => self::OTHER_PHONE, 'status' => 1, 'marketing_emails_opt_in' => 1],
        ]);
        DB::table('email_templates')->insert([
            'name' => '邮箱绑定通知', 'language' => '', 'disabled' => 0, 'subject' => 'Binding notice', 'message' => '{EPW_ACCOUNT}',
        ]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Binding fixture']));
        $this->withoutExceptionHandling();
    }

    public static function prefixes(): iterable
    {
        yield 'OpenAPI' => ['/openapi'];
    }

    #[DataProvider('prefixes')]
    public function test_phone_binding_saves_current_client_and_rejects_repeat(string $prefix): void
    {
        $this->assertTrue(app(PhoneBindingVerification::class)->issue(7, 'openapi-bind', ['area' => '86', 'phone' => self::PHONE], self::CODE));
        $data = ['phone_code' => '86', 'phone' => self::PHONE, 'code' => self::CODE];

        $this->putJson($prefix.'/phone_bind', $data)->assertOk()->assertExactJson([
            'status' => 200, 'msg' => lang('SUCCESS MESSAGE'),
        ]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'phonenumber' => self::PHONE, 'phone_code' => '86']);
        $this->assertStringEndsWith(
            sprintf(home_system_lang()['User_home_bind_phone_handle_success'], '139****0007'),
            DB::table('activity_log')->where('uid', 7)->value('description'),
        );

        $this->putJson($prefix.'/phone_bind', $data)->assertOk()->assertExactJson([
            'status' => 400, 'msg' => 'Please use the phone change workflow for a bound account',
        ]);
        $this->assertDatabaseCount('activity_log', 1);
    }

    #[DataProvider('prefixes')]
    public function test_phone_binding_rejects_occupied_number_and_invalid_codes(string $prefix): void
    {
        $data = ['phone_code' => '86', 'phone' => self::PHONE, 'code' => self::CODE];
        $this->assertTrue(app(PhoneBindingVerification::class)->issue(7, 'openapi-bind', ['area' => '86', 'phone' => self::OTHER_PHONE], self::CODE));
        $this->putJson($prefix.'/phone_bind', array_replace($data, ['phone' => self::OTHER_PHONE]))
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => 'Please enter an available phone number']);
        $this->putJson($prefix.'/phone_bind', $data)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Verification code error or expired']);
        $this->assertTrue(app(PhoneBindingVerification::class)->issue(7, 'openapi-bind', ['area' => '86', 'phone' => self::PHONE], '482037'));
        $this->putJson($prefix.'/phone_bind', $data)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Verification code error or expired']);

        $this->assertDatabaseHas('clients', ['id' => 7, 'phonenumber' => '']);
        $this->assertDatabaseHas('clients', ['id' => 8, 'phonenumber' => self::OTHER_PHONE]);
        $this->assertDatabaseEmpty('activity_log');
    }

    #[DataProvider('prefixes')]
    public function test_email_binding_saves_current_client_and_rejects_repeat(string $prefix): void
    {
        $data = ['email' => self::EMAIL, 'code' => self::CODE];
        Cache::put('verification_code_bind_email'.self::EMAIL, self::CODE, 600);
        $this->putJson($prefix.'/email_bind', $data)->assertOk()->assertExactJson([
            'status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'data' => ['id' => 7, 'email' => self::EMAIL],
        ]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => self::EMAIL]);
        $this->assertStringEndsWith(
            sprintf(home_system_lang()['User_home_bind_email_handle_success'], substr_replace(self::EMAIL, '****', 3, 4)),
            DB::table('activity_log')->where('uid', 7)->value('description'),
        );

        $this->putJson($prefix.'/email_bind', $data)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => lang('ERROR MESSAGE')]);
        $this->assertDatabaseCount('activity_log', 1);

        $replacement = 'replace@example.invalid';
        Cache::put('verification_code_bind_email'.$replacement, self::CODE, 600);
        $this->putJson($prefix.'/email_bind', ['email' => $replacement, 'code' => self::CODE])->assertOk()->assertExactJson([
            'status' => 400, 'msg' => 'Please use the email change workflow for a bound account',
        ]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => self::EMAIL]);
        $this->assertFalse(Cache::has('verification_code_bind_email'.self::EMAIL));
        $this->assertDatabaseCount('activity_log', 1);
        $this->assertDatabaseHas('clients', ['id' => 8, 'email' => 'other@example.invalid']);
    }

    #[DataProvider('prefixes')]
    public function test_email_binding_rejects_missing_or_incorrect_code(string $prefix): void
    {
        $data = ['email' => self::EMAIL, 'code' => self::CODE];
        $error = ['status' => 400, 'msg' => 'Verification code error or expired'];
        $this->putJson($prefix.'/email_bind', $data)->assertOk()->assertExactJson($error);
        Cache::put('verification_code_bind_email'.self::EMAIL, '482037', 600);
        $this->putJson($prefix.'/email_bind', $data)->assertOk()->assertExactJson($error);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => '']);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_secondary_verification_uses_the_authenticated_account_and_action_regardless_of_id(): void
    {
        foreach (['second_verify_home' => '1', 'second_verify_action_home' => 'phoneBind,emailBind,login_notice',
            'second_verify_action_home_type' => 'email'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        DB::table('clients')->where('id', 7)->update(['second_verify' => 1, 'email' => self::EMAIL, 'email_remind' => 0]);
        Cache::put('verification_successother@example.invalid', self::CODE, 300);
        foreach (['phone_bind', 'email_bind', 'login_notice'] as $route) {
            foreach ([[], ['id' => 0], ['id' => 8, 'uid' => 8]] as $params) {
                $this->putJson('/openapi/'.$route, $params + ['type' => 'email', 'status' => 1])->assertOk()
                    ->assertJsonPath('status', 400)->assertJsonPath('data.second_verify.0.name', 'email');
            }
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'email_remind' => 0]);
        Cache::put('verification_code_second_email'.self::EMAIL, self::CODE, 300);
        $this->postJson('/openapi/second_verify', ['account' => self::EMAIL, 'code' => self::CODE])->assertJsonPath('status', 200);
        $this->putJson('/openapi/login_notice', ['type' => 'email', 'status' => 1])->assertJsonPath('status', 200);
        $this->putJson('/openapi/login_notice', ['type' => 'email', 'status' => 0])->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email_remind' => 1]);
    }

    public function test_email_binding_checks_target_ownership_and_limits_code_attempts(): void
    {
        $email = 'other@example.invalid';
        Cache::put('verification_code_bind_email'.$email, self::CODE, 300);
        $this->putJson('/openapi/email_bind', ['email' => $email, 'code' => self::CODE])->assertJsonPath('status', 400);
        Cache::put('verification_code_bind_email'.self::EMAIL, self::CODE, 300);
        foreach ([true, '000001', '000002', '000003', '000004', '000005', self::CODE] as $code) {
            $this->putJson('/openapi/email_bind', ['email' => self::EMAIL, 'code' => $code])->assertJsonPath('status', 400);
        }
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => '']);
        $this->assertDatabaseEmpty('activity_log');
    }

    public function test_home_first_binding_saves_the_verified_email_only_once(): void
    {
        Cache::put('bind_email'.self::EMAIL, self::CODE, 300);
        $data = ['uid' => 8, 'email' => self::EMAIL, 'code' => self::CODE];
        $this->postJson('/bind_email_handle', $data)->assertJsonPath('status', 200);
        $this->assertFalse(Cache::has('bind_email'.self::EMAIL));
        $this->postJson('/bind_email_handle', $data)->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => self::EMAIL]);
        $this->assertDatabaseHas('clients', ['id' => 8, 'email' => 'other@example.invalid']);
    }

    public function test_home_first_binding_cannot_replace_email_and_change_requires_both_codes_in_one_session(): void
    {
        DB::table('clients')->where('id', 7)->update(['email' => self::EMAIL]);
        $this->withCredentials()->withSession([])->withCookie(config('session.cookie'), session()->getId());
        $email = 'new@example.invalid';
        Cache::put('bind_email'.$email, self::CODE, 300);
        $this->postJson('/bind_email_handle', ['email' => $email, 'code' => self::CODE])->assertJsonPath('status', 400);
        Cache::put('ori_email_'.self::EMAIL, self::CODE, 300);
        $original = ['type' => 1, 'email' => self::EMAIL, 'code' => self::CODE];
        $this->postJson('/change_email_handle', $original)->assertJsonPath('status', 200);
        $this->postJson('/change_email_handle', $original)->assertJsonPath('status', 400);
        $approval = Cache::get('email_change_7_status');
        $key = 'new_email_'.$approval['nonce'].'_'.$email;
        Cache::put($key, '542067', 300);
        $next = ['type' => 2, 'email' => $email, 'code' => '542067'];
        $this->withCookie(config('session.cookie'), str_repeat('x', 40));
        $this->postJson('/change_email_handle', $next)->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => self::EMAIL]);
        $this->withCookie(config('session.cookie'), $approval['session']);
        $this->postJson('/change_email_handle', $next)->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => $email]);
        $this->assertFalse(Cache::has('email_change_7_status'));
        $this->assertFalse(Cache::has($key));
        $this->postJson('/change_email_handle', $next)->assertJsonPath('status', 400);
    }

    #[DataProvider('prefixes')]
    public function test_marketing_preference_is_updated_only_when_supplied_and_valid(string $prefix): void
    {
        $url = $prefix.'/user';
        $success = ['status' => 200, 'msg' => 'Modify member information successfully'];
        foreach (['0', 1, 0, '1'] as $preference) {
            $this->postJson($url, ['marketing_emails_opt_in' => $preference])->assertOk()->assertExactJson($success);
            $this->assertDatabaseHas('clients', ['id' => 7, 'marketing_emails_opt_in' => (int) $preference]);
        }

        $this->postJson($url, ['username' => 'Updated fixture'])->assertOk()->assertExactJson($success);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated fixture', 'marketing_emails_opt_in' => 1]);

        foreach ([2, '2', null, false, ''] as $invalid) {
            $this->postJson($url, ['marketing_emails_opt_in' => $invalid, 'username' => 'Rejected fixture'])
                ->assertOk()->assertExactJson(['status' => 400, 'msg' => 'Accept marketing messages can only be 1 or 0']);
            $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Updated fixture', 'marketing_emails_opt_in' => 1]);
        }
        $this->getJson($url)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.client.marketing_emails_opt_in', 1);
    }
}
