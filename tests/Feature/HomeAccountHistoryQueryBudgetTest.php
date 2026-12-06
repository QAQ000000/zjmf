<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class HomeAccountHistoryQueryBudgetTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'clients', 'contacts', 'currencies', 'plugin', 'invoices', 'accounts', 'credit']);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid (invoice_id), ADD KEY userid (uid), ADD KEY date (create_time), ADD KEY transid (trans_id(32))');
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'history-query-fixture']);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'currency' => 1, 'status' => 1, 'credit' => '31.25'],
            ['id' => 8, 'username' => 'Other owner', 'currency' => 2, 'status' => 1, 'credit' => '21.20'],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元'],
            ['id' => 2, 'default' => 0, 'code' => 'USD', 'prefix' => '$', 'suffix' => ''],
        ]);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function histories(): iterable
    {
        foreach (['accounts_record', 'credit_record', 'recharge_record'] as $route) {
            foreach ([false, true] as $refunds) {
                yield "$route refunds=$refunds" => [$route, $refunds];
            }
        }
    }

    #[DataProvider('histories')]
    public function test_authenticated_history_queries_stay_fixed_for_one_twenty_and_one_hundred_records(string $route, bool $refunds): void
    {
        $coldCounts = $hotCounts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedRecords($route, $size, $refunds);
            [$cold, $queries] = $this->measure($route.'?limit=100&order=a.id&sort=ASC');
            $coldCounts[] = count($queries);
            $cold->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', $size)
                ->assertJsonCount($size, 'data.accounts')->assertJsonPath('data.currency.code', 'CNY');
            foreach ($cold->json('data.accounts') as $index => $row) {
                $id = $index + 1;
                $this->assertSame($id, $row['id']);
                $this->assertSame('13.55', $row[$route === 'credit_record' ? 'amount' : 'amount_in']);
                $key = $route === 'credit_record' ? 'amount' : 'amount_out';
                $this->assertSame($refunds ? [
                    ['id' => 10000 + $id * 2, $key => '-1.11'],
                    ['id' => 10001 + $id * 2, $key => '0.00'],
                ] : [], $row['refund']);
            }
            $refundQueries = $this->refundReads($queries, $route);
            $this->assertCount(1, $refundQueries);
            $this->assertSame(range(1, $size), $cold->json('data.accounts.*.id'));
            [$hot, $hotQueries] = $this->measure($route.'?limit=100&order=a.id&sort=ASC', false);
            $hotCounts[] = count($hotQueries);
            $this->assertSame($cold->getContent(), $hot->getContent());
            $this->assertSame($size, DB::table($route === 'credit_record' ? 'credit' : 'accounts')->where('id', '<=', 100)->count());
            $this->assertSame('31.25', DB::table('clients')->where('id', 7)->value('credit'));
        }
        $this->assertSame(array_fill(0, 3, $route === 'credit_record' ? 6 : 7), $coldCounts);
        $this->assertSame([4, 4, 4], $hotCounts);
        fwrite(STDERR, "$route HTTP refunds=$refunds: cold=$coldCounts[0] hot=$hotCounts[0]\n");
    }

    public static function routes(): array
    {
        return [['accounts_record'], ['credit_record'], ['recharge_record']];
    }

    #[DataProvider('routes')]
    public function test_pagination_loads_only_current_page_refunds_and_empty_pages_skip_the_lookup(string $route): void
    {
        $this->seedRecords($route, 100, true);
        [$response, $queries] = $this->measure($route.'?limit=2&page=3&order=a.id&sort=ASC');
        $response->assertOk()->assertJsonPath('data.total', 100)->assertJsonCount(2, 'data.accounts');
        $this->assertSame([5, 6], $response->json('data.accounts.*.id'));
        $this->assertCount(1, $refunds = $this->refundReads($queries, $route));
        $this->assertContains($route === 'credit_record' ? 1005 : 5, $refunds[0]['bindings']);
        $this->assertContains($route === 'credit_record' ? 1006 : 6, $refunds[0]['bindings']);
        $this->assertNotContains($route === 'credit_record' ? 1004 : 4, $refunds[0]['bindings']);
        [$empty, $emptyQueries] = $this->measure($route.'?limit=2&page=1000');
        $empty->assertOk()->assertJsonPath('data.total', 100)->assertJsonPath('data.accounts', []);
        $this->assertCount(0, $this->refundReads($emptyQueries, $route));
    }

    #[DataProvider('routes')]
    public function test_empty_refunds_remain_json_objects_and_the_next_request_observes_new_refunds(string $route): void
    {
        $this->seedRecords($route, 1, false);
        [$first] = $this->measure($route);
        $this->assertInstanceOf(\stdClass::class, json_decode($first->getContent())->data->accounts[0]->refund);
        $this->refunds($route, 1);
        [$second] = $this->measure($route, false);
        $second->assertJsonCount(2, 'data.accounts.0.refund');
        $this->assertIsArray(json_decode($second->getContent())->data->accounts[0]->refund);
    }

    #[DataProvider('routes')]
    public function test_authenticated_customer_scope_ignores_input_uid_and_unauthenticated_requests_are_denied(string $route): void
    {
        $this->seedRecords($route, 1, true);
        if ($route === 'credit_record') {
            DB::table('credit')->insert(['id' => 99, 'uid' => 8, 'relid' => 1001, 'description' => 'Credit Applied to Invoice #1001', 'amount' => '999.00']);
        } else {
            DB::table('accounts')->insert(['id' => 99, 'uid' => 8, 'invoice_id' => 1001, 'amount_in' => '999.00']);
        }
        [$response] = $this->measure($route.'?uid=8&limit=100');
        $response->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.total', 1)
            ->assertJsonCount(1, 'data.accounts')->assertJsonPath('data.accounts.0.id', 1);
        $this->getJson('/'.$route.'?uid=7')->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');
        [$other] = $this->measure($route.'?uid=7&limit=100', false, 8);
        $other->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.accounts.0.id', 99)
            ->assertJsonPath('data.currency.code', 'USD');
    }

    private function seedRecords(string $route, int $size, bool $refunds): void
    {
        foreach (['accounts', 'credit', 'invoices'] as $table) {
            DB::table($table)->delete();
        }
        foreach (range(1, $size) as $id) {
            DB::table('invoices')->insert(['id' => 1000 + $id, 'uid' => 7, 'type' => $route === 'recharge_record' ? 'recharge' : 'product']);
            if ($route === 'credit_record') {
                DB::table('credit')->insert(['id' => $id, 'uid' => 7, 'relid' => 1000 + $id, 'amount' => '13.55',
                    'description' => 'Credit Applied to Invoice #'.(1000 + $id), 'create_time' => $id]);
            } else {
                DB::table('accounts')->insert(['id' => $id, 'uid' => 7, 'invoice_id' => 1000 + $id, 'amount_in' => '13.55',
                    'pay_time' => $id, 'gateway' => 'bank', 'description' => 'History '.$id]);
            }
            if ($refunds) {
                $this->refunds($route, $id);
            }
        }
    }

    private function refunds(string $route, int $id): void
    {
        foreach (['-1.11', '0.00'] as $offset => $amount) {
            $row = ['id' => 10000 + $id * 2 + $offset, 'uid' => 7];
            if ($route === 'credit_record') {
                DB::table('credit')->insert($row + ['relid' => 1000 + $id, 'description' => 'Credit Removed from Invoice #'.(1000 + $id), 'amount' => $amount]);
            } else {
                // Keep recharge parents' total independent of the refund rows, whose uid was never a child predicate.
                DB::table('accounts')->insert(array_replace($row, ['uid' => 0]) + ['invoice_id' => 1000 + $id, 'refund' => $id, 'amount_out' => $amount]);
            }
        }
    }

    private function measure(string $uri, bool $cold = true, int $uid = 7): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/'.$uri, ['Authorization' => 'Bearer '.createJwt(['id' => $uid, 'username' => 'History fixture'])]);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function refundReads(array $queries, string $route): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool => $route === 'credit_record'
            ? in_array('%Credit Removed from Invoice #%', $query['bindings'], true)
            : str_contains($query['query'], '`refund` in')));
    }
}
