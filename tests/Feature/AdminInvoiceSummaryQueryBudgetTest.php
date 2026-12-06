<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

final class AdminInvoiceSummaryQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run through scripts/test-mysql57.sh to use an isolated MySQL database.');
        }
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'currencies', 'plugin', 'invoices',
            'invoice_items', 'host', 'accounts', 'credit', 'customfields', 'customfieldsvalues',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '50.00', 'credit_limit' => '100.00', 'is_open_credit_limit' => 1]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('invoices')->insert([
            'id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'payment' => 'bank',
            'subtotal' => '100.00', 'total' => '90.00', 'credit' => '10.00',
        ]);
        DB::table('plugin')->insert([
            ['id' => 1, 'module' => 'gateways', 'name' => 'bank', 'title' => 'Bank', 'status' => 1],
            ['id' => 2, 'module' => 'gateways', 'name' => 'latest', 'title' => 'Latest', 'status' => 0],
        ]);
        $controller = (new \ReflectionClass(InvoiceController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(InvoiceController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function sizes(): iterable
    {
        yield 'one' => [1];
        yield 'twenty' => [20];
        yield 'hundred' => [100];
    }

    #[DataProvider('sizes')]
    public function test_summary_queries_do_not_grow_with_items_receipts_or_credit_entries(int $size): void
    {
        for ($id = 1; $id <= $size; $id++) {
            DB::table('host')->insert([
                'id' => $id, 'productid' => $id, 'uid' => 7, 'domain' => 'host'.$id.'.example.test',
                'dedicatedip' => '192.0.2.1', 'billingcycle' => 'monthly',
            ]);
            DB::table('invoice_items')->insert([
                'invoice_id' => 101, 'rel_id' => $id, 'type' => 'host', 'description' => 'Product (period)', 'amount' => '1.25',
            ]);
            DB::table('accounts')->insert([
                'id' => $id, 'invoice_id' => 101, 'uid' => 7, 'amount_in' => '0.25', 'gateway' => 'bank', 'currency' => 'CNY',
            ]);
            DB::table('credit')->insert([
                'relid' => 101, 'uid' => 7, 'description' => 'Credit Applied to Invoice #101', 'amount' => '1.00',
            ]);
            for ($field = 1; $field <= 3; $field++) {
                $fieldId = $id * 10 + $field;
                DB::table('customfields')->insert([
                    'id' => $fieldId, 'relid' => $id, 'type' => 'product', 'fieldname' => 'Field '.$field, 'showorder' => 1,
                ]);
                DB::table('customfieldsvalues')->insert(['fieldid' => $fieldId, 'relid' => $id, 'value' => 'Value '.$field]);
            }
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(17, count($queries), json_encode(array_column($queries, 'query')));
        foreach (['host' => 1, 'customfields' => 1, 'customfieldsvalues' => 1, 'accounts' => 3, 'credit' => 2] as $table => $count) {
            $tableQueries = array_filter($queries, static fn (array $query): bool => preg_match('/\\bfrom `'.$table.'`/i', $query['query']) === 1);
            $this->assertCount($count, $tableQueries, $table);
        }
        $this->assertCount($size, $response->json('invoice_items'));
        $this->assertCount($size * 2, $response->json('accounts'));
        $this->assertSame('¥'.number_format($size * 1.25, 2, '.', '').'元', $response->json('invoices.subtotal'));
        $this->assertSame("Product (host1.example.test),IP(192.0.2.1),购买时长：月付(period)\nField 1=Value 1\nField 2=Value 2\nField 3=Value 3", $response->json('invoice_items.0.description'));
        $this->assertSame('0.25', $response->json('accounts.0.diff_amount'));
        $this->assertSame(1, $response->json('accounts.'.$size.'.is_refund'));
    }

    public function test_latest_gateway_includes_deleted_rows_while_receipts_and_refund_sums_keep_their_own_sets(): void
    {
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'type' => 'other', 'amount' => '100.00']);
        DB::table('accounts')->insert([
            ['id' => 1, 'invoice_id' => 101, 'amount_in' => '60.00', 'amount_out' => '0.00', 'gateway' => 'bank', 'currency' => 'USD', 'refund' => 0, 'delete_time' => 0],
            ['id' => 2, 'invoice_id' => 101, 'amount_in' => '0.00', 'amount_out' => '2.50', 'gateway' => 'bank', 'currency' => 'USD', 'refund' => 1, 'delete_time' => 0],
            ['id' => 3, 'invoice_id' => 777, 'amount_in' => '0.00', 'amount_out' => '3.25', 'gateway' => 'bank', 'currency' => 'USD', 'refund' => 1, 'delete_time' => 0],
            ['id' => 4, 'invoice_id' => 777, 'amount_in' => '0.00', 'amount_out' => '99.00', 'gateway' => 'bank', 'currency' => 'USD', 'refund' => 1, 'delete_time' => 1],
            ['id' => 5, 'invoice_id' => 101, 'amount_in' => '900.00', 'amount_out' => '0.00', 'gateway' => 'latest', 'currency' => 'CNY', 'refund' => 0, 'delete_time' => 1],
        ]);
        DB::table('credit')->insert([
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => '10.00'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Removed from Invoice #101', 'amount' => '-2.00'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied', 'amount' => '999.00'],
            ['uid' => 7, 'relid' => 999, 'description' => 'Credit Applied to Invoice #101', 'amount' => '4.00'],
        ]);
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200);
        $response->assertJsonPath('invoices.payment', '部分余额支付+Latest')
            ->assertJsonPath('invoices.pay_amount', '¥57.50元')
            ->assertJsonPath('invoices.surplus', '34.50')
            ->assertJsonPath('accounts.0.amount_in', '$60.00')
            ->assertJsonPath('accounts.0.diff_amount', '54.25')
            ->assertJsonPath('accounts.0.is_refund', 1)
            ->assertJsonPath('accounts.1.amount_in', '$-2.5')
            ->assertJsonPath('accounts.1.diff_amount', '0.00')
            ->assertJsonPath('accounts.1.is_refund', 0);
        $this->assertCount(6, $response->json('accounts'));
        $response->assertJsonPath('accounts.2.gateway', '已使用余额')->assertJsonPath('accounts.2.is_refund', 1)
            ->assertJsonPath('accounts.3.gateway', '已移除余额')->assertJsonPath('accounts.3.is_refund', 0)
            ->assertJsonPath('accounts.4.gateway', 'Credit Applied')->assertJsonPath('accounts.4.is_refund', 0)
            ->assertJsonPath('accounts.5.gateway', '已使用余额')->assertJsonPath('accounts.5.is_refund', 1);
    }

    public function test_renewal_credit_totals_preserve_exact_description_without_relid_and_description_display_filters(): void
    {
        DB::table('invoices')->where('id', 101)->update(['type' => 'renew', 'credit' => '0.00']);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'type' => 'renew', 'amount' => '10.19']);
        DB::table('credit')->insert([
            ['uid' => 7, 'relid' => 0, 'description' => 'Credit Applied to Renew Invoice #101', 'amount' => '7.13'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Prefix Credit Applied to Renew Invoice #101', 'amount' => '100.00'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #999', 'amount' => '2.17'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Removed from Invoice #999', 'amount' => '-0.11'],
        ]);
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200);
        $response->assertJsonPath('invoices.surplus', '1.00')->assertJsonPath('accounts.0.gateway', '余额支付续费账单')
            ->assertJsonPath('accounts.0.is_refund', 1)->assertJsonPath('accounts.1.gateway', 'Prefix Credit Applied to Renew Invoice #101')
            ->assertJsonPath('accounts.1.is_refund', 0);
        $this->assertCount(2, $response->json('accounts'));
    }

    public function test_partial_receipt_keeps_cents_in_remaining_amount_independent_of_global_bcscale(): void
    {
        DB::table('invoices')->where('id', 101)->update(['type' => '', 'status' => 'Unpaid',
            'subtotal' => '20.00', 'total' => '20.00', 'credit' => '0.00']);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'amount' => '20.00']);
        DB::table('accounts')->insert(['invoice_id' => 101, 'uid' => 7, 'amount_in' => '12.34', 'gateway' => 'bank']);
        $scale = bcscale(0);
        try {
            $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')
                ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('invoices.surplus', '7.66')
                ->assertJsonPath('invoices.surplus_zh', '¥7.66元')->assertJsonPath('invoices.pay_amount', '¥12.34元');
        } finally {
            bcscale($scale);
        }
    }

    public static function invoiceKinds(): iterable
    {
        yield 'ordinary' => ['product', 1];
        yield 'combined' => ['combine', 1];
        yield 'credit repayment' => ['credit_limit', 0];
    }

    #[DataProvider('invoiceKinds')]
    public function test_refund_eligibility_keeps_invoice_type_boundaries(string $type, int $refundable): void
    {
        DB::table('invoices')->where('id', 101)->update(['type' => $type]);
        DB::table('accounts')->insert(['invoice_id' => 101, 'amount_in' => '10.00', 'gateway' => 'bank']);
        DB::table('credit')->insert(['relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => '1.00']);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('accounts.0.is_refund', $refundable)->assertJsonPath('accounts.1.is_refund', $refundable);
    }

    public function test_credit_limit_display_and_available_balance_keep_existing_debt_filters(): void
    {
        DB::table('invoices')->where('id', 101)->update(['use_credit_limit' => 1, 'credit' => '0.00', 'total' => '100.00']);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('invoices.payment', '信用额支付')->assertJsonPath('accounts.0.type', 'credit_limit')
            ->assertJsonPath('accounts.0.is_refund', 0)->assertJsonPath('exists_pay', []);
        DB::table('invoices')->where('id', 101)->update(['status' => 'Unpaid', 'subtotal' => '25.00', 'total' => '25.00']);
        DB::table('invoices')->insert([
            ['id' => 102, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'use_credit_limit' => 1, 'invoice_id' => 0, 'total' => '20.00', 'is_delete' => 0],
            ['id' => 103, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'credit_limit', 'use_credit_limit' => 0, 'invoice_id' => 0, 'total' => '15.00', 'is_delete' => 0],
            ['id' => 104, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'credit_limit', 'use_credit_limit' => 0, 'invoice_id' => 0, 'total' => '99.00', 'is_delete' => 1],
        ]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('exists_pay.credit_limit.money', '65.00')->assertJsonPath('exists_pay.credit_limit.is_pay', 1)
            ->assertJsonPath('exists_pay.credit.is_pay', 0);
    }

    public function test_custom_field_values_keep_raw_entities_first_duplicate_missing_and_hidden_field_semantics(): void
    {
        DB::table('host')->insert(['id' => 1, 'productid' => 5]);
        DB::table('invoice_items')->insert([
            ['invoice_id' => 101, 'rel_id' => 1, 'type' => 'host', 'description' => 'Custom &amp; evidence', 'amount' => '1.00', 'delete_time' => 0],
            ['invoice_id' => 101, 'rel_id' => 999, 'type' => 'host', 'description' => 'Missing host', 'amount' => '1.00', 'delete_time' => 0],
            ['invoice_id' => 101, 'rel_id' => 1, 'type' => 'other', 'description' => 'Other line', 'amount' => '1.00', 'delete_time' => 0],
            ['invoice_id' => 101, 'rel_id' => 1, 'type' => 'host', 'description' => 'Deleted line', 'amount' => '99.00', 'delete_time' => 1],
        ]);
        DB::table('customfields')->insert([
            ['id' => 1, 'relid' => 5, 'type' => 'product', 'fieldname' => 'Name &amp;', 'showorder' => 1],
            ['id' => 2, 'relid' => 5, 'type' => 'product', 'fieldname' => 'Missing', 'showorder' => 1],
            ['id' => 3, 'relid' => 5, 'type' => 'product', 'fieldname' => 'Hidden', 'showorder' => 0],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['id' => 1, 'fieldid' => 1, 'relid' => 1, 'value' => 'First &amp; raw'],
            ['id' => 2, 'fieldid' => 1, 'relid' => 1, 'value' => 'Duplicate'],
            ['id' => 3, 'fieldid' => 1, 'relid' => 2, 'value' => 'Other host'],
        ]);
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200);
        $response->assertJsonPath('invoices.subtotal', '¥3.00元')->assertJsonPath('invoice_items.0.description', "Custom & evidence\nName &amp;=First &amp; raw\nMissing=")
            ->assertJsonPath('invoice_items.1.description', 'Missing host')->assertJsonPath('invoice_items.2.description', 'Other line');
        $this->assertCount(3, $response->json('invoice_items'));
        $this->assertDatabaseHas('invoice_items', ['description' => 'Custom &amp; evidence']);
    }

    public function test_unknown_payment_keeps_the_legacy_null_label_and_no_customer_data_is_modified(): void
    {
        DB::table('invoices')->where('id', 101)->update(['payment' => 'unknown', 'credit' => '0.00']);
        $before = DB::table('invoices')->where('id', 101)->first();
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('invoices.payment', null)->assertJsonPath('accounts', []);
        $this->assertEquals($before, DB::table('invoices')->where('id', 101)->first());
    }
}
