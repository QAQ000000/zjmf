<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\OpenApiInvoiceDetailsBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiInvoiceDetailsBatchReadTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'currencies', 'plugin', 'invoices',
            'invoice_items', 'host', 'products', 'accounts', 'credit', 'customfields', 'customfieldsvalues']);
        DB::statement('ALTER TABLE shd_customfields ADD KEY serviceid(relid)');
        DB::statement('ALTER TABLE shd_customfieldsvalues ADD KEY fieldid_relid(fieldid,relid)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_host ADD KEY productid(productid), ADD KEY userid(uid)');
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi-invoice-fixture'],
            ['setting' => 'company_name', 'value' => 'Fixture billing company'],
            ['setting' => 'logo_url_bill', 'value' => '/fixture-logo.png'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Invoice owner', 'status' => 1, 'currency' => 1, 'credit' => '22.25'],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 1, 'credit' => '0.00'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'prefix' => 'CNY', 'suffix' => ' yuan']);
        DB::table('plugin')->insert(['name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('invoices')->insert([
            ['id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'payment' => 'bank',
                'subtotal' => '100.17', 'total' => '90.03', 'credit' => '10.14'],
            ['id' => 102, 'uid' => 8, 'status' => 'Paid', 'type' => 'product', 'payment' => 'bank',
                'subtotal' => '50.00', 'total' => '50.00', 'credit' => '0.00'],
        ]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function itemAndFieldPopulations(): iterable
    {
        foreach (['InnoDB', 'MyISAM'] as $engine) {
            foreach ([[1, 1], [20, 1], [100, 1], [1, 20], [1, 100], [20, 20], [100, 100]] as [$items, $fields]) {
                yield "$engine $items items x $fields fields" => [$engine, $items, $fields, false];
            }
            foreach ([1, 20, 100] as $items) {
                yield "$engine $items distinct products" => [$engine, $items, 2, true];
            }
        }
    }

    #[DataProvider('itemAndFieldPopulations')]
    public function test_full_authenticated_response_preserves_native_order_with_constant_relation_reads(
        string $engine, int $items, int $fields, bool $distinctProducts
    ): void {
        $this->nativeEngine($engine);
        $this->seedItems($items, $fields, $distinctProducts);
        DB::select('ANALYZE TABLE shd_customfields,shd_customfieldsvalues');
        [$before, $beforeQueries] = $this->legacyResponse();
        [$actual, $queries] = $this->measure();
        [$warm, $hot] = $this->measure(false);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame($actual->getContent(), $warm->getContent());
        $actual->assertJsonCount($items, 'data.invoices.invoice_items');
        $this->assertCount($items * $fields, $this->reads($beforeQueries, 'customfieldsvalues'));
        $this->assertCount($items, $this->reads($beforeQueries, 'customfields'));
        foreach (['host', 'customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(1, $this->reads($queries, $table), $table);
            $this->assertCount(1, $this->reads($hot, $table), $table);
        }
        $this->assertCount(13, $queries);
        $this->assertCount(10, $hot);
        foreach ($actual->json('data.invoices.invoice_items') as $row) {
            $this->assertSame(['type', 'description', 'amount', 'rel_id'], array_keys($row));
            $this->assertIsInt($row['rel_id']);
            $this->assertSame('1.25', $row['amount']);
            $this->assertStringContainsString('Field ', $row['description']);
        }
        fwrite(STDERR, "$engine openapi-details H=$items F=$fields distinct=".(int) $distinctProducts
            .' before='.count($beforeQueries).' after='.count($queries).' hot='.count($hot)."\n");
    }

    public static function engines(): array
    {
        return [['InnoDB'], ['MyISAM']];
    }

    #[DataProvider('engines')]
    public function test_mixed_items_missing_hosts_null_values_and_original_filters_keep_the_entire_response(string $engine): void
    {
        $this->nativeEngine($engine);
        Schema::table('customfieldsvalues', static fn (Blueprint $table) => $table->text('value')->nullable()->change());
        DB::table('products')->insert([
            ['id' => 11, 'name' => 'Product A'], ['id' => 22, 'name' => 'Product B'],
        ]);
        DB::table('host')->insert([
            ['id' => 1, 'uid' => 7, 'productid' => 11, 'domain' => 'alpha', 'dedicatedip' => '192.0.2.1'],
            ['id' => 2, 'uid' => 8, 'productid' => 22, 'domain' => 'beta', 'dedicatedip' => ''],
            ['id' => 3, 'uid' => 7, 'productid' => 999, 'domain' => 'orphan-product', 'dedicatedip' => ''],
        ]);
        DB::table('customfields')->insert([
            ['id' => 48, 'relid' => 11, 'type' => 'product', 'fieldname' => 'First NULL', 'showorder' => 1, 'showinvoice' => 0, 'adminonly' => 1, 'sortorder' => 99],
            ['id' => 42, 'relid' => 11, 'type' => 'product', 'fieldname' => 'Hidden', 'showorder' => 0, 'showinvoice' => 1, 'adminonly' => 0, 'sortorder' => 1],
            ['id' => 45, 'relid' => 11, 'type' => 'product', 'fieldname' => 'Zero', 'showorder' => 1, 'showinvoice' => 0, 'adminonly' => 1, 'sortorder' => 0],
            ['id' => 43, 'relid' => 11, 'type' => 'product', 'fieldname' => 'Missing', 'showorder' => 1, 'showinvoice' => 0, 'adminonly' => 0, 'sortorder' => 8],
            ['id' => 44, 'relid' => 22, 'type' => 'product', 'fieldname' => 'Other', 'showorder' => 1, 'showinvoice' => 0, 'adminonly' => 0, 'sortorder' => 2],
            ['id' => 40, 'relid' => 11, 'type' => 'client', 'fieldname' => 'Wrong type', 'showorder' => 1, 'showinvoice' => 1, 'adminonly' => 0, 'sortorder' => 0],
            ['id' => 49, 'relid' => 999, 'type' => 'product', 'fieldname' => 'Orphan product field', 'showorder' => 1, 'showinvoice' => 0, 'adminonly' => 0, 'sortorder' => 0],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['id' => 9, 'fieldid' => 48, 'relid' => 1, 'value' => null],
            ['id' => 7, 'fieldid' => 48, 'relid' => 1, 'value' => 'Later native duplicate'],
            ['id' => 8, 'fieldid' => 45, 'relid' => 1, 'value' => '0'],
            ['id' => 6, 'fieldid' => 44, 'relid' => 2, 'value' => 'B'],
            ['id' => 5, 'fieldid' => 49, 'relid' => 3, 'value' => 'Orphan value'],
            ['id' => 4, 'fieldid' => 44, 'relid' => 1, 'value' => 'Wrong host product'],
        ]);
        foreach ([
            ['type' => 'host', 'rel_id' => 1, 'description' => "Original (period)\nPreserved line", 'description2' => 'Override (custom)', 'delete_time' => 1],
            ['type' => 'renew', 'rel_id' => 1, 'description' => 'Renew raw', 'description2' => 'Not used'],
            ['type' => 'upgrade', 'rel_id' => 2, 'description' => 'Upgrade raw', 'description2' => 'Not used'],
            ['type' => 'host', 'rel_id' => 2, 'description' => 'Foreign owner host', 'description2' => ''],
            ['type' => 'host', 'rel_id' => 3, 'description' => 'Orphan product', 'description2' => ''],
            ['type' => 'host', 'rel_id' => 999, 'description' => 'Missing host', 'description2' => 'Deleted override'],
            ['type' => 'host', 'rel_id' => 0, 'description' => 'Zero host', 'description2' => '0'],
            ['type' => 'host', 'rel_id' => 1, 'description' => 'Repeated host', 'description2' => '0'],
            ['type' => 'recharge', 'rel_id' => 0, 'description' => 'Manual item', 'description2' => 'Unused'],
        ] as $item) {
            DB::table('invoice_items')->insert($item + ['invoice_id' => 101, 'uid' => 7, 'amount' => '1.25']);
        }
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'uid' => 8, 'type' => 'host', 'rel_id' => 2, 'description' => 'Wrong item owner']);
        [$before] = $this->legacyResponse();
        [$actual, $queries] = $this->measure();
        $this->assertSame($before->getContent(), $actual->getContent());
        $rows = $actual->json('data.invoices.invoice_items');
        $this->assertCount(9, $rows);
        $descriptions = array_column($rows, 'description');
        $this->assertContains("Deleted override\n", $descriptions);
        $this->assertContains("Zero host\n", $descriptions);
        $this->assertContains('Renew raw', $descriptions);
        $this->assertContains('Upgrade raw', $descriptions);
        $this->assertContains("Foreign owner host-beta\nOther=B", $descriptions);
        $this->assertContains("Orphan product-orphan-product\nOrphan product field=Orphan value", $descriptions);
        $this->assertStringNotContainsString('Wrong item owner', $actual->getContent());
        $this->assertStringNotContainsString('Hidden=', $actual->getContent());
        $this->assertStringNotContainsString('Wrong type=', $actual->getContent());
        foreach (['host', 'customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(1, $this->reads($queries, $table));
        }
    }

    public function test_empty_and_non_host_items_skip_unneeded_relations_without_adding_navigation(): void
    {
        [$before] = $this->legacyResponse();
        [$actual, $queries] = $this->measure();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([], $actual->json('data.invoices.invoice_items'));
        foreach (['host', 'customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(0, $this->reads($queries, $table));
        }
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'uid' => 7, 'type' => 'recharge', 'description' => 'Manual']);
        [$before] = $this->legacyResponse();
        [$actual, $queries] = $this->measure();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame([['type' => 'recharge', 'description' => 'Manual', 'amount' => '0.00', 'rel_id' => 0]], $actual->json('data.invoices.invoice_items'));
        foreach (['customfields', 'customfieldsvalues'] as $table) {
            $this->assertCount(0, $this->reads($queries, $table));
        }
    }

    public static function financialStates(): array
    {
        return [['Paid', 0], ['Refunded', 0], ['Unpaid', 0], ['Paid', 1], ['Refunded', 1], ['Unpaid', 1]];
    }

    #[DataProvider('financialStates')]
    public function test_status_wallet_credit_and_legacy_receipt_filters_remain_unchanged(string $status, int $creditLimit): void
    {
        $this->seedItems(1, 1, false);
        DB::table('invoices')->where('id', 101)->update(['status' => $status, 'use_credit_limit' => $creditLimit]);
        DB::table('accounts')->insert([
            ['invoice_id' => 101, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '90.03', 'amount_out' => '0.00', 'delete_time' => 0],
            ['invoice_id' => 101, 'uid' => 8, 'gateway' => 'unknown', 'amount_in' => '0.00', 'amount_out' => '1.11', 'delete_time' => 0],
            ['invoice_id' => 101, 'uid' => 7, 'gateway' => 'bank', 'amount_in' => '999.00', 'amount_out' => '0.00', 'delete_time' => 1],
        ]);
        DB::table('credit')->insert([
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => '10.14'],
            ['uid' => 8, 'relid' => 0, 'description' => 'prefix Credit Removed from Invoice #101', 'amount' => '-1.11'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Renew Invoice #101', 'amount' => '0.17'],
            ['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #1010', 'amount' => '99.00'],
        ]);
        [$before] = $this->legacyResponse();
        [$actual] = $this->measure();
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame('22.25', $actual->json('data.client_credit'));
        if ($status === 'Paid') {
            $actual->assertJsonCount($creditLimit ? 6 : 5, 'data.accounts');
        } else {
            $actual->assertJsonMissingPath('data.accounts');
        }
    }

    public function test_actual_owner_contact_authentication_and_deleted_invoice_rules_are_unchanged(): void
    {
        DB::table('contacts')->insert([
            ['id' => 40, 'uid' => 7, 'username' => 'Allowed contact', 'status' => 1, 'permissions' => 'invoices'],
            ['id' => 41, 'uid' => 7, 'username' => 'Blocked contact', 'status' => 1, 'permissions' => 'products'],
        ]);
        $this->getJson('/openapi/invoices/101?uid=7')->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');
        $this->getJson('/openapi/invoices/101?uid=7', $this->headers(8))->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->getJson('/openapi/invoices/102?uid=8', $this->headers(7, 40))->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->getJson('/openapi/invoices/101', $this->headers(7, 41))->assertOk()->assertJsonPath('status', 403)->assertJsonMissingPath('data');
        $this->getJson('/openapi/invoices/101', $this->headers(7, 40))->assertOk()->assertJsonPath('status', 200);
        foreach (['delete_time', 'is_delete'] as $column) {
            DB::table('invoices')->where('id', 101)->update([$column => 1]);
            $this->getJson('/openapi/invoices/101', $this->headers())->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
            DB::table('invoices')->where('id', 101)->update([$column => 0]);
        }
    }

    private function seedItems(int $items, int $fields, bool $distinctProducts): void
    {
        $products = $hosts = $lines = $fieldRows = $values = [];
        foreach (array_reverse(range(1, $distinctProducts ? $items : 1)) as $product) {
            $pid = 100 + $product;
            $products[] = ['id' => $pid, 'name' => 'Product '.$product];
            foreach (array_reverse(range(1, $fields)) as $field) {
                $fieldId = $product * 1000 + $field;
                $fieldRows[] = ['id' => $fieldId, 'relid' => $pid, 'type' => 'product', 'fieldname' => 'Field '.$field, 'showorder' => 1];
            }
        }
        foreach (array_reverse(range(1, $items)) as $item) {
            $pid = 100 + ($distinctProducts ? $item : 1);
            $product = $distinctProducts ? $item : 1;
            $hosts[] = ['id' => $item, 'uid' => 7, 'productid' => $pid, 'domain' => 'node-'.$item];
            $lines[] = ['invoice_id' => 101, 'uid' => 7, 'type' => 'host', 'rel_id' => $item, 'description' => 'Product (period)', 'amount' => '1.25'];
            foreach (array_reverse(range(1, $fields)) as $field) {
                $values[] = ['id' => $item * 1000 + $field, 'fieldid' => $product * 1000 + $field, 'relid' => $item, 'value' => 'Value '.$item.'-'.$field];
            }
        }
        DB::table('products')->insert($products);
        DB::table('host')->insert($hosts);
        DB::table('invoice_items')->insert($lines);
        DB::table('customfields')->insert($fieldRows);
        foreach (array_chunk($values, 500) as $chunk) {
            DB::table('customfieldsvalues')->insert($chunk);
        }
    }

    private function nativeEngine(string $engine): void
    {
        foreach (['customfields', 'customfieldsvalues', 'host', 'products'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
    }

    private function legacyResponse(): array
    {
        $route = Route::getRoutes()->match(Request::create('/openapi/invoices/101'));
        $original = $route->getAction();
        $legacy = OpenApiInvoiceDetailsBeforeBatch::class.'@invoices';
        $route->setAction(array_replace($original, ['uses' => $legacy, 'controller' => $legacy]));
        $route->flushController();
        // Missing hosts produced warnings in the old reader; preserve its returned response as the parity oracle.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            return $this->measure();
        } finally {
            restore_error_handler();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function measure(bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/openapi/invoices/101', $this->headers())->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function headers(int $uid = 7, int $contact = 0): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => $uid, 'username' => 'Invoice owner', 'contactid' => $contact])];
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select\b.*?\bfrom\s+`shd_'.preg_quote($table, '/').'`(?:\s|$)/is', $query['query']) === 1));
    }
}
