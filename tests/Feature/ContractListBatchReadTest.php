<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ContractController;
use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ContractListsBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class ContractListBatchReadTest extends TestCase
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
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'contract', 'contract_pdf', 'host', 'products', 'orders', 'invoices', 'invoice_items',
        ]);
        Schema::table('contract', static fn (Blueprint $table) => $table->unsignedTinyInteger('base')->default(0));
        Schema::table('contract_pdf', static function (Blueprint $table): void {
            $table->string('express_company')->default('');
            $table->string('express_order')->default('');
            $table->unsignedTinyInteger('cancel_post')->default(0);
        });
        DB::statement('ALTER TABLE shd_contract_pdf ADD KEY uid (uid), ADD KEY host_id (host_id)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid (invoice_id), ADD KEY userid (uid,type,rel_id)');
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'contract-list-query'],
            ['setting' => 'contract_open', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'Owner', 'currency' => 1, 'status' => 1],
            ['id' => 8, 'username' => 'Other owner', 'currency' => 1, 'status' => 1],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Contract product']);
        DB::table('contract')->insert([
            ['id' => 1, 'name' => 'Product contract', 'status' => 1, 'base' => 0, 'product_id' => '11'],
            ['id' => 2, 'name' => 'Base contract', 'status' => 1, 'base' => 1, 'product_id' => ''],
        ]);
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
        foreach (['host', 'contractList'] as $method) {
            foreach ([1, 20, 100] as $size) {
                yield "$method $size" => [$method, $size];
            }
        }
    }

    #[DataProvider('populations')]
    public function test_authenticated_routes_keep_complete_output_and_fixed_related_reads(string $method, int $size): void
    {
        $this->upgradeInvoiceIndex();
        foreach (range(1, $size) as $id) {
            $this->hostRow($id);
            if ($method === 'contractList') {
                $this->pdf($id, $id, 3);
                DB::table('invoice_items')->insert(['id' => $id, 'uid' => 7, 'type' => 'contract', 'rel_id' => $id, 'invoice_id' => 1000 + $id]);
            }
        }
        DB::select('ANALYZE TABLE shd_contract_pdf, shd_invoice_items');
        [$actual, $cold] = $this->read($method, ['limit' => $size]);
        [$warm, $hot] = $this->read($method, ['limit' => $size], false);
        [$expected, $before] = $this->old($method);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $current = (new ContractController())->$method()->getData(true);
        $serviceQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame($expected, $actual);
        $this->assertSame($expected, $current);
        $this->assertSame($actual, $warm);
        $this->assertCount($size, $actual['data'][$method === 'host' ? 'hosts' : 'lists']);
        $this->assertCount(1, $this->relatedReads($cold, $method));
        $this->assertCount(1, $this->relatedReads($hot, $method));
        $this->assertCount($size, $this->relatedReads($before, $method));
        $this->assertCount(8, $cold);
        $this->assertCount(6, $hot);
        $this->assertCount($size + 4, $before);
        $this->assertCount(5, $serviceQueries);
        fwrite(STDERR, "contract $method n=$size: cold=".count($cold).' warm='.count($hot).' old-service='.count($before).' new-service='.count($serviceQueries)."\n");
    }

    public static function indexModes(): array
    {
        return [['legacy', false], ['upgraded', true]];
    }

    #[DataProvider('indexModes')]
    public function test_postal_invoice_uses_the_original_first_matching_row_and_filter_scope(string $label, bool $upgraded): void
    {
        if ($upgraded) {
            $this->upgradeInvoiceIndex();
        }
        foreach (range(1, 20) as $id) {
            $this->hostRow($id);
            $this->pdf($id, $id, 3);
            DB::table('invoice_items')->insert([
                ['id' => $id * 10 + 1, 'uid' => 8, 'type' => 'contract', 'rel_id' => $id, 'invoice_id' => 9000 + $id, 'delete_time' => 9],
                ['id' => $id * 10 + 2, 'uid' => 7, 'type' => 'contract', 'rel_id' => $id, 'invoice_id' => 1000 + $id, 'delete_time' => 0],
                ['id' => $id * 10 + 3, 'uid' => 7, 'type' => 'host', 'rel_id' => $id, 'invoice_id' => 1, 'delete_time' => 0],
                ['id' => $id * 10 + 4, 'uid' => 7, 'type' => 'contract', 'rel_id' => $id, 'invoice_id' => 5000 + $id, 'delete_time' => 0],
            ]);
        }
        DB::select('ANALYZE TABLE shd_invoice_items, shd_contract_pdf');
        [$actual] = $this->read('contractList', ['limit' => 100]);
        [$expected] = $this->old('contractList');
        $this->assertSame($expected, $actual, $label);
    }

    public function test_non_postal_statuses_missing_relations_labels_and_base_contracts_keep_their_shapes(): void
    {
        foreach (range(1, 6) as $id) {
            $this->hostRow($id);
            $this->pdf($id, $id, $id - 1);
        }
        DB::table('host')->where('id', 1)->delete();
        DB::table('orders')->where('id', 2)->delete();
        DB::table('contract_pdf')->where('id', 3)->update(['contract_id' => 999]);
        DB::table('contract_pdf')->where('id', 6)->update(['uid' => 8]);
        $this->pdf(7, 0, 2, 7, 2);
        $this->pdf(8, 0, 1, 8, 2);
        [$actual] = $this->read('contractList', ['limit' => 100, 'uid' => 8]);
        [$expected] = $this->old('contractList');
        $this->assertSame($expected, $actual);
        $rows = array_column($actual['data']['lists'], null, 'id');
        $this->assertNull($rows[4]['invoice_id']);
        foreach ([1, 2, 3, 5, 7] as $id) {
            $this->assertArrayNotHasKey('invoice_id', $rows[$id]);
        }
        $this->assertSame('', $rows[1]['domainstatus_zh']);
        $this->assertSame('', $rows[2]['create_time']);
        $this->assertSame([2], array_column($actual['data']['bases'], 'id'));
    }

    public function test_host_filter_retains_signed_status_scope_and_the_page_local_count_subtraction(): void
    {
        foreach (range(1, 6) as $id) {
            $this->hostRow($id);
        }
        $this->pdf(11, 1, 0);
        $this->pdf(12, 1, 1, 8);
        $this->pdf(13, 3, 0);
        $this->pdf(14, 3, 4);
        DB::table('host')->where('id', 5)->update(['domainstatus' => 'Pending']);
        DB::table('host')->where('id', 6)->update(['uid' => 8]);
        foreach ([1, 2, 20] as $page) {
            [$actual, $queries] = $this->read('host', ['order' => 'a.id', 'sort' => 'asc', 'limit' => 2, 'page' => $page, 'uid' => 8]);
            [$expected] = $this->old('host');
            $this->assertSame($expected, $actual);
            $this->assertSame($page === 20 ? [] : ($page === 1 ? [2] : [4]), array_column($actual['data']['hosts'], 'id'));
            $this->assertSame($page === 20 ? 4 : 3, $actual['data']['count']);
            $this->assertCount($page === 20 ? 0 : 1, $this->relatedReads($queries, 'host'));
        }
    }

    public function test_page_local_invoice_reads_empty_pages_and_status_filter_are_preserved(): void
    {
        foreach (range(1, 20) as $id) {
            $this->hostRow($id);
            $this->pdf($id, $id, $id % 2 ? 3 : 2);
        }
        foreach ([['limit' => 2, 'page' => 2, 'sort' => 'asc'], ['status' => 2], ['page' => 99]] as $input) {
            [$actual, $queries] = $this->read('contractList', $input);
            [$expected] = $this->old('contractList');
            $this->assertSame($expected, $actual);
            $this->assertCount(isset($input['status']) || isset($input['page']) && $input['page'] === 99 ? 0 : 1,
                $this->relatedReads($queries, 'contractList'));
        }
    }

    public function test_authentication_and_input_identity_cannot_switch_contract_owners(): void
    {
        $this->hostRow(1);
        $this->pdf(1, 1, 3);
        $this->getJson('/contract/contract?uid=7')->assertJsonPath('status', 405);
        [$owned] = $this->read('contractList', ['uid' => 8]);
        $this->assertSame([1], array_column($owned['data']['lists'], 'id'));
        $this->getJson('/contract/contract?uid=7', ['Authorization' => 'Bearer '.createJwt(['id' => 8, 'username' => 'Other owner'])])
            ->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.lists', []);
    }

    private function read(string $method, array $input = [], bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            $response = $this->getJson('/contract/'.($method === 'host' ? 'host' : 'contract').'?'.http_build_query($input),
                ['Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Owner'])])->assertOk()->assertJsonPath('status', 200);
            return [$response->json(), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function old(string $method): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return [(new ContractListsBeforeBatch(new Request(request())))->$method()->getData(true), DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
        }
    }

    private function relatedReads(array $queries, string $method): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool => $method === 'host'
            ? str_contains($query['query'], '`host_id`') && str_contains($query['query'], 'from `shd_contract_pdf`') && !str_contains($query['query'], '`uid`')
            : str_contains($query['query'], 'join `shd_invoice_items`')));
    }

    private function hostRow(int $id): void
    {
        DB::table('orders')->insert(['id' => $id, 'uid' => 7, 'invoiceid' => 1000 + $id, 'create_time' => 1700000000 + $id]);
        DB::table('invoices')->insert(['id' => 1000 + $id, 'uid' => 7, 'status' => 'Paid']);
        DB::table('host')->insert(['id' => $id, 'uid' => 7, 'productid' => 11, 'orderid' => $id, 'domain' => 'node-'.$id,
            'domainstatus' => 'Active', 'amount' => '12.35', 'nextduedate' => 1800000000 + $id]);
    }

    private function pdf(int $id, int $host, int $status, int $uid = 7, int $template = 1): void
    {
        DB::table('contract_pdf')->insert(['id' => $id, 'host_id' => $host, 'status' => $status, 'uid' => $uid,
            'contract_id' => $template, 'pdf_num' => 70000 + $id]);
    }

    private function upgradeInvoiceIndex(): void
    {
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoice_item_subject_lookup (rel_id,type,invoice_id)');
    }
}
