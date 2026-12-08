<?php

namespace Tests\Feature;

use App\Services\Theme\ProductCatalogueViewData;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ProductCatalogueDefaultsCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_first_groups',
            'product_groups', 'pricing', 'product_config_links', 'product_config_groups',
            'product_config_options', 'client_groups', 'user_products', 'user_product_bates', 'host',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'catalogue_defaults']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元']);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'First']);
        DB::table('product_groups')->insert([
            ['id' => 1, 'gid' => 1, 'name' => 'Plans', 'order_frm_tpl' => 'default'],
            ['id' => 2, 'gid' => 1, 'name' => 'Legacy group', 'order_frm_tpl' => 'uuid'],
        ]);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 1, 'name' => 'Test product', 'api_type' => 'normal',
            'host' => '{}', 'password' => '{}',
        ]);
        $prices = [];
        foreach (config('price_type') as [$amount, $fee]) {
            $prices[$amount] = -1;
            $prices[$fee] = 0;
        }
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1,
            'monthly' => '12.25', 'msetupfee' => '1.30', 'onetime' => '20.25',
            'osetupfee' => '2.50', 'ontrial' => '3.25', 'ontrialfee' => '0.50',
        ] + $prices);
        $this->withoutExceptionHandling();
    }

    public function test_theme_group_ids_are_bound_and_group_product_filters_remain_structured(): void
    {
        $this->setPayType(['pay_type' => 'recurring']);
        $theme = new ProductCatalogueViewData();
        $this->assertSame([1], array_column($theme->firstGroups([], [1]), 'id'));
        $this->assertSame([], $theme->firstGroups([], ['999) OR 1=1 --']));
        $this->assertSame([1], array_column($theme->secondGroups([], [1]), 'id'));
        $this->assertSame([], $theme->secondGroups([], ['999) OR 1=1 --']));
        $currency = static fn () => ['id' => 1];
        $this->assertSame([11], array_column($theme->product([], [11], $currency)['products'], 'id'));
        $this->assertSame([], $theme->product([], [12], $currency)['products']);
        $this->assertSame([11], array_column($theme->product([], [1], $currency, true)['products'], 'id'));
        $this->assertSame([], $theme->product([], [2], $currency, true)['products']);
    }

    public static function trialDefaults(): iterable
    {
        foreach (['index', 'search', 'theme'] as $entry) {
            yield $entry.' missing unit' => [$entry, ['pay_ontrial_cycle' => 2], 2, 'day'];
            yield $entry.' missing duration' => [$entry, ['pay_ontrial_cycle_type' => 'hour'], 0, 'hour'];
            yield $entry.' preserve existing values' => [$entry, ['pay_ontrial_cycle' => 4, 'pay_ontrial_cycle_type' => 'hour'], 4, 'hour'];
        }
    }

    #[DataProvider('trialDefaults')]
    public function test_trial_defaults_keep_recurring_prices_and_existing_units(string $entry, array $trial, int $duration, string $unit): void
    {
        $this->setPayType(['pay_type' => 'recurring', 'pay_ontrial_status' => 1] + $trial);
        $rows = $this->catalogue($entry);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['ontrial']);
        $this->assertSame($duration, $rows[0]['ontrial_cycle']);
        $this->assertSame($unit, $rows[0]['ontrial_cycle_type']);
        $this->assertEquals(3.25, $rows[0]['ontrial_price']);
        $this->assertEquals(0.50, $rows[0]['ontrial_setup_fee']);
        $this->assertSame('monthly', $rows[0]['billingcycle']);
        $this->assertSame('13.55', $rows[0]['product_price']);
    }

    public static function missingConfigurations(): iterable
    {
        foreach (['index', 'search', 'theme'] as $entry) {
            foreach (['{}', '{broken', '"legacy"'] as $payType) {
                yield $entry.' '.$payType => [$entry, $payType];
            }
        }
    }

    #[DataProvider('missingConfigurations')]
    public function test_missing_payment_type_does_not_become_a_free_product(string $entry, string $raw): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => $raw]);
        $rows = $this->catalogue($entry);
        if ($entry === 'search') {
            $this->assertCount(1, $rows);
            $this->assertSame('', $rows[0]['billingcycle']);
            $this->assertSame(lang('PRICE_NO_CONFIG'), $rows[0]['billingcycle_zh']);
        } else {
            $this->assertSame([], $rows);
        }
    }

    public static function missingPricing(): iterable
    {
        foreach (['index', 'search', 'theme'] as $entry) {
            yield $entry.' trial' => [$entry, 'recurring', 1];
            yield $entry.' onetime' => [$entry, 'onetime', 0];
        }
    }

    #[DataProvider('missingPricing')]
    public function test_missing_currency_pricing_is_unavailable_instead_of_free(string $entry, string $payType, int $trial): void
    {
        $this->setPayType(['pay_type' => $payType, 'pay_ontrial_status' => $trial]);
        DB::table('pricing')->delete();
        $rows = $this->catalogue($entry);
        if ($entry === 'search') {
            $this->assertCount(1, $rows);
            $this->assertSame('', $rows[0]['billingcycle']);
            $this->assertSame(0, $rows[0]['ontrial']);
            $this->assertSame(lang('PRICE_NO_CONFIG'), $rows[0]['billingcycle_zh']);
        } else {
            $this->assertSame([], $rows);
        }
    }

    public static function catalogueEntries(): iterable
    {
        foreach (['index', 'search', 'theme'] as $entry) {
            yield $entry => [$entry];
        }
    }

    #[DataProvider('catalogueEntries')]
    public function test_existing_disabled_trial_metadata_keeps_its_recurring_display(string $entry): void
    {
        $this->setPayType(['pay_type' => 'recurring', 'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 2]);
        DB::table('pricing')->update(['ontrial' => -1]);
        $rows = $this->catalogue($entry);
        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['ontrial']);
        $this->assertSame(2, $rows[0]['ontrial_cycle']);
        $this->assertEquals(-1, $rows[0]['ontrial_price']);
        $this->assertSame('monthly', $rows[0]['billingcycle']);
        $this->assertSame('13.55', $rows[0]['product_price']);
    }

    public function test_search_without_matches_returns_an_empty_array(): void
    {
        $this->setPayType(['pay_type' => 'free']);
        $this->getJson('/cart/global_search?keywords=no_match')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('count', 0)->assertJsonPath('products', []);
    }

    public function test_search_remains_available_after_the_legacy_application_group_is_absent(): void
    {
        $this->setPayType(['pay_type' => 'free']);
        DB::table('product_groups')->where('id', 2)->delete();
        $this->getJson('/cart/global_search?keywords=Test')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('count', 1)->assertJsonPath('products.0.id', 11);
    }

    private function setPayType(array $payType): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => json_encode($payType)]);
    }

    private function catalogue(string $entry): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            if ($entry === 'theme') {
                return (new ProductCatalogueViewData())->product([], '', static fn () => ['id' => 1])['products'];
            }
            $response = $this->getJson($entry === 'index' ? '/cart/index?gid=1' : '/cart/global_search?keywords=Test')
                ->assertOk()->assertJsonPath('status', 200);
            return $response->json('products');
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        }
    }
}
