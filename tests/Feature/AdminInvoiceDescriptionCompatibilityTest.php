<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use App\Services\PluginManager;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

class AdminInvoiceDescriptionCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'user', 'clients', 'currencies', 'plugin', 'invoices',
            'invoice_items', 'host', 'accounts', 'credit', 'customfields', 'customfieldsvalues',
        ]);
        $this->mock(PluginManager::class)->shouldReceive('hook')->andReturn([]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('invoices')->insert([
            'id' => 101, 'uid' => 7, 'status' => 'Paid', 'type' => 'product',
            'subtotal' => '13.55', 'total' => '13.55', 'credit' => '13.55',
        ]);
        $controller = (new \ReflectionClass(InvoiceController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());
        $this->app->instance(InvoiceController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public static function descriptions(): array
    {
        return [
            'custom description' => ['Custom purchase', true, 'monthly', 'Custom purchase'],
            'empty description' => ['', true, 'monthly', ''],
            'removed host' => ['Product (original period)', false, 'monthly', 'Product (original period)'],
            'legacy generated description' => ['Product (original period)', true, 'monthly', 'Product (current.example.test),IP(192.0.2.1),购买时长：月付(original period)'],
            'unknown cycle' => ['Product (original period)', true, 'unknown', 'Product (current.example.test),IP(192.0.2.1),购买时长：(original period)'],
            'already enriched description' => ['Product (domain),IP(192.0.2.1)', true, 'monthly', 'Product (domain),IP(192.0.2.1)'],
        ];
    }

    #[DataProvider('descriptions')]
    public function test_real_summary_preserves_custom_or_orphaned_descriptions_and_enriches_legacy_format(
        string $description, bool $hasHost, string $cycle, string $expected
    ): void {
        if ($hasHost) {
            DB::table('host')->insert(['id' => 1, 'domain' => 'current.example.test', 'dedicatedip' => '192.0.2.1', 'billingcycle' => $cycle]);
        }
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'rel_id' => 1, 'type' => 'host', 'description' => $description, 'amount' => '13.55']);

        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($expected, rtrim($response->json('invoice_items.0.description'), "\n"));
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 101, 'description' => $description]);
    }

    public function test_unknown_invoice_status_and_missing_status_dictionary_use_empty_label(): void
    {
        config(['invoice_payment_status' => null]);
        DB::table('invoices')->where('id', 101)->update(['status' => 'LegacyPaid']);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('invoices.status_zh', '');
    }

    public function test_legacy_nullable_invoice_notes_render_as_an_empty_string(): void
    {
        \Illuminate\Support\Facades\Schema::table('invoices', static function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->text('notes')->nullable()->change();
        });
        DB::table('invoices')->where('id', 101)->update(['notes' => null]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('invoices.notes', '');
    }
}
