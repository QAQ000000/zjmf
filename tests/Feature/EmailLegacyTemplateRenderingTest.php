<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SendMessageBatchController;
use App\Services\Logic\Email;
use App\Services\Notifications\Email\InvoiceMailContext;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class EmailLegacyTemplateRenderingTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'client_groups', 'host', 'products', 'orders',
            'invoices', 'invoice_items', 'servers', 'user', 'ticket', 'email_templates',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'company_name', 'value' => 'Fixture Cloud'],
            ['setting' => 'domain', 'value' => 'https://fixture.example.test'],
            ['setting' => 'system_url', 'value' => 'https://system.example.test'],
            ['setting' => 'logo_url', 'value' => '/logo.png'],
        ]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'Fixture client', 'companyname' => 'Fixture company',
            'email' => 'fixture@example.test', 'groupid' => 3, 'status' => 1,
            'lastlogin' => 1700000000, 'lastloginip' => '192.0.2.7', 'create_time' => 1600000000,
        ]);
        DB::table('client_groups')->insert(['id' => 3, 'group_name' => 'Fixture group']);
        DB::table('products')->insert(['id' => 21, 'name' => 'Fixture product', 'description' => '<b>Product text</b>']);
        DB::table('orders')->insert(['id' => 31, 'invoiceid' => 41, 'amount' => '12.34', 'create_time' => 1700000000]);
        DB::table('invoices')->insert([
            ['id' => 41, 'uid' => 7, 'subtotal' => '12.34', 'total' => '12.34', 'status' => 'Paid', 'paid_time' => 1700000000],
            ['id' => 42, 'uid' => 7, 'subtotal' => '8.75', 'total' => '8.75', 'status' => 'Overdue', 'paid_time' => 0],
        ]);
        DB::table('invoice_items')->insert(['invoice_id' => 41, 'uid' => 7, 'rel_id' => 11, 'type' => 'host']);
        DB::table('servers')->insert(['id' => 51, 'name' => 'Fixture server', 'ip_address' => '192.0.2.51', 'link_status' => 1]);
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 31, 'serverid' => 51,
            'domain' => 'host.example.test', 'username' => 'root', 'password' => cmf_encrypt('fixture-password'),
            'dedicatedip' => '192.0.2.11', 'port' => 2202, 'assignedips' => '192.0.2.12',
            'os' => 'Debian', 'billingcycle' => 'monthly', 'nextduedate' => 1800000000,
            'create_time' => 1700000000, 'regdate' => 1700000000, 'suspendreason' => 'Fixture reason',
        ]);
    }

    public static function entries(): iterable
    {
        yield 'service' => [false];
        yield 'bulk controller' => [true];
    }

    #[DataProvider('entries')]
    public function test_shared_tokens_keep_client_product_server_and_order_values(bool $bulk): void
    {
        $expected = [
            'SYSTEM_COMPANYNAME' => 'Fixture Cloud', 'COMPANY_DOMAIN' => 'https://system.example.test',
            'SYSTEM_EMAIL_LOGO_URL' => 'https://fixture.example.test/logo.png',
            'SYSTEM_URL' => 'https://fixture.example.test', 'SYSTEM_WEB_URL' => 'https://system.example.test',
            'CLIENT_ID' => '7', 'USERNAME' => 'Fixture client', 'USER_COMPANY' => 'Fixture company',
            'ACCOUNT_EMAIL' => 'fixture@example.test', 'CLIENT_LOGIN_DATA_TIME' => date('Y-m-d H:i:s', 1700000000),
            'CLIENT_ACTION_IP' => '192.0.2.7', 'CLIENT_ADDRESS1' => '', 'CLIENT_GROUP_ID' => '3',
            'CLIENT_GROUP_NAME' => 'Fixture group', 'CLIENT_DUE_INVOICES_BALANCE' => '8.75', 'CLIENT_STATUS' => '激活',
            'PRODUCT_USER' => 'root', 'PRODUCT_PASSWD' => 'fixture-password',
            'PRODUCT_TERMINATE_TIME' => date('Y-m-d H:i:s', 1800000000),
            'PRODUCT_BINLLY_CYCLE' => config('billing_cycle.monthly'), 'PRODUCT_NAME' => 'Fixture product',
            'HOSTNAME' => 'host.example.test', 'PRODUCT_MAINIP' => '192.0.2.11:2202',
            'PRODUCT_DCIMBMS_OS' => 'Debian', 'PRODUCT_ADDONIP' => '192.0.2.12',
            'PRODUCT_FIRST_TIME' => date('Y-m-d H:i:s', 1700000000),
            'PRODUCT_END_TIME' => date('Y-m-d H:i:s', 1800000000),
            'ORDER_CREATE_TIME' => date('Y-m-d H:i:s', 1700000000), 'ORDER_ID' => '31',
            'ORDER_TOTAL_FEE' => '12.34 元', 'INVOICE_PAID_TIME' => date('Y-m-d H:i:s', 1700000000),
            'REG_DATE' => date('Y-m-d H:i:s', 1700000000), 'SERVICE_STATUS' => '成功',
            'PRODUCT_DESCRIPTION' => '<b>Product text</b>', 'SERVER_NAME' => 'Fixture server',
            'SERVER_IP' => '192.0.2.51', 'SERVICE_SUSPENSION_REASON' => 'Fixture reason',
            'SERVER_HOSTNAME' => 'Fixture server',
        ];
        $template = implode('|', array_map(static fn ($name) => '{'.$name.'}', array_keys($expected)));

        $this->assertSame(implode('|', $expected), $this->render($bulk, $template));
    }

    public function test_service_context_keeps_product_fallback_and_invoice_extensions_separate_from_bulk(): void
    {
        $client = ['id' => 7, 'host_id' => 11, 'productid' => 0, 'invoiceid' => 41];
        $template = '{PRODUCT_NAME}|{INVOICE_ID}|{INVOICE_TOTAL_FEE}|{CUSTOM_TOKEN}';

        $this->assertSame('Fixture product|41|12.34 元|{CUSTOM_TOKEN}', $this->render(false, $template, $client));
        $this->assertSame('|{INVOICE_ID}|{INVOICE_TOTAL_FEE}|{CUSTOM_TOKEN}', $this->render(true, $template, $client));
        $this->assertSame(
            'Fixture product||0 元|{CUSTOM_TOKEN}',
            $this->render(false, $template, array_replace($client, ['invoiceid' => 0])),
        );
    }

    #[DataProvider('entries')]
    public function test_replacement_keeps_original_token_order_and_regex_replacement_semantics(bool $bulk): void
    {
        DB::table('clients')->where('id', 7)->update(['username' => '{USER_COMPANY}']);
        $this->assertSame('{USER_COMPANY}', $this->render($bulk, '{USERNAME}'));
        $this->assertSame('Fixture company|Fixture company', $this->render($bulk, '{USERNAME}|{USER_COMPANY}'));
        $this->assertSame('Fixture company|{USER_COMPANY}', $this->render($bulk, '{USER_COMPANY}|{USERNAME}'));

        DB::table('clients')->where('id', 7)->update(['username' => 'A$1B\\1C\\path']);
        $this->assertSame('ABC\\path', $this->render($bulk, '{USERNAME}'));
        $this->assertSame('@php echo "literal"; @endphp {{ 1 + 1 }} {CUSTOM_TOKEN}', $this->render(
            $bulk, '@php echo "literal"; @endphp {{ 1 + 1 }} {CUSTOM_TOKEN}',
        ));
    }

    #[DataProvider('entries')]
    public function test_repeated_code_tokens_keep_the_same_value_and_consume_the_same_random_sequence(bool $bulk): void
    {
        mt_srand(1234);
        $first = mt_rand(100000, 999999);
        mt_rand(100000, 999999);
        $third = mt_rand(100000, 999999);
        mt_srand(1234);

        $this->assertSame($first.'|'.$first, $this->render($bulk, '{CODE}|{CODE}'));
        $this->assertSame($third, mt_rand(100000, 999999));
    }

    #[DataProvider('entries')]
    public function test_empty_optional_context_keeps_empty_and_unknown_content(bool $bulk): void
    {
        $client = ['id' => 7, 'host_id' => 0, 'productid' => 0, 'invoiceid' => 0];
        $this->assertSame('', $this->render($bulk, '', $client));
        // The legacy entry point keeps null unchanged despite PHP's regex deprecation.
        $this->assertNull(@$this->render($bulk, null, $client));
        $this->assertSame(0, $this->render($bulk, 0, $client));
        $this->assertSame('|{CUSTOM_TOKEN}', $this->render($bulk, '{PRODUCT_NAME}|{CUSTOM_TOKEN}', $client));
    }

    public function test_template_lookup_keeps_language_fallback_and_entity_decoding(): void
    {
        DB::table('configuration')->insert(['setting' => 'language', 'value' => 'english']);
        DB::table('email_templates')->insert([
            ['id' => 61, 'type' => 'invoice', 'name' => 'Default', 'name_en' => 'FixtureInvoice', 'language' => '',
                'disabled' => 0, 'subject' => 'A &amp; B', 'message' => '&lt;b&gt;Hello&lt;/b&gt;'],
            ['id' => 62, 'type' => 'invoice', 'name' => 'English', 'name_en' => 'FixtureInvoice', 'language' => 'english',
                'disabled' => 0, 'subject' => 'English', 'message' => 'English body'],
        ]);
        $email = new Email();
        $byId = new ReflectionMethod($email, 'getTemplate');
        $byName = new ReflectionMethod($email, 'getEmailTemplateByName');

        $this->assertFalse($byId->invoke($email, 0));
        $decoded = $byId->invoke($email, 61);
        $this->assertSame('A & B', $decoded['subject']);
        $this->assertSame('<b>Hello</b>', $decoded['message']);
        $this->assertSame(62, $byName->invoke($email, 'FixtureInvoice', 'credit_limit', 7)['id']);
        DB::table('email_templates')->where('id', 62)->update(['disabled' => 1]);
        $this->assertSame(61, $byName->invoke($email, 'FixtureInvoice', 'credit_limit', 7)['id']);
        $this->assertSame([], $byName->invoke($email, 'Missing template', 'general', 7));
    }

    public function test_recipient_resolution_distinguishes_host_and_credit_statement_identifiers(): void
    {
        DB::table('user')->insert(['id' => 9, 'user_email' => 'admin@example.test']);
        DB::table('ticket')->insert(['id' => 71, 'uid' => 7]);
        DB::table('invoices')->insert(['id' => 11, 'uid' => 8, 'type' => 'credit_limit']);
        DB::table('invoices')->insert(['id' => 43, 'uid' => 8, 'type' => 'product']);
        $email = new Email();
        $uid = new ReflectionMethod($email, 'getUid');
        $address = new ReflectionMethod($email, 'getEmail');

        foreach ([
            ['general', 7, 7], ['product', 11, 7], ['product', 404, 404],
            ['invoice', 11, 7], ['invoice', 41, ''], ['credit_limit', 11, 8], ['credit_limit', 41, ''],
            ['support', 71, 7], ['support', 404, ''], ['admin', 9, 9], ['unknown', 7, ''],
        ] as [$type, $id, $expected]) {
            $this->assertSame($expected, $uid->invoke($email, $type, $id), $type.':'.$id);
        }
        $this->assertSame(7, $uid->invoke($email, 'invoice', new InvoiceMailContext(11, 41)));
        $this->assertSame('', $uid->invoke($email, 'invoice', new InvoiceMailContext(11, 43)));
        $this->assertSame('fixture@example.test', $address->invoke($email, 7));
        $this->assertSame('admin@example.test', $address->invoke($email, 9, 'admin'));
        $this->assertNull($address->invoke($email, 404));
    }

    private function render(bool $bulk, $template, ?array $client = null)
    {
        $client ??= ['id' => 7, 'host_id' => 11, 'productid' => 21, 'invoiceid' => 41];
        if (!$bulk) {
            return (new Email())->replaceEmailContentParams($template, $client);
        }
        $controller = (new ReflectionClass(SendMessageBatchController::class))->newInstanceWithoutConstructor();
        return (new ReflectionMethod($controller, 'replaceEmailContentParams'))->invoke($controller, $template, $client);
    }
}
