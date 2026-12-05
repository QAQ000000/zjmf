<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\LegacyVoucherReadController;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientVoucherQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $measuring = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with the isolated MySQL 5.7 database.');
        }
        $this->assertIsolatedTestDatabase();
        $this->assertSame('mysql', DB::connection()->getDriverName());
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'invoices', 'invoice_items',
            'voucher', 'voucher_invoices', 'voucher_type', 'voucher_post', 'express',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'voucher-query-fixture'],
            ['setting' => 'voucher_rate', 'value' => '5'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'status' => 1, 'currency' => 1],
            ['id' => 8, 'username' => 'Other customer', 'status' => 1, 'currency' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
        $this->withoutExceptionHandling();
    }

    public static function sizes(): iterable
    {
        foreach ([1, 20, 100] as $size) {
            yield (string) $size => [$size];
        }
    }

    #[DataProvider('sizes')]
    public function test_request_filters_and_paginates_in_sql_with_a_fixed_query_budget(int $size): void
    {
        $invoices = [];
        foreach (range(1, $size) as $id) {
            $invoices[] = ['id' => $id, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'];
        }
        DB::table('invoices')->insert($invoices);
        [$data, $queries] = $this->measure('/voucher/voucherrequest?limit=1');
        $this->assertSame($size, $data['data']['total']);
        $this->assertCount(1, $data['data']['invoices']);
        $this->assertSame($size, $data['data']['invoices'][0]['id']);
        $this->assertCount(4, $queries, implode("\n", array_column($queries, 'query')));
        $reads = $this->reads($queries, 'invoices');
        $this->assertCount(2, $reads);
        $this->assertStringContainsString('not in (select', $reads[1]['query']);
        $this->assertStringContainsString('limit 1', $reads[1]['query']);
        $this->assertSame(2, count(array_filter($queries, static fn ($query) => str_contains($query['query'], 'shd_voucher_invoices'))));
    }

    #[DataProvider('sizes')]
    public function test_list_subtotals_are_loaded_once_for_the_page(int $size): void
    {
        $invoices = $vouchers = $links = [];
        foreach (range(1, $size) as $id) {
            $invoices[] = ['id' => $id, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'];
            $vouchers[] = ['id' => $id, 'uid' => 7];
            $links[] = ['voucher_id' => $id, 'invoice_id' => $id];
        }
        DB::table('invoices')->insert($invoices);
        DB::table('voucher')->insert($vouchers);
        DB::table('voucher_invoices')->insert($links);
        [$data, $queries] = $this->measure('/voucher/voucherlist?limit='.$size);
        $this->assertSame($size, $data['data']['total']);
        $this->assertCount($size, $data['data']['voucher']);
        foreach ($data['data']['voucher'] as $voucher) {
            $this->assertSame(13.55, $voucher['invoices_subtotal']);
        }
        $this->assertCount(5, $queries, implode("\n", array_column($queries, 'query')));
        $this->assertCount(1, $this->reads($queries, 'invoices'));
        $this->assertSame(1, count(array_filter($queries, static fn ($query) => str_contains($query['query'], 'shd_voucher_invoices'))));
    }

    public static function projectionSizes(): iterable
    {
        foreach (self::sizes() as $label => [$size]) {
            yield 'detail '.$label => [$size, false];
            yield 'preview '.$label => [$size, true];
        }
    }

    #[DataProvider('projectionSizes')]
    public function test_detail_and_preview_batch_items_without_changing_tax_or_description(int $size, bool $preview): void
    {
        DB::table('voucher')->insert(['id' => 201, 'uid' => 7]);
        $invoices = $links = $items = [];
        foreach (range(1, $size) as $id) {
            $invoices[] = ['id' => $id, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'];
            $links[] = ['voucher_id' => 201, 'invoice_id' => $id];
            $items[] = ['id' => $id, 'invoice_id' => $id, 'type' => 'host', 'description' => 'Plan|'.$id];
        }
        DB::table('invoices')->insert($invoices);
        DB::table('voucher_invoices')->insert($links);
        DB::table('invoice_items')->insert($items);
        $uri = $preview ? '/voucher/issuevoucher?'.http_build_query(['invoice_ids' => range(1, $size)]) : '/voucher/voucherdetail?id=201';
        [$data, $queries] = $this->measure($uri);
        $this->assertCount($size, $data['data']['invoices']);
        $tax = 0;
        foreach ($data['data']['invoices'] as $invoice) {
            $tax += 5 / 100 * 13.55;
            $this->assertSame(0.68, $invoice['taxed_amount']);
            $this->assertSame([['id' => $invoice['id'], 'description' => 'Plan'.($preview ? ' ' : '|').$invoice['id']]], $invoice['items']);
        }
        $this->assertSame(bcsub($tax, 0, 2), $data['data']['voucher_amount']);
        $this->assertCount($preview ? 7 : 6, $queries, implode("\n", array_column($queries, 'query')));
        $this->assertCount(1, $this->reads($queries, 'invoice_items'));
    }

    public function test_request_legacy_json_covers_rejected_mixed_and_missing_voucher_links(): void
    {
        foreach (range(1, 12) as $id) {
            DB::table('invoices')->insert(['id' => $id, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => $id]);
        }
        DB::table('invoices')->where('id', 7)->update(['uid' => 8]);
        DB::table('invoices')->where('id', 8)->update(['delete_time' => 1]);
        DB::table('invoices')->where('id', 9)->update(['status' => 'Unpaid']);
        DB::table('invoices')->where('id', 10)->update(['type' => 'recharge']);
        DB::table('invoices')->where('id', 11)->update(['type' => 'combine']);
        DB::table('invoices')->where('id', 12)->update(['type' => 'voucher']);
        DB::table('voucher')->insert([
            ['id' => 21, 'uid' => 7, 'status' => 'Reject'],
            ['id' => 22, 'uid' => 7, 'status' => 'Pending'],
            ['id' => 23, 'uid' => 8, 'status' => 'Cancelled'],
        ]);
        DB::table('voucher_invoices')->insert([
            ['voucher_id' => 21, 'invoice_id' => 2], ['voucher_id' => 21, 'invoice_id' => 2],
            ['voucher_id' => 22, 'invoice_id' => 3], ['voucher_id' => 21, 'invoice_id' => 4],
            ['voucher_id' => 22, 'invoice_id' => 4], ['voucher_id' => 999, 'invoice_id' => 5],
            ['voucher_id' => 23, 'invoice_id' => 6],
        ]);
        foreach (['', '?page=1&limit=2&order=id&sort=ASC', '?page=2&limit=2&order=id&sort=ASC', '?page=3&limit=2',
            '?keywords=2', '?keywords=3', '?keywords=7&uid=8', '?order=id&sort=legacy-value', '?order=id,paid_time', '?order=bad-order'] as $query) {
            [$data] = $this->measure('/voucher/voucherrequest'.$query);
            $this->assertSame($this->legacy('getVoucherRequest'), $data);
        }
        [$data] = $this->measure('/voucher/voucherrequest?limit=100&order=id&sort=ASC');
        $this->assertSame([1, 2, 5], array_column($data['data']['invoices'], 'id'));
        $this->assertSame(3, $data['data']['total']);
    }

    public function test_list_totals_deduplicate_invoice_ids_without_deduplicating_equal_amounts(): void
    {
        foreach ([
            ['id' => 1, 'uid' => 7, 'subtotal' => '13.55'], ['id' => 2, 'uid' => 7, 'subtotal' => '13.55'],
            ['id' => 3, 'uid' => 8, 'subtotal' => '999.99'], ['id' => 4, 'uid' => 7, 'subtotal' => '99.99', 'delete_time' => 1],
            ['id' => 5, 'uid' => 7, 'subtotal' => '4.12'],
        ] as $invoice) {
            DB::table('invoices')->insert($invoice);
        }
        foreach ([
            ['id' => 21, 'uid' => 7, 'invoice_id' => 5], ['id' => 22, 'uid' => 7],
            ['id' => 23, 'uid' => 8], ['id' => 24, 'uid' => 7],
        ] as $voucher) {
            DB::table('voucher')->insert($voucher);
        }
        DB::table('voucher_invoices')->insert([
            ['voucher_id' => 21, 'invoice_id' => 1], ['voucher_id' => 21, 'invoice_id' => 1],
            ['voucher_id' => 21, 'invoice_id' => 2], ['voucher_id' => 21, 'invoice_id' => 3],
            ['voucher_id' => 21, 'invoice_id' => 4], ['voucher_id' => 24, 'invoice_id' => 999],
        ]);
        foreach (['?order=a.id&sort=ASC', '?limit=1&page=2', '?limit=1&page=4'] as $query) {
            [$data] = $this->measure('/voucher/voucherlist'.$query);
            $this->assertSame($this->legacy('getVoucherList'), $data);
        }
        [$data] = $this->measure('/voucher/voucherlist?order=a.id&sort=ASC');
        $this->assertSame(27.1, $data['data']['voucher'][0]['invoices_subtotal']);
        $this->assertSame('4.12', $data['data']['voucher'][0]['amount']);
        $this->assertSame(0, $data['data']['voucher'][1]['invoices_subtotal']);
        $this->assertSame(0, $data['data']['voucher'][2]['invoices_subtotal']);
    }

    public function test_detail_and_preview_full_legacy_json_keep_ownership_items_and_tax_rules(): void
    {
        DB::table('voucher_type')->insert(['id' => 11, 'uid' => 7, 'title' => 'Owned title', 'issue_type' => 'person']);
        DB::table('voucher')->insert([
            ['id' => 21, 'uid' => 7, 'type_id' => 11, 'status' => 'Paid'],
            ['id' => 22, 'uid' => 8, 'type_id' => 11, 'status' => 'Paid'],
        ]);
        foreach ([
            ['id' => 1, 'uid' => 7, 'subtotal' => '13.55', 'type' => 'product', 'status' => 'Paid'],
            ['id' => 2, 'uid' => 7, 'subtotal' => '13.55', 'type' => 'renew', 'status' => 'Unpaid'],
            ['id' => 3, 'uid' => 8, 'subtotal' => '99.99', 'type' => 'product'],
            ['id' => 4, 'uid' => 7, 'subtotal' => '99.99', 'type' => 'product', 'delete_time' => 1],
        ] as $invoice) {
            DB::table('invoices')->insert($invoice);
        }
        foreach ([1, 1, 2, 3, 4] as $id) {
            DB::table('voucher_invoices')->insert(['voucher_id' => 21, 'invoice_id' => $id]);
        }
        foreach ([
            ['id' => 11, 'invoice_id' => 1, 'type' => 'host', 'description' => 'Plan|A'],
            ['id' => 12, 'invoice_id' => 1, 'type' => 'host', 'description' => 'Plan|B', 'delete_time' => 1],
            ['id' => 13, 'invoice_id' => 2, 'type' => 'renew', 'description' => 'Renew|A'],
            ['id' => 14, 'invoice_id' => 1, 'type' => 'express', 'description' => 'Hidden express'],
            ['id' => 15, 'invoice_id' => 3, 'type' => 'host', 'description' => 'Other customer'],
        ] as $item) {
            DB::table('invoice_items')->insert($item);
        }
        foreach (['/voucher/voucherdetail?id=21' => 'getVoucherDetail', '/voucher/issuevoucher?invoice_ids[]=1&invoice_ids[]=2&invoice_ids[]=3&invoice_ids[]=4&uid=8' => 'getIssueVoucher'] as $uri => $method) {
            [$data] = $this->measure($uri);
            $this->assertSame($this->legacy($method), $data);
            $this->assertSame([1, 2], array_column($data['data']['invoices'], 'id'));
            $this->assertSame('1.35', $data['data']['voucher_amount']);
        }
        [$data] = $this->measure('/voucher/voucherdetail?id=22&uid=8', 400);
        $this->assertArrayNotHasKey('data', $data);
    }

    public function test_empty_sets_and_missing_auth_keep_the_existing_response_contract(): void
    {
        foreach (['/voucher/voucherrequest' => 'getVoucherRequest', '/voucher/voucherlist' => 'getVoucherList', '/voucher/issuevoucher' => 'getIssueVoucher'] as $uri => $method) {
            [$data] = $this->measure($uri);
            $this->assertSame($this->legacy($method), $data);
        }
        $this->withHeader('Authorization', '');
        foreach (['/voucher/voucherrequest', '/voucher/voucherlist', '/voucher/voucherdetail?id=1', '/voucher/issuevoucher'] as $uri) {
            $this->getJson($uri.(str_contains($uri, '?') ? '&' : '?').'uid=7')->assertOk()->assertJsonPath('status', 405);
        }
    }

    private function measure(string $uri, int $status = 200): array
    {
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson($uri)->assertOk()->assertJsonPath('status', $status)->json();
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function legacy(string $method): array
    {
        return json_decode((new LegacyVoucherReadController())->$method()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) => preg_match('/^select.*? from `shd_'.preg_quote($table, '/').'`/i', $query['query']) === 1));
    }
}
