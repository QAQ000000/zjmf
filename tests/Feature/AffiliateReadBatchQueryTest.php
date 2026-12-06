<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AffiliateReadBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

require_once __DIR__.'/../Fixtures/AffiliateReadBeforeBatch.php';

final class AffiliateReadBatchQueryTest extends TestCase
{
    use ProductEditDatabase;

    private bool $selectOnly = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'clients', 'contacts', 'currencies',
            'affiliates', 'affiliates_user', 'affiliates_user_setting', 'affiliates_products_setting', 'affiliate_ladder',
            'invoices', 'orders', 'invoice_items', 'host', 'products', 'accounts', 'credit']);
        DB::statement("ALTER TABLE shd_invoices MODIFY status VARCHAR(32) NOT NULL DEFAULT '', ADD KEY invoice_client_status_lookup (uid,delete_time,status,id)");
        DB::statement('ALTER TABLE shd_orders ADD KEY invoiceid(invoiceid), ADD KEY uid(uid)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id), ADD KEY rel_type_invoice(rel_id,type,invoice_id)');
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid(invoice_id)');
        // Later native schema redefines this table rather than using ALTER statements.
        DB::statement('ALTER TABLE shd_affiliates ADD withdraw_ing DECIMAL(12,2) NOT NULL DEFAULT 0, ADD audited_balance DECIMAL(10,2) NOT NULL DEFAULT 0, ADD sum DECIMAL(12,2) NOT NULL DEFAULT 0, MODIFY payamount INT NOT NULL DEFAULT 0');
        DB::statement('ALTER TABLE shd_credit ADD KEY relid_refund(relid,aff_refund)');
        DB::statement('ALTER TABLE shd_affiliates_products_setting ADD KEY pid(pid)');
        foreach (['affiliate_enabled' => '1', 'affiliate_type' => '2', 'affiliate_bates' => '10',
            'affiliate_is_renew' => '1', 'affiliate_renew_type' => '2', 'affiliate_renew' => '10',
            'affiliate_is_reorder' => '1', 'affiliate_reorder_type' => '2', 'affiliate_reorder' => '5',
            'affiliate_delay_commission' => '1', 'cancellation_time' => '1',
            'cookie_clientarea_nmae' => 'affiliate-query-test'] as $setting => $value) {
            DB::table('configuration')->insert(compact('setting', 'value'));
        }
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'user_login' => 'Fixture admin',
            'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => 'Y', 'suffix' => 'CNY']);
        DB::table('clients')->insert([
            ['id' => 7, 'currency' => 1, 'username' => 'Referrer'],
            ['id' => 8, 'currency' => 1, 'username' => 'Buyer'],
            ['id' => 9, 'currency' => 999, 'username' => 'Missing currency'],
        ]);
        DB::table('affiliates')->insert(['id' => 1, 'uid' => 7, 'balance' => '20.00']);
        DB::table('affiliates_user')->insert(['uid' => 8, 'affid' => 1]);
        DB::table('affiliates_user_setting')->insert(['uid' => 7]);
        DB::table('products')->insert(['id' => 31, 'name' => 'Compute &amp; fixture']);
        DB::table('host')->insert(['id' => 41, 'uid' => 8, 'productid' => 31, 'domain' => 'fixture.invalid', 'domainstatus' => 'Active']);
        DB::table('affiliates_products_setting')->insert(['pid' => 31, 'affiliate_enabled' => 1,
            'affiliate_bates' => '10.00', 'affiliate_type' => 2, 'affiliate_is_renew' => 1,
            'affiliate_renew' => '10.00', 'affiliate_renew_type' => 2]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->selectOnly) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function sizes(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            foreach ([0, 1] as $approved) {
                yield "$size approved=$approved" => [$size, $approved];
            }
        }
    }

    #[DataProvider('sizes')]
    public function test_admin_limit_one_has_bounded_queries_and_keeps_full_json(int $size, int $approved): void
    {
        $this->seedInvoices($size, $approved);
        $uri = '/admin/aff/useraffibuy_record?id=7&page=1&limit=1';
        [$old] = $this->read($uri, 'Admin');
        [$actual, $queries] = $this->read($uri);
        $this->assertSame($old->getContent(), $actual->getContent());
        $actual->assertJsonPath('total', $size)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoiceid', 100 + $size);
        $this->assertLessThanOrEqual(20, count($queries));
        $this->assertLessThanOrEqual(2, count($this->reads($queries, 'accounts')));
        fwrite(STDERR, "affiliate admin limit=1 N=$size approved=$approved SQL=".count($queries)."\n");
    }

    public function test_admin_page_holes_duplicate_order_links_and_total_eligibility_keep_the_old_response(): void
    {
        $this->seedInvoices(9, 0);
        DB::table('invoices')->whereIn('id', [102, 108])->update(['type' => 'recharge']);
        DB::table('invoices')->where('id', 107)->update(['is_aff' => 1, 'aff_commmission_bates' => '0.00']);
        DB::table('orders')->insert(['id' => 999, 'uid' => 8, 'invoiceid' => 109, 'create_time' => time()]);
        foreach (['page=1&limit=3', 'page=2&limit=3&order=i.id&sort=asc', 'page=9&limit=2',
            'page=1&limit=100&sort=asc', 'page=1&limit=3&start_time[]=1'] as $input) {
            $uri = '/admin/aff/useraffibuy_record?id=7&'.$input;
            [$old] = $this->read($uri, 'Admin');
            [$actual] = $this->read($uri);
            $this->assertSame($old->getContent(), $actual->getContent());
        }
    }

    public static function clientRoutes(): array
    {
        return [
            'Home' => ['Home', '/affbuyrecord'],
            'OpenAPI' => ['OpenApi', '/openapi/affiliates/record'],
        ];
    }

    #[DataProvider('clientRoutes')]
    public function test_authenticated_client_outputs_keep_filters_pagination_and_commission_settlement(string $tag, string $uri): void
    {
        $this->seedInvoices(9, 1);
        DB::table('invoices')->whereIn('id', [102, 108])->update(['type' => 'recharge', 'is_aff' => 0]);
        DB::table('invoices')->where('id', 107)->update(['aff_commmission_bates' => '0.00']);
        DB::table('invoices')->where('id', 104)->update(['status' => 'Refunded']);
        $this->authenticate();
        foreach (['page=1&limit=3', 'page=2&limit=3&order=id&sort=asc', 'page=9&limit=2',
            'page=1&limit=50&type=renew', 'page=1&limit=3&keywords=missing', 'page=1&limit=3&uid=9'] as $input) {
            [$old] = $this->read($uri.'?'.$input, $tag, false);
            [$actual] = $this->read($uri.'?'.$input, null, false);
            $this->assertSame($old->getContent(), $actual->getContent());
        }
        $this->assertSame('20.00', DB::table('affiliates')->where('uid', 7)->value('balance'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function ladderSizes(): array
    {
        return [[1], [20], [100]];
    }

    #[DataProvider('ladderSizes')]
    public function test_monthly_ladder_uses_five_selects_with_identical_decimal_totals(int $size): void
    {
        $this->seedInvoices($size, 0);
        DB::table('affiliate_ladder')->insert([
            ['turnover' => '0.00', 'bates' => '0.00'], ['turnover' => '100.00', 'bates' => '2.00'],
            ['turnover' => '1000000.00', 'bates' => '3.00'],
        ]);
        foreach (['8', [8], '8,8', [8, 9], '', []] as $buyers) {
            $expected = AffiliateReadBeforeBatch::getLadder(7, $buyers);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->selectOnly = true;
            try {
                $actual = getLadder(7, $buyers);
                $queries = DB::getQueryLog();
            } finally {
                $this->selectOnly = false;
                DB::disableQueryLog();
            }
            $this->assertSame($expected, $actual);
            $this->assertCount(5, $queries);
        }
    }

    public function test_ladder_preserves_month_start_currency_and_unfiltered_line_semantics(): void
    {
        $this->seedInvoices(8, 0);
        DB::table('invoices')->where('id', 101)->update(['paid_time' => strtotime(date('Y-m-01'))]);
        DB::table('invoices')->where('id', 102)->update(['status' => 'Refunded']);
        DB::table('invoices')->where('id', 103)->update(['uid' => 9]);
        DB::table('invoices')->where('id', 104)->update(['delete_time' => 1]);
        DB::table('invoice_items')->where('invoice_id', 105)->update(['rel_id' => 999]);
        DB::table('invoice_items')->where('invoice_id', 106)->update(['amount' => '-10.01', 'type' => 'other', 'delete_time' => 1]);
        DB::table('accounts')->where('invoice_id', 107)->update(['amount_out' => '-1.01', 'delete_time' => 1]);
        DB::table('accounts')->where('invoice_id', 108)->update(['refund' => 0]);
        DB::table('invoice_items')->insert(['invoice_id' => 108, 'uid' => 99, 'rel_id' => 41, 'type' => 'setup', 'amount' => '0.01']);
        foreach (['8', [8, 9], '9'] as $buyers) {
            $this->assertSame(AffiliateReadBeforeBatch::getLadder(7, $buyers), getLadder(7, $buyers));
        }
    }

    public static function summarySizes(): array
    {
        return [[1], [20], [100], [201]];
    }

    #[DataProvider('summarySizes')]
    public function test_pending_settlement_summary_batches_reads_without_posting_or_marking_refunds(int $size): void
    {
        $this->seedInvoices($size, 0);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            app(\App\Services\Logic\AffiliateCommissionSettlement::class)->confirmForAffiliate(7);
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $affiliate = DB::table('affiliates')->where('uid', 7)->first();
        $this->assertSame('20.00', $affiliate->balance);
        $this->assertSame(bcmul('8.90', (string) $size, 2), $affiliate->audited_balance);
        $this->assertSame(bcadd('20.00', $affiliate->audited_balance, 2), $affiliate->sum);
        $this->assertSame(0, DB::table('invoices')->where('is_aff', 1)->count());
        $this->assertSame(0, DB::table('accounts')->where('aff_refund', 1)->count());
        $this->assertSame(0, DB::table('credit')->where('aff_refund', 1)->count());
        $this->assertSame(0, DB::transactionLevel());
        $chunks = (int) ceil($size / 200);
        $this->assertLessThanOrEqual(19 + 6 * $chunks, count($queries));
        $this->assertLessThanOrEqual(1 + $chunks, count($this->reads($queries, 'accounts')));
        $this->assertCount(2, array_filter($queries, static fn ($query) => str_contains($query['query'], 'for update')));
        fwrite(STDERR, "affiliate pending summary N=$size SQL=".count($queries)."\n");
    }

    private function seedInvoices(int $size, int $approved): void
    {
        foreach (range(1, $size) as $id) {
            $invoiceId = 100 + $id;
            DB::table('invoices')->insert(['id' => $invoiceId, 'uid' => 8, 'type' => 'renew', 'status' => 'Paid',
                'subtotal' => '100.00', 'create_time' => time() - 100 + $id, 'paid_time' => time() + 86400,
                'is_aff' => $approved, 'aff_commission' => '10.00', 'aff_commmission_bates' => '10.00',
                'aff_commmission_bates_type' => 2]);
            DB::table('orders')->insert(['id' => $invoiceId, 'uid' => 8, 'invoiceid' => $invoiceId, 'create_time' => time() - 100 + $id]);
            DB::table('invoice_items')->insert(['invoice_id' => $invoiceId, 'uid' => 8, 'type' => 'renew',
                'rel_id' => 41, 'amount' => '100.00']);
            DB::table('accounts')->insert(['invoice_id' => $invoiceId, 'uid' => 8, 'refund' => 1, 'amount_out' => '10.00', 'aff_refund' => 0]);
            DB::table('credit')->insert(['relid' => $invoiceId, 'uid' => 8, 'description' => 'Credit Removed from Invoice', 'amount' => '-1.00', 'aff_refund' => 0]);
        }
    }

    private function authenticate(): void
    {
        config(['zjmf.jwt_key' => str_repeat('affiliate-query-test', 3)]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Referrer'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1'], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function read(string $uri, ?string $legacy = null, bool $selectOnly = true): array
    {
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy !== null) {
            $method = ['Admin' => 'useraffibuyrecord', 'Home' => 'affbuyrecord', 'OpenApi' => 'affiliateRecord'][$legacy];
            $uses = 'Tests\\Fixtures\\'.$legacy.'AffiliateReadBeforeBatch@'.$method;
            $route->setAction(array_replace($original, ['uses' => $uses, 'controller' => $uses]));
        }
        $route->flushController();
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->selectOnly = $selectOnly;
        try {
            $response = $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]])->getJson($uri)
                ->assertOk()->assertJsonPath('status', 200);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->selectOnly = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => str_contains($query['query'], 'from `shd_'.$table.'`')));
    }
}
