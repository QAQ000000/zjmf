<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\OpenApiAccountHistoryBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class OpenApiAccountHistoryBatchTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'currencies', 'plugin', 'accounts', 'invoices']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid (invoice_id), ADD KEY userid (uid), ADD KEY date (create_time), ADD KEY transid (trans_id(32))');
        DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(32) NOT NULL DEFAULT '', ADD KEY uid (uid), ADD KEY invoice_client_status_lookup (uid,delete_time,status,id)");
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'openapi-accounts-query']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Account owner', 'currency' => 1, 'status' => 1],
            ['id' => 8, 'username' => 'Other customer', 'currency' => 2, 'status' => 1],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'default' => 0],
        ]);
        DB::table('plugin')->insert(['name' => 'FixturePay', 'title' => 'Fixture payment', 'module' => 'gateways', 'status' => 1]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function populations(): iterable
    {
        foreach ([false, true] as $sharedInvoice) {
            foreach ([1, 20, 100] as $size) {
                yield ($sharedInvoice ? 'shared invoice ' : 'distinct invoices ').$size => [$size, $sharedInvoice];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_real_route_keeps_complete_output_and_fixed_queries(int $size, bool $sharedInvoice): void
    {
        $this->seedAccounts($size, $sharedInvoice);
        [$response, $coldQueries] = $this->read(['limit' => $size, 'uid' => 8]);
        [$warm, $warmQueries] = $this->read(['limit' => $size, 'uid' => 8], false);
        [$expected, $oldQueries] = $this->old();

        $this->assertSame($expected, $response);
        $this->assertSame($response, $warm);
        $this->assertSame($size, $response['data']['total']);
        $this->assertCount($size, $response['data']['accounts']);
        $this->assertSame(range($size, 1), array_column($response['data']['accounts'], 'id'));
        foreach ($response['data']['accounts'] as $row) {
            $this->assertSame('Fixture payment', $row['payment_zh']);
            $this->assertSame('12.34', $row['amount_in']);
            $this->assertArrayNotHasKey('gateway', $row);
            $this->assertArrayNotHasKey('type_zh', $row);
            $this->assertSame([
                ['id' => 10000 + $row['id'], 'amount_out' => '0.17'],
                ['id' => 20000 + $row['id'], 'amount_out' => '0.23'],
            ], $row['refund']);
        }
        $this->assertCount(1, $this->refundReads($coldQueries));
        $this->assertCount(1, $this->refundReads($warmQueries));
        $this->assertCount($size, $this->refundReads($oldQueries));
        // Only the first gateway lookup in the process probes the lifecycle table.
        $schemaProbes = count(array_filter($coldQueries, static fn (array $query): bool =>
            str_contains($query['query'], 'information_schema.tables') && str_contains($query['query'], 'driver_lifecycles')));
        $this->assertLessThanOrEqual(1, $schemaProbes);
        $this->assertCount(7 + $schemaProbes, $coldQueries);
        $this->assertCount(4, $warmQueries);
        fwrite(STDERR, 'openapi transaction history size='.$size.' shared='.(int) $sharedInvoice
            .': cold='.count($coldQueries).' warm='.count($warmQueries).' old-service='.count($oldQueries)."\n");
    }

    public function test_sort_is_limited_to_account_fields_and_scalar_directions(): void
    {
        $this->seedAccounts(2, false);
        DB::table('accounts')->where('id', 1)->update(['amount_in' => '21.00']);
        foreach ([['amount_in', 'desc', [1, 2]], ['a.amount_in', 'ASC', [2, 1]], ['id', ' asc ', [1, 2]],
            ['unknown', 'desc', [2, 1]], [['id'], ['asc'], [2, 1]], ['a.id', 'invalid', [2, 1]]] as [$order, $sort, $ids]) {
            [$response] = $this->read(compact('order', 'sort'));
            $this->assertSame($ids, array_column($response['data']['accounts'], 'id'));
        }
    }

    public static function pages(): array
    {
        return [
            'ascending by id' => [['page' => 2, 'limit' => 3, 'order' => 'a.id', 'sort' => 'asc'], [4, 5, 6]],
            'descending by amount' => [['page' => 2, 'limit' => 3, 'order' => 'amount_in', 'sort' => 'desc'], [7, 6, 5]],
            'default descending' => [['page' => 2, 'limit' => 3], [7, 6, 5]],
        ];
    }

    #[DataProvider('pages')]
    public function test_pagination_sort_and_page_local_refunds_match_the_old_response(array $input, array $expectedIds): void
    {
        $this->seedAccounts(10, false);
        foreach (range(1, 10) as $id) {
            DB::table('accounts')->where('id', $id)->update(['amount_in' => $id.'.11']);
        }
        [$actual, $queries] = $this->read($input);
        [$expected] = $this->old();
        $this->assertSame($expected, $actual);
        $this->assertSame(10, $actual['data']['total']);
        $this->assertSame($expectedIds, array_column($actual['data']['accounts'], 'id'));
        $refundReads = $this->refundReads($queries);
        $this->assertCount(1, $refundReads);
        $bindings = array_map('intval', $refundReads[0]['bindings']);
        foreach ($expectedIds as $id) {
            $this->assertContains($id, $bindings);
        }
        $this->assertLessThan(10, count($bindings));
    }

    public function test_parent_filters_and_child_pairing_keep_the_legacy_rules(): void
    {
        $this->seedAccounts(7, false);
        foreach (['renew', 'product', 'upgrade', 'zjmf_reinstall_times', 'zjmf_flow_packet', 'combine', 'recharge'] as $index => $type) {
            DB::table('invoices')->where('id', 101 + $index)->update(['type' => $type]);
        }
        DB::table('invoices')->insert([
            ['id' => 201, 'uid' => 8, 'type' => 'product', 'delete_time' => 0],
            ['id' => 202, 'uid' => 7, 'type' => 'unsupported', 'delete_time' => 0],
            ['id' => 203, 'uid' => 7, 'type' => 'renew', 'delete_time' => 1],
        ]);
        DB::table('accounts')->insert([
            ['id' => 21, 'uid' => 8, 'invoice_id' => 201, 'refund' => 0],
            ['id' => 22, 'uid' => 7, 'invoice_id' => 202, 'refund' => 0],
            ['id' => 23, 'uid' => 7, 'invoice_id' => 203, 'refund' => 0],
            ['id' => 24, 'uid' => 7, 'invoice_id' => 0, 'refund' => 0],
            ['id' => 25, 'uid' => 7, 'invoice_id' => 999, 'refund' => 0],
        ]);
        // The existing list does not filter deleted parent payments or mismatched invoice owners.
        DB::table('accounts')->where('id', 1)->update(['delete_time' => 5]);
        DB::table('invoices')->where('id', 101)->update(['uid' => 8]);
        DB::table('accounts')->insert([
            ['id' => 30001, 'uid' => 8, 'invoice_id' => 101, 'refund' => 1, 'amount_out' => '0.31', 'delete_time' => 0, 'gateway' => 'DifferentGateway'],
            ['id' => 30002, 'uid' => 7, 'invoice_id' => 102, 'refund' => 1, 'amount_out' => '99.00', 'delete_time' => 0, 'gateway' => ''],
            ['id' => 30003, 'uid' => 7, 'invoice_id' => 101, 'refund' => 1, 'amount_out' => '98.00', 'delete_time' => 1, 'gateway' => ''],
            ['id' => 30004, 'uid' => 7, 'invoice_id' => 101, 'refund' => 2, 'amount_out' => '97.00', 'delete_time' => 0, 'gateway' => ''],
        ]);
        DB::table('accounts')->where('id', 2)->update(['trans_id' => null, 'gateway' => 'UnknownPay']);
        DB::table('accounts')->where('refund', 3)->delete();
        DB::select('ANALYZE TABLE shd_accounts,shd_invoices');

        [$actual] = $this->read(['limit' => 100, 'uid' => 8]);
        [$expected] = $this->old();
        $this->assertSame($expected, $actual);
        $this->assertSame(7, $actual['data']['total']);
        $rows = array_column($actual['data']['accounts'], null, 'id');
        $this->assertSame(['renew', 'product', 'upgrade', 'zjmf_reinstall_times', 'zjmf_flow_packet', 'combine', 'recharge'],
            array_column(array_reverse($actual['data']['accounts']), 'type'));
        $this->assertSame([
            ['id' => 10001, 'amount_out' => '0.17'], ['id' => 20001, 'amount_out' => '0.23'], ['id' => 30001, 'amount_out' => '0.31'],
        ], $rows[1]['refund']);
        $this->assertSame('', $rows[2]['trans_id']);
        $this->assertSame('UnknownPay', $rows[2]['payment_zh']);
        $this->assertSame([], $rows[3]['refund']);
        $this->getJson('/openapi/transactions/funds?limit=100', $this->identity())->assertOk()
            ->assertSee('"refund":{}', false);
    }

    public function test_empty_pages_skip_refund_query_and_the_next_request_reads_new_refunds(): void
    {
        $this->seedAccounts(2, true);
        [$empty, $queries] = $this->read(['page' => 9, 'limit' => 20]);
        [$expected] = $this->old();
        $this->assertSame($expected, $empty);
        $this->assertSame(2, $empty['data']['total']);
        $this->assertSame([], $empty['data']['accounts']);
        $this->assertSame([], $this->refundReads($queries));
        [$before] = $this->read();
        DB::table('accounts')->insert(['id' => 30001, 'uid' => 7, 'invoice_id' => 101, 'refund' => 1, 'amount_out' => '0.29']);
        [$after] = $this->read([], false);
        [$expected] = $this->old();
        $this->assertSame($expected, $after);
        $this->assertCount(2, $before['data']['accounts'][1]['refund']);
        $this->assertCount(3, $after['data']['accounts'][1]['refund']);
    }

    public function test_contacts_need_invoice_permission_and_cannot_change_the_account_owner_in_input(): void
    {
        $this->seedAccounts(1, false);
        DB::table('contacts')->insert(['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'products']);
        $this->getJson('/openapi/transactions/funds?uid=8&contactid=0', $this->identity(31))->assertOk()->assertJsonPath('status', 403);
        DB::table('contacts')->where('id', 31)->update(['permissions' => 'products,invoices']);
        $this->getJson('/openapi/transactions/funds?uid=8', $this->identity(31))->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.accounts.0.id', 1)->assertJsonPath('data.currency.code', 'CNY');
    }

    private function seedAccounts(int $size, bool $sharedInvoice): void
    {
        DB::table('accounts')->delete();
        DB::table('invoices')->delete();
        if ($sharedInvoice) {
            DB::table('invoices')->insert(['id' => 101, 'uid' => 7, 'type' => 'recharge']);
        }
        foreach (range(1, $size) as $id) {
            $invoiceId = $sharedInvoice ? 101 : 100 + $id;
            if (!$sharedInvoice) {
                DB::table('invoices')->insert(['id' => $invoiceId, 'uid' => 7, 'type' => 'product']);
            }
            DB::table('accounts')->insert([
                ['id' => $id, 'uid' => 7, 'invoice_id' => $invoiceId, 'refund' => 0, 'amount_in' => '12.34', 'amount_out' => '0.00',
                    'gateway' => 'FixturePay', 'trans_id' => 'Payment '.$id, 'pay_time' => 1800000000 + $id],
                ['id' => 10000 + $id, 'uid' => 7, 'invoice_id' => $invoiceId, 'refund' => $id, 'amount_in' => '0.00', 'amount_out' => '0.17',
                    'gateway' => 'FixturePay', 'trans_id' => 'Refund A '.$id, 'pay_time' => 1800000000 + $id],
                ['id' => 20000 + $id, 'uid' => 7, 'invoice_id' => $invoiceId, 'refund' => $id, 'amount_in' => '0.00', 'amount_out' => '0.23',
                    'gateway' => 'FixturePay', 'trans_id' => 'Refund B '.$id, 'pay_time' => 1800000000 + $id],
            ]);
        }
        DB::select('ANALYZE TABLE shd_accounts,shd_invoices');
    }

    private function read(array $input = [], bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        $headers = $this->identity();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/openapi/transactions/funds?'.http_build_query($input), $headers)
                ->assertOk()->assertJsonPath('status', 200)->json();
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function old(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = (new OpenApiAccountHistoryBeforeBatch(new Request(request())))->accountsRecord();
            return [$response->getData(true), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function refundReads(array $queries): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            str_contains($query['query'], 'from `shd_accounts`') && str_contains($query['query'], '`refund` >')));
    }

    private function identity(int $contactId = 0): array
    {
        return ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Account owner', 'contactid' => $contactId])];
    }
}
