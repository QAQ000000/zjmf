<?php

namespace Tests\Feature;

use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class LegacyBulkNotificationCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['clients', 'configuration', 'host', 'message_log', 'message_template', 'message_template_link']);
        DB::table('clients')->insert([
            ['id' => 7, 'email' => 'fixture@example.invalid', 'phone_code' => '86', 'phonenumber' => '13800138000'],
            ['id' => 8, 'email' => 'other@example.invalid', 'phone_code' => '86', 'phonenumber' => '13800138001'],
            ['id' => 9, 'email' => '', 'phone_code' => '86', 'phonenumber' => ''],
        ]);
        DB::table('host')->insert([['id' => 11, 'uid' => 7], ['id' => 12, 'uid' => 8], ['id' => 13, 'uid' => 9]]);
        DB::table('message_template')->insert([
            'id' => 31, 'template_id' => 'fixture-code', 'content' => 'Fixture template',
        ]);
    }

    public static function storedTemplates(): iterable
    {
        yield 'stored template content' => ['msgid_31', '', 'fixture-code', 'Fixture template'];
        yield 'explicit content takes precedence' => ['msgid_31', 'Rendered text', 'fixture-code', 'Rendered text'];
        yield 'deleted template' => ['msgid_999', '', '', ''];
        yield 'old identifier without the optional template ID' => ['msgid', '', '', ''];
        yield 'missing binding with rendered content' => ['9', 'Rendered text', '', 'Rendered text'];
        yield 'missing binding without rendered content' => ['9', '', '', ''];
    }

    #[DataProvider('storedTemplates')]
    public function test_sms_log_keeps_content_and_codes_when_template_or_binding_is_missing(
        string $type, string $content, string $expectedCode, string $expectedContent
    ): void {
        (new Sms())->sms_log($type, 0, '13800138000', ['field' => 'value'], 7, 0, 1, 0, 'Fixture failure', $content);

        $this->assertDatabaseHas('message_log', [
            'uid' => 7, 'template_code' => $expectedCode, 'content' => $expectedContent,
            'status' => 0, 'is_admin' => 1, 'fail_reason' => 'Fixture failure',
        ]);
    }

    public function test_missing_marketing_template_logs_a_failed_send(): void
    {
        $sms = $this->partialMock(Sms::class);
        $sms->shouldNotReceive('send');
        $result = $sms->sendSmsForMarerkingFinal('13800138000', 999, [], false, 7, 0, true);

        $this->assertSame(400, $result['status']);
        $this->assertDatabaseHas('message_log', [
            'uid' => 7, 'template_code' => '', 'content' => '', 'status' => 0, 'fail_reason' => $result['msg'],
        ]);
    }

    public function test_bulk_sms_sends_only_to_existing_client_host_pairs_with_a_mobile(): void
    {
        $this->mock(Sms::class)->shouldReceive('sendSmsBefore')->once()->with(
            ['id' => 7, 'host_id' => 11, 'mobile' => '8613800138000'],
            'clients_and_host', 31, ['sms_operator' => 'fixture'], 'fixture', false, 0,
        )->andReturn(['status' => 200]);

        $this->postBulkNotification('async_sms_message', ['msgid' => 31, 'template' => ['sms_operator' => 'fixture']]);
    }

    public function test_bulk_email_sends_only_to_existing_client_host_pairs_with_an_email(): void
    {
        $this->createProductEditTables(['products', 'orders', 'invoices', 'invoice_items']);
        DB::table('products')->insert(['id' => 21, 'name' => 'Fixture product']);
        DB::table('orders')->insert(['id' => 31, 'invoiceid' => 41]);
        DB::table('invoices')->insert(['id' => 41, 'uid' => 7]);
        DB::table('invoice_items')->insert(['invoice_id' => 41, 'uid' => 7, 'rel_id' => 11, 'type' => 'host']);
        DB::table('host')->where('id', 11)->update(['productid' => 21, 'domain' => 'fixture.example.invalid']);

        $email = $this->partialMock(Email::class);
        $email->shouldReceive('sendEmailDiy')->once()->with(
            7, 'Fixture subject', 'Fixture product / fixture.example.invalid / 31 / []', [], 'general', false, '', '', 0,
        );

        $this->postBulkNotification('async_email_message', [
            'email_message' => '{PRODUCT_NAME} / {HOSTNAME} / {ORDER_ID} / [{INVOICE_ID}]',
            'email_subject' => 'Fixture subject', 'email_attachments' => [],
        ]);
    }

    private function postBulkNotification(string $endpoint, array $payload): void
    {
        $payload += [
            'clients' => '7,7:,7:500,777:11,7:12,9:13,7:11', 'send_type' => 'clients_and_host',
            'batch_num' => 100, 'delay_time' => 0,
        ];
        ksort($payload);
        $token = 'fixture-bulk-notification-token';
        \think\facade\Cache::set(md5(json_encode($payload)), $token, 60);

        $this->postJson('/admin/'.$endpoint, $payload + ['token' => $token, 'sign' => legacyAsyncPayloadSign($payload)])
            ->assertOk();
    }
}
