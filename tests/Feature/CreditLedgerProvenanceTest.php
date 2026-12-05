<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\InvoiceController;
use App\Services\Billing\Core\CreditLedger;
use App\Services\Logic\Invoices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CreditLedgerProvenanceTest extends TestCase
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
            'configuration', 'user', 'clients', 'currencies', 'plugin', 'invoices', 'invoice_items',
            'host', 'accounts', 'credit', 'customfields', 'customfieldsvalues',
        ]);
        DB::table('clients')->insert(['id' => 7, 'credit' => '55.55', 'currency' => 1]);
        DB::table('invoices')->insert([
            ['id' => 101, 'uid' => 7, 'type' => 'product', 'status' => 'Paid'],
            ['id' => 102, 'uid' => 7, 'type' => 'renew', 'status' => 'Paid'],
        ]);
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_05_000003_add_credit_operation_provenance.php'))->up();
    }

    public function test_migration_is_repeatable_preserves_history_and_invalidates_request_schema_capability(): void
    {
        $ledger = app(CreditLedger::class);
        $this->assertFalse($ledger->hasProvenance());
        DB::table('credit')->insert(['uid' => 7, 'relid' => 101, 'description' => 'Credit Applied to Invoice #101', 'amount' => '3.17', 'balance' => '55.55']);
        $before = (array) DB::table('credit')->first();
        $this->migrate();
        $this->assertTrue($ledger->hasProvenance());
        $this->migrate();
        $row = (array) DB::table('credit')->first();
        $this->assertSame($before, array_diff_key($row, ['invoice_id' => 1, 'operation_type' => 1]));
        $indexes = array_filter(Schema::getIndexes('credit'), static fn (array $index): bool => $index['name'] === 'idx_credit_invoice_operation');
        $this->assertCount(1, $indexes);
        $this->assertSame('3.17', (new Invoices())->creditRefund(101));
    }

    public function test_unmigrated_database_retains_legacy_writer_and_refund_semantics(): void
    {
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Credit Applied to Invoice #101', 'amount' => '3.17',
            'operation_type' => CreditLedger::APPLY, 'invoice_id' => 101]);
        $this->assertDatabaseHas('credit', ['uid' => 7, 'relid' => 101, 'amount' => '3.17', 'balance' => '55.55']);
        $this->assertSame('3.17', (new Invoices())->creditRefund(101));
        $this->artisan('zjmf:backfill-credit-provenance')->assertFailed();
    }

    public function test_explicit_relations_survive_description_edits_and_exclude_unrelated_operations(): void
    {
        $this->migrate();
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Localized payment explanation', 'amount' => '10.17',
            'operation_type' => CreditLedger::APPLY, 'invoice_id' => 101]);
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Localized refund explanation', 'amount' => '-1.11',
            'operation_type' => CreditLedger::REMOVE, 'invoice_id' => 101]);
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Credit Applied to Invoice #101', 'amount' => '100.00',
            'operation_type' => CreditLedger::REFUND, 'invoice_id' => 101]);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 101, 'description' => 'Prefix Credit Applied to Invoice #999', 'amount' => '0.14']);
        $this->assertSame('9.20', (new Invoices())->creditRefund(101));
        DB::table('credit')->where('operation_type', CreditLedger::APPLY)->update(['description' => 'Renamed after posting']);
        $this->assertSame('9.20', (new Invoices())->creditRefund(101));
        $this->assertDatabaseHas('clients', ['id' => 7, 'credit' => '55.55']);
        $this->assertDatabaseHas('credit', ['invoice_id' => 101, 'operation_type' => CreditLedger::APPLY, 'amount' => '10.17']);
    }

    public function test_renewal_relation_is_not_counted_as_regular_credit_and_legacy_missing_relid_still_works(): void
    {
        $this->migrate();
        credit_log(['uid' => 7, 'relid' => 102, 'desc' => 'Localized renewal', 'amount' => '1.17',
            'operation_type' => CreditLedger::RENEW, 'invoice_id' => 102]);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 0, 'description' => 'Credit Applied to Renew Invoice #102', 'amount' => '0.13']);
        $this->assertSame('1.30', (new Invoices())->creditRefund(102));
        DB::table('invoices')->where('id', 102)->update(['type' => 'product']);
        $this->assertSame('0.00', (new Invoices())->creditRefund(102));
    }

    public function test_dry_run_and_repeated_backfill_preserve_money_and_leave_ambiguous_history_unclassified(): void
    {
        $this->migrate();
        $entries = [
            [101, 7, 'Credit Applied to Invoice #101', '4.17'],
            [101, 7, 'Credit Removed from Invoice #101', '-0.11'],
            [102, 7, 'Credit Applied to Renew Invoice #102', '3.03'],
            [101, 8, 'Credit Applied to Invoice #101', '99.00'],
            [999, 7, 'Credit Applied to Invoice #101', '99.00'],
            [101, 7, 'Prefix Credit Applied to Invoice #101', '0.01'],
            [101, 7, 'Credit Applied to Invoice #101 suffix', '0.01'],
            [101, 7, 'Credit Applied to Invoice #101', '-0.01'],
            [102, 7, 'Custom amount explanation', '0.01'],
            [101, 7, 'Credit Applied to Renew Invoice #101', '0.01'],
        ];
        foreach ($entries as $entry) {
            DB::table('credit')->insert(['relid' => $entry[0], 'uid' => $entry[1], 'description' => $entry[2], 'amount' => $entry[3], 'balance' => '55.55']);
        }
        $before = DB::table('credit')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        $refundBefore = [(new Invoices())->creditRefund(101), (new Invoices())->creditRefund(102)];
        $this->artisan('zjmf:backfill-credit-provenance', ['--chunk' => 2])->expectsOutputToContain('"confirmed":3')->assertSuccessful();
        $this->assertEquals($before, DB::table('credit')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all());
        $this->artisan('zjmf:backfill-credit-provenance', ['--apply' => true, '--chunk' => 2])->expectsOutputToContain('"written":3')->assertSuccessful();
        $this->artisan('zjmf:backfill-credit-provenance', ['--apply' => true])->expectsOutputToContain('"written":0')->assertSuccessful();
        $this->assertSame($refundBefore, [(new Invoices())->creditRefund(101), (new Invoices())->creditRefund(102)]);
        $after = DB::table('credit')->orderBy('id')->get()->map(static fn ($row): array => (array) $row)->all();
        foreach ($after as $key => $row) {
            unset($row['operation_type'], $row['invoice_id']);
            $this->assertSame(array_diff_key($before[$key], ['operation_type' => 1, 'invoice_id' => 1]), $row);
        }
        $this->assertSame(7, DB::table('credit')->where('operation_type', '')->count());
    }

    public function test_schema_is_reused_through_multiple_transactional_posts_and_refund_totals_stay_fresh(): void
    {
        $this->migrate();
        DB::flushQueryLog();
        DB::enableQueryLog();
        DB::transaction(function (): void {
            for ($i = 0; $i < 20; $i++) {
                credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Invoice debit', 'amount' => '0.17',
                    'operation_type' => CreditLedger::APPLY, 'invoice_id' => 101]);
                $this->assertSame(bcmul((string) ($i + 1), '0.17', 2), (new Invoices())->creditRefund(101));
            }
        });
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $metadata = array_filter($queries, static fn (array $query): bool => str_contains(strtolower($query['query']), 'information_schema'));
        $this->assertLessThanOrEqual(1, count($metadata));
    }

    public function test_recharge_occurrences_keep_existing_idempotency_after_description_changes(): void
    {
        $this->migrate();
        $ledger = app(CreditLedger::class);
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => 'Add Funds Invoice #101', 'amount' => '2.17',
            'operation_type' => CreditLedger::RECHARGE, 'invoice_id' => 101]);
        DB::table('credit')->where('operation_type', CreditLedger::RECHARGE)->update(['description' => 'Renamed recharge']);
        DB::table('credit')->insert(['uid' => 7, 'relid' => 101, 'description' => 'Add Funds Invoice #101', 'amount' => '2.17']);
        $this->assertSame(2, $ledger->rechargeOccurrences(7, 101, '2.17', 'Add Funds Invoice #101'));
        $this->assertSame(0, $ledger->rechargeOccurrences(8, 101, '2.17', 'Add Funds Invoice #101'));
        $this->assertSame(0, $ledger->rechargeOccurrences(7, 101, '2.18', 'Add Funds Invoice #101'));
    }

    public function test_admin_summary_uses_explicit_operation_for_display_and_keeps_the_public_shape(): void
    {
        $this->migrate();
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('invoice_items')->insert(['invoice_id' => 101, 'amount' => '10.17', 'type' => 'other']);
        credit_log(['uid' => 7, 'relid' => 101, 'desc' => '说明文字已调整', 'amount' => '10.17',
            'operation_type' => CreditLedger::APPLY, 'invoice_id' => 101]);
        $controller = (new \ReflectionClass(InvoiceController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $this->app->instance(InvoiceController::class, $controller);
        $this->withoutExceptionHandling();
        $response = $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/invoice/summary/101')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('accounts.0.gateway', '已使用余额')->assertJsonPath('accounts.0.is_refund', 1);
        $this->assertArrayNotHasKey('operation_type', $response->json('accounts.0'));
        $this->assertArrayNotHasKey('invoice_id', $response->json('accounts.0'));
    }
    public function test_admin_credit_list_and_detail_do_not_expose_new_provenance_columns(): void
    {
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('credit')->insert(['id' => 1, 'uid' => 7, 'relid' => 101,
            'description' => 'Credit Applied to Invoice #101', 'amount' => '3.17', 'balance' => '55.55']);
        $class = \App\Http\Controllers\Admin\CreditController::class;
        $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $this->app->instance($class, $controller);
        $this->withoutExceptionHandling();
        $paths = ['/admin/credit?uid=7&page=1&size=20', '/admin/credit/1'];
        $before = [];
        foreach ($paths as $path) {
            $before[$path] = $this->withSession(['ADMIN_ID' => 1])->getJson($path)->assertOk()->assertJsonPath('status', 200)->json();
        }
        $this->migrate();
        DB::table('credit')->where('id', 1)->update(['invoice_id' => 101, 'operation_type' => CreditLedger::APPLY]);
        foreach ($paths as $path) {
            $response = $this->withSession(['ADMIN_ID' => 1])->getJson($path)->assertOk()->assertJsonPath('status', 200);
            $this->assertSame($before[$path], $response->json());
        }
    }

    public function test_client_credit_history_and_openapi_invoice_keep_their_public_shapes_after_migration(): void
    {
        DB::table('clients')->where('id', 7)->update(['status' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('credit')->insert(['id' => 1, 'uid' => 7, 'relid' => 101,
            'description' => 'Credit Applied to Invoice #101', 'amount' => '3.17', 'balance' => '55.55']);
        foreach ([\App\Http\Controllers\Home\UserInvoiceController::class,
            \App\Http\Controllers\OpenApi\InvoicesController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
            $this->app->instance($class, $controller);
        }
        $token = \App\Support\ClientJwt::encode(['userinfo' => ['id' => 7, 'is_api' => 1, 'username' => 'Fixture']]);
        \Illuminate\Support\Facades\Cache::put('client_user_login_token_'.$token, 7, 300);
        $this->withToken($token);
        $this->withoutExceptionHandling();
        $paths = ['/credit_record?limit=20&page=1', '/openapi/invoices/101'];
        $before = [];
        foreach ($paths as $path) {
            $before[$path] = $this->getJson($path)->assertOk()->assertJsonPath('status', 200)->json();
        }
        $this->assertCount(1, $before[$paths[0]]['data']['accounts']);
        $this->assertCount(1, $before[$paths[1]]['data']['accounts']);
        $this->migrate();
        DB::table('credit')->where('id', 1)->update(['invoice_id' => 101, 'operation_type' => CreditLedger::APPLY]);
        foreach ($paths as $path) {
            $response = $this->getJson($path)->assertOk()->assertJsonPath('status', 200);
            $this->assertSame($before[$path], $response->json());
        }
    }

}
