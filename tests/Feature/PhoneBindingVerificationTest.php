<?php

namespace Tests\Feature;

use App\Jobs\SendSmsJob;
use App\Services\Clients\PhoneBindingVerification;
use App\Services\Logic\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PhoneBindingVerificationTest extends TestCase
{
    use ProductEditDatabase;

    private const ORIGINAL = '13800000001';
    private const NEW_PHONE = '13800000009';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'clients', 'user', 'contacts', 'activity_log', 'admin_log', 'sendmsglimit', 'option']);
        foreach (['captcha_trigger_mode' => 'off', 'is_captcha' => '0', 'contract_open' => '1',
            'shd_allow_sms_send' => '1', 'shd_allow_sms_send_queue' => '1',
            'cookie_clientarea_nmae' => 'phone-binding-fixture'] as $key => $setting) {
            updateConfiguration($key, $setting);
        }
        DB::table('clients')->insert([
            ['id' => 7, 'status' => 1, 'username' => 'Fixture', 'phone_code' => '+86', 'phonenumber' => '', 'email' => 'fixture@example.invalid'],
            ['id' => 8, 'status' => 1, 'username' => 'Other', 'phone_code' => '', 'phonenumber' => '', 'email' => 'other@example.invalid'],
        ]);
        Queue::fake();
        $this->withCredentials()->withSession([])->withCookie(config('session.cookie'), session()->getId());
        $this->withHeader('User-Agent', 'Mozilla/5.0');
        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 7, 'username' => 'Fixture']));
        $this->withoutExceptionHandling();
    }

    public function test_home_changes_a_number_after_both_codes_are_verified(): void
    {
        DB::table('clients')->where('id', 7)->update(['phonenumber' => self::ORIGINAL]);
        $new = ['type' => 2, 'phone_code' => '+86', 'tel' => self::NEW_PHONE];
        $this->postJson('/bind_phone_code', $new)->assertJsonPath('status', 400);
        $this->postJson('/bind_phone_code', ['type' => 1])->assertJsonPath('status', 200);
        $oldCode = $this->queuedCode(self::ORIGINAL);
        $rejected = $this->postJson('/bind_phone_change', ['type' => 1, 'code' => 'wrong']);
        $rejected->assertExactJson(['status' => 400, 'msg' => '验证码错误或已过期']);
        $this->postJson('/bind_phone_change', ['type' => 1, 'code' => $oldCode])->assertJsonPath('status', 200);
        $this->postJson('/bind_phone_change', ['type' => 1, 'code' => $oldCode])->assertJsonPath('status', 400);
        $verifiedSession = session()->getId();
        $this->withCookie(config('session.cookie'), str_repeat('x', 40));
        $this->postJson('/bind_phone_code', $new)->assertJsonPath('status', 400);
        $this->withCookie(config('session.cookie'), $verifiedSession);
        $this->postJson('/bind_phone_code', $new)->assertJsonPath('status', 200);
        $newCode = $this->queuedCode(self::NEW_PHONE);
        $this->postJson('/bind_phone_change', $new + ['code' => $newCode])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 7, 'phonenumber' => self::NEW_PHONE, 'phone_code' => '86']);
        $this->postJson('/bind_phone_change', $new + ['code' => $newCode])->assertJsonPath('status', 400);
    }

    public function test_first_binding_applies_only_to_an_unbound_account_in_both_apis(): void
    {
        $phone = ['phone_code' => '+86', 'phone' => self::NEW_PHONE];
        $this->postJson('/openapi/code', ['action' => 'bind_phone', 'type' => 'phone', 'account' => self::NEW_PHONE])->assertJsonPath('status', 200);
        $payload = $phone + ['code' => $this->queuedCode(self::NEW_PHONE)];
        $this->postJson('/bind_phone_handle', $payload)->assertJsonPath('status', 400);
        $this->putJson('/openapi/phone_bind', $payload)->assertJsonPath('status', 200);
        $this->putJson('/openapi/phone_bind', $payload)->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'phonenumber' => self::NEW_PHONE]);

        $this->postJson('/bind_phone', ['phone_code' => '86', 'phone' => self::ORIGINAL])->assertJsonPath('status', 400);
        $this->postJson('/bind_phone_handle', ['phone_code' => '86', 'phone' => self::ORIGINAL, 'code' => '123456'])->assertJsonPath('status', 400);
        Queue::assertPushed(SendSmsJob::class, 1);

        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 8, 'username' => 'Other']));
        $home = ['phone_code' => '86', 'phone' => self::ORIGINAL];
        $this->postJson('/bind_phone', $home)->assertJsonPath('status', 200);
        $this->postJson('/bind_phone_handle', $home + ['code' => $this->queuedCode(self::ORIGINAL)])->assertJsonPath('status', 200);
        $this->assertDatabaseHas('clients', ['id' => 8, 'phonenumber' => self::ORIGINAL, 'phone_code' => '86']);
    }

    public function test_verification_limits_failures_and_binds_the_code_to_the_customer_and_number(): void
    {
        $verification = app(PhoneBindingVerification::class);
        $number = ['area' => '86', 'phone' => self::NEW_PHONE];
        $verification->issue(7, 'home-bind', $number, '123456');
        $this->assertFalse($verification->consume(8, 'home-bind', $number, '123456'));
        $this->assertFalse($verification->consume(7, 'home-bind', ['area' => '1', 'phone' => self::NEW_PHONE], '123456'));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->assertFalse($verification->consume(7, 'home-bind', $number, 'wrong'));
        }
        $this->assertFalse($verification->consume(7, 'home-bind', $number, '123456'));
    }

    public function test_the_worker_excludes_verification_secrets_from_sms_logs(): void
    {
        $this->createProductEditTables(['message_template', 'message_template_link', 'message_log']);
        DB::table('message_template')->insert(['id' => 7, 'template_id' => 'fixture-id', 'sms_operator' => 'fixture',
            'range_type' => 0, 'title' => 'Fixture', 'content' => 'A code is {code}', 'remark' => '', 'status' => 2,
            'create_time' => 0, 'update_time' => 0]);
        DB::table('message_template_link')->insert(['sms_temp_id' => 7, 'range_type' => 0, 'type' => 8, 'sms_operator' => 'fixture']);
        $sms = $this->partialMock(Sms::class);
        $sms->shouldReceive('getSmsOperator')->with(0)->andReturn('fixture');
        $sms->shouldReceive('send')->once()->andReturnUsing(function ($template, $parameters): array {
            $this->assertSame(123456, $parameters['code']);
            return ['status' => 'error', 'msg' => 'Provider echoed 123456', 'content' => 'A code is 123456'];
        });
        Log::spy();
        $sent = (new SendSmsJob(['type' => 8, 'phone' => self::NEW_PHONE, 'uid' => 7,
            'param' => ['code' => 123456], 'sensitive' => true]))->deliver();
        $this->assertFalse($sent);
        $log = DB::table('message_log')->sole();
        $this->assertSame('[]', $log->params);
        $this->assertSame('A code is {code}', $log->content);
        $this->assertStringNotContainsString('123456', $log->fail_reason);
        Log::shouldNotHaveReceived('info');
    }

    public function test_contract_updates_can_keep_existing_account_contacts(): void
    {
        $sameContacts = ['phonenumber' => '', 'email' => 'fixture@example.invalid'];
        $this->postJson('/contract/base_info', ['address1' => 'Contract address'] + $sameContacts)->assertJsonPath('status', 200);
        $this->postJson('/contract/base_info', ['address1' => 'Updated address'])->assertJsonPath('status', 200);
        $this->postJson('/contract/base_info', ['address1' => 'Rejected', 'phonenumber' => self::NEW_PHONE])->assertJsonPath('status', 400);
        $this->postJson('/contract/base_info', ['address1' => 'Rejected', 'email' => 'replacement@example.invalid'])->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'address1' => 'Updated address'] + $sameContacts);
    }

    private function queuedCode(string $number): int
    {
        $message = Queue::pushed(SendSmsJob::class, fn (SendSmsJob $job) => $job->payload['phone'] === $number)->sole();
        $this->assertTrue($message->payload['sensitive']);

        return $message->payload['param']['code'];
    }
}
