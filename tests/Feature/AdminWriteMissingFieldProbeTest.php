<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

/** Admin write endpoints must reject a missing required field, never answer 500. */
final class AdminWriteMissingFieldProbeTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access',
            'clients', 'clients_track_record', 'clients_track_remark', 'invoices', 'currencies',
            'ticket_department', 'ticket_status', 'ticket_deliver', 'ticket_deliver_department', 'ticket_deliver_products',
            'products', 'product_config_options', 'product_config_options_sub', 'product_config_options_links',
            'admin_log', 'activity_log',
            'host', 'nav_group', 'knowledge_base', 'knowledge_base_tags', 'servers', 'dcim_servers',
            'dcim_flow_packet', 'email_templates', 'client_groups', 'cancel_reason', 'blacklist', 'plugin',
            'server_groups', 'product_config_groups', 'user_product_groups', 'user_products', 'promo_code',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_login' => 'fixture-admin', 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'name' => 'Super admin', 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => '1']);
        $this->withoutMiddleware(\App\Http\Middleware\PreventBrowserRequestForgery::class);
    }

    public static function missingFieldWrites(): iterable
    {
        yield 'recharge invoice without amount' => ['POST', '/admin/add_recharge_invoice/1', []];
        yield 'manual invoice without uid' => ['POST', '/admin/add_user_invoice', []];
        yield 'track record without uid' => ['POST', '/admin/add_record_log', []];
        yield 'track remark without id' => ['POST', '/admin/add_remark_log', []];
        yield 'ticket delivery without departments' => ['POST', '/admin/add_ticket_deliver', []];
        yield 'advanced option condition without config' => ['POST', '/admin/advanced_options/addcondition', []];
        yield 'advanced option result without id' => ['POST', '/admin/advanced_options/addresult', []];
        // Deleting a nonexistent row is a successful no-op in the legacy contract; only 500 is wrong.
        yield 'delete condition without id' => ['DELETE', '/admin/advanced_options/deletecondition', [], [200]];
        yield 'delete result without id' => ['DELETE', '/admin/advanced_options/deleteresult', [], [200]];
        // Probe-classified A routes: a missing request key is a guarded read or an explicit rejection.
        yield 'edit affiliate ladder without id' => ['POST', '/admin/aff/edit_affladder', [], [400]];
        yield 'product affiliate save without product' => ['POST', '/admin/aff/productaffi_post', [], [400]];
        yield 'user affiliate save without uid' => ['POST', '/admin/aff/useraffi_post', [], [400]];
        yield 'alipay certification without certifi_select' => ['PUT', '/admin/certifi_alipay', [], [400]];
        yield 'create client group without name' => ['POST', '/admin/client_group', [], [406]];
        yield 'delete hosts without hostid' => ['DELETE', '/admin/clients_services/host', [], [400]];
        yield 'host save without hostid' => ['POST', '/admin/clients_services/info', [], [406]];
        yield 'search client without keyword' => ['POST', '/admin/clients_services/searchclient', [], [200]];
        yield 'certification setting without certifi_select' => ['POST', '/admin/config_certifi/setting', [], [400]];
        yield 'affiliate setting without affiliate_enabled' => ['POST', '/admin/config_general/affiliate', [], [400]];
        yield 'post affiliate setting without affiliate_enabled' => ['POST', '/admin/config_general/postaffiliate', [], [400]];
        yield 'api setting without allow_resource_api' => ['POST', '/admin/config_general/apiconfig', [], [400]];
        yield 'buy product setting without order_page_style' => ['POST', '/admin/config_general/buy_product', [], [400]];
        yield 'buy product alias setting without order_page_style' => ['POST', '/admin/config_general/buyproduct', [], [400]];
        yield 'navigation order without id' => ['POST', '/admin/config_general/navgrouporder', [], [200]];
        yield 'product group save without data' => ['POST', '/admin/config_general/productgroup', [], [200]];
        yield 'send email test without email' => ['POST', '/admin/config_general/send_email', [], [400]];
        yield 'support setting without switches' => ['POST', '/admin/config_general/support', [], [400]];
        yield 'sms test without phone' => ['POST', '/admin/config_message/send_sms', [], [400]];
        yield 'message template test without id' => ['POST', '/admin/config_message/test_message_template', [], [400]];
        yield 'contract setting without contract_number' => ['POST', '/admin/contract/setting', [], [400]];
        yield 'edit flow packet without id' => ['PUT', '/admin/dcim/flowpacket', [], [400]];
        yield 'edit cloud server without id' => ['PUT', '/admin/dcimcloud/server', [], [400]];
        yield 'delete download file without id' => ['DELETE', '/admin/downloads/file', [], [406]];
        yield 'upload user file without uid' => ['POST', '/admin/downloads/uploaduserfile', [], [400]];
        yield 'delete user file without id' => ['DELETE', '/admin/downloads/userfile', [], [406]];
        yield 'edit server without type' => ['POST', '/admin/edit_servers_post', [], [400]];
        yield 'edit stock without id' => ['POST', '/admin/edit_stock', [], [400]];
        yield 'create email template without type' => ['POST', '/admin/email_template/create_template_post', [], [400]];
        yield 'disable email language without language' => ['POST', '/admin/email_template/disabled', [], [400]];
        yield 'toggle email template without id' => ['POST', '/admin/email_template/disabled_template', [], [400]];
        yield 'add email language without language' => ['POST', '/admin/email_template/manage_language_post', [], [400]];
        yield 'switch mail operator without operator' => ['POST', '/admin/email_template/operator_switch', [], [400]];
        yield 'server module groups without modules' => ['POST', '/admin/get_modules_group', [], [400]];
        yield 'duplicate invoice without ids' => ['POST', '/admin/invoice/duplicate', [], [400]];
        yield 'knowledge base tags without tag' => ['POST', '/admin/knowledge_base/tags_list', [], [200]];
        // Probe-classified B routes: a missing row is a business rejection before reading columns.
        yield 'delete missing client group' => ['DELETE', '/admin/client_group/1', [], [406]];
        yield 'delete missing cancellation reason' => ['DELETE', '/admin/del_reason', [], [400]];
        yield 'edit role without id' => ['POST', '/admin/rbac/edit', [], [400]];
        yield 'remove blacklist row without id' => ['POST', '/admin/user/remove_black_list', [], [400]];
        yield 'toggle plugin without id' => ['POST', '/admin/pl_toggle', [], [400]];
        yield 'save cancellation reasons without lists' => ['POST', '/admin/request_cancel_reason_post', [], [200]];
        yield 'add server without module' => ['POST', '/admin/servers_add_post', [], [400]];
        yield 'create option group without products' => ['POST', '/admin/options/create_groups_post', [], [200, 400]];
        yield 'create discount group without products' => ['POST', '/admin/product/add_productgroup', [], [400]];
        yield 'create promotion without dates' => ['POST', '/admin/add_promo_code', ['code' => 'MISSING-DATES', 'value' => '1'], [200]];
        yield 'save promotion without id' => ['POST', '/admin/save_promo_code', ['code' => 'MISSING-ID'], [400]];
        yield 'add ticket department without description' => ['POST', '/admin/add_ticket_department', ['name' => 'Missing description'], [200]];
        yield 'add ticket status without color' => ['POST', '/admin/add_ticket_status', ['title' => 'Missing color', 'order' => 1], [200]];
        yield 'add currency with unrelated array input' => ['POST', '/admin/currency/add_currency', [
            'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'format' => 1, 'rate' => 1, 'extra' => [],
        ], [200]];
        yield 'edit currency with unrelated array input' => ['POST', '/admin/currency/edit_currency_post', [
            'id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'format' => 1, 'rate' => 1, 'extra' => [],
        ], [200]];
        yield 'duplicate option group with unrelated array input' => ['POST', '/admin/options/duplicate_groups_post', [
            'gid' => 0, 'extra' => [],
        ], [400]];
        yield 'delete missing product option' => ['DELETE', '/admin/options/delete_options/999999', [], [400]];
        yield 'delete missing product suboption' => ['DELETE', '/admin/options/delete_sub_options/999999', [], [400]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingFieldWrites')]
    public function test_missing_required_field_returns_a_business_error(string $method, string $url, array $payload, array $business = [400, 406]): void
    {
        $response = $this->json($method, $url, $payload);

        $this->assertNotSame(500, $response->status(), $method.' '.$url.' must not answer 500: '.$response->getContent());
        $body = json_decode($response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertContains((int) ($body['status'] ?? 0), $business, $method.' '.$url.' must not answer 500');
    }

    public static function settingsMissingFieldWrites(): iterable
    {
        yield 'affiliate settings' => ['POST', '/admin/config_general/affiliate', ['affiliate_enabled' => '1'], [400]];
        yield 'post affiliate settings' => ['POST', '/admin/config_general/postaffiliate', ['affiliate_enabled' => '1'], [400]];
        yield 'api settings' => ['POST', '/admin/config_general/apiconfig', ['allow_resource_api' => '1'], [400]];
        yield 'buy product settings' => ['POST', '/admin/config_general/buy_product', ['order_page_style' => 'area'], [400]];
        yield 'buy product alias settings' => ['POST', '/admin/config_general/buyproduct', ['order_page_style' => 'area'], [400]];
        yield 'support settings' => ['POST', '/admin/config_general/support', [
            'nologin_send_ticket' => '1', 'evaluate_ticket' => '1', 'ticket_reply_order' => 'desc', 'dl_incl_product' => '1',
        ], [400]];
        yield 'contract settings' => ['POST', '/admin/contract/setting', ['contract_number' => '12'], [400]];
        yield 'mail operator setting' => ['POST', '/admin/email_template/operator_switch', ['email_operator' => 'smtp'], [400]];
        yield 'certification settings' => ['POST', '/admin/config_certifi/setting', ['certifi_select' => 'artificial'], [400]];
        yield 'alipay certification settings' => ['PUT', '/admin/certifi_alipay', ['certifi_select' => 'artificial'], [400]];
    }

    #[DataProvider('settingsMissingFieldWrites')]
    public function test_settings_save_without_required_keys_keeps_the_current_configuration(string $method, string $url, array $seed, array $business): void
    {
        foreach ($seed as $setting => $value) {
            DB::table('configuration')->insert(['setting' => $setting, 'value' => $value]);
        }
        $before = DB::table('configuration')->pluck('value', 'setting')->all();

        $response = $this->json($method, $url, []);

        $this->assertNotSame(500, $response->status(), $method.' '.$url.' must not answer 500');
        $body = json_decode($response->getContent(), true);
        $this->assertIsArray($body);
        $this->assertContains((int) ($body['status'] ?? 0), $business, $method.' '.$url.' must reject the incomplete form');
        $this->assertSame($before, DB::table('configuration')->pluck('value', 'setting')->all(),
            $method.' '.$url.' must not replace existing configuration with defaults');
    }

    public static function asyncEndpoints(): array
    {
        return array_map(static fn (string $endpoint) => [$endpoint], [
            'async', 'async_create', 'async_email_message', 'async_sms', 'async_sms_message', 'async_system_message',
        ]);
    }

    #[DataProvider('asyncEndpoints')]
    public function test_async_callback_without_signature_exits_before_business_handling(string $endpoint): void
    {
        $process = new Process([
            PHP_BINARY, dirname(__DIR__).'/Fixtures/admin_write_missing_async.php', $endpoint,
        ], dirname(__DIR__, 2), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
        ]);
        $process->setTimeout(20);
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
        $this->assertSame('fail', $process->getOutput());
        $this->assertSame('', $process->getErrorOutput());
    }
}
