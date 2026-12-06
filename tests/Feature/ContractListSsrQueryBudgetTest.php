<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\ContractListsBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\Support\RenderedViewData;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ContractListSsrQueryBudgetTest extends TestCase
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
            'configuration', 'clients', 'currencies', 'system_message', 'plugin', 'certifi_person', 'certifi_company',
            'client_groups', 'customfields', 'customfieldsvalues', 'user', 'menu_active', 'menus', 'nav', 'friendly_links',
            'cart_session', 'products', 'product_first_groups', 'product_groups', 'news_type', 'invoices', 'accounts', 'credit',
            'contract', 'contract_pdf', 'host', 'orders', 'invoice_items', 'voucher_post',
        ]);
        Schema::table('contract', static fn (Blueprint $table) => $table->unsignedTinyInteger('base')->default(0));
        Schema::table('contract_pdf', static function (Blueprint $table): void {
            $table->string('express_company')->default('');
            $table->string('express_order')->default('');
            $table->unsignedTinyInteger('cancel_post')->default(0);
        });
        DB::statement('ALTER TABLE shd_contract_pdf ADD KEY uid (uid), ADD KEY host_id (host_id)');
        DB::statement('ALTER TABLE shd_invoice_items ADD KEY invoiceid (invoice_id), ADD KEY userid (uid,type,rel_id), ADD KEY invoice_item_subject_lookup (rel_id,type,invoice_id)');
        foreach ([
            'cookie_clientarea_nmae' => 'contract-ssr-fixture', 'order_page_style' => 'area', 'language' => 'chinese',
            'clientarea_default_themes' => 'QRuser', 'domain' => 'http://localhost', 'company_name' => 'Contract cloud',
            'second_verify_action_home' => '', 'second_verify_action_home_type' => '', 'clients_profoptional' => '',
            'company_email' => '', 'company_profile' => '', 'main_address' => '', 'main_phone' => '', 'company_qq' => '',
            'beta_version' => 'fixture', 'contract_open' => '1',
        ] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'Contract owner', 'currency' => 1, 'status' => 1, 'credit' => '31.25']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
        DB::table('products')->insert(['id' => 11, 'name' => 'Contract fixture product']);
        DB::table('contract')->insert(['id' => 1, 'name' => 'Contract fixture', 'product_id' => '11', 'status' => 1]);
        RenderedViewData::observe();
        Queue::fake();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public static function pages(): iterable
    {
        yield 'contract list' => ['contract', 'contractList'];
        yield 'eligible hosts' => ['contracthost', 'host'];
    }

    #[DataProvider('pages')]
    public function test_actual_contract_pages_keep_rendered_rows_and_fixed_queries(string $page, string $method): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedRows($page, $size);
            app(SiteDataCache::class)->clear();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->measuring = true;
            try {
                $response = $this->get('/'.$page.'?limit=100', [
                    'Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'Contract owner']),
                ])->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                $this->measuring = false;
                DB::disableQueryLog();
            }
            $counts[] = count($queries);
            $data = RenderedViewData::first();
            $actual = $page === 'contract' ? $data['data']['lists'] : $data['pageInfo']['hosts'];
            $this->assertCount($size, $actual);
            $legacy = (new ContractListsBeforeBatch(new \think\Request(request())))->$method();
            $expected = $legacy['data'][$page === 'contract' ? 'lists' : 'hosts'];
            $this->assertSame(json_encode($expected, JSON_THROW_ON_ERROR), json_encode($actual, JSON_THROW_ON_ERROR));
            $this->assertSame($legacy['data']['currency'], $page === 'contract' ? $data['data']['currency'] : $data['pageInfo']['currency']);
            $this->assertSame($size, $page === 'contract' ? $data['data']['total'] : $data['pageInfo']['count']);
            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $rows = '//table[contains(concat(" ", normalize-space(@class), " "), " tablelist ")]/tbody/tr';
            $this->assertCount($size, $xpath->query($rows));
            $this->assertCount($size, $xpath->query($rows.'/td['.($page === 'contract' ? 4 : 3).'][contains(text(), "¥12.35")]'));
            $this->assertCount(1, $xpath->query('//*[@id="page-topbar"]'));
            $this->assertSame('31.25', DB::table('clients')->where('id', 7)->value('credit'));
            Queue::assertNothingPushed();
        }
        $this->assertSame([19, 19, 19], $counts);
    }

    private function seedRows(string $page, int $size): void
    {
        foreach (['contract_pdf', 'invoice_items', 'host', 'orders', 'invoices'] as $table) {
            DB::table($table)->delete();
        }
        foreach (range(1, $size) as $id) {
            DB::table('orders')->insert(['id' => $id, 'uid' => 7, 'invoiceid' => 1000 + $id, 'create_time' => 1700000000 + $id]);
            DB::table('invoices')->insert(['id' => 1000 + $id, 'uid' => 7, 'status' => 'Paid']);
            DB::table('host')->insert(['id' => $id, 'uid' => 7, 'productid' => 11, 'orderid' => $id, 'domain' => 'contract-node-'.$id,
                'domainstatus' => 'Active', 'amount' => '12.35', 'nextduedate' => 1800000000 + $id]);
            if ($page === 'contract') {
                DB::table('contract_pdf')->insert(['id' => $id, 'uid' => 7, 'contract_id' => 1, 'host_id' => $id, 'status' => 3, 'pdf_num' => 70000 + $id]);
                DB::table('invoice_items')->insert(['id' => $id, 'uid' => 7, 'type' => 'contract', 'rel_id' => $id, 'invoice_id' => 1000 + $id]);
            }
        }
    }
}
