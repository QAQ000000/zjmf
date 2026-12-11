<?php

namespace Tests\Feature;

use App\Support\SiteDataCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\AdminVoucherBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminVoucherBatchReadTest extends TestCase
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
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'role', 'role_user', 'clients', 'currencies', 'invoices',
            'invoice_items', 'voucher', 'voucher_invoices', 'voucher_type', 'voucher_post', 'express']);
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid(invoice_id)');
        DB::statement('ALTER TABLE shd_invoices ADD KEY userid(uid)');
        DB::table('configuration')->insert(['setting' => 'voucher_rate', 'value' => '5.5']);
        DB::table('user')->insert([
            ['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 0, 'only_mine' => 0],
            ['id' => 2, 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time(), 'is_sale' => 1, 'only_mine' => 1],
        ]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 2, 'role_id' => 1]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner &amp; name', 'currency' => 1, 'sale_id' => 2],
            ['id' => 8, 'username' => 'Other customer', 'currency' => 1, 'sale_id' => 3],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'prefix' => 'Y', 'suffix' => ' yuan']);
        DB::table('voucher_type')->insert(['id' => 11, 'uid' => 7, 'title' => 'Title &quot;A&quot;',
            'issue_type' => 'person', 'voucher_type' => 'common', 'bank' => 'Bank &amp; A', 'account' => '00123']);
        DB::table('voucher_post')->insert(['id' => 12, 'uid' => 7, 'province' => 'Province &amp; A', 'detail' => 'Street &quot;A&quot;']);
        DB::table('express')->insert(['id' => 13, 'name' => 'Express &amp; name', 'price' => '3.21']);
        DB::table('invoices')->insert(['id' => 900001, 'uid' => 7, 'status' => 'Paid', 'type' => 'voucher', 'subtotal' => '7.77']);
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function listShapes(): iterable
    {
        foreach (self::schemas() as $label => [$engine, $upgraded]) {
            foreach ([[1, 1], [20, 1], [100, 1], [1, 20], [1, 100]] as [$vouchers, $invoices]) {
                yield "$label $vouchers vouchers x $invoices invoices" => [$engine, $upgraded, $vouchers, $invoices];
            }
        }
    }

    #[DataProvider('listShapes')]
    public function test_actual_list_batches_current_page_subtotals_and_preserves_full_response(
        string $engine, bool $upgraded, int $vouchers, int $invoices
    ): void {
        $this->schemaVariant($engine, $upgraded);
        $this->seedVouchers($vouchers, $invoices, 1);
        $uri = '/admin/voucher/voucherlist?order=a.id&sort=ASC&limit='.$vouchers;
        [$before, $oldQueries] = $this->measure($uri, 'getVoucherList', true);
        [$actual, $queries] = $this->measure($uri, 'getVoucherList');
        [$warm, $hot] = $this->measure($uri, 'getVoucherList', cold: false);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame($actual->getContent(), $warm->getContent());
        $actual->assertJsonCount($vouchers, 'data.voucher')->assertJsonPath('data.total', $vouchers);
        $this->assertCount($vouchers, $this->reads($oldQueries, 'voucher_invoices'));
        $this->assertCount($vouchers, $this->reads($oldQueries, 'invoices'));
        $this->assertCount(1, $this->reads($queries, 'invoices'));
        $this->assertCount(1, $this->reads($queries, 'voucher_invoices'));
        $this->assertCount(6, $queries);
        $this->assertCount(5, $hot);
        fwrite(STDERR, "admin-voucher-list $engine upgraded=".(int) $upgraded." V=$vouchers I=$invoices before="
            .count($oldQueries).' after='.count($queries).' hot='.count($hot)."\n");
    }

    public static function detailShapes(): iterable
    {
        foreach (self::schemas() as $label => [$engine, $upgraded]) {
            foreach ([[1, 1], [20, 1], [100, 1], [1, 20], [1, 100], [100, 20]] as [$invoices, $items]) {
                yield "$label $invoices invoices x $items items" => [$engine, $upgraded, $invoices, $items];
            }
        }
    }

    #[DataProvider('detailShapes')]
    public function test_actual_detail_batches_items_without_changing_tax_description_or_order(
        string $engine, bool $upgraded, int $invoices, int $items
    ): void {
        $this->schemaVariant($engine, $upgraded);
        $this->seedVouchers(1, $invoices, $items);
        [$before, $oldQueries] = $this->measure('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail', true);
        [$actual, $queries] = $this->measure('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail');
        [$warm, $hot] = $this->measure('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail', cold: false);
        $this->assertSame($before->getContent(), $actual->getContent());
        $this->assertSame($actual->getContent(), $warm->getContent());
        $actual->assertJsonCount($invoices, 'data.invoices');
        $this->assertCount($invoices, $this->reads($oldQueries, 'invoice_items'));
        $this->assertCount(1, $this->reads($queries, 'invoice_items'));
        $this->assertCount(9, $queries);
        $this->assertCount(8, $hot);
        foreach ($actual->json('data.invoices') as $invoice) {
            $this->assertSame('5.5%', $invoice['taxed']);
            $this->assertSame('0.74', $invoice['taxed_amount']);
            $this->assertSame('13.55', $invoice['subtotal']);
            $this->assertCount($items, $invoice['items']);
            foreach ($invoice['items'] as $item) {
                $this->assertStringContainsString('Plan &amp; A ', $item['description']);
                $this->assertStringNotContainsString('|', $item['description']);
            }
        }
        $sum = 0;
        for ($index = 0; $index < $invoices; $index++) {
            $sum += '0.74';
        }
        $this->assertEquals($sum, $actual->json('data.voucher_amount'));
        fwrite(STDERR, "admin-voucher-detail $engine upgraded=".(int) $upgraded." I=$invoices L=$items before="
            .count($oldQueries).' after='.count($queries).' hot='.count($hot)."\n");
    }

    public static function schemas(): iterable
    {
        yield 'native InnoDB' => ['InnoDB', false];
        yield 'upgraded InnoDB' => ['InnoDB', true];
        yield 'native MyISAM' => ['MyISAM', false];
    }

    #[DataProvider('schemas')]
    public function test_duplicate_links_equal_amounts_deleted_or_foreign_invoices_and_items_keep_admin_semantics(string $engine, bool $upgraded): void
    {
        $this->schemaVariant($engine, $upgraded);
        $this->seedVouchers(3, 1, 1);
        foreach ([
            ['id' => 101, 'uid' => 8, 'subtotal' => '13.55', 'delete_time' => 0],
            ['id' => 102, 'uid' => 7, 'subtotal' => '99.99', 'delete_time' => 1],
            ['id' => 103, 'uid' => 7, 'subtotal' => '0.00', 'delete_time' => 0],
        ] as $invoice) {
            DB::table('invoices')->insert($invoice);
        }
        DB::table('voucher_invoices')->insert([
            ['voucher_id' => 1, 'invoice_id' => 1], ['voucher_id' => 1, 'invoice_id' => 101],
            ['voucher_id' => 1, 'invoice_id' => 101], ['voucher_id' => 1, 'invoice_id' => 102],
            ['voucher_id' => 1, 'invoice_id' => 103], ['voucher_id' => 1, 'invoice_id' => 999999],
        ]);
        DB::table('voucher_invoices')->where('voucher_id', 2)->delete();
        DB::table('voucher')->where('id', 3)->update(['uid' => 8]);
        DB::table('invoices')->where('id', 1)->update(['is_delete' => 1, 'status' => 'Unpaid']);
        foreach ([
            ['id' => 500, 'invoice_id' => 1, 'uid' => 8, 'type' => 'host', 'description' => 'Deleted|foreign &amp; text', 'delete_time' => 1],
            ['id' => 501, 'invoice_id' => 101, 'uid' => 8, 'type' => 'renew', 'description' => 'Foreign|invoice', 'delete_time' => 0],
            ['id' => 502, 'invoice_id' => 1, 'uid' => 7, 'type' => 'express', 'description' => 'Excluded express', 'delete_time' => 0],
            ['id' => 503, 'invoice_id' => 1, 'uid' => 7, 'type' => 'recharge', 'description' => 'Excluded recharge', 'delete_time' => 0],
        ] as $item) {
            DB::table('invoice_items')->insert($item);
        }
        foreach (['/admin/voucher/voucherlist?order=a.id&sort=ASC', '/admin/voucher/voucherlist?page=2&limit=1',
            '/admin/voucher/voucherlist?page=5&limit=1', '/admin/voucher/voucherlist?status=Reject'] as $uri) {
            $this->assertParity($uri, 'getVoucherList');
        }
        [$list] = $this->measure('/admin/voucher/voucherlist?order=a.id&sort=ASC', 'getVoucherList');
        $this->assertSame('27.10', $list->json('data.voucher.0.amount'));
        $this->assertSame('0.00', $list->json('data.voucher.1.amount'));
        $this->assertSame('7.77', $list->json('data.voucher.0.voucher_amount'));
        $detail = $this->assertParity('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail');
        $this->assertSame([1, 101, 103], array_column($detail->json('data.invoices'), 'id'));
        $byInvoice = array_column($detail->json('data.invoices'), null, 'id');
        $this->assertContains(['id' => 500, 'description' => 'Deleted foreign &amp; text'], $byInvoice[1]['items']);
        $this->assertSame([['id' => 501, 'description' => 'Foreign invoice']], $byInvoice[101]['items']);
        $this->assertSame([], $byInvoice[103]['items']);
        $this->assertSame('13.55', $detail->json('data.invoices.0.subtotal'));
        $this->assertSame('7.77', $detail->json('data.voucher.amount'));
        $this->assertSame(900001, $detail->json('data.invoice_id'));
    }

    public function test_list_scope_and_detail_existing_permissions_match_real_admin_routes(): void
    {
        $this->seedVouchers(2, 1, 1);
        DB::table('voucher')->where('id', 2)->update(['uid' => 8]);
        $owner = $this->assertParity('/admin/voucher/voucherlist?order=a.id&sort=ASC', 'getVoucherList', 2);
        $owner->assertJsonPath('data.total', 1)->assertJsonPath('data.voucher.0.id', 1);
        // Detail historically has no sales-owner restriction; this change only batches its relation reads.
        $this->assertParity('/admin/voucher/voucherdetail?id=2', 'getVoucherDetail', 2)->assertJsonPath('data.uid', 8);
        $this->flushSession();
        foreach (['/admin/voucher/voucherlist', '/admin/voucher/voucherdetail?id=1'] as $uri) {
            $this->getJson($uri)->assertOk()->assertJsonPath('status', 405)->assertJsonMissingPath('data');
        }
    }

    public function test_empty_and_missing_relations_zero_or_negative_rate_keep_nulls_entities_and_types(): void
    {
        $this->assertParity('/admin/voucher/voucherlist', 'getVoucherList')->assertJsonCount(0, 'data.voucher');
        foreach ([0, 999] as $id) {
            [$before] = $this->measure('/admin/voucher/voucherdetail?id='.$id, 'getVoucherDetail', true, expected: 400);
            [$actual] = $this->measure('/admin/voucher/voucherdetail?id='.$id, 'getVoucherDetail', expected: 400);
            $this->assertSame($before->getContent(), $actual->getContent());
        }
        $this->seedVouchers(1, 1, 1);
        DB::table('voucher')->where('id', 1)->update(['post_id' => 999, 'express_id' => 999]);
        foreach (['0', '-5', '6.125', ''] as $rate) {
            DB::table('configuration')->where('setting', 'voucher_rate')->update(['value' => $rate]);
            $actual = $this->assertParity('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail');
            $this->assertNull($actual->json('data.voucher.price'));
            $this->assertNull($actual->json('data.voucher.province'));
            $this->assertSame('Title &quot;A&quot;', $actual->json('data.voucher.title'));
        }
        DB::table('configuration')->where('setting', 'voucher_rate')->delete();
        $this->assertParity('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail');
        DB::table('voucher_invoices')->delete();
        $this->assertParity('/admin/voucher/voucherdetail?id=1', 'getVoucherDetail')->assertJsonPath('data.invoices', []);
    }

    public function test_list_and_detail_keep_vouchers_with_missing_titles_or_empty_invoice_types(): void
    {
        $this->seedVouchers(3, 1, 1);
        DB::table('voucher_type')->insert([
            'id' => 14, 'uid' => 7, 'title' => 'Personal title', 'issue_type' => 'person',
        ]);
        DB::table('voucher')->where('id', 1)->update(['type_id' => 999]);
        DB::table('voucher')->where('id', 2)->update(['type_id' => 14]);

        $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
        $this->getJson('/admin/voucher/voucherlist?order=a.id&sort=ASC')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.voucher.0.id', 1)
            ->assertJsonPath('data.voucher.0.title', null)
            ->assertJsonPath('data.voucher.0.issue_type_zh', '')
            ->assertJsonPath('data.voucher.0.amount', '13.55')
            ->assertJsonPath('data.voucher.1.issue_type_zh', '个人')
            ->assertJsonPath('data.voucher.2.issue_type_zh', '个人');

        $this->getJson('/admin/voucher/voucherdetail?id=1')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher.title', null)
            ->assertJsonPath('data.voucher.issue_type_zh', '')
            ->assertJsonPath('data.voucher.voucher_type_zh', '');
        $this->getJson('/admin/voucher/voucherdetail?id=2')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher.title', 'Personal title')
            ->assertJsonPath('data.voucher.issue_type_zh', '个人')
            ->assertJsonPath('data.voucher.voucher_type_zh', '');
        $this->getJson('/admin/voucher/voucherdetail?id=3')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.voucher.voucher_type_zh', '增值税普通发票');
    }

    private function seedVouchers(int $vouchers, int $invoicesPerVoucher, int $itemsPerInvoice): void
    {
        $invoices = $links = $items = $voucherRows = [];
        foreach (array_reverse(range(1, $vouchers)) as $voucher) {
            $voucherRows[] = ['id' => $voucher, 'uid' => 7, 'invoice_id' => 900001, 'type_id' => 11, 'post_id' => 12,
                'express_id' => 13, 'amount' => '7.77', 'status' => 'Pending', 'notes' => 'Notes &amp; raw'];
            foreach (array_reverse(range(1, $invoicesPerVoucher)) as $index) {
                $id = ($voucher - 1) * $invoicesPerVoucher + $index;
                $invoices[] = ['id' => $id, 'uid' => 7, 'status' => 'Paid', 'type' => 'product', 'subtotal' => '13.55'];
                $links[] = ['voucher_id' => $voucher, 'invoice_id' => $id];
                foreach (array_reverse(range(1, $itemsPerInvoice)) as $item) {
                    $items[] = ['id' => $id * 1000 + $item, 'invoice_id' => $id, 'uid' => 7, 'type' => 'host', 'description' => 'Plan &amp; A|'.$item];
                }
            }
        }
        DB::table('voucher')->insert($voucherRows);
        DB::table('invoices')->insert($invoices);
        DB::table('voucher_invoices')->insert($links);
        foreach (array_chunk($items, 500) as $chunk) {
            DB::table('invoice_items')->insert($chunk);
        }
    }

    private function schemaVariant(string $engine, bool $upgraded): void
    {
        foreach (['voucher', 'voucher_invoices', 'invoices', 'invoice_items'] as $table) {
            DB::statement('ALTER TABLE shd_'.$table.' ENGINE='.$engine);
        }
        if ($upgraded) {
            DB::statement('ALTER TABLE shd_invoice_items ADD KEY idx_invoice_items_rel_type_invoice(rel_id,type,invoice_id)');
        }
    }

    private function assertParity(string $uri, string $method, int $admin = 1): \Illuminate\Testing\TestResponse
    {
        [$before] = $this->measure($uri, $method, true, $admin);
        [$actual] = $this->measure($uri, $method, admin: $admin);
        $this->assertSame($before->getContent(), $actual->getContent());
        return $actual;
    }

    private function measure(string $uri, string $method, bool $legacy = false, int $admin = 1, bool $cold = true, int $expected = 200): array
    {
        $route = Route::getRoutes()->match(Request::create($uri));
        $original = $route->getAction();
        if ($legacy) {
            $action = AdminVoucherBeforeBatch::class.'@'.$method;
            $route->setAction(array_replace($original, ['uses' => $action, 'controller' => $action]));
        }
        $route->flushController();
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->withSession(['ADMIN_ID' => $admin, 'AUTH_ROLE_IDS_'.$admin => [1]])->getJson($uri)
                ->assertOk()->assertJsonPath('status', $expected);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
            $route->setAction($original);
            $route->flushController();
        }
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn ($query) =>
            preg_match('/^select\b.*?\bfrom\s+`shd_'.preg_quote($table, '/').'`(?:\s|$)/is', $query['query']) === 1));
    }
}
