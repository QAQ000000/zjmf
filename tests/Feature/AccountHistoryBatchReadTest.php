<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Billing\Home\AccountHistory;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AccountHistoryBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AccountHistoryBatchReadTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'clients', 'currencies', 'plugin', 'accounts', 'invoices', 'credit']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid(invoice_id), ADD KEY userid(uid), ADD KEY date(create_time), ADD KEY transid(trans_id(32))');
        DB::statement('ALTER TABLE shd_credit ADD KEY affiliate_credit_invoice_refund_index(relid,aff_refund)');
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '55.25']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('plugin')->insert([
            ['id' => 1, 'name' => 'FixturePay', 'title' => 'Fixture gateway', 'module' => 'gateways', 'status' => 1],
            ['id' => 2, 'name' => 'DisabledPay', 'title' => 'Disabled gateway', 'module' => 'gateways', 'status' => 0],
        ]);
    }

    public static function shapes(): iterable
    {
        foreach (['accountsRecord', 'rechargeRecord', 'creditRecord'] as $method) {
            foreach ([1, 20, 100] as $size) {
                yield "$method $size" => [$method, $size];
            }
        }
    }

    #[DataProvider('shapes')]
    public function test_current_page_refunds_use_one_read_and_preserve_the_complete_old_response(string $method, int $size): void
    {
        for ($id = 1; $id <= $size; $id++) {
            if ($method === 'creditRecord') {
                $this->credit($id, 1000 + $id, 'Credit Applied to Invoice #'.(1000 + $id), '-12.25');
                $this->credit(1000 + $id, 1000 + $id, 'Credit Removed from Invoice #'.(1000 + $id), '1.25');
            } else {
                $this->account($id, 1000 + $id, $method === 'rechargeRecord' ? 'recharge' : 'product');
                // The original child lookup deliberately has no uid filter.
                $this->refund(1000 + $id, $id, 1000 + $id, '1.25', 9);
            }
        }
        $this->bind(['limit' => $size, 'page' => 1]);
        app(SiteDataCache::class)->clear();
        [$before, $baseline] = $this->measure(fn () => (new AccountHistoryBeforeBatch(new Request()))->$method());
        app(SiteDataCache::class)->clear();
        [$actual, $queries] = $this->measure(fn () => (new AccountHistory(new Request()))->$method());
        [$warm, $warmQueries] = $this->measure(fn () => (new AccountHistory(new Request()))->$method());
        $this->assertSame($before, $actual);
        $this->assertSame($actual, $warm);
        $decoded = json_decode($actual, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($size, $decoded['data']['total']);
        $this->assertCount($size, $decoded['data']['accounts']);
        $this->assertSame(range($size, 1), array_column($decoded['data']['accounts'], 'id'));
        foreach ($decoded['data']['accounts'] as $row) {
            $amount = $method === 'creditRecord' ? 'amount' : 'amount_out';
            $this->assertSame([['id' => 1000 + $row['id'], $amount => '1.25']], $row['refund']);
        }
        $this->assertCount($size + ($method === 'creditRecord' ? 5 : 6), $baseline);
        $this->assertCount($method === 'creditRecord' ? 6 : 7, $queries);
        $this->assertCount(3, $warmQueries);
        $refundReads = array_filter($queries, static fn ($query) => str_contains($query['query'], ' in ('));
        $this->assertCount($method === 'accountsRecord' ? 3 : 1, $refundReads);
        fwrite(STDERR, "$method n=$size: before=".count($baseline).' after='.count($queries).' warm='.count($warmQueries)."\n");
    }

    public function test_account_refunds_keep_both_relation_keys_deleted_filter_raw_amounts_and_empty_object(): void
    {
        $this->account(1, 101, 'product');
        $this->account(2, 101, 'product');
        $this->account(3, 102, 'renew');
        $this->account(4, 103, 'combine');
        $this->refund(11, 1, 101, '0.00', 9);
        $this->refund(12, 1, 101, '-1.25', 7);
        $this->refund(13, 1, 101, '2.35', 7);
        $this->refund(14, 2, 101, '3.45', 7);
        $this->refund(15, 1, 102, '99.00', 7);
        $this->refund(16, 1, 101, '88.00', 7, 1);
        $this->refund(17, 3, 101, '77.00', 7);
        $this->bind(['limit' => 100]);
        $this->assertParity('accountsRecord');
        $out = (new AccountHistory(new Request()))->accountsRecord()->getData(true)['data']['accounts'];
        $byId = array_column($out, null, 'id');
        $this->assertSame([['id' => 11, 'amount_out' => '0.00'], ['id' => 12, 'amount_out' => '-1.25'], ['id' => 13, 'amount_out' => '2.35']], $byId[1]['refund']);
        $this->assertSame([['id' => 14, 'amount_out' => '3.45']], $byId[2]['refund']);
        $objects = (new AccountHistory(new Request()))->accountsRecord()->getData()->data->accounts;
        $this->assertInstanceOf(\stdClass::class, $objects[0]->refund);
        $this->assertInstanceOf(\stdClass::class, $objects[1]->refund);
        $this->assertSame('订购产品', $byId[4]['type_zh']);
        $this->assertSame('Fixture gateway', $byId[1]['payment_zh']);
    }

    public function test_recharge_retains_its_distinct_parent_deleted_refund_and_gateway_rules(): void
    {
        $this->account(1, 101, 'recharge');
        $this->account(2, 102, 'recharge', 7, 1);
        $this->account(3, 103, 'product');
        $this->account(4, 104, 'recharge');
        DB::table('invoices')->where('id', 104)->update(['delete_time' => 1]);
        DB::table('accounts')->where('id', 4)->update(['gateway' => 'DisabledPay']);
        $this->refund(11, 1, 101, '1.25', 7);
        $this->refund(12, 1, 101, '2.35', 7, 1);
        $this->bind(['limit' => 100]);
        $this->assertParity('rechargeRecord');
        $out = (new AccountHistory(new Request()))->rechargeRecord()->getData(true)['data'];
        $this->assertSame([11, 4, 1], array_column($out['accounts'], 'id'));
        $this->assertSame(3, $out['total']);
        $this->assertSame('Disabled gateway', $out['accounts'][1]['payment_zh']);
        $this->assertSame([['id' => 11, 'amount_out' => '1.25']], $out['accounts'][2]['refund']);
    }

    public function test_credit_refunds_are_shared_per_relid_but_scoped_to_authenticated_uid_and_original_description_match(): void
    {
        $this->credit(1, 101, 'Credit Applied to Invoice #101', '-12.25');
        $this->credit(2, 101, 'Credit Applied to Renew Invoice #101', '-3.15');
        $this->credit(3, 0, 'prefix Credit Applied to Invoice #0 suffix', '-0.01');
        $this->credit(4, 102, 'credit applied to invoice #102', '-4.00');
        $this->credit(11, 101, 'prefix Credit Removed from Invoice #999 suffix', '1.25');
        $this->credit(12, 101, 'Credit Removed from Invoice #101', '-2.35');
        $this->credit(13, 101, 'Credit Removed from Invoice #101', '99.00', 9);
        $this->credit(14, 102, 'Credit Removed from Invoice #101', '4.15');
        $this->credit(15, 0, 'Credit Removed from Invoice #0', '0.00');
        $this->credit(16, 101, 'Credit Removed from Renew Invoice #101', '88.00');
        $this->credit(17, 101, 'credit removed from invoice #101', '0.36');
        $this->bind(['limit' => 100]);
        $this->assertParity('creditRecord');
        $out = (new AccountHistory(new Request()))->creditRecord()->getData(true)['data'];
        $byId = array_column($out['accounts'], null, 'id');
        $this->assertSame(4, $out['total']);
        $this->assertSame([['id' => 11, 'amount' => '1.25'], ['id' => 12, 'amount' => '-2.35'], ['id' => 17, 'amount' => '0.36']], $byId[1]['refund']);
        $this->assertSame($byId[1]['refund'], $byId[2]['refund']);
        $this->assertSame([['id' => 15, 'amount' => '0.00']], $byId[3]['refund']);
        $this->assertSame([['id' => 14, 'amount' => '4.15']], $byId[4]['refund']);
        $this->assertSame('credit applied to invoice #102', $byId[4]['type']);
    }

    public static function pages(): iterable
    {
        foreach (['accountsRecord', 'rechargeRecord', 'creditRecord'] as $method) {
            foreach ([['page' => 2, 'limit' => 2], ['page' => 1, 'limit' => 3, 'order' => 'a.pay_time', 'sort' => 'ASC'], ['page' => 9, 'limit' => 2]] as $parameters) {
                if ($method === 'creditRecord' && isset($parameters['order'])) {
                    $parameters['order'] = 'a.create_time';
                }
                yield $method.json_encode($parameters) => [$method, $parameters];
            }
        }
    }

    #[DataProvider('pages')]
    public function test_pagination_sorting_and_empty_pages_match_the_original(string $method, array $parameters): void
    {
        foreach (range(1, 5) as $id) {
            if ($method === 'creditRecord') {
                $this->credit($id, 100 + $id, 'Credit Applied to Invoice #'.(100 + $id), '-12.25');
                $this->credit(100 + $id, 100 + $id, 'Credit Removed from Invoice #'.(100 + $id), '1.25');
            } else {
                $this->account($id, 100 + $id, $method === 'rechargeRecord' ? 'recharge' : 'product');
                $this->refund(100 + $id, $id, 100 + $id, '1.25', 9);
            }
        }
        $this->bind($parameters);
        $this->assertParity($method);
        [$encoded, $queries] = $this->measure(fn () => (new AccountHistory(new Request()))->$method());
        $data = json_decode($encoded, true)['data'];
        $this->assertSame(5, $data['total']);
        if ($parameters['page'] === 9) {
            $this->assertSame([], $data['accounts']);
            foreach ($queries as $query) {
                $this->assertFalse(str_contains($query['query'], '`amount_out`, `refund`, `invoice_id`') || str_contains($query['query'], '`a`.`id`, `a`.`amount`, `a`.`relid`'));
            }
        } elseif ($parameters['page'] === 2) {
            $this->assertSame([3, 2], array_column($data['accounts'], 'id'));
        } else {
            $this->assertSame([1, 2, 3], array_column($data['accounts'], 'id'));
        }
    }

    public function test_standalone_account_projection_retains_sparse_keys_and_each_call_refreshes_refunds(): void
    {
        [$empty, $queries] = $this->measure(static fn () => response()->json(AccountHistory::withAccountRefunds([])));
        $this->assertSame('[]', $empty);
        $this->assertSame([], $queries);
        $parents = [8 => ['id' => 1, 'invoice_id' => 101], 19 => ['id' => 2, 'invoice_id' => 101]];
        $this->refund(11, 1, 101, '1.25', 9);
        $first = AccountHistory::withAccountRefunds($parents);
        $this->refund(12, 1, 101, '2.35', 9);
        DB::table('accounts')->where('id', 11)->update(['delete_time' => 1]);
        $second = AccountHistory::withAccountRefunds($parents);
        $this->assertSame([8, 19], array_keys($second));
        $this->assertSame([['id' => 11, 'amount_out' => '1.25']], $first[8]['refund']);
        $this->assertSame([['id' => 12, 'amount_out' => '2.35']], $second[8]['refund']);
        $this->assertEquals(new \stdClass(), $second[19]['refund']);
        $this->assertSame(['id', 'invoice_id', 'refund'], array_keys($second[8]));
    }

    public function test_credit_refunds_are_refreshed_on_a_reused_service_instance(): void
    {
        $this->credit(1, 101, 'Credit Applied to Invoice #101', '-12.25');
        $this->credit(11, 101, 'Credit Removed from Invoice #101', '1.25');
        $this->bind();
        $service = new AccountHistory(new Request());
        $first = $service->creditRecord()->getData(true)['data']['accounts'][0]['refund'];
        $this->credit(12, 101, 'Credit Removed from Invoice #101', '-2.35');
        $second = $service->creditRecord()->getData(true)['data']['accounts'][0]['refund'];
        $this->assertSame([['id' => 11, 'amount' => '1.25']], $first);
        $this->assertSame([['id' => 11, 'amount' => '1.25'], ['id' => 12, 'amount' => '-2.35']], $second);
    }

    public function test_refund_children_are_complete_without_a_limit_or_amount_aggregation(): void
    {
        $this->account(1, 101, 'product');
        $rows = [];
        foreach (range(1, 1000) as $number) {
            $rows[] = ['id' => 1000 + $number, 'uid' => 7, 'invoice_id' => 101, 'refund' => 1,
                'amount_out' => $number % 2 ? '0.01' : '-0.01'];
        }
        DB::table('accounts')->insert($rows);
        $this->bind(['limit' => 1]);
        $this->assertParity('accountsRecord');
        $out = (new AccountHistory(new Request()))->accountsRecord()->getData(true)['data']['accounts'];
        $this->assertCount(1000, $out[0]['refund']);
        $this->assertSame(['id' => 1001, 'amount_out' => '0.01'], $out[0]['refund'][0]);
        $this->assertSame(['id' => 2000, 'amount_out' => '-0.01'], $out[0]['refund'][999]);
    }

    public static function indexedCreditShapes(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            yield "uniform flags $size" => [$size, false];
            yield "mixed flags $size" => [$size, true];
        }
    }

    #[DataProvider('indexedCreditShapes')]
    public function test_credit_child_order_matches_original_with_mixed_and_uniform_index_flags(int $size, bool $mixed): void
    {
        $this->addCreditProvenanceIndex();
        foreach (range(1, $size) as $id) {
            $this->indexedCreditRows($id, $mixed);
        }
        DB::select('ANALYZE TABLE shd_credit');
        $this->bind(['limit' => $size]);
        $expected = (new AccountHistoryBeforeBatch(new Request()))->creditRecord()->getContent();
        app(SiteDataCache::class)->clear();
        [$actual, $cold] = $this->measure(fn () => (new AccountHistory(new Request()))->creditRecord());
        [$warm, $warmQueries] = $this->measure(fn () => (new AccountHistory(new Request()))->creditRecord());
        $this->assertSame($expected, $actual);
        $this->assertSame($expected, $warm);
        $this->assertCount(6 + ($mixed ? $size : 0), $cold);
        $this->assertCount(3 + ($mixed ? $size : 0), $warmQueries);
        foreach (json_decode($actual, true)['data']['accounts'] as $row) {
            $this->assertCount(2, $row['refund']);
            foreach ($row['refund'] as $refund) {
                $this->assertSame(['id', 'amount'], array_keys($refund));
            }
        }
    }

    public function test_only_one_mixed_credit_relation_falls_back_once_despite_repeated_payments(): void
    {
        $this->addCreditProvenanceIndex();
        foreach (range(1, 100) as $id) {
            $this->indexedCreditRows($id, $id === 1);
        }
        $this->credit(201, 10, 'Credit Applied to Renew Invoice #10', '-4.25');
        DB::select('ANALYZE TABLE shd_credit');
        $this->bind(['limit' => 101]);
        $expected = (new AccountHistoryBeforeBatch(new Request()))->creditRecord()->getContent();
        [$actual, $queries] = $this->measure(fn () => (new AccountHistory(new Request()))->creditRecord());
        $this->assertSame($expected, $actual);
        $this->assertCount(4, $queries);
        $records = array_column(json_decode($actual, true)['data']['accounts'], null, 'id');
        $this->assertSame($records[1]['refund'], $records[201]['refund']);
    }

    public function test_refunds_deleted_before_the_compatibility_lookup_keep_the_empty_object_shape(): void
    {
        $this->indexedCreditRows(1, true);
        $this->bind();
        $deleted = false;
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$deleted): void {
            if (!$deleted && str_contains($query->sql, '`a`.`aff_refund`')) {
                $deleted = true;
                DB::table('credit')->where('uid', 7)->where('relid', 10)
                    ->where('description', 'like', '%Credit Removed from Invoice #%')->delete();
            }
        });

        $response = (new AccountHistory(new Request()))->creditRecord();

        $this->assertTrue($deleted);
        $this->assertSame(1, $response->getData()->data->total);
        $this->assertInstanceOf(\stdClass::class, $response->getData()->data->accounts[0]->refund);
    }

    private function addCreditProvenanceIndex(): void
    {
        DB::statement("ALTER TABLE shd_credit ADD COLUMN operation_type VARCHAR(32) NOT NULL DEFAULT '',
            ADD COLUMN invoice_id INT NOT NULL DEFAULT 0, ADD KEY idx_credit_invoice_operation(invoice_id,operation_type,id)");
    }

    private function indexedCreditRows(int $id, bool $mixed): void
    {
        $relid = $id * 10;
        $this->credit($id, $relid, 'Credit Applied to Invoice #'.$relid, '-25.12');
        foreach ([3, 1, 4, 2] as $position) {
            DB::table('credit')->insert(['id' => 10000 + $id * 10 + $position,
                'uid' => $position === 2 ? 9 : 7, 'relid' => $relid,
                'description' => $position === 4 ? 'irrelevant' : 'prefix Credit Removed from Invoice #'.$relid.' suffix',
                'amount' => $position / 10, 'aff_refund' => $mixed && $position === 1 ? 1 : 0]);
        }
    }

    private function assertParity(string $method): void
    {
        $this->assertSame((new AccountHistoryBeforeBatch(new Request()))->$method()->getContent(),
            (new AccountHistory(new Request()))->$method()->getContent());
    }

    private function bind(array $parameters = []): void
    {
        $request = LegacyRequest::create('/accounts_record', 'GET', $parameters);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
    }

    private function measure(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $encoded = $callback()->getContent();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^select\b/i', $query['query']);
        }
        return [$encoded, $queries];
    }

    private function account(int $id, int $invoice, string $type, int $uid = 7, int $deleted = 0): void
    {
        DB::table('invoices')->updateOrInsert(['id' => $invoice], ['uid' => $uid, 'type' => $type]);
        DB::table('accounts')->insert(['id' => $id, 'uid' => $uid, 'invoice_id' => $invoice, 'amount_in' => '12.25',
            'gateway' => 'FixturePay', 'pay_time' => 1700000000 + $id, 'delete_time' => $deleted, 'trans_id' => 'T'.$id]);
    }

    private function refund(int $id, int $parent, int $invoice, string $amount, int $uid, int $deleted = 0): void
    {
        DB::table('accounts')->insert(['id' => $id, 'uid' => $uid, 'invoice_id' => $invoice, 'refund' => $parent,
            'amount_out' => $amount, 'gateway' => 'OtherPay', 'delete_time' => $deleted]);
    }

    private function credit(int $id, int $invoice, string $description, string $amount, int $uid = 7): void
    {
        DB::table('credit')->insert(['id' => $id, 'uid' => $uid, 'relid' => $invoice, 'description' => $description,
            'amount' => $amount, 'create_time' => 1700000000 + $id]);
    }
}
