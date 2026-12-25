<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Catalog\PublicPrices;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductCatalogue;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Support\SiteDataCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PublicCatalogPricesTest extends TestCase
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
        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertStringStartsWith('5.7.', DB::selectOne('SELECT VERSION() AS version')->version);
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_first_groups', 'product_groups',
            'pricing', 'product_config_groups', 'product_config_links', 'product_config_options',
            'product_config_options_sub', 'client_groups', 'user_products', 'user_product_bates',
        ]);
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'public-catalog-price-test'],
            ['setting' => 'order_page_style', 'value' => '1'],
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '&amp;元'],
            ['id' => 2, 'default' => 0, 'code' => 'USD', 'prefix' => '$', 'suffix' => 'USD'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Private USD client', 'currency' => 2, 'groupid' => 4]);
        DB::table('client_groups')->insert(['id' => 4, 'group_name' => 'Private discount']);
        DB::table('user_product_bates')->insert(['user' => 4, 'products' => 5, 'type' => 1, 'bates' => '10.00']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Public catalogue']);
        DB::table('product_groups')->insert(['id' => 1, 'gid' => 1, 'name' => 'Plans', 'order_frm_tpl' => 'default']);
        $this->bindRequest();
        Http::preventStrayRequests();
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request', 'downstreamRequest', 'batch', 'batchPost');
        DB::connection()->beforeExecuting(function (string $sql): void {
            if ($this->measuring) {
                $this->assertMatchesRegularExpression('/^\s*select\b/i', $sql, 'Public price rendering must be read only.');
            }
        });
    }

    public function test_default_offer_matches_real_guest_catalogue_with_fractional_configuration_and_setup_prices(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'msetupfee' => '0.13']);
        $this->configuration(1);

        [$actual] = $this->read($this->products());
        $offer = $actual['products'][1]['default_offer'];
        $guest = $this->guestCatalogue()[1];
        $this->assertSame(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '&元'], $actual['currency']);
        $this->assertSame('monthly', $offer['cycle']);
        $this->assertSame($guest['billingcycle'], $offer['cycle']);
        $this->assertSame(config('billing_cycle.monthly'), $offer['cycle_label']);
        $this->assertSame($guest['product_price'], $offer['price']);
        $this->assertSame('12.20', $offer['price']);
        $this->assertSame('0.60', $offer['setup_fee']);
        $this->assertSame('11.60', $offer['recurring_price']);
        $this->assertNull($actual['products'][1]['trial']);

        $labels = array_column($actual['products'][1]['configuration'], null, 'option_id');
        $this->assertSame('Operating system', $labels[11]['option_name']);
        $this->assertSame('Ubuntu & Debian', $labels[11]['value']);
        $this->assertSame('Ubuntu & Debian', $labels[11]['label']);
        foreach ([12 => 'Memory', 13 => 'Bandwidth'] as $id => $name) {
            $this->assertSame($name, $labels[$id]['option_name']);
            $this->assertSame('3', $labels[$id]['value']);
            $this->assertSame(3, $labels[$id]['quantity']);
            $this->assertSame('GiB', $labels[$id]['unit']);
        }
        $this->assertArrayNotHasKey(14, $labels, 'Hidden configuration must not become public metadata.');
        Http::assertNothingSent();
    }

    public function test_only_os_and_region_labels_hide_internal_codes_without_changing_values_or_prices(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'msetupfee' => '0.13']);
        $this->configuration(1);
        foreach ([[5, 'CentOS^CentOS 7', 'CentOS 7'], [12, 'JP^东京^二区', '东京 二区'],
            [12, 'HK^香港', '香港'], [1, '2^8', '2^8'], [5, 'Ubuntu', 'Ubuntu']] as [$type, $raw, $display]) {
            DB::table('product_config_options')->where('id', 11)->update(['option_type' => $type]);
            DB::table('product_config_options_sub')->where('id', 111)->update(['option_name' => 'id|'.$raw]);
            [$actual] = $this->read($this->products());
            $product = $actual['products'][1];
            $label = array_column($product['configuration'], null, 'option_id')[11];
            $this->assertSame($raw, $label['value']);
            $this->assertSame($display, $label['label']);
            $this->assertSame('12.20', $product['default_offer']['price']);
        }
    }

    public function test_all_available_cycles_are_separate_and_trials_do_not_replace_a_formal_default_offer(): void
    {
        $this->product(1, ['pay_type' => json_encode([
            'pay_type' => 'recurring', 'pay_hour_cycle' => 2, 'pay_day_cycle' => 1,
            'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 3, 'pay_ontrial_cycle_type' => 'hour',
            'pay_ontrial_condition' => ['realname', 'email', 'phone', 'wechat'],
        ])]);
        $this->price(1, [
            'hour' => '0.17', 'hsetupfee' => '0.03', 'day' => '1.17', 'dsetupfee' => '0.13',
            'monthly' => '10.17', 'msetupfee' => '0.13', 'annually' => '99.17', 'asetupfee' => '1.13',
            'ontrial' => '2.37', 'ontrialfee' => '0.23',
        ]);
        [$actual] = $this->read($this->products());
        $product = $actual['products'][1];
        $this->assertSame(['hour', 'day', 'monthly', 'annually'], array_column($product['offers'], 'cycle'));
        $this->assertSame('hour', $product['default_offer']['cycle']);
        $offers = array_column($product['offers'], null, 'cycle');
        $this->assertSame('0.20', $offers['hour']['price']);
        $this->assertSame('1.30', $offers['day']['price']);
        $this->assertSame('10.30', $offers['monthly']['price']);
        $this->assertSame('100.30', $offers['annually']['price']);
        $this->assertSame('ontrial', $product['trial']['cycle']);
        $this->assertSame('2.60', $product['trial']['price']);
        $this->assertSame('0.23', $product['trial']['setup_fee']);
        $this->assertSame('2.37', $product['trial']['recurring_price']);
        $this->assertSame(3, $product['trial']['duration']);
        $this->assertSame('hour', $product['trial']['unit']);
        $this->assertSame(['realname', 'email', 'phone', 'wechat'], $product['trial']['conditions']);
        Http::assertNothingSent();
    }

    public function test_missing_or_negative_prices_are_unavailable_and_free_onetime_and_trial_only_products_are_explicit(): void
    {
        foreach (range(1, 7) as $id) {
            $this->product($id);
        }
        $this->price(2, ['monthly' => '-1.00']);
        DB::table('products')->where('id', 3)->update(['pay_type' => '{"pay_type":"free"}']);
        DB::table('products')->where('id', 4)->update(['pay_type' => '{"pay_type":"onetime"}']);
        $this->price(4, ['onetime' => '20.11', 'osetupfee' => '0.09', 'monthly' => '0.01']);
        DB::table('products')->where('id', 5)->update(['pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1,"pay_ontrial_cycle":2}']);
        $this->price(5, ['ontrial' => '1.07', 'ontrialfee' => '0.03']);
        DB::table('products')->where('id', 6)->update(['pay_type' => '{broken']);
        $this->price(6, ['monthly' => '1.00']);
        DB::table('products')->where('id', 7)->update(['pay_type' => '{"pay_type":"recurring","pay_ontrial_status":1}']);
        $this->price(7, ['monthly' => '1.07', 'ontrial' => '-1.00']);

        [$actual] = $this->read($this->products());
        foreach ([1, 2, 6] as $id) {
            $this->assertSame([], $actual['products'][$id]['offers']);
            $this->assertNull($actual['products'][$id]['default_offer']);
            $this->assertNull($actual['products'][$id]['trial']);
        }
        $this->assertSame(['free'], array_column($actual['products'][3]['offers'], 'cycle'));
        $this->assertSame('0.00', $actual['products'][3]['default_offer']['price']);
        $this->assertSame('0.00', $actual['products'][3]['default_offer']['setup_fee']);
        $this->assertSame(['onetime'], array_column($actual['products'][4]['offers'], 'cycle'));
        $this->assertSame('20.20', $actual['products'][4]['default_offer']['price']);
        $this->assertSame([], $actual['products'][5]['offers']);
        $this->assertNull($actual['products'][5]['default_offer']);
        $this->assertSame('1.10', $actual['products'][5]['trial']['price']);
        $this->assertSame(2, $actual['products'][5]['trial']['duration']);
        $this->assertSame('day', $actual['products'][5]['trial']['unit']);
        $this->assertNull($actual['products'][7]['trial']);
        Http::assertNothingSent();
    }

    public function test_public_prices_ignore_login_currency_discounts_and_request_linkage_selection_without_mutating_the_request(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'msetupfee' => '0.13']);
        $this->price(1, ['monthly' => '999.17', 'msetupfee' => '99.13'], currency: 2);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 1]);
        $this->linkage();
        $products = $this->products();
        [$baseline] = $this->read($products);
        $this->assertSame('10.78', $baseline['products'][1]['default_offer']['price']);

        foreach ([['sub_id' => 112], ['sub_id' => '112suffix'], ['sub_id' => '1 OR 1=1'], ['sub_id' => [112]]] as $selection) {
            $request = $this->bindRequest($selection + ['uid' => 999, 'currencyid' => 2], uid: 7);
            $input = $request->all();
            [$actual, $queries] = $this->read($products, newRequest: false);
            $this->assertSame($baseline, $actual);
            $this->assertSame($input, $request->all());
            $this->assertSame(7, $request->attributes->get('uid'));
            $this->assertCount(0, $this->reads($queries, 'clients'));
            $this->assertCount(0, $this->reads($queries, 'user_product_bates'));
        }
        Http::assertNothingSent();
    }

    public function test_legacy_empty_scalar_trial_conditions_are_unconditional_and_other_scalars_remain_unavailable(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'ontrial' => '1.07', 'ontrialfee' => '0.03']);
        $products = $this->products();
        foreach ([null, '', false, 0, '0', [], ['email', ['phone'], 0, false, 'invalid', 'realname']] as $conditions) {
            $products[0]['pay_type'] = json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 1,
                'pay_ontrial_cycle' => 2, 'pay_ontrial_condition' => $conditions]);
            [$actual] = $this->read($products);
            $this->assertSame('1.10', $actual['products'][1]['trial']['price']);
            $this->assertSame(is_array($conditions) && $conditions !== [] ? ['email', 'realname'] : [],
                $actual['products'][1]['trial']['conditions']);
        }
        foreach (['phone', 1, true] as $conditions) {
            $products[0]['pay_type'] = json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 1,
                'pay_ontrial_cycle' => 2, 'pay_ontrial_condition' => $conditions]);
            [$actual] = $this->read($products);
            $this->assertNull($actual['products'][1]['trial']);
            $this->assertSame('10.17', $actual['products'][1]['default_offer']['price']);
        }
    }

    public function test_required_default_configuration_without_valid_cycle_prices_cannot_be_advertised_as_free(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'annually' => '99.17']);
        $this->configuration(1);
        DB::table('pricing')->where('type', 'configoptions')->update(['annually' => '0.23', 'asetupfee' => '0.07']);
        $products = $this->products();
        [$before] = $this->read($products);
        $this->assertSame(['monthly', 'annually'], array_column($before['products'][1]['offers'], 'cycle'));

        DB::table('pricing')->where('type', 'configoptions')->where('relid', 111)->update(['monthly' => '-1.00']);
        [$negative] = $this->read($products);
        $this->assertSame(['annually'], array_column($negative['products'][1]['offers'], 'cycle'));
        $this->assertSame('annually', $negative['products'][1]['default_offer']['cycle']);

        DB::table('pricing')->where('type', 'configoptions')->whereIn('relid', [111, 112])->delete();
        [$missing] = $this->read($products);
        $this->assertSame([], $missing['products'][1]['offers']);
        $this->assertNull($missing['products'][1]['default_offer']);

        $products[0]['pay_type'] = '{"pay_type":"free"}';
        [$free] = $this->read($products);
        $this->assertSame('free', $free['products'][1]['default_offer']['cycle']);
        $this->assertSame('0.00', $free['products'][1]['default_offer']['price']);
        Http::assertNothingSent();
    }

    public function test_cart_preserves_request_selection_by_default_and_supports_an_explicit_fixed_public_default(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17']);
        $this->linkage();
        $request = $this->bindRequest(['sub_id' => 112]);
        $products = $this->products();
        $cart = new Cart();
        $this->measuring = true;
        try {
            $legacy = $cart->cataloguePricing($products, 1, 0);
            $explicitLegacy = $cart->cataloguePricing($products, 1, 0, null);
            $public = $cart->cataloguePricing($products, 1, 0, []);
        } finally {
            $this->measuring = false;
        }
        $this->assertSame($legacy, $explicitLegacy);
        $this->assertSame(['112'], array_column($legacy['linkages'][11], 'checkSubId'));
        $this->assertSame(['111'], array_column($public['linkages'][11], 'checkSubId'));
        $this->assertSame(112, $request->input('sub_id'));
        Http::assertNothingSent();
    }

    public function test_each_charged_stage_requires_a_nonnegative_price_even_when_it_is_not_the_default_subitem(): void
    {
        $this->product(1);
        $this->price(1, ['monthly' => '10.17', 'annually' => '99.17']);
        $this->configuration(1);
        DB::table('pricing')->where('type', 'configoptions')->update(['annually' => '0.23', 'asetupfee' => '0.07']);
        $products = $this->products();
        [$baseline] = $this->read($products);
        $this->assertSame(['monthly', 'annually'], array_column($baseline['products'][1]['offers'], 'cycle'));
        // The stage default is subitem 131 (quantity 3), while subitem 132 bills units 1 and 2.
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 132)->update(['monthly' => '-1.00']);
        [$negative] = $this->read($products);
        $this->assertSame(['annually'], array_column($negative['products'][1]['offers'], 'cycle'));
        DB::table('pricing')->where('type', 'configoptions')->where('relid', 132)->delete();
        [$missing] = $this->read($products);
        $this->assertSame([], $missing['products'][1]['offers']);
        $this->assertNull($missing['products'][1]['default_offer']);
    }

    public function test_free_configuration_labels_use_real_subitem_defaults_without_any_pricing_rows(): void
    {
        $this->product(1, ['pay_type' => '{"pay_type":"free"}']);
        $this->configuration(1);
        DB::table('pricing')->delete();
        [$actual, $queries] = $this->read($this->products());
        $product = $actual['products'][1];
        $this->assertSame('0.00', $product['default_offer']['price']);
        $this->assertSame('0.00', $product['default_offer']['setup_fee']);
        $labels = array_column($product['configuration'], null, 'option_id');
        $this->assertSame('Ubuntu & Debian', $labels[11]['label']);
        $this->assertSame('3GiB', $labels[12]['label']);
        $this->assertSame(3, $labels[13]['quantity']);
        $this->assertArrayNotHasKey(14, $labels);
        $this->assertCount(2, $this->reads($queries, 'product_config_options_sub')); // Existing price join plus one metadata batch.
        DB::table('product_config_options_sub')->where('config_id', 11)->delete();
        [$missing] = $this->read($this->products());
        $this->assertArrayNotHasKey(11, array_column($missing['products'][1]['configuration'], null, 'option_id'));
    }

    public function test_negative_final_totals_are_not_public_offers_but_legacy_negative_setup_can_offset_a_positive_total(): void
    {
        $this->product(1, ['pay_type' => json_encode(['pay_type' => 'recurring', 'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 2])]);
        $this->price(1, ['monthly' => '1.07', 'msetupfee' => '-2.00', 'annually' => '10.17', 'asetupfee' => '-0.13',
            'ontrial' => '0.03', 'ontrialfee' => '-0.11']);
        [$actual] = $this->read($this->products());
        $product = $actual['products'][1];
        $this->assertSame(['annually'], array_column($product['offers'], 'cycle'));
        $this->assertSame('annually', $product['default_offer']['cycle']);
        $this->assertSame('10.04', $product['default_offer']['price']);
        $this->assertSame('-0.13', $product['default_offer']['setup_fee']);
        $this->assertSame('10.17', $product['default_offer']['recurring_price']);
        $this->assertNull($product['trial']);
        DB::table('pricing')->where('type', 'product')->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        [$zero] = $this->read($this->products());
        $this->assertSame('monthly', $zero['products'][1]['default_offer']['cycle']);
        $this->assertSame('0.00', $zero['products'][1]['default_offer']['price']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_percentage_and_resource_prices_apply_guest_multipliers_to_total_and_setup_once(): void
    {
        eval('function resourceUserGradePercent(int|string $uid, int $pid): int { $GLOBALS["public_catalog_resource_calls"][] = [$uid, $pid]; return 80; }');
        $GLOBALS['public_catalog_resource_calls'] = [];
        foreach ([1 => 'zjmf_api', 2 => 'resource'] as $id => $apiType) {
            $this->product($id, ['api_type' => $apiType, 'upstream_version' => 1,
                'upstream_price_type' => 'percent', 'upstream_price_value' => '123.47']);
            $this->price($id, ['monthly' => '10.17', 'msetupfee' => '0.13']);
        }
        [$actual] = $this->read($this->products());
        $percent = $actual['products'][1]['default_offer'];
        $this->assertSame('12.71', $percent['price']);
        $this->assertSame('0.16', $percent['setup_fee']);
        $this->assertSame('12.55', $percent['recurring_price']);
        $resource = $actual['products'][2]['default_offer'];
        $this->assertSame('8.24', $resource['price']);
        $this->assertSame('0.11', $resource['setup_fee']);
        $this->assertSame('8.13', $resource['recurring_price']);
        $this->assertNotEmpty($GLOBALS['public_catalog_resource_calls']);
        foreach ($GLOBALS['public_catalog_resource_calls'] as [$uid, $pid]) {
            $this->assertSame(0, $uid);
            $this->assertSame(2, $pid);
        }
        $guest = $this->guestCatalogue();
        foreach ([1, 2] as $id) {
            $this->assertSame($guest[$id]['product_price'], $actual['products'][$id]['default_offer']['price']);
        }
        Http::assertNothingSent();
    }

    public function test_configuration_reads_stay_fixed_for_one_and_twenty_products_without_writes_or_network_calls(): void
    {
        foreach (range(1, 20) as $id) {
            $this->product($id);
            $this->price($id, ['monthly' => '10.17', 'msetupfee' => '0.13']);
            $this->configuration($id);
        }
        $counts = [];
        $products = $this->products();
        foreach ([1, 20] as $size) {
            [$actual, $queries] = $this->read(array_slice($products, 0, $size));
            $this->assertCount($size, $actual['products']);
            foreach ($actual['products'] as $row) {
                $this->assertSame('12.20', $row['default_offer']['price']);
            }
            $counts[] = count($queries);
            fwrite(STDERR, 'Public catalogue n='.$size.' SELECT '.count($queries)."\n");
            foreach (['pricing', 'product_config_options', 'product_config_options_sub'] as $table) {
                $this->assertLessThanOrEqual(2, count($this->reads($queries, $table)), $table);
            }
            $this->assertCount(0, $this->reads($queries, 'clients'));
            $this->assertCount(0, $this->reads($queries, 'user_product_bates'));
        }
        $this->assertGreaterThan(0, $counts[0]);
        $this->assertSame($counts[0], $counts[1], 'Public configuration queries must not grow with product count.');
        Http::assertNothingSent();
    }

    private function product(int $id, array $overrides = []): void
    {
        DB::table('products')->insert(array_replace([
            'id' => $id, 'gid' => 1, 'type' => 'server', 'name' => 'Public plan '.$id, 'order' => $id,
            'api_type' => 'normal', 'pay_type' => '{"pay_type":"recurring"}',
        ], $overrides));
    }

    private function price(int $id, array $values, string $type = 'product', int $currency = 1): void
    {
        $defaults = [];
        foreach (config('price_type') as [$amount, $fee]) {
            $defaults[$amount] = '-1.00';
            $defaults[$fee] = '0.00';
        }
        DB::table('pricing')->insert(['type' => $type, 'relid' => $id, 'currency' => $currency] + $values + $defaults);
    }

    private function configuration(int $group): void
    {
        DB::table('product_config_groups')->insert(['id' => $group]);
        DB::table('product_config_links')->insert(['pid' => $group, 'gid' => $group]);
        foreach ([1 => [1, 'os|Operating system', ''], 2 => [4, 'ram|Memory', 'GiB'],
            3 => [19, 'bandwidth|Bandwidth', 'GiB'], 4 => [1, 'private|Private option', '']] as $offset => [$type, $name, $unit]) {
            $id = $group * 10 + $offset;
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => $group, 'option_type' => $type,
                'option_name' => $name, 'unit' => $unit, 'hidden' => $offset === 4 ? 1 : 0]);
            foreach ([1, 2] as $tier) {
                $sub = $id * 10 + $tier;
                DB::table('product_config_options_sub')->insert(['id' => $sub, 'config_id' => $id,
                    'option_name' => $tier === 1 ? 'ubuntu|Ubuntu &amp; Debian' : 'other|Other choice',
                    'qty_minimum' => $offset === 1 ? 0 : ($tier === 1 ? 3 : 0),
                    'qty_maximum' => $tier === 1 ? 5 : 2, 'sort_order' => $tier]);
                $values = match ($offset) {
                    1 => ['monthly' => $tier === 1 ? '0.37' : '0.03', 'msetupfee' => '0.11'],
                    2 => ['monthly' => '0.29', 'msetupfee' => '0.17'],
                    3 => ['monthly' => $tier === 1 ? '0.05' : '0.07', 'msetupfee' => $tier === 1 ? '0.19' : '0.11'],
                    default => ['monthly' => '999.99', 'msetupfee' => '99.99'],
                };
                $this->price($sub, $values, 'configoptions');
            }
        }
    }

    private function linkage(): void
    {
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 1, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 11, 'gid' => 1, 'option_type' => 20,
            'option_name' => 'zone|Region', 'linkage_level' => '0', 'linkage_pid' => 0]);
        foreach ([111 => ['CN|China', '0.37', '0.11'], 112 => ['US|United States', '9.37', '1.11']] as $id => [$name, $price, $setup]) {
            DB::table('product_config_options_sub')->insert(['id' => $id, 'config_id' => 11,
                'option_name' => $name, 'sort_order' => $id - 110, 'linkage_level' => '0-'.$id]);
            $this->price($id, ['monthly' => $price, 'msetupfee' => $setup], 'configoptions');
        }
    }

    private function products(): array
    {
        return DB::table('products')->orderBy('id')->get()->map(static fn ($row) => (array) $row)->all();
    }

    private function bindRequest(array $input = [], int $uid = 0): LegacyRequest
    {
        $request = LegacyRequest::create('/catalog/prices', 'GET', $input);
        $request->attributes->set('uid', $uid);
        $this->app->instance('request', $request);

        return $request;
    }

    private function read(array $products, bool $newRequest = true): array
    {
        if ($newRequest) {
            $this->bindRequest();
        }
        app(SiteDataCache::class)->clear();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->measuring = true;
        try {
            return [app(PublicPrices::class)->forProducts($products), DB::getQueryLog()];
        } finally {
            $this->measuring = false;
            DB::disableQueryLog();
        }
    }

    private function guestCatalogue(): array
    {
        $this->bindRequest();
        $unused = static fn (...$arguments) => throw new \LogicException('Unexpected side effect in catalogue projection.');
        $context = new HomeCartContext(new \think\Request(), null, null, null, null, 'svg',
            static fn ($currency = '', $uid = '') => app(Currencies::class)->catalogueCurrency($currency, $uid),
            $unused, $unused, $unused, $unused, $unused, $unused, $unused);
        $response = (new ProductCatalogue($context))->index();
        $data = is_array($response) ? $response : json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(200, $data['status']);

        return array_column($data['products'], null, 'id');
    }

    private function reads(array $queries, string $table): array
    {
        return array_values(array_filter($queries, static fn (array $query): bool =>
            preg_match('/\b(?:from|join)\s+`shd_'.preg_quote($table, '/').'`/i', $query['query']) === 1));
    }
}
