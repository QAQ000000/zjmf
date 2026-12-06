<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Support\SiteDataCache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CycleConversionHttpQueryBudgetTest extends TestCase
{
    use ProductEditDatabase;

    private bool $previewing = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ZJMF_TEST_MYSQL') !== '1') {
            $this->markTestSkipped('Run scripts/test-mysql57.sh with isolated MySQL 5.7.');
        }
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'host', 'host_config_options',
            'products', 'pricing', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub', 'invoices', 'invoice_items', 'renew_cycle',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'cycle-query-fixture']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'status' => 1, 'username' => 'Cycle fixture']);
        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 7, 'username' => 'Cycle fixture']));
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->previewing) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql);
            }
        });
        $this->withoutExceptionHandling();
    }

    public function test_authenticated_preview_has_fixed_queries_for_one_twenty_and_one_hundred_options(): void
    {
        $counts = $warmCounts = [];
        foreach ([1, 20, 100] as $size) {
            $this->seedHost($size);
            [$response, $queries] = $this->preview(true);
            $counts[] = count($queries);
            $cost = 16 + $size * 1.25;
            $response->assertOk()->assertExactJson([
                'status' => 406,
                'data' => [
                    'hostname_desc' => 'Cycle fixture - 192.0.2.50',
                    'expire_date' => 1800000000,
                    'domainstatus' => 'Active',
                    'cycle_desc_data' => [
                        ['name' => 'monthly', 'desc' => config('coupon_cycle.monthly')],
                        ['name' => 'quarterly', 'desc' => config('coupon_cycle.quarterly')],
                    ],
                    'cost' => $cost,
                    'cost_desc' => '¥'.$cost.'元',
                ],
            ]);
            foreach (['host_config_options', 'product_config_options'] as $table) {
                $this->assertCount(1, array_filter($queries, static fn (array $query) =>
                    str_contains($query['query'], 'from `shd_'.$table.'`')));
            }
            [$warm, $warmQueries] = $this->preview(false);
            $warmCounts[] = count($warmQueries);
            $this->assertSame($response->json(), $warm->json());
            foreach (['invoices', 'invoice_items', 'renew_cycle'] as $table) {
                $this->assertDatabaseEmpty($table);
            }
            $this->assertDatabaseHas('host', ['id' => 50, 'billingcycle' => 'hour', 'amount' => '3.25']);
        }
        $this->assertSame([13, 13, 13], $counts);
        $this->assertSame([11, 11, 11], $warmCounts);
        fwrite(STDERR, "cycle conversion HTTP preview: cold=$counts[0] warm=$warmCounts[0]\n");
    }

    public static function currentCycles(): iterable
    {
        foreach (['ontrial', 'hour', 'day'] as $cycle) {
            foreach (['Active', 'Suspended'] as $status) {
                yield "$cycle $status" => [$cycle, $status];
            }
        }
    }

    #[DataProvider('currentCycles')]
    public function test_preview_preserves_trial_hour_day_cost_rules_and_available_host_statuses(string $cycle, string $status): void
    {
        $this->seedHost(2);
        DB::table('host')->where('id', 50)->update(['billingcycle' => $cycle, 'domainstatus' => $status]);
        [$response] = $this->preview();
        $cost = $cycle === 'ontrial' ? 15.25 : 18.5;
        $response->assertOk()->assertJsonPath('status', 406)->assertJsonPath('data.domainstatus', $status)
            ->assertJsonPath('data.cost', $cost)->assertJsonPath('data.cost_desc', '¥'.$cost.'元');
    }

    public static function previousInvoiceStatuses(): array
    {
        return [['Unpaid'], ['Paid']];
    }

    #[DataProvider('previousInvoiceStatuses')]
    public function test_settlement_requotes_current_prices_and_replaces_the_prior_pending_change(string $status): void
    {
        $this->seedHost(2);
        $this->seedPreviousChange($status);
        [$preview] = $this->preview();
        $preview->assertJsonPath('data.cost', 18.5);
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 1001)->update(['monthly' => '6.00']);

        $response = $this->postJson('/host/cycletomonyear', [
            'host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 1,
        ])->assertOk()->assertJsonPath('status', 200);
        $invoiceId = $response->json('data.invoiceid');
        $this->assertNotSame(70, $invoiceId);
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'uid' => 7, 'total' => '23.25', 'status' => 'Unpaid']);
        $line = DB::table('invoice_items')->where('invoice_id', $invoiceId)->sole();
        $this->assertSame('cycle_to_mon_year', $line->type);
        $this->assertSame('23.25', $line->amount);
        $this->assertSame(50, $line->rel_id);
        $this->assertDatabaseHas('renew_cycle', ['relid' => $line->id, 'new_cycle' => 'monthly',
            'new_recurring_amount' => '20.00', 'paid' => 'N', 'status' => 'Pending']);
        $oldInvoice = DB::table('invoices')->where('id', 70)->sole();
        $this->assertSame($status, $oldInvoice->status);
        $status === 'Paid' ? $this->assertSame(0, $oldInvoice->delete_time) : $this->assertGreaterThan(0, $oldInvoice->delete_time);
        $this->assertGreaterThan(0, DB::table('invoice_items')->where('id', 80)->value('delete_time'));
        $this->assertGreaterThan(0, DB::table('renew_cycle')->where('id', 90)->value('delete_time'));
        $this->assertDatabaseHas('host', ['id' => 50, 'billingcycle' => 'hour', 'amount' => '3.25']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_failed_settlement_restores_the_prior_change_and_does_not_leave_partial_records(): void
    {
        $this->seedHost(2);
        $this->seedPreviousChange('Unpaid');
        $before = $this->financialRows();
        $this->rejectDatabaseWrite('reject_cycle', 'INSERT', 'shd_renew_cycle', 'synthetic cycle failure');

        $this->postJson('/host/cycletomonyear', ['host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->financialRows());
        $this->assertDatabaseHas('host', ['id' => 50, 'billingcycle' => 'hour', 'amount' => '3.25']);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_client_input_cannot_claim_another_customers_host_or_bypass_status_and_cycle_checks(): void
    {
        $this->seedHost(1);
        DB::table('host')->where('id', 50)->update(['uid' => 8]);
        $this->postJson('/host/cycletomonyear', ['uid' => 8, 'host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '产品未找到');
        DB::table('host')->where('id', 50)->update(['uid' => 7, 'domainstatus' => 'Pending']);
        $this->postJson('/host/cycletomonyear', ['host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '产品状态需要为激活/暂停时才可操作');
        DB::table('host')->where('id', 50)->update(['domainstatus' => 'Active', 'billingcycle' => 'monthly']);
        $this->postJson('/host/cycletomonyear', ['host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 1])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '产品周期需要为试用，小时，天的产品才可转为包年包月');
        foreach (['invoices', 'invoice_items', 'renew_cycle'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    public function test_missing_and_zero_host_ids_return_a_business_error_and_optional_inputs_keep_their_defaults(): void
    {
        $this->seedHost(1);
        foreach ([[], ['host_id' => 0]] as $input) {
            $this->postJson('/host/cycletomonyear', $input)->assertOk()
                ->assertJsonPath('status', 406)->assertJsonPath('msg', '产品未找到');
        }
        $this->postJson('/host/cycletomonyear', ['host_id' => 50])->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('data.cost', 0);
        $this->postJson('/host/cycletomonyear', ['host_id' => 50, 'change_cycle' => 'monthly'])->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('data.cost', 17.25);
        foreach (['invoices', 'invoice_items', 'renew_cycle'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    private function preview(bool $cold = true): array
    {
        if ($cold) {
            app(SiteDataCache::class)->clear();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->previewing = true;
        try {
            $response = $this->postJson('/host/cycletomonyear', [
                'host_id' => 50, 'change_cycle' => 'monthly', 'settlement' => 0,
            ]);
            return [$response, DB::getQueryLog()];
        } finally {
            $this->previewing = false;
            DB::disableQueryLog();
        }
    }

    private function seedHost(int $size): void
    {
        foreach (['host', 'host_config_options', 'products', 'pricing', 'product_config_groups', 'product_config_links',
            'product_config_options', 'product_config_options_sub'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('products')->insert(['id' => 11, 'name' => 'Cycle fixture', 'pay_type' => '{"pay_type":"recurring","pay_hour_cycle":1}']);
        DB::table('host')->insert(['id' => 50, 'uid' => 7, 'productid' => 11, 'billingcycle' => 'hour',
            'amount' => '3.25', 'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.50', 'nextduedate' => 1800000000]);
        $prices = array_fill_keys(array_keys(config('price_type')), -1);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 11, 'currency' => 1]
            + array_replace($prices, ['monthly' => '12.75', 'quarterly' => '34.20', 'msetupfee' => '50.00']));
        DB::table('product_config_groups')->insert(['id' => 21, 'name' => 'Cycle fixture group']);
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        foreach (range(1, $size) as $id) {
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => 21, 'option_type' => 1, 'option_name' => 'Option '.$id]);
            DB::table('product_config_options_sub')->insert(['id' => 1000 + $id, 'config_id' => $id, 'option_name' => 'Child '.$id]);
            DB::table('host_config_options')->insert(['relid' => 50, 'configid' => $id, 'optionid' => 1000 + $id, 'qty' => 1]);
            DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 1000 + $id, 'currency' => 1, 'monthly' => '1.25', 'msetupfee' => '25.00']);
        }
    }

    private function seedPreviousChange(string $status): void
    {
        DB::table('invoices')->insert(['id' => 70, 'uid' => 7, 'status' => $status, 'total' => '18.50']);
        DB::table('invoice_items')->insert(['id' => 80, 'uid' => 7, 'invoice_id' => 70, 'rel_id' => 50, 'type' => 'cycle_to_mon_year', 'amount' => '18.50']);
        DB::table('renew_cycle')->insert(['id' => 90, 'uid' => 7, 'relid' => 80, 'type' => 'cycle_to_mon_year',
            'new_cycle' => 'monthly', 'new_recurring_amount' => '15.25', 'paid' => 'N', 'status' => 'Pending']);
    }

    private function financialRows(): array
    {
        return array_map(static fn (string $table) => DB::table($table)->orderBy('id')->get()->toJson(),
            ['invoices', 'invoice_items', 'renew_cycle']);
    }
}
