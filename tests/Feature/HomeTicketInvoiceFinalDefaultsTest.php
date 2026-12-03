<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\TicketController;
use App\Http\LegacyRequest;
use App\Services\Logic\ClientNotifications;
use App\Services\PluginManager;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeTicketInvoiceFinalDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'host', 'products', 'orders', 'user',
            'ticket', 'ticket_reply', 'ticket_department', 'ticket_department_admin', 'ticket_status',
            'ticket_deliver', 'ticket_deliver_products', 'ticket_deliver_department', 'ticket_department_upstream',
            'customfields', 'customfieldsvalues', 'invoices', 'invoice_items', 'accounts', 'credit',
            'activity_log', 'plugin', 'hook_plugin',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'ticket_invoice_defaults_fixture'],
            ['setting' => 'nologin_send_ticket', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            ['id' => 1, 'username' => 'Unrelated first client', 'email' => 'first@example.test', 'currency' => 1, 'status' => 1],
            ['id' => 7, 'username' => 'Owned client', 'email' => 'owned@example.test', 'currency' => 1, 'status' => 1],
            ['id' => 9, 'username' => 'Other client', 'email' => 'other@example.test', 'currency' => 1, 'status' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('ticket_department')->insert(['id' => 5, 'name' => 'Fixture department', 'hidden' => 0, 'only_reg_client' => 0]);
        DB::table('ticket_status')->insert(['id' => 1, 'title' => 'Open']);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        $this->mock(ClientNotifications::class)->shouldReceive('smsRecipient')->andReturn(false);
        // Isolate only the HTTP notification transport; exercise ticket creation,
        // records, ownership checks and local log writes without an outbound POST.
        eval('namespace App\\Http\\Controllers\\Home; function asyncCurlMulti($data, $timeout = 5) { return ["status" => 200]; }');
        $key = str_repeat('final-ticket-invoice-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $jwt = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Owned client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1'], $key, 'HS256');
        Cache::put('client_user_login_token_'.$jwt, 7);
        $this->withHeader('Authorization', 'JWT '.$jwt);
        $this->withoutExceptionHandling();
    }

    public static function emptyDepartments(): array
    {
        return [[''], ['?depart_id='], ['?depart_id=0'], ['?depart_id=999']];
    }

    #[DataProvider('emptyDepartments')]
    public function test_custom_field_lookup_keeps_an_empty_result_for_an_unspecified_or_empty_department(string $query): void
    {
        $this->getJson('/ticket/get_custom'.$query)->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data', []);
    }

    public function test_custom_field_lookup_keeps_dropdown_choices_and_hides_admin_only_fields(): void
    {
        DB::table('customfields')->insert([
            ['id' => 11, 'relid' => 5, 'type' => 'ticket', 'fieldname' => 'Region', 'fieldtype' => 'dropdown', 'fieldoptions' => 'A,B', 'adminonly' => 0],
            ['id' => 12, 'relid' => 5, 'type' => 'ticket', 'fieldname' => 'Internal', 'fieldtype' => 'text', 'fieldoptions' => '', 'adminonly' => 1],
        ]);
        $this->getJson('/ticket/get_custom?depart_id=5')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 11)->assertJsonPath('data.0.child', ['A', 'B']);
    }

    public function test_ticket_page_uses_the_authenticated_customer_instead_of_the_first_customer(): void
    {
        $this->getJson('/ticket/ticket_page?uid=9')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.user_info.username', 'Owned client')->assertJsonPath('data.user_info.email', 'owned@example.test');
    }

    public static function serviceInputs(): array
    {
        return ['missing' => [[], 0], 'zero' => [['service' => 0], 0],
            'owned' => [['service' => 51], 51], 'foreign' => [['service' => 52, 'uid' => 9, 'id' => 51], 0]];
    }

    #[DataProvider('serviceInputs')]
    public function test_ticket_creation_defaults_optional_service_and_retains_its_customer_scope(array $extra, int $service): void
    {
        DB::table('host')->insert([['id' => 51, 'uid' => 7], ['id' => 52, 'uid' => 9]]);

        $response = $this->postJson('/ticket/create', $extra + ['dptid' => 5, 'title' => 'Fixture request', 'content' => 'Fixture body'])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonStructure(['data' => ['tid', 'c']]);

        $ticket = DB::table('ticket')->sole();
        $this->assertSame(7, $ticket->uid);
        $this->assertSame($service, (int) $ticket->service);
        $this->assertSame('medium', $ticket->priority);
        $this->assertSame('Fixture request', $ticket->title);
        $this->assertSame((string) $ticket->tid, (string) $response->json('data.tid'));
    }

    public function test_missing_required_custom_field_returns_its_validation_error_without_creating_a_ticket(): void
    {
        DB::table('customfields')->insert(['id' => 11, 'relid' => 5, 'type' => 'ticket', 'required' => 1, 'fieldname' => 'Reference']);
        $this->postJson('/ticket/create', ['dptid' => 5, 'title' => 'Fixture request', 'content' => 'Fixture body'])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', 'Reference不能为空');
        $this->assertSame(0, DB::table('ticket')->count());
    }

    public static function invalidTicketReferences(): array
    {
        return [[''], ['?tid='], ['?tid=999'], ['?tid=720002&uid=9']];
    }

    #[DataProvider('invalidTicketReferences')]
    public function test_missing_or_foreign_ticket_reference_is_rejected_without_marking_the_ticket_read(string $query): void
    {
        DB::table('ticket')->insert(['id' => 72, 'tid' => 720002, 'uid' => 9, 'dptid' => 5, 'client_unread' => 1]);
        $this->getJson('/ticket/detail'.$query)->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', 'ID错误');
        $this->assertSame(1, DB::table('ticket')->where('id', 72)->value('client_unread'));
    }

    public function test_owned_ticket_detail_still_marks_only_the_owned_ticket_read(): void
    {
        DB::table('ticket')->insert([
            ['id' => 71, 'tid' => 710001, 'uid' => 7, 'dptid' => 5, 'client_unread' => 1, 'title' => 'Owned ticket', 'priority' => 'medium', 'status' => 1],
            ['id' => 72, 'tid' => 720002, 'uid' => 9, 'dptid' => 5, 'client_unread' => 1, 'title' => 'Other ticket', 'priority' => 'medium', 'status' => 1],
        ]);
        DB::table('ticket_reply')->insert(['id' => 81, 'tid' => 71, 'uid' => 7, 'content' => 'Reply body']);
        DB::table('ticket')->insert(['id' => 74, 'tid' => 740004, 'uid' => 7, 'dptid' => 5, 'merged_ticket_id' => 71, 'content' => 'Merged body']);
        $this->getJson('/ticket/detail?tid=710001&uid=9')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.ticket.title', 'Owned ticket')->assertJsonPath('data.ticket.priority', '中')
            ->assertJsonPath('data.list.0.content', '')->assertJsonCount(3, 'data.list');
        $this->assertSame(0, DB::table('ticket')->where('id', 71)->value('client_unread'));
        $this->assertSame(1, DB::table('ticket')->where('id', 72)->value('client_unread'));
    }

    public static function guestCodes(): array
    {
        return [[''], ['&c='], ['&c=incorrect']];
    }

    #[DataProvider('guestCodes')]
    public function test_guest_ticket_requires_its_challenge_even_when_guest_tickets_are_enabled(string $query): void
    {
        DB::table('ticket')->insert(['id' => 73, 'tid' => 730003, 'uid' => 0, 'dptid' => 5, 'c' => 'correct', 'client_unread' => 1]);
        // The API route requires a login. Exercise the retained guest controller
        // branch directly because legacy SSR callers also invoke this method.
        $request = LegacyRequest::create('/ticket/detail?tid=730003'.$query, 'GET');
        $request->attributes->set('uid', 0);
        $this->app->instance('request', $request);
        $result = (new TicketController())->ticketDetail(new \think\Request($request));
        $data = is_array($result) ? $result : $result->getData(true);
        $this->assertSame(406, $data['status']);
        $this->assertSame('ID错误', $data['msg']);
        $this->assertSame(1, DB::table('ticket')->where('id', 73)->value('client_unread'));
    }

    public function test_guest_compatibility_branch_does_not_relax_the_http_api_login_requirement(): void
    {
        $this->withHeader('Authorization', '')->getJson('/ticket/detail?tid=730003&c=correct&uid=7')
            ->assertOk()->assertJsonPath('status', 405);
    }

    public function test_disabled_guest_access_keeps_its_existing_permission_error_before_parameter_checks(): void
    {
        DB::table('configuration')->where('setting', 'nologin_send_ticket')->update(['value' => '0']);
        $request = LegacyRequest::create('/ticket/detail', 'GET');
        $request->attributes->set('uid', 0);
        $this->app->instance('request', $request);
        $result = (new TicketController())->ticketDetail(new \think\Request($request));
        $data = is_array($result) ? $result : $result->getData(true);
        $this->assertSame(406, $data['status']);
        $this->assertSame('没有权限', $data['msg']);
    }

    public static function ticketContents(): array
    {
        return [[null, ''], ['', ''], ["\r\n", ''], ["First\r\n\r\nSecond", '<p>First</p><p>Second</p>']];
    }

    #[DataProvider('ticketContents')]
    public function test_ticket_content_handles_empty_legacy_text_and_keeps_its_existing_paragraph_format(?string $content, string $expected): void
    {
        $this->assertSame($expected, ticketContent($content));
    }

    public static function invalidInvoiceReferences(): array
    {
        return [[''], ['?id='], ['?id=0'], ['?id=999'], ['?id=72&uid=9']];
    }

    #[DataProvider('invalidInvoiceReferences')]
    public function test_invoice_detail_requires_an_existing_owned_invoice(string $query): void
    {
        DB::table('invoices')->insert(['id' => 72, 'uid' => 9, 'total' => '13.55']);
        $this->getJson('/get_invoices_detail'.$query)->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', '账单不存在');
        $this->assertEquals('13.55', DB::table('invoices')->where('id', 72)->value('total'));
    }

    public function test_invoice_detail_keeps_owned_amounts_and_unknown_status_labels_safe(): void
    {
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'legacy_unknown', 'subtotal' => '13.55', 'total' => '10.30']);
        $response = $this->getJson('/get_invoices_detail?id=71&uid=9')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.detail.username', 'Owned client')->assertJsonPath('data.detail.status_zh', '')
            ->assertJsonPath('data.detail.credit', '3.25');
        $this->assertEquals('13.55', $response->json('data.detail.subtotal'));
        $this->assertEquals('10.30', $response->json('data.detail.total'));
    }

    public function test_recharge_record_maps_the_projected_type_value_without_exposing_other_customers_accounts(): void
    {
        DB::table('invoices')->insert([
            ['id' => 71, 'uid' => 7, 'type' => 'recharge'],
            ['id' => 72, 'uid' => 9, 'type' => 'recharge'],
            ['id' => 73, 'uid' => 7, 'type' => 'product'],
        ]);
        DB::table('accounts')->insert([
            ['id' => 81, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '13.55', 'gateway' => 'fixture_gateway'],
            ['id' => 82, 'uid' => 9, 'invoice_id' => 72, 'amount_in' => '21.25', 'gateway' => 'other_gateway'],
            ['id' => 83, 'uid' => 7, 'invoice_id' => 73, 'amount_in' => '19.00', 'gateway' => 'product_gateway'],
        ]);
        $response = $this->getJson('/recharge_record?uid=9')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 1)->assertJsonCount(1, 'data.accounts')
            ->assertJsonPath('data.accounts.0.id', 81)->assertJsonPath('data.accounts.0.type_zh', config('invoice_type.recharge'))
            ->assertJsonPath('data.currency.prefix', '¥');
        $this->assertEquals('13.55', $response->json('data.accounts.0.amount_in'));
        $this->assertArrayNotHasKey('type', $response->json('data.accounts.0'));
    }

    public function test_recharge_record_missing_dictionary_entry_uses_an_empty_label_without_changing_the_amount(): void
    {
        config(['invoice_type' => []]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'type' => 'recharge']);
        DB::table('accounts')->insert(['id' => 81, 'uid' => 7, 'invoice_id' => 71, 'amount_in' => '13.55']);
        $response = $this->getJson('/recharge_record')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.accounts.0.type_zh', '');
        $this->assertEquals('13.55', $response->json('data.accounts.0.amount_in'));
    }
}
