<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiInvoiceItemTypeFallbackTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'invoices', 'invoice_items',
            'host', 'accounts', 'credit', 'customfields', 'customfieldsvalues',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi-invoice-item-types'],
            ['setting' => 'company_name', 'value' => 'Invoice fixture company'],
            ['setting' => 'logo_url_bill', 'value' => '/fixture-logo.png'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1, 'credit' => '22.25'],
            ['id' => 8, 'username' => 'Other owner', 'status' => 1, 'currency' => 1, 'credit' => '0.00'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::table('invoices')->insert([
            'id' => 101, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'product',
            'subtotal' => '20.66', 'total' => '18.32', 'credit' => '2.34',
        ]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
        $this->withoutExceptionHandling();
    }

    public static function itemTypes(): iterable
    {
        yield 'known host type' => ['host', "Fixture description\n"];
        yield 'historical product type' => ['product', 'Fixture description'];
        yield 'empty type' => ['', 'Fixture description'];
        yield 'unknown type' => ['legacy_unknown', 'Fixture description'];
    }

    #[DataProvider('itemTypes')]
    public function test_item_type_does_not_break_the_authenticated_detail_or_change_amounts(string $type, string $description): void
    {
        $this->seedItem($type);
        DB::table('invoice_items')->insert([
            'invoice_id' => 101, 'uid' => 8, 'type' => $type, 'amount' => '99.99', 'description' => 'Other customer item',
        ]);
        $response = $this->getJson('/openapi/invoices/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.invoices.total', '18.32')
            ->assertJsonPath('data.client_credit', '22.25');
        $this->assertSame([
            ['type' => $type, 'description' => $description, 'amount' => '20.66', 'rel_id' => 0],
        ], $response->json('data.invoices.invoice_items'));
        $this->assertDatabaseHas('invoices', ['id' => 101, 'uid' => 7, 'subtotal' => '20.66', 'total' => '18.32', 'credit' => '2.34', 'status' => 'Unpaid']);
        $this->assertDatabaseCount('accounts', 0);
    }

    public function test_unknown_type_does_not_allow_reading_another_customers_invoice(): void
    {
        $this->seedItem('legacy_unknown');
        DB::table('invoices')->where('id', 101)->update(['uid' => 8]);
        $this->getJson('/openapi/invoices/101?uid=8')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonMissingPath('data');
    }

    public function test_unknown_type_does_not_bypass_contact_invoice_permission(): void
    {
        $this->seedItem('legacy_unknown');
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner', 'contactid' => 41]))
            ->getJson('/openapi/invoices/101')->assertOk()->assertJsonPath('status', 403)->assertJsonMissingPath('data');
    }

    private function seedItem(string $type): void
    {
        DB::table('invoice_items')->insert([
            'invoice_id' => 101, 'uid' => 7, 'type' => $type, 'amount' => '20.66', 'description' => 'Fixture description',
        ]);
    }
}
