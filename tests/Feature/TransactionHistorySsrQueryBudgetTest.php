<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Fixtures\AccountHistoryBeforeBatch;
use Tests\Support\ProductEditDatabase;
use Tests\Support\RenderedViewData;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TransactionHistorySsrQueryBudgetTest extends TestCase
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
        ]);
        DB::statement('ALTER TABLE shd_accounts ADD KEY invoiceid (invoice_id), ADD KEY userid (uid), ADD KEY date (create_time), ADD KEY transid (trans_id(32))');
        foreach ([
            'cookie_clientarea_nmae' => 'transaction-ssr-fixture', 'order_page_style' => 'area', 'language' => 'chinese',
            'clientarea_default_themes' => 'QRuser', 'domain' => 'http://localhost', 'company_name' => 'History cloud',
            'second_verify_action_home' => '', 'second_verify_action_home_type' => '', 'clients_profoptional' => '',
            'company_email' => '', 'company_profile' => '', 'main_address' => '', 'main_phone' => '', 'company_qq' => '',
            'beta_version' => 'fixture',
        ] as $key => $value) {
            DB::table('configuration')->insert(['setting' => $key, 'value' => $value]);
        }
        DB::table('clients')->insert(['id' => 7, 'username' => 'History owner', 'currency' => 1, 'status' => 1, 'credit' => '31.25']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'bank', 'title' => 'Bank', 'module' => 'gateways', 'status' => 1]);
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

    public static function tabs(): iterable
    {
        yield 'transactions' => ['accounts_record', 'accountsRecord'];
        yield 'balance payments' => ['credit_record', 'creditRecord'];
        yield 'recharges' => ['recharge_record', 'rechargeRecord'];
    }

    #[DataProvider('tabs')]
    public function test_the_actual_transaction_page_renders_unchanged_amounts_and_has_fixed_queries(string $action, string $method): void
    {
        $counts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedRows($action, $size);
            app(SiteDataCache::class)->clear();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->measuring = true;
            try {
                $response = $this->get('/transaction?action='.$action.'&limit=100', [
                    'Authorization' => 'Bearer '.createJwt(['id' => 7, 'username' => 'History owner']),
                ])->assertOk();
                $queries = DB::getQueryLog();
            } finally {
                $this->measuring = false;
                DB::disableQueryLog();
            }
            $counts[] = count($queries);
            $data = RenderedViewData::first();
            $this->assertCount($size, $data['Transaction']);
            $this->assertSame($size, $data['Total']);
            $legacy = (new AccountHistoryBeforeBatch(new \think\Request(request())))->$method();
            $this->assertSame(json_encode($legacy['data']['accounts'], JSON_THROW_ON_ERROR),
                json_encode($data['Transaction'], JSON_THROW_ON_ERROR));
            $this->assertSame($legacy['data']['currency'], $data['Currency']);
            $this->assertSame($legacy['data']['total'], $data['Total']);

            $document = new \DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8" ?>'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($document);
            $rows = '//table[contains(concat(" ", normalize-space(@class), " "), " tablelist ")]/tbody/tr';
            $this->assertCount($size, $xpath->query($rows));
            $column = $action === 'credit_record' ? 2 : 3;
            $this->assertCount($size, $xpath->query($rows.'/td['.$column.'][text()="¥13.55"]'));
            $this->assertCount(1, $xpath->query('//*[@id="page-topbar"]'));
            $this->assertSame('31.25', DB::table('clients')->where('id', 7)->value('credit'));
            Queue::assertNothingPushed();
        }
        $this->assertSame([14, 14, 14], $counts);
    }

    private function seedRows(string $action, int $size): void
    {
        foreach (['accounts', 'credit', 'invoices'] as $table) {
            DB::table($table)->delete();
        }
        foreach (range(1, $size) as $id) {
            DB::table('invoices')->insert(['id' => 1000 + $id, 'uid' => 7, 'type' => $action === 'recharge_record' ? 'recharge' : 'product']);
            if ($action === 'credit_record') {
                DB::table('credit')->insert(['id' => $id, 'uid' => 7, 'relid' => 1000 + $id, 'amount' => '13.55',
                    'description' => 'Credit Applied to Invoice #'.(1000 + $id), 'create_time' => 1700000000 + $id]);
                if ($id % 2 === 0) {
                    DB::table('credit')->insert(['id' => 10000 + $id, 'uid' => 7, 'relid' => 1000 + $id, 'amount' => '-1.25',
                        'description' => 'Credit Removed from Invoice #'.(1000 + $id)]);
                }
            } else {
                DB::table('accounts')->insert(['id' => $id, 'uid' => 7, 'invoice_id' => 1000 + $id, 'amount_in' => '13.55',
                    'pay_time' => 1700000000 + $id, 'gateway' => 'bank', 'description' => 'History '.$id]);
                if ($id % 2 === 0) {
                    DB::table('accounts')->insert(['id' => 10000 + $id, 'uid' => 0, 'invoice_id' => 1000 + $id,
                        'refund' => $id, 'amount_out' => '1.25']);
                }
            }
        }
    }
}
