<?php

namespace Tests\Feature;

use App\Services\Logic\Email;
use App\Jobs\SendMailJob;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class EmailOptionalContextRenderingTest extends TestCase
{
    use ProductEditDatabase;

    private Email $email;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'products', 'orders', 'invoices',
            'host', 'currencies', 'ticket', 'ticket_department', 'ticket_reply', 'email_templates', 'plugin',
        ]);
        $this->email = new class extends Email {
            public function render(string $template, string $type, int $id): string
            {
                return $this->getContent($template, $type, $id);
            }
        };
        $this->withoutExceptionHandling();
    }

    public static function missingContexts(): array
    {
        return array_map(static fn ($type) => [$type], ['admin', 'product', 'invoice', 'credit_limit', 'support']);
    }

    #[DataProvider('missingContexts')]
    public function test_deleted_contexts_render_every_declared_placeholder_without_warnings(string $type): void
    {
        $template = implode('|', array_column($this->email->getReplaceArg($type), 'arg'));
        $body = $this->email->render($template, $type, 404);

        $this->assertStringNotContainsString('{', $body);
        $this->assertStringNotContainsString('1970', $body);
        if ($type === 'admin') {
            $this->assertSame('admin||', $body);
        } elseif ($type === 'support') {
            $this->assertSame('|匿名||||||||', $body);
        } else {
            $this->assertSame(str_repeat('|', 15), $body);
        }
    }

    public function test_product_values_and_invoice_tokens_keep_their_declared_positions(): void
    {
        DB::table('products')->insert(['id' => 11, 'name' => 'Rendering product']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => '元']);
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'total' => '19.55', 'paid_time' => 1700000000]);
        DB::table('orders')->insert(['id' => 21, 'invoiceid' => 51, 'amount' => '19.55', 'create_time' => 1700000000]);
        DB::table('host')->insert([
            'id' => 51, 'uid' => 7, 'productid' => 11, 'orderid' => 21,
            'billingcycle' => 'monthly', 'domain' => 'render.example.test',
            'dedicatedip' => '192.0.2.1', 'port' => 2202, 'password' => cmf_encrypt('fixture-password'),
        ]);

        $body = $this->email->render('{PRODUCT_NAME}|{HOSTNAME}|{PRODUCT_MAINIP}|{PRODUCT_PASSWD}|{ORDER_ID}|{ORDER_TOTAL_FEE}|{INVOICE_PAID_TIME}|{INVOICE_ID}|{INVOICE_TOTAL_FEE}', 'product', 51);
        $this->assertSame('Rendering product|render.example.test|192.0.2.1:2202|fixture-password|21|¥19.55元|'.date('Y-m-d', 1700000000).'|51|19.55', $body);
        DB::table('host')->where('id', 51)->update(['billingcycle' => 'unknown-cycle']);
        $this->assertSame('', $this->email->render('{PRODUCT_BINLLY_CYCLE}', 'product', 51));
    }

    public function test_invoice_without_host_and_credit_invoice_do_not_require_a_product_context(): void
    {
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'total' => '12.34']);
        $template = '{PRODUCT_NAME}|{INVOICE_ID}|{INVOICE_TOTAL_FEE}';
        $this->assertSame('|51|12.34', $this->email->render($template, 'invoice', 51));

        DB::table('host')->insert(['id' => 51, 'domain' => 'unrelated.example.test']);
        $this->assertSame('|51|12.34', $this->email->render($template, 'credit_limit', 51));
    }

    public function test_support_without_reply_or_known_priority_preserves_plain_ticket_text(): void
    {
        DB::table('ticket')->insert([
            'id' => 91, 'uid' => 404, 'admin_id' => 404, 'dptid' => 404,
            'priority' => 'legacy-value', 'title' => 'Old ticket', 'content' => 'Plain text',
        ]);
        $template = '{ADMIN_ACCOUNT_NAME}|{USERNAME}|{TICKET_LEVEL}|{TICKET_CONTNET}|{TICKET_REPLY}';
        $this->assertSame('|匿名||Plain text|', $this->email->render($template, 'support', 91));
        DB::table('ticket')->where('id', 91)->update(['content' => '<p>First paragraph<img src="fixture.png"></p>']);
        DB::table('ticket_reply')->insert(['tid' => 91, 'content' => '<p>Reply<img src="fixture.png"></p>']);
        $this->assertSame('|匿名||First paragraph|Reply', $this->email->render($template, 'support', 91));
    }

    public function test_types_without_context_specific_tokens_preserve_content(): void
    {
        foreach (['general', 'notification', 'unknown'] as $type) {
            $this->assertSame('Keep {CUSTOM_TOKEN}', $this->email->render('Keep {CUSTOM_TOKEN}', $type, 404));
        }
    }

    public static function mailOperators(): array
    {
        return ['missing' => [null], 'empty' => [''], 'not installed' => ['smtp']];
    }

    #[DataProvider('mailOperators')]
    public function test_async_product_mail_can_render_a_deleted_host_before_skipping_an_unconfigured_channel(?string $operator): void
    {
        $this->withoutDeprecationHandling();
        if ($operator !== null) {
            DB::table('configuration')->insert(['setting' => 'email_operator', 'value' => $operator]);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Existing client', 'email' => 'fixture@example.test']);
        DB::table('email_templates')->insert([
            'name' => 'Deleted product', 'type' => 'product', 'disabled' => 0,
            'subject' => 'Product {PRODUCT_NAME}', 'message' => '{HOSTNAME}|{PRODUCT_BINLLY_CYCLE}',
        ]);
        $email = new class extends Email {
            public int $renders = 0;

            protected function getContent($content, $type, $relid)
            {
                $this->renders++;
                return parent::getContent($content, $type, $relid);
            }
        };
        $this->app->instance(Email::class, $email);

        $this->assertTrue((new SendMailJob(['relid' => 7, 'name' => 'Deleted product', 'type' => 'product']))->deliver(true));
        $this->assertSame(2, $email->renders);
    }
}
