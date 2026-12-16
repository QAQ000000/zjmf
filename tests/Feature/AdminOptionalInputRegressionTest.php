<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ClientsContactsController;
use App\Http\Controllers\Admin\ClientsServicesController;
use App\Http\Controllers\Admin\ConfigGeneralController;
use App\Http\Controllers\Admin\CreditLimitController;
use App\Http\Controllers\Admin\DownloadsController;
use App\Http\Controllers\Admin\LogRecordController;
use App\Http\Controllers\Admin\SendMessageBatchController;
use App\Http\Controllers\Admin\SendMessageController;
use App\Http\Controllers\Admin\SetController;
use App\Http\Controllers\Admin\UserLevelController;
use App\Http\Controllers\Admin\VoucherController;
use App\Jobs\SendMailJob;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminOptionalInputRegressionTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'contacts', 'email_templates',
            'activity_log', 'admin_log', 'customfields', 'customfieldsvalues', 'clients_level_rule', 'voucher',
            'invoices', 'host', 'currencies', 'downloads', 'email_log',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'fixture-admin']);
        DB::table('clients')->insert(['id' => 7, 'username' => 'fixture-client', 'email' => 'client@example.test']);
        Bus::fake([SendMailJob::class]);
        foreach ([ClientsContactsController::class, ConfigGeneralController::class, SendMessageBatchController::class,
            SendMessageController::class, SetController::class, UserLevelController::class, VoucherController::class,
            ClientsServicesController::class, CreditLimitController::class, DownloadsController::class, LogRecordController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $controller->lang = get_system_langs();
            $this->app->instance($class, $controller);
        }
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_contact_page_rejects_missing_client_id_before_querying(): void
    {
        $this->getJson('/admin/client_contacts/page')->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '客户编号未找到');
    }

    public function test_contact_page_omits_the_optional_contact_id_for_an_empty_client(): void
    {
        $this->getJson('/admin/client_contacts/page?uid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contact_list', []);
    }

    public function test_contact_page_selects_the_first_owned_contact_and_preserves_permissions(): void
    {
        DB::table('contacts')->insert(['id' => 11, 'uid' => 7, 'username' => 'contact', 'email' => 'contact@example.test', 'permissions' => 'products,manageproducts']);
        $this->getJson('/admin/client_contacts/page?uid=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.contactid', 11)->assertJsonPath('data.contact_data.permissions_arr', ['products', 'manageproducts']);
    }

    public static function invalidContacts(): array
    {
        return ['removed contact' => [false], 'contact of another client' => [true]];
    }

    #[DataProvider('invalidContacts')]
    public function test_contact_reads_and_edits_reject_absent_or_unowned_contacts(bool $exists): void
    {
        if ($exists) {
            DB::table('contacts')->insert(['id' => 99, 'uid' => 8, 'email' => 'old@example.test']);
        }
        $this->getJson('/admin/client_contacts/page?uid=7&contactid=99')->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '子账户未找到');
        $this->postJson('/admin/client_contacts/save', ['uid' => 7, 'contactid' => 99, 'email' => 'new@example.test'])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '子账户未找到');
        $this->assertSame($exists ? 'old@example.test' : null, DB::table('contacts')->where('id', 99)->value('email'));
    }

    public function test_contact_save_rejects_missing_required_fields_with_its_validation_message(): void
    {
        $this->postJson('/admin/client_contacts/save', [])->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', '用户id不能为空');
    }

    public function test_new_contact_can_be_saved_with_only_required_fields(): void
    {
        $this->postJson('/admin/client_contacts/save', ['uid' => 7, 'email' => 'contact@example.test'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('contacts', ['uid' => 7, 'email' => 'contact@example.test', 'username' => '',
            'sex' => 0, 'wechat_id' => null, 'generalemails' => 0, 'status' => 0]);
        $this->assertSame(1, DB::table('contacts')->count());
    }

    public function test_editing_a_contact_without_optional_wechat_field_preserves_the_existing_binding(): void
    {
        DB::table('contacts')->insert(['id' => 11, 'uid' => 7, 'email' => 'old@example.test', 'wechat_id' => 42]);
        $this->postJson('/admin/client_contacts/save', ['uid' => 7, 'contactid' => 11, 'email' => 'edited@example.test'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('contacts', ['id' => 11, 'uid' => 7, 'email' => 'edited@example.test', 'wechat_id' => 42]);
    }

    public static function missingContactDeleteKeys(): array
    {
        return ['missing client' => [[], '用户未找到'], 'missing contact' => [['uid' => 7], '子账户未找到']];
    }

    #[DataProvider('missingContactDeleteKeys')]
    public function test_contact_deletion_uses_existing_validation_for_missing_ids(array $payload, string $message): void
    {
        $this->deleteJson('/admin/client_contacts/contact', $payload)->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', $message);
    }

    public function test_email_composer_allows_omitted_template_and_company_configuration(): void
    {
        $this->postJson('/admin/send_message/emailpage', ['type' => 'general', 'selected' => [7]])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.fromname', '')
            ->assertJsonPath('data.fromemail', '')->assertJsonPath('data.clients.0.id', 7)
            ->assertJsonPath('data.email_temp_list', []);
    }

    public static function invalidEmailComposerInputs(): array
    {
        return ['missing type' => [[], '发送类型错误'], 'missing recipients' => [['type' => 'general'], '发送人错误']];
    }

    #[DataProvider('invalidEmailComposerInputs')]
    public function test_email_composer_preserves_required_input_validation(array $payload, string $message): void
    {
        $this->postJson('/admin/send_message/emailpage', $payload)->assertOk()->assertJsonPath('status', 406)
            ->assertJsonPath('msg', $message);
    }

    public function test_send_email_without_optional_addresses_or_attachments_dispatches_a_job(): void
    {
        updateConfiguration('shd_allow_email_send_queue', '1');
        $this->postJson('/admin/send_message/sendemail', ['type' => 'general', 'selected' => [7],
            'fromname' => 'Fixture', 'fromemail' => 'fixture@example.test', 'subject' => 'Fixture mail', 'message' => 'Fixture body'])
            ->assertOk()->assertJsonPath('status', 200);
        Bus::assertDispatched(SendMailJob::class, fn (SendMailJob $job): bool =>
            $job->payload['relid'] === 7 && $job->payload['attachments'] === ''
            && $job->payload['cc'] === '' && $job->payload['bcc'] === ''
            && $job->payload['message'] === 'Fixture body' && $job->payload['admin'] === false);
    }

    public function test_send_email_retains_the_body_and_optional_copy_recipients_in_the_job(): void
    {
        updateConfiguration('shd_allow_email_send_queue', '1');
        $this->postJson('/admin/send_message/sendemail', ['type' => 'general', 'selected' => [7],
            'fromname' => 'Fixture', 'fromemail' => 'fixture@example.test', 'subject' => 'Fixture subject',
            'message' => '<p>Fixture body</p>', 'cc' => 'copy@example.test', 'bcc' => 'blind@example.test'])
            ->assertOk()->assertJsonPath('status', 200);
        Bus::assertDispatched(SendMailJob::class, fn (SendMailJob $job): bool =>
            $job->payload['name'] === 'Fixture subject' && $job->payload['cc'] === 'copy@example.test'
            && $job->payload['bcc'] === 'blind@example.test' && $job->payload['message'] === '<p>Fixture body</p>'
            && $job->payload['admin'] === false && $job->payload['attachments'] === '');
    }

    public function test_send_email_can_save_template_and_deliver_it_via_the_existing_job(): void
    {
        app(\App\Services\System\DriverLifecycleData::class)->ensure();
        $this->createProductEditTables(['plugin']);
        updateConfiguration('shd_allow_email_send_queue', '1');
        updateConfiguration('email_operator', 'Smtp');
        DB::table('plugin')->insert(['name' => 'Smtp', 'module' => 'mail', 'status' => 1, 'config' => '{}']);
        DB::table('email_templates')->insert([
            ['name' => 'Existing English', 'language' => 'English'],
            ['name' => 'Another English template', 'language' => 'English'],
            ['name' => 'Legacy language', 'language' => 'Unconfigured'],
        ]);
        $this->mock(\mail\smtp\SmtpPlugin::class)->shouldReceive('send')->once()
            ->withArgs(fn (array $data): bool => $data['email'] === 'client@example.test'
                && $data['subject'] === 'Delivery subject' && $data['content'] === '<p>Delivery body</p>')
            ->andReturn(['status' => 'success']);

        $this->postJson('/admin/send_message/sendemail', ['type' => 'general', 'selected' => [7],
            'fromname' => 'Fixture', 'fromemail' => 'fixture@example.test', 'subject' => 'Delivery subject',
            'message' => '<p>Delivery body</p>', 'savename' => 'Saved delivery', 'cc' => 'copy@example.test'])
            ->assertOk()->assertJsonPath('status', 200);

        $templates = DB::table('email_templates')->where('name', 'Saved delivery')->orderBy('language')->get();
        $this->assertSame(['', 'English'], $templates->pluck('language')->all());
        foreach ($templates as $template) {
            $this->assertSame('Delivery subject', $template->subject);
            $this->assertSame('<p>Delivery body</p>', $template->message);
            $this->assertSame('fixture@example.test', $template->fromemail);
            $this->assertSame(1, $template->custom);
        }
        $job = Bus::dispatched(SendMailJob::class)->sole();
        $this->assertSame('Saved delivery', $job->payload['name']);
        $this->assertTrue($job->deliver());
        $this->assertDatabaseHas('email_log', ['uid' => 7, 'subject' => 'Delivery subject',
            'to' => 'client@example.test', 'cc' => 'copy@example.test', 'status' => 1, 'is_admin' => 1]);
    }

    public function test_saving_a_template_rolls_back_when_a_language_insert_fails(): void
    {
        DB::table('email_templates')->insert(['name' => 'Existing English', 'language' => 'English']);
        DB::unprepared("CREATE TRIGGER reject_template_translation BEFORE INSERT ON email_templates
            WHEN NEW.name = 'Atomic template' AND NEW.language = 'English'
            BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");

        $this->postJson('/admin/send_message/sendemail', ['type' => 'general', 'selected' => [7],
            'fromname' => 'Fixture', 'fromemail' => 'fixture@example.test', 'subject' => 'Fixture subject',
            'message' => 'Fixture body', 'savename' => 'Atomic template'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '邮件模板保存失败');

        $this->assertDatabaseMissing('email_templates', ['name' => 'Atomic template']);
        Bus::assertNotDispatched(SendMailJob::class);
    }

    public function test_email_template_list_does_not_require_an_unrelated_host_id(): void
    {
        DB::table('email_templates')->insert(['id' => 3, 'type' => 'product', 'name' => 'Product mail', 'language' => '']);
        $this->getJson('/admin/emailtemplate_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('email_list.0.id', 3)->assertJsonPath('email_list.0.name', 'Product mail');
    }

    public static function missingCustomFieldKeys(): array
    {
        return ['no input' => [[]], 'missing type' => [['id' => 5]], 'missing id' => [['type' => 'client']]];
    }

    #[DataProvider('missingCustomFieldKeys')]
    public function test_custom_field_delete_validates_missing_keys_without_deleting_records(array $payload): void
    {
        DB::table('customfields')->insert(['id' => 5, 'type' => 'client', 'fieldname' => 'Fixture']);
        $this->postJson('/admin/del_custom_fields', $payload)->assertOk()->assertJsonPath('status', 406);
        $this->assertDatabaseHas('customfields', ['id' => 5]);
    }

    public function test_level_creation_page_does_not_require_an_existing_rule_id(): void
    {
        $this->getJson('/admin/user_level/levelpage')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.level_rule', []);
    }

    public function test_level_deletion_without_id_rejects_the_request_and_preserves_rules(): void
    {
        DB::table('clients_level_rule')->insert(['id' => 5, 'level_name' => 'Fixture']);
        $this->deleteJson('/admin/user_level/level')->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '规则不存在');
        $this->assertDatabaseHas('clients_level_rule', ['id' => 5]);
    }

    public function test_voucher_details_without_id_return_the_existing_invalid_id_response(): void
    {
        $this->getJson('/admin/voucher/voucherdetail')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_support_configuration_has_defaults_when_records_are_missing(): void
    {
        $this->getJson('/admin/config_general/support_indeuploadFilex')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', ['nologin_send_ticket' => 0, 'ticket_reply_order' => 'asc', 'evaluate_ticket' => 0, 'product_download' => 0]);
    }

    public static function missingBalancePageInputs(): array
    {
        return ['empty' => [[]], 'missing client' => [['invoiceid' => 1]], 'missing invoice' => [['uid' => 7]]];
    }

    #[DataProvider('missingBalancePageInputs')]
    public function test_balance_page_rejects_missing_required_ids(array $input): void
    {
        $this->getJson('/admin/clients_services/apply_credit_page?'.http_build_query($input))->assertOk()
            ->assertJsonPath('status', 400);
    }

    public function test_balance_page_preserves_amounts_and_rejects_a_different_invoice_owner(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => '27.12']);
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'subtotal' => '42.34']);
        $this->getJson('/admin/clients_services/apply_credit_page?invoiceid=101&uid=7')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.total', 42.34)->assertJsonPath('data.credit', 27.12);
        $this->getJson('/admin/clients_services/apply_credit_page?invoiceid=101&uid=8')->assertOk()
            ->assertJsonPath('status', 400);
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '27.12']);
        $this->assertDatabaseHas('invoices', ['id' => 101, 'subtotal' => '42.34']);
    }

    public function test_balance_page_enforces_the_existing_sales_client_scope(): void
    {
        DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'subtotal' => '42.34']);
        $this->app->make(ClientsServicesController::class)->user = ['id' => 2, 'is_sale' => 1, 'only_mine' => 1, 'cat_ownerless' => 0];
        DB::table('clients')->where('id', 7)->update(['sale_id' => 3]);
        $this->getJson('/admin/clients_services/apply_credit_page?invoiceid=101&uid=7')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', lang('NOT_USER_ID'));
        DB::table('clients')->where('id', 7)->update(['sale_id' => 2]);
        $this->getJson('/admin/clients_services/apply_credit_page?invoiceid=101&uid=7')->assertOk()->assertJsonPath('status', 200);
    }

    public function test_refund_page_without_a_host_id_returns_the_existing_invalid_id_response(): void
    {
        $this->getJson('/admin/clients_services/refund_page')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_credit_limit_client_list_without_a_status_filter_returns_real_client_amounts(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => '元']);
        DB::table('clients')->where('id', 7)->update(['currency' => 1, 'credit_limit' => 100]);
        DB::table('invoices')->insert(['uid' => 7, 'type' => 'credit_limit', 'status' => 'Paid', 'total' => '10.00']);
        $this->getJson('/admin/credit_limit/client_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('total', 1)->assertJsonPath('list.0.id', 7)
            ->assertJsonPath('list.0.credit_limit_balance', '100.00')->assertJsonPath('list.0.credit_limit_used', '0.00');
    }

    public function test_credit_limit_client_list_accepts_an_empty_result_without_a_status_filter(): void
    {
        $this->getJson('/admin/credit_limit/client_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('total', 0)->assertJsonPath('list', []);
    }

    public static function unavailableDownloads(): array
    {
        return ['missing id' => ['/admin/downloads/file'], 'deleted record' => ['/admin/downloads/file/id/999']];
    }

    #[DataProvider('unavailableDownloads')]
    public function test_missing_downloads_return_the_existing_resource_missing_response(string $url): void
    {
        $this->getJson($url)->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '资源走丢了');
    }

    public function test_email_log_details_use_the_stored_message_as_the_compatible_content(): void
    {
        DB::table('email_log')->insert(['id' => 5, 'to' => 'client@example.test', 'subject' => 'Fixture subject',
            'message' => '&lt;p&gt;Fixture body&lt;/p&gt;', 'is_admin' => 0, 'uid' => 7]);
        $this->getJson('/admin/log_record/emaildetail/5')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('detail.message', '&lt;p&gt;Fixture body&lt;/p&gt;')
            ->assertJsonPath('detail.content', '<p>Fixture body</p>')->assertJsonPath('detail.username', 'fixture-client');
    }

    public function test_email_log_details_reject_a_deleted_record(): void
    {
        $this->getJson('/admin/log_record/emaildetail/999')->assertOk()->assertJsonPath('status', 400);
    }
}
