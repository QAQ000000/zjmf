<?php

namespace Tests\Feature;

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
        yield 'v1' => ['/v1'];
    }

    #[DataProvider('prefixes')]
    public function test_phone_binding_saves_current_client_and_rejects_repeat(string $prefix): void
    {
        Cache::put('verification_code_bind_phone86'.self::PHONE, self::CODE, 600);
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
            'status' => 400, 'msg' => 'You have bound this phone number, no need to repeat the operation',
        ]);
        $this->assertDatabaseCount('activity_log', 1);
    }

    #[DataProvider('prefixes')]
    public function test_phone_binding_rejects_occupied_number_and_invalid_codes(string $prefix): void
    {
        $data = ['phone_code' => '86', 'phone' => self::PHONE, 'code' => self::CODE];
        Cache::put('verification_code_bind_phone86'.self::OTHER_PHONE, self::CODE, 600);
        $this->putJson($prefix.'/phone_bind', array_replace($data, ['phone' => self::OTHER_PHONE]))
            ->assertOk()->assertExactJson(['status' => 400, 'msg' => 'The mobile phone number has been bound by others']);
        $this->putJson($prefix.'/phone_bind', $data)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Verification code has expired']);
        Cache::put('verification_code_bind_phone86'.self::PHONE, '482037', 600);
        $this->putJson($prefix.'/phone_bind', $data)->assertOk()
            ->assertExactJson(['status' => 400, 'msg' => 'Verification code error']);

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
            'status' => 200, 'msg' => 'Mailbox modified successfully', 'data' => ['id' => 7, 'email' => $replacement],
        ]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'email' => $replacement]);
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
